<?php

namespace Tests;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // The disk-space guard is switched off so tests don't depend on the machine they run on.
        config(['site.admin_discord_ids' => ['111111111111111111'], 'site.shares.min_free_mb' => 0]);
    }

    protected function admin(): User
    {
        return User::create([
            'name' => 'Admin',
            'discord_id' => '111111111111111111',
            'discord_username' => 'admin',
            'is_admin' => true,
        ]);
    }

    protected function settings(array $values): void
    {
        app(Settings::class)->set($values);
    }
}
