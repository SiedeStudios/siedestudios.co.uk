<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DonationStatus;
use App\Http\Controllers\Controller;
use App\Models\Donation;
use App\Services\ProductionFund;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DonationController extends Controller
{
    public function index(ProductionFund $fund): Response
    {
        return Inertia::render('Admin/Donations/Index', [
            'donations' => Donation::query()
                ->where('status', '!=', DonationStatus::Pending)
                ->latest('paid_at')
                ->latest('id')
                ->paginate(25)
                ->through(fn (Donation $donation) => [
                    'id' => $donation->id,
                    'display_name' => $donation->display_name,
                    'amount' => (float) $donation->paid_amount,
                    'currency' => $donation->currency,
                    'status' => $donation->status->value,
                    'paypal_txn_id' => $donation->paypal_txn_id,
                    'paid_at' => $donation->paid_at?->toIso8601String(),
                ]),
            'fund' => [
                'open' => $fund->isOpen(),
                'currency' => $fund->currency(),
                'goal' => $fund->goal(),
                ...$fund->totals(),
                'pending' => Donation::where('status', DonationStatus::Pending)->count(),
            ],
            'page_url' => route('fields-of-sorrow'),
        ]);
    }

    /** Take a name off the public supporters list; the donation itself still counts. */
    public function removeName(Donation $donation): RedirectResponse
    {
        $donation->update(['display_name' => null]);

        return back()->with('success', 'Name removed from the supporters list.');
    }
}
