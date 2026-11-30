<?php

namespace Tests\Feature;

use App\Models\PlaytestSignup;
use App\Support\PlaytestTerms;
use App\Support\Retention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlaytestSignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->settings(['discord_webhook_url' => null]);
    }

    private function form(array $overrides = []): array
    {
        return array_merge(['name' => 'Tom Ormerod', 'email' => 'tom@example.com', 'discord' => 'fieldgrey_14', 'terms' => true], $overrides);
    }

    private function signup(array $attributes = []): PlaytestSignup
    {
        return PlaytestSignup::create(['name' => 'Tom Ormerod', 'email' => 'tom@example.com', 'discord' => 'fieldgrey_14', 'terms_version' => PlaytestTerms::VERSION, 'terms_accepted_at' => now(), ...$attributes]);
    }

    public function test_signing_up_records_the_details_and_the_terms_agreed_to(): void
    {
        $this->get('/fields-of-sorrow')->assertInertia(fn ($page) => $page->where('playtest.open', true));

        $this->post('/fields-of-sorrow/playtest', $this->form(['name' => "  Tom   <b>Ormerod</b>\n", 'email' => ' Tom@Example.com ', 'discord' => '@fieldgrey_14']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $signup = PlaytestSignup::sole();
        $this->assertSame('Tom bOrmerod/b', $signup->name);
        $this->assertSame('tom@example.com', $signup->email);
        $this->assertSame('fieldgrey_14', $signup->discord);
        $this->assertSame(PlaytestTerms::VERSION, $signup->terms_version);
        $this->assertNotNull($signup->terms_accepted_at);
    }

    public function test_nobody_is_signed_up_without_agreeing_to_the_terms(): void
    {
        $this->post('/fields-of-sorrow/playtest', $this->form(['terms' => false]))->assertSessionHasErrors('terms');
        $this->post('/fields-of-sorrow/playtest', collect($this->form())->except('terms')->all())->assertSessionHasErrors('terms');

        $this->assertSame(0, PlaytestSignup::count());
    }

    public function test_name_email_and_discord_are_all_required_and_checked(): void
    {
        $this->post('/fields-of-sorrow/playtest', ['terms' => true])->assertSessionHasErrors(['name', 'email', 'discord']);
        $this->post('/fields-of-sorrow/playtest', $this->form(['email' => 'not-an-email']))->assertSessionHasErrors('email');
        $this->post('/fields-of-sorrow/playtest', $this->form(['discord' => 'Display Name With Spaces']))->assertSessionHasErrors('discord');
        $this->post('/fields-of-sorrow/playtest', $this->form(['discord' => 'x']))->assertSessionHasErrors('discord');

        $this->assertSame(0, PlaytestSignup::count());
    }

    public function test_signing_up_twice_with_the_same_email_keeps_one_entry(): void
    {
        $this->post('/fields-of-sorrow/playtest', $this->form());
        $this->post('/fields-of-sorrow/playtest', $this->form(['name' => 'Someone Else', 'email' => 'TOM@example.com', 'discord' => 'another.name']))
            ->assertSessionHasNoErrors();

        $signup = PlaytestSignup::sole();
        $this->assertSame('Tom Ormerod', $signup->name);
        $this->assertSame('fieldgrey_14', $signup->discord);
    }

    public function test_bots_filling_the_hidden_field_are_turned_away(): void
    {
        $this->post('/fields-of-sorrow/playtest', $this->form(['website' => 'https://spam.example']))->assertSessionHasErrors('website');

        $this->assertSame(0, PlaytestSignup::count());
    }

    public function test_sign_ups_can_be_closed(): void
    {
        $this->settings(['fos_playtest_open' => '0']);

        $this->get('/fields-of-sorrow')->assertInertia(fn ($page) => $page->where('playtest.open', false));
        $this->post('/fields-of-sorrow/playtest', $this->form())->assertSessionHasErrors('terms');

        $this->assertSame(0, PlaytestSignup::count());
    }

    public function test_terms_page_sets_out_the_confidentiality_rule(): void
    {
        $this->settings(['legal_name' => 'Jane Example', 'legal_jurisdiction' => 'Scotland']);

        $this->get('/fields-of-sorrow/playtest-terms')->assertOk()
            ->assertSee('Playtest terms · Fields of Sorrow')
            ->assertInertia(fn ($page) => $page->component('FieldsOfSorrow/PlaytestTerms')
                ->where('version', PlaytestTerms::VERSION)
                ->where('studio', 'Jane Example')
                ->where('clauses.2.title', 'Keep it to yourself')
                ->where('clauses.2.body.1', fn (string $text) => str_contains($text, 'You must not share any of it with anyone'))
                ->where('clauses.8.body.0', 'These terms are governed by the law of Scotland.'));
    }

    public function test_admin_can_list_export_and_remove_sign_ups(): void
    {
        $signup = $this->signup();
        $this->signup(['name' => '=HYPERLINK("https://evil.example")', 'email' => 'second@example.com', 'discord' => 'second.one']);

        $this->get('/admin/playtest')->assertRedirect('/admin/login');
        $this->get('/admin/playtest/export')->assertRedirect('/admin/login');
        $this->delete("/admin/playtest/{$signup->id}")->assertRedirect('/admin/login');

        $this->actingAs($this->admin());

        $this->get('/admin/playtest')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Playtest/Index')
                ->where('total', 2)
                ->has('signups.data', 2)
                ->where('signups.data.1.email', 'tom@example.com')
                ->where('signups.data.1.discord', 'fieldgrey_14'));

        $csv = $this->get('/admin/playtest/export')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8')->streamedContent();
        $this->assertStringContainsString('Name,Email,Discord', $csv);
        $this->assertStringContainsString('"Tom Ormerod",tom@example.com,fieldgrey_14', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv, 'formula cells are neutralised');

        $this->delete("/admin/playtest/{$signup->id}")->assertSessionHas('success');
        $this->assertModelMissing($signup);
        $this->get('/admin/settings/fields_of_sorrow')->assertOk();
    }

    public function test_old_sign_ups_are_deleted_after_the_retention_period(): void
    {
        $old = $this->signup();
        $old->forceFill(['created_at' => now()->subMonths(Retention::PLAYTEST_SIGNUP_MONTHS + 1)])->save();
        $recent = $this->signup(['email' => 'recent@example.com']);

        $this->artisan('privacy:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }
}
