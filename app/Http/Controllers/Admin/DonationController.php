<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DonationStatus;
use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Services\ProductionFund;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class DonationController extends Controller
{
    public function index(ProductionFund $fund): Response
    {
        return Inertia::render('Admin/Donations/Index', [
            // Counted donations, plus any PayPal has told us about that are not counted (held, or failed a check).
            'donations' => Donation::query()
                ->with('latestIpnLog')
                ->where(fn (Builder $query) => $query->where('status', '!=', DonationStatus::Pending)->orWhereHas('ipnLogs'))
                ->latest('id')
                ->paginate(25)
                ->through(fn (Donation $donation) => [
                    'id' => $donation->id,
                    'display_name' => $donation->display_name,
                    'amount' => (float) ($donation->paid_amount ?? $donation->amount),
                    'currency' => $donation->currency,
                    'status' => $this->state($donation),
                    'note' => $donation->status === DonationStatus::Pending ? $donation->latestIpnLog?->notes : null,
                    'paypal_txn_id' => $donation->paypal_txn_id ?? $donation->latestIpnLog?->txn_id,
                    'date' => ($donation->paid_at ?? $donation->created_at)?->toIso8601String(),
                ]),
            'fund' => [
                'open' => $fund->isOpen(),
                'currency' => $fund->currency(),
                'goal' => $fund->goal(),
                ...$fund->totals(),
                'pending' => Donation::where('status', DonationStatus::Pending)->doesntHave('ipnLogs')->count(),
            ],
            'page_url' => route('fields-of-sorrow'),
        ]);
    }

    private function state(Donation $donation): string
    {
        if ($donation->status !== DonationStatus::Pending) {
            return $donation->status->value;
        }

        // Held payments logged before the "held" outcome existed were recorded as Pending and "ignored".
        $log = $donation->latestIpnLog;
        $held = $log?->outcome === 'held' || ($log?->outcome === 'ignored' && Str::lower((string) $log->payment_status) === 'pending');

        return $held ? 'held' : 'not_counted';
    }

    /** Take a name off the public supporters list; the donation itself still counts. */
    public function removeName(Donation $donation): RedirectResponse
    {
        $donation->update(['display_name' => null]);

        return back()->with('success', 'Name removed from the supporters list.');
    }
}
