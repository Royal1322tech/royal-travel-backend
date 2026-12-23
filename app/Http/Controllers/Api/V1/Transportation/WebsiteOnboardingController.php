<?php

namespace App\Http\Controllers\Api\V1\Transportation;

use App\Http\Controllers\Controller;
use App\Modules\Transportation\Enums\ApplicationStatus as State;
use App\Modules\Transportation\Models\{PartnerApplication, VehicleCategory};
use App\Modules\Transportation\Services\AdminTransportationService as Workflow;
use App\Modules\Transportation\Services\WebsiteApplicationActor;
use App\Modules\Transportation\Validation\TransportationInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WebsiteOnboardingController extends Controller
{
    use TransportationInput;

    public function __construct(private readonly Workflow $workflow) {}

    private function actor(Request $r, string $id): WebsiteApplicationActor
    {
        return WebsiteApplicationActor::fromToken($id, $r->bearerToken());
    }

    private function application(WebsiteApplicationActor $actor, string $id): PartnerApplication
    {
        $app = PartnerApplication::query()->with('partner')->find($id);
        abort_unless($app, 404, 'Application not found.');
        $actor->authorize($app);
        return $app;
    }

    private function editApplication(WebsiteApplicationActor $actor, string $id): PartnerApplication
    {
        $app = $this->application($actor, $id);
        abort_unless($this->workflow->editable($app), 409, 'Application is locked for review.');
        return $app;
    }

    /**
     * Deliberate response allowlist: no identity numbers, licences, VIN, plates,
     * contact details, private file paths, token hashes, or internal activity logs.
     */
    private function snapshot(PartnerApplication $app): array
    {
        $app->refresh()->load('partner');
        $missing = [];
        if ($this->workflow->editable($app)) {
            try {
                $missing = $this->workflow->missing($app, false);
            } catch (ValidationException $e) {
                $missing = $e->errors()['transportation'] ?? ['Review required.'];
            }
        }
        $vehicles = $app->vehicles()->get();
        $drivers = $app->drivers()->get();
        $assignments = $this->workflow->assignmentsFor($app)->get();
        if ($this->workflow->editable($app)) {
            $linked = $assignments->filter(fn ($a) => $a->status->value === 'pending')->pluck('vehicle_id')->all();
            if ($vehicles->contains(fn ($v) => !in_array($v->id, $linked, true))) {
                $missing[] = 'Link every vehicle to a driver before submitting.';
            }
        }

        return [
            'application_id' => $app->id,
            'application_no' => $app->application_no,
            'source' => $app->source->value,
            'status' => $app->status->value,
            'editable' => $this->workflow->editable($app),
            'can_submit' => $this->workflow->editable($app) && !$missing,
            'submitted_at' => $app->submitted_at?->toIso8601String(),
            'updated_at' => $app->updated_at?->toIso8601String(),
            'partner' => [
                'id' => $app->provider_id,
                'partner_type' => $app->partner->partner_type->value,
                'company_name' => $app->partner->company_name,
                'country_code' => $app->partner->country_code,
                'owner_is_driver' => $app->partner->owner_is_driver,
                'status' => $app->partner->status,
            ],
            'vehicles' => $vehicles->map(fn ($v) => [
                'id' => $v->id, 'brand' => $v->brand, 'model' => $v->model,
                'vehicle_class' => $v->vehicle_class, 'manufacturing_year' => $v->manufacturing_year,
                'approval_status' => $v->approval_status->value, 'operation_status' => $v->operation_status->value,
            ])->values()->all(),
            'drivers' => $drivers->map(fn ($d) => [
                'id' => $d->id, 'full_name' => $d->full_name, 'is_partner_owner' => $d->is_partner_owner,
                'approval_status' => $d->approval_status->value, 'operation_status' => $d->operation_status->value,
            ])->values()->all(),
            'documents' => $app->documents()->whereNotIn('status', ['superseded'])
                ->whereIn('subject_type', ['partner','vehicle','driver'])->get()->map(fn ($doc) => [
                    'id' => $doc->id, 'subject_type' => $doc->subject_type->value,
                    'subject_id' => $doc->vehicle_id ?? $doc->driver_id ?? $app->provider_id,
                    'document_type' => $doc->document_type, 'status' => $doc->status->value,
                    'expires_at' => $doc->expires_at?->toDateString(),
                ])->values()->all(),
            'assignments' => $assignments->map(fn ($a) => [
                'id' => $a->id, 'vehicle_id' => $a->vehicle_id, 'driver_id' => $a->driver_id,
                'status' => $a->status->value,
            ])->values()->all(),
            'missing_requirements' => array_values(array_unique($missing)),
            // Decision details and internal notes remain in the admin console.
        ];
    }

    private function respond(PartnerApplication $app, int $status = 200, array $extra = []): JsonResponse
    {
        return response()->json(array_merge(['data' => $this->snapshot($app)], $extra), $status);
    }

    public function options(Request $r): JsonResponse
    {
        $d = $r->validate([
            'country_code' => 'required|regex:/^[A-Za-z]{2}$/',
            'partner_type' => 'required|in:individual,company',
        ]);
        $country = strtoupper($d['country_code']);
        $rules = DB::table('rt_transport_document_requirements')
            ->where('country_code', $country)->whereIn('partner_type', ['any', $d['partner_type']])
            ->where('is_active', true)->where('is_required', true)
            ->whereIn('subject_type', ['partner','vehicle','driver'])
            ->get(['subject_type','document_type','requires_expiry_date']);
        $ready = collect(['partner','vehicle','driver'])->every(fn ($type) => $rules->contains('subject_type', $type));
        $documents = [];
        foreach ($rules as $rule) {
            $key = $rule->subject_type.':'.$rule->document_type;
            $documents[$key] = [
                'subject_type' => $rule->subject_type, 'document_type' => $rule->document_type,
                'requires_expiry_date' => (bool) $rule->requires_expiry_date || ($documents[$key]['requires_expiry_date'] ?? false),
            ];
        }
        foreach (Workflow::PHOTO_TYPES as $photo) {
            $documents['vehicle:'.$photo] ??= ['subject_type' => 'vehicle','document_type' => $photo,'requires_expiry_date' => false];
        }
        return response()->json(['data' => [
            'country_code' => $country, 'partner_type' => $d['partner_type'],
            'policy_configured' => $ready,
            'required_documents' => array_values($documents),
            'allowed_document_types' => collect(Workflow::DOCUMENTS)->only(['partner','vehicle','driver'])->all(),
            'vehicle_categories' => VehicleCategory::query()->where('is_active', true)->orderBy('sort_order')->get(['code','name_en','name_ar']),
            'minimum_vehicle_year' => (int) config('transportation.minimum_vehicle_year', 2020),
            'maximum_vehicle_year' => now()->year + 1,
            'max_document_kilobytes' => (int) config('transportation.max_document_kilobytes', 10240),
            'document_mime_types' => config('transportation.document_mime_types'),
            'limits' => [
                'vehicles' => $d['partner_type'] === 'individual' ? (int) config('transportation.website_max_individual_vehicles', 1) : (int) config('transportation.website_max_vehicles', 10),
                'drivers' => (int) config('transportation.website_max_drivers', 20),
                'document_versions' => (int) config('transportation.website_max_documents', 400),
                'document_bytes_total' => (int) config('transportation.website_max_document_bytes', 262144000),
            ],
        ]]);
    }

    private function validateOwnerFlag(Request $r): void
    {
        $r->validate(['owner_is_driver' => 'required|boolean']);
        if ($r->input('partner_type') === 'company' && $r->boolean('owner_is_driver')) {
            throw ValidationException::withMessages(['owner_is_driver' => 'An agency must register its drivers separately.']);
        }
    }

    public function store(Request $r): JsonResponse
    {
        $this->validateOwnerFlag($r);
        $data = $this->partnerData($r);
        $token = 'rttr_'.bin2hex(random_bytes(32));
        $app = $this->workflow->createWebsitePartner($data, hash('sha256', $token));
        return $this->respond($app, 201, [
            'access_token' => $token,
            'token_type' => 'Bearer',
            'token_expires_at' => $app->website_token_expires_at->toIso8601String(),
        ]);
    }

    public function show(Request $r, string $application): JsonResponse
    {
        return $this->respond($this->application($this->actor($r, $application), $application));
    }

    public function updatePartner(Request $r, string $application): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $this->validateOwnerFlag($r);
        $this->workflow->updatePartner($application, $this->partnerData($r, $app->partner), $actor);
        return $this->respond($app);
    }

    public function storeVehicle(Request $r, string $application): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $r->validate(['air_conditioning' => 'required|boolean']);
        $vehicle = $this->workflow->vehicle($application, $this->vehicleData($r), $actor);
        return $this->respond($app, 201, ['vehicle_id' => $vehicle->id]);
    }

    public function updateVehicle(Request $r, string $application, string $vehicle): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $existing = $app->vehicles()->whereKey($vehicle)->firstOrFail();
        $r->validate(['air_conditioning' => 'required|boolean']);
        $this->workflow->vehicle($application, $this->vehicleData($r, $existing), $actor, $vehicle);
        return $this->respond($app);
    }

    public function storeDriver(Request $r, string $application): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $r->validate(['is_partner_owner' => 'required|boolean']);
        if ($r->boolean('is_partner_owner') && !$app->partner->owner_is_driver) {
            throw ValidationException::withMessages(['is_partner_owner' => 'This applicant is not registered as an owner-driver.']);
        }
        $driver = $this->workflow->driver($application, $this->driverData($r), $actor);
        return $this->respond($app, 201, ['driver_id' => $driver->id]);
    }

    public function updateDriver(Request $r, string $application, string $driver): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $existing = $app->drivers()->whereKey($driver)->firstOrFail();
        $r->validate(['is_partner_owner' => 'required|boolean']);
        $this->workflow->driver($application, $this->driverData($r, $existing), $actor, $driver);
        return $this->respond($app);
    }

    public function upload(Request $r, string $application): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $d = $r->validate([
            'subject_type' => 'required|in:partner,vehicle,driver',
            'subject_id' => 'required_unless:subject_type,partner|nullable|uuid',
            'document_type' => 'required|string|max:70',
            'document' => ['required','file','mimes:jpeg,jpg,png,webp,pdf','max:'.config('transportation.max_document_kilobytes',10240)],
            'issued_at' => 'nullable|date|before_or_equal:today',
            'expires_at' => array_filter(['nullable','date','after_or_equal:today',$r->filled('issued_at')?'after_or_equal:issued_at':null]),
        ]);
        $this->workflow->upload($application, $d, $r->file('document'), $actor);
        return $this->respond($app, 201);
    }

    public function assign(Request $r, string $application): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $d = $r->validate(['vehicle_id'=>'required|uuid','driver_id'=>'required|uuid']);
        $this->workflow->assign($application, $d['vehicle_id'], $d['driver_id'], $actor);
        return $this->respond($app, 201);
    }

    public function removeAssignment(Request $r, string $application, string $assignment): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->editApplication($actor, $application);
        $this->workflow->endWebsiteAssignment($application, $assignment, $actor);
        return $this->respond($app);
    }

    public function submit(Request $r, string $application): JsonResponse
    {
        $actor = $this->actor($r, $application);
        $app = $this->application($actor, $application);
        // Retried requests after a lost response must not create another submission.
        if ($app->status === State::Pending) return $this->respond($app);
        abort_unless($this->workflow->editable($app), 409, 'Application is locked for review.');
        $this->workflow->submit($application, $actor);
        return $this->respond($app);
    }
}
