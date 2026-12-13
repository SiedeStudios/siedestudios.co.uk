<?php

namespace Tests\Feature;

use App\Enums\DonationStatus;
use App\Enums\InvoiceStatus;
use App\Enums\ProjectStatus;
use App\Models\Donation;
use App\Models\Invoice;
use App\Models\IpnLog;
use App\Models\Project;
use App\Models\Share;
use App\Models\User;
use App\Services\PayPal\IpnListener;
use App\Services\ProductionFund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Regression tests for the issues found in the December 2026 security review. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->settings(['paypal_email' => 'payments@siedestudios.co.uk', 'paypal_sandbox' => false, 'discord_webhook_url' => null]);
    }

    protected function tearDown(): void
    {
        // Symfony keeps trusted hosts in static state, which would leak into the next test.
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    private function formerAdmin(): User
    {
        return User::create(['name' => 'Former', 'discord_id' => '333333333333333333', 'discord_username' => 'former', 'is_admin' => true]);
    }

    private function postIpn(array $fields)
    {
        return $this->call('POST', '/paypal/ipn', [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], IpnListener::encode($fields));
    }

    // --- Client IP and rate limits -------------------------------------------------

    public function test_a_visitor_cannot_choose_their_own_ip_address(): void
    {
        Route::middleware('web')->get('/_test/ip', fn (Request $request) => $request->ip());

        $this->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])->assertContent('127.0.0.1');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9'])->assertContent('198.51.100.7');
    }

    public function test_the_real_visitor_ip_is_used_behind_cloudflare(): void
    {
        Route::middleware('web')->get('/_test/ip', fn (Request $request) => $request->ip().'|'.($request->isSecure() ? 'https' : 'http'));

        $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
            ->get('/_test/ip', ['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
            ->assertContent('203.0.113.9|https');

        // A visitor who prepends a made-up address still gets the one Cloudflare saw.
        $this->withServerVariables(['REMOTE_ADDR' => '2606:4700::1'])
            ->get('/_test/ip', ['X-Forwarded-For' => '10.0.0.1, 203.0.113.9'])
            ->assertSee('203.0.113.9|');
    }

    public function test_trusted_proxies_can_be_overridden_or_switched_off(): void
    {
        $load = function (?string $value): array {
            $value === null ? putenv('TRUSTED_PROXIES') : putenv("TRUSTED_PROXIES={$value}");
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);

            return (require config_path('trustedproxy.php'))['proxies'];
        };

        try {
            $this->assertContains('173.245.48.0/20', $load(null));
            $this->assertNotContains('*', $load(null));
            $this->assertSame([], $load('none'));
            $this->assertSame(['10.0.0.1', '10.0.0.0/8'], $load('10.0.0.1, 10.0.0.0/8'));
        } finally {
            putenv('TRUSTED_PROXIES');
        }
    }

    public function test_spoofed_forwarding_headers_do_not_get_past_the_password_throttle(): void
    {
        $share = Share::create(['content' => 'secret', 'password' => 'correct horse']);

        for ($i = 1; $i <= 10; $i++) {
            $this->post("/s/{$share->slug}/unlock", ['password' => "guess{$i}"], ['X-Forwarded-For' => "203.0.113.{$i}"])->assertSessionHasErrors('password');
        }

        $this->post("/s/{$share->slug}/unlock", ['password' => 'correct horse'], ['X-Forwarded-For' => '203.0.113.99'])->assertStatus(429);
    }

    public function test_share_links_cannot_be_guessed_at_speed(): void
    {
        for ($i = 0; $i < 90; $i++) {
            $this->get('/s/'.str_pad((string) $i, 12, 'a'))->assertNotFound();
        }

        $this->get('/s/aaaaaaaaaaaa')->assertStatus(429);
    }

    public function test_invoice_references_cannot_be_guessed_at_speed(): void
    {
        Invoice::create(['reference' => 'SS-2612-REAL01', 'client_name' => 'Private Client', 'currency' => 'GBP', 'total' => 50, 'status' => InvoiceStatus::Open]);

        for ($i = 0; $i < 30; $i++) {
            $this->get("/pay/SS-2612-GUESS{$i}", ['X-Forwarded-For' => "203.0.113.{$i}"])->assertNotFound();
        }

        $this->get('/pay/SS-2612-REAL01')->assertStatus(429);
    }

    // --- Host header ---------------------------------------------------------------

    public function test_requests_for_another_hostname_are_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://siedestudios.co.uk', 'app.debug' => false]);

        $this->get('https://siedestudios.co.uk/contact')->assertOk();
        $this->get('https://www.siedestudios.co.uk/contact')->assertOk();

        foreach (['evil.tld', 'siedestudios.co.uk.evil.tld', 'evilsiedestudios.co.uk', '203.0.113.5'] as $host) {
            $this->get("https://{$host}/contact")->assertStatus(400);
        }
    }

    public function test_a_forged_forwarded_host_is_ignored(): void
    {
        Route::middleware('web')->get('/_test/url', fn () => route('admin.dashboard'));

        $this->get('/_test/url', ['X-Forwarded-Host' => 'evil.tld'])->assertDontSee('evil.tld')->assertSee('/admin');
    }

    // --- Former admins -------------------------------------------------------------

    public function test_a_removed_admin_loses_every_admin_privilege_at_once(): void
    {
        $former = $this->formerAdmin();
        $this->assertTrue($former->is_admin);
        $this->assertFalse($former->isAdmin());
        $this->assertTrue($this->admin()->isAdmin());

        Invoice::create(['reference' => 'SS-DRAFT', 'client_name' => 'Private Client', 'currency' => 'GBP', 'total' => 50, 'status' => InvoiceStatus::Draft]);
        Project::create(['title' => 'Unreleased', 'slug' => 'unreleased', 'summary' => 's', 'status' => ProjectStatus::Draft]);

        $this->actingAs($former);
        $this->get('/pay/SS-DRAFT')->assertNotFound();
        $this->get('/projects/unreleased')->assertNotFound();
        $this->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_current_admin_can_still_preview_drafts(): void
    {
        Invoice::create(['reference' => 'SS-DRAFT', 'client_name' => 'Private Client', 'currency' => 'GBP', 'total' => 50, 'status' => InvoiceStatus::Draft]);
        Project::create(['title' => 'Unreleased', 'slug' => 'unreleased', 'summary' => 's', 'status' => ProjectStatus::Draft]);

        $this->get('/pay/SS-DRAFT')->assertNotFound();
        $this->get('/projects/unreleased')->assertNotFound();

        $this->actingAs($this->admin());
        $this->get('/pay/SS-DRAFT')->assertOk();
        $this->get('/projects/unreleased')->assertOk();
    }

    public function test_admin_only_requests_reject_everyone_else(): void
    {
        $paths = ['/admin/shares', '/admin/invoices', '/admin/projects', '/admin/services', '/admin/testimonials', '/admin/shares/chunks'];

        foreach ($paths as $path) {
            $this->post($path, [])->assertRedirect(route('login'));
        }

        $this->actingAs(User::create(['name' => 'Visitor', 'discord_id' => '222222222222222222', 'discord_username' => 'visitor', 'is_admin' => false]));
        foreach ($paths as $path) {
            $this->post($path, [])->assertRedirect(route('login'));
            $this->actingAs(User::firstWhere('discord_id', '222222222222222222'));
        }

        $this->assertSame(0, Share::count() + Invoice::count() + Project::count());
    }

    // --- PayPal IPN ----------------------------------------------------------------

    public function test_an_oversized_ipn_is_dropped_without_calling_paypal_or_being_logged(): void
    {
        Http::fake();

        $this->postIpn(['txn_id' => 'X', 'junk' => str_repeat('A', 70000)])->assertStatus(413);

        Http::assertNothingSent();
        $this->assertSame(0, IpnLog::count());
    }

    public function test_the_ipn_endpoint_is_rate_limited(): void
    {
        Http::fake([IpnListener::LIVE_ENDPOINT => Http::response('INVALID')]);

        for ($i = 0; $i < 120; $i++) {
            $this->postIpn(['txn_id' => "FLOOD{$i}"])->assertOk();
        }

        $this->postIpn(['txn_id' => 'FLOOD-LAST'])->assertStatus(429);
        $this->assertSame(120, IpnLog::count());
        Http::assertSentCount(120);
    }

    public function test_forged_ipns_never_mark_anything_paid(): void
    {
        Http::fake([IpnListener::LIVE_ENDPOINT => Http::response('INVALID')]);
        $invoice = Invoice::create(['reference' => 'SS-2612-OPEN01', 'client_name' => 'C', 'currency' => 'GBP', 'total' => 50, 'status' => InvoiceStatus::Open]);
        $donation = Donation::create(['amount' => 10, 'currency' => 'GBP', 'display_name' => 'Forger']);

        $this->postIpn(['txn_type' => 'web_accept', 'payment_status' => 'Completed', 'txn_id' => 'FAKE1', 'receiver_email' => 'payments@siedestudios.co.uk', 'mc_gross' => '50.00', 'mc_currency' => 'GBP', 'invoice' => $invoice->reference])->assertOk();
        $this->postIpn(['txn_type' => 'web_accept', 'payment_status' => 'Completed', 'txn_id' => 'FAKE2', 'receiver_email' => 'payments@siedestudios.co.uk', 'mc_gross' => '10.00', 'mc_currency' => 'GBP', 'item_number' => ProductionFund::ITEM_NUMBER, 'custom' => $donation->token])->assertOk();

        $this->assertSame(InvoiceStatus::Open, $invoice->fresh()->status);
        $this->assertSame(DonationStatus::Pending, $donation->fresh()->status);
    }

    // --- Supporters wall -----------------------------------------------------------

    public function test_paying_less_than_pledged_does_not_put_a_name_on_the_supporters_wall(): void
    {
        Http::fake([IpnListener::LIVE_ENDPOINT => Http::response('VERIFIED')]);
        $this->settings(['fos_show_supporters' => true]);

        $cheat = Donation::create(['amount' => 10, 'currency' => 'GBP', 'display_name' => 'Rude Name Here']);
        $honest = Donation::create(['amount' => 10, 'currency' => 'GBP', 'display_name' => 'Edith Clough']);

        $fields = fn (Donation $donation, string $txn, string $gross) => [
            'txn_type' => 'web_accept', 'payment_status' => 'Completed', 'txn_id' => $txn, 'receiver_email' => 'payments@siedestudios.co.uk',
            'mc_gross' => $gross, 'mc_currency' => 'GBP', 'item_number' => ProductionFund::ITEM_NUMBER, 'custom' => $donation->token,
        ];

        $this->postIpn($fields($cheat, 'CHEAT1', '0.01'))->assertOk();
        $this->postIpn($fields($honest, 'HONEST1', '10.00'))->assertOk();

        $this->assertSame(DonationStatus::Completed, $cheat->fresh()->status, 'The penny is still money received.');
        $this->assertSame('0.01', $cheat->fresh()->paid_amount);
        $this->assertNull($cheat->fresh()->display_name);
        $this->assertSame('Edith Clough', $honest->fresh()->display_name);
        $this->assertSame(['Edith Clough'], app(ProductionFund::class)->supporters());
    }
}
