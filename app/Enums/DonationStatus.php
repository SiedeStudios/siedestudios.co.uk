<?php

namespace App\Enums;

enum DonationStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Refunded = 'refunded';
    case Reversed = 'reversed';

    /** Only money PayPal has confirmed, and not since taken back, counts towards the fund. */
    public function countsTowardsFund(): bool
    {
        return $this === self::Completed;
    }
}
