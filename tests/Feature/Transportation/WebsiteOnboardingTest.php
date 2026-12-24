<?php

namespace Tests\Feature\Transportation;

use App\Models\User;
use App\Modules\Transportation\Models\{PartnerApplication, VehicleCategory, TransportDocument};
use App\Modules\Transportation\Services\AdminTransportationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WebsiteOnboardingTest extends TestCase
{
    use DatabaseTransactions;

    private const BASE = '/api/v1/transportation';
    private string $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test', DB::connection()->getDatabaseName(), 'Run against the dedicated test database only.');
        // Isolate each test's rate-limit bucket; keep throttling enabled.
        $ipHash = hash('sha256', static::class.'::'.$this->name());
        $this->withServerVariables([
            'REMOTE_ADDR' => '10.'.hexdec(substr($ipHash, 0, 2))
                .'.'.hexdec(substr($ipHash, 2, 2))
                .'.'.hexdec(substr($ipHash, 4, 2)),
        ]);
        config(['transportation.enabled' => true]);
        Storage::fake('local');
        $this->category = 'qa-'.Str::lower(Str::random(12));
        $category = new VehicleCategory;
        $category->forceFill(['code'=>$this->category,'name_en'=>'QA category','name_ar'=>'QA category','is_active'=>true,'sort_order'=>0])->save();
        app(AdminTransportationService::class)->seedPolicy('ZZ');
    }

    private function owner(bool $selfDrives = true): array
    {
        return [
            'partner_type'=>'individual','company_name'=>'QA Owner','email'=>'owner-'.Str::random(8).'@example.test',
            'phone'=>'+201000000001','country_code'=>'zz','region'=>'Cairo','city'=>'Cairo','address'=>'Synthetic address',
            'owner_is_driver'=>$selfDrives,'nationality_code'=>'zz','date_of_birth'=>'1985-05-20',
            'identity_type'=>'national_id','identity_number'=>'QA-IDENTITY-'.Str::random(10),
        ];
    }

    private function agency(): array
    {
        return [
            'partner_type'=>'company','company_name'=>'QA Agency','email'=>'agency-'.Str::random(8).'@example.test',
            'phone'=>'+201000000002','country_code'=>'ZZ','region'=>'Cairo','city'=>'Cairo','address'=>'Synthetic address',
            'owner_is_driver'=>false,'legal_name'=>'QA Legal Agency','commercial_registration_number'=>'QA-CR-'.Str::random(12),
            'representative_name'=>'QA Representative','representative_identity_number'=>'QA-ID-'.Str::random(12),
        ];
    }

    private function vehicle(): array
    {
        return [
            'vehicle_class'=>$this->category,'brand'=>'QA Brand','model'=>'QA Model',
            'manufacturing_year'=>now()->year,'color'=>'black','vin'=>strtoupper(Str::random(17)),
            'plate_country_code'=>'zz','plate_region'=>'Cairo','plate_number'=>'QA '.Str::random(10),
            'seats'=>4,'luggage_capacity'=>2,'fuel_type'=>'petrol','transmission_type'=>'automatic',
            'air_conditioning'=>true,'ownership_type'=>'owned','registration_expires_at'=>now()->addYear()->toDateString(),
            'insurance_expires_at'=>now()->addYear()->toDateString(),
        ];
    }

    private function driver(bool $owner = true): array
    {
        $data = [
            'is_partner_owner'=>$owner,'driving_license_number'=>'QA-LIC-'.Str::random(8),
            'driving_license_type'=>'private','license_country_code'=>'ZZ',
            'license_issued_at'=>now()->subYear()->toDateString(),'license_expires_at'=>now()->addYear()->toDateString(),
            'experience_years'=>6,'spoken_languages'=>['ar','en'],'emergency_contact_name'=>'QA Contact',
            'emergency_contact_phone'=>'+201000000003',
        ];
        if (!$owner) $data += [
            'full_name'=>'QA Driver','phone'=>'+201000000004','nationality_code'=>'ZZ','date_of_birth'=>'1990-01-01',
            'identity_type'=>'passport','identity_number'=>'QA-DRIVER-'.Str::random(10),'address'=>'Synthetic address',
        ];
        return $data;
    }

    private function create(array $partner): array
    {
        $r = $this->postJson(self::BASE.'/applications', $partner)->assertCreated()
            ->assertJsonPath('data.source','website')->assertJsonPath('data.status','draft');
        return [$r->json('data.application_id'), $r->json('access_token'), $r->json('data.partner.id')];
    }

    private function headers(string $token): array
    {
        return ['Authorization'=>'Bearer '.$token, 'Accept'=>'application/json'];
    }

    private function appUrl(string $id): string
    {
        return self::BASE.'/applications/'.$id;
    }

    private function upload(string $id, string $token, string $type, string $subject, string $document, bool $expiry): void
    {
        // Real small PNG content, never a genuine identity document.
        $file = UploadedFile::fake()->createWithContent('fixture.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aowAAAABJRU5ErkJggg=='));
        $data = ['subject_type'=>$type,'subject_id'=>$subject,'document_type'=>$document,'document'=>$file];
        if ($expiry) $data['expires_at'] = now()->addYear()->toDateString();
        $this->post($this->appUrl($id).'/documents',$data,$this->headers($token))->assertCreated();
    }

    public function test_feature_disabled_and_draft_creation_does_not_accept_client_approval(): void
    {
        config(['transportation.enabled'=>false]);
        $this->postJson(self::BASE.'/applications',$this->owner())->assertStatus(503);
        config(['transportation.enabled'=>true]);
        [$id,$token,$provider] = $this->create($this->owner()+['status'=>'approved','source'=>'admin','created_by_user_id'=>1]);
        $this->assertDatabaseHas('rt_transport_applications',['id'=>$id,'status'=>'draft','source'=>'website','created_by_user_id'=>null,'website_token_hash'=>hash('sha256',$token)]);
        $this->assertDatabaseHas('rt_transport_providers',['id'=>$provider,'status'=>'pending']);
        $this->assertDatabaseHas('rt_transport_activity_logs',['application_id'=>$id,'actor_type'=>'partner','actor_user_id'=>null]);
        $this->getJson($this->appUrl($id),$this->headers($token))->assertOk()
            ->assertJsonMissingPath('data.website_token_hash')->assertJsonMissingPath('data.partner.identity_number');
    }

    public function test_owner_driver_submission_uses_existing_admin_workflow_and_storage(): void
    {
        [$id,$token,$provider] = $this->create($this->owner());
        $url = $this->appUrl($id);
        $headers = $this->headers($token);
        $this->getJson(self::BASE.'/options?country_code=ZZ&partner_type=individual')->assertOk()->assertJsonPath('data.policy_configured',true);
        $this->postJson($url.'/submit',[],$headers)->assertUnprocessable();
        $vehicle = $this->postJson($url.'/vehicles',$this->vehicle()+['approval_status'=>'approved','operation_status'=>'available'],$headers)
            ->assertCreated()->assertJsonPath('data.vehicles.0.approval_status','pending')->json('vehicle_id');
        $driver = $this->postJson($url.'/drivers',$this->driver(),$headers)->assertCreated()
            ->assertJsonPath('data.drivers.0.is_partner_owner',true)->json('driver_id');
        $assignment = $this->postJson($url.'/assignments',['vehicle_id'=>$vehicle,'driver_id'=>$driver],$headers)->assertCreated()->json('data.assignments.0.id');
        $this->deleteJson($url.'/assignments/'.$assignment,[],$headers)->assertOk()->assertJsonPath('data.assignments.0.status','ended');
        $this->postJson($url.'/assignments',['vehicle_id'=>$vehicle,'driver_id'=>$driver],$headers)->assertCreated();
        $options = $this->getJson(self::BASE.'/options?country_code=ZZ&partner_type=individual')->json('data.required_documents');
        foreach ($options as $rule) {
            // The owner identity is attached to the partner, not duplicated as driver identity.
            if ($rule['subject_type']==='driver' && in_array($rule['document_type'],['identity_front','identity_back','profile_photo','criminal_record'],true)
                && collect($options)->contains(fn ($r) => $r['subject_type']==='partner' && $r['document_type']===$rule['document_type'])) continue;
            $subject = match($rule['subject_type']) {'partner'=>$provider,'vehicle'=>$vehicle,'driver'=>$driver};
            $this->upload($id,$token,$rule['subject_type'],$subject,$rule['document_type'],$rule['requires_expiry_date']);
        }
        $this->getJson($url,$headers)->assertOk()->assertJsonPath('data.can_submit',true);
        $this->postJson($url.'/submit',[],$headers)->assertOk()->assertJsonPath('data.status','pending')->assertJsonPath('data.editable',false);
        $this->postJson($url.'/submit',[],$headers)->assertOk()->assertJsonPath('data.status','pending');
        $this->postJson($url.'/vehicles',$this->vehicle(),$headers)->assertStatus(409);
        $this->assertDatabaseHas('rt_transport_fleet_assignments',['vehicle_id'=>$vehicle,'driver_id'=>$driver,'status'=>'pending']);
        $doc = TransportDocument::query()->where('application_id',$id)->firstOrFail();
        Storage::disk('local')->assertExists($doc->storage_path);
        $this->assertStringStartsWith('transportation/'.$provider.'/'.$id.'/',$doc->storage_path);
        $this->assertNotEmpty($doc->sha256);

        // The very same record is reviewed by the existing service; the website sees the transition.
        $admin = User::factory()->create();
        app(AdminTransportationService::class)->startReview($id,$admin);
        $this->getJson($url,$headers)->assertOk()->assertJsonPath('data.status','under_review');
        app(AdminTransportationService::class)->requestUpdate($id,'Replace evidence',$admin);
        $this->getJson($url,$headers)->assertOk()->assertJsonPath('data.status','update_required')->assertJsonPath('data.editable',true);
        $this->postJson($url.'/submit',[],$headers)->assertOk()->assertJsonPath('data.status','pending');
        $workflow = app(AdminTransportationService::class);
        $workflow->startReview($id,$admin);
        foreach (TransportDocument::query()->where('application_id',$id)->get() as $evidence) {
            $workflow->verify($id,$evidence->id,'verified',null,$admin);
        }
        $workflow->schedule($id,['vehicle_id'=>$vehicle,'scheduled_at'=>now()->addDay(),'location'=>'QA Inspection'],$admin);
        $inspection = PartnerApplication::query()->findOrFail($id)->inspections()->firstOrFail();
        $workflow->inspectionResult($id,$inspection->id,['status'=>'passed','checklist'=>['identity','mechanical','ac','cleanliness','safety']],$admin);
        $workflow->ready($id,$admin);
        $workflow->approve($id,$admin);
        $this->getJson($url,$headers)->assertOk()->assertJsonPath('data.status','approved')->assertJsonPath('data.partner.status','active')
            ->assertJsonPath('data.vehicles.0.approval_status','approved')->assertJsonPath('data.vehicles.0.operation_status','inactive')
            ->assertJsonPath('data.drivers.0.approval_status','approved')->assertJsonPath('data.drivers.0.operation_status','offline');
    }

    public function test_tenant_isolation_and_separate_agency_drivers(): void
    {
        [$one,$tokenOne] = $this->create($this->agency());
        [$two,$tokenTwo] = $this->create($this->owner(false));
        $first = $this->appUrl($one); $second = $this->appUrl($two);
        $headers = $this->headers($tokenOne);
        $this->getJson($first)->assertUnauthorized();
        $this->getJson($second,$headers)->assertNotFound();
        $this->postJson($second.'/vehicles',$this->vehicle(),$headers)->assertNotFound();
        $foreignCar = $this->postJson($second.'/vehicles',$this->vehicle(),$this->headers($tokenTwo))->assertCreated()->json('vehicle_id');
        $this->putJson($first.'/vehicles/'.$foreignCar,$this->vehicle(),$headers)->assertNotFound();
        $this->postJson($first.'/drivers',$this->driver(true),$headers)->assertUnprocessable();
        $driver = $this->postJson($first.'/drivers',$this->driver(false),$headers)->assertCreated()->json('driver_id');
        $this->postJson($first.'/vehicles',$this->vehicle(),$headers)->assertCreated();
        $this->postJson($first.'/vehicles',$this->vehicle(),$headers)->assertCreated();
        $this->postJson($first.'/assignments',['vehicle_id'=>$foreignCar,'driver_id'=>$driver],$headers)->assertNotFound();
        $this->getJson($first,$headers)->assertJsonCount(2,'data.vehicles')->assertJsonCount(1,'data.drivers');
        PartnerApplication::query()->whereKey($one)->update(['website_token_expires_at'=>now()->subDay()]);
        $this->getJson($first,$headers)->assertNotFound();
    }

    public function test_validation_rejects_expired_license_duplicate_vin_and_wrong_document_type(): void
    {
        [$id,$token,$provider] = $this->create($this->owner(false));
        $url = $this->appUrl($id); $headers=$this->headers($token);
        $invalid=$this->driver(false); $invalid['license_expires_at']=now()->subDay()->toDateString();
        $this->postJson($url.'/drivers',$invalid,$headers)->assertUnprocessable()->assertJsonValidationErrors('license_expires_at');
        $car=$this->vehicle();
        $this->postJson($url.'/vehicles',$car,$headers)->assertCreated();
        $this->postJson($url.'/vehicles',$car,$headers)->assertUnprocessable()->assertJsonValidationErrors('vin');
        $this->post($url.'/documents',[
            'subject_type'=>'partner','subject_id'=>$provider,'document_type'=>'bank_account_proof',
            'document'=>UploadedFile::fake()->create('test.pdf',1,'application/pdf'),
        ],$headers)->assertUnprocessable();
    }
}
