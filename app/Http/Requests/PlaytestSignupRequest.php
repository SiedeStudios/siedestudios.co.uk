<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class PlaytestSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Str::squish(preg_replace('/[\x00-\x1F\x7F<>]/u', '', (string) $this->input('name')) ?? ''),
            'email' => Str::lower(trim((string) $this->input('email'))),
            'discord' => ltrim(trim((string) $this->input('discord')), '@'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            // Discord usernames: 2 to 32 letters, digits, underscores or full stops (an old "#1234" tag is tolerated).
            'discord' => ['required', 'string', 'regex:/^[A-Za-z0-9_.]{2,32}(#\d{4})?$/'],
            'terms' => ['accepted'],
            'website' => ['nullable', 'max:0'], // honeypot
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter your name.',
            'name.min' => 'Enter your name.',
            'email.required' => 'Enter your email address.',
            'email.email' => 'That does not look like an email address.',
            'discord.required' => 'Enter your Discord username.',
            'discord.regex' => 'Enter your Discord username, for example fieldgrey_14. It is the one without spaces, not your display name.',
            'terms.accepted' => 'You need to agree to the playtest terms to sign up.',
            'website.max' => 'Something went wrong, please try again.',
        ];
    }
}
