<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Contact\ContactEnquiries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ContactEnquiryController extends Controller
{
    public function store(Request $request, ContactEnquiries $service)
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'email' => 'required|email|max:254',
            'phone' => 'nullable|string|min:5|max:35',
            'country' => 'nullable|string|size:2|regex:/^[A-Za-z]{2}$/D',
            'company' => 'nullable|string|max:160',
            'subject' => 'required|string|min:3|max:160',
            'message' => 'required|string|min:10|max:2000',
        ]);
        $request->validate(['idempotency_key' => 'prohibited']);
        $key = $request->header('Idempotency-Key');
        validator(['idempotency_key' => $key], ['idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D']])->validate();
        foreach (['phone', 'country', 'company'] as $optional) {
            $data[$optional] = $data[$optional] ?? null;
        }
        $data['country'] = $data['country'] === null ? null : strtoupper($data['country']);
        $data['email'] = strtolower($data['email']);
        ksort($data);
        try {
            $result = $service->submit($data, $key, Auth::guard('sanctum')->user()?->id);
        } catch (Throwable $error) {
            if ($error instanceof HttpExceptionInterface) {
                throw $error;
            }
            Log::warning('Contact enquiry persistence unavailable.', ['error_type' => get_class($error)]);
            return response()->json(['message' => 'Unable to store your enquiry. Retry with the same Idempotency-Key.'], 503)
                ->header('Cache-Control', 'no-store');
        }
        return response()->json([
            'reference' => $result['reference'], 'status' => 'received',
            'message' => 'Your enquiry has been stored for Royal review.',
        ], $result['created'] ? 201 : 200)->header('Cache-Control', 'no-store');
    }
}
