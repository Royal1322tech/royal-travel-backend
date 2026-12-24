<?php
namespace Tests\Feature\Transportation;

use App\Models\User;
use App\Modules\Transportation\Bus\{BusInventory,BusWorkflow};
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class BusWorkflowTest extends TestCase
{
    use DatabaseTransactions;
    private const BASE='/api/v1/b2b/transportation/bus';
    private string $company;
    private User $member;
    private string $bus;
    private string $driver;
    private string $package;
    private string $departure;
    private array $stops;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('royal_test',DB::connection()->getDatabaseName(),'Dedicated royal_test database required.');
        $this->seed(RolesAndPermissionsSeeder::class); $this->withoutVite();
        config(['transportation_bus.enabled'=>true,'transportation_bus.wallet_checkout_enabled'=>true,'transportation_commercial.routes_key'=>null]);
        Http::preventStrayRequests();
        DB::table('rt_bus_settings')->where('id',1)->update(['charter_lead_minutes'=>1440,'seat_lead_minutes'=>120,'hold_minutes'=>30,'free_cancel_minutes'=>2880,'late_refund_percent'=>0]);
        $this->member=User::factory()->create(); $this->company=BusInventory::uuid();
        DB::table('rt_companies')->insert(['id'=>$this->company,'legal_name'=>'QA Bus '.substr($this->company,0,8),'status'=>'approved']);
        DB::table('rt_company_memberships')->insert(['id'=>BusInventory::uuid(),'company_id'=>$this->company,'user_id'=>$this->member->id,'role_code'=>'company_admin','status'=>'active','approved_by'=>$this->member->id,'approved_at'=>now()]);
        DB::table('rt_user_roles')->insert(['company_id'=>$this->company,'user_id'=>$this->member->id,'role_id'=>DB::table('rt_roles')->where('portal','b2b')->where('code','company_admin')->value('id')]);
        $this->withToken($this->member->createToken('qa-bus',['b2b:access','company:'.$this->company])->plainTextToken);
        $ip=hash('sha256',static::class.'::'.$this->name()); $this->withServerVariables(['REMOTE_ADDR'=>'10.'.hexdec(substr($ip,0,2)).'.'.hexdec(substr($ip,2,2)).'.'.hexdec(substr($ip,4,2))]);
        $p=BusInventory::uuid(); $this->bus=BusInventory::uuid(); $this->driver=BusInventory::uuid(); $this->package=BusInventory::uuid();
        DB::table('rt_transport_vehicle_categories')->insertOrIgnore(['id'=>BusInventory::uuid(),'code'=>'bus','name_en'=>'Bus','name_ar'=>'حافلة','is_active'=>true]);
        DB::table('rt_transport_vehicle_categories')->where('code','bus')->update(['is_active'=>true]);
        DB::table('rt_transport_providers')->insert(['id'=>$p,'company_name'=>'QA bus provider','status'=>'active','partner_type'=>'company']);
        DB::table('rt_transport_coverage_areas')->insert(['id'=>BusInventory::uuid(),'provider_id'=>$p,'country_code'=>'EG','region'=>'QA','city'=>'QA A','is_active'=>true]);
        DB::table('rt_vehicles')->insert(['id'=>$this->bus,'provider_id'=>$p,'vehicle_class'=>'bus','seats'=>2,'luggage_capacity'=>4,'brand'=>'QA','model'=>'Coach','status'=>'active','approval_status'=>'approved','operation_status'=>'available','registration_expires_at'=>now()->addYear()->toDateString(),'insurance_expires_at'=>now()->addYear()->toDateString()]);
        DB::table('rt_drivers')->insert(['id'=>$this->driver,'provider_id'=>$p,'full_name'=>'QA driver','status'=>'active','approval_status'=>'approved','operation_status'=>'available','license_expires_at'=>now()->addYear()->toDateString()]);
        DB::table('rt_transport_fleet_assignments')->insert(['id'=>BusInventory::uuid(),'provider_id'=>$p,'vehicle_id'=>$this->bus,'driver_id'=>$this->driver,'status'=>'active']);
        DB::table('rt_bus_profiles')->insert(['vehicle_id'=>$this->bus,'charter_enabled'=>true,'seat_enabled'=>true]);
        DB::table('rt_bus_packages')->insert(['id'=>$this->package,'name_en'=>'Four hours','name_ar'=>'أربع ساعات','duration_type'=>'fixed','duration_minutes'=>240,'is_active'=>true]);
        DB::table('rt_b2b_finance_accounts')->insert(['company_id'=>$this->company,'currency'=>'USD','wallet_cents'=>100000,'wallet_reserved_cents'=>0,'credit_limit_cents'=>0,'credit_used_cents'=>0,'credit_frozen'=>false,'created_at'=>now(),'updated_at'=>now()]);
        $t=CarbonImmutable::now('UTC')->addDays(4)->startOfHour();
        $this->stops=[
            ['sequence'=>1,'city'=>'QA A','address'=>'QA A station','arrival_at'=>null,'departure_at'=>$t->toIso8601String()],
            ['sequence'=>2,'city'=>'QA B','address'=>'QA B station','arrival_at'=>$t->addHour()->toIso8601String(),'departure_at'=>$t->addHour()->addMinutes(10)->toIso8601String()],
            ['sequence'=>3,'city'=>'QA C','address'=>'QA C station','arrival_at'=>$t->addHours(2)->toIso8601String(),'departure_at'=>null],
        ];
        $route=BusInventory::uuid(); $this->departure=BusInventory::uuid();
        DB::table('rt_bus_routes')->insert(['id'=>$route,'country_code'=>'EG','name'=>'QA A–C','stops'=>BusInventory::json($this->stops)]);
        $inventory=app(BusInventory::class); $block=$inventory->block($this->bus,$this->driver,['pickup_at'=>$this->stops[0]['departure_at'],'end_at'=>$this->stops[2]['arrival_at']],'bus_departure');
        DB::table('rt_bus_departures')->insert(['id'=>$this->departure,'route_id'=>$route,'vehicle_id'=>$this->bus,'driver_id'=>$this->driver,'block_id'=>$block,'country_code'=>'EG','stops'=>BusInventory::json($this->stops),'capacity'=>2,'starts_at'=>$this->stops[0]['departure_at'],'ends_at'=>$this->stops[2]['arrival_at'],'status'=>'scheduled']);
        foreach([[1,2],[2,3],[1,3]] as [$a,$b]) DB::table('rt_bus_fares')->insert(['id'=>BusInventory::uuid(),'departure_id'=>$this->departure,'from_seq'=>$a,'to_seq'=>$b,'currency'=>'USD','amount_minor'=>1000]);
    }

    private function seat(int $from=1,int $to=2,int $qty=2): array
    {
        return ['country_code'=>'EG','from_city'=>$this->stops[$from-1]['city'],'to_city'=>$this->stops[$to-1]['city'],'pickup_at'=>$this->stops[$from-1]['departure_at'],'passengers'=>$qty,'luggage'=>0,'currency'=>'USD'];
    }
    private function contact(int $qty): array
    {
        return ['request_key'=>BusInventory::uuid(),'contact_name'=>'QA contact','contact_phone'=>'+201000000000','contact_email'=>'qa@example.test','passenger_details'=>array_fill(0,$qty,['full_name'=>'QA Passenger'])];
    }
    private function requestSeat(int $from=1,int $to=2,int $qty=2): string
    {
        return $this->postJson(self::BASE.'/seat/requests',$this->seat($from,$to,$qty)+$this->contact($qty)+['departure_id'=>$this->departure,'from_seq'=>$from,'to_seq'=>$to])->assertCreated()->json('data.id');
    }
    private function quoteSeat(string $id,int $from,int $to): object
    {
        return app(BusWorkflow::class)->sendQuote($id,$this->member->id,['departure_id'=>$this->departure,'from_seq'=>$from,'to_seq'=>$to,'valid_hours'=>24]);
    }
    public function test_segment_capacity_can_be_reused_but_not_oversold(): void
    {
        $a=$this->requestSeat(1,2,2);
        $other=$this->requestSeat(1,3,1);
        $b=$this->requestSeat(2,3,2);
        $one=$this->quoteSeat($a,1,2); $two=$this->quoteSeat($other,1,3); $three=$this->quoteSeat($b,2,3);
        $this->postJson(self::BASE.'/quotations/'.$one->id.'/accept',['accepted_total_minor'=>(int)$one->total_minor,'currency'=>'USD'])->assertOk();
        $this->postJson(self::BASE.'/quotations/'.$two->id.'/accept',['accepted_total_minor'=>(int)$two->total_minor,'currency'=>'USD'])->assertStatus(409);
        $this->postJson(self::BASE.'/quotations/'.$three->id.'/accept',['accepted_total_minor'=>(int)$three->total_minor,'currency'=>'USD'])->assertOk();
        $dep=DB::table('rt_bus_departures')->where('id',$this->departure)->first();
        $this->assertSame(0,app(BusInventory::class)->availableSeats($dep,1,3));
    }
    public function test_confirming_wallet_booking_is_atomic_and_idempotent(): void
    {
        $id=$this->requestSeat(1,2,2); $q=$this->quoteSeat($id,1,2);
        $this->postJson(self::BASE.'/quotations/'.$q->id.'/accept',['accepted_total_minor'=>2000,'currency'=>'USD'])->assertOk()->assertJsonPath('data.status','awaiting_payment');
        DB::table('rt_b2b_finance_accounts')->where('company_id',$this->company)->update(['wallet_cents'=>100]);
        $this->postJson(self::BASE.'/requests/'.$id.'/pay',['method'=>'wallet','accepted_wallet_minor'=>2000])->assertStatus(422);
        $this->assertNull(DB::table('rt_bus_requests')->where('id',$id)->value('booking_id'));
        $this->assertSame(100,(int)DB::table('rt_b2b_finance_accounts')->where('company_id',$this->company)->value('wallet_cents'));
        DB::table('rt_b2b_finance_accounts')->where('company_id',$this->company)->update(['wallet_cents'=>100000]);
        $response=$this->postJson(self::BASE.'/requests/'.$id.'/pay',['method'=>'wallet','accepted_wallet_minor'=>2000])->assertOk()->assertJsonPath('data.status','confirmed');
        $booking=$response->json('data.booking_id');
        $this->postJson(self::BASE.'/requests/'.$id.'/pay',['method'=>'wallet','accepted_wallet_minor'=>2000])->assertOk()->assertJsonPath('data.booking_id',$booking);
        $this->assertSame(98000,(int)DB::table('rt_b2b_finance_accounts')->where('company_id',$this->company)->value('wallet_cents'));
        $this->assertDatabaseHas('rt_bookings',['id'=>$booking,'service_type'=>'transport','source'=>'bus','status'=>'confirmed']);
        $this->assertDatabaseHas('rt_bus_seat_reservations',['request_id'=>$id,'status'=>'confirmed','quantity'=>2]);
        $this->assertDatabaseMissing('rt_transport_assignments',['booking_id'=>$booking]);
        $this->assertSame(1,DB::table('rt_b2b_finance_entries')->where('reference','booking:'.$booking.':wallet:capture')->count());
    }
    public function test_lead_policy_and_charter_departure_conflict(): void
    {
        $payload=['charter_type'=>'duration','country_code'=>'EG','city'=>'QA A','package_id'=>$this->package,'pickup_location'=>['address'=>'QA A station'],'pickup_at'=>CarbonImmutable::now('UTC')->addHour()->toIso8601String(),'passengers'=>2,'bus_count'=>1,'currency'=>'USD'];
        $this->postJson(self::BASE.'/charter/search',$payload)->assertStatus(422)->assertJsonPath('code','BOOKING_TOO_SOON');
        $payload['pickup_at']=$this->stops[0]['departure_at'];
        $vehicles=$this->postJson(self::BASE.'/charter/search',$payload)->assertOk()->json('data.vehicles');
        $this->assertNotContains($this->bus,array_column($vehicles,'id'));
    }
    public function test_charter_checkout_creates_exclusive_assignment(): void
    {
        $payload=['charter_type'=>'duration','country_code'=>'EG','city'=>'QA A','package_id'=>$this->package,'pickup_location'=>['address'=>'QA A station'],'pickup_at'=>CarbonImmutable::now('UTC')->addDays(2)->toIso8601String(),'passengers'=>2,'bus_count'=>1,'currency'=>'USD'];
        $search=$this->postJson(self::BASE.'/charter/search',$payload)->assertOk()->json('data.vehicles');
        $this->assertContains($this->bus,array_column($search,'id'));
        $created=$this->postJson(self::BASE.'/charter/requests',$payload+$this->contact(2)+['vehicle_ids'=>[$this->bus]])->assertCreated();
        $id=$created->json('data.id');
        $q=app(BusWorkflow::class)->sendQuote($id,$this->member->id,['vehicles'=>[['vehicle_id'=>$this->bus,'driver_id'=>$this->driver]],'valid_hours'=>12,'total_minor'=>5000]);
        $this->postJson(self::BASE.'/quotations/'.$q->id.'/accept',['accepted_total_minor'=>5000,'currency'=>'USD'])->assertOk();
        $paid=$this->postJson(self::BASE.'/requests/'.$id.'/pay',['method'=>'wallet','accepted_wallet_minor'=>5000])->assertOk();
        $this->assertDatabaseHas('rt_transport_assignments',['booking_id'=>$paid->json('data.booking_id'),'vehicle_id'=>$this->bus,'status'=>'confirmed']);
    }
    public function test_card_is_not_faked(): void
    {
        $id=$this->requestSeat(1,2,1);
        $this->postJson(self::BASE.'/requests/'.$id.'/pay',['method'=>'card'])->assertStatus(503);
        $this->assertDatabaseHas('rt_bus_requests',['id'=>$id,'status'=>'pending_review']);
    }
}
