@php
// the menu (key => text and link)
$menu_items = array(
    "dashboard"     => array("Dashboard", route('dashboard')),
    "inventory"     => array("Inventory", route('inventory')),
    "sales"         => array("Sales", route('sales')),
    "alerts"        => array("Alerts & Reorder", route('alerts'))
);

$system_items = array();

// only the Owner / Admin sees these pages
if (is_admin()) {
    $menu_items = array(
        "dashboard"     => array("Dashboard", route('dashboard')),
        "inventory"     => array("Inventory", route('inventory')),
        "sales"         => array("Sales", route('sales')),
        "analytics"     => array("Analytics", route('analytics')),
        "alerts"        => array("Alerts & Reorder", route('alerts')),
        "reports"       => array("Reports", route('reports')),
        "suppliers"     => array("Suppliers", route('suppliers'))
    );

    $system_items = array(
        "users"  => array("User Management", route('users')),
        "backup" => array("Backup & Security", route('backup')),
        "settings" => array("Settings", route('settings'))
    );
}

// icon for each menu item (simple line icons, they take the text color)
$nav_icons = array(
    "dashboard" => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    "inventory" => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
    "sales"     => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a1 1 0 0 0 1 .8h8.6a1 1 0 0 0 1-.8L20 7H6"/>',
    "analytics" => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
    "alerts"    => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
    "reports"   => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6"/><path d="M8 13h8"/><path d="M8 17h5"/>',
    "suppliers" => '<path d="M1 6h13v10H1z"/><path d="M14 9h4l3 3v4h-7"/><circle cx="6" cy="18" r="1.8"/><circle cx="17" cy="18" r="1.8"/>',
    "users"     => '<path d="M17 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
    "backup"    => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    "settings"  => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'
);
@endphp
<div class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <img src="{{ asset('img/medistock-icon.svg') }}" class="logo-circle" alt="MediStock logo">
        <span class="logo-text">MediStock</span>
    </div>

    <p class="sidebar-label sidebar-label-first">MENU</p>
    @foreach ($menu_items as $key => $item)
        <a href="{{ $item[1] }}" class="nav-item {{ $current_page == $key ? 'active' : '' }}">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $nav_icons[$key] ?? '<circle cx="12" cy="12" r="3"/>' !!}</svg>{{ $item[0] }}
        </a>
    @endforeach

    @if (count($system_items) > 0)
        <p class="sidebar-label sidebar-label-system">SYSTEM</p>
        @foreach ($system_items as $key => $item)
            <a href="{{ $item[1] }}" class="nav-item {{ $current_page == $key ? 'active' : '' }}">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $nav_icons[$key] ?? '<circle cx="12" cy="12" r="3"/>' !!}</svg>{{ $item[0] }}
            </a>
        @endforeach
    @endif
</div>
