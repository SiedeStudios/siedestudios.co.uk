<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Large files arrive in pieces, so one upload can be far bigger than PHP's
 * upload_max_filesize. Each piece is appended to a part file on the private
 * disk; the finished part is then moved to wherever it belongs.
 *
 * Parts are grouped by scope: an admin's user id, or "request-{id}" for a
 * public file request, so one scope can never touch another's uploads.
 */
class ChunkedUpload
{
    public const DISK = 'local';

    public const DIR = 'share-uploads';

    /** The only types shown in the browser. Everything else, SVG included, is sent as a download. */
    public const PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

    /** The largest piece a browser should send, kept inside PHP's own limits. */
    public static function chunkBytes(): int
    {
        $limits = array_filter([
            (int) config('site.shares.chunk_kb') * 1024,
            self::iniBytes('upload_max_filesize'),
            self::iniBytes('post_max_size') - 65536,
        ], fn (int $bytes) => $bytes > 0);

        return max(65536, min($limits));
    }

    public static function maxBytes(): int
    {
        return (int) config('site.shares.max_file_mb') * 1024 * 1024;
    }

    /** Uploads stop before the server's disk is full, whoever is sending them. */
    public static function diskIsNearlyFull(): bool
    {
        $reserve = (int) config('site.shares.min_free_mb') * 1024 * 1024;

        if ($reserve <= 0) {
            return false;
        }

        $free = @disk_free_space(Storage::disk(self::DISK)->path(''));

        return $free !== false && $free < $reserve;
    }

    /**
     * Append a piece that starts at $offset. Returns the new size, or null if
     * the part is not at that offset (a repeated or out-of-order piece).
     */
    public function append(int|string $scope, string $id, int $offset, UploadedFile $chunk): ?int
    {
        Storage::disk(self::DISK)->makeDirectory(self::DIR.'/'.$scope);

        $part = fopen($this->path($scope, $id), 'c+b');
        flock($part, LOCK_EX);

        try {
            if (fstat($part)['size'] !== $offset) {
                return null;
            }

            fseek($part, 0, SEEK_END);
            $piece = fopen($chunk->getRealPath(), 'rb');
            $written = stream_copy_to_stream($piece, $part);
            fclose($piece);

            return $offset + (int) $written;
        } finally {
            flock($part, LOCK_UN);
            fclose($part);
        }
    }

    public function size(int|string $scope, string $id): int
    {
        $path = $this->path($scope, $id);
        clearstatcache(true, $path);

        return is_file($path) ? filesize($path) : 0;
    }

    /**
     * Unfinished uploads in a scope, as [upload id => bytes so far].
     *
     * @return array<string, int>
     */
    public function pending(int|string $scope): array
    {
        $disk = Storage::disk(self::DISK);
        $parts = [];

        foreach ($disk->files(self::DIR.'/'.$scope) as $file) {
            $parts[basename($file, '.part')] = $disk->size($file);
        }

        return $parts;
    }

    /**
     * Move a finished part into $directory under a random name. The type
     * comes from the file's contents, never from the name it was sent with.
     *
     * @return array{path: string, mime: string, size: int, photo: bool}
     */
    public function store(int|string $scope, string $id, string $directory): array
    {
        $disk = Storage::disk(self::DISK);
        $path = trim($directory, '/').'/'.Str::random(40);
        $disk->move($this->relativePath($scope, $id), $path);

        $absolute = $disk->path($path);
        $mime = File::mimeType($absolute) ?: 'application/octet-stream';

        return [
            'path' => $path,
            'mime' => Str::limit($mime, 120, ''),
            'size' => $disk->size($path),
            'photo' => in_array($mime, self::PHOTO_MIMES, true) && @getimagesize($absolute) !== false,
        ];
    }

    /** A name that is safe in a Content-Disposition header and on the downloader's disk. */
    public static function safeFileName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', Str::afterLast(str_replace('\\', '/', $name), '/')) ?? '';
        $name = trim(mb_substr($name, 0, 200), " .\t");

        return $name !== '' ? $name : 'download';
    }

    /** Path of a part on the private disk, relative to the disk root. */
    public function relativePath(int|string $scope, string $id): string
    {
        return self::DIR.'/'.$scope.'/'.$id.'.part';
    }

    /** Abandoned uploads are removed by the scheduler. */
    public function pruneStale(int $hours = 24): int
    {
        $disk = Storage::disk(self::DISK);
        $stale = array_filter($disk->allFiles(self::DIR), fn (string $file) => $disk->lastModified($file) < now()->subHours($hours)->timestamp);
        $disk->delete($stale);

        return count($stale);
    }

    private function path(int|string $scope, string $id): string
    {
        return Storage::disk(self::DISK)->path($this->relativePath($scope, $id));
    }

    private static function iniBytes(string $key): int
    {
        $value = trim((string) ini_get($key));
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
