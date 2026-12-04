@php
    $transactionsLocal = (int) ($summary->transactions_local ?? 0);
    $transactionsSupplier = (int) ($summary->transactions_supplier ?? 0);
    $discrepancyCount = (int) ($summary->discrepancy_count ?? 0);
    $discrepancyAmountCents = (int) ($summary->discrepancy_amount_cents ?? 0);
    $cleanProviderCount = (int) ($summary->clean_provider_count ?? 0);
    $typeLabels = [
        'missing_local' => 'Tidak ada di Fill Bill',
        'missing_supplier' => 'Tidak ada di laporan supplier',
        'amount_mismatch' => 'Selisih nominal',
        'status_mismatch' => 'Selisih status',
    ];
    $resolutionLabels = [
        'unresolved' => 'Perlu ditinjau',
        'resolved_manual' => 'Selesai manual',
        'resolved_auto' => 'Selesai otomatis',
        'ignored' => 'Diabaikan',
    ];
@endphp

<x-admin.v2.layouts.app title="Rekonsiliasi Provider" pageTitle="Keuangan &mdash; Rekonsiliasi Provider" pageSubtitle="Cocokkan transaksi Fill Bill dengan laporan settlement supplier.">
    @include('admin.v2.finance.components._subnav')
    @include('admin.v2.finance.reconciliation._tabs')

    <section class="grid grid-cols-1 gap-gutter-md sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan rekonsiliasi settlement">
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <p class="font-label text-label-sm text-on-surface-variant">Transaksi Fill Bill</p>
            <p class="mt-gutter-sm font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($transactionsLocal, 0, ',', '.') }}</p>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Transaksi pada laporan terpilih</p>
        </article>
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <p class="font-label text-label-sm text-on-surface-variant">Transaksi versi supplier</p>
            <p class="mt-gutter-sm font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($transactionsSupplier, 0, ',', '.') }}</p>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Jumlah menurut laporan settlement</p>
        </article>
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <p class="font-label text-label-sm text-on-surface-variant">Kasus selisih</p>
            <p class="mt-gutter-sm font-headline text-headline-lg {{ $discrepancyCount > 0 ? 'text-error' : 'text-success' }} tabular-nums">{{ number_format($discrepancyCount, 0, ',', '.') }}</p>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">{{ number_format($cleanProviderCount, 0, ',', '.') }} laporan provider berstatus bersih</p>
        </article>
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <p class="font-label text-label-sm text-on-surface-variant">Nilai selisih tercatat</p>
            <p class="mt-gutter-sm font-headline text-headline-lg {{ $discrepancyAmountCents !== 0 ? 'text-error' : 'text-success' }} tabular-nums">Rp {{ number_format((int) round($discrepancyAmountCents / 100), 0, ',', '.') }}</p>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Sesuai ringkasan laporan supplier</p>
        </article>
    </section>

    @if(!$hasReports)
        <aside class="flex items-start gap-gutter-md rounded-lg border border-amber-300 bg-amber-50 p-gutter-lg text-amber-950" role="status">
            <span class="material-symbols-outlined shrink-0">info</span>
            <div>
                <p class="font-label text-label-md font-semibold">Belum ada laporan settlement</p>
                <p class="mt-1 font-label text-label-sm">Halaman ini membaca hasil dari tabel laporan rekonsiliasi. Integrasi atau impor laporan supplier belum tersedia, jadi belum ada data settlement untuk dicocokkan.</p>
            </div>
        </aside>
    @endif

    <section x-data="{ ...asyncExport('{{ route('admin.v2.exports.async', 'reconciliation') }}') }"
             class="overflow-hidden rounded-lg border border-outline-variant bg-surface-card">
        <div class="border-b border-outline-variant p-gutter-lg">
            <div class="flex flex-wrap items-start justify-between gap-gutter-md">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">Kasus selisih settlement</h2>
                    <p class="mt-1 font-label text-label-sm text-on-surface-variant">Bandingkan referensi, nominal, dan status transaksi Fill Bill terhadap laporan supplier.</p>
                </div>
                <span class="rounded-full bg-surface-container px-gutter-md py-gutter-xs font-mono text-mono-sm text-on-surface-variant">
                    {{ $reportDate ? \Illuminate\Support\Carbon::parse($reportDate)->format('d M Y') : 'Belum ada periode' }}
                </span>
            </div>

            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.finance.reconciliation.index') }}" class="mt-gutter-lg grid grid-cols-1 items-end gap-gutter-md sm:grid-cols-2 xl:grid-cols-5">
                <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">
                    Supplier
                    <select name="provider_id" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                        <option value="">Semua supplier</option>
                        @foreach($providers as $provider)
                            <option value="{{ $provider->id }}" @selected(($filters['provider_id'] ?? '') == $provider->id)>{{ $provider->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">
                    Tanggal laporan
                    <input type="date" name="report_date" value="{{ $reportDate }}" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                </label>
                <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">
                    Status tindak lanjut
                    <select name="resolution" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                        <option value="">Semua status</option>
                        @foreach($resolutionLabels as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['resolution'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant xl:col-span-2">
                    Cari referensi / supplier
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Referensi transaksi, supplier..." class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface placeholder:text-on-surface-variant">
                </label>
                <div class="flex flex-wrap items-center gap-gutter-sm sm:col-span-2 xl:col-span-5">
                    <button type="submit" class="inline-flex min-h-10 items-center gap-gutter-sm rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary hover:opacity-90">
                        <span class="material-symbols-outlined text-title-sm">filter_alt</span>Terapkan filter
                    </button>
                    <button type="button"
                            @click="startAsyncExport()"
                            :disabled="isExporting"
                            class="inline-flex min-h-10 items-center gap-gutter-sm rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 px-gutter-lg font-label text-label-sm text-on-surface">
                        <span class="material-symbols-outlined text-title-sm text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                        <span x-text="isExporting ? 'Memproses Export...' : 'Export CSV'">Export CSV</span>
                    </button>
                    <a href="{{ route('admin.v2.finance.reconciliation.index') }}" class="inline-flex min-h-10 items-center rounded-md border border-outline px-gutter-lg font-label text-label-sm text-on-surface hover:bg-surface-container">Reset</a>
                </div>
            </form>
        </div>

        <div x-show="activeExportJob" x-cloak class="p-gutter-lg border-b border-outline-variant">
            <x-admin.v2.async-export-banner />
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[1050px] border-collapse text-left">
                <thead>
                    <tr class="border-b border-outline-variant bg-surface text-label-sm text-on-surface-variant">
                        <th class="px-gutter-lg py-gutter-md">Transaksi / Supplier</th>
                        <th class="px-gutter-lg py-gutter-md">Catatan Fill Bill</th>
                        <th class="px-gutter-lg py-gutter-md">Laporan supplier</th>
                        <th class="px-gutter-lg py-gutter-md">Jenis selisih</th>
                        <th class="px-gutter-lg py-gutter-md">Tindak lanjut</th>
                        <th class="px-gutter-lg py-gutter-md text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @forelse($discrepancies as $item)
                        @php
                            $resolution = $item->resolution;
                            $isUnresolved = $resolution === 'unresolved';
                        @endphp
                        <tr class="align-top hover:bg-surface transition-colors">
                            <td class="px-gutter-lg py-gutter-md">
                                <p class="font-mono text-mono-sm font-semibold text-primary">{{ $item->transaction_reference ?: ($item->supplier_ref ?: 'Tanpa referensi') }}</p>
                                <p class="mt-1 font-label text-label-sm font-medium text-on-surface">{{ $item->provider_name }} <span class="font-mono text-on-surface-variant">({{ $item->provider_code }})</span></p>
                                @if($item->supplier_ref && $item->transaction_reference)
                                    <p class="mt-1 font-mono text-mono-sm text-on-surface-variant">Ref supplier: {{ $item->supplier_ref }}</p>
                                @endif
                            </td>
                            <td class="px-gutter-lg py-gutter-md">
                                <p class="font-mono text-mono-sm text-on-surface">{{ $item->local_amount_cents !== null ? 'Rp '.number_format((int) round($item->local_amount_cents / 100), 0, ',', '.') : 'Tidak ditemukan' }}</p>
                                <p class="mt-1 font-label text-label-sm text-on-surface-variant">Status: {{ $item->local_status ?: '-' }}</p>
                            </td>
                            <td class="px-gutter-lg py-gutter-md">
                                <p class="font-mono text-mono-sm text-on-surface">{{ $item->supplier_amount_cents !== null ? 'Rp '.number_format((int) round($item->supplier_amount_cents / 100), 0, ',', '.') : 'Tidak ditemukan' }}</p>
                                <p class="mt-1 font-label text-label-sm text-on-surface-variant">Status: {{ $item->supplier_status ?: '-' }}</p>
                            </td>
                            <td class="px-gutter-lg py-gutter-md">
                                <span class="inline-flex rounded-full bg-amber-100 px-gutter-sm py-gutter-xs font-label text-label-sm font-medium text-amber-900">{{ $typeLabels[$item->discrepancy_type] ?? $item->discrepancy_type }}</span>
                            </td>
                            <td class="px-gutter-lg py-gutter-md">
                                <span class="inline-flex rounded-full px-gutter-sm py-gutter-xs font-label text-label-sm font-medium {{ $isUnresolved ? 'bg-error-container text-on-error-container' : 'bg-success-container text-on-success-container' }}">{{ $resolutionLabels[$resolution] ?? $resolution }}</span>
                                @if($item->resolution_notes)
                                    <p class="mt-1 max-w-xs text-label-sm text-on-surface-variant">{{ $item->resolution_notes }}</p>
                                @endif
                            </td>
                            <td class="px-gutter-lg py-gutter-md text-right">
                                @if($item->transaction_id)
                                    <a href="{{ route('admin.v2.transactions.show', $item->transaction_id) }}" class="inline-flex min-h-9 items-center gap-1 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container">
                                        <span class="material-symbols-outlined text-title-sm text-primary">visibility</span>Detail
                                    </a>
                                @else
                                    <span class="text-label-sm text-on-surface-variant">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-gutter-lg py-12 text-center">
                                <span class="material-symbols-outlined text-3xl text-on-surface-variant">task_alt</span>
                                <p class="mt-2 font-label text-label-md font-medium text-on-surface">Tidak ada kasus selisih untuk filter ini</p>
                                <p class="mt-1 font-label text-label-sm text-on-surface-variant">Pilih periode lain atau ubah filter supplier dan status.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($discrepancies->hasPages())
            <div class="border-t border-outline-variant px-gutter-lg py-gutter-md">{{ $discrepancies->links() }}</div>
        @endif
    </section>
</x-admin.v2.layouts.app>
