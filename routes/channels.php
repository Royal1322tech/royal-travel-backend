<?php

use App\Models\User;
use App\Services\Notifications\B2BNotificationContext;
use Illuminate\Support\Facades\Broadcast;

// Existing channel
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

// B2B Website & Application Notifications
Broadcast::channel(
    'b2b.company.{companyId}.user.{userId}',

    function (
        User $user,
        string $companyId,
        string $userId
    ): bool {

        if ((string) $user->id !== $userId) {
            return false;
        }

        try {

            $context = app(
                B2BNotificationContext::class
            )->resolve(request());

            return $context['company_id'] === $companyId
                && (string) $context['user_id'] === $userId;

        } catch (
            \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception
        ) {
            return false;
        }
    },

    ['guards' => ['sanctum']]
);