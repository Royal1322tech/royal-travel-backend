<?php

namespace App\Http\Controllers\Api\V1\B2B;

use App\Http\Controllers\Controller;
use App\Services\Finance\BankTransferFunding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class BankTransferController extends Controller
{
    public function banks(BankTransferFunding $service)
    {
        BankTransferFunding::enabled();
        return response()->json(['data' => $service->banks(), 'disclaimer' => BankTransferFunding::DISCLAIMER])
            ->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, BankTransferFunding $service)
    {
        BankTransferFunding::enabled();
        $data = $request->validate([
            'bank_account_id' => 'required|integer|min:1',
            'booking_id' => 'nullable|uuid',
            'amount_cents' => [\Illuminate\Validation\Rule::prohibitedIf($request->filled('booking_id')), 'required_without:booking_id', 'integer', 'min:1', 'max:100000000'],
            'currency' => [\Illuminate\Validation\Rule::prohibitedIf($request->filled('booking_id')), 'required_without:booking_id', 'string', 'in:USD'],
            'request_key' => 'required|string|min:16|max:100|regex:/\A[A-Za-z0-9_-]+\z/',
        ]);
        $data['booking_id'] = $data['booking_id'] ?? null;
        ksort($data);
        $row = $service->create($request->attributes->get('authenticated_company_id'), $request->user()->id, $data);
        return response()->json(['data' => $service->present($row)])->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request, string $id, BankTransferFunding $service)
    {
        BankTransferFunding::enabled();
        // Validate both actual detected content and decoded image dimensions.
        $request->validate([
            'accept_terms' => 'required|accepted',
            'receipt' => 'required|file|image|mimetypes:image/jpeg,image/png,image/webp|max:5120|dimensions:min_width=1,min_height=1,max_width=4000,max_height=4000',
        ]);
        $row = $service->submit($id, $request->attributes->get('authenticated_company_id'), $request->user()->id, $request->file('receipt'));
        return response()->json(['data' => $service->present($row)])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $id, BankTransferFunding $service)
    {
        BankTransferFunding::enabled();
        return response()->json(['data' => $service->present(
            $service->owned($id, $request->attributes->get('authenticated_company_id'), $request->user()->id)
        )])->header('Cache-Control', 'private, no-store');
    }

    public function receipt(Request $request, string $id, BankTransferFunding $service)
    {
        BankTransferFunding::enabled();
        $row = $service->owned($id, $request->attributes->get('authenticated_company_id'), $request->user()->id);
        return self::file($request, $row);
    }

    public static function file(Request $request, object $row)
    {
        // Legacy mock files have no validated content hash and are not served through the new flow.
        abort_unless($row->receipt_path && $row->receipt_sha256
            && str_starts_with($row->receipt_path, 'bank-transfer-receipts/'.$row->id.'/')
            && Storage::disk('local')->exists($row->receipt_path), 404, 'Receipt unavailable.');
        $download = $request->validate(['download' => 'sometimes|boolean'])['download'] ?? false;
        $method = $download ? 'download' : 'response';
        $extension = match ($row->receipt_mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => abort(404),
        };
        return Storage::disk('local')->$method($row->receipt_path, 'Receipt-'.$row->reference.'.'.$extension, [
            'Content-Type' => $row->receipt_mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
