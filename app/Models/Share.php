<?php

namespace App\Models;

use App\Enums\ShareType;
use App\Support\ChunkedUpload;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A private link to a text snippet, a file or a photo. Files live on the private disk. */
#[Fillable([
    'user_id', 'slug', 'type', 'title', 'content', 'language', 'file_path', 'file_name', 'file_mime', 'file_size',
    'password', 'burn_after_read', 'keep', 'views', 'downloads', 'max_downloads', 'exhausted_at', 'expires_at',
])]
#[Hidden(['password', 'file_path'])]
class Share extends Model
{
    use Prunable;

    public const DISK = 'local';

    public const LANGUAGES = [
        'plaintext', 'lua', 'php', 'javascript', 'typescript', 'json', 'html', 'css', 'scss',
        'sql', 'bash', 'python', 'yaml', 'ini', 'markdown', 'csharp', 'cpp', 'xml', 'diff',
    ];

    protected $attributes = ['type' => 'text'];

    protected static function booted(): void
    {
        static::creating(function (Share $share) {
            if (blank($share->slug)) {
                do {
                    $slug = Str::lower(Str::random(12));
                } while (static::where('slug', $slug)->exists());

                $share->slug = $slug;
            }
        });

        // Remember when the download limit was reached, so the clean-up knows how long ago that was.
        static::saving(function (Share $share) {
            if ($share->isDirty(['downloads', 'max_downloads']) || ! $share->exists) {
                $share->exhausted_at = $share->isExhausted() ? ($share->exhausted_at ?? now()) : null;
            }
        });

        static::deleted(function (Share $share) {
            if ($share->file_path) {
                Storage::disk(self::DISK)->delete($share->file_path);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => ShareType::class,
            'password' => 'hashed',
            'burn_after_read' => 'boolean',
            'keep' => 'boolean',
            'views' => 'integer',
            'file_size' => 'integer',
            'downloads' => 'integer',
            'max_downloads' => 'integer',
            'exhausted_at' => 'datetime',
            'expires_at' => 'datetime',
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

    /**
     * The scheduled model:prune command deletes shares a day after they
     * expire, and a while after they use up their download limit, unless
     * they are marked to keep. One model at a time, so each stored file is
     * deleted with its row.
     */
    public function prunable(): Builder
    {
        return static::query()->where('keep', false)->where(fn (Builder $query) => $query
            ->where(fn (Builder $expired) => $expired->whereNotNull('expires_at')->where('expires_at', '<', now()->subDay()))
            ->orWhere(fn (Builder $used) => $used->whereNotNull('exhausted_at')->where('exhausted_at', '<', now()->subDays(self::deleteUsedAfterDays()))));
    }

    public static function deleteUsedAfterDays(): int
    {
        return max(1, (int) config('site.shares.delete_used_after_days'));
    }

    /** When the clean-up will delete this share, or null if it never will. */
    public function deletesAt(): ?Carbon
    {
        if ($this->keep) {
            return null;
        }

        $dates = array_filter([$this->expires_at?->copy()->addDay(), $this->exhausted_at?->copy()->addDays(self::deleteUsedAfterDays())]);

        return $dates ? min($dates) : null;
    }

    /**
     * Take ownership of a file that ChunkedUpload::store() has put on the private disk.
     *
     * @param  array{path: string, mime: string, size: int, photo: bool}  $stored
     */
    public function attachFile(array $stored, string $name): static
    {
        return $this->fill([
            'type' => $stored['photo'] ? ShareType::Image : ShareType::File,
            'content' => null,
            'file_path' => $stored['path'],
            'file_name' => ChunkedUpload::safeFileName($name),
            'file_mime' => $stored['mime'],
            'file_size' => $stored['size'],
        ]);
    }

    /**
     * Count one download, unless the limit has been reached. A single
     * UPDATE, so simultaneous requests can never go past the limit.
     */
    public function claimDownload(): bool
    {
        $claimed = static::whereKey($this->getKey())
            ->where(fn (Builder $query) => $query->whereNull('max_downloads')->orWhereColumn('downloads', '<', 'max_downloads'))
            ->increment('downloads');

        if ($claimed) {
            $this->downloads++;
            $this->syncOriginalAttribute('downloads');

            if ($this->max_downloads !== null) {
                static::whereKey($this->getKey())->whereNull('exhausted_at')->whereColumn('downloads', '>=', 'max_downloads')->update(['exhausted_at' => now()]);
            }
        }

        return (bool) $claimed;
    }

    public function isFile(): bool
    {
        return $this->type !== ShareType::Text;
    }

    public function isPhoto(): bool
    {
        return $this->type === ShareType::Image;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isExhausted(): bool
    {
        return $this->max_downloads !== null && $this->downloads >= $this->max_downloads;
    }

    public function downloadsLeft(): ?int
    {
        return $this->max_downloads === null ? null : max(0, $this->max_downloads - $this->downloads);
    }

    public function isProtected(): bool
    {
        return filled($this->password);
    }

    /** Bytes shown in the admin list: the file, or the length of the text. */
    public function size(): int
    {
        return $this->isFile() ? (int) $this->file_size : strlen((string) $this->content);
    }
}
