<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\PermissionService;
use App\Services\Contact\ContactEnquiries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ContactEnquiryController extends Controller
{
    private function staff()
    {
        $permissions = app(PermissionService::class);
        return User::whereIn('id', DB::table('rt_admin_access')->where('is_enabled', true)->select('user_id'))
            ->orderBy('name')->get()->filter(fn ($user) =>
                $permissions->adminCan($user, 'contact_enquiries.view') && $permissions->adminCan($user, 'contact_enquiries.manage'));
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['search' => 'nullable|string|max:160', 'status' => ['nullable', Rule::in(ContactEnquiries::STATUSES)]]);
        $query = DB::table('rt_contact_enquiries')->select('id', 'reference', 'name', 'subject', 'status', 'assigned_to', 'notification_state', 'created_at');
        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (!empty($filters['search'])) {
            $query->where(fn ($q) => $q->where('reference', 'ilike', '%' . $filters['search'] . '%')
                ->orWhere('name', 'ilike', '%' . $filters['search'] . '%')
                ->orWhere('email', 'ilike', '%' . $filters['search'] . '%')
                ->orWhere('subject', 'ilike', '%' . $filters['search'] . '%'));
        }
        return response()->view('admin.contact-enquiries.index', [
            'enquiries' => $query->orderByDesc('created_at')->orderBy('id')->paginate(25)->withQueryString(),
            'recipientConfigured' => app(ContactEnquiries::class)->recipientConfigured(),
            'filters' => $filters, 'statuses' => ContactEnquiries::STATUSES,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(string $enquiry)
    {
        return response()->view('admin.contact-enquiries.show', [
            'enquiry' => DB::table('rt_contact_enquiries')->where('id', $enquiry)->firstOrFail(),
            'recipientConfigured' => app(ContactEnquiries::class)->recipientConfigured(),
            'canManage' => app(PermissionService::class)->adminCan(request()->user(), 'contact_enquiries.manage'),
            'staff' => $this->staff(), 'statuses' => ContactEnquiries::STATUSES,
            'notes' => DB::table('rt_contact_enquiry_notes as n')->join('users as u', 'u.id', '=', 'n.actor_id')
                ->where('enquiry_id', $enquiry)->orderBy('n.created_at')->get(['n.*', 'u.name as actor_name']),
            'history' => DB::table('rt_audit_events')->where('entity_type', 'contact_enquiry')->where('entity_id', $enquiry)
                ->orderBy('occurred_at')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, string $enquiry)
    {
        $data = $request->validate([
            'status' => ['sometimes', 'required', Rule::in(ContactEnquiries::STATUSES)],
            'assigned_to' => 'sometimes|nullable|integer',
            'note' => 'nullable|string|max:5000',
        ]);
        if (isset($data['assigned_to'])) {
            if (!$this->staff()->contains('id', $data['assigned_to'])) {
                throw ValidationException::withMessages(['assigned_to' => 'Assignee must be authorized Royal staff.']);
            }
        }
        DB::transaction(function () use ($request, $enquiry, $data): void {
            $row = DB::table('rt_contact_enquiries')->where('id', $enquiry)->lockForUpdate()->firstOrFail();
            $changes = [];
            foreach (['status', 'assigned_to'] as $field) {
                if (array_key_exists($field, $data) && $row->$field != $data[$field]) {
                    $changes[$field] = ['from' => $row->$field, 'to' => $data[$field]];
                    DB::table('rt_contact_enquiries')->where('id', $enquiry)->update([$field => $data[$field], 'updated_at' => now()]);
                }
            }
            if (!empty($data['note'])) {
                $noteId = (string) Str::uuid();
                DB::table('rt_contact_enquiry_notes')->insert([
                    'id' => $noteId, 'enquiry_id' => $enquiry, 'actor_id' => $request->user()->id,
                    'note' => $data['note'], 'created_at' => now(),
                ]);
                $changes['note_id'] = $noteId;
            }
            if ($changes) {
                DB::table('rt_audit_events')->insert([
                    'actor_user_id' => $request->user()->id, 'action' => 'contact_enquiry.updated',
                    'entity_type' => 'contact_enquiry', 'entity_id' => $enquiry,
                    'occurred_at' => now(), 'metadata' => json_encode($changes, JSON_THROW_ON_ERROR),
                ]);
            }
        });
        return back()->with('success', 'Enquiry updated. Notes are internal and have not been emailed.');
    }
}
