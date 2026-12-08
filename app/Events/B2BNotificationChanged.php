<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class B2BNotificationChanged implements
    ShouldBroadcast,
    ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public string $companyId,
        public int $userId
    ) {}

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(
                "b2b.company.{$this->companyId}.user.{$this->userId}"
            ),
        ];
    }

    public function broadcastAs(): string
    {
        return 'notification.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'refresh_notifications' => true,
        ];
    }
}
