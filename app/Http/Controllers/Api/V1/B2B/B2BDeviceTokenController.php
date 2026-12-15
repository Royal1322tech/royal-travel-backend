<?php

namespace App\Http\Controllers\Api\V1\B2B;

use App\Http\Controllers\Controller;
use App\Services\Notifications\B2BNotificationContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\UniqueConstraintViolationException;

class B2BDeviceTokenController extends Controller
{
    public function __construct(
        private readonly B2BNotificationContext $context
    ) {}

    public function store(Request $request): JsonResponse
    {
        $context = $this->context->resolve($request);

        $data = $request->validate([
            'device_id' => ['required', 'uuid'],
            'fcm_token' => ['required', 'string', 'max:4096'],
            'platform' => ['required', 'in:android,ios'],
            'locale' => ['required', 'in:ar,en'],
        ]);

        $accessToken = $request->user()->currentAccessToken();

        $deviceId = strtolower($data['device_id']);

        $tokenHash = hash('sha256', $data['fcm_token']);

        try {
            DB::transaction(function () use (
                $context,
                $data,
                $accessToken,
                $deviceId,
                $tokenHash
            ) {
                // Ensure the login session has not been revoked.
                $session = DB::table('personal_access_tokens')
                    ->where('id', $accessToken->id)
                    ->lockForUpdate()
                    ->first();

                abort_unless(
                    $session,
                    401,
                    'Login session has expired.'
                );

                // Remove an outdated registration for the same FCM token.
                DB::table('rt_b2b_device_tokens')
                    ->where('token_hash', $tokenHash)
                    ->where('device_id', '!=', $deviceId)
                    ->delete();

                $existing = DB::table('rt_b2b_device_tokens')
                    ->where('device_id', $deviceId)
                    ->lockForUpdate()
                    ->first();

                $values = [
                    'user_id' => $context['user_id'],
                    'company_id' => $context['company_id'],
                    'personal_access_token_id' => $accessToken->id,

                    'fcm_token' => Crypt::encryptString(
                        $data['fcm_token']
                    ),

                    'token_hash' => $tokenHash,
                    'platform' => $data['platform'],
                    'locale' => $data['locale'],
                    'is_active' => true,
                    'last_seen_at' => now(),
                    'updated_at' => now(),
                ];

                if ($existing) {
                    DB::table('rt_b2b_device_tokens')
                        ->where('id', $existing->id)
                        ->update($values);
                } else {
                    DB::table('rt_b2b_device_tokens')
                        ->insert(array_merge($values, [
                            'id' => (string) Str::uuid(),
                            'device_id' => $deviceId,
                            'created_at' => now(),
                        ]));
                }
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json([
                'message' => 'Concurrent device registration. Please retry.',
            ], 409);
        }

        return response()->json([
            'message' => 'Device registered successfully.',
            'data' => [
                'device_id' => $deviceId,
                'platform' => $data['platform'],
                'locale' => $data['locale'],
                'is_active' => true,
            ],
        ]);
    }

    public function destroy(
        Request $request,
        string $deviceId
    ): JsonResponse {

        $context = $this->context->resolve($request);

        $accessToken = $request->user()->currentAccessToken();

        DB::table('rt_b2b_device_tokens')
            ->where('device_id', strtolower($deviceId))
            ->where('user_id', $context['user_id'])
            ->where('company_id', $context['company_id'])
            ->where(
                'personal_access_token_id',
                $accessToken->id
            )
            ->delete();

        return response()->json([
            'message' => 'Device unregistered successfully.',
        ]);
    }
}