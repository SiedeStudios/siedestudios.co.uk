<?php

namespace Tests\Feature;

use App\Enums\DonationStatus;
use App\Models\Donation;
use App\Models\IpnLog;
use App\Services\PayPal\IpnListener;
use App\Services\ProductionFund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FieldsOfSorrowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->settings(['paypal_email' => 'Payments@SiedeStudios.co.uk', 'paypal_sandbox' => false, 'discord_webhook_url' => null]);
    }

    private function pending(array $attributes = []): Donation
    {
        return Donation::create(['amount' => 10, 'currency' => 'GBP', ...$attributes]);
    }

    private function ipn(Donation $donation, array $overrides = []): array
    {
        return array_merge([
            'txn_type' => 'web_accept',
            'payment_status' => 'Completed',
            'txn_id' => '5FD91234AB567890C',
            'receiver_email' => 'payments@siedestudios.co.uk',
            'mc_gross' => '10.00',
            'mc_currency' => 'GBP',
            'item_name' => ProductionFund::ITEM_NAME,
            'item_number' => ProductionFund::ITEM_NUMBER,
            'custom' => $donation->token,
            'payer_email' => 'donor@example.com',
            'first_name' => 'Dora',
            'last_name' => 'Donor',
        ], $overrides);
    }

    private function postIpn(array $fields)
    {
        return $this->call('POST', '/paypal/ipn', [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], IpnListener::encode($fields));
    }

    private function verified(): void
    {
        Http::fake([IpnListener::LIVE_ENDPOINT => Http::response('VERIFIED')]);
    }

    public function test_page_renders_with_the_fund(): void
    {
        $this->pending(['display_name' => 'Listed Supporter', 'status' => DonationStatus::Completed, 'paypal_txn_id' => 'A1', 'paid_amount' => 25, 'paid_at' => now()]);
        $this->pending(['status' => DonationStatus::Completed, 'paypal_txn_id' => 'A2', 'paid_amount' => 12.5, 'paid_at' => now()]);
        $this->pending(['display_name' => 'Never Paid']);

        $this->get('/fields-of-sorrow')->assertOk()
            ->assertSee('Fields of Sorrow · A story-driven First World War shooter')
            ->assertSee('images/fields-of-sorrow/og.jpg')
            ->assertInertia(fn ($page) => $page->component('FieldsOfSorrow/Index')
                ->where('fund.open', true)
                ->where('fund.currency', 'GBP')
                ->where('fund.presets', [5, 10, 25, 50])
                ->where('fund.raised', 37.5)
                ->where('fund.count', 2)
                ->where('fund.supporters', ['Listed Supporter'])
                ->where('film.intro', false));
    }

    public function test_fund_is_closed_without_a_paypal_email_or_when_switched_off(): void
    {
        $this->settings(['paypal_email' => null]);
        $this->get('/fields-of-sorrow')->assertInertia(fn ($page) => $page->where('fund.open', false));
        $this->post('/fields-of-sorrow/donate', ['amount' => '10'])->assertSessionHasErrors('amount');

        $this->settings(['paypal_email' => 'payments@siedestudios.co.uk', 'fos_fund_open' => '0']);
        $this->post('/fields-of-sorrow/donate', ['amount' => '10'])->assertSessionHasErrors('amount');

        $this->assertSame(0, Donation::count());
    }

    public function test_donating_records_a_pending_donation_and_hands_over_to_paypal(): void
    {
        $response = $this->post('/fields-of-sorrow/donate', ['amount' => '£12,50', 'name' => "  Pte.  <b>T.</b> Ormerod\n", 'list_me' => true]);

        $donation = Donation::sole();
        $response->assertRedirect(route('fields-of-sorrow.checkout', $donation));

        $this->assertSame(DonationStatus::Pending, $donation->status);
        $this->assertSame('12.50', $donation->amount);
        $this->assertSame('Pte. bT./b Ormerod', $donation->display_name);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{40}$/', $donation->token);

        $this->get(route('fields-of-sorrow.checkout', $donation))->assertOk()
            ->assertInertia(fn ($page) => $page->component('FieldsOfSorrow/Checkout')
                ->where('amount', 12.5)
                ->where('checkout.action', 'https://www.paypal.com/cgi-bin/webscr')
                ->where('checkout.fields.cmd', '_xclick')
                ->where('checkout.fields.business', 'Payments@SiedeStudios.co.uk')
                ->where('checkout.fields.amount', '12.50')
                ->where('checkout.fields.currency_code', 'GBP')
                ->where('checkout.fields.custom', $donation->token)
                ->where('checkout.fields.item_number', ProductionFund::ITEM_NUMBER)
                ->where('checkout.fields.notify_url', route('paypal.ipn'))
                ->where('checkout.fields.return', route('fields-of-sorrow.thanks', $donation)));
    }

    public function test_name_is_only_kept_when_the_donor_asks_to_be_listed(): void
    {
        $this->post('/fields-of-sorrow/donate', ['amount' => '5', 'name' => 'Private Person', 'list_me' => false]);

        $this->assertNull(Donation::sole()->display_name);
    }

    public function test_amount_must_be_a_sensible_sum_within_the_limits(): void
    {
        foreach (['', 'lots', '12.345', '-5', '0.50', '2501', '1e3'] as $amount) {
            $this->post('/fields-of-sorrow/donate', ['amount' => $amount])->assertSessionHasErrors('amount');
        }

        $this->settings(['fos_min' => '5', 'fos_max' => '100']);
        $this->post('/fields-of-sorrow/donate', ['amount' => '4'])->assertSessionHasErrors(['amount' => 'Donations run from £5 to £100.']);
        $this->post('/fields-of-sorrow/donate', ['amount' => '100'])->assertSessionHasNoErrors();

        $this->assertSame(1, Donation::count());
    }

    public function test_sandbox_mode_hands_over_to_the_paypal_sandbox(): void
    {
        $this->settings(['paypal_sandbox' => true]);

        $this->get(route('fields-of-sorrow.checkout', $this->pending()))
            ->assertInertia(fn ($page) => $page->where('checkout.action', 'https://www.sandbox.paypal.com/cgi-bin/webscr')->where('checkout.sandbox', true));
    }

    public function test_verified_payment_completes_the_donation_with_the_amount_paypal_reports(): void
    {
        $this->verified();
        $donation = $this->pending(['display_name' => 'A. Hargreaves']);

        // What PayPal reports as paid is what counts, whatever amount the form asked for.
        $this->postIpn($this->ipn($donation, ['mc_gross' => '15.00']))->assertOk()->assertContent('');

        $donation->refresh();
        $this->assertSame(DonationStatus::Completed, $donation->status);
        $this->assertSame('15.00', $donation->paid_amount);
        $this->assertSame('5FD91234AB567890C', $donation->paypal_txn_id);
        $this->assertNotNull($donation->paid_at);
        $this->assertDatabaseHas('ipn_logs', ['donation_id' => $donation->id, 'invoice_id' => null, 'verification' => 'VERIFIED', 'outcome' => 'donated']);

        $this->assertSame(['raised' => 15.0, 'count' => 1], app(ProductionFund::class)->totals());
        $this->get(route('fields-of-sorrow.thanks', $donation))->assertOk()
            ->assertInertia(fn ($page) => $page->component('FieldsOfSorrow/Thanks')->where('donation.status', 'completed')->where('donation.amount', 15));
    }

    public function test_no_donor_details_are_kept_in_the_payment_log(): void
    {
        $this->verified();

        $this->postIpn($this->ipn($this->pending(), ['address_street' => '1 Mill Lane', 'payer_id' => 'PAYER123']));

        $log = IpnLog::sole();
        $this->assertNull($log->payer_email);
        $this->assertSame('5FD91234AB567890C', $log->payload['txn_id']);
        foreach (['payer_email', 'first_name', 'last_name', 'address_street', 'payer_id'] as $field) {
            $this->assertArrayNotHasKey($field, $log->payload);
        }
    }

    public function test_thanks_page_reports_a_donation_paypal_has_not_confirmed_yet(): void
    {
        $this->get(route('fields-of-sorrow.thanks', $this->pending()))->assertOk()
            ->assertInertia(fn ($page) => $page->where('donation.status', 'pending')->where('donation.amount', null));

        $this->get('/fields-of-sorrow/thanks/not-a-real-token')->assertNotFound();
    }

    public function test_checkout_for_a_paid_donation_goes_to_the_receipt(): void
    {
        $donation = $this->pending(['status' => DonationStatus::Completed, 'paypal_txn_id' => 'A1', 'paid_amount' => 10, 'paid_at' => now()]);

        $this->get(route('fields-of-sorrow.checkout', $donation))->assertRedirect(route('fields-of-sorrow.thanks', $donation));
    }

    public function test_duplicate_notification_is_only_counted_once(): void
    {
        $this->verified();
        $donation = $this->pending();

        $this->postIpn($this->ipn($donation));
        $this->postIpn($this->ipn($donation));

        $this->assertSame(1, Donation::count());
        $this->assertDatabaseHas('ipn_logs', ['outcome' => 'duplicate']);
        $this->assertSame(['raised' => 10.0, 'count' => 1], app(ProductionFund::class)->totals());
    }

    public function test_money_sent_to_another_account_is_not_counted(): void
    {
        $this->verified();
        $donation = $this->pending();

        $this->postIpn($this->ipn($donation, ['receiver_email' => 'attacker@example.com', 'business' => 'attacker@example.com']));

        $this->assertSame(DonationStatus::Pending, $donation->fresh()->status);
        $this->assertDatabaseHas('ipn_logs', ['outcome' => 'receiver_mismatch']);
    }

    public function test_wrong_currency_or_empty_amount_is_not_counted(): void
    {
        $this->verified();
        $donation = $this->pending();

        $this->postIpn($this->ipn($donation, ['mc_currency' => 'USD']));
        $this->postIpn($this->ipn($donation, ['mc_gross' => '0.00', 'txn_id' => 'ZERO1']));

        $this->assertSame(DonationStatus::Pending, $donation->fresh()->status);
        $this->assertSame(2, IpnLog::where('outcome', 'amount_mismatch')->count());
    }

    public function test_invalid_message_is_logged_and_ignored(): void
    {
        Http::fake([IpnListener::LIVE_ENDPOINT => Http::response('INVALID')]);
        $donation = $this->pending();

        $this->postIpn($this->ipn($donation))->assertOk();

        $this->assertSame(DonationStatus::Pending, $donation->fresh()->status);
        $this->assertDatabaseHas('ipn_logs', ['verification' => 'INVALID', 'outcome' => 'rejected']);
    }

    public function test_payment_paypal_is_holding_is_not_counted_until_it_completes(): void
    {
        $this->verified();
        $this->settings(['paypal_sandbox' => false]);
        $donation = $this->pending();

        $this->postIpn($this->ipn($donation, ['payment_status' => 'Pending', 'pending_reason' => 'unilateral']));

        $this->assertSame(DonationStatus::Pending, $donation->fresh()->status);
        $this->assertSame(['raised' => 0.0, 'count' => 0], app(ProductionFund::class)->totals());
        $log = IpnLog::sole();
        $this->assertSame('held', $log->outcome);
        $this->assertSame($donation->id, $log->donation_id);
        $this->assertStringContainsString('not registered or confirmed', $log->notes);
        $this->assertStringNotContainsString('Sandbox mode', $log->notes);

        // PayPal sends the same transaction again once it clears.
        $this->postIpn($this->ipn($donation));

        $this->assertSame(DonationStatus::Completed, $donation->fresh()->status);
        $this->assertSame(['raised' => 10.0, 'count' => 1], app(ProductionFund::class)->totals());
    }

    public function test_held_sandbox_payment_explains_that_the_email_must_be_a_sandbox_account(): void
    {
        $this->settings(['paypal_sandbox' => true]);
        Http::fake([IpnListener::SANDBOX_ENDPOINT => Http::response('VERIFIED')]);

        $this->postIpn($this->ipn($this->pending(), ['payment_status' => 'Pending', 'pending_reason' => 'unilateral', 'test_ipn' => '1']));

        $this->assertStringContainsString('has to belong to a sandbox account', IpnLog::sole()->notes);
    }

    public function test_admin_sees_a_held_donation_with_the_reason(): void
    {
        $this->verified();
        $held = $this->pending(['display_name' => 'Held Donor']);
        $this->pending();
        $this->postIpn($this->ipn($held, ['payment_status' => 'Pending', 'pending_reason' => 'unilateral']));

        $this->actingAs($this->admin())->get('/admin/donations')->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('donations.data', 1)
                ->where('donations.data.0.status', 'held')
                ->where('donations.data.0.amount', 10)
                ->where('donations.data.0.paypal_txn_id', '5FD91234AB567890C')
                ->where('donations.data.0.note', fn (string $note) => str_contains($note, 'PayPal is holding this payment'))
                ->where('fund.raised', 0)
                ->where('fund.pending', 1));
    }

    public function test_refund_takes_the_donation_out_of_the_fund_and_a_cancelled_reversal_puts_it_back(): void
    {
        $this->verified();
        $donation = $this->pending(['display_name' => 'Edith Clough']);
        $this->postIpn($this->ipn($donation));

        $this->postIpn($this->ipn($donation, ['payment_status' => 'Reversed', 'txn_id' => 'REV1', 'parent_txn_id' => '5FD91234AB567890C', 'mc_gross' => '-10.00']));
        $this->assertSame(DonationStatus::Reversed, $donation->fresh()->status);
        $this->assertSame(['raised' => 0.0, 'count' => 0], app(ProductionFund::class)->totals());
        $this->assertSame([], app(ProductionFund::class)->supporters());

        $this->postIpn($this->ipn($donation, ['payment_status' => 'Canceled_Reversal', 'txn_id' => 'REV2', 'parent_txn_id' => '5FD91234AB567890C']));
        $this->assertSame(DonationStatus::Completed, $donation->fresh()->status);
        $this->assertDatabaseHas('ipn_logs', ['outcome' => 'restored', 'donation_id' => $donation->id]);

        $this->postIpn($this->ipn($donation, ['payment_status' => 'Refunded', 'txn_id' => 'REF1', 'parent_txn_id' => '5FD91234AB567890C', 'mc_gross' => '-10.00']));
        $this->assertSame(DonationStatus::Refunded, $donation->fresh()->status);
        $this->assertSame(['raised' => 0.0, 'count' => 0], app(ProductionFund::class)->totals());
    }

    public function test_fund_payment_without_a_matching_donation_is_kept_unnamed(): void
    {
        $this->verified();
        $paid = $this->pending(['display_name' => 'Paid Once', 'status' => DonationStatus::Completed, 'paypal_txn_id' => 'FIRST', 'paid_amount' => 10, 'paid_at' => now()]);

        // The same PayPal page paid a second time, and a payment that never started on the site.
        $this->postIpn($this->ipn($paid, ['txn_id' => 'SECOND', 'mc_gross' => '20.00']));
        $this->postIpn($this->ipn($paid, ['txn_id' => 'THIRD', 'mc_gross' => '7.00', 'custom' => '']));

        $this->assertSame(3, Donation::completed()->count());
        $this->assertSame(1, Donation::whereNotNull('display_name')->count());
        $this->assertSame(['raised' => 37.0, 'count' => 3], app(ProductionFund::class)->totals());
    }

    public function test_messages_for_neither_an_invoice_nor_the_fund_are_still_reported_as_unknown(): void
    {
        $this->verified();

        $this->postIpn(['txn_type' => 'web_accept', 'payment_status' => 'Completed', 'txn_id' => 'X1', 'receiver_email' => 'payments@siedestudios.co.uk', 'mc_gross' => '10.00', 'mc_currency' => 'GBP', 'item_number' => 'SOMETHING-ELSE', 'payer_email' => 'buyer@example.com']);

        $this->assertSame(0, Donation::count());
        $this->assertDatabaseHas('ipn_logs', ['outcome' => 'unknown_invoice', 'payer_email' => 'buyer@example.com']);
    }

    public function test_supporters_list_can_be_switched_off(): void
    {
        $this->pending(['display_name' => 'Listed Supporter', 'status' => DonationStatus::Completed, 'paypal_txn_id' => 'A1', 'paid_amount' => 25, 'paid_at' => now()]);
        $this->settings(['fos_show_supporters' => '0']);

        $this->get('/fields-of-sorrow')->assertInertia(fn ($page) => $page->where('fund.supporters', [])->where('fund.count', 1));
    }

    public function test_unpaid_donations_are_pruned_after_two_weeks(): void
    {
        $stale = $this->pending();
        $stale->forceFill(['created_at' => now()->subDays(15)])->save();
        $recent = $this->pending();
        $paid = $this->pending(['status' => DonationStatus::Completed, 'paypal_txn_id' => 'A1', 'paid_amount' => 10, 'paid_at' => now()->subYear()]);
        $paid->forceFill(['created_at' => now()->subYear()])->save();

        $held = $this->pending();
        $held->forceFill(['created_at' => now()->subDays(15)])->save();
        IpnLog::create(['donation_id' => $held->id, 'verification' => 'VERIFIED', 'outcome' => 'held', 'payload' => []]);

        $this->artisan('model:prune', ['--model' => [Donation::class]])->assertSuccessful();

        $this->assertModelMissing($stale);
        $this->assertModelExists($held);
        $this->assertModelExists($recent);
        $this->assertModelExists($paid);
    }

    public function test_admin_can_review_donations_and_remove_a_name(): void
    {
        $donation = $this->pending(['display_name' => 'Rude Name', 'status' => DonationStatus::Completed, 'paypal_txn_id' => 'A1', 'paid_amount' => 25, 'paid_at' => now()]);
        $this->pending();

        $this->get('/admin/donations')->assertRedirect('/admin/login');
        $this->delete("/admin/donations/{$donation->id}/name")->assertRedirect('/admin/login');

        $this->actingAs($this->admin());

        $this->get('/admin/donations')->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Donations/Index')
                ->has('donations.data', 1)
                ->where('donations.data.0.display_name', 'Rude Name')
                ->where('fund.raised', 25)
                ->where('fund.pending', 1));

        $this->delete("/admin/donations/{$donation->id}/name")->assertSessionHas('success');

        $this->assertNull($donation->fresh()->display_name);
        $this->assertSame(DonationStatus::Completed, $donation->fresh()->status);
        $this->get('/admin/settings/fields_of_sorrow')->assertOk();
    }
}
