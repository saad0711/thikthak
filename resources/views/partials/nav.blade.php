@php
    $navLink = fn (string $pattern) => request()->routeIs($pattern)
        ? 'font-semibold text-teal-700'
        : 'text-stone-600 hover:text-stone-900';
@endphp

<header class="border-b border-stone-200 bg-white">
    <nav class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-8 gap-y-3 px-4 py-3">
        <a href="{{ route('home') }}" class="text-xl font-semibold tracking-tight text-teal-700">ThikThak</a>

        <div class="flex flex-1 flex-wrap items-center gap-x-5 gap-y-1 text-sm">
            <a href="{{ route('catalog.search') }}" class="{{ $navLink('catalog.*') }}">Services</a>
            @if (! auth()->user()?->isProvider() && ! auth()->user()?->isAdmin())
                <a href="{{ route('providers.index') }}" class="{{ $navLink('providers.index') }}">Find providers</a>
            @endif

            @auth
                @if (auth()->user()->isCustomer())
                    <a href="{{ route('customer.dashboard') }}" class="{{ $navLink('customer.dashboard') }}">Dashboard</a>
                    <a href="{{ route('bookings.index') }}" class="{{ $navLink('bookings.*') }}">My bookings</a>
                    <a href="{{ route('requests.index') }}" class="{{ $navLink('requests.index') }}">My requests</a>
                    <a href="{{ route('requests.create') }}" class="{{ $navLink('requests.create') }}">Post a request</a>
                    <a href="{{ route('payments.index') }}" class="{{ $navLink('payments.*') }}">Payments</a>
                    <a href="{{ route('disputes.index') }}" class="{{ $navLink('disputes.*') }}">Disputes</a>
                @elseif (auth()->user()->isProvider())
                    <a href="{{ route('provider.dashboard') }}" class="{{ $navLink('provider.dashboard') }}">Dashboard</a>
                    <a href="{{ route('provider.jobs.index') }}" class="{{ $navLink('provider.jobs.*') }}">Job board</a>
                    <a href="{{ route('provider.quotations.index') }}" class="{{ $navLink('provider.quotations.*') }}">My quotes</a>
                    <a href="{{ route('provider.instant.index') }}" class="{{ $navLink('provider.instant.*') }}">Instant jobs
                        @if (($liveOffers = auth()->user()->providerProfile?->liveOfferCount() ?? 0) > 0)
                            <span class="ml-0.5 rounded-full bg-amber-500 px-1.5 py-0.5 text-xs font-semibold text-white">{{ $liveOffers }}</span>
                        @endif
                    </a>
                    <a href="{{ route('provider.bookings.index') }}" class="{{ $navLink('provider.bookings.*') }}">Bookings</a>
                    <a href="{{ route('provider.payments.index') }}" class="{{ $navLink('provider.payments.*') }}">Earnings</a>
                    <a href="{{ route('provider.schedule.week') }}" class="{{ $navLink('provider.schedule.*') }}">Schedule</a>
                    <a href="{{ route('provider.availability.edit') }}" class="{{ $navLink('provider.availability.*') }}">Availability</a>
                    <a href="{{ route('provider.days-off.index') }}" class="{{ $navLink('provider.days-off.*') }}">Days off</a>
                    <a href="{{ route('disputes.index') }}" class="{{ $navLink('disputes.*') }}">Disputes</a>
                @elseif (auth()->user()->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" class="{{ $navLink('admin.dashboard') }}">Dashboard</a>
                    <a href="{{ route('admin.categories.index') }}" class="{{ $navLink('admin.categories.*') }}">Categories</a>
                    <a href="{{ route('admin.services.index') }}" class="{{ $navLink('admin.services.*') }}">Services list</a>
                    <a href="{{ route('admin.verifications.index') }}" class="{{ $navLink('admin.verifications.*') }}">Verifications</a>
                    <a href="{{ route('admin.payments.index') }}" class="{{ $navLink('admin.payments.*') }}">Payments</a>
                    <a href="{{ route('admin.payout-requests.index') }}" class="{{ $navLink('admin.payout-requests.*') }}">Payout requests</a>
                    <a href="{{ route('admin.promos.index') }}" class="{{ $navLink('admin.promos.*') }}">Promo codes</a>
                    <a href="{{ route('admin.analytics') }}" class="{{ $navLink('admin.analytics') }}">Analytics</a>
                    <a href="{{ route('admin.users.index') }}" class="{{ $navLink('admin.users.*') }}">Users</a>
                    <a href="{{ route('admin.reviews.index') }}" class="{{ $navLink('admin.reviews.*') }}">Reviews</a>

                    <a href="{{ route('admin.matching.edit') }}" class="{{ $navLink('admin.matching.*') }}">Matching</a>
                    <a href="{{ route('admin.disputes.index') }}" class="{{ $navLink('admin.disputes.*') }}">Disputes</a>

                @endif
            <a href="{{ route('conversations.index') }}" class="{{ $navLink('conversations.*') }}">Messages</a>
            
            {{-- F11: Notification Center --}}
            <a href="{{ route('notifications.index') }}"
               class="{{ $navLink('notifications.*') }}">
                Notifications
                <span id="notification-unread-count"
                      data-notification-count
                      class="ml-1 rounded-full bg-red-600 px-2 py-0.5 text-xs text-white">
                    {{ auth()->user()->unreadAppNotifications()->count() }}
                </span>
            </a>
            
            <a href="{{ route('notification-preferences.edit') }}"
               class="{{ $navLink('notification-preferences.*') }}">
                Notification settings
            </a>                    

            @endauth
        </div>

        <div class="flex items-center gap-3 text-sm">
            @auth
                <a href="{{ route('account.edit') }}" class="flex items-center gap-2 {{ $navLink('account.*') }}">
                    @if (auth()->user()->avatarUrl())
                        <img src="{{ auth()->user()->avatarUrl() }}" alt="" class="size-8 rounded-full object-cover">
                    @else
                        <span class="flex size-8 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ auth()->user()->initials() }}</span>
                    @endif
                    <span class="hidden sm:inline">{{ auth()->user()->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="text-stone-600 hover:text-stone-900">Log out</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="{{ $navLink('login') }}">Log in</a>
                <a href="{{ route('register') }}" class="btn-primary">Sign up</a>
            @endauth
        </div>
    </nav>
</header>
