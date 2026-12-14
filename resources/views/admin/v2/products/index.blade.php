@php
    $toSelectOptions = static function ($items): array {
        return collect($items ?? [])->map(function ($item, $key) {
            if (is_string($item)) {
                return ['value' => (string) $key, 'label' => $item];
            }

            return [
                'value' => data_get($item, 'id'),
                'label' => data_get($item, 'name'),
            ];
        })->values()->all();
    };

    $categoryOptions = $toSelectOptions($categories ?? []);
    $operatorOptions = $toSelectOptions($operators ?? []);
    $providerOptions = $toSelectOptions($providers ?? []);
@endphp

<x-admin.v2.layouts.app title="Produk & Harga" pageTitle="Katalog Produk & Harga" pageSubtitle="Kelola SKU PPOB, HPP supplier, dan status layanan.">
    @include('admin.v2.products.components._subnav')

    @if(\App\Domain\Ppob\Drivers\SandboxDriver::enabled())
        @include('admin.v2.products.components._development_scenarios')
    @elseif(($providers ?? collect())->contains('name', 'M-Link Dev'))
        <p class="rounded-lg border border-outline-variant bg-surface-card p-gutter-md text-label-sm">
            <strong>M-Link Dev</strong> · Transaksi katalog ini dikirim ke supplier dev melalui FillBill.
        </p>
    @endif

    {{-- 4 KPI Summary Cards (Stitch Produk & Harga) --}}
    <section aria-label="Ringkasan Katalog" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg items-stretch">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Total SKU Aktif</span>
                <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">inventory_2</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($productKpi['active_count'] ?? 0, 0, ',', '.') }}</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">SKU Nonaktif / Gangguan</span>
                <span class="w-9 h-9 rounded-md bg-error-container text-on-error-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">error_outline</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($productKpi['inactive_count'] ?? 0, 0, ',', '.') }}</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Rata-rata Biaya Admin</span>
                <span class="w-9 h-9 rounded-md bg-success-container text-on-success-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">trending_up</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format($productKpi['avg_fee_rupiah'] ?? 0, 0, ',', '.') }}</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Skema Harga</span>
                <span class="w-9 h-9 rounded-md bg-accent-container text-on-accent-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">layers</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ $productKpi['tier_count'] ?? 0 }} Tier + Override</span>
        </div>
    </section>

    {{-- Filter & AJAX Table --}}
    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.products.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'products') }}')
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         @v2:global-search.window="if ($refs.qInput) { $refs.qInput.value = $event.detail; submitFilter(); }"
         @v2-select-change="if (['category_id', 'operator_id', 'provider_id'].includes($event.detail.name)) $nextTick(() => submitFilter())"
         class="flex flex-col gap-gutter-xl">

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.products.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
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
                        id="f-prod-category"
                        name="category_id"
                        label="Kategori"
                        placeholder="Semua Kategori"
                        :value="(string) request('category_id', $filters['category_id'] ?? '')"
                        :options="$categoryOptions"
                        :searchable="false" />

                    <x-admin.v2.select
                        id="f-prod-operator"
                        name="operator_id"
                        label="Operator"
                        placeholder="Semua Operator"
                        :value="(string) request('operator_id', $filters['operator_id'] ?? '')"
                        :options="$operatorOptions" />

                    <x-admin.v2.select
                        id="f-prod-provider"
                        name="provider_id"
                        label="Supplier Utama"
                        placeholder="Semua Supplier"
                        :value="(string) request('provider_id', $filters['provider_id'] ?? '')"
                        :options="$providerOptions"
                        :searchable="false" />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-gutter-md pt-gutter-md border-t border-outline-variant">
                    <div class="flex items-center gap-gutter-sm">
                        <button type="submit" class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90 transition-opacity">
                            <span class="material-symbols-outlined text-title-md">filter_list</span>
                            <span x-text="isFetching ? 'Memuat...' : 'Terapkan Filter'">Terapkan Filter</span>
                        </button>
                        <button type="button"
                                @click="startAsyncExport()"
                                :disabled="isExporting"
                                class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 font-label text-label-md text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
                            <span class="material-symbols-outlined text-title-md text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                            <span x-text="isExporting ? 'Memproses...' : 'Export CSV'">Export CSV</span>
                        </button>
                        <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-md text-on-surface-variant transition-colors">
                            Reset
                        </button>
                    </div>

                    <a href="{{ route('admin.v2.products.create') }}" data-no-seamless
                       class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90 transition-opacity">
                        <span class="material-symbols-outlined text-title-md">add</span>
                        <span>Tambah Produk</span>
                    </a>
                </div>
            </form>
        </div>

        <x-admin.v2.async-export-banner />

        <p x-show="tableError" x-cloak x-text="tableError" role="alert" class="rounded-md border border-error/30 bg-error-container px-gutter-lg py-gutter-md font-label text-label-md text-on-error-container"></p>

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.products.components._product_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
