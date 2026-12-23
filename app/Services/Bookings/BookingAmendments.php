<?php

namespace App\Services\Bookings;

use App\Services\Notifications\B2BNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;

final class BookingAmendments
{
    const ACTIVE = ['pending', 'under_review', 'awaiting_customer_approval', 'approved'];

    public function query()
    {
        return DB::table('rt_booking_amendments');
    }

    public function ownedBooking(string $booking, string $company, int $user)
    {
        return DB::table('rt_bookings as b')
            ->join('rt_orders as o', 'o.id', '=', 'b.order_id')
            ->join('rt_suppliers as s', 's.id', '=', 'b.supplier_id')
            ->where('b.id', $booking)->where('b.company_id', $company)
            ->where('o.company_id', $company)->where('o.created_by', $user)
            ->where('b.channel', 'b2b')->where('o.channel', 'b2b')
            ->where('b.service_type', 'hotel')->where('s.code', 'RATEHAWK')
            ->select('b.*');
    }

    public function create(string $booking, string $company, int $user, string $key, string $changes): array
    {
        return DB::transaction(function () use ($booking, $company, $user, $key, $changes) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['amendment:'.$company.':'.$user.':'.$key]);
            $b = $this->ownedBooking($booking, $company, $user)->lock('FOR UPDATE OF b')->first();
            abort_unless($b, 404);
            $prior = $this->query()->where('company_id', $company)->where('created_by', $user)->where('request_key', $key)->first();
            if ($prior) {
                abort_unless($prior->booking_id === $booking && $prior->requested_changes === $changes, 409, 'Idempotency conflict.');
                return [$prior, false];
            }
            abort_unless($b->status === 'confirmed' && $b->confirmed_at, 409, 'Booking must be confirmed.');
            $active = $this->query()->where('booking_id', $booking)->whereIn('status', self::ACTIVE)->lockForUpdate()->first();
            if ($active && $active->status === 'awaiting_customer_approval') {
                $quote = $this->quotes($active->id)->first();
                if (Carbon::parse($quote->expires_at)->lte(now())) {
                    $this->event($active, 'expire', 'expired', 'system', null, null, $quote->version);
                    $active = null;
                }
            }
            abort_if($active, 409, 'An active amendment already exists.');
            $id = (string) Str::uuid();
            $this->query()->insert([
                'id' => $id, 'booking_id' => $booking, 'company_id' => $company, 'created_by' => $user,
                'requested_changes' => $changes, 'request_key' => $key, 'status' => 'pending',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $record = $this->query()->where('id', $id)->first();
            $this->event($record, 'create', 'pending', 'customer', $user);
            return [$record, true];
        });
    }

    public function quotes(string $id)
    {
        return DB::table('rt_booking_amendment_quotes')->where('amendment_id', $id)->orderByDesc('version');
    }

    public function present(object $record): array
    {
        return collect($record)->except('request_key')->all();
    }

    public function detail(object $record): array
    {
        return [
            'amendment' => $this->present($record),
            'quotations' => $this->quotes($record->id)->paginate(20, ['*'], 'quotes_page'),
            'history' => DB::table('rt_booking_amendment_events')->where('amendment_id', $record->id)
                ->select('id', 'actor_type', 'action', 'from_status', 'to_status', 'message', 'quote_version', 'created_at')
                ->orderByDesc('id')->paginate(50, ['*'], 'history_page'),
        ];
    }

    public function act(string $id, string $actor, ?int $user, string $action, array $data = [], ?string $company = null): object
    {
        $result = DB::transaction(function () use ($id, $actor, $user, $action, $data, $company) {
            $query = $this->query()->where('id', $id);
            if ($actor === 'customer') {
                $query->where('company_id', $company)->where('created_by', $user);
            }
            if ($actor === 'customer' && $action === 'accept') {
                $bookingId = (clone $query)->value('booking_id');
                abort_unless($bookingId, 404);
                DB::table('rt_bookings')->where('id', $bookingId)->lockForUpdate()->first();
            }
            $record = $query->lockForUpdate()->first();
            abort_unless($record, 404);
            $quote = $this->quotes($id)->first();
            if ($record->status === 'awaiting_customer_approval' && Carbon::parse($quote->expires_at)->lte(now())) {
                $this->event($record, 'expire', 'expired', 'system', null, null, $quote->version);
                return $action === 'expire' ? $query->first() : null;
            }
            if ($action === 'expire') {
                return $record;
            }
            $allowed = match ($actor.':'.$action) {
                'admin:review' => ['pending'],
                'admin:quote' => ['under_review', 'awaiting_customer_approval'],
                'admin:reject', 'customer:cancel' => ['pending', 'under_review', 'awaiting_customer_approval'],
                'customer:accept', 'customer:reject' => ['awaiting_customer_approval'],
                'admin:message', 'customer:message' => self::ACTIVE,
                default => [],
            };
            abort_unless(in_array($record->status, $allowed, true), 409, 'Invalid amendment transition.');
            $version = null;
            if ($actor === 'customer' && in_array($action, ['accept', 'reject'], true)) {
                abort_unless($quote && (int) $quote->version === (int) $data['version'], 409, 'Quotation is superseded.');
                $version = $quote->version;
                if ($action === 'accept') {
                    abort_unless($this->ownedBooking($record->booking_id, $company, $user)->where('b.status', 'confirmed')->whereNotNull('b.confirmed_at')->exists(), 409, 'Booking must be confirmed.');
                }
            }
            if ($action === 'quote') {
                abort_unless(Carbon::parse($data['expires_at'])->gt(now()), 422, 'Expiration must be in the future.');
                $version = ($quote->version ?? 0) + 1;
                DB::table('rt_booking_amendment_quotes')->insert([
                    'amendment_id' => $id, 'version' => $version, 'amount' => $data['amount'],
                    'currency' => $data['currency'], 'description' => $data['description'],
                    'expires_at' => Carbon::parse($data['expires_at'])->utc(), 'created_at' => now(),
                ]);
            }
            $status = match ($action) {
                'review' => 'under_review', 'quote' => 'awaiting_customer_approval',
                'accept' => 'approved', 'reject' => 'rejected', 'cancel' => 'cancelled',
                default => $record->status,
            };
            $this->event($record, $action, $status, $actor, $user, $data['message'] ?? null, $version);
            return $query->first();
        });
        abort_unless($result, 409, 'Quotation expired.');
        return $result;
    }

    private function event(object $record, string $action, string $status, string $actor, ?int $user, ?string $message = null, ?int $version = null): void
    {
        $event = DB::table('rt_booking_amendment_events')->insertGetId([
            'amendment_id' => $record->id, 'actor_user_id' => $user, 'actor_type' => $actor,
            'action' => $action, 'from_status' => $action === 'create' ? null : $record->status,
            'to_status' => $status, 'message' => $message, 'quote_version' => $version, 'created_at' => now(),
        ]);
        $this->query()->where('id', $record->id)->update(['status' => $status, 'updated_at' => now()]);
        app(B2BNotificationService::class)->sendToUser(
            $record->company_id, $record->created_by, 'booking_amendment',
            'Booking amendment update', 'تحديث طلب تعديل الحجز',
            'Your amendment request has a new update.', 'يوجد تحديث جديد على طلب تعديل الحجز.',
            ['amendment_id' => $record->id, 'booking_id' => $record->booking_id, 'status' => $status],
            null, 'amendment-event:'.$event
        );
    }

    public function expire(): void
    {
        $this->query()->where('status', 'awaiting_customer_approval')
            ->whereRaw('(SELECT expires_at FROM rt_booking_amendment_quotes WHERE amendment_id = rt_booking_amendments.id ORDER BY version DESC LIMIT 1) <= now()')
            ->orderBy('id')->chunkById(100, function ($records) {
                foreach ($records as $record) {
                    $this->act($record->id, 'system', null, 'expire');
                }
            });
    }
}
