<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Services\PermissionService;
use App\Modules\Transportation\Enums\ApplicationStatus as State;
use App\Modules\Transportation\Models\{Partner,PartnerApplication,Vehicle,Driver,VehicleCategory,TransportDocument,Inspection,DriverAssignment};
use App\Modules\Transportation\Services\AdminTransportationService as Workflow;
use App\Modules\Transportation\Validation\TransportationInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TransportationController extends Controller
{
    use TransportationInput;

    public function __construct(private readonly Workflow $workflow, private readonly PermissionService $permissions) {}

    private function can(Request $r,string $permission): bool
    {
        return $this->permissions->adminCan($r->user(),'transportation.'.$permission);
    }

    private function app(string $id): PartnerApplication
    {
        return PartnerApplication::query()->with('partner')->findOrFail($id);
    }

    private function editable(string $id): PartnerApplication
    {
        $app=$this->app($id);
        abort_unless($this->workflow->editable($app),403,'Application is locked for review.');
        return $app;
    }

    private function backTo(string $id,string $tab='overview',string $message='Changes saved.')
    {
        return redirect()->route('admin.transportation.applications.show',['application'=>$id,'tab'=>$tab])->with('success',$message);
    }

    private function bankAccess(Request $r): void
    {
        abort_unless($this->can($r,'bank.manage'),403);
    }

    public function dashboard(Request $r)
    {
        $stats=[
            'Pending applications'=>PartnerApplication::query()->where('status','pending')->count(),
            'Under review'=>PartnerApplication::query()->whereIn('status',['under_review','inspection_scheduled','inspection_failed','pending_final_approval'])->count(),
            'Active partners'=>Partner::query()->where('status','active')->count(),
            'Approved vehicles'=>Vehicle::query()->where('approval_status','approved')->count(),
            'Approved drivers'=>Driver::query()->where('approval_status','approved')->count(),
        ];
        $recent=PartnerApplication::query()->with('partner')->latest()->limit(8)->get();
        return view('admin.transportation.dashboard',compact('stats','recent'));
    }

    public function applications(Request $r)
    {
        $search=trim((string)$r->query('search','')); $status=(string)$r->query('status','');
        $rows=PartnerApplication::query()->with('partner')->withCount(['vehicles','drivers','documents'])
            ->when($search!=='',fn($q)=>$q->where(fn($q)=>$q->where('application_no','ilike','%'.$search.'%')->orWhereHas('partner',fn($p)=>$p->where('company_name','ilike','%'.$search.'%'))))
            ->when(in_array($status,array_column(State::cases(),'value'),true),fn($q)=>$q->where('status',$status))
            ->latest()->paginate(15)->withQueryString();
        return view('admin.transportation.applications',compact('rows','search','status'));
    }

    private function directory(Request $r,string $section)
    {
        $search=trim((string)$r->query('search','')); $status=(string)$r->query('status','');
        $type=match($section){'owners'=>'individual','agencies'=>'company',default=>null};
        if ($type) {
            $query=Partner::query()->where('partner_type',$type)->withCount(['vehicles','drivers'])->with(['applications'=>fn($q)=>$q->latest()]);
            if($search!=='') $query->where('company_name','ilike','%'.$search.'%');
        } elseif ($section==='vehicles') {
            $query=Vehicle::query()->with(['partner','application']);
            if ($search!=='') $query->where(fn($q)=>$q->where('brand','ilike','%'.$search.'%')->orWhere('model','ilike','%'.$search.'%')->orWhere('plate_number','ilike','%'.$search.'%')->orWhere('vin','ilike','%'.$search.'%'));
            if ($status!=='') $query->where('approval_status',$status);
        } elseif ($section==='drivers') {
            $query=Driver::query()->with(['partner','application']);
            if ($search!=='') $query->where('full_name','ilike','%'.$search.'%');
            if ($status!=='') $query->where('approval_status',$status);
        } elseif ($section==='documents') {
            $query=TransportDocument::query()->with(['partner','application'])->where('status','<>','superseded');
            if (!$this->can($r,'bank.manage')) $query->where('subject_type','<>','bank_account');
            if ($search!=='') $query->where('document_type','ilike','%'.$search.'%');
        } elseif ($section==='inspections') {
            $query=Inspection::query()->with(['vehicle','application']);
            if ($search!=='') $query->whereHas('vehicle',fn($q)=>$q->where('brand','ilike','%'.$search.'%')->orWhere('plate_number','ilike','%'.$search.'%'));
        } else {
            $query=DriverAssignment::query()->with(['vehicle','driver','partner']);
            if ($search!=='') $query->whereHas('driver',fn($q)=>$q->where('full_name','ilike','%'.$search.'%'));
        }
        if ($status!=='' && !in_array($section,['vehicles','drivers'],true)) $query->where('status',$status);
        $rows=$query->latest()->paginate(15)->withQueryString();
        $activePartners=in_array($section,['vehicles','drivers'],true)&&$this->can($r,'manage')?Partner::query()->where('status','active')->orderBy('company_name')->get(['id','company_name']):collect();
        return view('admin.transportation.directory',compact('section','search','status','rows','activePartners'));
    }
    public function owners(Request $r){return $this->directory($r,'owners');}
    public function agencies(Request $r){return $this->directory($r,'agencies');}
    public function vehicles(Request $r){return $this->directory($r,'vehicles');}
    public function drivers(Request $r){return $this->directory($r,'drivers');}
    public function documents(Request $r){return $this->directory($r,'documents');}
    public function inspections(Request $r){return $this->directory($r,'inspections');}
    public function assignments(Request $r){return $this->directory($r,'assignments');}

    public function show(Request $r,string $application)
    {
        $app=$this->app($application);
        $tab=(string)$r->query('tab','overview');
        if (!in_array($tab,['overview','vehicles','drivers','documents','inspection','activity','assignments','bank'],true)) $tab='overview';
        if ($tab==='bank') $this->bankAccess($r);
        $app->load(['vehicles','drivers','inspections.vehicle']);
        $docs=$app->documents()->when(!$this->can($r,'bank.manage'),fn($q)=>$q->where('subject_type','<>','bank_account'))->latest()->get();
        $bankAccounts=$this->can($r,'bank.manage')?$app->bankAccounts()->get():collect();
        $assignments=$this->workflow->assignmentsFor($app)->with(['vehicle','driver'])->latest()->get();
        $fleetVehicles=$app->partner->vehicles()->where(fn($q)=>$q->where('application_id',$app->id)->orWhere('approval_status','approved'))->get();
        $fleetDrivers=$app->partner->drivers()->where(fn($q)=>$q->where('application_id',$app->id)->orWhere('approval_status','approved'))->get();
        $logs=$tab==='activity'?$app->activityLogs()->latest('created_at')->paginate(25)->withQueryString():collect();
        $issues=[];
        if (!in_array($app->status,[State::Approved,State::Rejected,State::Withdrawn],true)) {
            try {$issues=$this->workflow->missing($app,false);} catch (ValidationException $e) {$issues=$e->errors()['transportation']??['Review required.'];}
        }
        return view('admin.transportation.show',[
            'app'=>$app,'tab'=>$tab,'docs'=>$docs,'bankAccounts'=>$bankAccounts,'assignments'=>$assignments,
            'fleetVehicles'=>$fleetVehicles,'fleetDrivers'=>$fleetDrivers,'logs'=>$logs,'issues'=>$issues,
            'editable'=>$this->workflow->editable($app),'documentTypes'=>Workflow::DOCUMENTS,
        ]);
    }

    public function create(Request $r)
    {
        return view('admin.transportation.partner-form',['app'=>null,'partner'=>null,'type'=>in_array($r->query('type'),['individual','company'],true)?$r->query('type'):'individual']);
    }



    public function store(Request $r)
    {
        $app=$this->workflow->createPartner($this->partnerData($r),$r->user());
        return $this->backTo($app->id,'vehicles','Partner draft created. Add the first vehicle.');
    }

    public function editPartner(Request $r,string $application)
    {
        $app=$this->editable($application);
        abort_unless($app->application_type->value==='onboarding',403);
        return view('admin.transportation.partner-form',['app'=>$app,'partner'=>$app->partner,'type'=>$app->partner->partner_type->value]);
    }

    public function updatePartner(Request $r,string $application)
    {
        $app=$this->editable($application);
        $this->workflow->updatePartner($app->id,$this->partnerData($r,$app->partner),$r->user());
        return $this->backTo($app->id);
    }

    public function addition(Request $r,string $provider)
    {
        $d=$r->validate(['type'=>'required|in:add_vehicle,add_driver']);
        $app=$this->workflow->addition($provider,$d['type'],$r->user());
        return $this->backTo($app->id,$d['type']==='add_vehicle'?'vehicles':'drivers','Fleet addition draft created.');
    }

    public function additionFromDirectory(Request $r)
    {
        $d=$r->validate(['provider_id'=>'required|uuid','type'=>'required|in:add_vehicle,add_driver']);
        return $this->addition($r,$d['provider_id']);
    }

    private function vehicleForm(PartnerApplication $app,?Vehicle $vehicle=null)
    {
        abort_if($app->application_type->value==='add_driver',403);
        $categories=VehicleCategory::query()->where('is_active',true)->orderBy('sort_order')->get();
        return view('admin.transportation.vehicle-form',compact('app','vehicle','categories'));
    }
    public function createVehicle(Request $r,string $application){return $this->vehicleForm($this->editable($application));}
    public function editVehicle(Request $r,string $application,string $vehicle)
    {
        $app=$this->editable($application); return $this->vehicleForm($app,$app->vehicles()->whereKey($vehicle)->firstOrFail());
    }


    public function storeVehicle(Request $r,string $application)
    {
        $this->workflow->vehicle($application,$this->vehicleData($r),$r->user());
        return $this->backTo($application,'vehicles','Vehicle added — pending review.');
    }
    public function updateVehicle(Request $r,string $application,string $vehicle)
    {
        $existing=$this->editable($application)->vehicles()->whereKey($vehicle)->firstOrFail();
        $this->workflow->vehicle($application,$this->vehicleData($r,$existing),$r->user(),$vehicle);
        return $this->backTo($application,'vehicles','Vehicle updated. Refresh affected evidence.');
    }

    public function createDriver(Request $r,string $application)
    {
        return view('admin.transportation.driver-form',['app'=>$this->editable($application),'driver'=>null]);
    }
    public function editDriver(Request $r,string $application,string $driver)
    {
        $app=$this->editable($application);
        return view('admin.transportation.driver-form',['app'=>$app,'driver'=>$app->drivers()->whereKey($driver)->firstOrFail()]);
    }


    public function storeDriver(Request $r,string $application)
    {
        $this->workflow->driver($application,$this->driverData($r),$r->user());
        return $this->backTo($application,'drivers','Driver added — pending review.');
    }
    public function updateDriver(Request $r,string $application,string $driver)
    {
        $existing=$this->editable($application)->drivers()->whereKey($driver)->firstOrFail();
        $this->workflow->driver($application,$this->driverData($r,$existing),$r->user(),$driver);
        return $this->backTo($application,'drivers','Driver updated. Refresh affected evidence.');
    }

    public function upload(Request $r,string $application)
    {
        $d=$r->validate([
            'subject_type'=>'required|in:partner,vehicle,driver,bank_account','subject_id'=>'nullable|uuid','document_type'=>'required|string|max:70',
            'document'=>['required','file','mimes:jpeg,jpg,png,webp,pdf','max:'.config('transportation.max_document_kilobytes',10240)],
            'issued_at'=>'nullable|date|before_or_equal:today','expires_at'=>array_filter(['nullable','date','after_or_equal:today',$r->filled('issued_at')?'after_or_equal:issued_at':null]),
        ]);
        if ($d['subject_type']==='bank_account') $this->bankAccess($r);
        $this->workflow->upload($application,$d,$r->file('document'),$r->user());
        return $this->backTo($application,'documents','Document received — pending verification.');
    }

    public function download(Request $r,string $application,string $document)
    {
        $doc=$this->app($application)->documents()->whereKey($document)->firstOrFail();
        if ($doc->subject_type->value==='bank_account') $this->bankAccess($r);
        abort_unless($doc->disk==='local'&&str_starts_with($doc->storage_path,'transportation/'.$doc->provider_id.'/'.$doc->application_id.'/')&&Storage::disk('local')->exists($doc->storage_path),404);
        return Storage::disk('local')->download($doc->storage_path,basename($doc->storage_path),['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }

    public function bank(Request $r,string $application)
    {
        $d=$r->validate([
            'account_holder_name'=>'required|string|max:200','bank_name'=>'required|string|max:200','country_code'=>'required|regex:/^[A-Z]{2}$/',
            'account_number'=>'required_without:iban|nullable|string|max:100','iban'=>'required_without:account_number|nullable|string|max:60','swift_code'=>'nullable|string|max:20','currency'=>'required|in:USD,EGP,SAR',
        ]);
        $this->workflow->bank($application,$d,$r->user());
        return $this->backTo($application,'bank','Account added — pending verification.');
    }

    public function reviewBank(Request $r,string $application,string $bank)
    {
        $d=$r->validate(['decision'=>'required|in:verified,rejected','reason'=>'required_if:decision,rejected|nullable|string|max:2000']);
        $this->workflow->reviewBank($application,$bank,$d['decision'],$d['reason']??null,$r->user());
        return $this->backTo($application,'bank','Settlement account reviewed. Payouts are not enabled.');
    }

    public function assign(Request $r,string $application)
    {
        $d=$r->validate(['vehicle_id'=>'required|uuid','driver_id'=>'required|uuid']);
        $this->workflow->assign($application,$d['vehicle_id'],$d['driver_id'],$r->user());
        return $this->backTo($application,'assignments','Driver linked to vehicle — pending application approval.');
    }
    public function submit(Request $r,string $application){$this->workflow->submit($application,$r->user());return $this->backTo($application,'overview','Application submitted — pending review.');}
    public function review(Request $r,string $application){$this->workflow->startReview($application,$r->user());return $this->backTo($application,'overview','Review started.');}
    public function requestUpdate(Request $r,string $application)
    {
        $d=$r->validate(['reason'=>'required|string|max:2000']);
        $this->workflow->requestUpdate($application,$d['reason'],$r->user());return $this->backTo($application,'overview','Update requested.');
    }
    public function verify(Request $r,string $application,string $document)
    {
        $doc=$this->app($application)->documents()->whereKey($document)->firstOrFail();
        if ($doc->subject_type->value==='bank_account') $this->bankAccess($r);
        $d=$r->validate(['decision'=>'required|in:verified,rejected,update_required','reason'=>'required_unless:decision,verified|nullable|string|max:2000']);
        $this->workflow->verify($application,$document,$d['decision'],$d['reason']??null,$r->user());return $this->backTo($application,'documents','Document reviewed.');
    }
    public function schedule(Request $r,string $application)
    {
        $d=$r->validate(['vehicle_id'=>'required|uuid','scheduled_at'=>'required|date|after:now','location'=>'required|string|max:250']);
        $this->workflow->schedule($application,$d,$r->user());return $this->backTo($application,'inspection','Inspection scheduled.');
    }
    public function inspectionResult(Request $r,string $application,string $inspection)
    {
        $d=$r->validate(['status'=>'required|in:passed,failed','notes'=>'required_if:status,failed|nullable|string|max:2000','checklist'=>'nullable|array','checklist.*'=>'distinct|in:identity,mechanical,ac,cleanliness,safety']);
        $this->workflow->inspectionResult($application,$inspection,$d,$r->user());return $this->backTo($application,'inspection','Inspection result saved.');
    }
    public function ready(Request $r,string $application){$this->workflow->ready($application,$r->user());return $this->backTo($application,'overview','Ready for final approval.');}
    public function approve(Request $r,string $application){$this->workflow->approve($application,$r->user());return $this->backTo($application,'overview','Application approved. Approved assets remain offline/inactive until dispatch is implemented.');}
    public function reject(Request $r,string $application)
    {
        $d=$r->validate(['reason'=>'required|string|max:2000']);$this->workflow->reject($application,$d['reason'],$r->user());
        return $this->backTo($application,'overview','Application rejected.');
    }
    public function note(Request $r,string $application)
    {
        $d=$r->validate(['note'=>'required|string|max:2000']);$this->workflow->note($application,$d['note'],$r->user());
        return $this->backTo($application,'activity','Internal note added.');
    }

    public function settings(Request $r)
    {
        $rules=DB::table('rt_transport_document_requirements')->orderBy('country_code')->orderBy('subject_type')->get();
        $categories=VehicleCategory::query()->orderBy('sort_order')->get();
        return view('admin.transportation.settings',['rules'=>$rules,'categories'=>$categories,'documentTypes'=>Workflow::DOCUMENTS]);
    }
    public function policy(Request $r)
    {
        $r->merge(['country_code'=>strtoupper(trim((string)$r->input('country_code')))]);
        $d=$r->validate(['country_code'=>'required|regex:/^[A-Z]{2}$/','action'=>'required|in:seed,rule']);
        if ($d['action']==='seed') {
            $r->validate(['confirmed'=>'accepted']); $this->workflow->seedPolicy($d['country_code']);
        } else {
            $rule=$r->validate(['partner_type'=>'required|in:any,individual,company','subject_type'=>'required|in:partner,vehicle,driver,bank_account','document_type'=>'required|string|max:70']);
            abort_unless(in_array($rule['document_type'],Workflow::DOCUMENTS[$rule['subject_type']]??[],true),422);
            $keys=['country_code'=>$d['country_code']]+$rule;
            $old=DB::table('rt_transport_document_requirements')->where($keys)->first();
            $values=['is_required'=>$r->boolean('is_required'),'requires_expiry_date'=>$r->boolean('requires_expiry_date'),'is_active'=>true,'updated_at'=>now()];
            if ($old) DB::table('rt_transport_document_requirements')->where('id',$old->id)->update($values);
            else DB::table('rt_transport_document_requirements')->insert($keys+$values+['id'=>(string)Str::uuid(),'created_at'=>now()]);
        }
        return redirect()->route('admin.transportation.settings')->with('success','Country checklist saved.');
    }
}
