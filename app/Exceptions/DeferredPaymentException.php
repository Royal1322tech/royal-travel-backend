<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Business refusals of the pay later contract: JSON {code, message} for clients, a form error for Admin/Portal. */
final class DeferredPaymentException extends HttpException
{
    private function __construct(int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($status, $message);
    }

    public static function unavailable(): self
    {
        return new self(409, 'PAY_LATER_UNAVAILABLE', 'Pay later is not available for this booking. Request a new quote or choose Pay now.');
    }

    public static function termsChanged(): self
    {
        return new self(409, 'PAY_LATER_TERMS_CHANGED', 'The accepted price or cancellation terms changed. Request a new quote and choose again.');
    }

    public static function windowExpired(): self
    {
        return new self(409, 'PAYMENT_WINDOW_EXPIRED', 'The payment deadline has passed.');
    }

    public static function notPayable(string $message = 'This booking cannot be paid now.'): self
    {
        return new self(409, 'BOOKING_NOT_PAYABLE', $message);
    }

    public static function insufficientBalance(): self
    {
        return new self(422, 'INSUFFICIENT_WALLET_BALANCE', 'The available wallet balance does not cover this booking.');
    }

    public static function documentUnavailable(): self
    {
        return new self(404, 'DOCUMENT_NOT_AVAILABLE', 'Booking documents are available after the booking is paid.');
    }

    public function render(Request $request): JsonResponse|RedirectResponse|null
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['code' => $this->errorCode, 'message' => $this->getMessage()], $this->getStatusCode())
                ->header('Cache-Control', 'no-store');
        }

        // Admin/Portal forms return to the form with the reason; plain page views keep the HTTP status.
        return $request->isMethod('GET') ? null : back()->withErrors(['payment' => $this->getMessage()]);
    }
}
