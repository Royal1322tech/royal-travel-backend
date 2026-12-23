<?php

namespace App\Http\Controllers\Api\V1\B2B\Bookings;

use App\Services\Bookings\BookingAmendments;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BookingAmendmentController
{
    public function __construct(private BookingAmendments $service) {}

    private function company(Request $request): string
    {
        abort_unless(config('booking_amendments.enabled'), 404);
        return $request->attributes->get('authenticated_company_id');
    }

    private function scope(Request $request)
    {
        return $this->service->query()->where('company_id', $this->company($request))
            ->where('created_by', $request->user()->id);
    }

    public function index(Request $request, ?string $booking = null)
    {
        $query = $this->scope($request);
        if ($booking !== null) {
            abort_unless($this->service->ownedBooking($booking, $this->company($request), $request->user()->id)->exists(), 404);
            $query->where('booking_id', $booking);
        }
        return response()->json($query->orderByDesc('created_at')->paginate(20)
            ->through(fn ($record) => $this->service->present($record)))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, string $booking)
    {
        $company = $this->company($request);
        $data = $request->validate(['requested_changes' => 'required|string|max:5000']);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $key), 422, 'Idempotency-Key required.');
        [$record, $created] = $this->service->create($booking, $company, $request->user()->id, hash('sha256', $key), $data['requested_changes']);
        return response()->json($this->service->present($record), $created ? 201 : 200)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $amendment)
    {
        $record = $this->scope($request)->where('id', $amendment)->first();
        abort_unless($record, 404);
        $record = $this->service->act($amendment, 'system', null, 'expire');
        return response()->json($this->service->detail($record))->header('Cache-Control', 'no-store');
    }

    public function action(Request $request, string $amendment)
    {
        $company = $this->company($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['accept', 'reject', 'cancel', 'message'])],
            'version' => 'required_if:action,accept,reject|integer|min:1|max:2147483647',
            'message' => 'required_if:action,message|nullable|string|max:5000',
        ]);
        $record = $this->service->act($amendment, 'customer', $request->user()->id, $data['action'], $data, $company);
        return response()->json($this->service->present($record))->header('Cache-Control', 'no-store');
    }
}
