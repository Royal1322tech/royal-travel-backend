<?php
namespace App\Modules\Transportation\Commercial;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class LeadTimeViolation extends ValidationException
{
    public function __construct(public readonly string $earliestPickupAt,public readonly int $minimumLeadMinutes)
    {
        $validator=Validator::make([],[]);
        $validator->errors()->add('pickup_at','Pickup is earlier than the minimum advance booking time.');
        parent::__construct($validator);
    }
    public function render(Request $request)
    {
        if (!$request->is('api/v1/b2b/transportation/*')) return null;
        return response()->json([
            'message'=>'Pickup is earlier than the minimum advance booking time.',
            'code'=>'BOOKING_TOO_SOON','minimum_lead_minutes'=>$this->minimumLeadMinutes,
            'earliest_pickup_at'=>$this->earliestPickupAt,'errors'=>$this->errors(),
        ],422)->header('Cache-Control','private, no-store');
    }
}
