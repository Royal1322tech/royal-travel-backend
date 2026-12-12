<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

final class BankTransferSubmitted extends Notification
{
    public function __construct(public string $requestId, public string $reference) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'request_id' => $this->requestId, 'reference' => $this->reference,
            'message' => 'A bank transfer requires independent verification of received funds.',
            'url' => route('admin.wallet-topups.show', $this->requestId),
        ];
    }
}
