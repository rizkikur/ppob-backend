@php
    $categoryOptions = collect($categories ?? [])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name])->values()->all();
    $providerOptions = collect($providers ?? [])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values()->all();
    $statusOptions = [
        ['value' => '1', 'label' => 'Aktif Dipasarkan'],
        ['value' => '0', 'label' => 'Nonaktif Sementara'],
    ];
@endphp

<x-admin.v2.layouts.app title="Daftar Harga Produk" pageTitle="Manajemen Produk — Daftar Harga &amp; Margin" pageSubtitle="Manajemen harga beli supplier (HPP), harga jual per tier, biaya admin, dan monitoring laba kotor per SKU.">
    @include('admin.v2.products.components._subnav')

    {{-- 4 KPI Summary Cards (Stitch Daftar Harga) --}}
    <section aria-label="Ringkasan Harga Produk" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg items-stretch">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Total SKU Terkonfigurasi</span>
                <span class="material-symbols-outlined text-title-md text-primary">inventory_2</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($priceKpi['total_count'] ?? 0, 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-success">{{ number_format($priceKpi['active_count'] ?? 0, 0, ',', '.') }} SKU Aktif</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Rata-Rata Biaya Admin</span>
                <span class="material-symbols-outlined text-title-md text-success">trending_up</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format($priceKpi['avg_margin_rupiah'] ?? 0, 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Rata-rata fee platform per SKU</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Peringatan Margin Tipis</span>
                <span class="material-symbols-outlined text-title-md text-accent">warning</span>
            </div>
            <span class="font-headline text-headline-lg tabular-nums {{ ($priceKpi['low_margin_count'] ?? 0) > 0 ? 'text-error' : 'text-success' }}">
                {{ number_format($priceKpi['low_margin_count'] ?? 0, 0, ',', '.') }} Tier
            </span>
            <span class="font-label text-label-sm text-on-surface-variant">Margin di bawah Rp 150 / trx</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Skema Tier Aktif</span>
                <span class="material-symbols-outlined text-title-md text-primary">layers</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ count($tiers ?? []) }} Tier</span>
            <span class="font-label text-label-sm text-on-surface-variant">Proteksi anti-margin negatif aktif</span>
        </div>
    </section>

    <div x-data="{ ...ajaxTable('{{ route('admin.v2.products.prices.index') }}'), showBulkModal: false }"
         @popstate.window="fetchTable(window.location.href, false)"
         @v2:global-search.window="if ($refs.qInput) { $refs.qInput.value = $event.detail; submitFilter(); }"
         @v2-select-change="if (['category_id', 'provider_id', 'is_active'].includes($event.detail.name)) $nextTick(() => submitFilter())"
         class="flex flex-col gap-gutter-xl">

        {{-- Filter & Bulk Price Action Bar --}}
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-md">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.products.prices.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md items-end">
                    <div class="lg:col-span-2 flex flex-col gap-gutter-xs">
                        <label for="q" class="font-label text-label-sm text-on-surface-variant">Cari Kode SKU / Nama Produk</label>
                        <div class="relative flex items-center">
                            <span class="material-symbols-outlined text-on-surface-variant text-title-md absolute left-gutter-md pointer-events-none">search</span>
                            <input x-ref="qInput" type="search" id="q" name="q"
                                   value="{{ request('q', $filters['q'] ?? '') }}"
                                   @input.debounce.300ms="submitFilter()"
                                   placeholder="Contoh: PLN20, TSEL50..."
                                   class="w-full min-h-10 pl-10 pr-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        </div>
                    </div>

                    <x-admin.v2.select
                        id="f-price-category"
                        name="category_id"
                        label="Kategori"
                        placeholder="Semua Kategori"
                        :value="(string) request('category_id', $filters['category_id'] ?? '')"
                        :options="$categoryOptions"
                        :searchable="false" />

                    <x-admin.v2.select
                        id="f-price-provider"
                        name="provider_id"
                        label="Supplier / H2H"
                        placeholder="Semua Supplier"
                        :value="(string) request('provider_id', $filters['provider_id'] ?? '')"
                        :options="$providerOptions"
                        :searchable="false" />

                    <x-admin.v2.select
                        id="f-price-status"
                        name="is_active"
                        label="Status SKU"
                        placeholder="Semua Status"
                        :value="(string) request('is_active', $filters['is_active'] ?? '')"
                        :options="$statusOptions"
                        :searchable="false" />
                </div>

                <div class="pt-gutter-md border-t border-outline-variant flex flex-wrap items-center justify-between gap-gutter-sm">
                    <div class="flex flex-wrap items-center gap-gutter-sm">
                        <button type="button" @click="showBulkModal = true"
                                class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container text-on-surface font-label text-label-sm inline-flex items-center gap-gutter-sm transition-colors">
                            <span class="material-symbols-outlined text-title-md text-primary">auto_fix_high</span>
                            <span>Atur Harga Massal</span>
                        </button>
                    </div>

                    <div class="flex items-center gap-gutter-sm">
                        <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface-variant inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-title-md">filter_alt_off</span>
                            <span>Reset Filter</span>
                        </button>
                        <button type="submit" class="min-h-10 px-gutter-lg py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm inline-flex items-center gap-1">
                            <span class="material-symbols-outlined text-title-md">filter_list</span>
                            <span x-text="isFetching ? 'Memuat...' : 'Terapkan'">Terapkan</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.products.prices.components._price_table')
        </div>

        {{-- Modal: Atur Harga Massal --}}
        <div x-show="showBulkModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showBulkModal = false" class="w-full max-w-lg bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <div class="flex items-center justify-between border-b border-outline-variant pb-gutter-md">
                    <div>
                        <h3 class="font-headline text-headline-md text-on-surface">Penyesuaian Harga Tier Massal</h3>
                        <p class="font-label text-label-sm text-on-surface-variant">Dilindungi guard anti-margin negatif otomatis.</p>
                    </div>
                    <button type="button" @click="showBulkModal = false" class="w-8 h-8 rounded-md hover:bg-surface-container flex items-center justify-center">
                        <span class="material-symbols-outlined text-title-md">close</span>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.v2.products.bulk.prices') }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                        <x-admin.v2.select id="bulk-cat" name="category_id" label="Kategori (Opsional)" placeholder="Semua Kategori" value="" :options="$categoryOptions" :searchable="false" />
                        <x-admin.v2.select id="bulk-prov" name="provider_id" label="Supplier (Opsional)" placeholder="Semua Supplier" value="" :options="$providerOptions" :searchable="false" />
                    </div>

                    <div class="grid grid-cols-2 gap-gutter-md">
                        <div>
                            <label class="block font-label text-label-sm text-on-surface-variant mb-1">Arah Penyesuaian *</label>
                            <select name="direction" required class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                                <option value="increase">Naikkan Harga (+)</option>
                                <option value="decrease">Turunkan Harga (-)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-label text-label-sm text-on-surface-variant mb-1">Tipe Nilai *</label>
                            <select name="adjustment_type" required class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                                <option value="fixed">Nominal Tetap (Rp)</option>
                                <option value="percentage">Persentase (%)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="bulk-amount" class="block font-label text-label-sm text-on-surface-variant mb-1">Nilai Penyesuaian *</label>
                        <input id="bulk-amount" type="number" name="amount" min="0.01" step="0.01" required placeholder="Contoh: 500 atau 1.5"
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-mono text-mono-md text-on-surface">
                    </div>

                    <div>
                        <label for="bulk-reason" class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan Audit (Min. 5 Karakter) *</label>
                        <input id="bulk-reason" type="text" name="reason" required minlength="5" placeholder="Contoh: Penyesuaian markup HPP Q4"
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    </div>

                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm border-t border-outline-variant">
                        <button type="button" @click="showBulkModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Terapkan Massal</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
