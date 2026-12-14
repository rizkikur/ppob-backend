<div class="flex flex-col gap-gutter-lg transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    {{-- Summary Strip (4 Cards, Stitch Transaksi) --}}
    <section aria-label="Ringkasan Filter Aktif" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-md items-stretch">
        <div class="bg-surface-card border border-outline-variant rounded-md px-gutter-lg py-gutter-md flex items-center justify-between">
            <span class="font-label text-label-sm text-on-surface-variant">Total Data</span>
            <span class="font-label text-label-md text-on-surface tabular-nums">{{ number_format($txSummary['count'] ?? 0, 0, ',', '.') }} transaksi</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-md px-gutter-lg py-gutter-md flex items-center justify-between">
            <span class="font-label text-label-sm text-on-surface-variant">Total Omzet</span>
            <span class="font-label text-label-md text-on-surface tabular-nums">Rp {{ number_format($txSummary['total_sell_rupiah'] ?? 0, 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-md px-gutter-lg py-gutter-md flex items-center justify-between">
            <span class="font-label text-label-sm text-on-surface-variant">Total HPP</span>
            <span class="font-label text-label-md text-on-surface tabular-nums">Rp {{ number_format($txSummary['total_hpp_rupiah'] ?? 0, 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-md px-gutter-lg py-gutter-md flex items-center justify-between">
            <span class="font-label text-label-sm text-on-surface-variant">Total Profit</span>
            @php $totalProfit = (int) ($txSummary['total_profit_rupiah'] ?? 0); @endphp
            <span class="font-label text-label-md {{ $totalProfit >= 0 ? 'text-success' : 'text-error' }} tabular-nums">
                {{ $totalProfit >= 0 ? '+' : '-' }}Rp {{ number_format(abs($totalProfit), 0, ',', '.') }}
            </span>
        </div>
    </section>

    {{-- Horizontally Scrollable Transactions Table (13 Stitch Columns) --}}
    <section aria-label="Daftar Transaksi" class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[1280px]">
                <thead>
                    <tr class="bg-surface border-b border-outline-variant">
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">ID Transaksi</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">Tanggal</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">Nama Klien</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">No. Pelanggan</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">Produk</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">Kode</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">Supplier</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">SN</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant text-right whitespace-nowrap">HPP</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant text-right whitespace-nowrap">Harga Jual</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant text-right whitespace-nowrap">Profit</th>
                        <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant text-center whitespace-nowrap">Status</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @forelse($transactions as $trx)
                        @php
                            $badgeClass = match($trx->status) {
                                'success' => 'bg-success-container text-on-success-container',
                                'pending', 'processing' => 'bg-accent-container text-on-accent-container',
                                'refunded' => 'bg-surface-container text-on-surface-variant',
                                default => 'bg-error-container text-on-error-container',
                            };
                            $statusLabel = match($trx->status) {
                                'success' => 'Sukses',
                                'pending' => 'Pending',
                                'processing' => 'Diproses',
                                'refunded' => 'Refund',
                                default => 'Gagal',
                            };
                            $hppRupiah = $trx->amount_cents ? (int) round($trx->amount_cents->toCents() / 100) : 0;
                            $sellRupiah = $trx->sell_price_cents ? (int) round($trx->sell_price_cents->toCents() / 100) : 0;
                            $profitRupiah = $sellRupiah - $hppRupiah;
                            $sn = $trx->provider_response['sn'] ?? $trx->provider_response['serial_number'] ?? '-';
                        @endphp
                        <tr class="hover:bg-surface transition-colors duration-100">
                            <td class="px-gutter-lg py-gutter-md font-mono text-label-sm text-on-surface whitespace-nowrap">
                                <a href="{{ route('admin.v2.transactions.show', ['transaction' => $trx, 'list' => $listContext]) }}" class="hover:text-primary hover:underline font-medium">
                                    {{ $trx->reference_no ?? ('TRX-'.$trx->id) }}
                                </a>
                            </td>
                            <td class="px-gutter-md py-gutter-md font-mono text-label-sm text-on-surface-variant tabular-nums whitespace-nowrap">
                                {{ $trx->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-' }}
                            </td>
                            <td class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface whitespace-nowrap">
                                {{ $trx->partner?->name ?? $trx->user?->name ?? 'Fill Bill App' }}
                            </td>
                            <td class="px-gutter-md py-gutter-md font-mono text-label-sm text-on-surface-variant tabular-nums whitespace-nowrap">
                                {{ $trx->customer_number ?? '-' }}
                            </td>
                            <td class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface whitespace-nowrap">
                                {{ $trx->product?->name ?? '-' }}
                            </td>
                            <td class="px-gutter-md py-gutter-md font-mono text-label-sm text-primary whitespace-nowrap">
                                {{ $trx->product?->sku_code ?? '-' }}
                            </td>
                            <td class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface whitespace-nowrap">
                                {{ $trx->supplier?->name ?? $trx->product?->provider?->name ?? '-' }}
                            </td>
                            <td class="px-gutter-md py-gutter-md whitespace-nowrap" x-data="{ copied: false }">
                                @if(is_string($sn) && $sn !== '' && $sn !== '-')
                                    <div class="flex items-center gap-gutter-xs">
                                        <span class="font-mono text-label-sm text-on-surface-variant max-w-36 truncate" title="{{ $sn }}">{{ $sn }}</span>
                                        <button type="button"
                                                @click="navigator.clipboard?.writeText(@js($sn)); copied = true; setTimeout(() => copied = false, 1500)"
                                                class="w-7 h-7 rounded-sm text-on-surface-variant hover:bg-surface-container hover:text-primary flex items-center justify-center shrink-0 transition-colors"
                                                title="Salin SN">
                                            <span class="material-symbols-outlined text-label-md" x-text="copied ? 'check' : 'content_copy'">content_copy</span>
                                        </button>
                                    </div>
                                @else
                                    <span class="font-mono text-label-sm text-on-surface-variant">-</span>
                                @endif
                            </td>
                            <td class="px-gutter-md py-gutter-md text-right font-mono text-label-sm text-on-surface-variant tabular-nums whitespace-nowrap">
                                Rp {{ number_format($hppRupiah, 0, ',', '.') }}
                            </td>
                            <td class="px-gutter-md py-gutter-md text-right font-mono text-label-sm text-on-surface tabular-nums whitespace-nowrap">
                                Rp {{ number_format($sellRupiah, 0, ',', '.') }}
                            </td>
                            <td class="px-gutter-md py-gutter-md text-right font-mono text-label-sm {{ $profitRupiah >= 0 ? 'text-success' : 'text-error' }} tabular-nums whitespace-nowrap">
                                {{ $profitRupiah >= 0 ? '+' : '-' }}Rp {{ number_format(abs($profitRupiah), 0, ',', '.') }}
                            </td>
                            <td class="px-gutter-md py-gutter-md text-center whitespace-nowrap">
                                <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full font-label text-label-sm {{ $badgeClass }}">
                                    {{ $statusLabel }}
                                </span>
                            </td>
                            <td class="px-gutter-lg py-gutter-md text-right whitespace-nowrap">
                                <a href="{{ route('admin.v2.transactions.show', ['transaction' => $trx, 'list' => $listContext]) }}"
                                   class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface transition-colors">
                                    Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                                Tidak ada transaksi yang cocok dengan filter saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($transactions->hasPages())
            <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface" data-pagination-links>
                {{ $transactions->links() }}
            </div>
        @endif
    </section>
</div>
