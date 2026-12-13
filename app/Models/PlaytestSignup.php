<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Someone who asked to playtest Fields of Sorrow and agreed to the playtest terms. */
#[Fillable(['name', 'email', 'discord', 'terms_version', 'terms_accepted_at'])]
class PlaytestSignup extends Model
{
    protected function casts(): array
    {
        return ['terms_accepted_at' => 'datetime'];
    }
}
