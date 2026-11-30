<?php

namespace App\Services;

use App\Models\Donation;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * The Fields of Sorrow production fund: its limits (Settings → Fields of
 * Sorrow), what has been raised so far, and the PayPal hand-over for a
 * donation. Money is only ever counted by the IPN processor.
 */
class ProductionFund
{
    /** Sent to PayPal as item_number, so fund payments are recognisable in IPN messages. */
    public const ITEM_NUMBER = 'FOS-FUND';

    public const ITEM_NAME = 'Fields of Sorrow production fund';

    public function __construct(private readonly Settings $settings) {}

    public function isOpen(): bool
    {
        return $this->settings->bool('fos_fund_open') && filled($this->settings->get('paypal_email'));
    }

    public function currency(): string
    {
        return Str::upper((string) $this->settings->get('currency', 'GBP'));
    }

    public function min(): int
    {
        return max(1, (int) $this->settings->get('fos_min', 1));
    }

    public function max(): int
    {
        return max($this->min(), (int) $this->settings->get('fos_max', 2500));
    }

    public function goal(): ?int
    {
        $goal = (int) $this->settings->get('fos_goal');

        return $goal > 0 ? $goal : null;
    }

    /**
     * Preset amounts offered as one-tap choices, kept inside the allowed range.
     *
     * @return list<int>
     */
    public function presets(): array
    {
        return collect(preg_split('/[\s,]+/', (string) $this->settings->get('fos_presets'), -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn (string $amount) => (int) $amount)
            ->filter(fn (int $amount) => $amount >= $this->min() && $amount <= $this->max())
            ->unique()
            ->sort()
            ->take(6)
            ->values()
            ->all();
    }

    /** @return array{raised: float, count: int} */
    public function totals(): array
    {
        $row = Donation::completed()->toBase()
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as raised, COUNT(*) as supporters')
            ->first();

        return ['raised' => round((float) $row->raised, 2), 'count' => (int) $row->supporters];
    }

    /**
     * Supporters who asked to be listed, newest first.
     *
     * @return list<string>
     */
    public function supporters(int $limit = 60): array
    {
        if (! $this->settings->bool('fos_show_supporters')) {
            return [];
        }

        return Donation::completed()
            ->whereNotNull('display_name')
            ->latest('paid_at')
            ->latest('id')
            ->limit($limit)
            ->pluck('display_name')
            ->all();
    }

    /**
     * The form the browser posts to PayPal: the same standard checkout the
     * invoices use, so it works with any account that can take a payment.
     * (PayPal's own Donate flow is only open to Business accounts.) The token
     * travels in "custom" and comes back in the IPN, which is what marks the
     * donation as paid.
     *
     * @return array{action: string, sandbox: bool, fields: array<string, string>}
     */
    public function checkout(Donation $donation): array
    {
        $sandbox = $this->settings->bool('paypal_sandbox');

        return [
            'action' => $sandbox ? 'https://www.sandbox.paypal.com/cgi-bin/webscr' : 'https://www.paypal.com/cgi-bin/webscr',
            'sandbox' => $sandbox,
            'fields' => [
                'cmd' => '_xclick',
                'business' => (string) $this->settings->get('paypal_email'),
                'item_name' => self::ITEM_NAME,
                'item_number' => self::ITEM_NUMBER,
                'amount' => number_format((float) $donation->amount, 2, '.', ''),
                'currency_code' => $donation->currency,
                'no_shipping' => '1',
                'no_note' => '1',
                'charset' => 'utf-8',
                'rm' => '1',
                'custom' => $donation->token,
                'notify_url' => route('paypal.ipn'),
                'return' => route('fields-of-sorrow.thanks', $donation),
                'cancel_return' => route('fields-of-sorrow').'#fund',
            ],
        ];
    }
}
