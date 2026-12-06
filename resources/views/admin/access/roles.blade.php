@extends('admin.layouts.app')
@section('title','Admin Roles')
@section('content')
<style>
.rr{--navy:#02143c;--gold:#b7731e;--line:#e3e8ef;--muted:#667085;max-width:1440px;margin:auto;color:var(--navy);font-size:14px}.rr *{box-sizing:border-box}.rr h1{font-size:26px;font-weight:750;margin:4px 0}.rr h2{font-size:17px;font-weight:700;margin:0}.rr p{margin:5px 0;color:var(--muted);line-height:1.6}.rr-kicker{font-size:11px;letter-spacing:1.2px;color:var(--gold);font-weight:700}.rr-head{margin-bottom:22px}.rr-card{background:white;border:1px solid var(--line);border-radius:14px;padding:22px;margin-bottom:18px;min-width:0}.rr-create{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.5fr) auto;gap:14px;align-items:end;margin-top:18px}.rr-field label{display:block;font-size:12px;font-weight:650;margin-bottom:7px}.rr input:not([type=checkbox]){display:block;width:100%;min-width:0;border:1px solid #d9e0e9;border-radius:8px;padding:11px 12px;background:#fff;color:var(--navy);font:inherit;min-height:42px}.rr input:disabled{background:#f5f7fa;color:var(--muted)}.rr-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:0;border-radius:8px;background:var(--navy);color:white;padding:11px 18px;min-height:42px;font:inherit;font-weight:650;cursor:pointer;white-space:nowrap}.rr-btn:hover{background:#17335d}.rr-btn-gold{background:var(--gold)}.rr-btn-gold:hover{background:#955b18}.rr :focus-visible{outline:2px solid var(--gold);outline-offset:3px}.rr-role{padding:0;overflow:hidden}.rr-role>summary{display:flex;align-items:center;gap:12px;padding:19px 22px;cursor:pointer;list-style:none}.rr-role>summary::-webkit-details-marker{display:none}.rr-role>summary:hover{background:#fafbfd}.rr-role[open]>summary{border-bottom:1px solid var(--line)}.rr-icon{width:40px;height:40px;display:grid;place-items:center;background:#f6ede2;color:var(--gold);border-radius:10px;flex-shrink:0}.rr-icon svg{width:21px;height:21px}.rr-role-title{flex:1;min-width:0;overflow-wrap:anywhere}.rr-role-title strong{font-size:15px}.rr-meta{font-size:12px;color:var(--muted);margin-top:4px}.rr-badge{display:inline-flex;align-items:center;padding:5px 9px;border-radius:6px;background:#e9f4ee;color:#19734b;font-size:11px;font-weight:650}.rr-protected{background:#fff1db;color:#946000}.rr-chevron{width:18px;height:18px;flex-shrink:0;color:var(--muted);transition:transform .15s}.rr-role[open]>summary .rr-chevron{transform:rotate(180deg)}.rr-body{padding:22px}.rr-groups{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:18px}.rr-group{border:1px solid var(--line);border-radius:10px;overflow:hidden;min-width:0}.rr-group h3{display:flex;justify-content:space-between;gap:8px;align-items:center;margin:0;padding:12px 14px;background:#edf2f9;color:#344b70;font-size:13px;font-weight:700}.rr-group h3 small{font-size:11px;font-weight:500}.rr-options{padding:8px 12px}.rr-option{display:flex;align-items:flex-start;gap:9px;padding:9px 3px;font-size:13px;cursor:pointer;overflow-wrap:anywhere}.rr-option input{appearance:auto;width:16px;height:16px;margin:2px 0 0;flex-shrink:0;accent-color:var(--gold)}.rr-option:has(input:disabled){cursor:default;color:var(--muted)}.rr-footer{display:flex;justify-content:flex-end;align-items:center;gap:12px;border-top:1px solid var(--line);padding-top:17px;margin-top:20px}.rr-note{background:#fff7e9;color:#805719;padding:12px 14px;border-radius:8px;font-size:13px;margin-top:16px}.rr-alert{padding:13px 16px;border-radius:8px;background:#e6f5ec;color:#167347;margin-bottom:16px}.rr-error{background:#fceaea;color:#a32d2d}.rr-list-title{margin:24px 0 12px}.rr-empty{color:var(--muted);padding:18px;text-align:center}@media(max-width:1000px){.rr-groups{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:650px){.rr-create,.rr-groups{grid-template-columns:1fr}.rr-card,.rr-body{padding:16px}.rr-role{padding:0}.rr-role>summary{padding:14px;flex-wrap:wrap}.rr-footer .rr-btn{width:100%}}
</style>
@php
    $permissionGroups = collect($permissions)->groupBy(fn($permission) => explode('.', $permission->code, 2)[0]);
@endphp
<div class="rr">
<header class="rr-head"><div class="rr-kicker">ADMINISTRATION / ACCESS CONTROL</div><h1>Roles &amp; Permissions</h1><p>Manage administrator roles and access to platform modules.</p></header>
@if(session('success'))<div class="rr-alert" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="rr-alert rr-error" role="alert">{{ $errors->first() }}</div>@endif
<section class="rr-card">
<h2>Create Admin Role</h2><p>Create a role, then configure its permissions below.</p>
<form method="POST" action="{{ route('admin.roles.store') }}" class="rr-create">
@csrf
<div class="rr-field"><label for="rr-code">Role code</label><input id="rr-code" name="code" placeholder="e.g. booking_manager" required></div>
<div class="rr-field"><label for="rr-description">Description</label><input id="rr-description" name="description" placeholder="Describe the role"></div>
<button class="rr-btn" type="submit">+ Create role</button>
</form>
</section>
<div class="rr-list-title"><h2>Admin Roles</h2><p>Expand a role to review its assigned permissions.</p></div>
@forelse($roles as $role)
@php
    $protected = $role->code === 'super_admin';
    $roleAssigned = $assigned[$role->id] ?? collect();
    $assignedCount = collect($permissions)->filter(fn($permission) => $roleAssigned->contains('permission_id', $permission->id))->count();
@endphp
<details class="rr-card rr-role" @if($errors->any() && !$protected) open @endif>
<summary>
<span class="rr-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3 4 6v6c0 5 8 9 8 9s8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg></span>
<div class="rr-role-title"><strong>{{ ucwords(str_replace('_',' ',$role->code)) }}</strong><div class="rr-meta">{{ $role->code }} · {{ $assignedCount }} / {{ collect($permissions)->count() }} assigned</div></div>
@if($protected)<span class="rr-badge rr-protected">Protected role</span>@endif
<svg class="rr-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
</summary>
<form class="rr-body" method="POST" action="{{ route('admin.roles.update',$role->id) }}">
@csrf @method('PUT')
<div class="rr-field"><label for="rr-desc-{{ $loop->index }}">Role description</label><input id="rr-desc-{{ $loop->index }}" name="description" value="{{ $role->description }}" @disabled($protected)></div>
<div class="rr-groups">
@foreach($permissionGroups as $module => $group)
<section class="rr-group"><h3>{{ ucwords(str_replace('_',' ',$module)) }} <small>{{ $group->count() }} permissions</small></h3><div class="rr-options">
@foreach($group as $permission)
<label class="rr-option"><input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked($roleAssigned->contains('permission_id',$permission->id)) @disabled($protected)><span>{{ $permission->code }}</span></label>
@endforeach
</div></section>
@endforeach
</div>
@if(!$protected)<div class="rr-footer"><button type="submit" class="rr-btn rr-btn-gold">Save permissions</button></div>@else<div class="rr-note">Protected role — changes require a reviewed procedure.</div>@endif
</form>
</details>
@empty
<div class="rr-card rr-empty">No admin roles found.</div>
@endforelse
</div>
@endsection
