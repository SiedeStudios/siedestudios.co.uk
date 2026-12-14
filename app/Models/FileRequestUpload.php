<?php

namespace App\Models;

use App\Support\ChunkedUpload;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** One file received through a file request. Stored on the private disk and only ever sent to admins. */
#[Fillable(['file_request_id', 'name', 'path', 'mime', 'size', 'uploader_name', 'note'])]
#[Hidden(['path'])]
class FileRequestUpload extends Model
{
    protected static function booted(): void
    {
        static::deleted(fn (FileRequestUpload $upload) => Storage::disk(FileRequest::DISK)->delete($upload->path));
    }

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function fileRequest(): BelongsTo
    {
        return $this->belongsTo(FileRequest::class);
    }

    public function isPhoto(): bool
    {
        return in_array($this->mime, ChunkedUpload::PHOTO_MIMES, true);
    }
}
