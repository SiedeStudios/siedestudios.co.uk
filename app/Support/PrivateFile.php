<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sends a file from the private disk. Always an attachment unless a photo
 * type is named, so an uploaded HTML or SVG file can never run on this domain.
 */
class PrivateFile
{
    public static function response(string $absolutePath, string $name, ?string $inlineMime = null): BinaryFileResponse
    {
        set_time_limit(0);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];

        if ($inlineMime !== null && in_array($inlineMime, ChunkedUpload::PHOTO_MIMES, true)) {
            return response()->file($absolutePath, [...$headers, 'Content-Type' => $inlineMime]);
        }

        return response()->download($absolutePath, $name, [...$headers, 'Content-Type' => 'application/octet-stream']);
    }
}
