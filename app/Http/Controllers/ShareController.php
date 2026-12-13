<?php

namespace App\Http\Controllers;

use App\Models\Share;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ShareController extends Controller
{
    /** How long a visitor may keep resuming a download they have already been counted for. */
    private const RESUME_SECONDS = 43200;

    public function show(Request $request, Share $share): InertiaResponse
    {
        $owner = $this->isOwner($request);

        abort_if($share->isExpired() || (! $owner && $share->isExhausted()), 410);

        if ($share->isProtected() && ! $this->isUnlocked($request, $share)) {
            return Inertia::render('Share/Locked', [
                'slug' => $share->slug,
                'title' => $share->title,
                'kind' => $share->isPhoto() ? 'photo' : ($share->isFile() ? 'file' : 'snippet'),
            ]);
        }

        if ($share->isFile()) {
            if (! $owner) {
                $share->increment('views');
            }

            return Inertia::render('Share/File', ['share' => [
                'slug' => $share->slug,
                'title' => $share->title,
                'name' => $share->file_name,
                'size' => $share->file_size,
                'photo' => $share->isPhoto(),
                'downloads_left' => $share->downloadsLeft(),
                'created_at' => $share->created_at->toIso8601String(),
                'expires_at' => $share->expires_at?->toIso8601String(),
                'file_url' => route('share.file', $share),
            ]]);
        }

        $payload = [
            'slug' => $share->slug,
            'title' => $share->title,
            'content' => $share->content,
            'language' => $share->language,
            'views' => $share->views + 1,
            'created_at' => $share->created_at->toIso8601String(),
            'expires_at' => $share->expires_at?->toIso8601String(),
            'burned' => $share->burn_after_read,
            'lines' => substr_count($share->content, "\n") + 1,
            'size' => strlen($share->content),
        ];

        $this->consume($share);

        return Inertia::render('Share/Show', ['share' => $payload]);
    }

    public function raw(Request $request, Share $share): Response
    {
        abort_if($share->isFile(), 404);
        abort_if($share->isExpired(), 410);
        abort_if($share->isProtected() && ! $this->isUnlocked($request, $share), 403);

        $content = $share->content;
        $this->consume($share);

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * The file itself. Photos are shown in the browser unless ?download is
     * set; everything else is always an attachment, so an uploaded HTML or
     * SVG file can never run on this domain.
     */
    public function file(Request $request, Share $share): BinaryFileResponse
    {
        abort_unless($share->isFile(), 404);
        abort_if($share->isExpired(), 410);
        abort_if($share->isProtected() && ! $this->isUnlocked($request, $share), 403);

        $path = Storage::disk(Share::DISK)->path($share->file_path);
        abort_unless(is_file($path), 404);

        if (! $this->isOwner($request)) {
            $this->countDownload($request, $share);
        }

        set_time_limit(0);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ];

        if ($share->isPhoto() && ! $request->boolean('download')) {
            return response()->file($path, [...$headers, 'Content-Type' => $share->file_mime]);
        }

        return response()->download($path, $share->file_name, [...$headers, 'Content-Type' => 'application/octet-stream']);
    }

    public function unlock(Request $request, Share $share): RedirectResponse
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! $share->isProtected() || ! Hash::check($request->input('password'), $share->password)) {
            return back()->withErrors(['password' => 'That password is incorrect.']);
        }

        $request->session()->push('shares.unlocked', $share->id);

        return redirect()->route('share.show', $share);
    }

    /**
     * Each fetch of the file uses up one download. A HEAD request sends no
     * file, and a visitor resuming a download they were already counted for
     * is not counted twice. Once the limit is reached everything else is refused.
     */
    private function countDownload(Request $request, Share $share): void
    {
        $key = "shares.downloading.{$share->id}";

        if ($request->isMethod('HEAD')) {
            abort_if($share->isExhausted(), 410);

            return;
        }

        $resuming = preg_match('/^bytes=(\d+)-/', (string) $request->header('Range'), $range) === 1
            && (int) $range[1] > 0
            && (int) $request->session()->get($key) > now()->timestamp - self::RESUME_SECONDS;

        if ($resuming) {
            return;
        }

        abort_unless($share->claimDownload(), 410);
        $request->session()->put($key, now()->timestamp);
    }

    /** A signed-in admin who is still on the allowlist. Their views and downloads are never counted. */
    private function isOwner(Request $request): bool
    {
        return (bool) $request->user()?->isAdmin();
    }

    private function isUnlocked(Request $request, Share $share): bool
    {
        return $this->isOwner($request) || in_array($share->id, $request->session()->get('shares.unlocked', []), true);
    }

    private function consume(Share $share): void
    {
        if ($share->burn_after_read) {
            $share->delete();

            return;
        }

        $share->increment('views');
    }
}
