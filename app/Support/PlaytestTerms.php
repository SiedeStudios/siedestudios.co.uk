<?php

namespace App\Support;

/**
 * The terms a playtester agrees to when signing up. Each sign-up records the
 * version it accepted, so change VERSION whenever the wording changes.
 */
class PlaytestTerms
{
    public const VERSION = '2026-11-30';

    public function __construct(private readonly Settings $settings) {}

    public function studio(): string
    {
        return $this->settings->get('legal_name') ?: ($this->settings->get('business_name') ?: 'SiedeStudios');
    }

    /** @return list<array{title: string, body: list<string>}> */
    public function clauses(): array
    {
        $studio = $this->studio();
        $law = $this->settings->get('legal_jurisdiction', 'England and Wales');

        return [
            ['title' => 'Who these terms are between', 'body' => [
                "These terms are between you and {$studio} (\"we\", \"us\"), the studio making Fields of Sorrow. You agree to them when you sign up for a playtest, and they apply to every playtest of the game you are invited to.",
            ]],
            ['title' => 'What a playtest is', 'body' => [
                'A playtest gives you early access to an unfinished version of the game so that you can try it and tell us what you think. Signing up does not guarantee a place. We choose who is invited, and we can change, pause or end a playtest at any time.',
                'Playtest builds are unfinished. They can have faults, lose your progress, and differ from the game that is released.',
            ]],
            ['title' => 'Keep it to yourself', 'body' => [
                'Everything you are given or shown as a playtester is confidential. That covers the build itself, how it plays, its story, levels, art, sound and music, and any documents, messages or plans we share with you.',
                'You must not share any of it with anyone. In particular you must not post, send, stream or publish screenshots, video, audio, files or descriptions of the playtest, in public or in private, and you must not discuss it with anyone outside the playtest. This includes social media, Discord servers, forums, reviews and the press.',
                'This lasts until we have made the same material public ourselves, or told you in writing that you may share it.',
            ]],
            ['title' => 'Your access is for you only', 'body' => [
                'Access to a playtest is personal. Do not let anyone else play, and do not pass on, sell or copy the build, download links, keys or account details. Do not try to take the build apart, modify it or extract its contents.',
                'When a playtest ends, or when we ask, stop using the build and delete every copy you have.',
            ]],
            ['title' => 'Feedback', 'body' => [
                'Anything you tell us about the game, such as bug reports, ideas and opinions, we may use to make and promote the game, without paying you or crediting you. Feedback you give us stays covered by the confidentiality above.',
            ]],
            ['title' => 'Ownership', 'body' => [
                'Fields of Sorrow and everything in it belongs to us. These terms give you permission to test the build we send you, and nothing more.',
            ]],
            ['title' => 'If these terms are broken', 'body' => [
                'If you break these terms we can end your access straight away and leave you out of future playtests. Sharing confidential material can cause us real harm, and we may take legal action to stop it or to recover our losses.',
            ]],
            ['title' => 'Your details', 'body' => [
                'We use the name, email address and Discord username you give us only to choose playtesters and to contact you about playtests. Our privacy policy explains how long we keep them. You can ask us to remove you from the list at any time.',
            ]],
            ['title' => 'Law', 'body' => [
                "These terms are governed by the law of {$law}.",
            ]],
        ];
    }
}
