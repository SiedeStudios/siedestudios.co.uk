<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Large files arrive in pieces, so one share can be far bigger than PHP's
 * upload_max_filesize. Each piece is appended to a part file on the private
 * disk; the finished part is then handed to the share that owns it.
 */
class ChunkedUpload
{
    public const DISK = 'local';

    public const DIR = 'share-uploads';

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

    /**
     * Append a piece that starts at $offset. Returns the new size, or null if
     * the part is not at that offset (a repeated or out-of-order piece).
     */
    public function append(int $userId, string $id, int $offset, UploadedFile $chunk): ?int
    {
        Storage::disk(self::DISK)->makeDirectory(self::DIR.'/'.$userId);

        $part = fopen($this->path($userId, $id), 'c+b');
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

    public function size(int $userId, string $id): int
    {
        $path = $this->path($userId, $id);
        clearstatcache(true, $path);

        return is_file($path) ? filesize($path) : 0;
    }

    /** Path of a part on the private disk, relative to the disk root. */
    public function relativePath(int $userId, string $id): string
    {
        return self::DIR.'/'.$userId.'/'.$id.'.part';
    }

    /** Abandoned uploads are removed by the scheduler. */
    public function pruneStale(int $hours = 24): int
    {
        $disk = Storage::disk(self::DISK);
        $stale = array_filter($disk->allFiles(self::DIR), fn (string $file) => $disk->lastModified($file) < now()->subHours($hours)->timestamp);
        $disk->delete($stale);

        return count($stale);
    }

    private function path(int $userId, string $id): string
    {
        return Storage::disk(self::DISK)->path($this->relativePath($userId, $id));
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
