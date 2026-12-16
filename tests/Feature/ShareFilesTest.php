<?php

namespace Tests\Feature;

use App\Enums\ShareType;
use App\Models\Share;
use App\Models\User;
use App\Support\ChunkedUpload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ShareFilesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = $this->admin();
    }

    /** Upload $contents in pieces as the admin and create the share, as the browser does. */
    private function share(string $contents, string $name, array $options = [], int $pieces = 3): Share
    {
        $this->actingAs($this->admin);
        $uploadId = (string) Str::uuid();
        $offset = 0;

        foreach (str_split($contents, max(1, (int) ceil(strlen($contents) / $pieces))) as $piece) {
            $this->chunk($uploadId, $offset, $piece)->assertOk()->assertJson(['received' => $offset += strlen($piece)]);
        }

        $this->postJson('/admin/shares', ['type' => 'file', 'upload_id' => $uploadId, 'file_name' => $name, 'file_size' => strlen($contents), ...$options])
            ->assertCreated()
            ->assertJsonStructure(['url', 'edit_url']);

        $this->asGuest();

        return Share::latest('id')->firstOrFail();
    }

    private function chunk(string $uploadId, int $offset, string $bytes): TestResponse
    {
        return $this->post('/admin/shares/chunks', [
            'upload_id' => $uploadId,
            'offset' => $offset,
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $bytes),
        ], ['Accept' => 'application/json']);
    }

    private function asGuest(): void
    {
        auth()->logout();
        $this->flushSession();
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(40, 30));

        return ob_get_clean();
    }

    private function body(TestResponse $response): string
    {
        return file_get_contents($response->baseResponse->getFile()->getPathname());
    }

    public function test_a_file_uploaded_in_pieces_becomes_a_share_with_its_own_link(): void
    {
        $contents = random_bytes(5000);
        $share = $this->share($contents, 'build-v1.zip', ['title' => 'Playtest build', 'max_downloads' => 5, 'expiry' => '1w']);

        $this->assertSame(ShareType::File, $share->type);
        $this->assertSame('build-v1.zip', $share->file_name);
        $this->assertSame(5000, $share->file_size);
        $this->assertSame(5, $share->max_downloads);
        $this->assertSame(12, strlen($share->slug));
        $this->assertTrue($share->expires_at->between(now()->addDays(6), now()->addDays(8)));
        $this->assertSame($contents, Storage::disk('local')->get($share->file_path));
        $this->assertSame([], Storage::disk('local')->allFiles(ChunkedUpload::DIR), 'The part file is handed to the share, not copied.');

        $this->get("/s/{$share->slug}")->assertOk()->assertInertia(fn ($page) => $page
            ->component('Share/File')
            ->where('share.name', 'build-v1.zip')
            ->where('share.title', 'Playtest build')
            ->where('share.photo', false)
            ->where('share.downloads_left', 5)
            ->missing('share.file_path'));

        $download = $this->get("/s/{$share->slug}/file")->assertOk()->assertDownload('build-v1.zip')
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($contents, $this->body($download));
        $this->assertSame(1, $share->fresh()->downloads);
    }

    public function test_every_file_gets_a_different_link(): void
    {
        $a = $this->share('one', 'a.txt');
        $b = $this->share('two', 'b.txt');

        $this->assertNotSame($a->slug, $b->slug);
        $this->assertNotSame($a->file_path, $b->file_path);
        $this->assertSame('two', $this->body($this->get("/s/{$b->slug}/file")));
    }

    public function test_pieces_must_arrive_in_order_and_a_repeat_is_not_appended_twice(): void
    {
        $this->actingAs($this->admin);
        $id = (string) Str::uuid();

        $this->chunk($id, 0, 'aaaa')->assertOk()->assertJson(['received' => 4]);
        $this->chunk($id, 0, 'aaaa')->assertStatus(409)->assertJson(['received' => 4]);
        $this->chunk($id, 9, 'cccc')->assertStatus(409)->assertJson(['received' => 4]);
        $this->chunk($id, 4, 'bbbb')->assertOk()->assertJson(['received' => 8]);

        $this->assertSame('aaaabbbb', Storage::disk('local')->get(app(ChunkedUpload::class)->relativePath($this->admin->id, $id)));
    }

    public function test_an_unfinished_upload_cannot_become_a_share(): void
    {
        $this->actingAs($this->admin);
        $id = (string) Str::uuid();
        $this->chunk($id, 0, 'half')->assertOk();

        $this->postJson('/admin/shares', ['type' => 'file', 'upload_id' => $id, 'file_name' => 'a.zip', 'file_size' => 8])->assertJsonValidationErrors('file');
        $this->postJson('/admin/shares', ['type' => 'file', 'upload_id' => (string) Str::uuid(), 'file_name' => 'a.zip', 'file_size' => 4])->assertJsonValidationErrors('file');
        $this->postJson('/admin/shares', ['type' => 'file', 'file_name' => 'a.zip', 'file_size' => 4])->assertJsonValidationErrors('upload_id');
        $this->assertSame(0, Share::count());
    }

    public function test_upload_ids_cannot_escape_the_upload_folder(): void
    {
        $this->actingAs($this->admin);

        foreach (['../../evil', '../../../.env', 'a/b', str_repeat('a', 36)] as $id) {
            $this->chunk($id, 0, 'x')->assertJsonValidationErrors('upload_id');
            $this->postJson('/admin/shares', ['type' => 'file', 'upload_id' => $id, 'file_name' => 'a', 'file_size' => 1])->assertJsonValidationErrors('upload_id');
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_files_over_the_size_limit_and_oversized_pieces_are_refused(): void
    {
        config(['site.shares.max_file_mb' => 1, 'site.shares.chunk_kb' => 64]);
        $this->actingAs($this->admin);
        $id = (string) Str::uuid();

        $this->chunk($id, 1048576, 'x')->assertStatus(413);
        $this->chunk($id, 0, str_repeat('x', 70 * 1024))->assertJsonValidationErrors('chunk');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_admins_can_upload(): void
    {
        $id = (string) Str::uuid();
        $this->chunk($id, 0, 'x')->assertUnauthorized();
        $this->postJson('/admin/shares', ['type' => 'file', 'upload_id' => $id, 'file_name' => 'a', 'file_size' => 1])->assertUnauthorized();

        $this->actingAs(User::create(['name' => 'Visitor', 'discord_id' => '222222222222222222', 'discord_username' => 'visitor', 'is_admin' => false]));
        $this->chunk($id, 0, 'x')->assertRedirect();
        $this->assertGuest();

        // A stale is_admin flag is not enough once the Discord ID is off the allowlist.
        $this->actingAs(User::create(['name' => 'Former', 'discord_id' => '333333333333333333', 'discord_username' => 'former', 'is_admin' => true]));
        $this->chunk($id, 0, 'x')->assertRedirect();

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_one_admins_upload_cannot_be_claimed_with_another_admins_id(): void
    {
        config(['site.admin_discord_ids' => ['111111111111111111', '444444444444444444']]);
        $other = User::create(['name' => 'Other', 'discord_id' => '444444444444444444', 'discord_username' => 'other', 'is_admin' => true]);

        $this->actingAs($this->admin);
        $id = (string) Str::uuid();
        $this->chunk($id, 0, 'mine')->assertOk();

        $this->actingAs($other);
        $this->postJson('/admin/shares', ['type' => 'file', 'upload_id' => $id, 'file_name' => 'a', 'file_size' => 4])->assertJsonValidationErrors('file');
    }

    public function test_photos_get_a_viewer_and_are_shown_inline(): void
    {
        $png = $this->png();
        $share = $this->share($png, 'holiday.png');

        $this->assertSame(ShareType::Image, $share->type);
        $this->assertSame('image/png', $share->file_mime);

        $this->get("/s/{$share->slug}")->assertOk()->assertInertia(fn ($page) => $page->component('Share/File')->where('share.photo', true));

        $inline = $this->get("/s/{$share->slug}/file")->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringStartsWith('inline', (string) $inline->headers->get('Content-Disposition', 'inline'));
        $this->assertSame($png, $this->body($inline));

        $this->get("/s/{$share->slug}/file?download=1")->assertDownload('holiday.png')->assertHeader('Content-Type', 'application/octet-stream');
    }

    public function test_files_that_could_run_in_a_browser_are_only_ever_downloads(): void
    {
        $payloads = [
            'logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(document.cookie)"><script>alert(1)</script></svg>',
            'page.html' => '<!doctype html><html><body><script>alert(document.cookie)</script></body></html>',
            'fake.png' => '<html><script>alert(1)</script></html>',
        ];

        foreach ($payloads as $name => $contents) {
            $share = $this->share($contents, $name);

            $this->assertSame(ShareType::File, $share->type, "{$name} must not be treated as a photo.");
            $this->get("/s/{$share->slug}/file")->assertOk()->assertDownload($name)
                ->assertHeader('Content-Type', 'application/octet-stream')
                ->assertHeader('X-Content-Type-Options', 'nosniff');
        }
    }

    public function test_an_image_with_markup_hidden_inside_is_still_only_ever_served_as_an_image(): void
    {
        $share = $this->share('GIF89a<script>alert(document.cookie)</script>', 'polyglot.html');

        $this->get("/s/{$share->slug}/file")->assertOk()
            ->assertHeader('Content-Type', 'image/gif')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    public function test_uploaded_names_cannot_carry_paths_or_header_tricks(): void
    {
        $this->assertSame('passwd', ChunkedUpload::safeFileName('../../etc/passwd'));
        $this->assertSame('evil.exe', ChunkedUpload::safeFileName('C:\\Users\\me\\evil.exe'));
        $this->assertSame('a.zipX-Evil: 1', ChunkedUpload::safeFileName("a.zip\r\nX-Evil: 1"));
        $this->assertSame('download', ChunkedUpload::safeFileName('../..'));
        $this->assertSame('download', ChunkedUpload::safeFileName(''));

        $share = $this->share('x', "../../we\"ird\r\nSet-Cookie: a=b.zip");
        $this->assertStringNotContainsString('/', $share->file_name);
        $this->assertStringStartsWith('shares/', $share->file_path);
        $this->assertStringNotContainsString('ird', $share->file_path, 'The stored name is random, never the uploaded one.');

        $response = $this->get("/s/{$share->slug}/file")->assertOk();
        $this->assertNull($response->headers->get('Set-Cookie-Injected'));
        $this->assertStringNotContainsString("\n", $response->headers->get('Content-Disposition'));
    }

    public function test_the_download_limit_stops_the_link_once_it_is_reached(): void
    {
        $share = $this->share('limited', 'limited.zip', ['max_downloads' => 2]);

        $this->get("/s/{$share->slug}/file")->assertOk();
        $this->get("/s/{$share->slug}")->assertInertia(fn ($page) => $page->where('share.downloads_left', 1));
        $this->get("/s/{$share->slug}/file")->assertOk();

        $this->get("/s/{$share->slug}/file")->assertStatus(410);
        $this->get("/s/{$share->slug}/file?download=1")->assertStatus(410);
        $this->head("/s/{$share->slug}/file")->assertStatus(410);
        $this->get("/s/{$share->slug}", ['Range' => 'bytes=1-'])->assertStatus(410);
        $this->get("/s/{$share->slug}")->assertStatus(410);
        $this->assertSame(2, $share->fresh()->downloads);
        $this->assertTrue(Storage::disk('local')->exists($share->file_path), 'The file is kept so the limit can be raised.');
    }

    public function test_raising_the_limit_switches_the_link_back_on(): void
    {
        $share = $this->share('again', 'again.zip', ['max_downloads' => 1]);
        $this->get("/s/{$share->slug}/file")->assertOk();
        $this->get("/s/{$share->slug}/file")->assertStatus(410);

        $this->actingAs($this->admin)->put("/admin/shares/{$share->slug}", ['max_downloads' => 3])->assertRedirect();
        $this->asGuest();

        $this->get("/s/{$share->slug}/file")->assertOk();
        $this->assertSame(2, $share->fresh()->downloads);
    }

    public function test_the_limit_cannot_be_beaten_by_simultaneous_downloads(): void
    {
        $share = $this->share('race', 'race.zip', ['max_downloads' => 1]);
        $first = Share::find($share->id);
        $second = Share::find($share->id);

        $this->assertTrue($first->claimDownload());
        $this->assertFalse($second->claimDownload(), 'A copy loaded before the first download must still be refused.');
        $this->assertSame(1, $share->fresh()->downloads);
    }

    public function test_head_requests_and_the_admins_own_downloads_are_not_counted(): void
    {
        $share = $this->share('mine', 'mine.zip', ['max_downloads' => 1]);

        $this->head("/s/{$share->slug}/file")->assertOk();
        $this->actingAs($this->admin)->get("/s/{$share->slug}/file")->assertOk();
        $this->get("/s/{$share->slug}")->assertOk();
        $this->assertSame(0, $share->fresh()->downloads);
        $this->assertSame(0, $share->fresh()->views);

        $this->asGuest();
        $this->get("/s/{$share->slug}/file")->assertOk();
        $this->assertSame(1, $share->fresh()->downloads);

        // The admin can still open it after the limit, to check or raise it.
        $this->actingAs($this->admin)->get("/s/{$share->slug}")->assertOk();
        $this->get("/s/{$share->slug}/file")->assertOk();
    }

    public function test_a_former_admin_is_treated_as_a_visitor(): void
    {
        $share = $this->share('secret', 'secret.zip', ['password' => 'hunter22', 'max_downloads' => 1]);
        $former = User::create(['name' => 'Former', 'discord_id' => '333333333333333333', 'discord_username' => 'former', 'is_admin' => true]);

        $this->actingAs($former)->get("/s/{$share->slug}/file")->assertForbidden();
        $this->get("/s/{$share->slug}")->assertInertia(fn ($page) => $page->component('Share/Locked'));
    }

    public function test_resuming_a_download_is_not_counted_again_but_a_fresh_ranged_request_is(): void
    {
        $share = $this->share('0123456789', 'big.zip', ['max_downloads' => 2]);

        $this->get("/s/{$share->slug}/file")->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $resumed = $this->get("/s/{$share->slug}/file", ['Range' => 'bytes=4-'])->assertStatus(206);
        $this->assertSame('bytes 4-9/10', $resumed->headers->get('Content-Range'));
        $this->assertSame(1, $share->fresh()->downloads);

        // No earlier download in this session, so a ranged request is a new download.
        $this->flushSession();
        $this->get("/s/{$share->slug}/file", ['Range' => 'bytes=4-'])->assertStatus(206);
        $this->assertSame(2, $share->fresh()->downloads);

        $this->flushSession();
        $this->get("/s/{$share->slug}/file", ['Range' => 'bytes=1-'])->assertStatus(410);
        $this->get("/s/{$share->slug}/file", ['Range' => 'bytes=0-0'])->assertStatus(410);
    }

    public function test_a_password_protects_the_file_as_well_as_the_page(): void
    {
        $share = $this->share('secret', 'secret.zip', ['password' => 'hunter22']);

        $this->assertNotSame('hunter22', $share->password);
        $this->get("/s/{$share->slug}")->assertInertia(fn ($page) => $page->component('Share/Locked')->where('kind', 'file')->missing('share'));
        $this->get("/s/{$share->slug}/file")->assertForbidden();
        $this->get("/s/{$share->slug}/file?download=1")->assertForbidden();
        $this->head("/s/{$share->slug}/file")->assertForbidden();
        $this->assertSame(0, $share->fresh()->downloads);

        $this->post("/s/{$share->slug}/unlock", ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post("/s/{$share->slug}/unlock", ['password' => 'hunter22'])->assertRedirect("/s/{$share->slug}");
        $this->get("/s/{$share->slug}/file")->assertOk();

        // Unlocking one share does not unlock another.
        $other = $this->share('other', 'other.zip', ['password' => 'different1']);
        $this->post("/s/{$share->slug}/unlock", ['password' => 'hunter22']);
        $this->get("/s/{$other->slug}/file")->assertForbidden();
    }

    public function test_a_share_without_a_password_cannot_be_unlocked_with_an_empty_hash(): void
    {
        $share = $this->share('open', 'open.zip');

        $this->post("/s/{$share->slug}/unlock", ['password' => 'anything'])->assertSessionHasErrors('password');
    }

    public function test_expired_files_stop_working_and_are_deleted_from_disk_when_pruned(): void
    {
        $share = $this->share('old', 'old.zip');
        $keep = $this->share('new', 'new.zip', ['expiry' => '1w']);
        $share->update(['expires_at' => now()->subDays(2)]);

        $this->get("/s/{$share->slug}")->assertStatus(410);
        $this->get("/s/{$share->slug}/file")->assertStatus(410);
        $this->assertTrue(Storage::disk('local')->exists($share->file_path));

        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();

        $this->assertNull($share->fresh());
        $this->assertFalse(Storage::disk('local')->exists($share->file_path));
        $this->assertTrue(Storage::disk('local')->exists($keep->file_path));
    }

    public function test_shares_that_hit_their_limit_are_deleted_a_week_later(): void
    {
        $used = $this->share('used', 'used.zip', ['max_downloads' => 1]);
        $unused = $this->share('unused', 'unused.zip', ['max_downloads' => 1]);
        $unlimited = $this->share('unlimited', 'unlimited.zip');

        $this->assertNull($used->exhausted_at);
        $this->get("/s/{$used->slug}/file")->assertOk();
        $this->get("/s/{$unlimited->slug}/file")->assertOk();
        $this->assertNotNull($used->fresh()->exhausted_at);
        $this->assertNull($unlimited->fresh()->exhausted_at);
        $this->assertTrue($used->fresh()->deletesAt()->between(now()->addDays(6), now()->addDays(8)));

        $this->travel(6)->days();
        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();
        $this->assertNotNull($used->fresh(), 'Still inside the grace period.');

        $this->travel(2)->days();
        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();

        $this->assertNull($used->fresh());
        $this->assertFalse(Storage::disk('local')->exists($used->file_path));
        $this->assertNotNull($unused->fresh());
        $this->assertNotNull($unlimited->fresh());
        $this->assertTrue(Storage::disk('local')->exists($unused->file_path));
    }

    public function test_the_grace_period_can_be_changed(): void
    {
        config(['site.shares.delete_used_after_days' => 2]);
        $used = $this->share('used', 'used.zip', ['max_downloads' => 1]);
        $this->get("/s/{$used->slug}/file")->assertOk();

        $this->travel(3)->days();
        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();

        $this->assertNull($used->fresh());
    }

    public function test_shares_marked_do_not_delete_are_never_auto_deleted(): void
    {
        $used = $this->share('used', 'used.zip', ['max_downloads' => 1, 'keep' => true]);
        $expired = $this->share('expired', 'expired.zip', ['expiry' => '1h', 'keep' => true]);
        $text = Share::create(['content' => 'notes', 'keep' => true, 'expires_at' => now()->addHour()]);
        $this->assertTrue($used->keep);
        $this->get("/s/{$used->slug}/file")->assertOk();

        $this->travel(60)->days();
        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();

        foreach ([$used, $expired, $text] as $share) {
            $this->assertNotNull($share->fresh());
            $this->assertNull($share->fresh()->deletesAt());
        }
        $this->assertTrue(Storage::disk('local')->exists($used->file_path));
        $this->assertTrue(Storage::disk('local')->exists($expired->file_path));

        // Kept, but the links still do not work.
        $this->get("/s/{$used->slug}/file")->assertStatus(410);
        $this->get("/s/{$expired->slug}")->assertStatus(410);

        // Taking the mark off lets the next clean-up remove them.
        $this->actingAs($this->admin)->put("/admin/shares/{$used->slug}", ['max_downloads' => 1, 'keep' => false])->assertSessionHasNoErrors();
        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();
        $this->assertNull($used->fresh());
        $this->assertNotNull($expired->fresh());
    }

    public function test_raising_the_limit_cancels_the_pending_deletion(): void
    {
        $share = $this->share('again', 'again.zip', ['max_downloads' => 1]);
        $this->get("/s/{$share->slug}/file")->assertOk();
        $this->travel(6)->days();

        $this->actingAs($this->admin)->put("/admin/shares/{$share->slug}", ['max_downloads' => 5])->assertSessionHasNoErrors();
        $this->assertNull($share->fresh()->exhausted_at);
        $this->assertNull($share->fresh()->deletesAt());

        $this->travel(30)->days();
        $this->artisan('model:prune', ['--model' => [Share::class]])->assertSuccessful();
        $this->assertNotNull($share->fresh());

        // Lowering it back below what has been downloaded starts the clock again from now.
        $this->put("/admin/shares/{$share->slug}", ['max_downloads' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($share->fresh()->exhausted_at->isToday());
    }

    public function test_the_admin_list_says_when_a_share_will_be_deleted(): void
    {
        $used = $this->share('used', 'used.zip', ['max_downloads' => 1]);
        $kept = $this->share('kept', 'kept.zip', ['max_downloads' => 1, 'keep' => true]);
        $this->get("/s/{$used->slug}/file")->assertOk();
        $this->get("/s/{$kept->slug}/file")->assertOk();

        $this->actingAs($this->admin)->get('/admin/shares')->assertInertia(fn ($page) => $page
            ->where('shares.data.0.keep', true)
            ->where('shares.data.0.deletes_at', null)
            ->where('shares.data.1.keep', false)
            ->where('shares.data.1.deletes_at', $used->fresh()->deletesAt()->toIso8601String()));

        $this->get("/admin/shares/{$used->slug}/edit")->assertInertia(fn ($page) => $page->where('share.keep', false)->where('delete_used_after_days', 7)->has('share.deletes_at'));
    }

    public function test_deleting_a_share_deletes_its_file(): void
    {
        $share = $this->share('bye', 'bye.zip');

        $this->actingAs($this->admin)->delete("/admin/shares/{$share->slug}")->assertRedirect('/admin/shares');

        $this->assertFalse(Storage::disk('local')->exists($share->file_path));
        $this->asGuest();
        $this->get("/s/{$share->slug}")->assertNotFound();
        $this->get("/s/{$share->slug}/file")->assertNotFound();
    }

    public function test_abandoned_uploads_are_cleaned_up(): void
    {
        $this->actingAs($this->admin);
        $old = (string) Str::uuid();
        $recent = (string) Str::uuid();
        $this->chunk($old, 0, 'old')->assertOk();
        $this->chunk($recent, 0, 'recent')->assertOk();

        $uploads = app(ChunkedUpload::class);
        touch(Storage::disk('local')->path($uploads->relativePath($this->admin->id, $old)), now()->subDays(2)->timestamp);

        $this->assertSame(1, $uploads->pruneStale());
        $this->assertSame(0, $uploads->size($this->admin->id, $old));
        $this->assertSame(6, $uploads->size($this->admin->id, $recent));
    }

    public function test_text_and_file_shares_keep_to_their_own_routes(): void
    {
        $file = $this->share('data', 'data.bin');
        $text = Share::create(['content' => 'print("hi")', 'language' => 'lua', 'max_downloads' => 1, 'downloads' => 1]);

        $this->get("/s/{$file->slug}/raw")->assertNotFound();
        $this->get("/s/{$text->slug}/file")->assertNotFound();
    }

    public function test_the_admin_pages_show_file_shares(): void
    {
        $share = $this->share($this->png(), 'shot.png', ['max_downloads' => 4]);
        $this->actingAs($this->admin);

        $this->get('/admin/shares')->assertOk()->assertInertia(fn ($page) => $page
            ->where('shares.data.0.type', 'image')
            ->where('shares.data.0.title', 'shot.png')
            ->where('shares.data.0.max_downloads', 4)
            ->where('stored_bytes', $share->file_size)
            ->missing('shares.data.0.file_path'));

        $this->get("/admin/shares/{$share->slug}/edit")->assertOk()->assertInertia(fn ($page) => $page
            ->where('share.type', 'image')
            ->where('share.file.name', 'shot.png')
            ->where('share.file.missing', false)
            ->where('share.raw_url', null)
            ->missing('share.file_path')
            ->has('upload.chunk_bytes'));

        $this->put("/admin/shares/{$share->slug}", ['title' => 'Screenshot', 'max_downloads' => 0])->assertSessionHasErrors('max_downloads');
        $this->put("/admin/shares/{$share->slug}", ['title' => 'Screenshot', 'max_downloads' => null, 'content' => 'ignored'])->assertSessionHasNoErrors();
        $this->assertSame('Screenshot', $share->fresh()->title);
        $this->assertNull($share->fresh()->max_downloads);
        $this->assertNull($share->fresh()->content);
    }
}
