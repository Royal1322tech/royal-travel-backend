<?php

namespace App\Modules\Transportation\Services;

use App\Models\User;
use App\Modules\Transportation\Enums\ApplicationStatus as State;
use App\Modules\Transportation\Models\{Partner,PartnerApplication,Vehicle,Driver,PartnerBankAccount,TransportDocument,Inspection,DriverAssignment,ActivityLog,CoverageArea};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminTransportationService
{
    public const PHOTO_TYPES = ['front_photo','rear_photo','right_photo','left_photo','interior_photo','luggage_space_photo','vin_photo'];
    public const DOCUMENTS = [
        'partner'=>['identity_front','identity_back','profile_photo','criminal_record','commercial_registration','representative_identity_front','representative_identity_back','authorization','tax_certificate','transportation_license','company_logo'],
        'vehicle'=>['registration_front','registration_back','insurance','front_photo','rear_photo','right_photo','left_photo','interior_photo','luggage_space_photo','vin_photo','proof_of_ownership','inspection_report'],
        'driver'=>['driving_license_front','driving_license_back','identity_front','identity_back','profile_photo','medical_fitness','criminal_record'],
        'bank_account'=>['bank_account_proof'],
    ];

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['transportation'=>$message]);
    }

    private function save(Model $model, array $attributes): Model
    {
        $model->forceFill($attributes)->save();
        return $model;
    }

    public function editable(PartnerApplication $app): bool
    {
        return in_array($app->status, [State::Draft, State::UpdateRequired], true);
    }

    private function lock(string $id): PartnerApplication
    {
        return PartnerApplication::query()->lockForUpdate()->findOrFail($id);
    }

    private function editGuard(PartnerApplication $app): void
    {
        if (!$this->editable($app)) $this->fail('This application is locked for review. Request an update first.');
    }

    private function log(PartnerApplication $app, User|WebsiteApplicationActor|null $actor, string $event, string $subject='application', ?string $id=null, ?string $from=null, ?string $to=null, ?string $reason=null): void
    {
        $this->save(new ActivityLog, [
            'provider_id'=>$app->provider_id,'application_id'=>$app->id,'actor_type'=>$actor instanceof User?'admin':'partner',
            'actor_user_id'=>$actor instanceof User?$actor->id:null,'event'=>$event,'subject_type'=>$subject,'subject_id'=>$id ?? $app->id,
            'previous_status'=>$from,'new_status'=>$to,'reason'=>$reason,'is_internal'=>true,'created_at'=>now(),
        ]);
    }

    private function transition(PartnerApplication $app, User|WebsiteApplicationActor $actor, State $next, array $extra=[], ?string $reason=null): void
    {
        if (!$app->status->canTransitionTo($next)) $this->fail('This action is not allowed in the current application status.');
        $from=$app->status->value;
        $this->save($app, array_merge($extra,['status'=>$next]));
        $this->log($app,$actor,'application_status_changed','application',$app->id,$from,$next->value,$reason);
    }

    private function makeApplication(Partner $partner, ?User $actor, string $type): PartnerApplication
    {
        $app = new PartnerApplication;
        $this->save($app, [
            'provider_id'=>$partner->id,'application_no'=>'APP-'.strtoupper((string) Str::ulid()),
            'application_type'=>$type,'source'=>$actor?'admin':'website','status'=>State::Draft,'created_by_user_id'=>$actor?->id,
        ]);
        $this->log($app,$actor,'application_created');
        return $app;
    }

    public function createPartner(array $data, User $actor): PartnerApplication
    {
        return $this->createPartnerApplication($data, $actor);
    }

    public function createWebsitePartner(array $data, string $tokenHash): PartnerApplication
    {
        return DB::transaction(function () use ($data, $tokenHash) {
            $app = $this->createPartnerApplication($data, null);
            $this->save($app, [
                'website_token_hash' => $tokenHash,
                'website_token_expires_at' => now()->addDays((int) config('transportation.website_token_days', 90)),
            ]);
            return $app;
        });
    }

    private function createPartnerApplication(array $data, ?User $actor): PartnerApplication
    {
        return DB::transaction(function () use ($data,$actor) {
            $partner = new Partner;
            $this->save($partner,array_merge($data,['status'=>'pending']));
            $this->save(new CoverageArea, [
                'provider_id'=>$partner->id,'country_code'=>$partner->country_code,'region'=>$partner->region,'city'=>$partner->city,'is_active'=>true,
            ]);
            return $this->makeApplication($partner,$actor,'onboarding');
        });
    }

    private function authorizeEdit(PartnerApplication $app, User|WebsiteApplicationActor $actor): void
    {
        if ($actor instanceof WebsiteApplicationActor) $actor->authorize($app);
        $this->editGuard($app);
    }

    public function addition(string $provider, string $type, User $actor): PartnerApplication
    {
        return DB::transaction(function () use ($provider,$type,$actor) {
            $partner=Partner::query()->lockForUpdate()->findOrFail($provider);
            if ($partner->status !== 'active') $this->fail('Only an activated partner can submit a separate fleet addition. Open its onboarding application first.');
            $existing=$partner->applications()->whereNotIn('status',['approved','rejected','withdrawn'])->first();
            if ($existing) $this->fail('An open application already exists for this partner. Complete it first.');
            return $this->makeApplication($partner,$actor,$type);
        });
    }

    public function updatePartner(string $id, array $data, User|WebsiteApplicationActor $actor): void
    {
        DB::transaction(function () use ($id,$data,$actor) {
            $app=$this->lock($id); $this->authorizeEdit($app,$actor);
            if ($app->application_type->value!=='onboarding') $this->fail('Existing approved partner details cannot be edited through a fleet addition.');
            $partner=$app->partner()->lockForUpdate()->firstOrFail();
            if ($data['partner_type'] !== $partner->partner_type->value) $this->fail('Partner type cannot change after creation.');
            if ((bool)$data['owner_is_driver'] !== (bool)$partner->owner_is_driver && $partner->drivers()->where('is_partner_owner',true)->exists()) $this->fail('Owner-driver designation cannot change while an owner-driver record exists.');
            if ($partner->country_code !== $data['country_code'] && ($partner->vehicles()->exists()||$partner->drivers()->exists())) $this->fail('Country cannot change after adding fleet records.');
            $this->save($partner,$data);
            CoverageArea::query()->where('provider_id',$partner->id)->update(['is_active'=>false,'updated_at'=>now()]);
            $area=CoverageArea::query()->where('provider_id',$partner->id)->where('country_code',$partner->country_code)->where('region',$partner->region)->where('city',$partner->city)->first() ?? new CoverageArea;
            $this->save($area,['provider_id'=>$partner->id,'country_code'=>$partner->country_code,'region'=>$partner->region,'city'=>$partner->city,'is_active'=>true]);
            $this->invalidateDocs($app,'partner',null);
            foreach ($app->drivers()->where('is_partner_owner',true)->get() as $driver) {
                $this->save($driver,['full_name'=>$partner->company_name,'phone'=>$partner->phone]);
                $this->invalidateDocs($app,'driver',$driver->id);
            }
            $this->log($app,$actor,'partner_updated','partner',$partner->id);
        });
    }

    private function invalidateDocs(PartnerApplication $app, string $subject, ?string $id): void
    {
        $q=$app->documents()->where('subject_type',$subject)->whereNotIn('status',['superseded','rejected','expired']);
        if ($subject!=='partner') $q->where($subject.'_id',$id);
        $q->update(['status'=>'update_required','review_reason'=>'Subject data changed; upload current evidence.','updated_at'=>now()]);
    }

    public function vehicle(string $appId,array $data,User|WebsiteApplicationActor $actor,?string $vehicleId=null): Vehicle
    {
        return DB::transaction(function () use ($appId,$data,$actor,$vehicleId) {
            $app=$this->lock($appId); $this->authorizeEdit($app,$actor);
            if ($app->application_type->value==='add_driver') $this->fail('This application is for driver additions only.');
            if ($actor instanceof WebsiteApplicationActor && !$vehicleId) {
                $limit = $app->partner->partner_type->value === 'individual'
                    ? (int) config('transportation.website_max_individual_vehicles', 1)
                    : (int) config('transportation.website_max_vehicles', 10);
                if ($app->vehicles()->count() >= $limit) $this->fail('Vehicle limit reached for this application.');
            }
            $vehicle=$vehicleId ? $app->vehicles()->whereKey($vehicleId)->firstOrFail() : new Vehicle;
            $this->save($vehicle,array_merge($data,[
                'provider_id'=>$app->provider_id,'application_id'=>$app->id,'status'=>'pending','approval_status'=>'pending','operation_status'=>'inactive',
            ]));
            if ($vehicleId) {
                $this->invalidateDocs($app,'vehicle',$vehicle->id);
                $app->inspections()->where('vehicle_id',$vehicle->id)->whereIn('status',['scheduled','passed'])->update(['status'=>'cancelled','updated_at'=>now()]);
            }
            $this->log($app,$actor,$vehicleId?'vehicle_updated':'vehicle_added','vehicle',$vehicle->id);
            return $vehicle;
        });
    }

    public function driver(string $appId,array $data,User|WebsiteApplicationActor $actor,?string $driverId=null): Driver
    {
        return DB::transaction(function () use ($appId,$data,$actor,$driverId) {
            $app=$this->lock($appId); $this->authorizeEdit($app,$actor);
            $partner=$app->partner()->lockForUpdate()->firstOrFail();
            if ($actor instanceof WebsiteApplicationActor && !$driverId && $app->drivers()->count() >= (int) config('transportation.website_max_drivers', 20)) $this->fail('Driver limit reached for this application.');
            $driver=$driverId ? $app->drivers()->whereKey($driverId)->firstOrFail() : new Driver;
            if ($data['is_partner_owner']) {
                if ($partner->partner_type->value!=='individual'||!$partner->owner_is_driver) $this->fail('This partner is not designated as an owner-driver.');
                if ($partner->drivers()->where('is_partner_owner',true)->when($driverId,fn($q)=>$q->where('id','<>',$driverId))->exists()) $this->fail('This partner already has an owner-driver record.');
                $data['full_name']=$partner->company_name; $data['phone']=$partner->phone;
                $data['identity_number']=null; $data['identity_type']=null;
                $data['nationality_code']=null; $data['date_of_birth']=null;
                $data['address']=null; $data['email']=null;
            }
            $this->save($driver,array_merge($data,[
                'provider_id'=>$app->provider_id,'application_id'=>$app->id,'status'=>'pending','approval_status'=>'pending','operation_status'=>'offline',
            ]));
            if ($driverId) $this->invalidateDocs($app,'driver',$driver->id);
            $this->log($app,$actor,$driverId?'driver_updated':'driver_added','driver',$driver->id);
            return $driver;
        });
    }

    public function bank(string $appId,array $data,User $actor): void
    {
        DB::transaction(function () use ($appId,$data,$actor) {
            $app=$this->lock($appId); $this->editGuard($app);
            if ($app->application_type->value!=='onboarding') $this->fail('Bank account changes need a separate settlement review.');
            $existing=$app->bankAccounts()->first();
            $data['account_number']=$data['account_number']??null; $data['iban']=$data['iban']??null;
            $bank=$this->save($existing??new PartnerBankAccount,array_merge($data,['provider_id'=>$app->provider_id,'application_id'=>$app->id,'status'=>'pending','verified_at'=>null]));
            if ($existing) $this->invalidateDocs($app,'bank_account',$bank->id);
            $this->log($app,$actor,$existing?'bank_account_updated':'bank_account_added','bank_account',$bank->id);
        });
    }

    public function reviewBank(string $id,string $bankId,string $decision,?string $reason,User $actor): void
    {
        DB::transaction(function () use ($id,$bankId,$decision,$reason,$actor) {
            $app=$this->lock($id);
            if (!in_array($app->status,[State::UnderReview,State::InspectionScheduled,State::InspectionFailed,State::PendingFinalApproval,State::Approved],true)) $this->fail('Start application review first.');
            $bank=$app->bankAccounts()->whereKey($bankId)->firstOrFail();
            if ($decision==='verified') {
                $proof=$app->documents()->where('bank_account_id',$bankId)->where('document_type','bank_account_proof')->where('status','verified')->latest('created_at')->first();
                if (!$proof||!$this->evidencePresent($proof,true)||($proof->expires_at&&$proof->expires_at->isBefore(today()))) $this->fail('A current verified bank account proof is required.');
            }
            $from=$bank->status->value;
            $this->save($bank,['status'=>$decision,'verified_at'=>$decision==='verified'?now():null]);
            $this->log($app,$actor,'bank_account_reviewed','bank_account',$bank->id,$from,$decision,$reason);
        });
    }

    private function subject(PartnerApplication $app,string $type,?string $id): Model
    {
        return match($type) {
            'partner'=>$id===null || $id===$app->provider_id ? $app->partner()->firstOrFail() : abort(404),
            'vehicle'=>$app->vehicles()->whereKey($id)->firstOrFail(),
            'driver'=>$app->drivers()->whereKey($id)->firstOrFail(),
            'bank_account'=>$app->bankAccounts()->whereKey($id)->firstOrFail(),
            default=>abort(404),
        };
    }

    public function upload(string $appId,array $data,UploadedFile $file,User|WebsiteApplicationActor $actor): void
    {
        $path=null; $disk=Storage::disk('local'); // Existing local disk is storage/app/private.
        try {
            DB::transaction(function () use ($appId,$data,$file,$actor,$disk,&$path) {
                $app=$this->lock($appId); $this->authorizeEdit($app,$actor);
                $type=$data['subject_type']; $kind=$data['document_type'];
                if ($actor instanceof WebsiteApplicationActor) {
                    if ($type === 'bank_account') $this->fail('Bank account documents are not accepted through website onboarding.');
                    if ($app->documents()->count() >= (int) config('transportation.website_max_documents', 400)) $this->fail('Document limit reached for this application.');
                    if ($app->documents()->sum('size_bytes') + $file->getSize() > (int) config('transportation.website_max_document_bytes', 262144000)) $this->fail('Application document storage limit reached.');
                }
                if (!in_array($kind,self::DOCUMENTS[$type] ?? [],true)) $this->fail('Invalid document type for the selected subject.');
                $subject=$this->subject($app,$type,$data['subject_id'] ?? null);
                if ($type==='partner' && $app->application_type->value!=='onboarding') $this->fail('Partner evidence belongs to the onboarding application.');
                $q=$app->documents()->where('subject_type',$type)->where('document_type',$kind)->where('status','<>','superseded');
                if ($type!=='partner') $q->where($type.'_id',$subject->id);
                $old=$q->latest('created_at')->first();
                $id=(string) Str::uuid();
                $extension=match($file->getMimeType()){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf',default=>$this->fail('Unsupported file content.')};
                if ((in_array($kind,self::PHOTO_TYPES,true)||in_array($kind,['profile_photo','company_logo'],true)) && $extension==='pdf') $this->fail('Photographs must be image files.');
                $directory='transportation/'.$app->provider_id.'/'.$app->id;
                $path=$disk->putFileAs($directory,$file,$id.'.'.$extension,['visibility'=>'private']);
                if (!is_string($path)||$path==='') $this->fail('Could not store the document.');
                $this->save(new TransportDocument,[
                    'id'=>$id,'provider_id'=>$app->provider_id,'application_id'=>$app->id,
                    'vehicle_id'=>$type==='vehicle'?$subject->id:null,'driver_id'=>$type==='driver'?$subject->id:null,
                    'bank_account_id'=>$type==='bank_account'?$subject->id:null,'subject_type'=>$type,'document_type'=>$kind,
                    'disk'=>'local','storage_path'=>$path,'mime_type'=>$file->getMimeType(),'size_bytes'=>$file->getSize(),
                    'sha256'=>hash_file('sha256',$file->getRealPath()),'issued_at'=>$data['issued_at']??null,'expires_at'=>$data['expires_at']??null,
                    'status'=>'pending','replaces_document_id'=>$old?->id,
                ]);
                if ($old) $this->save($old,['status'=>'superseded']);
                $this->log($app,$actor,'document_uploaded','document',$id);
            });
        } catch (\Throwable $e) {
            if (is_string($path)&&$path!=='') $disk->delete($path);
            throw $e;
        }
    }

    public function assign(string $appId,string $vehicleId,string $driverId,User|WebsiteApplicationActor $actor): void
    {
        DB::transaction(function () use ($appId,$vehicleId,$driverId,$actor) {
            $app=$this->lock($appId); $this->authorizeEdit($app,$actor);
            $vehicle=$app->partner->vehicles()->whereKey($vehicleId)->firstOrFail();
            $driver=$app->partner->drivers()->whereKey($driverId)->firstOrFail();
            $vehicleCurrent=$vehicle->application_id===$app->id; $driverCurrent=$driver->application_id===$app->id;
            if ($actor instanceof WebsiteApplicationActor && (!$vehicleCurrent || !$driverCurrent)) abort(404);
            if (!$vehicleCurrent && !$driverCurrent) $this->fail('At least one asset must belong to the current application.');
            if ((!$vehicleCurrent && $vehicle->approval_status?->value!=='approved')||(!$driverCurrent && $driver->approval_status?->value!=='approved')) $this->fail('Existing fleet members must already be approved.');
            if (DriverAssignment::query()->where('vehicle_id',$vehicleId)->where('driver_id',$driverId)->whereIn('status',['pending','active'])->exists()) $this->fail('This driver is already linked to this vehicle.');
            $assignment=$this->save(new DriverAssignment,[
                'provider_id'=>$app->provider_id,'vehicle_id'=>$vehicleId,'driver_id'=>$driverId,'status'=>'pending',
            ]);
            $this->log($app,$actor,'fleet_assignment_created','assignment',$assignment->id);
        });
    }

    public function endWebsiteAssignment(string $appId, string $assignmentId, WebsiteApplicationActor $actor): void
    {
        DB::transaction(function () use ($appId, $assignmentId, $actor) {
            $app = $this->lock($appId);
            $this->authorizeEdit($app, $actor);
            $assignment = $this->assignmentsFor($app)
                ->whereIn('vehicle_id', $app->vehicles()->select('id'))
                ->whereIn('driver_id', $app->drivers()->select('id'))
                ->whereKey($assignmentId)->firstOrFail();
            if ($assignment->status->value === 'ended') return;
            if ($assignment->status->value !== 'pending') $this->fail('Only pending driver assignments can be removed.');
            $this->save($assignment, ['status'=>'ended','ends_at'=>now()]);
            $this->log($app, $actor, 'fleet_assignment_ended', 'assignment', $assignment->id, 'pending', 'ended');
        });
    }

    private function evidencePresent(TransportDocument $doc,bool $verifyHash=false): bool
    {
        if ($doc->disk!=='local'||!str_starts_with($doc->storage_path,'transportation/'.$doc->provider_id.'/'.$doc->application_id.'/')) return false;
        $disk=Storage::disk('local');
        if (!$disk->exists($doc->storage_path)) return false;
        if (!$verifyHash) return true;
        $path=$disk->path($doc->storage_path);
        if (!is_readable($path)||!is_file($path)) return false;
        $hash=hash_file('sha256',$path);
        return is_string($hash)&&hash_equals($doc->sha256,$hash);
    }

    private function requirements(PartnerApplication $app)
    {
        $partner=$app->partner;
        $rules=DB::table('rt_transport_document_requirements')->where('country_code',$partner->country_code)
            ->whereIn('partner_type',['any',$partner->partner_type->value])->where('is_active',true)->where('is_required',true)->get();
        if ($rules->where('subject_type','partner')->isEmpty()||$rules->where('subject_type','vehicle')->isEmpty()||$rules->where('subject_type','driver')->isEmpty()) {
            $this->fail('Configure and confirm a document checklist for this country before submitting or approving.');
        }
        return $rules;
    }

    public function missing(PartnerApplication $app,bool $verified): array
    {
        $partner=$app->partner; $rules=$this->requirements($app); $missing=[];
        $onboarding=$app->application_type->value==='onboarding';
        if (!$onboarding && $partner->status!=='active') $missing[]='Partner must be active.';
        $vehicles=$app->vehicles()->get(); $drivers=$app->drivers()->get();
        if (($onboarding||$app->application_type->value==='add_vehicle') && $vehicles->isEmpty()) $missing[]='Add at least one vehicle.';
        if (($onboarding||$app->application_type->value==='add_driver') && $drivers->isEmpty()) $missing[]='Add at least one driver.';
        if ($onboarding&&$partner->owner_is_driver&&!$drivers->contains(fn($d)=>$d->is_partner_owner)) $missing[]='Add the owner as a driver.';
        $subjects=[];
        if ($onboarding) $subjects[]=['partner',$partner,$partner->company_name];
        foreach ($vehicles as $v) {
            $subjects[]=['vehicle',$v,$v->brand.' '.$v->model];
            if (!$v->vin||!$v->plate_key||!$v->registration_expires_at||!$v->insurance_expires_at||$v->registration_expires_at->isBefore(today())||$v->insurance_expires_at->isBefore(today())) $missing[]='Vehicle VIN, plate, registration or insurance is missing or expired.';
            if (!DB::table('rt_transport_vehicle_categories')->where('code',$v->vehicle_class)->where('is_active',true)->exists()) $missing[]='Vehicle category is no longer active.';
            if ($v->manufacturing_year<(int)config('transportation.minimum_vehicle_year',2020)||!$v->air_conditioning) $missing[]='Vehicle does not meet the configured age or air conditioning rule.';
        }
        foreach ($drivers as $d) {
            $subjects[]=['driver',$d,$d->full_name];
            if (!$d->driving_license_number||!$d->license_expires_at||$d->license_expires_at->isBefore(today())) $missing[]='Driving licence is incomplete or expired: '.$d->full_name;
        }
        foreach ($app->bankAccounts()->get() as $b) $subjects[]=['bank_account',$b,'Bank account'];
        foreach ($subjects as [$type,$subject,$label]) {
            $needed=$rules->where('subject_type',$type)->groupBy('document_type');
            if ($type==='vehicle') foreach (self::PHOTO_TYPES as $photo) if (!$needed->has($photo)) $needed->put($photo,collect());
            foreach ($needed as $kind=>$entries) {
                if ($type==='driver' && $subject->is_partner_owner && in_array($kind,['identity_front','identity_back','profile_photo','criminal_record'],true) && $onboarding && $rules->where('subject_type','partner')->where('document_type',$kind)->isNotEmpty()) continue;
                $q=$app->documents()->where('subject_type',$type)->where('document_type',$kind);
                if ($type!=='partner') $q->where($type.'_id',$subject->id);
                $doc=$q->where('status','<>','superseded')->latest('created_at')->first();
                $valid=$doc && in_array($doc->status->value,$verified?['verified']:['pending','verified'],true)
                    && $this->evidencePresent($doc,$verified)
                    && (!$doc->expires_at || !$doc->expires_at->isBefore(today()))
                    && (!$entries->contains(fn($r)=>(bool)$r->requires_expiry_date)||$doc->expires_at);
                if (!$valid) $missing[]=$label.' — '.str_replace('_',' ',$kind).($verified?' (verified/current required)':' (upload/current required)');
            }
        }
        if ($onboarding && !$this->assignmentsFor($app)->where('status','pending')->exists()) $missing[]='Link at least one vehicle to a driver.';
        if ($verified) {
            foreach ($vehicles as $vehicle) {
                $last=$app->inspections()->where('vehicle_id',$vehicle->id)->where('status','<>','cancelled')->latest('created_at')->first();
                if ($last?->status?->value!=='passed') $missing[]='Passed inspection required: '.$vehicle->brand.' '.$vehicle->model;
            }
        }
        return array_values(array_unique($missing));
    }

    public function assignmentsFor(PartnerApplication $app)
    {
        return DriverAssignment::query()->where('provider_id',$app->provider_id)->where(function($q) use ($app) {
            $q->whereIn('vehicle_id',$app->vehicles()->select('id'))->orWhereIn('driver_id',$app->drivers()->select('id'));
        });
    }

    private function checkComplete(PartnerApplication $app,bool $verified): void
    {
        $missing=$this->missing($app,$verified);
        if ($missing) throw ValidationException::withMessages(['transportation'=>$missing]);
    }

    public function submit(string $id,User|WebsiteApplicationActor $actor): void
    {
        DB::transaction(function () use ($id,$actor) {
            $app=$this->lock($id);
            if ($actor instanceof WebsiteApplicationActor) {
                $actor->authorize($app);
                if ($app->status === State::Pending) return;
            }
            $this->authorizeEdit($app,$actor); $this->checkComplete($app,false);
            if ($actor instanceof WebsiteApplicationActor) {
                $linked = $this->assignmentsFor($app)->where('status','pending')->pluck('vehicle_id')->all();
                if ($app->vehicles()->whereNotIn('id', $linked)->exists()) $this->fail('Link every vehicle to a driver before submitting.');
            }
            $this->transition($app,$actor,State::Pending,['submitted_at'=>now(),'decision_reason'=>null]);
            $app->vehicles()->update(['approval_status'=>'pending','updated_at'=>now()]);
            $app->drivers()->update(['approval_status'=>'pending','updated_at'=>now()]);
        });
    }

    public function startReview(string $id,User $actor): void
    {
        DB::transaction(function () use ($id,$actor) {
            $app=$this->lock($id);
            $this->transition($app,$actor,State::UnderReview,['review_started_at'=>now(),'reviewed_by_user_id'=>$actor->id]);
            $app->vehicles()->update(['approval_status'=>'under_review','updated_at'=>now()]);
            $app->drivers()->update(['approval_status'=>'under_review','updated_at'=>now()]);
        });
    }

    public function requestUpdate(string $id,string $reason,User $actor): void
    {
        DB::transaction(function () use ($id,$reason,$actor) {
            $app=$this->lock($id); $this->transition($app,$actor,State::UpdateRequired,['decision_reason'=>$reason,'reviewed_by_user_id'=>$actor->id],$reason);
            $app->vehicles()->update(['approval_status'=>'update_required','updated_at'=>now()]);
            $app->drivers()->update(['approval_status'=>'update_required','updated_at'=>now()]);
            $app->inspections()->where('status','scheduled')->update(['status'=>'cancelled','updated_at'=>now()]);
        });
    }

    public function verify(string $id,string $documentId,string $decision,?string $reason,User $actor): void
    {
        DB::transaction(function () use ($id,$documentId,$decision,$reason,$actor) {
            $app=$this->lock($id);
            if (!in_array($app->status,[State::UnderReview,State::InspectionScheduled,State::InspectionFailed,State::PendingFinalApproval],true)) $this->fail('Open the application for review before verifying evidence.');
            $doc=$app->documents()->whereKey($documentId)->firstOrFail();
            if (!in_array($doc->status->value,['pending','verified','rejected','update_required'],true)) $this->fail('This document version cannot be reviewed.');
            if ($decision==='verified' && !$this->evidencePresent($doc,true)) $this->fail('Stored evidence is missing or has changed. Request a replacement.');
            if ($decision==='verified' && $doc->expires_at && $doc->expires_at->isBefore(today())) $this->fail('Expired documents cannot be verified.');
            $from=$doc->status->value; $this->save($doc,['status'=>$decision,'review_reason'=>$reason,'reviewed_at'=>now(),'reviewed_by_user_id'=>$actor->id]);
            $this->log($app,$actor,'document_reviewed','document',$doc->id,$from,$decision,$reason);
        });
    }

    public function schedule(string $id,array $data,User $actor): void
    {
        DB::transaction(function () use ($id,$data,$actor) {
            $app=$this->lock($id);
            if (!in_array($app->status,[State::UnderReview,State::InspectionScheduled,State::InspectionFailed],true)) $this->fail('Inspection cannot be scheduled at this stage.');
            $vehicle=$app->vehicles()->whereKey($data['vehicle_id'])->firstOrFail();
            $last=$app->inspections()->where('vehicle_id',$vehicle->id)->where('status','<>','cancelled')->latest('created_at')->first();
            if ($last && in_array($last->status->value,['scheduled','passed'],true)) $this->fail('This vehicle already has a scheduled or passed inspection.');
            $inspection=$this->save(new Inspection,[
                'provider_id'=>$app->provider_id,'application_id'=>$app->id,'vehicle_id'=>$vehicle->id,'status'=>'scheduled',
                'scheduled_at'=>$data['scheduled_at'],'location'=>$data['location'],'inspector_user_id'=>$actor->id,
            ]);
            if ($app->status!==State::InspectionScheduled) $this->transition($app,$actor,State::InspectionScheduled);
            $this->log($app,$actor,'inspection_scheduled','inspection',$inspection->id);
        });
    }

    public function inspectionResult(string $id,string $inspectionId,array $data,User $actor): void
    {
        DB::transaction(function () use ($id,$inspectionId,$data,$actor) {
            $app=$this->lock($id);
            if (!in_array($app->status,[State::InspectionScheduled,State::InspectionFailed],true)) $this->fail('No inspection is in progress.');
            $inspection=$app->inspections()->whereKey($inspectionId)->firstOrFail();
            if ($inspection->status->value!=='scheduled') $this->fail('Only scheduled inspections can be completed.');
            if ($data['status']==='passed' && count($data['checklist']??[])!==5) $this->fail('Confirm all five inspection checks before passing the vehicle.');
            $this->save($inspection,['status'=>$data['status'],'checklist'=>$data['checklist']??[],'notes'=>$data['notes']??null,'completed_at'=>now(),'inspector_user_id'=>$actor->id]);
            $this->log($app,$actor,'inspection_completed','inspection',$inspection->id,'scheduled',$data['status']);
            if ($data['status']==='failed' && $app->status===State::InspectionScheduled) $this->transition($app,$actor,State::InspectionFailed);
        });
    }

    public function ready(string $id,User $actor): void
    {
        DB::transaction(function () use ($id,$actor) {
            $app=$this->lock($id); $this->checkComplete($app,true);
            $this->transition($app,$actor,State::PendingFinalApproval);
        });
    }

    public function approve(string $id,User $actor): void
    {
        DB::transaction(function () use ($id,$actor) {
            $app=$this->lock($id);
            if ($app->status!==State::PendingFinalApproval) $this->fail('Application is not ready for final approval.');
            $this->checkComplete($app,true);
            $partner=$app->partner()->lockForUpdate()->firstOrFail();
            if ($app->application_type->value==='onboarding') {
                if ($partner->status!=='pending') $this->fail('Partner is no longer pending.');
                $this->save($partner,['status'=>'active','activated_at'=>now()]);
            } elseif ($partner->status!=='active') $this->fail('Partner is not active.');
            $app->vehicles()->update(['status'=>'active','approval_status'=>'approved','operation_status'=>'inactive','approved_at'=>now(),'updated_at'=>now()]);
            $app->drivers()->update(['status'=>'active','approval_status'=>'approved','operation_status'=>'offline','approved_at'=>now(),'updated_at'=>now()]);
            foreach ($this->assignmentsFor($app)->where('status','pending')->get() as $assignment) {
                if ($assignment->vehicle?->approval_status?->value==='approved' && $assignment->driver?->approval_status?->value==='approved') $this->save($assignment,['status'=>'active','starts_at'=>now()]);
            }
            // No banking settlement or dispatch is enabled by approval.
            $this->transition($app,$actor,State::Approved,['approved_at'=>now(),'reviewed_by_user_id'=>$actor->id]);
        });
    }

    public function reject(string $id,string $reason,User $actor): void
    {
        DB::transaction(function () use ($id,$reason,$actor) {
            $app=$this->lock($id); $this->transition($app,$actor,State::Rejected,['decision_reason'=>$reason,'rejected_at'=>now(),'reviewed_by_user_id'=>$actor->id],$reason);
            if ($app->application_type->value==='onboarding') {
                $partner=$app->partner()->lockForUpdate()->firstOrFail();
                if ($partner->status==='pending') $this->save($partner,['status'=>'rejected']);
            }
            $app->vehicles()->update(['status'=>'rejected','approval_status'=>'rejected','operation_status'=>'inactive','updated_at'=>now()]);
            $app->drivers()->update(['status'=>'rejected','approval_status'=>'rejected','operation_status'=>'offline','updated_at'=>now()]);
            $this->assignmentsFor($app)->where('status','pending')->update(['status'=>'ended','ends_at'=>now(),'updated_at'=>now()]);
            $app->inspections()->where('status','scheduled')->update(['status'=>'cancelled','updated_at'=>now()]);
        });
    }

    public function note(string $id,string $note,User $actor): void
    {
        DB::transaction(function () use ($id,$note,$actor) { $app=$this->lock($id); $this->log($app,$actor,'admin_note','application',$app->id,null,null,$note); });
    }

    public function seedPolicy(string $country): void
    {
        DB::transaction(function () use ($country) {
            $sets=[
                'individual'=>['partner'=>['identity_front','identity_back','profile_photo','criminal_record']],
                'company'=>['partner'=>['commercial_registration','representative_identity_front','representative_identity_back']],
                'any'=>[
                    'vehicle'=>array_merge(['registration_front','registration_back','insurance'],self::PHOTO_TYPES),
                    'driver'=>['driving_license_front','driving_license_back','identity_front','identity_back','profile_photo'],
                    'bank_account'=>['bank_account_proof'],
                ],
            ];
            foreach ($sets as $type=>$subjects) foreach ($subjects as $subject=>$kinds) foreach ($kinds as $kind) {
                DB::table('rt_transport_document_requirements')->insertOrIgnore([
                    'id'=>(string) Str::uuid(),'country_code'=>$country,'partner_type'=>$type,'subject_type'=>$subject,'document_type'=>$kind,
                    'is_required'=>true,'requires_expiry_date'=>in_array($kind,['registration_front','insurance','driving_license_front'],true),
                    'is_active'=>true,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        });
    }
}
