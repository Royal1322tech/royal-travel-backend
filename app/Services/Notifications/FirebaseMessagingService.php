<?php

namespace App\Services\Notifications;

use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseMessagingService
{
    private function accessToken(): string
    {
        $path = config('firebase.credentials');

        if (!$path || !is_readable($path)) {
            throw new RuntimeException(
                'Firebase credentials are unavailable.'
            );
        }

        $projectId = config('firebase.project_id');

        $cacheKey = 'firebase:fcm:access-token:' .
            hash('sha256', (string) $projectId);

        return Cache::remember(
            $cacheKey,
            now()->addMinutes(45),
            function () use ($path) {

                $credentials = new ServiceAccountCredentials(
                    [config('firebase.messaging.scope')],
                    $path
                );

                $result = $credentials->fetchAuthToken();

                if (empty($result['access_token'])) {
                    throw new RuntimeException(
                        'Unable to obtain Firebase access token.'
                    );
                }

                return $result['access_token'];
            }
        );
    }

    public function send(
        string $deviceToken,
        string $title,
        string $body,
        array $data = []
    ): array {

        if (!config('firebase.enabled')) {
            throw new RuntimeException(
                'Firebase messaging is disabled.'
            );
        }

        $projectId = config('firebase.project_id');

        if (!$projectId) {
            throw new RuntimeException(
                'Firebase project ID is missing.'
            );
        }

        $payload = [
            'message' => [

                'token' => $deviceToken,

                'notification' => [
                    'title' => $title,
                    'body' => $body,
                ],

                'data' => (object) array_map(
                    static fn ($value) => is_scalar($value)
                        ? (string) $value
                        : json_encode($value, JSON_THROW_ON_ERROR),
                    $data
                ),

                'android' => [
                    'priority' => 'HIGH',

                    'notification' => [
                        'channel_id' => config(
                            'firebase.messaging.channel_id'
                        ),

                        'icon' => config(
                            'firebase.messaging.icon'
                        ),
                    ],
                ],

                'apns' => [
                    'headers' => [
                        'apns-priority' => '10',
                        'apns-push-type' => 'alert',
                    ],

                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ],
                    ],
                ],
            ],
        ];

        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(
                (int) config('firebase.messaging.timeout', 15)
            )
            ->post(
                "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
                $payload
            );

        return [
            'success' => $response->successful(),
            'status' => $response->status(),
            'response' => $response->json(),
        ];
    }
}