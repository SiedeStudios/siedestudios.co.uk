<?php

namespace App\Models;

use App\Enums\ShareType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A private link to a text snippet, a file or a photo. Files live on the private disk. */
#[Fillable([
    'user_id', 'slug', 'type', 'title', 'content', 'language', 'file_path', 'file_name', 'file_mime', 'file_size',
    'password', 'burn_after_read', 'views', 'downloads', 'max_downloads', 'expires_at',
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

    /** The only types shown in the browser. Everything else, SVG included, is sent as a download. */
    public const PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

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
            'views' => 'integer',
            'file_size' => 'integer',
            'downloads' => 'integer',
            'max_downloads' => 'integer',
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
     * Expired shares are removed by the scheduled model:prune command, one
     * model at a time so each stored file is deleted with its row.
     */
    public function prunable(): Builder
    {
        return static::query()->whereNotNull('expires_at')->where('expires_at', '<', now()->subDay());
    }

    /**
     * Take ownership of a finished upload on the private disk. The stored
     * name is random; the type comes from the file's contents, not its name.
     */
    public function attachFile(string $uploadedPath, string $name): static
    {
        $disk = Storage::disk(self::DISK);
        $path = 'shares/'.Str::random(40);
        $disk->move($uploadedPath, $path);

        $absolute = $disk->path($path);
        $mime = File::mimeType($absolute) ?: 'application/octet-stream';
        $isPhoto = in_array($mime, self::PHOTO_MIMES, true) && @getimagesize($absolute) !== false;

        return $this->fill([
            'type' => $isPhoto ? ShareType::Image : ShareType::File,
            'content' => null,
            'file_path' => $path,
            'file_name' => self::safeFileName($name),
            'file_mime' => Str::limit($mime, 120, ''),
            'file_size' => $disk->size($path),
        ]);
    }

    /** A name that is safe in a Content-Disposition header and on the visitor's disk. */
    public static function safeFileName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', Str::afterLast(str_replace('\\', '/', $name), '/')) ?? '';
        $name = trim(mb_substr($name, 0, 200), " .\t");

        return $name !== '' ? $name : 'download';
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
