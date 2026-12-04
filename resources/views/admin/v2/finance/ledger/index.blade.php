@php
    $todayStr = now()->toDateString();
    $yesterdayStr = now()->subDay()->toDateString();
    $weekStartStr = now()->subDays(6)->toDateString();
    $monthStartStr = now()->subDays(29)->toDateString();
    $curStart = request('start_date', $filters['start_date'] ?? $todayStr);
    $curEnd = request('end_date', $filters['end_date'] ?? $todayStr);

    $activePeriod = ($curStart === $todayStr && $curEnd === $todayStr)
        ? 'today'
        : (($curStart === $yesterdayStr && $curEnd === $yesterdayStr)
            ? 'yesterday'
            : (($curStart === $weekStartStr && $curEnd === $todayStr)
                ? '7d'
                : (($curStart === $monthStartStr && $curEnd === $todayStr) ? '30d' : 'custom')));

    $periodOptions = [
        ['value' => 'today', 'label' => now()->translatedFormat('d M Y').' (Hari Ini)'],
        ['value' => 'yesterday', 'label' => now()->subDay()->translatedFormat('d M Y').' (Kemarin)'],
        ['value' => '7d', 'label' => '7 Hari Terakhir'],
        ['value' => '30d', 'label' => '30 Hari Terakhir'],
        ['value' => 'custom', 'label' => 'Pilih Rentang Tanggal...'],
    ];
    $typeOptions = [
        ['value' => 'credit', 'label' => 'Kredit (+)'],
        ['value' => 'debit', 'label' => 'Debet (-)'],
    ];
    $refTypeOptions = [
        ['value' => 'transaction', 'label' => 'Transaksi PPOB'],
        ['value' => 'topup', 'label' => 'Top-Up Saldo'],
        ['value' => 'refund', 'label' => 'Refund'],
        ['value' => 'adjustment', 'label' => 'Penyesuaian Manual'],
    ];
@endphp

<x-admin.v2.layouts.app title="Ledger & Mutasi" pageTitle="Keuangan — Buku Besar & Jurnal Ledger" pageSubtitle="Catatan transaksi double-entry keuangan mutasi saldo immutable untuk seluruh akun pengguna dan mitra.">
    @include('admin.v2.finance.components._subnav')

    {{-- Stitch Header Strip: Append-Only Audit Log + Actions --}}
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex flex-wrap items-center gap-gutter-sm">
            <span class="inline-flex items-center gap-1.5 px-gutter-md py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-mono text-mono-sm font-semibold">
                <span class="material-symbols-outlined text-label-md">lock</span>
                <span>APPEND-ONLY AUDIT LOG</span>
            </span>
            <span class="inline-flex items-center gap-1.5 px-gutter-md py-gutter-xs rounded-full bg-success-container text-on-success-container font-label text-label-sm font-semibold">
                <span class="material-symbols-outlined text-label-md">verified_user</span>
                <span>Double-Entry Terverifikasi</span>
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-gutter-sm">
            <a href="{{ route('admin.v2.finance.adjustments.create') }}"
               data-no-seamless
               class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container text-on-surface font-label text-label-sm inline-flex items-center gap-gutter-sm transition-colors">
                <span class="material-symbols-outlined text-title-md text-primary">tune</span>
                <span>Penyesuaian Saldo</span>
            </a>
            <button type="button"
                    x-data="{ exporting: false }"
                    @v2:export-state.window="exporting = $event.detail.isExporting"
                    @click="$dispatch('v2:start-export')"
                    :disabled="exporting"
                    class="min-h-10 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary hover:opacity-95 disabled:opacity-60 font-label text-label-sm inline-flex items-center gap-gutter-sm transition-opacity">
                <span class="material-symbols-outlined text-title-md" :class="exporting ? 'animate-spin' : ''" x-text="exporting ? 'progress_activity' : 'download'">download</span>
                <span x-text="exporting ? 'Memproses Export...' : 'Export Ledger (CSV)'">Export Ledger (CSV)</span>
            </button>
        </div>
    </div>

    {{-- 3 KPI Summary Cards --}}
    <section aria-label="Ringkasan Jurnal Ledger" class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-lg">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Total Kredit (Top Up &amp; Refund)</span>
                <span class="material-symbols-outlined text-title-md text-success">arrow_downward</span>
            </div>
            <span class="font-headline text-headline-lg text-success tabular-nums">+Rp {{ number_format((int) round(($ledgerMetrics['total_credit_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Akumulasi dana masuk pada periode terpilih</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Total Debit (Transaksi Produk)</span>
                <span class="material-symbols-outlined text-title-md text-error">arrow_upward</span>
            </div>
            <span class="font-headline text-headline-lg text-error tabular-nums">-Rp {{ number_format((int) round(($ledgerMetrics['total_debit_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Akumulasi pemotongan saldo pada periode terpilih</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Total Saldo Mengendap (Float)</span>
                <span class="material-symbols-outlined text-title-md text-primary">account_balance_wallet</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format((int) round(($ledgerMetrics['total_float_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">Total saldo aktif seluruh dompet agen &amp; klien</span>
        </div>
    </section>

    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.finance.ledger.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'ledger') }}'),
             period: '{{ $activePeriod }}',
             dateStart: '{{ $curStart }}',
             dateEnd: '{{ $curEnd }}',
             selectedEntry: null,
             applyPeriodPreset() {
                 if (this.period === 'today') {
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
         @v2:start-export.window="startAsyncExport()"
         class="flex flex-col gap-gutter-xl">

        <x-admin.v2.async-export-banner />

        {{-- Filter Bar + Active Filter Pill Tags (Stitch Daftar Ledger) --}}
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-md">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.finance.ledger.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
                <input type="hidden" name="start_date" :value="dateStart">
                <input type="hidden" name="end_date" :value="dateEnd">

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md items-end">
                    <div class="flex flex-col gap-gutter-xs">
                        <label for="search" class="font-label text-label-sm text-on-surface-variant">Cari Akun / Pengguna</label>
                        <input type="search" id="search" name="search" value="{{ request('search', $filters['search'] ?? '') }}" @input.debounce.300ms="submitFilter()" placeholder="Nama, email, no. HP..."
                               class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>

                    <div @v2-select-change="if ($event.detail.name === 'period') { period = $event.detail.value; applyPeriodPreset(); if (period !== 'custom') $nextTick(() => submitFilter()); }">
                        <x-admin.v2.select
                            id="f-ledger-periode"
                            name="period"
                            label="Periode Tanggal"
                            placeholder="Hari Ini"
                            :value="$activePeriod"
                            defaultValue="today"
                            :options="$periodOptions"
                            :searchable="false"
                            :includeBlank="false" />
                    </div>

                    <div @v2-select-change="if ($event.detail.name === 'type') $nextTick(() => submitFilter())">
                        <x-admin.v2.select
                            id="f-ledger-type"
                            name="type"
                            label="Tipe Mutasi"
                            placeholder="Semua Tipe"
                            :value="request('type', $filters['type'] ?? '')"
                            :options="$typeOptions"
                            :searchable="false" />
                    </div>

                    <div @v2-select-change="if ($event.detail.name === 'reference_type') $nextTick(() => submitFilter())">
                        <x-admin.v2.select
                            id="f-ledger-ref"
                            name="reference_type"
                            label="Sumber Referensi"
                            placeholder="Semua Sumber"
                            :value="request('reference_type', $filters['reference_type'] ?? '')"
                            :options="$refTypeOptions"
                            :searchable="false" />
                    </div>

                    <div class="flex items-center gap-gutter-sm">
                        <button type="submit" class="flex-1 min-h-10 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm inline-flex items-center justify-center gap-gutter-xs">
                            <span class="material-symbols-outlined text-title-md">filter_alt</span>
                            <span x-text="isFetching ? 'Memuat...' : 'Terapkan'">Terapkan</span>
                        </button>
                        <button type="button"
                                @click="period = 'today'; applyPeriodPreset(); $nextTick(() => resetFilter())"
                                title="Reset Filter"
                                class="w-10 min-h-10 rounded-md border border-outline-variant bg-surface hover:bg-surface-container text-on-surface-variant hover:text-on-surface flex items-center justify-center">
                            <span class="material-symbols-outlined text-title-md">restart_alt</span>
                        </button>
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
                        <x-admin.v2.date-range :startDate="$curStart" :endDate="$curEnd" />
                    </div>
                    <span class="font-label text-label-sm text-on-surface-variant">Klik tanggal awal lalu tanggal akhir pada kalender</span>
                </div>
            </form>

            {{-- Ledger Integrity Status --}}
            @php $mismatchCount = (int) ($ledgerMetrics['integrity_mismatch_count'] ?? 0); @endphp
            <div class="flex flex-wrap items-center gap-gutter-sm pt-gutter-sm border-t border-outline-variant">
                @if($mismatchCount === 0)
                    <span class="inline-flex items-center gap-1.5 px-gutter-sm py-1 rounded-md bg-success-container font-mono text-mono-sm text-on-success-container border border-success/30 font-semibold">
                        <span class="material-symbols-outlined text-label-md">verified_user</span>
                        <span>Integritas: Terverifikasi Klop</span>
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-gutter-sm py-1 rounded-md bg-error-container font-mono text-mono-sm text-on-error-container border border-error/30 font-semibold">
                        <span class="material-symbols-outlined text-label-md">warning</span>
                        <span>Integritas: Tidak Klop ({{ $mismatchCount }} dompet selisih)</span>
                    </span>
                @endif
            </div>
        </div>

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.finance.ledger.components._ledger_table')
        </div>

        {{-- Detail Jurnal Ledger Modal (Stitch Aksi -> visibility) --}}
        <div x-show="selectedEntry" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="selectedEntry = null" class="w-full max-w-lg bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <div class="flex items-start justify-between gap-gutter-md border-b border-outline-variant pb-gutter-md">
                    <div>
                        <span class="font-mono text-mono-sm font-semibold text-primary" x-text="selectedEntry?.journal_ref"></span>
                        <h3 class="font-headline text-headline-md text-on-surface">Detail Jurnal Ledger</h3>
                    </div>
                    <button type="button" @click="selectedEntry = null" class="w-8 h-8 rounded-md hover:bg-surface-container flex items-center justify-center text-on-surface-variant">
                        <span class="material-symbols-outlined text-title-md">close</span>
                    </button>
                </div>

                <dl class="grid grid-cols-2 gap-gutter-md font-label text-label-sm">
                    <div>
                        <dt class="text-on-surface-variant">Waktu Pencatatan</dt>
                        <dd class="mt-0.5 font-mono text-mono-sm text-on-surface" x-text="selectedEntry?.created_at"></dd>
                    </div>
                    <div>
                        <dt class="text-on-surface-variant">Status Integritas</dt>
                        <dd class="mt-0.5 font-mono text-mono-sm text-success font-semibold">POSTED (Immutable)</dd>
                    </div>
                    <div>
                        <dt class="text-on-surface-variant">Akun Terdampak</dt>
                        <dd class="mt-0.5 text-on-surface font-medium" x-text="selectedEntry?.user_name"></dd>
                    </div>
                    <div>
                        <dt class="text-on-surface-variant">Sumber Referensi</dt>
                        <dd class="mt-0.5 font-mono text-mono-sm text-on-surface" x-text="selectedEntry?.source_ref"></dd>
                    </div>
                    <div>
                        <dt class="text-on-surface-variant">Arah &amp; Nominal</dt>
                        <dd class="mt-0.5 font-mono text-mono-md font-semibold"
                            :class="selectedEntry?.type === 'credit' ? 'text-success' : 'text-error'"
                            x-text="selectedEntry?.amount_formatted"></dd>
                    </div>
                    <div>
                        <dt class="text-on-surface-variant">Saldo Awal &rarr; Akhir</dt>
                        <dd class="mt-0.5 font-mono text-mono-sm text-on-surface" x-text="(selectedEntry?.before_formatted || '-') + ' → ' + (selectedEntry?.after_formatted || '-')"></dd>
                    </div>
                </dl>

                <div class="rounded-md bg-surface border border-outline-variant p-gutter-md">
                    <span class="font-label text-label-sm text-on-surface-variant block mb-1">Keterangan / Catatan</span>
                    <p class="font-body text-label-md text-on-surface break-words" x-text="selectedEntry?.note || '-'"></p>
                </div>

                <div class="flex justify-end">
                    <button type="button" @click="selectedEntry = null" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
