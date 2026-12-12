<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BankAccountController extends Controller
{
    public function index()
    {
        return view('admin.wallet-topups.banks', [
            'banks' => DB::table('rt_bank_accounts')->orderBy('id')->get(),
        ]);
    }

    public function save(Request $request, ?int $id = null)
    {
        $data = $request->validate([
            'bank_name' => 'required|string|max:255',
            'account_name' => 'required|string|max:255',
            'account_number' => 'required|string|max:255',
            'iban' => 'nullable|string|max:255',
            'swift' => ['nullable', 'string', 'max:32', function ($attribute, $value, $fail) {
                if (!\App\Services\Finance\BankTransferFunding::validSwift($value)) {
                    $fail('SWIFT must contain 8 or 11 valid BIC characters. Confirm the supplied value with the business.');
                }
            }],
            'currency' => 'sometimes|in:USD,EGP',
            'details_confirmed' => 'sometimes|boolean',
            'is_active' => 'required|boolean',
        ]);
        $data['currency'] = $data['currency'] ?? 'USD';
        $data['swift'] = $data['swift'] ?? null;
        $data['iban'] = $data['iban'] ?? null;
        $data['details_confirmed'] = (bool) ($data['details_confirmed'] ?? false);
        if ($data['is_active'] && (!$data['details_confirmed'] || $data['currency'] !== 'USD')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'is_active' => 'Only business-confirmed USD accounts can be activated for funding.',
            ]);
        }

        DB::transaction(function () use ($request, $id, $data) {
            $before = null;
            if ($id !== null) {
                $before = DB::table('rt_bank_accounts')->where('id', $id)->lockForUpdate()->firstOrFail();
                DB::table('rt_bank_accounts')->where('id', $id)->update($data + ['updated_at' => now()]);
            } else {
                $id = DB::table('rt_bank_accounts')->insertGetId($data + [
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // Record the actor and changed field names, without copying sensitive bank identifiers.
            $changed = array_keys(array_filter($data, fn ($value, $field) =>
                $before === null || (string) $before->$field !== (string) $value,
                ARRAY_FILTER_USE_BOTH
            ));
            DB::table('rt_admin_audit_logs')->insert([
                'actor_user_id' => $request->user()->id,
                'action' => $before === null ? 'bank_account.created' : 'bank_account.updated',
                'target_type' => 'bank_account',
                'target_id' => (string) $id,
                'details' => json_encode(['changed_fields' => $changed], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Bank account saved. No wallet or booking operation was performed.');
    }
}
