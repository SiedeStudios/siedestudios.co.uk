<?php

namespace Tests\Feature;

use App\Models\FileRequest;
use App\Models\FileRequestUpload;
use App\Models\User;
use App\Support\ChunkedUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FileRequestTest extends TestCase
{
    use RefreshDatabase;

    private const HOOK = 'https://discord.com/api/webhooks/1/abc';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->settings(['discord_webhook_url' => null]);
        $this->admin = $this->admin();
    }

    private function request(array $attributes = []): FileRequest
    {
        return FileRequest::create(['title' => 'Logo files', ...$attributes]);
    }

    private function chunk(FileRequest $request, string $uploadId, int $offset, string $bytes): TestResponse
    {
        return $this->post("/r/{$request->slug}/chunks", [
            'upload_id' => $uploadId,
            'offset' => $offset,
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $bytes),
        ], ['Accept' => 'application/json']);
    }

    private function finish(FileRequest $request, string $uploadId, string $name, int $size, array $extra = []): TestResponse
    {
        return $this->postJson("/r/{$request->slug}/files", ['upload_id' => $uploadId, 'file_name' => $name, 'file_size' => $size, ...$extra]);
    }

    /** Send a whole file the way the upload page does: two pieces, then the finishing call. */
    private function send(FileRequest $request, string $contents, string $name, array $extra = []): TestResponse
    {
        $id = (string) Str::uuid();
        $half = max(1, intdiv(strlen($contents), 2));
        $this->chunk($request, $id, 0, substr($contents, 0, $half))->assertOk();

        if (strlen($contents) > $half) {
            $this->chunk($request, $id, $half, substr($contents, $half))->assertOk();
        }

        return $this->finish($request, $id, $name, strlen($contents), $extra);
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 20));

        return ob_get_clean();
    }

    // --- Creating and managing requests --------------------------------------------

    public function test_an_admin_can_create_a_request_and_gets_a_private_link(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/file-requests')->assertOk();
        $this->get('/admin/file-requests/create')->assertOk();
        $this->post('/admin/file-requests', ['title' => 'Brand assets', 'message' => 'PNG or SVG please', 'password' => 'letmein', 'expiry' => '1w', 'max_files' => 5, 'max_total_mb' => 200])->assertRedirect();

        $request = FileRequest::sole();
        $this->assertSame(16, strlen($request->slug));
        $this->assertSame($this->admin->id, $request->user_id);
        $this->assertTrue($request->isProtected());
        $this->assertNotSame('letmein', $request->password);
        $this->assertTrue($request->expires_at->between(now()->addDays(6), now()->addDays(8)));
        $this->assertSame('open', $request->status());

        $this->get("/admin/file-requests/{$request->slug}/edit")->assertOk()->assertInertia(fn ($page) => $page
            ->component('Admin/FileRequests/Form')
            ->where('request.url', route('file-request.show', $request))
            ->where('request.uploads', [])
            ->missing('request.password'));
    }

    public function test_request_settings_are_validated(): void
    {
        $this->actingAs($this->admin);
        $valid = ['title' => 'T', 'max_files' => 5, 'max_total_mb' => 100];

        $this->post('/admin/file-requests', [...$valid, 'title' => ''])->assertSessionHasErrors('title');
        $this->post('/admin/file-requests', [...$valid, 'max_files' => 0])->assertSessionHasErrors('max_files');
        $this->post('/admin/file-requests', [...$valid, 'max_files' => 101])->assertSessionHasErrors('max_files');
        $this->post('/admin/file-requests', [...$valid, 'max_total_mb' => 0])->assertSessionHasErrors('max_total_mb');
        $this->post('/admin/file-requests', [...$valid, 'max_total_mb' => 999999])->assertSessionHasErrors('max_total_mb');
        $this->post('/admin/file-requests', [...$valid, 'password' => 'abc'])->assertSessionHasErrors('password');
        $this->post('/admin/file-requests', [...$valid, 'expiry' => 'forever'])->assertSessionHasErrors('expiry');
        $this->assertSame(0, FileRequest::count());
    }

    public function test_only_admins_can_manage_requests_or_reach_received_files(): void
    {
        $request = $this->request();
        $this->send($request, 'private', 'private.txt')->assertCreated();
        $upload = FileRequestUpload::sole();
        $former = User::create(['name' => 'Former', 'discord_id' => '333333333333333333', 'discord_username' => 'former', 'is_admin' => true]);
        $visitor = User::create(['name' => 'Visitor', 'discord_id' => '222222222222222222', 'discord_username' => 'visitor', 'is_admin' => false]);

        foreach ([null, $visitor, $former] as $user) {
            $user ? $this->actingAs($user) : null;

            $this->get('/admin/file-requests')->assertRedirect(route('login'));
            $user ? $this->actingAs($user) : null;
            $this->get("/admin/file-requests/{$request->slug}/files/{$upload->id}")->assertRedirect(route('login'));
            $user ? $this->actingAs($user) : null;
            $this->post('/admin/file-requests', ['title' => 'T', 'max_files' => 5, 'max_total_mb' => 100])->assertRedirect(route('login'));
            $user ? $this->actingAs($user) : null;
            $this->delete("/admin/file-requests/{$request->slug}")->assertRedirect(route('login'));
        }

        $this->assertSame(1, FileRequest::count());
        $this->assertTrue(Storage::disk('local')->exists($upload->path));
    }

    // --- Sending files in ----------------------------------------------------------

    public function test_anyone_with_the_link_can_send_a_file(): void
    {
        $request = $this->request(['message' => 'Vector formats please', 'max_files' => 3]);
        $contents = random_bytes(3000);

        $this->get("/r/{$request->slug}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('FileRequest/Show')
            ->where('request.title', 'Logo files')
            ->where('request.message', 'Vector formats please')
            ->where('request.files_left', 3)
            ->missing('request.uploads')
            ->missing('request.slug')
            ->has('upload.chunk_bytes'));

        $this->send($request, $contents, 'logo-pack.zip', ['uploader_name' => 'Dana', 'note' => 'Final versions'])
            ->assertCreated()
            ->assertExactJson(['name' => 'logo-pack.zip', 'files_left' => 2]);

        $upload = FileRequestUpload::sole();
        $this->assertSame($request->id, $upload->file_request_id);
        $this->assertSame('logo-pack.zip', $upload->name);
        $this->assertSame(3000, $upload->size);
        $this->assertSame('Dana', $upload->uploader_name);
        $this->assertSame('Final versions', $upload->note);
        $this->assertStringStartsWith("file-requests/{$request->id}/", $upload->path);
        $this->assertStringNotContainsString('logo', $upload->path, 'The stored name is random, never the uploaded one.');
        $this->assertSame($contents, Storage::disk('local')->get($upload->path));
        $this->assertSame([], Storage::disk('local')->allFiles(ChunkedUpload::DIR));
    }

    public function test_the_sender_can_never_get_a_file_back_out(): void
    {
        $request = $this->request();
        $this->send($request, 'one way', 'a.txt')->assertCreated();
        $upload = FileRequestUpload::sole();

        $this->get("/r/{$request->slug}/files")->assertStatus(405);
        $this->get("/r/{$request->slug}/files/{$upload->id}")->assertNotFound();
        $this->get("/r/{$request->slug}/chunks")->assertStatus(405);
        $this->get('/storage/'.$upload->path)->assertNotFound();
        $this->get("/r/{$request->slug}")->assertInertia(fn ($page) => $page->missing('request.uploads')->missing('uploads'));
    }

    public function test_the_file_limit_counts_finished_and_unfinished_uploads(): void
    {
        $request = $this->request(['max_files' => 2]);
        $this->send($request, 'first', 'first.txt')->assertCreated()->assertJson(['files_left' => 1]);

        // One slot left: one unfinished upload may use it, a second may not start.
        $a = (string) Str::uuid();
        $this->chunk($request, $a, 0, 'aaaa')->assertOk();
        $this->chunk($request, (string) Str::uuid(), 0, 'bbbb')->assertStatus(429);
        $this->chunk($request, $a, 4, 'aaaa')->assertOk();
        $this->finish($request, $a, 'second.txt', 8)->assertCreated()->assertJson(['files_left' => 0]);

        $this->assertSame('full', $request->fresh()->status());
        $this->chunk($request, (string) Str::uuid(), 0, 'cccc')->assertStatus(410);
        $this->get("/r/{$request->slug}")->assertStatus(410);
        $this->assertSame(2, FileRequestUpload::count());
    }

    public function test_the_space_limit_counts_everything_sent_so_far(): void
    {
        config(['site.shares.chunk_kb' => 1024]);
        $request = $this->request(['max_total_mb' => 1, 'max_files' => 5]);
        $block = str_repeat('x', 400 * 1024);

        $a = (string) Str::uuid();
        $b = (string) Str::uuid();
        $this->chunk($request, $a, 0, $block)->assertOk();
        $this->chunk($request, $b, 0, $block)->assertOk();
        // 800 KB is waiting; another 400 KB would go past the 1 MB the request allows.
        $this->chunk($request, $a, 400 * 1024, $block)->assertStatus(413);

        $this->finish($request, $a, 'a.bin', 400 * 1024)->assertCreated();
        $this->finish($request, $b, 'b.bin', 400 * 1024)->assertCreated();
        $this->chunk($request, (string) Str::uuid(), 0, $block)->assertStatus(413);

        $this->get("/r/{$request->slug}")->assertInertia(fn ($page) => $page->where('upload.max_bytes', 1048576 - 800 * 1024));
        $this->assertSame(800 * 1024, (int) FileRequestUpload::sum('size'));
    }

    public function test_one_file_cannot_be_larger_than_the_site_limit(): void
    {
        config(['site.shares.max_file_mb' => 1]);
        $request = $this->request(['max_total_mb' => 50]);

        $this->chunk($request, (string) Str::uuid(), 1048576, 'x')->assertStatus(413);
        $this->chunk($request, (string) Str::uuid(), 0, str_repeat('x', ChunkedUpload::chunkBytes() + 2048))->assertJsonValidationErrors('chunk');
    }

    public function test_an_unfinished_or_borrowed_upload_cannot_be_handed_in(): void
    {
        $request = $this->request();
        $other = $this->request(['title' => 'Other']);
        $id = (string) Str::uuid();
        $this->chunk($request, $id, 0, 'half')->assertOk();

        $this->finish($request, $id, 'a.zip', 8)->assertJsonValidationErrors('file');
        $this->finish($request, (string) Str::uuid(), 'a.zip', 4)->assertJsonValidationErrors('file');
        $this->finish($other, $id, 'a.zip', 4)->assertJsonValidationErrors('file');
        $this->finish($request, '../../x', 'a.zip', 4)->assertJsonValidationErrors('upload_id');
        $this->chunk($request, '../../../.env', 0, 'x')->assertJsonValidationErrors('upload_id');
        $this->assertSame(0, FileRequestUpload::count());

        // An admin's own share upload can't be handed in to a request either.
        $this->actingAs($this->admin);
        $mine = (string) Str::uuid();
        $this->post('/admin/shares/chunks', ['upload_id' => $mine, 'offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk', 'mine')], ['Accept' => 'application/json'])->assertOk();
        auth()->logout();
        $this->finish($request, $mine, 'a.zip', 4)->assertJsonValidationErrors('file');
    }

    public function test_names_and_notes_from_the_sender_are_cleaned_and_limited(): void
    {
        $request = $this->request();

        $this->send($request, 'x', "../../etc/pass\r\nwd")->assertCreated();
        $this->assertSame('passwd', FileRequestUpload::sole()->name);

        $id = (string) Str::uuid();
        $this->chunk($request, $id, 0, 'y')->assertOk();
        $this->finish($request, $id, 'b.txt', 1, ['uploader_name' => str_repeat('n', 81)])->assertJsonValidationErrors('uploader_name');
        $this->finish($request, $id, 'b.txt', 1, ['note' => str_repeat('n', 501)])->assertJsonValidationErrors('note');
        $this->finish($request, $id, str_repeat('n', 251), 1)->assertJsonValidationErrors('file_name');
        $this->finish($request, $id, 'b.txt', 1, ['uploader_name' => '<script>alert(1)</script>'])->assertCreated();
        $this->assertSame('<script>alert(1)</script>', FileRequestUpload::latest('id')->first()->uploader_name, 'Stored as plain text; the pages escape it.');
    }

    public function test_closed_and_expired_requests_stop_accepting_files(): void
    {
        $closed = $this->request(['closed_at' => now()]);
        $expired = $this->request(['expires_at' => now()->subMinute()]);

        foreach ([$closed, $expired] as $request) {
            $this->get("/r/{$request->slug}")->assertStatus(410);
            $this->chunk($request, (string) Str::uuid(), 0, 'x')->assertStatus(410);
            $this->finish($request, (string) Str::uuid(), 'a.txt', 1)->assertStatus(410);
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_request_closed_mid_upload_does_not_accept_the_file(): void
    {
        $request = $this->request();
        $id = (string) Str::uuid();
        $this->chunk($request, $id, 0, 'data')->assertOk();

        $this->actingAs($this->admin)->put("/admin/file-requests/{$request->slug}", ['title' => 'Logo files', 'max_files' => 10, 'max_total_mb' => 1024, 'closed' => true])->assertRedirect();
        auth()->logout();

        $this->finish($request, $id, 'late.txt', 4)->assertStatus(410);
        $this->assertSame(0, FileRequestUpload::count());

        // Reopening it lets the same upload finish.
        $this->actingAs($this->admin)->put("/admin/file-requests/{$request->slug}", ['title' => 'Logo files', 'max_files' => 10, 'max_total_mb' => 1024, 'closed' => false])->assertRedirect();
        auth()->logout();
        $this->finish($request, $id, 'late.txt', 4)->assertCreated();
    }

    public function test_a_password_is_needed_before_anything_can_be_sent(): void
    {
        $request = $this->request(['password' => 'hunter22']);
        $other = $this->request(['title' => 'Other', 'password' => 'different1']);

        $this->get("/r/{$request->slug}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('Share/Locked')
            ->where('kind', 'upload link')
            ->where('action', route('file-request.unlock', $request))
            ->missing('request'));
        $this->chunk($request, (string) Str::uuid(), 0, 'x')->assertForbidden();
        $this->finish($request, (string) Str::uuid(), 'a.txt', 1)->assertForbidden();
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->post("/r/{$request->slug}/unlock", ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post("/r/{$request->slug}/unlock", ['password' => 'hunter22'])->assertRedirect("/r/{$request->slug}");
        $this->get("/r/{$request->slug}")->assertInertia(fn ($page) => $page->component('FileRequest/Show'));
        $this->send($request, 'now allowed', 'ok.txt')->assertCreated();

        $this->chunk($other, (string) Str::uuid(), 0, 'x')->assertForbidden();
        $this->post("/r/{$this->request(['title' => 'Open'])->slug}/unlock", ['password' => 'anything'])->assertSessionHasErrors('password');
    }

    public function test_password_guesses_are_rate_limited(): void
    {
        $request = $this->request(['password' => 'hunter22']);

        for ($i = 0; $i < 10; $i++) {
            $this->post("/r/{$request->slug}/unlock", ['password' => "guess{$i}"], ['X-Forwarded-For' => "203.0.113.{$i}"])->assertSessionHasErrors('password');
        }

        $this->post("/r/{$request->slug}/unlock", ['password' => 'hunter22'])->assertStatus(429);
    }

    public function test_uploads_stop_when_the_disk_is_nearly_full(): void
    {
        config(['site.shares.min_free_mb' => PHP_INT_MAX >> 21]);
        $request = $this->request();

        $this->chunk($request, (string) Str::uuid(), 0, 'x')->assertStatus(507);
        $this->actingAs($this->admin)->post('/admin/shares/chunks', ['upload_id' => (string) Str::uuid(), 'offset' => 0, 'chunk' => UploadedFile::fake()->createWithContent('chunk', 'x')], ['Accept' => 'application/json'])->assertStatus(507);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // --- Received files ------------------------------------------------------------

    public function test_received_files_are_only_ever_downloads_except_real_photos_for_the_thumbnail(): void
    {
        $request = $this->request();
        $this->send($request, '<html><script>alert(document.cookie)</script></html>', 'invoice.html')->assertCreated();
        $this->send($request, '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'logo.svg')->assertCreated();
        $this->send($request, $this->png(), 'photo.png')->assertCreated();
        [$html, $svg, $png] = FileRequestUpload::orderBy('id')->get()->all();

        $this->actingAs($this->admin);

        foreach ([$html, $svg] as $upload) {
            $this->assertFalse($upload->isPhoto());
            foreach (['', '?inline=1'] as $query) {
                $this->get("/admin/file-requests/{$request->slug}/files/{$upload->id}{$query}")->assertOk()
                    ->assertDownload($upload->name)
                    ->assertHeader('Content-Type', 'application/octet-stream')
                    ->assertHeader('X-Content-Type-Options', 'nosniff');
            }
        }

        $this->get("/admin/file-requests/{$request->slug}/files/{$png->id}")->assertDownload('photo.png');
        $this->get("/admin/file-requests/{$request->slug}/files/{$png->id}?inline=1")->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");

        $this->get("/admin/file-requests/{$request->slug}/edit")->assertInertia(fn ($page) => $page
            ->has('request.uploads', 3)
            ->where('request.uploads.0.name', 'photo.png')
            ->where('request.uploads.0.photo', true)
            ->missing('request.uploads.0.path'));
    }

    public function test_a_file_can_only_be_reached_through_its_own_request(): void
    {
        $a = $this->request();
        $b = $this->request(['title' => 'Other']);
        $this->send($a, 'belongs to a', 'a.txt')->assertCreated();
        $upload = FileRequestUpload::sole();

        $this->actingAs($this->admin);
        $this->get("/admin/file-requests/{$b->slug}/files/{$upload->id}")->assertNotFound();
        $this->delete("/admin/file-requests/{$b->slug}/files/{$upload->id}")->assertNotFound();
        $this->assertTrue(Storage::disk('local')->exists($upload->path));
    }

    public function test_deleting_a_file_or_a_request_removes_the_files_from_disk(): void
    {
        $request = $this->request();
        $keep = $this->request(['title' => 'Keep']);
        $this->send($request, 'one', 'one.txt')->assertCreated();
        $this->send($request, 'two', 'two.txt')->assertCreated();
        $this->send($keep, 'kept', 'kept.txt')->assertCreated();
        [$one, $two, $kept] = FileRequestUpload::orderBy('id')->get()->all();

        $this->actingAs($this->admin);
        $this->delete("/admin/file-requests/{$request->slug}/files/{$one->id}")->assertRedirect();
        $this->assertFalse(Storage::disk('local')->exists($one->path));
        $this->assertTrue(Storage::disk('local')->exists($two->path));

        $this->delete("/admin/file-requests/{$request->slug}")->assertRedirect('/admin/file-requests');
        $this->assertFalse(Storage::disk('local')->exists($two->path));
        $this->assertFalse(Storage::disk('local')->exists($request->directory()));
        $this->assertTrue(Storage::disk('local')->exists($kept->path));
        $this->assertSame(1, FileRequestUpload::count());

        auth()->logout();
        $this->get("/r/{$request->slug}")->assertNotFound();
    }

    public function test_the_list_shows_what_each_request_has_received(): void
    {
        $request = $this->request(['max_files' => 4]);
        $this->send($request, 'abcde', 'a.txt')->assertCreated();
        $this->send($request, 'fgh', 'b.txt')->assertCreated();
        $this->request(['title' => 'Expired', 'expires_at' => now()->subDay()]);

        $this->actingAs($this->admin)->get('/admin/file-requests')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Admin/FileRequests/Index')
            ->where('stored_bytes', 8)
            ->where('requests.data.0.title', 'Expired')
            ->where('requests.data.0.status', 'expired')
            ->where('requests.data.1.files', 2)
            ->where('requests.data.1.max_files', 4)
            ->where('requests.data.1.bytes', 8)
            ->where('requests.data.1.status', 'open'));
    }

    // --- Alerts --------------------------------------------------------------------

    public function test_discord_is_told_once_when_files_arrive(): void
    {
        $this->settings(['discord_webhook_url' => self::HOOK]);
        Http::fake(['discord.com/*' => Http::response()]);
        $request = $this->request();

        $this->send($request, 'one', 'one.txt', ['uploader_name' => 'Dana'])->assertCreated();
        $this->send($request, 'two', 'two.txt')->assertCreated();
        $this->send($request, 'three', 'three.txt')->assertCreated();

        Http::assertSentCount(1);
        Http::assertSent(fn (OutgoingRequest $r) => $r->url() === self::HOOK
            && str_contains($r['embeds'][0]['title'], 'Logo files')
            && str_contains($r['embeds'][0]['description'], 'Dana sent one.txt')
            && str_contains($r['embeds'][0]['url'], "/admin/file-requests/{$request->slug}/edit"));

        // Later the same day, the next batch alerts again.
        $this->travel(11)->minutes();
        $this->send($request, 'four', 'four.txt')->assertCreated();
        Http::assertSentCount(2);
    }

    public function test_the_alert_can_be_switched_off(): void
    {
        $this->settings(['discord_webhook_url' => self::HOOK, 'notify_file_requests' => false]);
        Http::fake(['discord.com/*' => Http::response()]);

        $this->send($this->request(), 'quiet', 'quiet.txt')->assertCreated();

        Http::assertNothingSent();
    }
}
