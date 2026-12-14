<!DOCTYPE html>
<html lang="id" class="h-full bg-surface text-on-surface" data-admin-ui="v2">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard Admin' }} — Fill Bill</title>
    <link rel="icon" type="image/png" sizes="192x192" href="/images/01_launcher_icons/circle_transparent_png/fbill-circle-192x192.png?v=3">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/02_browser_favicons/apple-touch-icon-180x180.png">
    <script nonce="{{ $csp_nonce ?? '' }}">
        (function () {
            try {
                if (localStorage.getItem('fillbill_admin_v2_theme') === 'dark') {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=block" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-surface text-on-surface font-body antialiased"
      x-data="{
          sidebarOpen: false,
          isDark: document.documentElement.classList.contains('dark'),
          toggleTheme() {
              this.isDark = !this.isDark;
              document.documentElement.classList.toggle('dark', this.isDark);
              try { localStorage.setItem('fillbill_admin_v2_theme', this.isDark ? 'dark' : 'light'); } catch (e) {}
          }
      }">

    {{-- Top Slim Progress Bar for Instant Seamless Navigation --}}
    <div id="seamless-progress-bar" class="fixed top-0 left-0 h-0.5 bg-primary z-[99999] transition-all duration-200 pointer-events-none opacity-0 w-0"></div>

    <div class="min-h-screen w-full bg-surface flex">
        {{-- Mobile Sidebar Backdrop --}}
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-40 bg-slate-950/40 lg:hidden"></div>

        {{-- Persistent Stitch Sidebar --}}
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
               class="fixed inset-y-0 left-0 z-50 w-64 shrink-0 min-h-screen bg-surface-card border-r border-outline-variant flex flex-col justify-between p-gutter-lg transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
            <div class="flex flex-col gap-gutter-xl min-h-0">
                {{-- Brand --}}
                <div class="flex items-center justify-between gap-gutter-md px-gutter-sm py-gutter-xs">
                    <div class="flex items-center gap-gutter-md">
                        <img src="/images/01_launcher_icons/squircle_transparent_png/fbill-squircle-192x192.png" alt="Logo Fill Bill" class="w-9 h-9 rounded-md object-cover shrink-0">
                        <div class="flex items-center gap-gutter-sm">
                            <span class="font-headline text-headline-md text-on-surface">Fill Bill</span>
                            <span class="px-gutter-sm py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">
                                Admin
                            </span>
                        </div>
                    </div>
                    <button type="button" @click="sidebarOpen = false" class="lg:hidden w-8 h-8 rounded-md text-on-surface-variant hover:bg-surface-container flex items-center justify-center" aria-label="Tutup menu">
                        <span class="material-symbols-outlined text-title-md">close</span>
                    </button>
                </div>

                @php
                    $navItems = [
                        ['route' => 'admin.v2.dashboard', 'match' => 'admin.v2.dashboard', 'icon' => 'dashboard', 'label' => 'Ringkasan'],
                        ['route' => 'admin.v2.transactions.index', 'match' => 'admin.v2.transactions.*', 'icon' => 'receipt_long', 'label' => 'Transaksi'],
                        ['route' => 'admin.v2.finance.topups.index', 'match' => 'admin.v2.finance.*', 'activePrefix' => '/admin/v2/finance', 'icon' => 'account_balance', 'label' => 'Keuangan', 'financeOnly' => true],
                        ['route' => 'admin.v2.users.index', 'match' => 'admin.v2.users.*', 'icon' => 'group', 'label' => 'Pengguna & Agen'],
                        ['route' => 'admin.v2.products.index', 'match' => 'admin.v2.products.*', 'icon' => 'inventory_2', 'label' => 'Produk & Harga'],
                        ['route' => 'admin.v2.promo.index', 'match' => 'admin.v2.promo.*', 'icon' => 'local_offer', 'label' => 'Promo & Cashback'],
                        ['route' => 'admin.v2.providers.index', 'match' => 'admin.v2.providers.*', 'icon' => 'hub', 'label' => 'Supplier'],
                        ['route' => 'admin.v2.response_codes.index', 'match' => 'admin.v2.response_codes.*', 'icon' => 'code', 'label' => 'Response Code'],
                        ['route' => 'admin.v2.traffic.index', 'match' => 'admin.v2.traffic.*', 'icon' => 'monitoring', 'label' => 'Monitoring'],
                        ['route' => 'admin.v2.audit_logs.index', 'match' => 'admin.v2.audit_logs.*', 'icon' => 'history', 'label' => 'Audit Trail Log'],
                        ['route' => 'admin.v2.api_controls.index', 'match' => 'admin.v2.api_controls.*', 'icon' => 'toggle_on', 'label' => 'Kontrol API', 'apiControlsOnly' => true],
                        ['route' => 'admin.v2.profile', 'match' => 'admin.v2.profile*', 'icon' => 'settings', 'label' => 'Pengaturan'],
                    ];
                    $adminUser = auth('admin')->user();
                    $canFinance = $adminUser && ($adminUser->isSuperAdmin() || $adminUser->isFinance());
                    $initials = collect(explode(' ', trim($adminUser->name ?? 'Admin')))->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->take(2)->implode('');
                @endphp

                {{-- Primary Navigation (10 Stitch Items) --}}
                <nav id="admin-v2-nav" aria-label="Menu Admin" class="flex flex-col gap-gutter-xs overflow-y-auto pr-1">
                    @foreach($navItems as $item)
                        @if(!empty($item['financeOnly']) && !$canFinance)
                            @continue
                        @endif
                        @if(!empty($item['apiControlsOnly']) && !$adminUser?->isSuperAdmin())
                            @continue
                        @endif
                        @php $isActive = request()->routeIs($item['match']); @endphp
                        <a href="{{ route($item['route']) }}"
                           data-v2-nav-link data-v2-nav-prefix="{{ $item['activePrefix'] ?? '' }}"
                           class="min-h-12 px-gutter-md py-gutter-sm rounded-md flex items-center gap-gutter-md font-label text-label-md transition-colors duration-100 {{ $isActive ? 'bg-primary-container text-on-primary-container font-semibold' : 'text-on-surface-variant hover:bg-surface-container hover:text-on-surface' }}">
                            <span class="material-symbols-outlined text-title-md" style="{{ $isActive ? "font-variation-settings: 'FILL' 1;" : '' }}">{{ $item['icon'] }}</span>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>

            {{-- Admin Profile Footer --}}
            <div class="pt-gutter-lg border-t border-outline-variant flex items-center justify-between gap-gutter-sm shrink-0">
                <a href="{{ route('admin.v2.profile') }}" class="flex items-center gap-gutter-sm min-w-0">
                    <div class="w-9 h-9 rounded-full bg-primary text-on-primary flex items-center justify-center font-label text-label-md shrink-0">
                        {{ $initials ?: 'AD' }}
                    </div>
                    <div class="flex flex-col min-w-0">
                        <span class="font-label text-label-md text-on-surface truncate">{{ $adminUser->name ?? 'Admin' }}</span>
                        <span class="font-label text-label-sm text-on-surface-variant truncate">{{ $adminUser?->role?->label() ?? 'Admin' }}</span>
                    </div>
                </a>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit" aria-label="Keluar akun admin" title="Keluar" class="w-10 h-10 rounded-md text-on-surface-variant hover:bg-surface-container hover:text-on-surface flex items-center justify-center shrink-0 transition-colors duration-100">
                        <span class="material-symbols-outlined text-title-md">logout</span>
                    </button>
                </form>
            </div>
        </aside>

        {{-- Main Workspace --}}
        <div class="flex-1 min-w-0 flex flex-col">
            {{-- Top Header --}}
            <header class="sticky top-0 z-30 bg-surface-card border-b border-outline-variant px-gutter-lg sm:px-gutter-xl py-gutter-lg flex items-center justify-between gap-gutter-lg">
                <div class="flex items-center gap-gutter-md min-w-0">
                    <button type="button" @click="sidebarOpen = true" class="lg:hidden w-10 h-10 rounded-md border border-outline-variant bg-surface-card hover:bg-surface-container flex items-center justify-center text-on-surface shrink-0" aria-label="Buka navigasi">
                        <span class="material-symbols-outlined text-title-md">menu</span>
                    </button>
                    <div class="flex flex-col gap-gutter-xs min-w-0">
                        <h1 id="v2-page-title" class="font-headline text-headline-lg text-on-surface truncate">
                            {{ $pageTitle ?? 'Ringkasan Operasional' }}
                        </h1>
                        <p id="v2-page-subtitle" class="font-label text-label-sm text-on-surface-variant truncate">
                            {{ $pageSubtitle ?? (now()->translatedFormat('l, d F Y').' • Pembaruan otomatis aktif') }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-gutter-md shrink-0">
                    <div class="relative hidden md:flex items-center">
                        <span class="material-symbols-outlined text-on-surface-variant text-title-md absolute left-gutter-md pointer-events-none">search</span>
                        <input id="global-search" type="search" placeholder="Cari ID referensi atau tujuan..."
                               @input="window.dispatchEvent(new CustomEvent('v2:global-search', { detail: $event.target.value }))"
                               class="w-72 min-h-10 pl-10 pr-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>

                    <button type="button" @click="toggleTheme()" aria-label="Ubah tema" title="Mode Terang / Gelap"
                            class="w-10 h-10 rounded-md border border-outline-variant bg-surface-card hover:bg-surface-container flex items-center justify-center text-on-surface transition-colors duration-100">
                        <span class="material-symbols-outlined text-title-md" x-text="isDark ? 'light_mode' : 'dark_mode'">dark_mode</span>
                    </button>

                    <a href="{{ route('admin.v2.transactions.index', ['status' => 'pending']) }}" aria-label="Notifikasi sistem" title="Lihat transaksi pending"
                       class="relative w-10 h-10 rounded-md border border-outline-variant bg-surface-card hover:bg-surface-container flex items-center justify-center text-on-surface transition-colors duration-100">
                        <span class="material-symbols-outlined text-title-md">notifications</span>
                        <span class="w-2 h-2 rounded-full bg-accent absolute top-2 right-2"></span>
                    </a>

                    <a href="{{ route('admin.dashboard') }}" data-no-seamless title="Kembali ke Tampilan V1"
                       class="hidden sm:inline-flex items-center px-gutter-md min-h-10 rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface-variant transition-colors duration-100">
                        V1
                    </a>
                </div>
            </header>

            {{-- Main Content (Swapped seamlessly without reloading sidebar) --}}
            <main id="main-content" class="p-gutter-lg sm:p-gutter-xl flex flex-col gap-gutter-xl flex-1">
                @if(session('success'))
                    <div role="status" class="rounded-md border border-success/30 bg-success-container px-gutter-lg py-gutter-md text-label-md text-on-success-container">
                        {{ session('success') }}
                    </div>
                @endif
                @if(session('error'))
                    <div role="alert" class="rounded-md border border-error/30 bg-error-container px-gutter-lg py-gutter-md text-label-md text-on-error-container">
                        {{ session('error') }}
                    </div>
                @endif

                {{ $slot ?? '' }}
                @yield('content')
            </main>
        </div>
    </div>

    {{-- Seamless Navigation & Pre-fetch Engine for V2 --}}
    <script nonce="{{ $csp_nonce ?? '' }}">
        (function () {
            const progressBar = document.getElementById('seamless-progress-bar');
            const prefetchCache = new Map();
            let hoverTimeout = null;
            let progressTimer = null;
            let activePrefetchController = null;
            let activePrefetchUrl = null;
            let activePrefetchPromise = null;
            let activeNavController = null;

            function startProgress() {
                if (!progressBar) return;
                progressBar.style.opacity = '1';
                progressBar.style.width = '25%';
                clearInterval(progressTimer);
                progressTimer = setInterval(() => {
                    const currentWidth = parseFloat(progressBar.style.width) || 25;
                    if (currentWidth < 85) {
                        progressBar.style.width = (currentWidth + Math.random() * 15) + '%';
                    }
                }, 150);
            }

            function endProgress() {
                if (!progressBar) return;
                clearInterval(progressTimer);
                progressBar.style.width = '100%';
                setTimeout(() => {
                    progressBar.style.opacity = '0';
                    setTimeout(() => { progressBar.style.width = '0%'; }, 200);
                }, 100);
            }

            function isV2InternalLink(a) {
                if (!a || !a.href) return false;
                if (a.target && a.target !== '_self') return false;
                if (a.hasAttribute('download') || a.hasAttribute('data-no-seamless')) return false;
                if ((a.getAttribute('href') || '').startsWith('#')) return false;
                if (a.closest('form')) return false;
                try {
                    const url = new URL(a.href, window.location.origin);
                    if (url.origin !== window.location.origin) return false;
                    return url.pathname.includes('/v2');
                } catch (e) {
                    return false;
                }
            }

            async function prefetch(rawUrl) {
                const url = new URL(rawUrl, window.location.origin).href;
                if (prefetchCache.has(url)) {
                    const item = prefetchCache.get(url);
                    if (Date.now() - item.time < 30000) return item.html;
                }
                if (activePrefetchUrl === url && activePrefetchPromise) {
                    return activePrefetchPromise;
                }
                if (activePrefetchController) activePrefetchController.abort();
                const controller = new AbortController();
                activePrefetchController = controller;
                activePrefetchUrl = url;
                activePrefetchPromise = (async () => {
                    try {
                        const res = await fetch(url, {
                            headers: { 'X-Seamless-Prefetch': '1', 'Accept': 'text/html' },
                            signal: controller.signal
                        });
                        if (res.ok && !res.redirected) {
                            const html = await res.text();
                            prefetchCache.set(url, { html, time: Date.now() });
                            return html;
                        }
                    } catch (e) {}
                    return null;
                })().finally(() => {
                    if (activePrefetchController === controller) {
                        activePrefetchController = null;
                        activePrefetchUrl = null;
                        activePrefetchPromise = null;
                    }
                });
                return activePrefetchPromise;
            }

            function updateActiveSidebarLink(targetUrl) {
                const targetPath = new URL(targetUrl, window.location.origin).pathname;
                document.querySelectorAll('[data-v2-nav-link]').forEach(link => {
                    const linkPath = new URL(link.href, window.location.origin).pathname;
                    const isExact = targetPath === linkPath;
                    const isChild = !linkPath.endsWith('/v2/dashboard') && targetPath.startsWith(linkPath + '/');
                    const activePrefix = link.dataset.v2NavPrefix || '';
                    const isGroupChild = activePrefix !== '' && (targetPath === activePrefix || targetPath.startsWith(activePrefix + '/'));
                    const active = isExact || isChild || isGroupChild;

                    link.classList.toggle('bg-primary-container', active);
                    link.classList.toggle('text-on-primary-container', active);
                    link.classList.toggle('font-semibold', active);
                    link.classList.toggle('text-on-surface-variant', !active);
                    link.classList.toggle('hover:bg-surface-container', !active);
                    link.classList.toggle('hover:text-on-surface', !active);

                    const icon = link.querySelector('.material-symbols-outlined');
                    if (icon) {
                        icon.style.fontVariationSettings = active ? "'FILL' 1" : '';
                    }
                });
            }

            async function navigateTo(targetUrl, updateHistory = true) {
                const url = new URL(targetUrl, window.location.origin).href;
                if (activeNavController) activeNavController.abort();
                activeNavController = new AbortController();

                window.dispatchEvent(new CustomEvent('seamless:before-swap'));
                startProgress();

                const currentMain = document.querySelector('main');
                if (currentMain) currentMain.style.opacity = '0.7';

                let html = null;
                if (prefetchCache.has(url)) {
                    const cached = prefetchCache.get(url);
                    if (Date.now() - cached.time < 30000) html = cached.html;
                }

                if (!html && activePrefetchUrl === url && activePrefetchPromise) {
                    html = await activePrefetchPromise;
                } else if (activePrefetchController && activePrefetchUrl !== url) {
                    activePrefetchController.abort();
                    activePrefetchController = null;
                    activePrefetchUrl = null;
                    activePrefetchPromise = null;
                }

                if (!html) {
                    try {
                        const res = await fetch(url, {
                            headers: { 'X-Seamless-Navigation': '1', 'Accept': 'text/html' },
                            signal: activeNavController.signal
                        });
                        if (!res.ok || (res.redirected && !res.url.includes('/v2'))) {
                            window.location.href = res.url || url;
                            return;
                        }
                        html = await res.text();
                        prefetchCache.set(url, { html, time: Date.now() });
                    } catch (e) {
                        if (e.name === 'AbortError') return;
                        window.location.href = url;
                        return;
                    }
                }

                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newMain = doc.querySelector('main');
                if (!newMain || !currentMain) {
                    window.location.href = url;
                    return;
                }

                if (window.Alpine) {
                    try { window.Alpine.destroyTree(currentMain); } catch (e) {}
                }

                currentMain.innerHTML = newMain.innerHTML;
                currentMain.style.opacity = '1';
                document.title = doc.title || document.title;

                const newHeaderTitle = doc.getElementById('v2-page-title');
                const curHeaderTitle = document.getElementById('v2-page-title');
                if (newHeaderTitle && curHeaderTitle) curHeaderTitle.textContent = newHeaderTitle.textContent;

                if (updateHistory) window.history.pushState({}, '', url);

                currentMain.querySelectorAll('script').forEach(oldScript => {
                    if (oldScript.src) {
                        const newScript = document.createElement('script');
                        newScript.src = oldScript.src;
                        oldScript.parentNode.replaceChild(newScript, oldScript);
                    } else {
                        const code = oldScript.textContent || oldScript.innerHTML;
                        if (code && code.trim()) {
                            try {
                                (0, eval)(code);
                            } catch (e) {
                                console.error('Error executing inline script:', e);
                            }
                        }
                    }
                });

                if (window.Alpine) {
                    try { window.Alpine.initTree(currentMain); } catch (e) {}
                    try {
                        const bodyData = window.Alpine.$data(document.body);
                        if (bodyData && typeof bodyData.sidebarOpen !== 'undefined') bodyData.sidebarOpen = false;
                    } catch (e) {}
                }

                updateActiveSidebarLink(url);
                window.scrollTo({ top: 0, behavior: 'instant' });
                endProgress();
                window.dispatchEvent(new CustomEvent('seamless:swapped', { detail: { url } }));
            }

            document.addEventListener('click', (e) => {
                if (e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                const a = e.target.closest('a');
                if (isV2InternalLink(a)) {
                    e.preventDefault();
                    navigateTo(a.href, true);
                }
            });

            document.addEventListener('mouseover', (e) => {
                const a = e.target.closest('a');
                if (!isV2InternalLink(a)) return;
                clearTimeout(hoverTimeout);
                hoverTimeout = setTimeout(() => prefetch(a.href), 300);
            });

            document.addEventListener('mouseout', (e) => {
                if (e.target.closest('a')) clearTimeout(hoverTimeout);
            });

            window.addEventListener('popstate', () => {
                if (window.location.pathname.includes('/v2')) {
                    navigateTo(window.location.href, false);
                }
            });

            window.Seamless = { navigateTo, prefetch };
        })();
    </script>
</body>
</html>
