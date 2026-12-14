<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50 text-slate-900" data-admin-ui="v2">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} — Fill Bill Admin</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style nonce="{{ $csp_nonce ?? '' }}">
        html[data-admin-ui="v2"] { --dashboard-chart-success: #0F766E; --dashboard-chart-failed: #DC2626; --dashboard-chart-grid: #E2E8F0; --dashboard-chart-ticks: #64748B; }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { scroll-behavior: auto !important; animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; } }
    </style>
</head>
<body class="min-h-full bg-slate-50 font-sans antialiased" x-data="{ sidebarOpen: false }">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:text-teal-800">Lewati ke konten</a>
    <div class="min-h-screen lg:flex">
        <div x-show="sidebarOpen" x-cloak class="fixed inset-0 z-40 bg-slate-950/40 lg:hidden" @click="sidebarOpen = false"></div>
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
            <div class="flex h-16 shrink-0 items-center gap-3 border-b border-slate-200 px-5">
                <div class="grid h-9 w-9 place-items-center rounded-xl bg-teal-700 text-sm font-bold text-white">F</div>
                <div><p class="font-semibold tracking-tight text-slate-900">Fill Bill</p><p class="text-xs text-slate-500">Admin Console</p></div>
                <button type="button" class="ml-auto rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Tutup navigasi" @click="sidebarOpen = false">×</button>
            </div>
            <nav id="admin-navigation-v2" aria-label="Navigasi admin" class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 py-4">
                <p class="px-3 pb-2 text-xs font-semibold text-slate-500">OPERASIONAL</p>
                <a href="{{ route('admin.dashboard', ['ui' => 'v2']) }}" aria-current="page" class="flex min-h-11 items-center gap-3 rounded-xl bg-teal-50 px-3 text-sm font-semibold text-teal-800"><span aria-hidden="true">▦</span>Ringkasan</a>
                <a href="{{ route('admin.transactions.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">↔</span>Transaksi</a>
                <a href="{{ route('admin.users.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">◎</span>Pengguna & Agen</a>
                <a href="{{ route('admin.products.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">▤</span>Produk & Harga</a>
                <a href="{{ route('admin.providers.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">⌁</span>Supplier</a>
                @can('manage-partners')
                    <a href="{{ route('admin.partners.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">⇄</span>Mitra B2B</a>
                @endcan
                @if(auth('admin')->check() && (auth('admin')->user()->isSuperAdmin() || auth('admin')->user()->isFinance()))
                    <p class="px-3 pb-2 pt-5 text-xs font-semibold text-slate-500">KEUANGAN</p>
                    <a href="{{ route('admin.finance.topups.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">＋</span>Approval Top-Up</a>
                    <a href="{{ route('admin.finance.topup-destination.edit') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900">Rekening Tujuan Top-Up</a>
                    <a href="{{ route('admin.finance.ledger.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">≡</span>Ledger & Mutasi</a>
                    <a href="{{ route('admin.finance.reconciliation.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">⟳</span>Rekonsiliasi</a>
                @endif
                <p class="px-3 pb-2 pt-5 text-xs font-semibold text-slate-500">SISTEM</p>
                <a href="{{ route('admin.traffic.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">⌘</span>API Traffic</a>
                <a href="{{ route('admin.audit_logs.index') }}" class="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"><span aria-hidden="true">≣</span>Audit Trail</a>
            </nav>
            <div class="shrink-0 border-t border-slate-200 p-3">
                <a href="{{ route('admin.profile') }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-100"><span class="grid h-9 w-9 place-items-center rounded-full bg-teal-100 font-semibold text-teal-800">{{ mb_substr(auth('admin')->user()->name ?? 'A', 0, 1) }}</span><span class="min-w-0 flex-1 truncate">{{ auth('admin')->user()->name ?? 'Admin' }}</span><span aria-hidden="true">⚙</span></a>
                <form method="POST" action="{{ route('admin.logout') }}" class="px-3 pt-2">@csrf<button type="submit" class="text-xs font-medium text-slate-500 hover:text-rose-700">Keluar</button></form>
            </div>
        </aside>
        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <button type="button" aria-label="Buka navigasi" aria-controls="admin-navigation-v2" :aria-expanded="sidebarOpen" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="sidebarOpen = true"><span aria-hidden="true">☰</span></button>
                    <p class="text-sm text-slate-500">Fill Bill <span class="px-1 text-slate-300">/</span><span class="font-medium text-slate-800">Ringkasan</span></p>
                </div>
                <div class="flex items-center gap-3"><span class="hidden text-sm font-medium text-slate-700 sm:inline">{{ auth('admin')->user()->name ?? 'Admin' }}</span><span class="rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-600">{{ auth('admin')->user()->role?->label() ?? 'Admin' }}</span></div>
            </header>
            <main id="main-content" class="mx-auto w-full max-w-[1600px] p-4 sm:p-6 lg:p-8">
                @if(session('success'))<div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>@endif
                @if(session('error'))<div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">{{ session('error') }}</div>@endif
                {{ $slot ?? '' }}
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>

