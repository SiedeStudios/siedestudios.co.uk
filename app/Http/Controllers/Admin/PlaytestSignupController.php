<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlaytestSignup;
use App\Support\PlaytestTerms;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlaytestSignupController extends Controller
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('Admin/Playtest/Index', [
            'signups' => PlaytestSignup::query()->latest('id')->paginate(25)->through(fn (PlaytestSignup $signup) => [
                'id' => $signup->id,
                'name' => $signup->name,
                'email' => $signup->email,
                'discord' => $signup->discord,
                'terms_version' => $signup->terms_version,
                'signed_up_at' => $signup->created_at?->toIso8601String(),
            ]),
            'total' => PlaytestSignup::count(),
            'open' => $settings->bool('fos_playtest_open'),
            'terms_version' => PlaytestTerms::VERSION,
            'terms_url' => route('fields-of-sorrow.playtest-terms'),
            'page_url' => route('fields-of-sorrow').'#playtest',
        ]);
    }

    /** Every sign-up as a CSV file, for sending out invites. */
    public function export(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Discord', 'Signed up', 'Terms version', 'Terms accepted']);

            PlaytestSignup::query()->orderBy('id')->lazyById()->each(fn (PlaytestSignup $signup) => fputcsv($out, array_map($this->safeCell(...), [
                $signup->name,
                $signup->email,
                $signup->discord,
                $signup->created_at?->toDateTimeString(),
                $signup->terms_version,
                $signup->terms_accepted_at?->toDateTimeString(),
            ])));

            fclose($out);
        }, 'playtest-signups-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(PlaytestSignup $signup): RedirectResponse
    {
        $signup->delete();

        return back()->with('success', 'Sign-up removed.');
    }

    /** Spreadsheets run cells that start with =, +, - or @ as formulas; a visitor typed these values. */
    private function safeCell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
