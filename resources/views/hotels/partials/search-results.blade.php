@php
    $hotels = $hotels ?? [];
    $searchPerformed = $searchPerformed ?? false;
    $searchAction = $searchAction ?? '#';
    $searchError = $searchError ?? null;
    $total = $total ?? count($hotels);
    $filteredTotal = $filteredTotal ?? count($hotels);
    $selectedBoards = (array) request('board', []);
    $selectedPackage = request('package_type', 'all');
    $selectedStars = (array) request('stars', []);
    $selectedAmenities = (array) request('amenities', []);
    $selectedSort = request('sort', 'recommended');
    $contentUnavailable = $contentUnavailable ?? 0;
    $contentChecked = $contentChecked ?? 0;
    $filterBaseParams = request()->only(['search', 'destination', 'destination_label', 'occupancy', 'checkin', 'checkout', 'residency']);
    $resetFilterUrl = url()->current() . '?' . http_build_query($filterBaseParams);

    $isAdminHotelSearch = request()->routeIs('admin.hotels.index');

    $selectedOccupancy = request('occupancy', '1-2');
    $selectedResidency = request('residency', 'eg');
    $selectedDestination = request('destination', 'dubai');

    // Temporary destinations for Sandbox testing.
    // Later: replace with a destination autocomplete API.
    $destinations = [
        'dubai' => [
            'label' => 'Dubai, United Arab Emirates',
            'latitude' => 25.2048,
            'longitude' => 55.2708,
        ],
        'cairo' => [
            'label' => 'Cairo, Egypt',
            'latitude' => 30.0444,
            'longitude' => 31.2357,
        ],
        'riyadh' => [
            'label' => 'Riyadh, Saudi Arabia',
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ],
    ];

    $selectedDestinationData = $destinations[$selectedDestination]
        ?? $destinations['dubai'];

    // Only the admin uses the dynamic destination picker; preserve other consumers.
    $initialDestinations = [];
    $selectedLabel = $destinations[$selectedDestination]['label'] ?? $selectedDestination;
    if ($isAdminHotelSearch) {
        $selectedLabel = (string) request('destination_label', $selectedLabel);
        if (\App\Services\Hotels\RateHawkDestinationService::scope() === 'all'
            && \Illuminate\Support\Facades\Schema::hasTable('rt_destinations')) {
            $cities = \Illuminate\Support\Facades\DB::table('rt_destinations');
            $initialDestinations = (clone $cities)->orderByDesc('population')->limit(20)->get()
                ->map(fn ($city) => [
                    'id' => 'geoname:' . $city->geoname_id,
                    'label' => $city->name . ', ' . $city->country_name,
                ])->all();
            if (preg_match('/^geoname:([0-9]+)$/D', $selectedDestination, $matches)) {
                $city = $cities->where('geoname_id', $matches[1])->first();
                if ($city) {
                    $selectedLabel = $city->name . ', ' . $city->country_name;
                }
            }
        }
    }

    $occupancyOptions = [
        '1-2' => ['rooms' => 1, 'adults' => 2],
        '2-4' => ['rooms' => 2, 'adults' => 4],
        '3-6' => ['rooms' => 3, 'adults' => 6],
    ];
@endphp

<div class="mx-auto max-w-7xl space-y-6">

    {{-- Page Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#B7731E]">
                HOTEL MANAGEMENT
            </p>

            <h1 class="mt-2 text-3xl font-bold text-[#02143C]">
                Hotel Search Results
            </h1>

            <p class="mt-2 text-sm text-slate-500">
                Search hotels, explore available rooms and compare accommodation options.
            </p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
            <span class="font-semibold text-[#02143C]">Supplier:</span>
            <span class="ml-1 text-slate-500">RateHawk Sandbox</span>
        </div>
    </div>

    {{-- Validation Errors --}}
    @if ($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            <p class="font-semibold">Please check your search details:</p>

            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Supplier Error --}}
    @if ($searchError)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
            {{ $searchError }}
        </div>
    @endif

    {{-- Search Form --}}
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">

        <form
            id="hotel-search-form"
            method="GET"
            action="{{ $searchAction }}"
            class="space-y-5"
        >
            @if ($isAdminHotelSearch)
                <input type="hidden" name="search" value="1">
                <input type="hidden" name="currency" value="USD">
                <input type="hidden" name="language" value="en">
                <input
                    type="hidden"
                    name="adults"
                    id="hotel-adults"
                    value="{{ $occupancyOptions[$selectedOccupancy]['adults'] ?? 2 }}"
                >
            @endif

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">

                {{-- Destination --}}
                <div class="block">
                    <label
                        for="{{ $isAdminHotelSearch ? 'hotel-destination-toggle' : 'hotel-destination' }}"
                        class="mb-2 block text-sm font-semibold text-[#02143C]"
                    >
                        Destination
                    </label>

                    @if ($isAdminHotelSearch)
                        <div id="hotel-destination-picker" style="position:relative">
                            <input type="hidden" name="destination" id="hotel-destination" value="{{ $selectedDestination }}">
                            <input type="hidden" name="destination_label" id="hotel-destination-label" value="{{ $selectedLabel }}">
                            <button type="button" id="hotel-destination-toggle" aria-expanded="false" aria-controls="hotel-destination-panel"
                                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm" style="display:flex;align-items:center;justify-content:space-between;gap:8px;text-align:left">
                                <span id="hotel-destination-caption" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $selectedLabel }}</span><span aria-hidden="true">⌄</span>
                            </button>
                            <div id="hotel-destination-panel" hidden style="position:absolute;top:calc(100% + 6px);left:0;min-width:100%;width:320px;max-width:calc(100vw - 48px);z-index:1000;background:white;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 8px 24px #0f172a20;padding:8px">
                                <input id="hotel-destination-query" type="search" autocomplete="off" placeholder="Search city or country" aria-label="Search city or country" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                <div id="hotel-destination-options" style="max-height:240px;overflow-y:auto;margin-top:6px"></div>
                                <p id="hotel-destination-status" role="status" class="px-2 py-2 text-xs text-slate-500"></p>
                            </div>
                        </div>
                        <a href="https://www.geonames.org/" class="text-xs text-slate-500" target="_blank" rel="noopener noreferrer">Location data: GeoNames</a>
                    @else
                    <select
                        id="hotel-destination"
                        name="destination"
                        required
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-[#B7731E]"
                    >
                        @foreach ($destinations as $key => $destination)
                            <option
                                value="{{ $key }}"
                                data-latitude="{{ $destination['latitude'] }}"
                                data-longitude="{{ $destination['longitude'] }}"
                                @selected($selectedDestination === $key)
                            >
                                {{ $destination['label'] }}
                            </option>
                        @endforeach
                    </select>
                    @endif
                </div>

                {{-- Check In --}}
                <label class="block">
                    <span class="mb-2 block text-sm font-semibold text-[#02143C]">
                        Check In
                    </span>

                    <input
                        type="date"
                        name="checkin"
                        value="{{ request('checkin', '') }}"
                        min="{{ now()->toDateString() }}"
                        required
                        class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#B7731E]"
                    >
                </label>

                {{-- Check Out --}}
                <label class="block">
                    <span class="mb-2 block text-sm font-semibold text-[#02143C]">
                        Check Out
                    </span>

                    <input
                        type="date"
                        name="checkout"
                        value="{{ request('checkout', '') }}"
                        min="{{ now()->addDay()->toDateString() }}"
                        required
                        class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-[#B7731E]"
                    >
                </label>

                {{-- Residency --}}
                <label class="block">
                    <span class="mb-2 block text-sm font-semibold text-[#02143C]">
                        Residency
                    </span>

                    <select
                        name="residency"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-[#B7731E]"
                    >
                        <option value="eg" @selected($selectedResidency === 'eg')>
                            Egypt
                        </option>
                        <option value="sa" @selected($selectedResidency === 'sa')>
                            Saudi Arabia
                        </option>
                        <option value="ae" @selected($selectedResidency === 'ae')>
                            United Arab Emirates
                        </option>
                        <option value="gb" @selected($selectedResidency === 'gb')>
                            United Kingdom
                        </option>
                        <option value="us" @selected($selectedResidency === 'us')>
                            United States
                        </option>
                    </select>
                </label>

                {{-- Rooms & Guests --}}
                <label class="block">
                    <span class="mb-2 block text-sm font-semibold text-[#02143C]">
                        Rooms & Guests
                    </span>

                    <select
                        name="occupancy"
                        id="hotel-occupancy"
                        class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-[#B7731E]"
                    >
                        <option value="1-2" @selected($selectedOccupancy === '1-2')>
                            1 Room · 2 Guests
                        </option>
                        <option value="2-4" @selected($selectedOccupancy === '2-4')>
                            2 Rooms · 4 Guests
                        </option>
                        <option value="3-6" @selected($selectedOccupancy === '3-6')>
                            3 Rooms · 6 Guests
                        </option>
                    </select>
                </label>

            </div>

            {{-- Search Button --}}
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">

                <p class="text-xs text-slate-400">
                    Prices and availability are subject to supplier confirmation.
                </p>

                <button
                    id="hotel-search-submit"
                    type="submit"
                    class="rounded-xl bg-[#02143C] px-8 py-3 text-sm font-semibold text-white transition hover:bg-[#B7731E] disabled:cursor-wait disabled:opacity-60"
                >
                    Search Hotels
                </button>

            </div>

        </form>

    </section>

    {{-- Filters and Results --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">

        {{-- Filters Sidebar --}}
        <aside class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 lg:col-span-3">

            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-[#02143C]">
                    Filters
                </h2>

                <span class="text-xs text-slate-400">
                    Content, Board & Packaging
                </span>
            </div>

            @if ($isAdminHotelSearch && $searchPerformed)
                <form id="hotel-filters-form" method="GET" action="{{ $searchAction }}" class="space-y-5">
                    @foreach ($filterBaseParams as $paramName => $paramValue)
                        <input type="hidden" name="{{ $paramName }}" value="{{ $paramValue }}">
                    @endforeach
            @endif

            <hr class="border-slate-100">

            {{-- Hotel Name and Area: supplier content, all candidates checked when selected --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">Hotel Name</h3>
                <input type="text" name="hotel_name" value="{{ request('hotel_name', '') }}"
                    placeholder="Search hotel name" maxlength="120"
                    @disabled(! $isAdminHotelSearch || ! $searchPerformed)
                    class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
            </div>
            <hr class="border-slate-100">
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">Area / Location</h3>
                <input type="text" name="area" value="{{ request('area', '') }}"
                    placeholder="e.g. Downtown" maxlength="120"
                    @disabled(! $isAdminHotelSearch || ! $searchPerformed)
                    class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
                <p class="mt-2 text-xs text-slate-400">Matches supplier hotel address.</p>
            </div>
            <hr class="border-slate-100">

            {{-- Top Product --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">
                    Top Product
                </h3>

                <label class="flex items-center gap-3 text-sm text-slate-400">
                    <input type="checkbox" disabled>
                    Luxury Collection
                </label>
            </div>

            <hr class="border-slate-100">

            {{-- Board: filter all supplier rates, not only displayed room previews --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">Board</h3>
                <div class="space-y-3">
                    @foreach ([
                        'nomeal' => 'Room Only',
                        'breakfast' => 'Bed & Breakfast',
                        'half-board' => 'Half Board',
                        'full-board' => 'Full Board',
                        'all-inclusive' => 'All Inclusive',
                        'ultra-all-inclusive' => 'Ultra All Inclusive',
                    ] as $boardCode => $boardLabel)
                        <label class="flex items-center gap-3 text-sm text-slate-600">
                            <input type="checkbox" name="board[]" value="{{ $boardCode }}"
                                @checked(in_array($boardCode, $selectedBoards, true))
                                @disabled(! $isAdminHotelSearch || ! $searchPerformed)
                                class="rounded border-slate-300 text-[#02143C]">
                            {{ $boardLabel }}
                        </label>
                    @endforeach
                </div>
            </div>

            <hr class="border-slate-100">

            {{-- Hotel star classification (not guest review score) --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">Star Category</h3>
                <div class="flex flex-wrap gap-2">
                    @foreach ([1, 2, 3, 4, 5] as $star)
                        <label class="flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs text-[#02143C]">
                            <input type="checkbox" name="stars[]" value="{{ $star }}"
                                @checked(in_array((string) $star, array_map('strval', $selectedStars), true))
                                @disabled(! $isAdminHotelSearch || ! $searchPerformed)>
                            {{ $star }} ★
                        </label>
                    @endforeach
                </div>
            </div>
            <hr class="border-slate-100">

            {{-- Customer Review --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">
                    Customer Review
                </h3>

                <div class="space-y-3">
                    @foreach ([
                        'Very Good 4+',
                        'Good 3.5+',
                        'Nice 3+',
                    ] as $review)

                        <label class="flex items-center gap-3 text-sm text-slate-400">
                            <input type="checkbox" disabled>
                            {{ $review }}
                        </label>
                    @endforeach
                </div>
            </div>

            <hr class="border-slate-100">

            {{-- Establishment Profile --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">
                    Establishment Profile
                </h3>

                <div class="space-y-3">
                    @foreach ([
                        'Business Hotels',
                        'Luxury Collection',
                    ] as $profile)

                        <label class="flex items-center gap-3 text-sm text-slate-400">
                            <input type="checkbox" disabled>
                            {{ $profile }}
                        </label>
                    @endforeach
                </div>
            </div>

            <hr class="border-slate-100">

            {{-- Hotel amenities from supplier hotel content, not room amenities --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">Amenities</h3>
                <div class="space-y-3">
                    @foreach ([
                        'non_smoking' => 'Non-Smoking Rooms',
                        'room_service' => 'Room Service',
                        'air_conditioning' => 'Air Conditioning',
                        'bathroom' => 'Bathroom',
                        'gym' => 'Gym',
                        'heating' => 'Heating',
                    ] as $amenityKey => $amenityLabel)
                        <label class="flex items-center gap-3 text-sm text-slate-600">
                            <input type="checkbox" name="amenities[]" value="{{ $amenityKey }}"
                                @checked(in_array($amenityKey, $selectedAmenities, true))
                                @disabled(! $isAdminHotelSearch || ! $searchPerformed)
                                class="rounded border-slate-300 text-[#02143C]">
                            {{ $amenityLabel }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-slate-400">Multiple selections require all selected amenities.</p>
            </div>
            <hr class="border-slate-100">

            {{-- Price --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">
                    Price (USD)
                </h3>

                <div class="grid grid-cols-2 gap-3">
                    <input
                        type="number"
                        min="0"
                        placeholder="Min"
                        disabled
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm"
                    >
                    <input
                        type="number"
                        min="0"
                        placeholder="Max"
                        disabled
                        class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm"
                    >
                </div>
            </div>

            <hr class="border-slate-100">

            {{-- Packaging --}}
            <div>
                <h3 class="mb-3 text-sm font-bold text-[#02143C]">Product Packaging</h3>
                <div class="space-y-3">
                    @foreach (['all' => 'All', 'with_package' => 'With Package', 'without_package' => 'Without Package'] as $packageValue => $packageLabel)
                        <label class="flex items-center gap-3 text-sm text-slate-600">
                            <input type="radio" name="package_type" value="{{ $packageValue }}"
                                @checked($selectedPackage === $packageValue)
                                @disabled(! $isAdminHotelSearch || ! $searchPerformed)
                                class="border-slate-300 text-[#02143C]">
                            {{ $packageLabel }}
                        </label>
                    @endforeach
                </div>
            </div>

            <hr class="border-slate-100">
            <div>
                <label for="hotel-sort" class="mb-2 block text-sm font-bold text-[#02143C]">Sort By</label>
                <select id="hotel-sort" name="sort"
                    @disabled(! $isAdminHotelSearch || ! $searchPerformed)
                    class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-[#02143C]">
                    <option value="recommended" @selected($selectedSort === 'recommended')>Recommended</option>
                    <option value="stars_desc" @selected($selectedSort === 'stars_desc')>Star Rating: High to Low</option>
                    <option value="name_asc" @selected($selectedSort === 'name_asc')>Hotel Name: A to Z</option>
                </select>
            </div>

            @if ($isAdminHotelSearch && $searchPerformed)
                <button type="submit" class="w-full rounded-xl bg-[#02143C] px-4 py-3 text-sm font-semibold text-white hover:bg-[#B7731E]">
                    Apply Filters
                </button>
                <a href="{{ $resetFilterUrl }}" class="block w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-center text-sm font-semibold text-[#02143C]">
                    Reset Filters
                </a>
                </form>
            @else
                <button type="button" disabled class="w-full rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-400">
                    Reset Filters
                </button>
            @endif

        </aside>

        {{-- Results Section --}}
        <section class="space-y-5 lg:col-span-9">

            {{-- Results Header --}}
            <div class="flex flex-wrap items-center justify-between gap-4">

                <div>
                    <h2 class="text-xl font-bold text-[#02143C]">
                        Available Hotels
                    </h2>

                    <p class="mt-1 text-sm text-slate-500">
                        @if ($searchPerformed)
                            {{ $filteredTotal }} of {{ $total }} hotel results
                            @if ($contentUnavailable > 0 && (request()->filled('hotel_name') || request()->filled('area') || request()->has('stars') || request()->has('amenities') || request('sort', 'recommended') !== 'recommended'))
                                <span class="block mt-1 text-amber-700">{{ $contentUnavailable }} hotels could not be checked against content-based filters; results may be incomplete.</span>
                            @endif
                        @else
                            Enter your search details to find available hotels.
                        @endif
                    </p>
                </div>

                {{-- Sort via filter form so the search criteria are preserved --}}
                @if ($isAdminHotelSearch && $searchPerformed)
                    <div class="text-xs text-slate-500">Sort options are in the Filters panel.</div>
                @else
                    <span class="text-xs text-slate-400">Recommended order</span>
                @endif

            </div>

            {{-- Hotel Cards --}}
            @forelse ($hotels as $hotel)
                @php
                    $hotelName = $hotel['name'] ?? ($hotel['id'] ?? 'Hotel information pending');
                    $hotelLocation = $hotel['location'] ?? null;
                    $hotelImage = $hotel['image'] ?? null;
                    $hotelStars = isset($hotel['stars']) && is_numeric($hotel['stars'])
                        ? max(0, min(5, (int) $hotel['stars']))
                        : null;
                    $hotelAmenities = array_slice($hotel['amenities'] ?? [], 0, 5);
                    $roomPreviews = is_array($hotel['room_previews'] ?? null)
                        ? array_slice($hotel['room_previews'], 0, 3)
                        : [];
                @endphp

                <article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition-shadow hover:shadow-md">
                    <div class="flex flex-wrap gap-5 p-5" style="display: flex; flex-wrap: wrap; align-items: flex-start; gap: 20px;">
                        {{-- One hotel image only: fixed dimensions independent of generated Tailwind CSS --}}
                        <div class="relative shrink-0 overflow-hidden rounded-xl bg-slate-100" style="width: 240px; height: 190px; max-width: 100%; flex: 0 0 240px;">
                            @if (is_string($hotelImage) && $hotelImage !== '')
                                <img
                                    src="{{ $hotelImage }}"
                                    alt="{{ $hotelName }}"
                                    loading="lazy"
                                    class="h-full w-full object-cover"
                                    style="display: block; width: 100%; height: 100%; object-fit: cover;"
                                >
                            @else
                                <div class="flex h-full w-full items-center justify-center text-center text-sm font-medium text-slate-400" style="display: flex; width: 100%; height: 100%; align-items: center; justify-content: center;">
                                    Hotel image unavailable
                                </div>
                            @endif
                        </div>

                        {{-- Hotel details --}}
                        <div class="min-w-0 flex-1" style="flex: 1 1 260px; min-width: 0;">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <h3 class="break-words text-lg font-bold leading-snug text-[#02143C]">
                                        {{ $hotelName }}
                                    </h3>
                                    <p class="mt-2 text-sm text-slate-500">
                                        {{ $hotelLocation ?: 'Location details pending' }}
                                    </p>
                                </div>

                                @if ($hotelStars !== null && $hotelStars > 0)
                                    <div class="shrink-0 rounded-lg bg-amber-50 px-3 py-2" aria-label="{{ $hotelStars }} star hotel classification">
                                        <span class="text-sm tracking-wide text-amber-500" aria-hidden="true">{{ str_repeat('★', $hotelStars) }}</span>
                                        <span class="ml-1 text-xs font-semibold text-amber-800">{{ $hotelStars }}-star</span>
                                    </div>
                                @endif
                            </div>

                            @if (count($hotelAmenities) > 0)
                                <div class="mt-5 flex flex-wrap gap-2">
                                    @foreach ($hotelAmenities as $amenity)
                                        <span class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                            {{ $amenity }}
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <p class="mt-4 text-xs text-slate-400">Hotel facilities pending supplier content.</p>
                            @endif
                        </div>
                    </div>

                    {{-- Room previews: display only safe, non-price fields --}}
                    <div class="border-t border-slate-100 bg-slate-50/50 px-5 py-4">
                        <div class="min-w-0 flex-1 space-y-3">
                            @if (count($roomPreviews) > 0)
                                <p class="text-sm font-semibold text-[#02143C]">Available room options</p>
                                @foreach ($roomPreviews as $roomPreview)
                                    @php
                                        $mealCode = strtolower((string) ($roomPreview['meal_name'] ?? ''));
                                        $mealLabel = match ($mealCode) {
                                            'nomeal' => 'Room Only',
                                            'breakfast' => 'Breakfast Included',
                                            'half-board' => 'Half Board',
                                            'full-board' => 'Full Board',
                                            'all-inclusive' => 'All Inclusive',
                                            default => $roomPreview['meal_name'] ?: 'Meal details pending',
                                        };
                                    @endphp
                                    <div class="rounded-lg border border-slate-200 bg-white px-4 py-3">
                                        <p class="break-words text-sm font-semibold text-[#02143C]">
                                            {{ $roomPreview['room_name'] ?: 'Room name pending' }}
                                        </p>
                                        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
                                            <span>{{ $mealLabel }}</span>
                                            @if (!empty($roomPreview['bedding_type']))
                                                <span>{{ $roomPreview['bedding_type'] }}</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @else
                                <p class="text-sm font-semibold text-[#02143C]">Room details pending</p>
                                <p class="text-xs text-slate-500">Meal plan not supplied</p>
                            @endif
                            <p class="text-xs text-slate-500">
                                Room availability and selling prices will appear after rate validation.
                            </p>
                        </div>
                        <div class="mt-4 flex justify-end" style="display: flex; justify-content: flex-end; margin-top: 16px;">
                            @if ($isAdminHotelSearch && !empty($hotel['rooms_token']))
                                <a href="{{ route('admin.hotels.rooms', ['token' => $hotel['rooms_token']]) }}"
                                   class="rounded-xl bg-[#02143C] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#B7731E]">
                                    View Rooms
                                </a>
                            @else
                                <button type="button" disabled title="No room details available"
                                        class="cursor-not-allowed rounded-xl bg-slate-200 px-6 py-3 text-sm font-semibold text-slate-500">View Rooms</button>
                            @endif
                        </div>
                    </div>
                </article>

            @empty

                {{-- Empty State --}}
                <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center shadow-sm">

                    <div class="mb-4 text-4xl">🏨</div>

                    @if ($searchError)
                        <h3 class="text-lg font-bold text-[#02143C]">
                            Search unavailable
                        </h3>

                        <p class="mt-2 text-sm text-slate-500">
                            Please try again after checking the supplier connection.
                        </p>
                    @elseif ($searchPerformed)
                        <h3 class="text-lg font-bold text-[#02143C]">
                            No hotels found
                        </h3>

                        <p class="mt-2 text-sm text-slate-500">
                            No hotels match the selected filters or search criteria.
                            Try changing the destination or travel dates.
                        </p>
                    @else
                        <h3 class="text-lg font-bold text-[#02143C]">
                            Start your hotel search
                        </h3>

                        <p class="mt-2 text-sm text-slate-500">
                            Select a destination, travel dates and guests
                            to explore available hotels.
                        </p>
                    @endif

                </div>

            @endforelse

        </section>

    </div>

</div>

@if ($isAdminHotelSearch)
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('hotel-search-form');
            const destination = document.getElementById('hotel-destination');
            const query = document.getElementById('hotel-destination-query');
            const label = document.getElementById('hotel-destination-label');
            const status = document.getElementById('hotel-destination-status');
            const picker = document.getElementById('hotel-destination-picker');
            const toggle = document.getElementById('hotel-destination-toggle');
            const panel = document.getElementById('hotel-destination-panel');
            const options = document.getElementById('hotel-destination-options');
            const caption = document.getElementById('hotel-destination-caption');
            const initial = @json($initialDestinations);
            let timer, controller, revision = 0;
            function closePicker() {
                panel.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
                clearTimeout(timer);
                controller?.abort();
                ++revision;
            }
            function render(items) {
                options.replaceChildren();
                const seen = new Set();
                for (const item of items) {
                    if (!item.id || seen.has(item.id)) continue;
                    seen.add(item.id);
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = item.label;
                    button.className = 'w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-slate-100 focus:bg-slate-100';
                    button.style.display = 'block';
                    if (item.id === destination.value) button.style.background = '#f1f5f9';
                    button.addEventListener('click', () => {
                        destination.value = item.id;
                        label.value = item.label;
                        caption.textContent = item.label;
                        closePicker();
                        toggle.focus();
                    });
                    options.append(button);
                }
            }
            toggle.addEventListener('click', () => {
                if (!panel.hidden) { closePicker(); return; }
                panel.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
                query.value = '';
                render(initial);
                status.textContent = 'Search to find more destinations.';
                query.focus();
            });
            document.addEventListener('click', event => {
                if (!picker.contains(event.target)) closePicker();
            });
            picker.addEventListener('keydown', event => {
                if (event.key === 'Escape') { event.preventDefault(); closePicker(); toggle.focus(); }
                if (event.key === 'Enter' && event.target === query) event.preventDefault();
                if (event.key === 'ArrowDown' && event.target === query) {
                    event.preventDefault(); options.querySelector('button')?.focus();
                }
            });
            query.addEventListener('input', () => {
                clearTimeout(timer);
                controller?.abort();
                const current = ++revision;
                const q = query.value.trim();
                if (q.length < 2) {
                    render(initial);
                    status.textContent = 'Enter at least two characters.';
                    return;
                }
                render([]);
                status.textContent = 'Searching destinations...';
                timer = setTimeout(async () => {
                    controller = new AbortController();
                    try {
                        const url = new URL(@json(url('/admin/hotels/destinations')), window.location.origin);
                        url.search = new URLSearchParams({q, language: /[\u0600-\u06ff]/.test(q) ? 'ar' : 'en', limit: '10'});
                        const response = await fetch(url, {signal: controller.signal, headers: {Accept: 'application/json'}});
                        if (!response.ok) throw new Error('Request failed');
                        const result = await response.json();
                        if (result.success === false) throw new Error('Search unavailable');
                        if (current !== revision) return;
                        const rows = result.data ?? result.destinations ?? [];
                        if (!Array.isArray(rows)) throw new Error('Invalid response');
                        const items = rows.filter(row => typeof row.id === 'string' && row.name)
                            .map(row => ({id: row.id, label: [row.name, row.country].filter(Boolean).join(', ')}));
                        render(items);
                        status.textContent = items.length ? 'Choose a destination from the list.' : 'No matching destinations.';
                    } catch (error) {
                        if (error.name !== 'AbortError' && current === revision) {
                            status.textContent = 'Destination search unavailable. Please retry.';
                        }
                    }
                }, 300);
            });
            const occupancy = document.getElementById('hotel-occupancy');
            const adults = document.getElementById('hotel-adults');
            const submitButton = document.getElementById('hotel-search-submit');

            const occupancyAdults = {
                '1-2': 2,
                '2-4': 4,
                '3-6': 6
            };

            function updateOccupancy() {
                adults.value = occupancyAdults[occupancy.value] || 2;
            }

            occupancy.addEventListener('change', updateOccupancy);

            form.addEventListener('submit', function (event) {
                updateOccupancy();

                if (!destination.value) {
                    event.preventDefault();
                    toggle.focus();
                    return;
                }
                if (!form.checkValidity()) {
                    return;
                }

                submitButton.disabled = true;
                submitButton.textContent = 'Searching Hotels...';
            });
        });
    </script>
@endif
