<?php

namespace App\Models;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'discord_id', 'discord_username', 'email', 'avatar', 'is_admin', 'client_id', 'last_login_at'])]
#[Hidden(['remember_token'])]
class User extends Authenticatable
{
    use Notifiable;

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * An admin whose Discord ID is still on the allowlist. The is_admin flag
     * alone goes stale when someone is removed, so always check with this.
     */
    public function isAdmin(): bool
    {
        return $this->is_admin && in_array($this->discord_id, app(Settings::class)->adminDiscordIds(), true);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
