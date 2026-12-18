<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#14365c">
    <title>@yield('title', 'INBIS POS') · INBIS POS</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset_v('css/app.css') }}">
    @stack('head')
</head>
<body>
@php
    $user = auth()->user();
    // Menu samping: [judul grup => [[label, ikon, route, pola aktif, badge?], ...]]
    $menu = [];
    $main = [];
    if (! $user->isCashier()) $main[] = ['Dashboard', 'speedometer2', 'dashboard', ['dashboard']];
    if (! $user->isManager()) $main[] = ['Kasir', 'cart3', 'pos.index', ['pos.*']];
    if ($user->isTenantCashier()) $main[] = ['Produk saya', 'box-seam', 'tenant-products.index', ['tenant-products.*']];
    $main[] = ['Transaksi', 'receipt', 'transactions.index', ['transactions.*', 'receipts.*']];
    $menu['Penjualan'] = $main;

    if ($user->isCashier()) {
        $menu['Laporan'] = [['Laporan kegiatan', 'bar-chart', 'reports.events.index', ['reports.events.*']]];
    } else {
        $menu['Laporan & keuangan'] = [
            ['Laporan', 'bar-chart', 'reports.index', ['reports.*']],
            ['Pembayaran tenant', 'cash-coin', 'payouts.index', ['payouts.*']],
        ];
    }

    if ($user->isAdmin()) {
        $pendingCount = \App\Models\ProductSubmission::pending()->count();
        $menu['Data kegiatan'] = [
            ['Kegiatan', 'calendar-event', 'admin.events.index', ['admin.events.*', 'admin.event-products.*']],
            ['Produk', 'box-seam', 'admin.products.index', ['admin.products.*']],
            ['Tenant / Dosen', 'person-badge', 'admin.tenants.index', ['admin.tenants.*']],
            ['Kepemilikan produk', 'diagram-3', 'admin.ownership.index', ['admin.ownership.*']],
            ['Validasi', 'patch-check', 'admin.submissions.index', ['admin.submissions.*'], $pendingCount],
        ];
        $menu['Pengaturan'] = [
            ['Kategori', 'tags', 'admin.categories.index', ['admin.categories.*']],
            ['Pengguna', 'people', 'admin.users.index', ['admin.users.*']],
        ];
    }
@endphp

{{-- Bilah atas hanya di layar kecil; di desktop menu tampil tetap di samping --}}
<header class="topbar navbar navbar-dark navbar-inbis sticky-top d-lg-none">
    <div class="container-fluid">
        <button class="btn btn-link text-white px-1 me-1" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Buka menu">
            <i class="bi bi-list fs-3"></i>
        </button>
        <a class="navbar-brand fw-bold me-auto" href="{{ route('home') }}">INBIS POS</a>
        <span class="text-white-50 small text-truncate" style="max-width: 45vw">{{ $user->name }}</span>
    </div>
</header>

<aside class="sidebar offcanvas-lg offcanvas-start" id="sidebar" tabindex="-1" aria-label="Menu utama">
    <div class="sidebar-brand">
        <a class="text-white text-decoration-none fw-bold fs-5" href="{{ route('home') }}"><i class="bi bi-shop me-2"></i>INBIS POS</a>
        <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Tutup menu"></button>
    </div>
    <nav class="sidebar-nav">
        @foreach ($menu as $group => $items)
            <div class="sidebar-heading">{{ $group }}</div>
            <ul class="nav flex-column">
                @foreach ($items as $item)
                    @php($active = request()->routeIs(...$item[3]))
                    <li class="nav-item">
                        <a class="nav-link {{ $active ? 'active' : '' }}" href="{{ route($item[2]) }}" @if ($active) aria-current="page" @endif>
                            <i class="bi bi-{{ $item[1] }}"></i><span>{{ $item[0] }}</span>
                            @if (! empty($item[4]))<span class="badge rounded-pill text-bg-warning ms-auto">{{ $item[4] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endforeach
    </nav>
    <div class="sidebar-user">
        <div class="d-flex align-items-center gap-2 mb-2">
            <i class="bi bi-person-circle fs-4"></i>
            <div class="lh-sm text-truncate">
                <div class="fw-semibold text-truncate">{{ $user->name }}</div>
                <div class="small opacity-75">{{ $user->roleLabel() }}@if ($user->isTenantCashier() && $user->tenant) · {{ $user->tenant->name }}@endif</div>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a class="btn btn-sm btn-outline-light flex-fill" href="{{ route('account.password') }}"><i class="bi bi-key me-1"></i>Sandi</a>
            <form method="post" action="{{ route('logout') }}" class="flex-fill">
                @csrf
                <button class="btn btn-sm btn-outline-light w-100"><i class="bi bi-box-arrow-right me-1"></i>Keluar</button>
            </form>
        </div>
    </div>
</aside>

<div class="app-main">
    <main class="container-xl py-3 py-md-4">
        @include('partials.flash')
        @yield('content')
    </main>
</div>

<script src="{{ asset('vendor/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
