<x-admin.layouts.app>
    <script nonce="{{ $csp_nonce ?? '' }}">
        window.productTableManager = function productTableManager() {
            return {
                showSyncModal: false,
                showFreezeModal: false,
                showBulkPriceModal: false,
                isFetching: false,
                tableError: '',
                searchTimer: null,
                abortController: null,

                submitFilter() {
                    const form = this.$refs.filterForm;
                    if (!form) return;
                    const params = new URLSearchParams(new FormData(form));
                    for (const [key, val] of [...params.entries()]) {
                        if (!val) params.delete(key);
                    }
                    const qs = params.toString();
                    const url = form.action + (qs ? '?' + qs : '');
                    this.fetchTable(url, true);
                },

                debouncedSearch() {
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => this.submitFilter(), 300);
                },

                resetFilter() {
                    if (this.$refs.filterForm) {
                        this.$refs.filterForm.reset();
                    }
                    window.dispatchEvent(new CustomEvent('v1:filters-reset'));
                    this.fetchTable('{{ route('admin.products.index') }}', true);
                },

                handleTableClick(e) {
                    const link = e.target.closest('[data-pagination-links] a');
                    if (link && link.href) {
                        e.preventDefault();
                        this.fetchTable(link.href, true);
                    }
                },

                async fetchTable(url, pushState = true) {
                    if (this.abortController) {
                        this.abortController.abort();
                    }
                    this.abortController = new AbortController();
                    this.isFetching = true;
                    this.tableError = '';

                    try {
                        const res = await fetch(url, {
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'text/html'
                            },
                            signal: this.abortController.signal
                        });
                        if (!res.ok) throw new Error('Gagal memuat daftar produk.');

                        const html = await res.text();
                        const container = this.$refs.tableContainer;
                        if (container) {
                            if (window.Alpine) {
                                try { window.Alpine.destroyTree(container); } catch (err) {}
                            }
                            container.innerHTML = html;
                            if (window.Alpine) {
                                try { window.Alpine.initTree(container); } catch (err) {}
                            }
                        }

                        if (pushState) {
                            window.history.pushState({}, '', url);
                        }
                    } catch (err) {
                        if (err.name !== 'AbortError') {
                            this.tableError = 'Gagal memuat data produk. Silakan coba lagi.';
                        }
                    } finally {
                        this.isFetching = false;
                    }
                }
            };
        };

        if (window.Alpine) {
            try { window.Alpine.data('productTableManager', window.productTableManager); } catch (e) {}
        }
    </script>

    <div class="space-y-6" x-data="{ ...productTableManager(), ...v1AsyncExport('{{ route('admin.exports.async', 'products') }}') }">
        {{-- Flash Alerts --}}
        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-sm flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ session('success') }}</span>
                </div>
                <button type="button" @click="$el.parentElement.remove()" class="text-emerald-400/70 hover:text-emerald-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        @endif

        @if(session('error'))
            <div class="p-4 rounded-2xl bg-rose-500/10 border border-rose-500/20 text-rose-400 text-sm flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
                <button type="button" @click="$el.parentElement.remove()" class="text-rose-400/70 hover:text-rose-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        @endif

        {{-- Header Bar --}}
        <div class="relative z-30 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-white">Katalog Produk & SKU</h1>
                <p class="mt-1 text-sm text-slate-400">Kelola master produk PPOB, harga modal provider, dan matriks tier harga pengguna.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                {{-- Dropdown Master Data --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button"
                            @click="open = !open"
                            :aria-expanded="open"
                            class="min-h-10 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700/80 text-slate-200 hover:text-white text-xs font-semibold transition-colors">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        <span>Master Data</span>
                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>

                    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                         class="absolute left-0 sm:left-auto sm:right-0 mt-2 w-52 rounded-xl bg-slate-900 border border-slate-700/80 shadow-2xl py-1.5 z-40">
                        <a href="{{ route('admin.categories.index') }}"
                           class="flex items-center gap-2.5 px-3.5 py-2 text-xs text-slate-200 hover:bg-slate-800 hover:text-white transition-colors">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                            <span>Kategori Produk</span>
                        </a>
                        <a href="{{ route('admin.operators.index') }}"
                           class="flex items-center gap-2.5 px-3.5 py-2 text-xs text-slate-200 hover:bg-slate-800 hover:text-white transition-colors">
                            <svg class="w-4 h-4 text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                            <span>Operator &amp; Prefix</span>
                        </a>
                    </div>
                </div>

                {{-- Dropdown Aksi Massal & Utilitas --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button"
                            @click="open = !open"
                            :aria-expanded="open"
                            class="min-h-10 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-800/80 hover:bg-slate-700/80 border border-slate-700/80 text-slate-200 hover:text-white text-xs font-semibold transition-colors">
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                        <span>Aksi Massal</span>
                        <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>

                    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                         class="absolute left-0 sm:left-auto sm:right-0 mt-2 w-56 rounded-xl bg-slate-900 border border-slate-700/80 shadow-2xl py-1.5 z-40">
                        <button type="button"
                                @click="open = false; showSyncModal = true"
                                class="w-full text-left flex items-center gap-2.5 px-3.5 py-2 text-xs text-slate-200 hover:bg-slate-800 hover:text-white transition-colors">
                            <svg class="w-4 h-4 text-blue-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span>Sync Provider</span>
                        </button>
                        <button type="button"
                                @click="open = false; showBulkPriceModal = true"
                                class="w-full text-left flex items-center gap-2.5 px-3.5 py-2 text-xs text-slate-200 hover:bg-slate-800 hover:text-white transition-colors">
                            <svg class="w-4 h-4 text-purple-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Ubah Harga Massal</span>
                        </button>
                        <button type="button"
                                @click="open = false; showFreezeModal = true"
                                class="w-full text-left flex items-center gap-2.5 px-3.5 py-2 text-xs text-amber-300 hover:bg-slate-800 hover:text-amber-200 transition-colors">
                            <svg class="w-4 h-4 text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            <span>Emergency Freeze</span>
                        </button>
                        <div class="my-1 border-t border-slate-800"></div>
                        <button type="button"
                                @click="open = false; startAsyncExport()"
                                :disabled="isExporting"
                                class="w-full text-left flex items-center gap-2.5 px-3.5 py-2 text-xs text-emerald-400 hover:bg-slate-800 disabled:opacity-60 transition-colors">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            <span x-text="isExporting ? 'Memproses...' : 'Ekspor CSV'">Ekspor CSV</span>
                        </button>
                    </div>
                </div>

                {{-- Create Product (Primary CTA) --}}
                <a href="{{ route('admin.products.create') }}"
                   class="min-h-10 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-lg shadow-indigo-600/25 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>Tambah Produk</span>
                </a>
            </div>
        </div>

        @include('admin.components._async_export_banner')

        {{-- Filter Bar --}}
        <div class="relative z-20 bg-slate-800/80 backdrop-blur-md rounded-2xl border border-slate-700/60 p-4 sm:p-5 shadow-xl">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.products.index') }}" @submit.prevent="submitFilter()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3.5 items-end">
                {{-- Search --}}
                <div class="lg:col-span-2 flex flex-col gap-gutter-xs">
                    <label for="q" class="font-label text-label-sm text-on-surface-variant">Pencarian</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-on-surface-variant">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </span>
                        <input type="text"
                               id="q"
                               name="q"
                               value="{{ request('q', $filters['q'] ?? '') }}"
                               @input="debouncedSearch()"
                               placeholder="Cari SKU atau nama produk..."
                               class="w-full min-h-10 bg-surface border border-outline rounded-xl pl-9 pr-3.5 py-2 text-sm text-on-surface placeholder:text-on-surface-variant focus:outline-none focus:ring-1 focus:ring-primary focus:border-primary transition-colors">
                    </div>
                </div>

                {{-- Category Filter --}}
                <div class="min-w-0" @v2-select-change="submitFilter()">
                    <x-admin.v2.select
                        id="category_id"
                        name="category_id"
                        label="Kategori"
                        placeholder="Semua Kategori"
                        :value="(string) request('category_id', $filters['category_id'] ?? '')"
                        :options="$categories->map(fn ($cat) => ['value' => (string) $cat->id, 'label' => $cat->name])->values()->all()" />
                </div>

                {{-- Operator Filter --}}
                <div class="min-w-0" @v2-select-change="submitFilter()">
                    <x-admin.v2.select
                        id="operator_id"
                        name="operator_id"
                        label="Operator"
                        placeholder="Semua Operator"
                        :value="(string) request('operator_id', $filters['operator_id'] ?? '')"
                        :options="$operators->map(fn ($op) => ['value' => (string) $op->id, 'label' => $op->name])->values()->all()" />
                </div>

                {{-- Provider Filter --}}
                <div class="min-w-0" @v2-select-change="submitFilter()">
                    <x-admin.v2.select
                        id="provider_id"
                        name="provider_id"
                        label="Provider"
                        placeholder="Semua Provider"
                        :value="(string) request('provider_id', $filters['provider_id'] ?? '')"
                        :options="$providers->map(fn ($prov) => ['value' => (string) $prov->id, 'label' => $prov->name])->values()->all()" />
                </div>

                {{-- Action & Submit --}}
                <div class="flex items-center gap-2">
                    <button type="submit"
                            class="flex-1 min-h-10 px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold rounded-xl shadow-sm shadow-indigo-600/25 transition-colors inline-flex items-center justify-center">
                        <span x-text="isFetching ? 'Memuat...' : 'Terapkan'">Terapkan</span>
                    </button>
                    <button type="button"
                            @click="resetFilter()"
                            class="min-h-10 px-3.5 py-2 text-sm font-medium text-slate-300 hover:text-white bg-slate-800 hover:bg-slate-700 border border-slate-700 rounded-xl transition-colors inline-flex items-center justify-center"
                            title="Reset Filter">
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <p x-show="tableError" x-cloak x-text="tableError" role="alert" class="text-sm text-rose-400"></p>

        {{-- Products Table (AJAX Swappable) --}}
        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.products.components._product_table')
        </div>

        {{-- Modals --}}
        @include('admin.products.components._sync_pricelist_modal')
        @include('admin.products.components._emergency_freeze_modal')
        @include('admin.products.components._bulk_price_modal')
    </div>
</x-admin.layouts.app>
