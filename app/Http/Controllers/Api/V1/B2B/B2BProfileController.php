<?php

namespace App\Http\Controllers\Api\V1\B2B;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class B2BProfileController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (
            ! $user ||
            ! $token instanceof PersonalAccessToken
        ) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $token->can('b2b:access')) {
            return response()->json([
                'message' => 'Forbidden.',
            ], 403);
        }

        // Extract exactly one company scope from the token.
        $companyAbilities = collect($token->abilities ?? [])
            ->filter(
                fn ($ability) =>
                    is_string($ability) &&
                    str_starts_with($ability, 'company:')
            )
            ->values();

        if ($companyAbilities->count() !== 1) {
            return response()->json([
                'message' => 'Invalid company scope.',
            ], 403);
        }

        $companyId = substr(
            $companyAbilities->first(),
            strlen('company:')
        );

        if (! Str::isUuid($companyId)) {
            return response()->json([
                'message' => 'Invalid company scope.',
            ], 403);
        }

        // Verify that the company and membership are still active.
        $membership = DB::table('rt_company_memberships')
            ->join(
                'rt_companies',
                'rt_companies.id',
                '=',
                'rt_company_memberships.company_id'
            )
            ->where(
                'rt_company_memberships.user_id',
                $user->id
            )
            ->where(
                'rt_company_memberships.company_id',
                $companyId
            )
            ->where(
                'rt_company_memberships.status',
                'active'
            )
            ->whereNotNull('rt_company_memberships.approved_at')
            ->where(
                'rt_companies.status',
                'approved'
            )
            ->select([
                'rt_company_memberships.company_id',
                'rt_company_memberships.role_code',
                'rt_company_memberships.status as membership_status',

                'rt_companies.legal_name',
                'rt_companies.display_name',
                'rt_companies.status as company_status',
                'rt_companies.registration_no',
                'rt_companies.tax_no',
                'rt_companies.country_code',
                'rt_companies.preferred_locale',
                'rt_companies.account_currency',
                'rt_companies.business_type',
                'rt_companies.employee_count',
                'rt_companies.city',
                'rt_companies.address',
            ])
            ->first();

        if (! $membership) {
            return response()->json([
                'message' => 'Company access is not available.',
            ], 403);
        }

        return response()->json([
            'message' => 'Profile retrieved successfully.',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => DB::table('rt_company_contacts')
                        ->where('company_id', $companyId)
                        ->where('user_id', $user->id)->value('phone'),
                ],

                'company' => [
                    'id' => $membership->company_id,
                    'name' => $membership->display_name
                        ?: $membership->legal_name,
                    'legal_name' => $membership->legal_name,
                    'display_name' => $membership->display_name,
                    'status' => $membership->company_status,
                    'registration_no' => $membership->registration_no,
                    'tax_no' => $membership->tax_no,
                    'country_code' => $membership->country_code,
                    'preferred_locale' => $membership->preferred_locale,
                    'account_currency' => $membership->account_currency,
                    'business_type' => $membership->business_type,
                    'employee_count' => $membership->employee_count,
                    'city' => $membership->city,
                    'address' => $membership->address,
                ],

                'membership' => [
                    'role_code' => $membership->role_code,
                    'status' => $membership->membership_status,
                ],
            ],
        ]);
    }


public function update(Request $request): JsonResponse
{
    $user = $request->user();
    $token = $user?->currentAccessToken();

    if (! $user || ! $token instanceof PersonalAccessToken) {
        return response()->json([
            'message' => 'Unauthenticated.',
        ], 401);
    }

    if (! $token->can('b2b:access')) {
        return response()->json([
            'message' => 'Forbidden.',
        ], 403);
    }

    $companyAbilities = collect($token->abilities ?? [])
        ->filter(
            fn ($ability) =>
                is_string($ability) &&
                str_starts_with($ability, 'company:')
        )
        ->values();

    if ($companyAbilities->count() !== 1) {
        return response()->json([
            'message' => 'Invalid company scope.',
        ], 403);
    }

    $companyId = substr(
        $companyAbilities->first(),
        strlen('company:')
    );

    if (! Str::isUuid($companyId)) {
        return response()->json([
            'message' => 'Invalid company scope.',
        ], 403);
    }

    $data = $request->validate([
        'name' => ['sometimes', 'required', 'string', 'max:255'],
        'phone' => ['sometimes', 'required', 'string', 'max:30'],
        'display_name' => ['sometimes', 'nullable', 'string', 'max:255'],
        'employee_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
        'city' => ['sometimes', 'required', 'string', 'max:150'],
        'address' => ['sometimes', 'required', 'string', 'max:2000'],
        'preferred_locale' => ['sometimes', 'required', Rule::in(['ar', 'en'])],
    ]);

    DB::transaction(function () use ($request, $user, $companyId, $data): void {
        $company = DB::table('rt_companies')->where('id', $companyId)
            ->where('status', 'approved')->lockForUpdate()->first();
        $membership = DB::table('rt_company_memberships')
            ->where('company_id', $companyId)->where('user_id', $user->id)
            ->where('status', 'active')->whereNotNull('approved_at')
            ->lockForUpdate()->first();
        abort_unless($company && $membership, 403, 'Company access is not available.');

        // Verified identity and financial fields cannot be changed by this endpoint.
        foreach (['legal_name', 'registration_no', 'tax_no', 'country_code',
            'business_type', 'account_currency', 'status'] as $field) {
            if ($request->exists($field) && $request->input($field) !== $company->{$field}) {
                throw ValidationException::withMessages([$field => 'This field requires a separate verified change process.']);
            }
        }
        if ($request->exists('email') && $request->input('email') !== $user->email) {
            throw ValidationException::withMessages(['email' => 'Email changes require verification.']);
        }
        if ($data === []) {
            throw ValidationException::withMessages(['profile' => 'Provide at least one field to update.']);
        }

        $companyUpdates = array_intersect_key($data, array_flip([
            'display_name', 'employee_count', 'city', 'address', 'preferred_locale',
        ]));
        if ($companyUpdates !== []) {
            abort_unless($membership->role_code === 'company_admin', 403, 'Only the company administrator can edit company details.');
            DB::table('rt_companies')->where('id', $companyId)
                ->update($companyUpdates + ['updated_at' => now()]);
        }

        $contact = DB::table('rt_company_contacts')->where('company_id', $companyId)
            ->where('user_id', $user->id)->lockForUpdate()->first();
        if (array_key_exists('phone', $data) && !$contact) {
            throw ValidationException::withMessages(['phone' => 'No company contact record exists for this user.']);
        }
        if (array_key_exists('name', $data)) {
            $user->name = $data['name'];
            $user->saveOrFail();
        }
        $contactUpdates = [];
        if (array_key_exists('name', $data)) $contactUpdates['full_name'] = $data['name'];
        if (array_key_exists('phone', $data)) $contactUpdates['phone'] = $data['phone'];
        if ($contact && $contactUpdates !== []) {
            DB::table('rt_company_contacts')->where('id', $contact->id)
                ->update($contactUpdates + ['updated_at' => now()]);
        }
    });

    $phone = DB::table('rt_company_contacts')
        ->where('company_id', $companyId)
        ->where('user_id', $user->id)
        ->value('phone');

    return response()->json([
        'message' => 'Profile updated successfully.',
        'data' => [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $phone,
            ],
        ],
    ]);
}

}
