<?php

namespace App\Http\Controllers\Api\V1\B2B\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\Company;
use App\Modules\Identity\Services\RegistrationDocuments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class CompanyRegistrationController extends Controller
{
   public function register(
    Request $request,
    RegistrationDocuments $documents
): JsonResponse {
    $request->merge([
        'country_code' => strtoupper(
            trim((string) $request->input('country_code', ''))
        ),
        'contact_email' => strtolower(
            trim((string) $request->input('contact_email', ''))
        ),
    ]);

    $multipart = str_starts_with(
        strtolower((string) $request->header('Content-Type')),
        'multipart/form-data'
    );

   $isPersonalAccount = $request->boolean('is_personal_account');

$attachmentRules = RegistrationDocuments::rules(
    $multipart
        || $request->boolean('registration_documents_required')
        || $request->allFiles() !== [],
    $request->input('business_type') === 'travel_agency',
    $isPersonalAccount
);

    $data = $request->validate([
        'legal_name' => ['required', 'string', 'max:255'],
        'display_name' => ['nullable', 'string', 'max:255'],

        'business_type' => [
            'required',
            Rule::in(['travel_agency', 'corporate']),
        ],

        'registration_no' => ['required', 'string', 'max:120'],
        'tax_no' => ['nullable', 'string', 'max:120'],

        'country_code' => [
            'required',
            'string',
            'size:2',
            'regex:/^[A-Z]{2}$/',
        ],

        'city' => ['required', 'string', 'max:150'],
        'address' => ['required', 'string', 'max:2000'],
        'employee_count' => ['nullable', 'integer', 'min:0'],

        'contact_name' => ['required', 'string', 'max:255'],

        'contact_email' => [
            'required',
            'email',
            'max:255',
        ],

        'is_personal_account' => ['nullable', 'boolean'],

        'contact_phone' => ['required', 'string', 'max:30'],
        'contact_nationality' => ['required', 'string', 'max:100'],
        'contact_id_number' => ['required', 'string', 'max:120'],

        'password' => [
            'required',
            'string',
            'confirmed',
            'min:12',
            'regex:/[a-z]/',
            'regex:/[A-Z]/',
            'regex:/[0-9]/',
            'regex:/[^A-Za-z0-9]/',
        ],
    ] + $attachmentRules);

    $paths = [];

    try {
        $company = DB::transaction(function () use (
            $data,
            $documents,
            &$paths
        ) {
            /*
            |--------------------------------------------------------------------------
            | Registration Locks
            |--------------------------------------------------------------------------
            */

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                [
                    'b2b-registration-email:' .
                    $data['contact_email'],
                ]
            );

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                [
                    'b2b-registration:' .
                    $data['country_code'] . ':' .
                    $data['registration_no'],
                ]
            );

            /*
            |--------------------------------------------------------------------------
            | Check Existing Account
            |--------------------------------------------------------------------------
            */

            $owner = User::query()
                ->whereRaw('LOWER(email) = ?', [
                    $data['contact_email'],
                ])
                ->lockForUpdate()
                ->first();

            $company = null;
            $isResubmission = false;

            if ($owner) {
                $memberships = DB::table('rt_company_memberships')
                    ->where('user_id', $owner->id)
                    ->get();

                if ($memberships->count() !== 1) {
                    throw ValidationException::withMessages([
                        'contact_email' =>
                            'This email is already associated with an existing account.',
                    ]);
                }

                $membership = $memberships->first();

                $company = Company::query()
                    ->whereKey($membership->company_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Approved companies cannot register again.
                if ($company->status === 'approved') {
                    throw ValidationException::withMessages([
                        'contact_email' =>
                            'This email is already associated with an approved company.',
                    ]);
                }

                // Allow resubmission only for eligible company owners.
                if (
                    $membership->role_code !== 'company_admin'
                    || $membership->status !== 'pending'
                    || !in_array(
                        $company->status,
                        ['rejected'],
                        true
                    )
                    || $owner->hasVerifiedEmail()
                    || !Hash::check(
                        $data['password'],
                        $owner->password
                    )
                ) {
                    throw ValidationException::withMessages([
                        'contact_email' =>
                            'Unable to resubmit this registration. Please check your credentials or contact support.',
                    ]);
                }

                $isResubmission = true;
            }

            /*
            |--------------------------------------------------------------------------
            | Check Duplicate Company Registration
            |--------------------------------------------------------------------------
            */

            $duplicateQuery = DB::table('rt_companies')
                ->where(
                    'country_code',
                    $data['country_code']
                )
                ->where(
                    'registration_no',
                    $data['registration_no']
                );

            // Exclude the current company during resubmission.
            if ($isResubmission) {
                $duplicateQuery->where(
                    'id',
                    '!=',
                    $company->id
                );
            }

            if ($duplicateQuery->exists()) {
                throw ValidationException::withMessages([
                    'registration_no' =>
                        'A company with this registration already exists.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Create or Update Company
            |--------------------------------------------------------------------------
            */

            if (!$isResubmission) {
                $company = new Company();

                $company->id = (string) Str::uuid();
                $company->preferred_locale = 'en';
                $company->account_currency = 'USD';
                $company->created_by = null;
            }

            $company->legal_name = $data['legal_name'];

            $company->display_name =
                ($data['display_name'] ?? null)
                ?: $data['legal_name'];

            $company->business_type = $data['business_type'];

           if (array_key_exists('is_personal_account', $data)) {
    $company->is_personal_account = $data['is_personal_account'];
}
            $company->registration_no = $data['registration_no'];
            $company->tax_no = $data['tax_no'] ?? null;
            $company->country_code = $data['country_code'];
            $company->city = $data['city'];
            $company->address = $data['address'];
            $company->employee_count = $data['employee_count'] ?? null;

            // New and resubmitted applications require admin approval.
            $company->status = 'pending';

            $company->save();

            /*
            |--------------------------------------------------------------------------
            | Create or Update Company Owner
            |--------------------------------------------------------------------------
            */

            if (!$isResubmission) {
                $owner = new User();

                $owner->email = $data['contact_email'];

                $owner->password = Hash::make(
                    $data['password']
                );

                $owner->must_change_password = false;
                $owner->password_changed_at = now();
            }

            $owner->name = $data['contact_name'];

            $owner->save();

            /*
            |--------------------------------------------------------------------------
            | Create or Update Primary Company Contact
            |--------------------------------------------------------------------------
            */

            $contactData = [
                'full_name' => $data['contact_name'],
                'phone' => $data['contact_phone'],
                'nationality' => $data['contact_nationality'],

                'id_number_encrypted' => Crypt::encryptString(
                    $data['contact_id_number']
                ),

                'updated_at' => now(),
            ];

            $contactQuery = DB::table('rt_company_contacts')
                ->where('company_id', $company->id)
                ->where('user_id', $owner->id)
                ->where('contact_type', 'primary');

            if ($contactQuery->exists()) {
                $contactQuery->update($contactData);
            } else {
                DB::table('rt_company_contacts')->insert(
                    $contactData + [
                        'id' => (string) Str::uuid(),
                        'company_id' => $company->id,
                        'user_id' => $owner->id,
                        'contact_type' => 'primary',
                        'created_at' => now(),
                    ]
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Company Membership
            |--------------------------------------------------------------------------
            */

            if (!$isResubmission) {
                DB::table('rt_company_memberships')->insert([
                    'id' => (string) Str::uuid(),
                    'company_id' => $company->id,
                    'user_id' => $owner->id,
                    'role_code' => 'company_admin',
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Assign B2B Company Admin Role
            |--------------------------------------------------------------------------
            */

            $roleId = DB::table('rt_roles')
                ->where('portal', 'b2b')
                ->where('code', 'company_admin')
                ->value('id');

            if (!$roleId) {
                throw new \RuntimeException(
                    'B2B company_admin role is missing.'
                );
            }

            $roleExists = DB::table('rt_user_roles')
                ->where('user_id', $owner->id)
                ->where('company_id', $company->id)
                ->where('role_id', $roleId)
                ->exists();

            if (!$roleExists) {
                DB::table('rt_user_roles')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => $owner->id,
                    'role_id' => $roleId,
                    'company_id' => $company->id,
                    'created_at' => now(),
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Registration Documents
            |--------------------------------------------------------------------------
            */

            $documents->store(
                $company->id,
                $owner->id,
                $data,
                $paths
            );

            return $company;
        });

    } catch (Throwable $exception) {
        $documents->discard($paths);

        if ($exception instanceof ValidationException) {
            throw $exception;
        }

        // Do not expose sensitive request data.
        logger()->warning(
            'B2B registration could not be saved.',
            [
                'exception_type' => get_class($exception),
                'error_code' => $exception->getCode(),
            ]
        );

        throw new HttpException(
            503,
            'Registration could not be saved. Please try again.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Registration Response
    |--------------------------------------------------------------------------
    */

    // OTP is NOT sent during registration.
    // OTP will be sent after admin approval.

    return response()->json([
        'message' =>
            'Registration submitted successfully. Awaiting admin approval.',
        'company_id' => $company->id,
        'status' => 'pending_admin_approval',
        'documents_saved' => count($paths),
    ], 201);
}
}
