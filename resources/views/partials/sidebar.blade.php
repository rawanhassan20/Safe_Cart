@php
    $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'explore' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5 5-2z"/>',
        'products' => '<path d="M3 8l9-4 9 4v8l-9 4-9-4V8z"/><path d="M3 8l9 4 9-4M12 12v8"/>',
        'transactions' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'disputes' => '<path d="M12 3l9 4v6c0 5-3.8 7.6-9 9-5.2-1.4-9-4-9-9V7l9-4z"/><path d="M12 8v5M12 16h.01"/>',
        'verification' => '<path d="M12 3l8 3v6c0 4.5-3.2 7.7-8 9-4.8-1.3-8-4.5-8-9V6l8-3z"/><path d="M9 12l2 2 4-4"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 014-4h4a4 4 0 014 4v2"/><path d="M17 8a3 3 0 010 6M17 14a4 4 0 014 4v2"/>',
        'notifications' => '<path d="M18 8a6 6 0 00-12 0c0 6-2 7-2 7h16s-2-1-2-7z"/><path d="M10 20a2 2 0 004 0"/>',
        'profile' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a6 6 0 016-6h4a6 6 0 016 6v2"/>',
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'guide' => '<circle cx="12" cy="12" r="9"/><path d="M10 9a2 2 0 013 1.7V12l-1 1M12 16h.01"/>',
        'about' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    ];

    if (auth()->check()) {
        $links = match (auth()->user()->role) {
            'buyer' => [
                ['label' => 'Dashboard', 'route' => 'buyer.dashboard', 'active' => 'buyer.dashboard', 'icon' => 'dashboard'],
                ['label' => 'Explore Products', 'route' => 'catalog.index', 'active' => 'catalog.index', 'icon' => 'explore'],
                ['label' => 'Create Transaction', 'route' => 'transactions.external.create', 'active' => 'transactions.external.*', 'icon' => 'products'],
                ['label' => 'Transactions', 'route' => 'transactions.index', 'active' => 'transactions.*', 'active_except' => 'transactions.external.*', 'icon' => 'transactions'],
                ['label' => 'Disputes', 'route' => 'disputes.index', 'active' => 'disputes.*', 'icon' => 'disputes'],
                ['label' => 'Notifications', 'route' => 'notifications.index', 'active' => 'notifications.*', 'icon' => 'notifications'],
                ['label' => 'Profile', 'route' => 'profile.show', 'active' => 'profile.*', 'icon' => 'profile'],
            ],
            'seller' => [
                ['label' => 'Dashboard', 'route' => 'seller.dashboard', 'active' => 'seller.dashboard', 'icon' => 'dashboard'],
                ['label' => 'Products', 'route' => 'products.index', 'active' => 'products.*', 'icon' => 'products'],
                ['label' => 'Transactions', 'route' => 'transactions.index', 'active' => 'transactions.*', 'icon' => 'transactions'],
                ['label' => 'Disputes', 'route' => 'disputes.index', 'active' => 'disputes.*', 'icon' => 'disputes'],
                ['label' => 'Seller Verification', 'route' => 'seller.verification', 'active' => 'seller.verification*', 'icon' => 'verification'],
                ['label' => 'Notifications', 'route' => 'notifications.index', 'active' => 'notifications.*', 'icon' => 'notifications'],
                ['label' => 'Profile', 'route' => 'profile.show', 'active' => 'profile.*', 'icon' => 'profile'],
            ],
            default => [
                ['label' => 'Admin Dashboard', 'route' => 'admin.dashboard', 'active' => 'admin.dashboard', 'icon' => 'dashboard'],
                ['label' => 'Users', 'route' => 'admin.users', 'active' => 'admin.users*', 'icon' => 'users'],
                ['label' => 'Seller Verification', 'route' => 'admin.verifications', 'active' => 'admin.verifications*', 'icon' => 'verification'],
                ['label' => 'Disputes', 'route' => 'disputes.index', 'active' => 'disputes.*', 'icon' => 'disputes'],
                ['label' => 'Notifications', 'route' => 'notifications.index', 'active' => 'notifications.*', 'icon' => 'notifications'],
                ['label' => 'Profile', 'route' => 'profile.show', 'active' => 'profile.*', 'icon' => 'profile'],
            ],
        };
    } else {
        $links = [
            ['label' => 'Home', 'route' => 'home', 'active' => 'home', 'icon' => 'home'],
            ['label' => 'How It Works', 'route' => 'howItWorks', 'active' => 'howItWorks', 'icon' => 'guide'],
            ['label' => 'Explore Products', 'route' => 'catalog.index', 'active' => 'catalog.index', 'icon' => 'explore'],
            ['label' => 'About', 'route' => 'about', 'active' => 'about', 'icon' => 'about'],
        ];
    }
@endphp

<div class="sc-sidebar-layer" id="scSidebarLayer">
    <div class="sc-sidebar-bridge" aria-hidden="true"></div>
    <button class="sc-menu-toggle" id="scMenuToggle" type="button" aria-label="Toggle menu"
            aria-controls="scSidebar" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>

    <aside class="sc-sidebar" id="scSidebar" aria-label="Main navigation">
        <div class="sc-sidebar-user">
            <span class="sc-sidebar-username">{{ auth()->check() ? auth()->user()->name : 'Welcome' }}</span>
        </div>

        <ul class="sc-sidebar-nav list-unstyled">
            @foreach ($links as $link)
                <li>
                    @php
                        $isActive = request()->routeIs($link['active'])
                            && (! isset($link['active_except']) || ! request()->routeIs($link['active_except']));
                    @endphp
                    <a class="sc-sidebar-link {{ $isActive ? 'active' : '' }}" href="{{ route($link['route']) }}">
                        <svg class="sc-sidebar-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            {!! $icons[$link['icon']] !!}
                        </svg>
                        <span>{{ $link['label'] }}</span>
                        @if ($link['route'] === 'notifications.index' && auth()->check() && auth()->user()->appNotifications()->where('is_read', false)->exists())
                            <span class="unread-dot"></span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>

        <div class="sc-sidebar-footer">
            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="sc-sidebar-logout" type="submit">Logout</button>
                </form>
            @else
                <a class="sc-sidebar-logout" href="{{ route('login') }}">Login</a>
            @endauth
        </div>
    </aside>
</div>
