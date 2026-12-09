<x-admin.v2.layouts.app title="Dashboard Admin" pageTitle="Ringkasan Operasional">
    @php
        $txToday = (int) ($metrics['transactions_count'] ?? 0);
        $txYesterday = (int) ($v2['yesterday_count'] ?? 0);
        $txDelta = $txYesterday > 0 ? round((($txToday - $txYesterday) / $txYesterday) * 100, 1) : null;

        $gmvToday = (int) ($metrics['gmv_today'] ?? 0);
        $gmvYesterday = (int) ($v2['yesterday_gmv_rupiah'] ?? 0);
        $gmvDelta = $gmvYesterday > 0 ? round((($gmvToday - $gmvYesterday) / $gmvYesterday) * 100, 1) : null;

        $gmvLabel = $gmvToday >= 1000000000
            ? 'Rp '.number_format($gmvToday / 1000000000, 2, ',', '.').' M'
            : ($gmvToday >= 1000000
                ? 'Rp '.number_format($gmvToday / 1000000, 1, ',', '.').' Jt'
                : 'Rp '.number_format($gmvToday, 0, ',', '.'));

        $pendingCount = (int) ($metrics['pending_transactions'] ?? 0);
        $failedCount = (int) ($metrics['failed_count'] ?? 0);
        $reviewTotal = $pendingCount + $failedCount;
    @endphp

    {{-- KPI Cards (4 Columns, Stitch Layout) --}}
    <section aria-label="Metrik Utama" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg items-stretch">
        {{-- 1. Transaksi Hari Ini --}}
        <div class="h-full bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Transaksi Hari Ini</span>
                <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-title-md">swap_horiz</span>
                </span>
            </div>
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($txToday, 0, ',', '.') }}</span>
                @if(!is_null($txDelta))
                    <span class="font-label text-label-sm {{ $txDelta >= 0 ? 'text-success' : 'text-error' }} tabular-nums">
                        {{ $txDelta >= 0 ? '+' : '' }}{{ number_format($txDelta, 1, ',', '.') }}% dibanding kemarin
                    </span>
                @else
                    <span class="font-label text-label-sm text-on-surface-variant tabular-nums">
                        {{ number_format($metrics['success_count'] ?? 0, 0, ',', '.') }} berhasil hari ini
                    </span>
                @endif
            </div>
        </div>

        {{-- 2. Volume Transaksi --}}
        <div class="h-full bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Volume Transaksi</span>
                <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-title-md">payments</span>
                </span>
            </div>
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ $gmvLabel }}</span>
                @if(!is_null($gmvDelta))
                    <span class="font-label text-label-sm {{ $gmvDelta >= 0 ? 'text-success' : 'text-error' }} tabular-nums">
                        {{ $gmvDelta >= 0 ? '+' : '' }}{{ number_format($gmvDelta, 1, ',', '.') }}% dibanding kemarin
                    </span>
                @else
                    <span class="font-label text-label-sm text-on-surface-variant">Total nilai transaksi sukses</span>
                @endif
            </div>
        </div>

        {{-- 3. Tingkat Keberhasilan (Real Controller Metric) --}}
        <div class="h-full bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Tingkat Keberhasilan</span>
                <span class="w-9 h-9 rounded-md bg-success-container text-on-success-container flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-title-md">verified</span>
                </span>
            </div>
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ $metrics['success_rate'] ?? 0 }}%</span>
                <span class="font-label text-label-sm text-on-surface-variant tabular-nums">
                    @if(!is_null($metrics['profit_today'] ?? null))
                        Laba kotor Rp {{ number_format($metrics['profit_today'], 0, ',', '.') }}
                    @else
                        {{ number_format($metrics['success_count'] ?? 0, 0, ',', '.') }} transaksi sukses
                    @endif
                </span>
            </div>
        </div>

        {{-- 4. Perlu Tinjauan --}}
        <a href="{{ route('admin.v2.transactions.index', ['status' => 'pending']) }}"
           class="h-full bg-surface-card border border-outline-variant hover:border-primary rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md transition-colors duration-100">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-md text-on-surface-variant">Perlu Tinjauan</span>
                <span class="w-9 h-9 rounded-md bg-error-container text-on-error-container flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-title-md">warning</span>
                </span>
            </div>
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($reviewTotal, 0, ',', '.') }}</span>
                <span class="font-label text-label-sm {{ $reviewTotal > 0 ? 'text-error' : 'text-on-surface-variant' }} tabular-nums">
                    {{ number_format($pendingCount, 0, ',', '.') }} pending • {{ number_format($failedCount, 0, ',', '.') }} gagal
                </span>
            </div>
        </a>
    </section>

    <section aria-labelledby="runtime-health-title"
             data-url="{{ route('admin.v2.dashboard.runtime_health') }}"
             x-data="{
                 loading: true,
                 error: '',
                 content: '',
                 timer: null,
                 init() {
                     this.refresh();
                     this.timer = setInterval(() => {
                         if (!document.hidden && !this.loading) this.refresh();
                     }, 15000);
                 },
                 destroy() {
                     clearInterval(this.timer);
                 },
                 async refresh() {
                     this.loading = true;
                     this.error = '';
                     try {
                         const response = await fetch(this.$el.dataset.url, {
                             headers: { 'X-Requested-With': 'XMLHttpRequest' }
                         });
                         if (!response.ok || response.redirected) throw new Error();
                         this.content = await response.text();
                     } catch {
                         this.error = 'Runtime Health gagal dimuat. Coba muat ulang.';
                     } finally {
                         this.loading = false;
                     }
                 }
             }"
             :aria-busy="loading"
             class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-gutter-md px-gutter-xl py-gutter-lg border-b border-outline-variant">
            <h2 id="runtime-health-title" class="font-headline text-headline-md text-on-surface">Runtime Health</h2>
            <button type="button" @click="refresh()" :disabled="loading"
                    class="inline-flex min-h-9 items-center gap-gutter-xs rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container disabled:opacity-60">
                <span aria-hidden="true" class="material-symbols-outlined text-title-sm">refresh</span>
                Muat ulang
            </button>
        </div>
        <p x-show="loading && !content" role="status" class="p-gutter-xl font-label text-label-sm text-on-surface-variant">Mengukur proses Laravel dan membaca antrean…</p>
        <p x-show="error" x-cloak x-text="error" role="alert" class="px-gutter-xl py-gutter-md font-label text-label-sm text-error"></p>
        <div x-html="content"></div>
    </section>

    {{-- Analytics Row: 7-Day Volume Chart & Top Services Breakdown --}}
    <section aria-label="Grafik dan Distribusi Layanan" class="grid grid-cols-1 lg:grid-cols-3 gap-gutter-lg items-stretch">
        {{-- 7-Day Volume Chart --}}
        <div class="lg:col-span-2 h-full bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col justify-between gap-gutter-lg">
            <div class="flex flex-wrap items-center justify-between gap-gutter-md">
                <div class="flex flex-col gap-gutter-xs">
                    <h2 class="font-headline text-headline-md text-on-surface">Volume Transaksi 7 Hari Terakhir</h2>
                    <p class="font-label text-label-sm text-on-surface-variant">Total nilai transaksi sukses per hari (dalam juta Rupiah)</p>
                </div>
                <span class="px-gutter-md py-gutter-xs rounded-full bg-surface-container text-on-surface-variant font-label text-label-sm tabular-nums">
                    {{ $v2['date_range_label'] ?? '' }}
                </span>
            </div>

            <div class="grid grid-cols-7 gap-gutter-md items-end pt-gutter-lg">
                @foreach($v2['weekly_volume'] ?? [] as $day)
                    <div class="flex flex-col items-center gap-gutter-sm">
                        <span class="font-label text-label-sm {{ $day['is_today'] ? 'text-primary font-semibold' : 'text-on-surface-variant' }} tabular-nums">
                            {{ $day['short_value'] }}
                        </span>
                        <div class="w-full bg-surface-container rounded-sm h-32 flex items-end overflow-hidden">
                            <div class="w-full bg-primary rounded-sm transition-all duration-300" style="height: {{ $day['height_pct'] }}%"></div>
                        </div>
                        <span class="font-label text-label-sm {{ $day['is_today'] ? 'text-on-surface font-semibold' : 'text-on-surface-variant' }}">
                            {{ $day['label'] }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Top Services Breakdown --}}
        <div class="h-full bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col justify-between gap-gutter-lg">
            <div class="flex flex-col gap-gutter-xs">
                <h2 class="font-headline text-headline-md text-on-surface">Layanan Teratas</h2>
                <p class="font-label text-label-sm text-on-surface-variant">Porsi transaksi hari ini</p>
            </div>

            <div class="flex flex-col gap-gutter-md">
                @forelse($v2['top_services'] ?? [] as $svc)
                    <div class="flex flex-col gap-gutter-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-label text-label-md text-on-surface">{{ $svc['name'] }}</span>
                            <span class="font-label text-label-md text-on-surface tabular-nums">{{ $svc['pct'] }}%</span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-surface-container overflow-hidden">
                            <div class="h-2 rounded-full bg-primary" style="width: {{ $svc['pct'] }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="py-6 text-center font-label text-label-sm text-on-surface-variant">
                        Belum ada transaksi hari ini.
                    </p>
                @endforelse
            </div>
        </div>
    </section>

    {{-- Recent Transactions Table with Filter Chips & Global Search Integration --}}
    <section aria-label="Transaksi Terbaru"
             x-data="{
                 filter: 'all',
                 search: '',
                 matches(status, text) {
                     const matchStatus = this.filter === 'all' || status === this.filter;
                     const q = this.search.trim().toLowerCase();
                     const matchSearch = !q || text.toLowerCase().includes(q);
                     return matchStatus && matchSearch;
                 }
             }"
             @v2:global-search.window="search = $event.detail"
             class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
        <div class="px-gutter-xl py-gutter-lg border-b border-outline-variant flex flex-wrap items-center justify-between gap-gutter-md">
            <h2 class="font-headline text-headline-md text-on-surface">Transaksi Terbaru</h2>
            <div class="flex items-center gap-gutter-sm" role="tablist" aria-label="Filter status transaksi">
                @foreach(['all' => 'Semua', 'success' => 'Sukses', 'pending' => 'Pending', 'failed' => 'Gagal'] as $key => $label)
                    <button type="button"
                            @click="filter = '{{ $key }}'"
                            :class="filter === '{{ $key }}' ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:text-on-surface'"
                            class="min-h-9 px-gutter-md py-gutter-xs rounded-full font-label text-label-sm transition-colors duration-100">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-surface border-b border-outline-variant">
                        <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">ID Referensi</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Layanan</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Nomor Tujuan</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Nominal</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu</th>
                        <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @forelse($v2['recent_transactions'] ?? [] as $trx)
                        @php
                            $normStatus = in_array($trx['status'], ['pending', 'processing']) ? 'pending' : ($trx['status'] === 'success' ? 'success' : 'failed');
                            $badgeClass = match($normStatus) {
                                'success' => 'bg-success-container text-on-success-container',
                                'pending' => 'bg-accent-container text-on-accent-container',
                                default => 'bg-error-container text-on-error-container',
                            };
                            $badgeLabel = match($normStatus) {
                                'success' => 'Sukses',
                                'pending' => 'Pending',
                                default => 'Gagal',
                            };
                            $searchRow = strtolower($trx['reference_id'].' '.$trx['product_name'].' '.$trx['customer_no']);
                        @endphp
                        <tr x-show="matches('{{ $normStatus }}', '{{ addslashes($searchRow) }}')"
                            class="hover:bg-surface transition-colors duration-100">
                            <td class="px-gutter-xl py-gutter-md font-mono text-mono-md text-on-surface">
                                <a href="{{ route('admin.v2.transactions.show', $trx['id']) }}" class="hover:text-primary hover:underline">
                                    {{ $trx['reference_id'] }}
                                </a>
                            </td>
                            <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface">{{ $trx['product_name'] }}</td>
                            <td class="px-gutter-lg py-gutter-md font-body text-body-md text-on-surface-variant tabular-nums">{{ $trx['customer_no'] }}</td>
                            <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface tabular-nums">{{ $trx['amount_formatted'] }}</td>
                            <td class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant tabular-nums">{{ $trx['time_wib'] }}</td>
                            <td class="px-gutter-xl py-gutter-md text-right">
                                <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full font-label text-label-sm {{ $badgeClass }}">
                                    {{ $badgeLabel }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-gutter-xl py-8 text-center font-label text-label-sm text-on-surface-variant">
                                Belum ada transaksi terbaru.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-admin.v2.layouts.app>
