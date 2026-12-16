<?php

namespace App\Http\Controllers;

use App\Models\FileRequest;
use App\Services\DiscordNotifier;
use App\Support\ChunkedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public side of a file request: anyone with the link can send files in.
 * Nothing here ever sends a file back out; received files are admin-only.
 */
class FileRequestController extends Controller
{
    public function show(Request $request, FileRequest $fileRequest): Response
    {
        abort_unless($fileRequest->isOpen(), 410);

        if ($this->isLocked($request, $fileRequest)) {
            return Inertia::render('Share/Locked', [
                'slug' => $fileRequest->slug,
                'title' => $fileRequest->title,
                'kind' => 'upload link',
                'action' => route('file-request.unlock', $fileRequest),
            ]);
        }

        $bytesLeft = $fileRequest->bytesLeft();

        return Inertia::render('FileRequest/Show', [
            'request' => [
                'title' => $fileRequest->title,
                'message' => $fileRequest->message,
                'files_left' => $fileRequest->filesLeft(),
                'bytes_left' => $bytesLeft,
                'expires_at' => $fileRequest->expires_at?->toIso8601String(),
                'store_url' => route('file-request.store', $fileRequest),
            ],
            'upload' => [
                'chunk_url' => route('file-request.chunks', $fileRequest),
                'chunk_bytes' => ChunkedUpload::chunkBytes(),
                'max_bytes' => min(ChunkedUpload::maxBytes(), $bytesLeft),
            ],
        ]);
    }

    public function unlock(Request $request, FileRequest $fileRequest): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! $fileRequest->isProtected() || ! Hash::check($request->input('password'), $fileRequest->password)) {
            return back()->withErrors(['password' => 'That password is incorrect.']);
        }

        $request->session()->push('file_requests.unlocked', $fileRequest->id);

        return redirect()->route('file-request.show', $fileRequest);
    }

    /** One piece of a file. Everything unfinished must fit in the space and file slots the request has left. */
    public function chunk(Request $request, FileRequest $fileRequest, ChunkedUpload $uploads): JsonResponse
    {
        $this->guard($request, $fileRequest);

        $data = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'offset' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:'.(int) ceil(ChunkedUpload::chunkBytes() / 1024)],
        ]);

        if (ChunkedUpload::diskIsNearlyFull()) {
            return response()->json(['message' => 'Uploads are unavailable right now. Please try again later.'], 507);
        }

        $scope = $fileRequest->uploadScope();
        $pending = $uploads->pending($scope);
        $offset = (int) $data['offset'];
        $size = $data['chunk']->getSize();
        $bytesLeft = $fileRequest->bytesLeft();

        if (! isset($pending[$data['upload_id']]) && count($pending) >= $fileRequest->filesLeft()) {
            return response()->json(['message' => 'Too many files are being sent to this link at once. Please try again in a little while.'], 429);
        }

        if ($offset + $size > ChunkedUpload::maxBytes() || array_sum($pending) + $size > $bytesLeft) {
            return response()->json(['message' => 'There is not enough room left on this upload link for that file.'], 413);
        }

        $received = $uploads->append($scope, $data['upload_id'], $offset, $data['chunk']);

        if ($received === null) {
            return response()->json(['received' => $uploads->size($scope, $data['upload_id'])], 409);
        }

        return response()->json(['received' => $received]);
    }

    /** Turn a finished upload into a received file. */
    public function store(Request $request, FileRequest $fileRequest, ChunkedUpload $uploads, DiscordNotifier $discord): JsonResponse
    {
        $this->guard($request, $fileRequest);

        $data = $request->validate([
            'upload_id' => ['required', 'uuid'],
            'file_name' => ['required', 'string', 'max:250'],
            'file_size' => ['required', 'integer', 'min:1'],
            'uploader_name' => ['nullable', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        // The row lock makes "is there still room?" and "take the room" one step, so two uploads can't share the last slot.
        [$locked, $upload] = DB::transaction(function () use ($fileRequest, $uploads, $data) {
            $locked = FileRequest::whereKey($fileRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->isOpen(), 410);

            $size = $uploads->size($locked->uploadScope(), $data['upload_id']);

            if ($size === 0 || $size !== (int) $data['file_size']) {
                throw ValidationException::withMessages(['file' => 'The upload did not finish. Please try that file again.']);
            }

            if ($size > $locked->bytesLeft()) {
                throw ValidationException::withMessages(['file' => 'There is not enough room left on this upload link for that file.']);
            }

            $stored = $uploads->store($locked->uploadScope(), $data['upload_id'], $locked->directory());

            return [$locked, $locked->uploads()->create([
                'name' => ChunkedUpload::safeFileName($data['file_name']),
                'path' => $stored['path'],
                'mime' => $stored['mime'],
                'size' => $stored['size'],
                'uploader_name' => $data['uploader_name'] ?? null,
                'note' => $data['note'] ?? null,
            ])];
        });

        // One alert per request every ten minutes, however many files arrive.
        if (Cache::add("file-request-alert:{$locked->id}", true, now()->addMinutes(10))) {
            $discord->fileReceived($locked, $upload);
        }

        return response()->json(['name' => $upload->name, 'files_left' => $locked->filesLeft()], 201);
    }

    /** Uploads are only accepted while the request is open and, if it has a password, unlocked. */
    private function guard(Request $request, FileRequest $fileRequest): void
    {
        abort_unless($fileRequest->isOpen(), 410);
        abort_if($this->isLocked($request, $fileRequest), 403);
    }

    private function isLocked(Request $request, FileRequest $fileRequest): bool
    {
        return $fileRequest->isProtected()
            && ! $request->user()?->isAdmin()
            && ! in_array($fileRequest->id, $request->session()->get('file_requests.unlocked', []), true);
    }
}
