<?php

namespace App\Modules\Transportation\Validation;

use App\Modules\Transportation\Models\{Partner, Vehicle, Driver};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait TransportationInput
{
    // Shared with the admin forms; only validated, normalized fields are persisted.
    private function inputString(Request $r, string $key): string
    {
        $value = $r->input($key);
        if ($value === null) return '';
        if (!is_string($value)) {
            throw \Illuminate\Validation\ValidationException::withMessages([$key => 'This field must be a string.']);
        }
        return $value;
    }

    private function partnerData(Request $r,?Partner $existing=null): array
    {
        $r->merge([
            'country_code'=>strtoupper(trim($this->inputString($r,'country_code'))),
            'nationality_code'=>strtoupper(trim($this->inputString($r,'nationality_code')))?:null,
            'owner_is_driver'=>$r->input('partner_type')==='individual' && $r->boolean('owner_is_driver'),
            'email'=>strtolower(trim($this->inputString($r,'email'))),
            'commercial_registration_number'=>strtoupper(trim($this->inputString($r,'commercial_registration_number')))?:null,
        ]);
        $data=$r->validate([
            'partner_type'=>['required',Rule::in(['individual','company'])],
            'company_name'=>'required|string|max:200','email'=>'required|email|max:254','phone'=>'required|string|max:32','whatsapp'=>'nullable|string|max:32',
            'country_code'=>'required|regex:/^[A-Z]{2}$/','region'=>'required|string|max:120','city'=>'required|string|max:120','address'=>'required|string|max:2000',
            'latitude'=>'nullable|numeric|between:-90,90|required_with:longitude','longitude'=>'nullable|numeric|between:-180,180|required_with:latitude','owner_is_driver'=>'required|boolean',
            'nationality_code'=>'required_if:partner_type,individual|nullable|regex:/^[A-Z]{2}$/','date_of_birth'=>'required_if:partner_type,individual|nullable|date|before:today',
            'identity_type'=>'required_if:partner_type,individual|nullable|in:national_id,passport',
            'identity_number'=>[$existing?'nullable':'required_if:partner_type,individual','nullable','string','max:120'],
            'legal_name'=>'required_if:partner_type,company|nullable|string|max:200','trade_name'=>'nullable|string|max:200',
            'commercial_registration_number'=>['required_if:partner_type,company','nullable','string','max:100',Rule::unique('rt_transport_providers','commercial_registration_number')->where('country_code',$r->input('country_code'))->ignore($existing?->id)],
            'tax_registration_number'=>'nullable|string|max:120','transportation_license_number'=>'nullable|string|max:120',
            'representative_name'=>'required_if:partner_type,company|nullable|string|max:200',
            'representative_identity_number'=>[$existing?'nullable':'required_if:partner_type,company','nullable','string','max:120'],
        ]);
        if ($data['partner_type']==='company') {
            foreach (['nationality_code','date_of_birth','identity_type','identity_number'] as $k) $data[$k]=null;
        } else {
            foreach (['legal_name','trade_name','commercial_registration_number','tax_registration_number','transportation_license_number','representative_name','representative_identity_number'] as $k) $data[$k]=null;
        }
        if ($existing) foreach (['identity_number','tax_registration_number','representative_identity_number'] as $k) if (empty($data[$k])) unset($data[$k]);
        return $data;
    }

    private function vehicleData(Request $r,?Vehicle $existing=null): array
    {
        $country=strtoupper(trim($this->inputString($r,'plate_country_code')));
        $region=trim($this->inputString($r,'plate_region'));
        $plate=trim($this->inputString($r,'plate_number'));
        $normal=fn($s)=>preg_replace('/[^\pL\pN]/u','',mb_strtoupper($s,'UTF-8'));
        $vin=strtoupper(preg_replace('/[\s-]+/','',trim($this->inputString($r,'vin'))));
        $r->merge(['vin'=>$vin,'plate_country_code'=>$country,'plate_key'=>$country.'|'.$normal($region).'|'.$normal($plate),'air_conditioning'=>$r->boolean('air_conditioning'),'accessibility_features'=>$r->input('accessibility_features',[])]);
        $data=$r->validate([
            'vehicle_class'=>['required',Rule::exists('rt_transport_vehicle_categories','code')->where('is_active',true)],
            'brand'=>'required|string|max:100','model'=>'required|string|max:100','manufacturing_year'=>'required|integer|min:'.config('transportation.minimum_vehicle_year',2020).'|max:'.(now()->year+1),
            'color'=>'required|string|max:60',
            'vin'=>['required','regex:/^[A-Z0-9]{5,50}$/',Rule::unique('rt_vehicles','vin')->ignore($existing?->id)],
            'plate_country_code'=>'required|regex:/^[A-Z]{2}$/','plate_region'=>'required|string|max:100','plate_number'=>'required|string|max:80|regex:/[\pL\pN]/u',
            'plate_key'=>['required','string','max:200',Rule::unique('rt_vehicles','plate_key')->ignore($existing?->id)],
            'engine_number'=>'nullable|string|max:120','seats'=>'required|integer|min:1|max:100','luggage_capacity'=>'required|integer|min:0|max:100',
            'fuel_type'=>'required|in:petrol,diesel,hybrid,electric,cng,other','transmission_type'=>'required|in:automatic,manual',
            'mileage_km'=>'nullable|integer|min:0|max:5000000','air_conditioning'=>'accepted','ownership_type'=>'required|in:owned,leased,authorized',
            'registration_expires_at'=>'required|date|after_or_equal:today','insurance_expires_at'=>'required|date|after_or_equal:today',
            'last_maintenance_at'=>'nullable|date|before_or_equal:today',
            'accessibility_features'=>'nullable|array','accessibility_features.*'=>'in:wheelchair_access,child_seat',
        ]);
        if ($existing && empty($data['engine_number'])) unset($data['engine_number']);
        return $data;
    }

    private function driverData(Request $r,?Driver $existing=null): array
    {
        $r->merge([
            'is_partner_owner'=>$r->boolean('is_partner_owner'),
            'nationality_code'=>strtoupper(trim($this->inputString($r,'nationality_code')))?:null,
            'license_country_code'=>strtoupper(trim($this->inputString($r,'license_country_code'))),
        ]);
        $d=$r->validate([
            'is_partner_owner'=>'required|boolean','full_name'=>'required_if:is_partner_owner,false|nullable|string|max:200',
            'phone'=>'required_if:is_partner_owner,false|nullable|string|max:40','email'=>'nullable|email|max:254',
            'nationality_code'=>'required_if:is_partner_owner,false|nullable|regex:/^[A-Z]{2}$/',
            'date_of_birth'=>'required_if:is_partner_owner,false|nullable|date|before:today','gender'=>'nullable|in:male,female,other,prefer_not_to_say',
            'identity_type'=>'required_if:is_partner_owner,false|nullable|in:national_id,passport',
            'identity_number'=>[$existing&&$existing->identity_number?'nullable':'required_if:is_partner_owner,false','nullable','string','max:120'],
            'address'=>'required_if:is_partner_owner,false|nullable|string|max:2000',
            'driving_license_number'=>[$existing?'nullable':'required','nullable','string','max:120'],
            'driving_license_type'=>'required|string|max:60','license_country_code'=>'required|regex:/^[A-Z]{2}$/',
            'license_issued_at'=>'required|date|before_or_equal:today','license_expires_at'=>'required|date|after_or_equal:today|after:license_issued_at',
            'experience_years'=>'required|integer|min:0|max:80','spoken_languages'=>'required|array|min:1','spoken_languages.*'=>'in:ar,en,fr,de,es,ru,it,other',
            'emergency_contact_name'=>'required|string|max:200','emergency_contact_phone'=>'required|string|max:40',
        ]);
        if ($existing) foreach (['identity_number','driving_license_number'] as $k) if (empty($d[$k])) unset($d[$k]);
        return $d;
    }

}
