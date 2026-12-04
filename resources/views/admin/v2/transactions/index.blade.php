<x-admin.v2.layouts.app title="Transaksi" pageTitle="Manajemen Transaksi" pageSubtitle="Monitor transaksi real-time, filter supplier, dan audit status.">
    @php
        $todayStr = now()->toDateString();
        $yesterdayStr = now()->subDay()->toDateString();
        $weekStartStr = now()->subDays(6)->toDateString();
        $monthStartStr = now()->subDays(29)->toDateString();
        $curStart = request('date_start', $filters['date_start'] ?? $todayStr);
        $curEnd = request('date_end', $filters['date_end'] ?? $todayStr);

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

        $statusOptions = [
            ['value' => 'success', 'label' => 'Sukses'],
            ['value' => 'pending', 'label' => 'Pending'],
            ['value' => 'processing', 'label' => 'Diproses'],
            ['value' => 'failed', 'label' => 'Gagal'],
            ['value' => 'refunded', 'label' => 'Refund'],
        ];
        $operatorOptions = collect($operators ?? [])->map(fn ($op) => ['value' => $op->id, 'label' => $op->name])->values()->all();
        $skuOptions = collect($productCodes ?? [])->map(fn ($pc) => ['value' => $pc['sku_code'], 'label' => $pc['sku_code'].' — '.$pc['name']])->values()->all();
        $denomOptions = collect([10000, 20000, 25000, 50000, 100000, 200000, 250000, 500000])
            ->map(fn ($d) => ['value' => $d, 'label' => 'Rp '.number_format($d, 0, ',', '.')])
            ->values()
            ->all();
        $partnerOptions = collect($partners ?? [])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values()->all();
        $providerOptions = collect($providers ?? [])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values()->all();
    @endphp

    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.transactions.index') }}'),
             period: '{{ $activePeriod }}',
             dateStart: '{{ $curStart }}',
             dateEnd: '{{ $curEnd }}',
             liveEnabled: false,
             eventSource: null,
             lastLiveUpdate: '',
             activeExportJob: null,
             exportPollingTimer: null,
             isExporting: false,
             async startAsyncExport() {
                 if (this.isExporting) return;
                 this.isExporting = true;
                 this.activeExportJob = {
                     status: 'pending',
                     filename: 'Menyiapkan export CSV...',
                     progress_pct: 0,
                     total_rows: 0,
                     processed_rows: 0,
                     is_completed: false,
                     is_failed: false,
                 };

                 const payload = {};
                 if (this.$refs.filterForm) {
                     for (const [k, v] of new FormData(this.$refs.filterForm).entries()) {
                         if (typeof v === 'string' && v.trim() !== '') {
                             payload[k] = v.trim();
                         }
                     }
                 }

                 try {
                     const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                     const res = await fetch('{{ route('admin.v2.transactions.export.async') }}', {
                         method: 'POST',
                         headers: {
                             'Content-Type': 'application/json',
                             'X-CSRF-TOKEN': token,
                             'X-Requested-With': 'XMLHttpRequest',
                             'Accept': 'application/json',
                         },
                         body: JSON.stringify(payload),
                     });
                     const data = await res.json();
                     if (res.ok && data.success && data.job) {
                         this.activeExportJob = data.job;
                         this.pollExportStatus(data.job.id);
                     } else {
                         this.isExporting = false;
                         this.activeExportJob = {
                             status: 'failed',
                             is_completed: false,
                             is_failed: true,
                             error_message: data.message || 'Gagal menjadwalkan export transaksi.',
                         };
                     }
                 } catch (e) {
                     this.isExporting = false;
                     this.activeExportJob = {
                         status: 'failed',
                         is_completed: false,
                         is_failed: true,
                         error_message: 'Terjadi kesalahan jaringan saat menjadwalkan export.',
                     };
                 }
             },
             pollExportStatus(jobId) {
                 if (this.exportPollingTimer) {
                     clearInterval(this.exportPollingTimer);
                     this.exportPollingTimer = null;
                 }
                 const statusUrl = '{{ route('admin.v2.transactions.export.status', ':id') }}'.replace(':id', jobId);
                 const check = async () => {
                     try {
                         const res = await fetch(statusUrl, {
                             headers: {
                                 'X-Requested-With': 'XMLHttpRequest',
                                 'Accept': 'application/json',
                             },
                         });
                         if (!res.ok) return;
                         const data = await res.json();
                         if (data.success && data.job) {
                             this.activeExportJob = data.job;
                             if (data.job.is_completed || data.job.is_failed) {
                                 clearInterval(this.exportPollingTimer);
                                 this.exportPollingTimer = null;
                                 this.isExporting = false;
                                 if (data.job.is_completed && data.job.download_url) {
                                     window.location.assign(data.job.download_url);
                                 }
                             }
                         }
                     } catch (e) {}
                 };
                 this.exportPollingTimer = setInterval(check, 2000);
                 check();
             },
             dismissExportJob() {
                 if (this.exportPollingTimer) {
                     clearInterval(this.exportPollingTimer);
                     this.exportPollingTimer = null;
                 }
                 this.activeExportJob = null;
                 this.isExporting = false;
             },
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
             },
             toggleLive() {
                 this.liveEnabled = !this.liveEnabled;
                 if (this.liveEnabled) {
                     this.startStream();
                 } else {
                     this.stopStream();
                 }
             },
             startStream() {
                 this.stopStream();
                 try {
                     const streamUrl = new URL('{{ route('admin.transactions.stream') }}', window.location.origin);
                     if (this.$refs.filterForm) {
                         for (const [k, v] of new FormData(this.$refs.filterForm).entries()) {
                             if (typeof v === 'string' && v.trim() !== '') streamUrl.searchParams.set(k, v.trim());
                         }
                     }
                     this.eventSource = new EventSource(streamUrl.toString());
                     this.eventSource.addEventListener('transaction', () => {
                         this.lastLiveUpdate = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                         this.submitFilter();
                     });
                 } catch (e) {}
             },
             stopStream() {
                 if (this.eventSource) {
                     this.eventSource.close();
                     this.eventSource = null;
                 }
             },
             destroy() {
                 this.stopStream();
                 if (this.exportPollingTimer) {
                     clearInterval(this.exportPollingTimer);
                     this.exportPollingTimer = null;
                 }
                 if (this.abortController) {
                     this.abortController.abort();
                     this.abortController = null;
                 }
             }
         }"
         x-init="const listPath = new URL('{{ route('admin.v2.transactions.index') }}', window.location.origin).pathname; if (window.location.pathname === listPath) { sessionStorage.setItem('v2_tx_list_url', window.location.href); }"
         @v2-table-updated.window="if ($event.detail?.url) { const u = new URL($event.detail.url, window.location.origin); if (u.pathname === new URL('{{ route('admin.v2.transactions.index') }}', window.location.origin).pathname) { sessionStorage.setItem('v2_tx_list_url', u.href); } }"
         @visibilitychange.window="if (document.hidden) { stopStream(); } else if (liveEnabled) { startStream(); }"
         @popstate.window="fetchTable(window.location.href, false)"
         @v2:global-search.window="if ($refs.txIdInput) { $refs.txIdInput.value = $event.detail; submitFilter(); }"
         class="flex flex-col gap-gutter-lg">

        {{-- Comprehensive Filter Panel (9 Stitch Filters + Explicit Apply & Export) --}}
        <section aria-label="Filter Transaksi Lengkap" class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-md">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.transactions.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
                <input type="hidden" name="date_start" :value="dateStart">
                <input type="hidden" name="date_end" :value="dateEnd">

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md">
                    {{-- 1. Periode Tanggal (dengan opsi Custom Date Range paling bawah, pakai Alpine selectSearch) --}}
                    <div @v2-select-change="if ($event.detail.name === 'period') { period = $event.detail.value; applyPeriodPreset(); }">
                        <x-admin.v2.select
                            id="f-periode"
                            name="period"
                            label="Periode Tanggal"
                            placeholder="Hari Ini"
                            :value="$activePeriod"
                            defaultValue="today"
                            :options="$periodOptions"
                            :searchable="false"
                            :includeBlank="false" />
                    </div>

                    {{-- 2. ID Transaksi --}}
                    <div class="flex flex-col gap-gutter-xs">
                        <label for="f-id" class="font-label text-label-sm text-on-surface-variant">ID Transaksi</label>
                        <input x-ref="txIdInput" id="f-id" name="tx_id" type="text"
                               value="{{ request('tx_id', $filters['tx_id'] ?? '') }}"
                               placeholder="Contoh: FB-8841"
                               class="min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>

                    {{-- 3. No. Pelanggan --}}
                    <div class="flex flex-col gap-gutter-xs">
                        <label for="f-pelanggan" class="font-label text-label-sm text-on-surface-variant">No. Pelanggan</label>
                        <input id="f-pelanggan" name="customer_number" type="text"
                               value="{{ request('customer_number', $filters['customer_number'] ?? '') }}"
                               placeholder="0812... / ID Meter"
                               class="min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>

                    {{-- 4. Status (Alpine Searchable Select) --}}
                    <x-admin.v2.select
                        id="f-status"
                        name="status"
                        label="Status"
                        placeholder="Semua Status"
                        :value="request('status', $filters['status'] ?? '')"
                        :options="$statusOptions"
                        :searchable="false" />

                    {{-- 5. Operator (Alpine Searchable Select) --}}
                    <x-admin.v2.select
                        id="f-operator"
                        name="operator_id"
                        label="Operator"
                        placeholder="Semua Operator"
                        :value="request('operator_id', $filters['operator_id'] ?? '')"
                        :options="$operatorOptions" />

                    {{-- 6. Kode Produk (Alpine Searchable Select) --}}
                    <x-admin.v2.select
                        id="f-kode"
                        name="sku_code"
                        label="Kode Produk"
                        placeholder="Semua Kode"
                        :value="request('sku_code', $filters['sku_code'] ?? '')"
                        :options="$skuOptions" />

                    {{-- 7. Denom (Rp) --}}
                    <x-admin.v2.select
                        id="f-denom"
                        name="denom"
                        label="Denom (Rp)"
                        placeholder="Semua Denom"
                        :value="request('denom', $filters['denom'] ?? '')"
                        :options="$denomOptions"
                        :searchable="false" />

                    {{-- 8. Nama Klien (Alpine Searchable Select) --}}
                    <x-admin.v2.select
                        id="f-klien"
                        name="partner_id"
                        label="Nama Klien"
                        placeholder="Semua Klien"
                        :value="request('partner_id', $filters['partner_id'] ?? '')"
                        :options="$partnerOptions" />

                    {{-- 9. Nama Supplier (Alpine Searchable Select) --}}
                    <x-admin.v2.select
                        id="f-supplier"
                        name="provider_id"
                        label="Nama Supplier"
                        placeholder="Semua Supplier"
                        :value="request('provider_id', $filters['provider_id'] ?? '')"
                        :options="$providerOptions" />
                </div>

                {{-- Custom Date Range Calendar (Muncul saat "Pilih Rentang Tanggal..." dipilih) --}}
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

                {{-- Stitch Filter Action Footer: Left = Export CSV + Live Toggle, Right = Reset & Terapkan Filter --}}
                <div class="pt-gutter-md border-t border-outline-variant flex flex-wrap items-center justify-between gap-gutter-md">
                    <div class="flex flex-wrap items-center gap-gutter-sm">
                        <button type="button"
                                @click="startAsyncExport()"
                                :disabled="isExporting"
                                class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 text-on-surface font-label text-label-sm flex items-center gap-gutter-sm transition-colors duration-100">
                            <span class="material-symbols-outlined text-title-md text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                            <span x-text="isExporting ? 'Memproses Export...' : 'Export CSV'">Export CSV</span>
                        </button>
                        <button type="button"
                                @click="toggleLive()"
                                :aria-pressed="liveEnabled"
                                :class="liveEnabled ? 'border-success/40 bg-success-container text-on-success-container' : 'border-outline bg-surface-card text-on-surface-variant hover:bg-surface-container hover:text-on-surface'"
                                class="min-h-10 px-gutter-md py-gutter-xs rounded-md border font-label text-label-sm flex items-center gap-gutter-sm transition-colors duration-100">
                            <span class="w-2 h-2 rounded-full" :class="liveEnabled ? 'bg-success animate-pulse' : 'bg-outline'"></span>
                            <span x-text="liveEnabled ? 'Live Aktif' : 'Aktifkan Live'">Aktifkan Live</span>
                        </button>
                        <span x-show="lastLiveUpdate" x-cloak class="font-label text-label-sm text-on-surface-variant" x-text="'Update: ' + lastLiveUpdate"></span>
                    </div>

                    <div class="flex items-center gap-gutter-sm">
                        <button type="button"
                                @click="period = 'today'; applyPeriodPreset(); $nextTick(() => resetFilter())"
                                class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline text-on-surface-variant hover:bg-surface-container hover:text-on-surface font-label text-label-sm flex items-center gap-gutter-xs transition-colors duration-100">
                            <span class="material-symbols-outlined text-title-md">refresh</span>
                            <span>Reset</span>
                        </button>
                        <button type="submit"
                                class="min-h-10 px-gutter-lg py-gutter-xs rounded-md bg-primary text-on-primary hover:opacity-95 font-label text-label-sm flex items-center gap-gutter-xs transition-opacity duration-100">
                            <span class="material-symbols-outlined text-title-md">filter_list</span>
                            <span x-text="isFetching ? 'Memuat...' : 'Terapkan Filter'">Terapkan Filter</span>
                        </button>
                    </div>
                </div>
            </form>
        </section>

        @if($errors->any())
            <p role="alert" class="rounded-md border border-error/30 bg-error-container px-gutter-lg py-gutter-md font-label text-label-md text-on-error-container">
                {{ $errors->first() }}
            </p>
        @endif

        <p x-show="tableError" x-cloak x-text="tableError" role="alert" class="rounded-md border border-error/30 bg-error-container px-gutter-lg py-gutter-md font-label text-label-md text-on-error-container"></p>

        {{-- Async CSV Export Progress Banner --}}
        <section x-show="activeExportJob" x-cloak aria-live="polite"
                 class="rounded-lg border px-gutter-lg py-gutter-md flex flex-col gap-gutter-sm"
                 :class="activeExportJob?.is_failed ? 'border-error/30 bg-error-container text-on-error-container' : (activeExportJob?.is_completed ? 'border-success/30 bg-success-container text-on-success-container' : 'border-outline-variant bg-surface-card text-on-surface')">
            <div class="flex flex-wrap items-center justify-between gap-gutter-md">
                <div class="flex items-center gap-gutter-sm min-w-0">
                    <span class="material-symbols-outlined text-title-lg"
                          :class="!activeExportJob?.is_completed && !activeExportJob?.is_failed ? 'animate-spin text-primary' : ''"
                          x-text="activeExportJob?.is_failed ? 'error' : (activeExportJob?.is_completed ? 'check_circle' : 'progress_activity')"></span>
                    <div class="min-w-0">
                        <p class="font-label text-label-md font-semibold truncate" x-text="activeExportJob?.filename || 'Export CSV'"></p>
                        <p class="font-label text-label-sm opacity-85"
                           x-text="activeExportJob?.is_failed
                               ? (activeExportJob?.error_message || 'Export gagal diproses.')
                               : (activeExportJob?.is_completed
                                   ? ('Selesai (' + (activeExportJob?.total_rows ?? 0) + ' baris' + (activeExportJob?.formatted_size ? ' • ' + activeExportJob.formatted_size : '') + ')')
                                   : ('Memproses ' + (activeExportJob?.processed_rows ?? 0) + ' / ' + (activeExportJob?.total_rows ?? 0) + ' baris (' + (activeExportJob?.progress_pct ?? 0) + '%)'))"></p>
                    </div>
                </div>
                <div class="flex items-center gap-gutter-sm">
                    <a x-show="activeExportJob?.is_completed && activeExportJob?.download_url"
                       :href="activeExportJob?.download_url"
                       data-no-seamless
                       class="min-h-9 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm flex items-center gap-gutter-xs">
                        <span class="material-symbols-outlined text-title-sm">download</span>
                        <span>Unduh CSV</span>
                    </a>
                    <button type="button" @click="dismissExportJob()"
                            class="min-h-9 px-gutter-sm py-gutter-xs rounded-md border border-current/20 font-label text-label-sm hover:opacity-80">
                        Tutup
                    </button>
                </div>
            </div>
            <div x-show="!activeExportJob?.is_completed && !activeExportJob?.is_failed" class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
                <div class="h-full bg-primary transition-all duration-300" :style="'width: ' + (activeExportJob?.progress_pct ?? 0) + '%'"></div>
            </div>
        </section>

        {{-- Summary Strip + Transactions Table (AJAX Swappable) --}}
        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.transactions.components._transaction_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
