<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FileRequestRequest;
use App\Http\Requests\Admin\ShareRequest;
use App\Models\FileRequest;
use App\Models\FileRequestUpload;
use App\Support\PrivateFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FileRequestController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/FileRequests/Index', [
            'requests' => FileRequest::withCount('uploads')->withSum('uploads', 'size')->latest('id')->paginate(25)->through(fn (FileRequest $r) => [
                'id' => $r->id,
                'slug' => $r->slug,
                'title' => $r->title,
                'status' => $r->status(),
                'protected' => $r->isProtected(),
                'files' => $r->uploads_count,
                'max_files' => $r->max_files,
                'bytes' => (int) $r->uploads_sum_size,
                'expires_at' => $r->expires_at?->toIso8601String(),
                'created_at' => $r->created_at->toIso8601String(),
                'url' => route('file-request.show', $r),
            ]),
            'stored_bytes' => (int) FileRequestUpload::sum('size'),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(FileRequestRequest $request): RedirectResponse
    {
        $fileRequest = new FileRequest($request->safe()->only(['title', 'message', 'max_files', 'max_total_mb']));
        $fileRequest->user_id = $request->user()->id;
        $fileRequest->password = $request->validated('password') ?: null;
        $fileRequest->expires_at = $this->expiry($request->validated('expiry'));
        $fileRequest->save();

        return redirect()->route('admin.file-requests.edit', $fileRequest)->with('success', 'File request created — send them the link below.');
    }

    public function edit(FileRequest $fileRequest): Response
    {
        return $this->form($fileRequest);
    }

    public function update(FileRequestRequest $request, FileRequest $fileRequest): RedirectResponse
    {
        $fileRequest->fill($request->safe()->only(['title', 'message', 'max_files', 'max_total_mb']));

        if ($request->boolean('remove_password')) {
            $fileRequest->password = null;
        } elseif (filled($request->validated('password'))) {
            $fileRequest->password = $request->validated('password');
        }

        if ($request->validated('expiry') !== null) {
            $fileRequest->expires_at = $this->expiry($request->validated('expiry'));
        }

        if ($request->has('closed')) {
            $fileRequest->closed_at = $request->boolean('closed') ? ($fileRequest->closed_at ?? now()) : null;
        }

        $fileRequest->save();

        return back()->with('success', 'File request updated.');
    }

    public function destroy(FileRequest $fileRequest): RedirectResponse
    {
        $fileRequest->delete();

        return redirect()->route('admin.file-requests.index')->with('success', 'File request and its files deleted.');
    }

    /** A received file. Photos can be shown inline for the thumbnail; everything else is a download. */
    public function download(Request $request, FileRequest $fileRequest, FileRequestUpload $upload): BinaryFileResponse
    {
        $path = Storage::disk(FileRequest::DISK)->path($upload->path);
        abort_unless(is_file($path), 404);

        return PrivateFile::response($path, $upload->name, $request->boolean('inline') && $upload->isPhoto() ? $upload->mime : null);
    }

    public function destroyUpload(FileRequest $fileRequest, FileRequestUpload $upload): RedirectResponse
    {
        $upload->delete();

        return back()->with('success', 'File deleted.');
    }

    private function form(?FileRequest $fileRequest): Response
    {
        return Inertia::render('Admin/FileRequests/Form', [
            'request' => $fileRequest ? [
                ...$fileRequest->only(['id', 'slug', 'title', 'message', 'max_files', 'max_total_mb']),
                'status' => $fileRequest->status(),
                'closed' => $fileRequest->closed_at !== null,
                'protected' => $fileRequest->isProtected(),
                'expires_at' => $fileRequest->expires_at?->toIso8601String(),
                'url' => route('file-request.show', $fileRequest),
                'uploads' => $fileRequest->uploads()->latest('id')->get()->map(fn (FileRequestUpload $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'size' => $u->size,
                    'mime' => $u->mime,
                    'photo' => $u->isPhoto(),
                    'uploader_name' => $u->uploader_name,
                    'note' => $u->note,
                    'created_at' => $u->created_at->toIso8601String(),
                    'url' => route('admin.file-requests.files.download', [$fileRequest, $u]),
                ]),
            ] : null,
            'expiries' => ShareRequest::EXPIRY,
            'max_total_mb' => (int) config('site.shares.request_max_total_mb'),
        ]);
    }

    private function expiry(?string $key): ?Carbon
    {
        $interval = ShareRequest::EXPIRY[$key ?? 'never'] ?? null;

        return $interval ? now()->add($interval) : null;
    }
}
