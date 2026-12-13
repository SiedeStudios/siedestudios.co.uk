<?php

namespace App\Services\PayPal;

use App\Enums\DonationStatus;
use App\Enums\InvoiceStatus;
use App\Models\Donation;
use App\Models\Invoice;
use App\Models\IpnLog;
use App\Services\DiscordNotifier;
use App\Services\ProductionFund;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Applies a PayPal IPN message to an invoice or a production-fund donation
 * once PayPal has verified it, following PayPal's recommended checks: payment
 * status, unique txn_id, receiver email, and amount/currency match.
 */
class IpnProcessor
{
    /**
     * Donors are told we keep no email address, so the log of a fund payment
     * keeps only the fields that describe the payment itself.
     */
    private const DONATION_LOG_FIELDS = [
        'txn_id', 'parent_txn_id', 'txn_type', 'payment_status', 'pending_reason', 'reason_code', 'payment_date',
        'payment_type', 'mc_gross', 'mc_fee', 'mc_currency', 'receiver_email', 'business', 'receiver_id',
        'item_name', 'item_number', 'custom', 'test_ipn', 'notify_version', 'ipn_track_id',
    ];

    /** PayPal's pending_reason codes, in plain words for the admin log. */
    private const PENDING_REASONS = [
        'unilateral' => 'the PayPal email it was sent to is not registered or confirmed on a PayPal account',
        'upgrade' => 'the receiving account has to be upgraded, or has reached its receiving limit, before it can accept the payment',
        'verify' => 'the receiving account is not verified yet',
        'multi_currency' => 'the receiving account does not hold this currency and has to accept the payment by hand',
        'intl' => 'the receiving account has to accept the payment by hand',
        'address' => 'the payer has no confirmed address and the account is set to review such payments',
        'echeck' => 'it was paid by eCheque, which has not cleared yet',
        'paymentreview' => 'PayPal is reviewing it',
        'regulatory_review' => 'PayPal is reviewing it',
        'delayed_disbursement' => 'PayPal has approved it and will pay it out shortly',
    ];

    public function __construct(
        private readonly IpnListener $listener,
        private readonly Settings $settings,
        private readonly DiscordNotifier $discord,
        private readonly ProductionFund $fund,
    ) {}

    public function handle(string $rawBody, array $fields): IpnLog
    {
        $reference = $fields['invoice'] ?? ($fields['item_number'] ?? null);
        $invoice = $reference ? Invoice::where('reference', $reference)->first() : null;

        $donation = $invoice ? null : $this->findDonation($fields);
        $forFund = ! $invoice && ($donation || ($fields['item_number'] ?? null) === ProductionFund::ITEM_NUMBER);

        $log = new IpnLog([
            'txn_id' => $fields['txn_id'] ?? null,
            'txn_type' => $fields['txn_type'] ?? null,
            'payment_status' => $fields['payment_status'] ?? null,
            'mc_gross' => $fields['mc_gross'] ?? null,
            'mc_currency' => $fields['mc_currency'] ?? null,
            'payer_email' => $forFund ? null : ($fields['payer_email'] ?? null),
            'receiver_email' => $fields['receiver_email'] ?? ($fields['business'] ?? null),
            'payload' => $forFund ? Arr::only($fields, self::DONATION_LOG_FIELDS) : $fields,
        ]);

        $log->invoice_id = $invoice?->id;
        $log->donation_id = $donation?->id;

        try {
            $verified = $this->listener
                ->useSandbox($this->settings->bool('paypal_sandbox'))
                ->timeout((int) config('services.paypal.ipn_verify_timeout', 30))
                ->verify($rawBody);
        } catch (IpnVerificationException $e) {
            Log::warning('PayPal IPN verification failed', ['error' => $e->getMessage(), 'txn_id' => $log->txn_id]);

            return $this->finish($log, 'ERROR', 'verification_failed', $e->getMessage());
        }

        if (! $verified) {
            return $this->finish($log, 'INVALID', 'rejected', 'PayPal reported this message as INVALID.');
        }

        $status = Str::lower($fields['payment_status'] ?? '');

        if ($forFund) {
            return match ($status) {
                'completed' => $this->applyDonation($log, $donation, $fields),
                'refunded', 'reversed' => $this->withdrawDonation($log, $fields),
                'canceled_reversal' => $this->restoreDonation($log, $fields),
                default => $this->ignored($log, $fields),
            };
        }

        if (! $invoice) {
            return $this->finish($log, 'VERIFIED', 'unknown_invoice', 'No invoice matches reference '.($reference ?? '(none)').'.');
        }

        return match ($status) {
            'completed' => $this->applyPayment($log, $invoice, $fields),
            'refunded', 'reversed' => $this->applyRefund($log, $invoice, $fields),
            default => $this->ignored($log, $fields),
        };
    }

    private function applyPayment(IpnLog $log, Invoice $invoice, array $fields): IpnLog
    {
        if ($mismatch = $this->receiverMismatch($fields)) {
            return $this->finish($log, 'VERIFIED', 'receiver_mismatch', $mismatch);
        }

        $txnId = $fields['txn_id'] ?? null;

        if (blank($txnId)) {
            return $this->finish($log, 'VERIFIED', 'missing_txn', 'Completed payment without a txn_id.');
        }

        return DB::transaction(function () use ($log, $invoice, $fields, $txnId) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->first();

            if (Invoice::where('paypal_txn_id', $txnId)->exists()) {
                return $this->finish($log, 'VERIFIED', 'duplicate', "Transaction {$txnId} was already processed.");
            }

            if (! $invoice->status->isPayable()) {
                return $this->finish($log, 'VERIFIED', 'not_payable', "Invoice is {$invoice->status->value}; payment recorded for manual review.");
            }

            $currency = Str::upper($fields['mc_currency'] ?? '');
            $gross = (string) ($fields['mc_gross'] ?? '0');

            if ($currency !== $invoice->currency || ! Money::equals($gross, $invoice->total)) {
                return $this->finish($log, 'VERIFIED', 'amount_mismatch', "Expected {$invoice->total} {$invoice->currency}, received {$gross} {$currency}.");
            }

            $invoice->forceFill([
                'status' => InvoiceStatus::Paid,
                'paid_at' => now(),
                'paypal_txn_id' => $txnId,
                'paid_amount' => $gross,
                'payer_email' => $fields['payer_email'] ?? null,
            ])->save();

            $result = $this->finish($log, 'VERIFIED', 'paid', 'Invoice marked as paid.');

            if ($this->settings->bool('notify_payments')) {
                $this->discord->paymentReceived($invoice);
            }

            return $result;
        });
    }

    private function applyRefund(IpnLog $log, Invoice $invoice, array $fields): IpnLog
    {
        $parent = $fields['parent_txn_id'] ?? null;

        if ($invoice->status === InvoiceStatus::Paid && $parent && $parent === $invoice->paypal_txn_id) {
            $invoice->forceFill(['status' => InvoiceStatus::Refunded])->save();

            return $this->finish($log, 'VERIFIED', 'refunded', 'Invoice marked as refunded ('.$fields['payment_status'].').');
        }

        return $this->finish($log, 'VERIFIED', 'ignored', 'Refund/reversal did not match the invoice\'s transaction.');
    }

    /**
     * A fund payment is tied to the donation started on the site by the token
     * PayPal echoes back in "custom"; refunds and reversals point at the
     * original payment through parent_txn_id.
     */
    private function findDonation(array $fields): ?Donation
    {
        $token = $fields['custom'] ?? null;

        if (is_string($token) && preg_match('/^[a-z0-9]{40}$/', $token) && $donation = Donation::where('token', $token)->first()) {
            return $donation;
        }

        return $this->donationByParentTransaction($fields);
    }

    private function donationByParentTransaction(array $fields): ?Donation
    {
        $parent = $fields['parent_txn_id'] ?? null;

        return filled($parent) ? Donation::where('paypal_txn_id', $parent)->first() : null;
    }

    private function applyDonation(IpnLog $log, ?Donation $donation, array $fields): IpnLog
    {
        if ($mismatch = $this->receiverMismatch($fields)) {
            return $this->finish($log, 'VERIFIED', 'receiver_mismatch', $mismatch);
        }

        $txnId = $fields['txn_id'] ?? null;

        if (blank($txnId)) {
            return $this->finish($log, 'VERIFIED', 'missing_txn', 'Completed payment without a txn_id.');
        }

        return DB::transaction(function () use ($log, $donation, $fields, $txnId) {
            $pending = $donation ? Donation::whereKey($donation->id)->lockForUpdate()->first() : null;

            if (Donation::where('paypal_txn_id', $txnId)->exists()) {
                return $this->finish($log, 'VERIFIED', 'duplicate', "Transaction {$txnId} was already processed.");
            }

            // Paid without starting on the site, or the same link paid twice: still money received, kept unnamed.
            if ($pending?->status !== DonationStatus::Pending) {
                $pending = null;
            }

            $currency = Str::upper($fields['mc_currency'] ?? '');
            $gross = (string) ($fields['mc_gross'] ?? '0');
            $expected = $pending?->currency ?? $this->fund->currency();

            if ($currency !== $expected || ! is_numeric($gross) || Money::toMinor($gross) <= 0) {
                return $this->finish($log, 'VERIFIED', 'amount_mismatch', "Expected a donation in {$expected}, received {$gross} {$currency}.");
            }

            // Count what PayPal says was paid, not what the form asked for.
            $paid = [
                'status' => DonationStatus::Completed,
                'paypal_txn_id' => $txnId,
                'paid_amount' => Money::fromMinor(Money::toMinor($gross)),
                'paid_at' => now(),
            ];

            // Editing the PayPal form to pay less than was pledged doesn't buy a name on the supporters wall.
            if ($pending && Money::toMinor($gross) < Money::toMinor($pending->amount)) {
                $paid['display_name'] = null;
            }

            if ($pending) {
                $pending->update($paid);
            } else {
                $pending = Donation::create(['amount' => $paid['paid_amount'], 'currency' => $currency, ...$paid]);
            }

            $log->donation_id = $pending->id;
            $result = $this->finish($log, 'VERIFIED', 'donated', 'Donation of '.Number::currency((float) $pending->paid_amount, $pending->currency).' added to the production fund.');

            if ($this->settings->bool('notify_payments')) {
                $this->discord->donationReceived($pending);
            }

            return $result;
        });
    }

    private function withdrawDonation(IpnLog $log, array $fields): IpnLog
    {
        $donation = $this->donationByParentTransaction($fields);

        if ($donation?->status !== DonationStatus::Completed) {
            return $this->finish($log, 'VERIFIED', 'ignored', 'Refund/reversal did not match a donation counted in the fund.');
        }

        $reversed = Str::lower($fields['payment_status']) === 'reversed';
        $donation->update(['status' => $reversed ? DonationStatus::Reversed : DonationStatus::Refunded]);
        $log->donation_id = $donation->id;

        return $this->finish($log, 'VERIFIED', 'refunded', 'Donation taken out of the production fund ('.$fields['payment_status'].').');
    }

    private function restoreDonation(IpnLog $log, array $fields): IpnLog
    {
        $donation = $this->donationByParentTransaction($fields);

        if ($donation?->status !== DonationStatus::Reversed) {
            return $this->finish($log, 'VERIFIED', 'ignored', 'Cancelled reversal did not match a reversed donation.');
        }

        $donation->update(['status' => DonationStatus::Completed]);
        $log->donation_id = $donation->id;

        return $this->finish($log, 'VERIFIED', 'restored', 'Reversal cancelled; donation counted in the production fund again.');
    }

    /** Money must have gone to our own PayPal account. Returns the reason when it did not. */
    private function receiverMismatch(array $fields): ?string
    {
        $receiver = Str::lower(trim($fields['receiver_email'] ?? ($fields['business'] ?? '')));
        $expected = Str::lower(trim((string) $this->settings->get('paypal_email')));

        return $expected === '' || $receiver !== $expected
            ? "Receiver {$receiver} does not match the configured PayPal email."
            : null;
    }

    /** Anything that is not a cleared payment, refund or reversal changes nothing. */
    private function ignored(IpnLog $log, array $fields): IpnLog
    {
        if (Str::lower($fields['payment_status'] ?? '') === 'pending') {
            return $this->finish($log, 'VERIFIED', 'held', $this->heldNote($fields));
        }

        return $this->finish($log, 'VERIFIED', 'ignored', 'Payment status "'.($fields['payment_status'] ?? 'unknown').'" recorded, no change made.');
    }

    /** PayPal has taken the payment but not passed it on yet; it sends another message when it completes. */
    private function heldNote(array $fields): string
    {
        $code = Str::lower($fields['pending_reason'] ?? '');
        $note = 'PayPal is holding this payment'
            .(isset(self::PENDING_REASONS[$code]) ? ': '.self::PENDING_REASONS[$code] : '')
            .($code !== '' ? " (pending reason \"{$code}\")." : '.');

        if ($code === 'unilateral' && $this->settings->bool('paypal_sandbox')) {
            $note .= ' Sandbox mode is on, so the PayPal email in Settings has to belong to a sandbox account; a real PayPal email is not known to the sandbox.';
        }

        return $note.' Nothing is counted until PayPal reports it as Completed.';
    }

    private function finish(IpnLog $log, string $verification, string $outcome, string $notes): IpnLog
    {
        $log->fill(compact('verification', 'outcome', 'notes'))->save();

        return $log;
    }
}
