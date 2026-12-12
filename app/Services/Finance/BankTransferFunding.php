<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Modules\Identity\Services\PermissionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class BankTransferFunding
{
    public const VERSION = 'bank_transfer_v1';
    public const DISCLAIMER = 'Bank transfer does not reserve a room or lock its price. A receipt is not proof of received funds. Confirm the booking separately after funding, subject to fresh price and availability checks.';

    public static function enabled(): void
    {
        abort_unless(config('bank_transfer.enabled'), 403, 'Bank transfer funding is unavailable.');
    }

    public static function validSwift(?string $swift): bool
    {
        return $swift === null || (bool) preg_match('/\A[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?\z/', $swift);
    }

    public function banks(): array
    {
        return DB::table('rt_bank_accounts')->where('is_active', true)->where('details_confirmed', true)
            ->where('currency', 'USD')->orderBy('id')->get()->filter(fn ($bank) => self::validSwift($bank->swift))
            ->map(fn ($bank) => $this->bank($bank))->values()->all();
    }

    private function bank(object $bank): array
    {
        return array_intersect_key((array) $bank, array_flip([
            'id', 'bank_name', 'account_name', 'account_number', 'iban', 'swift', 'currency',
        ]));
    }

    public function owned(string $id, string $company, int $user): object
    {
        return DB::table('rt_wallet_topup_requests')->where('id', $id)->where('workflow_version', self::VERSION)
            ->where('company_id', $company)->where('user_id', $user)->firstOrFail();
    }

    public function create(string $company, int $user, array $data): object
    {
        self::enabled();
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        return DB::transaction(function () use ($company, $user, $data, $hash) {
            DB::table('rt_companies')->where('id', $company)->lockForUpdate()->firstOrFail();
            $query = DB::table('rt_wallet_topup_requests')->where('company_id', $company)
                ->where('user_id', $user)->where('request_key', $data['request_key']);
            if ($existing = $query->first()) {
                abort_unless($existing->workflow_version === self::VERSION && $existing->input_hash === $hash, 409, 'Idempotency key reused with different inputs.');
                return $existing;
            }
            $bank = DB::table('rt_bank_accounts')->where('id', $data['bank_account_id'])
                ->where('is_active', true)->where('details_confirmed', true)->firstOrFail();
            $currency = $data['currency'] ?? 'USD';
            $amount = $data['amount_cents'] ?? null;
            if ($bookingId = $data['booking_id'] ?? null) {
                $booking = DB::table('rt_bookings as b')->join('rt_orders as o', 'o.id', '=', 'b.order_id')
                    ->where('b.id', $bookingId)->where('b.company_id', $company)->where('o.company_id', $company)
                    ->where('o.created_by', $user)->where('b.channel', 'b2b')->where('b.service_type', 'hotel')
                    ->where('b.status', 'draft')->select('b.*')->lockForUpdate()->firstOrFail();
                $currency = trim($booking->currency);
                if (!is_numeric($booking->approved_total) || bccomp((string) $booking->approved_total, '0', 6) <= 0) {
                    throw ValidationException::withMessages(['booking_id' => 'A verified selling total is required.']);
                }
                $minor = bcmul((string) $booking->approved_total, '100', 6);
                if (bccomp($minor, bcadd($minor, '0', 0), 6) !== 0 || bccomp($minor, '100000000', 6) > 0) {
                    throw ValidationException::withMessages(['booking_id' => 'The booking total cannot be funded in supported minor units.']);
                }
                $amount = (int) $minor;
            }
            abort_unless($currency === 'USD' && trim($bank->currency) === 'USD', 422, 'Only USD wallet funding is supported. No currency conversion is available.');
            abort_unless(self::validSwift($bank->swift), 422, 'Bank SWIFT requires business confirmation.');
            $accountCurrency = DB::table('rt_b2b_finance_accounts')->where('company_id', $company)->value('currency');
            abort_if($accountCurrency !== null && trim($accountCurrency) !== 'USD', 422, 'Unsupported wallet currency.');
            $id = (string) Str::uuid();
            DB::table('rt_wallet_topup_requests')->insert([
                'id' => $id, 'company_id' => $company, 'user_id' => $user,
                'bank_account_id' => $bank->id, 'booking_id' => $bookingId,
                'amount_cents' => $amount, 'currency' => 'USD', 'workflow_version' => self::VERSION,
                'reference' => 'WAL-REF-'.strtoupper(Str::random(16)), 'request_key' => $data['request_key'],
                'input_hash' => $hash, 'bank_snapshot' => json_encode($this->bank($bank) + ['disclaimer' => self::DISCLAIMER], JSON_THROW_ON_ERROR),
                'status' => 'instructions', 'expires_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->event($id, 'created', $user, []);
            return $this->owned($id, $company, $user);
        }, 3);
    }

    public function submit(string $id, string $company, int $user, UploadedFile $file): object
    {
        self::enabled();
        $digest = hash_file('sha256', $file->getRealPath());
        $path = null;
        try {
            return DB::transaction(function () use ($id, $company, $user, $file, $digest, &$path) {
                $query = DB::table('rt_wallet_topup_requests')->where('id', $id)->where('workflow_version', self::VERSION)
                    ->where('company_id', $company)->where('user_id', $user);
                $row = $query->lockForUpdate()->firstOrFail();
                if ($row->status !== 'instructions') {
                    abort_unless(hash_equals($row->receipt_sha256 ?? '', $digest), 409, 'A different receipt has already been submitted.');
                    return $row;
                }
                $name = Str::uuid().'.'.$file->extension();
                $path = 'bank-transfer-receipts/'.$id.'/'.$name;
                $stored = $file->storeAs('bank-transfer-receipts/'.$id, $name, 'local');
                abort_unless($stored, 503, 'Receipt storage unavailable.');
                $query->update(['receipt_path' => $path, 'receipt_sha256' => $digest, 'receipt_mime' => $file->getMimeType(),
                    'status' => 'pending', 'submitted_at' => now(), 'updated_at' => now()]);
                $this->event($id, 'submitted', $user, []);
                return $this->owned($id, $company, $user);
            }); // No transaction retry after filesystem mutation.
        } catch (\Throwable $error) {
            if ($path) Storage::disk('local')->delete($path);
            throw $error;
        }
    }

    public function review(string $id, User $actor, array $data): void
    {
        self::enabled();
        $permissions = app(PermissionService::class);
        abort_unless($permissions->adminCan($actor, 'wallet_topups.manage') && $permissions->adminCan($actor, 'wallet_topups.view'), 403);
        DB::transaction(function () use ($id, $actor, $data, $permissions) {
            $query = DB::table('rt_wallet_topup_requests')->where('id', $id)->where('workflow_version', self::VERSION);
            $row = $query->lockForUpdate()->firstOrFail();
            $amount = (int) ($data['verified_amount_cents'] ?? $row->amount_cents);
            $currency = $data['verified_currency'] ?? trim($row->currency);
            $hash = hash('sha256', json_encode([$data['decision'], $amount, $currency,
                $data['bank_reference'] ?? null, $data['reason'] ?? null], JSON_THROW_ON_ERROR));
            if (in_array($row->status, ['approved', 'rejected'], true)) {
                abort_unless($row->decision_hash === $hash, 409, 'This request already has a different decision.');
                return;
            }
            abort_unless($row->status === 'pending', 409, 'Receipt submission is required before review.');
            $approve = $data['decision'] === 'approve';
            $referenceKey = null;
            if ($approve) {
                abort_unless($amount > 0 && $amount <= 100000000 && $currency === 'USD' && trim($row->currency) === 'USD', 422, 'Verified USD amount is required.');
                abort_unless(!empty($data['funds_received']) && !empty($data['bank_reference']), 422, 'Independently verify received funds and enter the bank reference.');
                if ($amount !== (int) $row->amount_cents) {
                    abort_unless($permissions->adminCan($actor, 'wallet_topups.adjust'), 403, 'Verified amount adjustment permission required.');
                    abort_unless(!empty($data['reason']), 422, 'An adjustment reason is required.');
                }
                $referenceKey = hash('sha256', $row->bank_account_id.':USD:'.mb_strtoupper(trim($data['bank_reference'])));
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['bank-transfer-reference:'.$referenceKey]);
                abort_if(DB::table('rt_wallet_topup_requests')->where('bank_reference_key', $referenceKey)->exists(), 409, 'Bank reference already credited.');
                $walletCurrency = DB::table('rt_b2b_finance_accounts')->where('company_id', $row->company_id)->value('currency');
                abort_if($walletCurrency !== null && trim($walletCurrency) !== 'USD', 422, 'Unsupported wallet currency.');
                app(B2BFinanceService::class)->apply($row->company_id, (string) $actor->id, [
                    'type' => 'wallet_topup', 'amount_cents' => $amount, 'reference' => $row->reference,
                    'reason' => 'Verified bank transfer '.$row->reference,
                ]);
            } else {
                abort_unless(!empty($data['reason']), 422, 'A rejection reason is required.');
            }
            $query->update([
                'status' => $approve ? 'approved' : 'rejected',
                'verified_amount_cents' => $approve ? $amount : null, 'verified_currency' => $approve ? $currency : null,
                'credited_amount_cents' => $approve ? $amount : 0,
                'bank_reference' => $data['bank_reference'] ?? null, 'bank_reference_key' => $referenceKey, 'decision_reason' => $data['reason'] ?? null,
                'decision_hash' => $hash, 'reviewed_by' => $actor->id, 'reviewed_at' => now(),
                'rejection_reason' => $approve ? null : $data['reason'], 'updated_at' => now(),
            ]);
            $this->event($id, $approve ? 'approved' : 'rejected', $actor->id, [
                'requested_amount_cents' => (int) $row->amount_cents, 'verified_amount_cents' => $approve ? $amount : null,
                'currency' => $currency, 'reason' => $data['reason'] ?? null, 'bank_reference' => $data['bank_reference'] ?? null,
            ]);
        }, 3);
    }

    private function event(string $request, string $event, int $actor, array $details): void
    {
        $id = (string) Str::uuid();
        DB::table('rt_bank_transfer_events')->insert([
            'id' => $id, 'request_id' => $request, 'event' => $event, 'actor_id' => $actor,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
            'notified_at' => $event === 'created' ? now() : null,
        ]);
        DB::afterCommit(fn () => app(BankTransferNotices::class)->deliver($id));
    }

    public function present(object $row): array
    {
        return [
            'id' => $row->id, 'reference' => $row->reference, 'booking_id' => $row->booking_id,
            'status' => $row->status, 'requested_amount_cents' => (int) $row->amount_cents, 'currency' => trim($row->currency),
            'verified_amount_cents' => $row->verified_amount_cents === null ? null : (int) $row->verified_amount_cents,
            'verified_currency' => $row->verified_currency,
            'credited_amount_cents' => $row->credited_amount_cents === null ? null : (int) $row->credited_amount_cents,
            'credited_currency' => $row->credited_amount_cents === null ? null : 'USD',
            'bank' => json_decode($row->bank_snapshot, true, flags: JSON_THROW_ON_ERROR),
            'has_receipt' => $row->receipt_path !== null, 'bank_reference' => $row->bank_reference,
            'decision_reason' => $row->decision_reason, 'disclaimer' => self::DISCLAIMER,
            'created_at' => Carbon::parse($row->created_at)->toISOString(),
            'submitted_at' => $row->submitted_at ? Carbon::parse($row->submitted_at)->toISOString() : null,
            'reviewed_at' => $row->reviewed_at ? Carbon::parse($row->reviewed_at)->toISOString() : null,
        ];
    }
}
