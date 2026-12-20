<?php

namespace App\Http\Controllers\Admin;

use App\Services\Bookings\BookingAmendments;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BookingAmendmentController
{
    public function __construct(private BookingAmendments $service) {}

    public function index()
    {
        abort_unless(config('booking_amendments.enabled'), 404);
        return view('admin.amendments.index', ['records' => $this->service->query()->orderByDesc('created_at')->paginate(20)]);
    }

    public function show(string $amendment)
    {
        abort_unless(config('booking_amendments.enabled'), 404);
        $record = $this->service->act($amendment, 'system', null, 'expire');
        return view('admin.amendments.show', $this->service->detail($record));
    }

    public function action(Request $request, string $amendment)
    {
        abort_unless(config('booking_amendments.enabled'), 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(['review', 'quote', 'reject', 'message'])],
            'message' => 'required_if:action,message,reject|nullable|string|max:5000',
            'amount' => ['required_if:action,quote', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,6'],
            'currency' => 'required_if:action,quote|string|size:3|exists:rt_currencies,code',
            'description' => 'required_if:action,quote|string|max:5000',
            'expires_at' => 'required_if:action,quote|date|after:now',
        ]);
        $this->service->act($amendment, 'admin', $request->user()->id, $data['action'], $data);
        return back()->with('success', 'Amendment updated.');
    }
}
