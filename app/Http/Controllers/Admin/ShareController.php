<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShareRequest;
use App\Models\Share;
use App\Support\ChunkedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShareController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Shares/Index', [
            'shares' => Share::latest('id')->paginate(25)->through(fn (Share $s) => [
                'id' => $s->id,
                'slug' => $s->slug,
                'type' => $s->type->value,
                'title' => $s->title ?: $s->file_name,
                'language' => $s->language,
                'views' => $s->views,
                'downloads' => $s->downloads,
                'max_downloads' => $s->max_downloads,
                'exhausted' => $s->isExhausted(),
                'keep' => $s->keep,
                'deletes_at' => $s->deletesAt()?->toIso8601String(),
                'protected' => $s->isProtected(),
                'burn_after_read' => $s->burn_after_read,
                'expired' => $s->isExpired(),
                'expires_at' => $s->expires_at?->toIso8601String(),
                'created_at' => $s->created_at->toIso8601String(),
                'url' => route('share.show', $s),
                'size' => $s->size(),
            ]),
            'stored_bytes' => (int) Share::sum('file_size'),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(ShareRequest $request, ChunkedUpload $uploads): RedirectResponse|JsonResponse
    {
        $share = new Share(['title' => $request->validated('title')]);
        $share->user_id = $request->user()->id;
        $share->password = $request->validated('password') ?: null;
        $share->expires_at = $this->expiry($request->validated('expiry'));
        $share->keep = $request->boolean('keep');

        if ($request->isFileShare()) {
            $userId = $request->user()->id;
            $uploadId = $request->validated('upload_id');

            if ($uploads->size($userId, $uploadId) !== (int) $request->validated('file_size')) {
                throw ValidationException::withMessages(['file' => 'The upload did not finish. Please try that file again.']);
            }

            $share->max_downloads = $request->validated('max_downloads');
            $share->attachFile($uploads->store($userId, $uploadId, 'shares'), $request->validated('file_name'));
        } else {
            $share->fill($request->safe()->only(['content', 'language', 'burn_after_read']));
        }

        $share->save();

        // The uploader creates one share per file and decides where to go once they are all in.
        if ($request->wantsJson()) {
            return response()->json(['url' => route('share.show', $share), 'edit_url' => route('admin.shares.edit', $share)], 201);
        }

        return redirect()->route('admin.shares.edit', $share)->with('success', 'Share created — link copied below.');
    }

    public function edit(Share $share): Response
    {
        return $this->form($share);
    }

    public function update(ShareRequest $request, Share $share): RedirectResponse
    {
        $share->fill($request->safe()->only($share->isFile() ? ['title', 'keep', 'max_downloads'] : ['title', 'keep', 'content', 'language', 'burn_after_read']));

        if ($request->boolean('remove_password')) {
            $share->password = null;
        } elseif (filled($request->validated('password'))) {
            $share->password = $request->validated('password');
        }

        if ($request->validated('expiry') !== null) {
            $share->expires_at = $this->expiry($request->validated('expiry'));
        }

        $share->save();

        return back()->with('success', 'Share updated.');
    }

    public function destroy(Share $share): RedirectResponse
    {
        $share->delete();

        return redirect()->route('admin.shares.index')->with('success', 'Share deleted.');
    }

    private function form(?Share $share): Response
    {
        return Inertia::render('Admin/Shares/Form', [
            'share' => $share ? [
                ...$share->only(['id', 'slug', 'title', 'content', 'language', 'burn_after_read', 'keep', 'views', 'downloads', 'max_downloads']),
                'deletes_at' => $share->deletesAt()?->toIso8601String(),
                'type' => $share->type->value,
                'file' => $share->isFile() ? [
                    'name' => $share->file_name,
                    'size' => $share->file_size,
                    'mime' => $share->file_mime,
                    'url' => route('share.file', $share),
                    'missing' => ! Storage::disk(Share::DISK)->exists($share->file_path),
                ] : null,
                'exhausted' => $share->isExhausted(),
                'protected' => $share->isProtected(),
                'expires_at' => $share->expires_at?->toIso8601String(),
                'url' => route('share.show', $share),
                'raw_url' => $share->isFile() ? null : route('share.raw', $share),
            ] : null,
            'languages' => Share::LANGUAGES,
            'expiries' => ShareRequest::EXPIRY,
            'delete_used_after_days' => Share::deleteUsedAfterDays(),
            'upload' => [
                'chunk_url' => route('admin.shares.chunks'),
                'chunk_bytes' => ChunkedUpload::chunkBytes(),
                'max_bytes' => ChunkedUpload::maxBytes(),
            ],
        ]);
    }

    private function expiry(?string $key): ?Carbon
    {
        $interval = ShareRequest::EXPIRY[$key ?? 'never'] ?? null;

        return $interval ? now()->add($interval) : null;
    }
}
