<?php
namespace Tests\Feature\Transportation;

use App\Models\User;
use App\Modules\Transportation\Commercial\{CommercialPolicy,CommercialWorkflow,JourneyInput,RouteEstimator};
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;

final class CommercialWorkflowTest extends TestCase
{
    use DatabaseTransactions;
    private const BASE='/api/v1/b2b/transportation';
    private string $company;
    private User $member;
    private string $token;
    private string $provider;
    private string $category;
    private array $cars=[];
    private array $drivers=[];
    private string $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test',DB::connection()->getDatabaseName(),'Dedicated test database required.');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withoutVite();
        config(['transportation_commercial.enabled'=>true,'transportation_commercial.routes_key'=>'fake-test-key']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2030-02-01T10:00:00+00:00'));
        Http::preventStrayRequests();
        Http::fake(['https://routes.googleapis.com/*'=>Http::response(['routes'=>[['distanceMeters'=>120000,'duration'=>'3600s']]],200)]);
        DB::table('rt_transport_commercial_settings')->where('id',1)->update(['rental_lead_minutes'=>1440,'chauffeur_lead_minutes'=>1440,'hold_minutes'=>30,'buffer_minutes'=>30]);
        [$this->company,$this->member,$this->token]=$this->memberFixture();
        $this->withToken($this->token);
        $ip=hash('sha256',static::class.'::'.$this->name()); $this->withServerVariables(['REMOTE_ADDR'=>'10.'.hexdec(substr($ip,0,2)).'.'.hexdec(substr($ip,2,2)).'.'.hexdec(substr($ip,4,2))]);
        $this->provider=(string)Str::uuid();
        DB::table('rt_transport_providers')->insert(['id'=>$this->provider,'company_name'=>'QA commercial provider','status'=>'active','partner_type'=>'company']);
        $this->category='qa-'.Str::lower(Str::random(8));
        DB::table('rt_transport_vehicle_categories')->insert(['id'=>(string)Str::uuid(),'code'=>$this->category,'name_en'=>'QA car','name_ar'=>'سيارة','is_active'=>true,'sort_order'=>0]);
        DB::table('rt_transport_coverage_areas')->insert(['id'=>(string)Str::uuid(),'provider_id'=>$this->provider,'country_code'=>'EG','region'=>'QA','city'=>'QA Cairo','is_active'=>true]);
        for ($i=0;$i<3;$i++) {
            $car=(string)Str::uuid(); $driver=(string)Str::uuid();
            DB::table('rt_vehicles')->insert(['id'=>$car,'provider_id'=>$this->provider,'vehicle_class'=>$this->category,'seats'=>5,'luggage_capacity'=>3,'brand'=>'Test','model'=>'Car '.$i,
                'status'=>'active','approval_status'=>'approved','operation_status'=>'available','registration_expires_at'=>'2031-01-01','insurance_expires_at'=>'2031-01-01']);
            DB::table('rt_drivers')->insert(['id'=>$driver,'provider_id'=>$this->provider,'full_name'=>'QA driver '.$i,'status'=>'active','approval_status'=>'approved','operation_status'=>'available','license_expires_at'=>'2031-01-01']);
            DB::table('rt_transport_fleet_assignments')->insert(['id'=>(string)Str::uuid(),'provider_id'=>$this->provider,'vehicle_id'=>$car,'driver_id'=>$driver,'status'=>'active']);
            $this->cars[]=$car; $this->drivers[]=$driver;
        }
        $this->package=(string)Str::uuid();
        DB::table('rt_transport_rental_packages')->insert(['id'=>$this->package,'code'=>'qa-'.Str::lower(Str::random(8)),'name_en'=>'Four Hours','name_ar'=>'أربع ساعات','duration_type'=>'fixed','duration_minutes'=>240,'is_active'=>true]);
    }
    protected function tearDown(): void { CarbonImmutable::setTestNow(); parent::tearDown(); }
    private function memberFixture(): array
    {
        $user=User::factory()->create(); $company=(string)Str::uuid();
        DB::table('rt_companies')->insert(['id'=>$company,'legal_name'=>'QA commercial '.substr($company,0,8),'status'=>'approved']);
        DB::table('rt_company_memberships')->insert(['id'=>(string)Str::uuid(),'company_id'=>$company,'user_id'=>$user->id,'role_code'=>'company_admin','status'=>'active','approved_by'=>$user->id,'approved_at'=>now()]);
        DB::table('rt_user_roles')->insert(['company_id'=>$company,'user_id'=>$user->id,'role_id'=>DB::table('rt_roles')->where('portal','b2b')->where('code','company_admin')->value('id')]);
        return [$company,$user,$user->createToken('qa-commercial',['b2b:access','company:'.$company])->plainTextToken];
    }
    private function chauffeur(string $departure='2030-02-03T10:00:00+00:00'): array
    {
        return ['service_type'=>'chauffeur','trip_type'=>'one_way','country_code'=>'EG','city'=>'QA Cairo','currency'=>'EGP','passengers'=>3,'luggage'=>2,
            'trips'=>[['sequence'=>1,'from'=>['address'=>'QA Cairo','place_id'=>'test-origin'],'to'=>['address'=>'QA destination','place_id'=>'test-destination'],'departure_at'=>$departure]]];
    }
    private function contact(array $vehicles=[]): array
    {
        return ['request_key'=>(string)Str::uuid(),'vehicle_ids'=>$vehicles,'custom_request'=>$vehicles===[],'contact_name'=>'QA Contact','contact_phone'=>'+201000000000','contact_email'=>'qa@example.test'];
    }
    private function setRate(string $scope,string $id,string $mode,?int $rate,?int $max=null,string $currency='EGP'): void
    {
        DB::table('rt_transport_distance_rates')->insert(['id'=>(string)Str::uuid(),'scope_type'=>$scope,'scope_id'=>$id,'currency'=>$currency,
            'vehicle_id'=>$scope==='vehicle'?$id:null,'provider_id'=>$scope==='provider'?$id:null,'pricing_mode'=>$mode,
            'rate_minor'=>$rate,'max_distance_km'=>$max,'is_active'=>true]);
    }

    public function test_lead_time_rejects_before_google_or_creating_any_records(): void
    {
        $before=DB::table('rt_transport_requests')->where('company_id',$this->company)->count();
        $this->postJson(self::BASE.'/search',$this->chauffeur('2030-02-01T12:00:00+00:00'))->assertStatus(422)->assertJsonPath('code','BOOKING_TOO_SOON');
        $this->postJson(self::BASE.'/requests',$this->chauffeur('2030-02-01T12:00:00+00:00')+$this->contact())->assertStatus(422)->assertJsonPath('code','BOOKING_TOO_SOON');
        $this->assertSame($before,DB::table('rt_transport_requests')->where('company_id',$this->company)->count());
        Http::assertNothingSent();
    }

    public function test_rental_lead_time_is_independent_and_reloaded_from_admin_policy(): void
    {
        DB::table('rt_transport_commercial_settings')->where('id',1)->update(['rental_lead_minutes'=>720,'chauffeur_lead_minutes'=>1440]);
        $j=['service_type'=>'book_your_car','country_code'=>'EG','city'=>'QA Cairo','currency'=>'EGP','passengers'=>2,
            'rental_package_id'=>$this->package,'pickup_location'=>['address'=>'Hotel'],'pickup_at'=>'2030-02-01T23:00:00+00:00'];
        $this->postJson(self::BASE.'/search',$j)->assertOk();
        $this->postJson(self::BASE.'/search',$this->chauffeur('2030-02-01T23:00:00+00:00'))->assertStatus(422)->assertJsonPath('code','BOOKING_TOO_SOON');
        DB::table('rt_transport_commercial_settings')->where('id',1)->update(['rental_lead_minutes'=>1440]);
        $this->postJson(self::BASE.'/requests',$j+$this->contact())->assertStatus(422)->assertJsonPath('minimum_lead_minutes',1440);
    }

    public function test_exact_cutoff_and_timezone_offset_are_supported(): void
    {
        $j=$this->chauffeur('2030-02-02T12:00:00+02:00');
        $this->postJson(self::BASE.'/search',$j)->assertOk()->assertJsonPath('data.pickup_at','2030-02-02T10:00:00+00:00');
    }

    public function test_vehicle_rate_overrides_provider_and_manual_or_long_distance_has_no_price(): void
    {
        $this->setRate('provider',$this->provider,'per_km',500);
        $this->setRate('vehicle',$this->cars[0],'per_km',750);
        $this->setRate('vehicle',$this->cars[1],'manual',null);
        $this->setRate('vehicle',$this->cars[2],'per_km',100,100);
        $response=$this->postJson(self::BASE.'/search',$this->chauffeur())->assertOk()->assertJsonPath('data.route_estimate.distance_meters',120000);
        $cars=collect($response->json('data.vehicles'))->keyBy('id');
        $this->assertSame(90000,$cars[$this->cars[0]]['price']['amount_minor']);
        $this->assertNull($cars[$this->cars[1]]['price']['amount_minor']);
        $this->assertSame('manual_pricing',$cars[$this->cars[1]]['price']['reason']);
        $this->assertNull($cars[$this->cars[2]]['price']['amount_minor']);
        $this->assertSame('distance_limit',$cars[$this->cars[2]]['price']['reason']);
        $this->assertArrayNotHasKey('provider_id',$cars[$this->cars[0]]);
        $this->assertArrayNotHasKey('plate_number',$cars[$this->cars[0]]);
    }

    public function test_missing_currency_or_failed_route_does_not_invent_a_price(): void
    {
        $this->setRate('provider',$this->provider,'per_km',500);
        $j=$this->chauffeur(); $j['currency']='SAR';
        $response=$this->postJson(self::BASE.'/search',$j)->assertOk();
        $cars=collect($response->json('data.vehicles'))->keyBy('id');
        $this->assertNull($cars[$this->cars[0]]['price']['amount_minor']);
        config(['transportation_commercial.routes_key'=>null]);
        $response=$this->postJson(self::BASE.'/search',$this->chauffeur())->assertOk()->assertJsonPath('data.route_estimate',null);
        $this->assertNull(collect($response->json('data.vehicles'))->keyBy('id')[$this->cars[0]]['price']['amount_minor']);
    }

    public function test_round_trip_supports_independent_locations_and_sums_both_legs(): void
    {
        $j=$this->chauffeur(); $j['trip_type']='round_trip';
        $j['trips'][]=['sequence'=>2,'from'=>['address'=>'Another hotel','place_id'=>'return-origin'],'to'=>['address'=>'Another airport','place_id'=>'return-dest'],'departure_at'=>'2030-02-04T12:00:00+02:00'];
        $this->setRate('provider',$this->provider,'per_km',500);
        $response=$this->postJson(self::BASE.'/search',$j)->assertOk()->assertJsonPath('data.route_estimate.distance_meters',240000);
        $this->assertSame(120000,collect($response->json('data.vehicles'))->keyBy('id')[$this->cars[0]]['price']['amount_minor']);
        $j['trips'][1]['departure_at']='2030-02-02T12:00:00+00:00';
        $this->postJson(self::BASE.'/search',$j)->assertUnprocessable();
    }

    public function test_multiple_city_uses_every_segment_and_requires_three_locations(): void
    {
        $j=$this->chauffeur(); $j['trip_type']='multi_city'; unset($j['trips']);
        $j['stops']=[
            ['address'=>'A','place_id'=>'a','departure_at'=>'2030-02-03T10:00:00+00:00'],
            ['address'=>'B','place_id'=>'b','departure_at'=>'2030-02-03T15:00:00+00:00'],
            ['address'=>'C','place_id'=>'c','departure_at'=>'2030-02-04T13:00:00+00:00'],
            ['address'=>'D','place_id'=>'d'],
        ];
        $this->postJson(self::BASE.'/search',$j)->assertOk()->assertJsonPath('data.route_estimate.distance_meters',360000);
        $j['stops']=array_slice($j['stops'],0,2);
        $this->postJson(self::BASE.'/search',$j)->assertUnprocessable();
    }

    public function test_fixed_rental_derives_end_and_has_no_km_rate(): void
    {
        $j=['service_type'=>'book_your_car','country_code'=>'EG','city'=>'QA Cairo','currency'=>'EGP','passengers'=>2,'rental_package_id'=>$this->package,
            'pickup_location'=>['address'=>'Hotel'],'pickup_at'=>'2030-02-03T10:00:00+00:00'];
        $r=$this->postJson(self::BASE.'/search',$j)->assertOk()->assertJsonPath('data.dropoff_at','2030-02-03T14:00:00+00:00');
        $this->assertNull(collect($r->json('data.vehicles'))->keyBy('id')[$this->cars[0]]['price']['amount_minor']);
        $this->postJson(self::BASE.'/search',$j+['dropoff_at'=>'2030-02-03T13:00:00+00:00'])->assertUnprocessable();
        DB::table('rt_transport_rental_packages')->where('id',$this->package)->update(['is_active'=>false]);
        $this->postJson(self::BASE.'/search',$j)->assertUnprocessable();
    }

    public function test_multi_vehicle_enquiry_is_idempotent_and_only_final_accepted_quote_holds_a_car(): void
    {
        $payload=$this->chauffeur()+$this->contact($this->cars);
        $created=$this->postJson(self::BASE.'/requests',$payload)->assertCreated();
        $id=$created->json('data.id');
        $this->assertCount(3,$created->json('data.items'));
        $this->postJson(self::BASE.'/requests',$payload)->assertCreated()->assertJsonPath('data.id',$id);
        $this->assertSame(3,DB::table('rt_transport_request_items')->where('request_id',$id)->count());
        $this->assertSame(0,DB::table('rt_transport_commercial_blocks')->where('request_id',$id)->count());
        $workflow=app(CommercialWorkflow::class);
        $items=DB::table('rt_transport_request_items')->where('request_id',$id)->get()->keyBy('vehicle_id');
        foreach ($this->cars as $i=>$car) $workflow->sendQuote($id,$items[$car]->id,$this->member->id,[
            'vehicle_id'=>$car,'driver_id'=>$this->drivers[$i],'supplier_cost_minor'=>50000+$i*10000,'royal_commission_minor'=>10000,'extra_minor'=>0,
            'valid_hours'=>12,'ends_at'=>['2030-02-03T12:00:00+00:00'],
        ]);
        $quotes=$this->getJson(self::BASE.'/requests/'.$id.'/quotations')->assertOk()->json('data');
        $this->assertCount(3,$quotes); $this->assertArrayNotHasKey('supplier_cost_minor',$quotes[0]);
        $q=collect($quotes)->firstWhere('vehicle.id',$this->cars[0]);
        $this->postJson(self::BASE.'/quotations/'.$q['id'].'/accept',['currency'=>'EGP','accepted_total_minor'=>1])->assertConflict();
        $this->postJson(self::BASE.'/quotations/'.$q['id'].'/accept',['currency'=>'EGP','accepted_total_minor'=>60000])->assertOk()->assertJsonPath('data.status','awaiting_payment')->assertJsonPath('data.booking_id',null);
        $this->assertSame(1,DB::table('rt_transport_commercial_blocks')->where('request_id',$id)->count());
        $other=collect($quotes)->firstWhere('vehicle.id',$this->cars[1]);
        $this->postJson(self::BASE.'/quotations/'.$other['id'].'/accept',['currency'=>'EGP','accepted_total_minor'=>70000])->assertConflict();
        $this->assertSame('not_selected',DB::table('rt_transport_quotations')->where('id',$other['id'])->value('status'));
    }

    public function test_custom_request_and_company_isolation(): void
    {
        $created=$this->postJson(self::BASE.'/requests',$this->chauffeur()+$this->contact())->assertCreated();
        $id=$created->json('data.id');
        $this->assertNull($created->json('data.items.0.vehicle'));
        [,,$other]=$this->memberFixture();
        // Reset Sanctum guard so the next token is resolved independently.
        auth()->forgetGuards();
        $this->withToken($other)->getJson(self::BASE.'/requests/'.$id)->assertNotFound();
    }
}
