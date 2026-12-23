
@php
    $permissionService = app(\App\Modules\Identity\Services\PermissionService::class);
    $user = auth()->user();

    $groups = [
        'Overview' => [
            ['Dashboard', 'admin.dashboard', 'dashboard.view', 'dashboard', 'home'],
        ],

        'Services' => [

            ['Bookings', 'admin.bookings.index', 'bookings.view', 'bookings', 'calendar'],

            ['Account Review', 'admin.account-review.index', 'account_review.view', 'account-review', 'clipboard'],

            ['Pay Later', 'admin.deferred-payments.index', 'account_review.view', 'deferred-payments', 'wallet'],

            ['Offline Deals', 'admin.offline.index', 'offline_deals.view', 'offline-deals', 'hotel'],
            ['Offline Bookings', 'admin.offline-bookings.index', 'bookings.view', 'offline-bookings', 'calendar'],
            ['Support Tickets', 'admin.support.index', 'bookings.view', 'support-tickets', 'headset'],
            ...(config('booking_amendments.enabled') ? [['Booking Amendments', 'admin.amendments.index', 'bookings.view', 'amendments', 'calendar']] : []),

            ['Hotel Search', 'admin.hotels.index', 'hotels.view', 'hotels', 'hotel'],

            ['Reduce Price Requests', 'admin.price-reduction.index', 'price_requests.view', 'price-reduction-requests', 'tag'],

            // Group Quotations
            ['Group Quotations', 'admin.group-quotations.index', 'group_quotations.view', 'group-quotations', 'group'],
        ],

        'Management' => [
            ['Contact Enquiries', 'admin.contact-enquiries.index', 'contact_enquiries.view', 'contact-enquiries', 'headset'],
            ['Companies', 'admin.companies.index', 'companies.view', 'companies', 'building'],

            ['Suppliers', 'admin.suppliers.index', 'suppliers.view', 'suppliers', 'truck'],
        ],

       'Finance' => [

    [
        'Company Finance',
        'admin.companies.finance.index',
        'companies.view',
        'company-finance',
        'wallet'
    ],

    [
        'Bank Accounts',
        'admin.bank-accounts.index',
        'bank_accounts.manage',
        'bank-accounts',
        'wallet'
    ],

    [
        'Wallet Top-up Requests',
        'admin.wallet-topups.index',
        'wallet_topups.view',
        'wallet-topups',
        'wallet'
    ],

    [
        'Pricing & Commissions',
        'admin.pricing.index',
        'pricing.royal.manage',
        'pricing',
        'percent'
    ],

    [
        'Exchange Rates',
        'admin.exchange-rates.index',
        'fx.view',
        'exchange-rates',
        'exchange'
    ],

    [
        'Loyalty Points',
        'admin.loyalty.index',
        'loyalty.view',
        'loyalty',
        'star'
    ],

],

        'Administration' => [
            ['Users Management', 'admin.users.index', 'users.view', 'users', 'users'],

            ['Roles & Permissions', 'admin.roles.index', 'roles.view', 'roles', 'shield'],
        ],
    ];

    $icons = [
        'home' => '<path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 21v-7h6v7"/>',

        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',

        'clipboard' => '<rect x="5" y="4" width="14" height="18" rx="2"/><rect x="9" y="2" width="6" height="4" rx="1" fill="white"/><path d="m8 12 2 2 5-5M8 18h8"/>',

        'group' => '<circle cx="12" cy="6" r="3"/><path d="M6 21v-3a6 6 0 0 1 12 0v3z"/><path d="M4 5a3 3 0 0 0 0 6M20 5a3 3 0 0 1 0 6M2 20v-3a5 5 0 0 1 3-4M22 20v-3a5 5 0 0 0-3-4"/>',

        'headset' => '<path d="M3 14v-3a9 9 0 0 1 18 0v3M21 16v2a3 3 0 0 1-3 3h-5"/><rect x="3" y="11" width="4" height="7" rx="2"/><rect x="17" y="11" width="4" height="7" rx="2"/>',

        'hotel' => '<path d="M3 21h18M5 21V3h14v18M9 7h6M9 7v6m6-6v6M9 10h6M10 21v-4h4v4"/>',

        'tag' => '<path d="M3 3h8l10 10-8 8L3 11z"/><circle cx="7.5" cy="7.5" r="1"/><path d="M12 11h4"/>',

        'building' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h2m4 0h2M8 11h2m4 0h2M8 15h2m4 0h2M10 21v-3h4v3"/>',

        'truck' => '<path d="M3 5h12v12H3zM15 9h4l3 4v4h-7"/><circle cx="7" cy="18" r="2" fill="white"/><circle cx="18" cy="18" r="2" fill="white"/>',

        'wallet' => '<rect x="3" y="5" width="18" height="15" rx="3"/><path d="M3 8V6l14-3v2M21 11h-6a3 3 0 0 0 0 6h6M16 14h.01"/>',

        'percent' => '<path d="m5 19 14-14"/><circle cx="7" cy="7" r="3"/><circle cx="17" cy="17" r="3"/>',

        'exchange' => '<path d="M3 7h17m-4-4 4 4-4 4M21 17H4m4-4-4 4 4 4"/>',

        'star' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',

        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3zM16 5a3 3 0 0 1 0 6M17 14a5 5 0 0 1 4 5v2"/>',

        'shield' => '<path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6zM9 12l2 2 4-4"/>',
    ];
@endphp

<style>
    .rt-sidebar .rt-sidebar-nav {
        padding: 12px 12px 18px;
    }

    .rt-sidebar .rt-nav-group {
        margin-bottom: 22px;
    }

    .rt-sidebar .rt-nav-heading {
        color: #647084;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .09em;
        text-transform: uppercase;
        padding: 8px 12px;
    }

    .rt-sidebar .rt-nav-link {
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 44px;
        padding: 10px 12px;
        margin: 3px 0;
        border-radius: 8px;
        border-inline-start: 3px solid transparent;
        color: #526074;
        font-size: 14px;
        font-weight: 500;
        line-height: 1.4;
        text-decoration: none;
        transition: background .15s, color .15s;
    }

    .rt-sidebar .rt-nav-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 22px;
        width: 22px;
        height: 22px;
        color: inherit;
    }

    .rt-sidebar .rt-nav-icon svg {
        width: 21px;
        height: 21px;
        display: block;
    }

    .rt-sidebar .rt-nav-link:hover {
        background: #f5f6f8;
        color: #02143c;
    }

    .rt-sidebar .rt-nav-link.is-active {
        background: #f3ebe3;
        color: #a86213;
        border-inline-start-color: #b7731e;
        font-weight: 600;
    }

    .rt-sidebar .rt-nav-link:focus-visible {
        outline: 2px solid #b7731e;
        outline-offset: 2px;
    }

    .rt-sidebar .rt-nav-active-dot {
        display: none;
    }

   /* =========================
   Royal Vacation Branding
========================= */

.rt-sidebar .rt-brand {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 18px 16px;
    margin: 0;
    height: auto;
    min-height: 0;
    flex-shrink: 0;
    background: #fff;
    border-bottom: 1px solid #e9edf3;
    text-decoration: none;
    box-sizing: border-box;
}

.rt-sidebar .rt-brand-logo {
    display: block;
    width: 110px;
    height: 110px;
    min-width: 110px;
    max-width: 110px;
    flex-shrink: 0;
    border-radius: 50%;
    object-fit: contain;
    object-position: center;
    background: #000;
    padding: 5px;
    box-sizing: border-box;
    border: 2px solid #b7731e;
}

.rt-sidebar .rt-brand-caption {
    display: block;
    color: #647084;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 1.5px;
    line-height: 1.5;
    text-align: center;
    text-transform: uppercase;
}

.rt-sidebar .rt-brand:hover {
    background: #ffffff;
}

.rt-sidebar .rt-brand:focus-visible {
    outline: 2px solid #b7731e;
    outline-offset: -3px;
}

/* Responsive sidebar: desktop layout remains controlled by the parent. */
.rt-sidebar { min-width: 0; box-sizing: border-box; display: flex; flex-direction: column; }
.rt-sidebar .rt-sidebar-nav { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
.rt-sidebar .rt-nav-link > span:nth-child(2),
.rt-sidebar .rt-sidebar-profile { min-width: 0; overflow-wrap: anywhere; }
.rt-sidebar .rt-sidebar-bottom { flex-shrink: 0; }
.rt-mobile-menu, .rt-mobile-backdrop, .rt-mobile-close { display: none; }
@media (max-width: 1199px) {
    .rt-mobile-menu, .rt-mobile-close {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 44px; min-height: 44px; border: 1px solid #e3e8ef;
        border-radius: 9px; background: #fff; color: #02143c; cursor: pointer;
        font: inherit;
    }
    .rt-mobile-menu { position: fixed; inset-inline-start: 12px; bottom: 16px; z-index: 1000; padding: 0 14px; gap: 8px; box-shadow: 0 3px 16px #02143c22; }
    .rt-sidebar#rt-admin-sidebar {
        position: fixed; inset-block: 0; inset-inline-start: 0; inset-inline-end: auto;
        width: min(300px, 88vw); max-width: 88vw; height: 100vh; height: 100dvh;
        margin: 0; z-index: 1002; background: #fff; overflow: hidden;
        visibility: hidden; transform: translateX(-105%);
        transition: transform .2s ease, visibility .2s;
    }
    [dir="rtl"] .rt-sidebar#rt-admin-sidebar { transform: translateX(105%); }
    .rt-sidebar#rt-admin-sidebar.is-mobile-open { visibility: visible; transform: translateX(0); }
    .rt-mobile-backdrop:not([hidden]) { display: block; position: fixed; inset: 0; background: #02143c66; z-index: 1001; border: 0; }
    .rt-mobile-close { position: absolute; top: 8px; inset-inline-end: 8px; z-index: 1; font-size: 24px; }
    .rt-sidebar .rt-brand { padding: 14px 12px; }
    .rt-sidebar .rt-brand-logo { width: 76px; height: 76px; min-width: 76px; max-width: 76px; }
    .rt-sidebar .rt-sidebar-nav { padding: 8px 10px 14px; }
    .rt-sidebar .rt-nav-group { margin-bottom: 14px; }
    .rt-sidebar .rt-nav-link { min-height: 44px; }
    body.rt-sidebar-open { overflow: hidden; }
}
@media (prefers-reduced-motion: reduce) {
    .rt-sidebar#rt-admin-sidebar, .rt-sidebar .rt-nav-link { transition: none; }
}

/* Fix sidebar navigation on all screen sizes */

.rt-sidebar#rt-admin-sidebar {
    display: flex !important;
    flex-direction: column !important;
    flex-wrap: nowrap !important;
}

.rt-sidebar#rt-admin-sidebar .rt-sidebar-nav {
    display: flex !important;
    flex-direction: column !important;
    flex-wrap: nowrap !important;

    width: 100%;
    min-width: 0;
    min-height: 0;

    flex: 1 1 auto;

    overflow-x: hidden;
    overflow-y: auto;

    columns: auto !important;
    gap: 0;
}

.rt-sidebar#rt-admin-sidebar .rt-nav-group {
    display: block !important;
    width: 100% !important;
    min-width: 0;
    flex: 0 0 auto;
}

.rt-sidebar#rt-admin-sidebar .rt-nav-heading {
    display: block !important;
    width: 100%;
}

.rt-sidebar#rt-admin-sidebar .rt-nav-link {
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    align-items: center;

    width: 100% !important;
    min-width: 0;
    box-sizing: border-box;
}

.rt-sidebar#rt-admin-sidebar .rt-nav-link > span:nth-child(2) {
    flex: 1;
    min-width: 0;
    white-space: normal;
    overflow-wrap: anywhere;
}

/* Mobile & Tablet */

@media (max-width: 1199px) {

    .rt-sidebar#rt-admin-sidebar {
        width: min(300px, 88vw) !important;
        height: 100dvh;
        overflow: hidden;
    }

    .rt-sidebar#rt-admin-sidebar .rt-sidebar-nav {
        padding: 10px 12px;
    }

    .rt-sidebar#rt-admin-sidebar .rt-nav-group {
        margin-bottom: 18px;
    }

    .rt-sidebar#rt-admin-sidebar .rt-nav-link {
        min-height: 44px;
        font-size: 14px;
        padding: 10px 12px;
        gap: 10px;
    }

    .rt-sidebar#rt-admin-sidebar .rt-sidebar-bottom {
        flex-shrink: 0;
        width: 100%;
    }
}

/* Nested service navigation */
.rt-sidebar .rt-service-toggle { cursor: pointer; list-style: none; font-weight: 600; }
.rt-sidebar .rt-service-toggle::-webkit-details-marker { display: none; }
.rt-sidebar .rt-service-chevron { width: 16px; height: 16px; flex: 0 0 16px; transition: transform .15s; }
.rt-sidebar .rt-service-menu[open] > .rt-service-toggle .rt-service-chevron { transform: rotate(90deg); }
[dir="rtl"] .rt-sidebar .rt-service-menu:not([open]) > .rt-service-toggle .rt-service-chevron { transform: rotate(180deg); }
.rt-sidebar .rt-service-children { margin-inline-start: 23px; padding-inline-start: 8px; border-inline-start: 1px solid #e3e8ef; }
.rt-sidebar .rt-service-children .rt-nav-link { font-size: 13px; padding: 8px; gap: 8px; }
.rt-sidebar .rt-service-children .rt-nav-icon { flex-basis: 18px; width: 18px; height: 18px; }
.rt-sidebar .rt-service-children .rt-nav-icon svg { width: 18px; height: 18px; }
.rt-sidebar .rt-service-empty { padding-block: 10px; color: #647084; font-size: 12px; }
@media (prefers-reduced-motion: reduce) { .rt-sidebar .rt-service-chevron { transition: none; } }
</style>

<button type="button" class="rt-mobile-menu" id="rt-mobile-menu" aria-controls="rt-admin-sidebar" aria-expanded="false">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
    Menu
</button>
<div class="rt-mobile-backdrop" id="rt-mobile-backdrop" hidden aria-hidden="true"></div>
<aside class="rt-sidebar" id="rt-admin-sidebar" aria-label="Admin navigation">
    <button type="button" class="rt-mobile-close" id="rt-mobile-close" aria-label="Close navigation">&times;</button>

    <a href="{{ route('admin.dashboard') }}"
   class="rt-brand"
   aria-label="Royal Vacation Dashboard">

    <img
        src="{{ asset('images/branding/royal-logo.webp') }}"
        alt="Royal Vacation"
        class="rt-brand-logo"
        width="110"
        height="110"
    >

    <small class="rt-brand-caption">
        ADMIN WORKSPACE
    </small>

</a>

    <nav class="rt-sidebar-nav" aria-label="Primary">

        @foreach($groups as $group => $items)

            @php
                $visible = collect($items)->filter(
                    fn($item) =>
                        \Illuminate\Support\Facades\Route::has($item[1])
                        && $user
                        && $permissionService->adminCan($user, $item[2])
                );
            @endphp

            @if($visible->isNotEmpty() || ($group === 'Services' && $user))

                <div class="rt-nav-group">

                    <div class="rt-nav-heading">
                        {{ $group }}
                    </div>

                    @if($group === 'Services' && $visible->isNotEmpty())
                        @php
                            $hotelsOpen = $visible->contains(fn($item) =>
                                request()->routeIs(preg_replace('/\.index$/', '.*', $item[1]))
                                || request()->is('admin/' . $item[3])
                                || request()->is('admin/' . $item[3] . '/*')
                            );
                        @endphp
                        <details class="rt-service-menu" @if($hotelsOpen) open @endif>
                            <summary class="rt-nav-link rt-service-toggle">
                                <span class="rt-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18V5m0 9h18v4M3 10h7v4m0-6h8a3 3 0 0 1 3 3v3M3 18v2m18-2v2"/></svg></span>
                                <span>Hotels</span>
                                <svg class="rt-service-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            </summary>
                            <div class="rt-service-children">
                    @endif

                    @foreach($visible as $item)

                        @php
                            $active =
                                request()->is('admin/' . $item[3])
                                || request()->is('admin/' . $item[3] . '/*');

                            $isCompanyFinance = $item[0] === 'Company Finance';

                            if ($isCompanyFinance) {

                                $active = request()->routeIs(
                                    'admin.companies.finance.*'
                                );

                            } elseif ($item[1] === 'admin.companies.index') {

                                $active = $active
                                    && !request()->routeIs(
                                        'admin.companies.finance.*'
                                    );

                            } elseif ($item[1] === 'admin.account-review.index') {

                                $active = request()->routeIs(
                                    'admin.account-review.*'
                                );

                            } elseif ($item[1] === 'admin.group-quotations.index') {

                                $active = request()->routeIs(
                                    'admin.group-quotations.*'
                                );

                            }
                        @endphp

                        @if($item[1] === 'admin.wallet-topups.index' && (!config('bank_topup.enabled') || app()->environment('production') || config('services.ratehawk.environment') !== 'sandbox'))
                            <span class="rt-nav-link" aria-disabled="true">Wallet Top-up Requests — unavailable (Sandbox mock disabled)</span>
                            @continue
                        @endif
                        <a
                            href="{{ route($item[1]) }}"
                            @class([
                                'rt-nav-link',
                                'is-active' => $active
                            ])
                            @if($active)
                                aria-current="page"
                            @endif
                        >

                            <span class="rt-nav-icon" aria-hidden="true">

                                <svg
                                    xmlns="http://www.w3.org/2000/svg"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                >
                                    {!! $icons[$item[4]] !!}
                                </svg>

                            </span>

                            <span>{{ $item[0] }}</span>

                            @if($active)

                                <span
                                    class="rt-nav-active-dot"
                                    aria-hidden="true"
                                ></span>

                            @endif

                        </a>

                    @endforeach

                    @if($group === 'Services')
                        @if($visible->isNotEmpty())
                            </div>
                        </details>
                        @endif
                        @if($user && \Illuminate\Support\Facades\Route::has('admin.transportation.dashboard') && $permissionService->adminCan($user, 'transportation.view'))
                        <details class="rt-service-menu" @if(request()->routeIs('admin.transportation.*')) open @endif>
                            <summary class="rt-nav-link rt-service-toggle {{ request()->routeIs('admin.transportation.*') ? 'is-active' : '' }}">
                                <span class="rt-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m5 11 2-6h10l2 6M3 16v-3a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM5 18v2m14-2v2M7 14h2m6 0h2"/></svg></span>
                                <span>Transportation</span>
                                <svg class="rt-service-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                            </summary>
                            <div class="rt-service-children">
                                @php
                                    $transportLinks = [
                                        ['Dashboard','dashboard','home'],
                                        ['Partner Applications','applications.index','clipboard'],
                                        ['Individual Owners','owners.index','users'],
                                        ['Agencies & Companies','agencies.index','building'],
                                        ['Vehicles','vehicles.index','truck'],
                                        ['Drivers','drivers.index','users'],
                                        ['Driver Assignments','assignments.index','group'],
                                        ['Documents','documents.index','clipboard'],
                                        ['Inspections','inspections.index','calendar'],
                                    ];
                                    if ($permissionService->adminCan($user, 'transportation.settings.manage')) $transportLinks[]=['Settings','settings','shield'];
                                @endphp
                                @foreach($transportLinks as [$label,$name,$icon])
                                    @php $transportActive=request()->routeIs('admin.transportation.'.$name) || (str_ends_with($name,'.index') && request()->routeIs('admin.transportation.'.str_replace('.index','.*',$name))); @endphp
                                    <a href="{{ route('admin.transportation.'.$name) }}" class="rt-nav-link {{ $transportActive?'is-active':'' }}" @if($transportActive) aria-current="page" @endif>
                                        <span class="rt-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $icons[$icon] !!}</svg></span>
                                        <span>{{ $label }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </details>
                        @endif
                    @endif

                </div>

            @endif

        @endforeach

    </nav>

    <div class="rt-sidebar-bottom">

        <span class="rt-avatar">
            {{ $user ? strtoupper(mb_substr($user->name, 0, 1)) : 'A' }}
        </span>

        <span class="rt-sidebar-profile">
            <strong>{{ $user?->name ?? 'Admin' }}</strong>
            <small>{{ $user?->email ?? '' }}</small>
        </span>

    </div>

</aside>

<script>
(() => {
    const sidebar = document.getElementById('rt-admin-sidebar');
    const menu = document.getElementById('rt-mobile-menu');
    const close = document.getElementById('rt-mobile-close');
    const backdrop = document.getElementById('rt-mobile-backdrop');
    const mobile = window.matchMedia('(max-width: 1199px)');
    if (!sidebar || !menu || !close || !backdrop) return;

    function setOpen(open, restoreFocus = true) {
        open = open && mobile.matches;
        sidebar.classList.toggle('is-mobile-open', open);
        document.body.classList.toggle('rt-sidebar-open', open);
        menu.setAttribute('aria-expanded', String(open));
        backdrop.hidden = !open;
        sidebar.inert = mobile.matches && !open;
        if (open) close.focus();
        else if (restoreFocus && mobile.matches) menu.focus();
    }
    menu.addEventListener('click', () => setOpen(true));
    close.addEventListener('click', () => setOpen(false));
    backdrop.addEventListener('click', () => setOpen(false));
    mobile.addEventListener('change', () => setOpen(false, false));
    document.addEventListener('keydown', event => {
        if (!sidebar.classList.contains('is-mobile-open')) return;
        if (event.key === 'Escape') { event.preventDefault(); setOpen(false); }
        if (event.key === 'Tab') {
            const items = [...sidebar.querySelectorAll('a[href], button:not([disabled]), summary')].filter(el => el.getClientRects().length);
            const first = items[0], last = items[items.length - 1];
            if (!first) return;
            if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
        }
    });
    setOpen(false, false);
})();
</script>
