@php
    $actionOptions = [
        ['value' => 'product.tier_prices_update', 'label' => 'Update Matriks Harga Tier'],
        ['value' => 'product.bulk_price_adjustment', 'label' => 'Penyesuaian Harga Massal'],
        ['value' => 'product.update', 'label' => 'Update Info / HPP Produk'],
        ['value' => 'product.create', 'label' => 'Tambah Produk Baru'],
        ['value' => 'partner.pricing_update', 'label' => 'Override Harga Partner'],
    ];
    $adminOptions = collect($admins ?? [])->map(fn ($a) => ['value' => $a->id, 'label' => $a->name])->values()->all();
@endphp

<x-admin.v2.layouts.app title="Riwayat Perubahan Harga" pageTitle="Riwayat &amp; Log Audit Perubahan Harga" pageSubtitle="Catatan perubahan HPP, harga jual tier, dan tindakan admin yang tercatat.">
    @include('admin.v2.products.components._subnav')

    {{-- 3 KPI Summary Cards (Stitch Riwayat Perubahan Harga) --}}
    <section class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-lg">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Total Perubahan (Bulan Ini)</span>
                <span class="material-symbols-outlined text-title-md text-primary">tune</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($historyKpi['month_total'] ?? 0, 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Total event harga tercatat</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Update Matriks Tier</span>
                <span class="material-symbols-outlined text-title-md text-success">how_to_reg</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($historyKpi['tier_updates'] ?? 0, 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Penyesuaian harga per produk</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Penyesuaian Massal</span>
                <span class="material-symbols-outlined text-title-md text-accent">auto_fix_high</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($historyKpi['bulk_updates'] ?? 0, 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Bulk price dispatch kategori/supplier</span>
        </div>
    </section>

    <div x-data="ajaxTable('{{ route('admin.v2.products.history.index') }}')"
         @popstate.window="fetchTable(window.location.href, false)"
         @v2-select-change="if (['action', 'admin_id'].includes($event.detail.name)) $nextTick(() => submitFilter())"
         class="flex flex-col gap-gutter-xl">

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.products.history.index') }}" @submit.prevent="submitFilter()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-gutter-md items-end">
                <div class="lg:col-span-2 flex flex-col gap-gutter-xs">
                    <label for="q" class="font-label text-label-sm text-on-surface-variant">Cari Alasan / Target ID</label>
                    <input type="search" id="q" name="q" value="{{ request('q', $filters['q'] ?? '') }}" @input.debounce.300ms="submitFilter()" placeholder="SKU, alasan perubahan..."
                           class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                </div>

                <x-admin.v2.select
                    id="f-hist-action"
                    name="action"
                    label="Tipe Perubahan"
                    placeholder="Semua Tipe"
                    :value="(string) request('action', $filters['action'] ?? '')"
                    :options="$actionOptions"
                    :searchable="false" />

                <x-admin.v2.select
                    id="f-hist-admin"
                    name="admin_id"
                    label="Inisiator (Admin)"
                    placeholder="Semua Admin"
                    :value="(string) request('admin_id', $filters['admin_id'] ?? '')"
                    :options="$adminOptions"
                    :searchable="false" />

                <div class="flex flex-col gap-gutter-xs">
                    <label for="start_date" class="font-label text-label-sm text-on-surface-variant">Dari tanggal</label>
                    <input type="text" inputmode="numeric" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" id="start_date" name="start_date" value="{{ request('start_date', $filters['start_date'] ?? '') }}" placeholder="YYYY-MM-DD" class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-mono text-mono-sm text-on-surface">
                </div>
                <div class="flex flex-col gap-gutter-xs">
                    <label for="end_date" class="font-label text-label-sm text-on-surface-variant">Sampai tanggal</label>
                    <input type="text" inputmode="numeric" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" id="end_date" name="end_date" value="{{ request('end_date', $filters['end_date'] ?? '') }}" placeholder="YYYY-MM-DD" class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-mono text-mono-sm text-on-surface">
                </div>

                <div class="flex items-center gap-gutter-sm">
                    <button type="submit" class="flex-1 min-h-10 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm">Filter</button>
                    <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface font-label text-label-sm text-on-surface-variant">Reset</button>
                </div>
            </form>
        </div>

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.products.history.components._history_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
