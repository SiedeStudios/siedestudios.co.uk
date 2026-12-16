<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A private link that lets someone outside the studio send files in. */
#[Fillable(['user_id', 'slug', 'title', 'message', 'password', 'max_files', 'max_total_mb', 'expires_at', 'closed_at'])]
#[Hidden(['password'])]
class FileRequest extends Model
{
    public const DISK = 'local';

    protected $attributes = ['max_files' => 10, 'max_total_mb' => 1024];

    protected static function booted(): void
    {
        static::creating(function (FileRequest $request) {
            if (blank($request->slug)) {
                do {
                    $slug = Str::lower(Str::random(16));
                } while (static::where('slug', $slug)->exists());

                $request->slug = $slug;
            }
        });

        // Delete the uploads one by one so each stored file goes with its row.
        static::deleting(fn (FileRequest $request) => $request->uploads()->get()->each->delete());
        static::deleted(fn (FileRequest $request) => Storage::disk(self::DISK)->deleteDirectory($request->directory()));
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'max_files' => 'integer',
            'max_total_mb' => 'integer',
            'expires_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(FileRequestUpload::class);
    }

    /** Where this request's files live on the private disk. */
    public function directory(): string
    {
        return 'file-requests/'.$this->getKey();
    }

    /** The name its unfinished uploads are grouped under (see ChunkedUpload). */
    public function uploadScope(): string
    {
        return 'request-'.$this->getKey();
    }

    public function isProtected(): bool
    {
        return filled($this->password);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function filesLeft(): int
    {
        return max(0, $this->max_files - $this->uploads()->count());
    }

    public function bytesLeft(): int
    {
        return max(0, $this->max_total_mb * 1024 * 1024 - (int) $this->uploads()->sum('size'));
    }

    /** open, closed (by hand), expired, or full (every file slot or all the space is used). */
    public function status(): string
    {
        return match (true) {
            $this->closed_at !== null => 'closed',
            $this->isExpired() => 'expired',
            $this->filesLeft() === 0 || $this->bytesLeft() === 0 => 'full',
            default => 'open',
        };
    }

    public function isOpen(): bool
    {
        return $this->status() === 'open';
    }
}
