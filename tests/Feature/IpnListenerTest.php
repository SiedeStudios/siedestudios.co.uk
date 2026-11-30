<?php

namespace Tests\Feature;

use App\Services\PayPal\IpnListener;
use App\Services\PayPal\IpnVerificationException;
use Tests\TestCase;

class IpnListenerTest extends TestCase
{
    /**
     * The other IPN tests fake the HTTP client, which skips the real handler.
     * This one sends the post-back for real, to a closed local port, so the
     * request options are checked by the HTTP client itself.
     */
    public function test_postback_options_are_accepted_by_the_http_client(): void
    {
        $listener = new class extends IpnListener
        {
            public function endpoint(): string
            {
                return 'https://127.0.0.1:1/cgi-bin/webscr';
            }
        };

        $this->expectException(IpnVerificationException::class);

        $listener->verify('txn_id=TEST&payment_status=Completed');
    }
}
