<?php

namespace App\Http\Controllers;

use App\Enums\DonationStatus;
use App\Http\Requests\DonationRequest;
use App\Models\Donation;
use App\Services\ProductionFund;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Donations to the Fields of Sorrow production fund. Nothing is counted
 * here: a donation is recorded as pending, the donor is handed to PayPal,
 * and the IPN processor marks it paid once PayPal confirms it.
 */
class DonationController extends Controller
{
    public function store(DonationRequest $request, ProductionFund $fund): RedirectResponse
    {
        if (! $fund->isOpen()) {
            throw ValidationException::withMessages(['amount' => 'The fund is not open yet. Please come back soon.']);
        }

        $donation = Donation::create([
            'amount' => $request->validated('amount'),
            'currency' => $fund->currency(),
            'display_name' => $request->displayName(),
        ]);

        return redirect()->route('fields-of-sorrow.checkout', $donation);
    }

    /** The hand-over slip: posts the donor on to PayPal. */
    public function checkout(Donation $donation, ProductionFund $fund): Response|RedirectResponse
    {
        if ($donation->status !== DonationStatus::Pending) {
            return redirect()->route('fields-of-sorrow.thanks', $donation);
        }

        if (! $fund->isOpen()) {
            return redirect()->to(route('fields-of-sorrow').'#fund');
        }

        return Inertia::render('FieldsOfSorrow/Checkout', [
            'amount' => (float) $donation->amount,
            'currency' => $donation->currency,
            'checkout' => $fund->checkout($donation),
        ]);
    }

    /** Where PayPal returns the donor. Reports only what the IPN has recorded. */
    public function thanks(Donation $donation): Response
    {
        $completed = $donation->status === DonationStatus::Completed;

        return Inertia::render('FieldsOfSorrow/Thanks', [
            'donation' => [
                'status' => $donation->status->value,
                'amount' => $completed ? (float) $donation->paid_amount : null,
                'currency' => $donation->currency,
            ],
        ]);
    }
}
