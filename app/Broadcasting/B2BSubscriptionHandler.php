<?php

namespace App\Broadcasting;

use Laravel\Reverb\Contracts\Connection;
use Laravel\Reverb\Protocols\Pusher\EventHandler;

final class B2BSubscriptionHandler extends EventHandler
{
    public function subscribe(Connection $connection, string $channel, ?string $auth = null, ?string $data = null): void
    {
        if (! preg_match('/\Aprivate-b2b\.company\.[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\.user\.[1-9][0-9]*\z/', $channel)) {
            $this->sendSubscriptionError($connection, $channel, 'Forbidden', 'Unsupported channel.');

            return;
        }

        parent::subscribe($connection, $channel, $auth, $data);
    }
}
