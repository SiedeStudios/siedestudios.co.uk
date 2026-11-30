<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlaytestSignupRequest;
use App\Models\PlaytestSignup;
use App\Services\DiscordNotifier;
use App\Support\PlaytestTerms;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Sign-ups for Fields of Sorrow playtests, and the terms a playtester agrees to. */
class PlaytestSignupController extends Controller
{
    public function store(PlaytestSignupRequest $request, Settings $settings, DiscordNotifier $discord): RedirectResponse
    {
        if (! $settings->bool('fos_playtest_open')) {
            throw ValidationException::withMessages(['terms' => 'Playtest sign-ups are closed for now.']);
        }

        // Signing up twice with the same email changes nothing, and says nothing about who is already listed.
        $signup = PlaytestSignup::firstOrCreate(['email' => $request->validated('email')], [
            'name' => $request->validated('name'),
            'discord' => $request->validated('discord'),
            'terms_version' => PlaytestTerms::VERSION,
            'terms_accepted_at' => now(),
        ]);

        if ($signup->wasRecentlyCreated && $settings->bool('notify_playtest')) {
            $discord->playtestSignup($signup);
        }

        return back();
    }

    public function terms(PlaytestTerms $terms, Settings $settings): Response
    {
        return Inertia::render('FieldsOfSorrow/PlaytestTerms', [
            'version' => PlaytestTerms::VERSION,
            'studio' => $terms->studio(),
            'clauses' => $terms->clauses(),
            'contact_email' => $settings->get('contact_email'),
        ])->withViewData('meta', [
            'title' => 'Playtest terms · Fields of Sorrow',
            'description' => 'The terms you agree to when you sign up to playtest Fields of Sorrow, including keeping everything from the playtest confidential.',
            'image' => asset('images/fields-of-sorrow/og.jpg'),
            'theme' => '#12110d',
        ]);
    }
}
