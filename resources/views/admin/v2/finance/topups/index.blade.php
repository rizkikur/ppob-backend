@php
    $todayStr = now()->toDateString();
    $yesterdayStr = now()->subDay()->toDateString();
    $weekStartStr = now()->subDays(6)->toDateString();
    $monthStartStr = now()->subDays(29)->toDateString();
    $curStart = (string) request('start_date', $filters['start_date'] ?? '');
    $curEnd = (string) request('end_date', $filters['end_date'] ?? '');

    $activePeriod = ($curStart === '' && $curEnd === '')
        ? 'all'
        : (($curStart === $todayStr && $curEnd === $todayStr)
            ? 'today'
            : (($curStart === $yesterdayStr && $curEnd === $yesterdayStr)
                ? 'yesterday'
                : (($curStart === $weekStartStr && $curEnd === $todayStr)
                    ? '7d'
                    : (($curStart === $monthStartStr && $curEnd === $todayStr) ? '30d' : 'custom'))));

    $periodOptions = [
        ['value' => 'all', 'label' => 'Semua Tanggal'],
        ['value' => 'today', 'label' => now()->translatedFormat('d M Y').' (Hari Ini)'],
        ['value' => 'yesterday', 'label' => now()->subDay()->translatedFormat('d M Y').' (Kemarin)'],
        ['value' => '7d', 'label' => '7 Hari Terakhir'],
        ['value' => '30d', 'label' => '30 Hari Terakhir'],
        ['value' => 'custom', 'label' => 'Pilih Rentang Tanggal...'],
    ];

    $topupStatusOptions = [
        ['value' => 'pending', 'label' => 'Pending'],
        ['value' => 'paid', 'label' => 'Paid (Sukses)'],
        ['value' => 'failed', 'label' => 'Gagal / Ditolak'],
        ['value' => 'expired', 'label' => 'Expired'],
    ];
@endphp

<x-admin.v2.layouts.app title="Approval Top Up" pageTitle="Keuangan — Approval Top Up" pageSubtitle="Verifikasi permintaan isi saldo pengguna dan pantau mutasi ledger.">
    @include('admin.v2.finance.components._subnav')

    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.finance.topups.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'topups') }}'),
             period: '{{ $activePeriod }}',
             dateStart: '{{ $curStart }}',
             dateEnd: '{{ $curEnd }}',
             applyPeriodPreset() {
                 if (this.period === 'all') {
                     this.dateStart = '';
                     this.dateEnd = '';
                 } else if (this.period === 'today') {
                     this.dateStart = '{{ $todayStr }}';
                     this.dateEnd = '{{ $todayStr }}';
                 } else if (this.period === 'yesterday') {
                     this.dateStart = '{{ $yesterdayStr }}';
                     this.dateEnd = '{{ $yesterdayStr }}';
                 } else if (this.period === '7d') {
                     this.dateStart = '{{ $weekStartStr }}';
                     this.dateEnd = '{{ $todayStr }}';
                 } else if (this.period === '30d') {
                     this.dateStart = '{{ $monthStartStr }}';
                     this.dateEnd = '{{ $todayStr }}';
                 } else if (this.period === 'custom') {
                     if (!this.dateStart) this.dateStart = '{{ $todayStr }}';
                     if (!this.dateEnd) this.dateEnd = '{{ $todayStr }}';
                 }
             }
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         class="flex flex-col gap-gutter-xl">

        <div class="flex justify-end">
            <button type="button"
                    @click="startAsyncExport()"
                    :disabled="isExporting"
                    class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs">
                <span class="material-symbols-outlined text-title-md text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                <span x-text="isExporting ? 'Memproses...' : 'Export CSV'">Export CSV</span>
            </button>
        </div>

        {{-- 3 KPI Summary Cards --}}
    <section aria-label="Ringkasan Top Up" class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-lg">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Antrean Pending</span>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($metrics['pending_count'] ?? 0, 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Total Nominal Pending</span>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format((int) round(($metrics['pending_amount_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Disetujui Hari Ini</span>
            <span class="font-headline text-headline-lg text-success tabular-nums">Rp {{ number_format((int) round(($metrics['today_approved_amount_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
        </div>
    </section>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.finance.topups.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
                <input type="hidden" name="start_date" :value="dateStart">
                <input type="hidden" name="end_date" :value="dateEnd">

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md items-end">
                    <div @v2-select-change="if ($event.detail.name === 'period') { period = $event.detail.value; applyPeriodPreset(); if (period !== 'custom') $nextTick(() => submitFilter()); }">
                        <x-admin.v2.select
                            id="f-topup-periode"
                            name="period"
                            label="Periode Tanggal"
                            placeholder="Semua Tanggal"
                            x-model="period"
                            :value="$activePeriod"
                            defaultValue="all"
                            :options="$periodOptions"
                            :searchable="false"
                            :includeBlank="false" />
                    </div>

                    <div class="flex flex-col gap-gutter-xs">
                        <label for="search" class="font-label text-label-sm text-on-surface-variant">Cari Referensi / Pengguna</label>
                        <input type="search" id="search" name="search" value="{{ request('search', $filters['search'] ?? '') }}" @input.debounce.300ms="submitFilter()" placeholder="Ref gateway, nama, no. HP..."
                               class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>

                    <div @v2-select-change="if ($event.detail.name === 'status') $nextTick(() => submitFilter())">
                        <x-admin.v2.select
                            id="f-topup-status"
                            name="status"
                            label="Status"
                            placeholder="Semua Status"
                            :value="request('status', $filters['status'] ?? 'pending')"
                            defaultValue="pending"
                            :options="$topupStatusOptions"
                            :searchable="false" />
                    </div>

                    <div class="flex items-center gap-gutter-sm">
                        <button type="submit" class="min-h-10 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm inline-flex items-center justify-center gap-gutter-xs">
                            <span class="material-symbols-outlined text-title-md">filter_list</span>
                            <span>Filter</span>
                        </button>
                        <button type="button"
                                @click="period = 'all'; applyPeriodPreset(); $nextTick(() => resetFilter())"
                                class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface-variant">Reset</button>
                    </div>
                </div>

                {{-- Custom Date Range Calendar --}}
                <div x-show="period === 'custom'"
                     x-cloak
                     x-transition.opacity.duration.150ms
                     @v2-date-range-change="dateStart = $event.detail.start; dateEnd = $event.detail.end"
                     class="p-gutter-md rounded-md bg-surface border border-outline-variant flex flex-wrap items-center justify-between gap-gutter-md">
                    <div class="flex flex-wrap items-center gap-gutter-md">
                        <span class="font-label text-label-sm text-on-surface-variant">Rentang Tanggal Kustom:</span>
                        <x-admin.v2.date-range :startDate="$curStart ?: $todayStr" :endDate="$curEnd ?: $todayStr" />
                    </div>
                    <span class="font-label text-label-sm text-on-surface-variant">Klik tanggal awal lalu tanggal akhir pada kalender</span>
                </div>
            </form>
        </div>

        <x-admin.v2.async-export-banner />

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.finance.topups.components._topup_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
