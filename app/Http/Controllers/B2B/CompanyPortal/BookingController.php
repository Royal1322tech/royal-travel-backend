<?php

namespace App\Http\Controllers\B2B\CompanyPortal;

use App\Http\Controllers\Controller;
use App\Services\Bookings\BookingCancellationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BookingController extends Controller
{
    private function query(string $companyId)
    {
        return DB::table('rt_bookings as b')
            ->join('rt_orders as o', 'o.id', '=', 'b.order_id')
            ->leftJoin('rt_hotel_booking_details as hd', 'hd.booking_id', '=', 'b.id')
            ->leftJoin('rt_hotels as h', 'h.id', '=', 'hd.hotel_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.created_by')
            ->where('b.company_id', $companyId)
            ->where('o.company_id', $companyId)
            ->where('b.channel', 'b2b')
            ->where('o.channel', 'b2b')
            ->where(fn ($q)=>$q->whereNull('b.source')->orWhere('b.source','!=','offline')->orWhere('o.created_by',auth()->id()))
            ->where('b.service_type', 'hotel')
            ->select([
                'b.source', 'b.id',
                'b.booking_no',
                'b.status',
                'b.company_id',
                'b.service_type',
                'b.channel',
                'b.currency',
                'b.approved_total',
                'b.created_at',
                'b.confirmed_at',
                'o.order_no',
                'o.created_by',
                'u.name as employee_name',
                'h.name_en as hotel_name',
                'h.city_name',
                'h.country_code',
                'hd.check_in',
                'hd.check_out',
                'hd.rooms_count',
            ]);
    }

    public function index(Request $request)
    {
        $company = $request->attributes->get('portal_company');

        abort_unless($company, 403);

        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:50'],
            'employee' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $base = $this->query($company->id);

        $statusCounts = DB::query()
            ->fromSub(clone $base, 'records')
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = [
            'total' => $statusCounts->sum(),
            'confirmed' => $statusCounts->get('confirmed', 0),
            // Awaiting the supplier: both the legacy pending and pending_supplier states.
            'pending' => $statusCounts->get('pending', 0) + $statusCounts->get('pending_supplier', 0),
            'cancelled' => $statusCounts->get('cancelled', 0),
        ];

        $employees = DB::table('rt_company_memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.company_id', $company->id)
            ->whereIn('m.role_code', [
                'company_admin',
                'company_employee',
            ])
            ->select('u.id', 'u.name')
            ->distinct()
            ->orderBy('u.name')
            ->get();

        $query = clone $base;

        if (!empty($data['search'])) {
            $search = '%' . $data['search'] . '%';

            $query->where(function ($q) use ($search) {
                $q->where('b.booking_no', 'ilike', $search)
                    ->orWhere('o.order_no', 'ilike', $search)
                    ->orWhere('h.name_en', 'ilike', $search)
                    ->orWhere('u.name', 'ilike', $search);
            });
        }

        if (!empty($data['status'])) {
            $query->where('b.status', $data['status']);
        }

        if (!empty($data['employee'])) {
            $query->where('o.created_by', $data['employee']);
        }

        if (!empty($data['from'])) {
            $query->whereDate('hd.check_in', '>=', $data['from']);
        }

        if (!empty($data['to'])) {
            $query->whereDate('hd.check_in', '<=', $data['to']);
        }

        $bookings = $query
            ->orderByDesc('b.created_at')
            ->orderByDesc('b.id')
            ->paginate(20)
            ->withQueryString();

        $payments = app(\App\Services\Bookings\Deferred\DeferredPayments::class)->projectMany($bookings->getCollection()->pluck('id')->all());

        $statuses = $statusCounts->keys()->sort()->values();

        return view(
            'b2b.company-portal.bookings.index',
            compact(
                'company',
                'bookings',
                'payments',
                'employees',
                'statuses',
                'stats'
            )
        );
    }

    public function show(Request $request, string $id)
    {
        $company = $request->attributes->get('portal_company');

        abort_unless($company, 403);

        $booking = $this->query($company->id)
            ->where('b.id', $id)
            ->first();

        abort_unless($booking, 404);

        $guests = DB::table('rt_booking_guests')
            ->where('booking_id', $booking->id)
            ->select([
                'first_name',
                'last_name',
                'guest_type',
                'nationality_code',
                'room_index',
                'is_lead',
            ])
            ->orderBy('room_index')
            ->orderByDesc('is_lead')
            ->get();

        $payment = app(\App\Services\Bookings\Deferred\DeferredPayments::class)->project($booking->id);
        $service = app(BookingCancellationService::class);
        if (($booking->source ?? null)==='offline') app(\App\Services\Offline\OfflineBooking::class)->owned($booking->id,$company->id,$request->user()->id);
        $cancellation = $service->latest($booking->id);
        $cancellationPolicy = $service->preview($booking);
        $canCancelBooking = app(\App\Modules\Identity\Services\PermissionService::class)
            ->userCan($request->user(), 'bookings.cancel', $company->id);

        return view(
            'b2b.company-portal.bookings.show',
            compact('company', 'booking', 'payment', 'guests', 'cancellation', 'cancellationPolicy', 'canCancelBooking')
        );
    }

    public function cancellationPreview(Request $request, string $id, BookingCancellationService $service)
    {
        $company = $request->attributes->get('portal_company');
        abort_unless($company, 403);
        abort_unless($this->query($company->id)->where('b.id', $id)->exists(), 404);
        if (DB::table('rt_bookings')->where('id',$id)->value('source')==='offline') app(\App\Services\Offline\OfflineBooking::class)->owned($id,$company->id,$request->user()->id);
        $service->refreshPreview($id);

        return redirect()->route('company-portal.bookings.show', $id);
    }

    public function cancel(Request $request, string $id, BookingCancellationService $service)
    {
        $company = $request->attributes->get('portal_company');
        abort_unless($company, 403);
        abort_unless($this->query($company->id)->where('b.id', $id)->exists(), 404);
        $data = $request->validate([
            'reason' => 'required|string|max:1000',
            'preview_token' => 'required|string|size:64',
            'accept_cancellation_terms' => 'accepted',
            'accept_non_refundable' => 'sometimes|accepted',
        ]);
        if (DB::table('rt_bookings')->where('id',$id)->value('source')==='offline') app(\App\Services\Offline\OfflineBooking::class)->owned($id,$company->id,$request->user()->id);
        $service->submit($id, (int) $request->user()->getAuthIdentifier(), 'portal', $data);

        return redirect()->route('company-portal.bookings.show', $id);
    }
}