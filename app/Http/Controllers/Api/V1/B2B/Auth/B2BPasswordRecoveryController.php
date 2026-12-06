<?php

namespace App\Http\Controllers\Api\V1\B2B\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\B2BPasswordRecovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class B2BPasswordRecoveryController extends Controller
{
    private const ACCOUNT = [
        'email' => ['required', 'string', 'email', 'max:255'],
        'company_id' => ['required', 'uuid'],
    ];

    public function forgot(Request $request, B2BPasswordRecovery $recovery): JsonResponse
    {
        $data = $request->validate(self::ACCOUNT);

        $recovery->requestLink(strtolower($data['email']), strtolower($data['company_id']));

        return response()->json([
            'message' => 'If the account is eligible, a password reset link will be sent.',
        ], 202);
    }

    public function reset(Request $request, B2BPasswordRecovery $recovery): JsonResponse
    {
        $data = $request->validate(self::ACCOUNT + [
            'token' => ['required', 'string', 'max:128'],
            'password' => [
                'bail', 'required', 'string', 'confirmed',
                Password::min(12)->mixedCase()->numbers()->symbols(),
                static function (string $attribute, #[\SensitiveParameter] string $value, \Closure $fail): void {
                    if (strlen($value) > 72 || str_contains($value, "\0")) {
                        $fail('The password must fit within 72 bytes and contain no null bytes.');
                    }
                },
            ],
        ]);

        if (! $recovery->reset(
            strtolower($data['email']),
            strtolower($data['company_id']),
            $data['token'],
            $data['password'],
        )) {
            return response()->json(['message' => 'The password reset link is invalid or expired.'], 422);
        }

        return response()->json(['message' => 'Password reset successfully. Please sign in.']);
    }
}
