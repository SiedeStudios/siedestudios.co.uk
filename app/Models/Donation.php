<?php

namespace App\Models;

use App\Enums\DonationStatus;
use App\Support\Retention;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A gift to the Fields of Sorrow production fund. A row starts as "pending"
 * when the visitor leaves for PayPal and only counts once an IPN confirms it.
 */
#[Fillable(['token', 'display_name', 'amount', 'currency', 'status', 'paypal_txn_id', 'paid_amount', 'paid_at'])]
class Donation extends Model
{
    use MassPrunable;

    protected $attributes = [
        'status' => DonationStatus::Pending->value,
    ];

    protected static function booted(): void
    {
        static::creating(function (Donation $donation) {
            if (blank($donation->token)) {
                $donation->token = static::generateToken();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => DonationStatus::class,
            'amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public static function generateToken(): string
    {
        do {
            $token = Str::lower(Str::random(40));
        } while (static::where('token', $token)->exists());

        return $token;
    }

    public function ipnLogs(): HasMany
    {
        return $this->hasMany(IpnLog::class)->latest('id');
    }

    public function latestIpnLog(): HasOne
    {
        return $this->hasOne(IpnLog::class)->latestOfMany();
    }

    public function scopeCompleted(Builder $query): void
    {
        $query->where('status', DonationStatus::Completed);
    }

    /**
     * Donations that were started and never paid are removed by the scheduled
     * model:prune command. One PayPal has told us about is kept, because a
     * payment it is holding can still complete later.
     */
    public function prunable(): Builder
    {
        return static::where('status', DonationStatus::Pending)
            ->where('created_at', '<', now()->subDays(Retention::UNPAID_DONATION_DAYS))
            ->doesntHave('ipnLogs');
    }
}
