<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[960px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu &amp; ID Jurnal</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Akun Agen/Klien</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Keterangan &amp; Referensi</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Nominal</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Saldo Akhir</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Sumber Ref</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($mutations as $mut)
                    @php
                        $amtCents = $mut->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money
                            ? $mut->amount_cents->toCents()
                            : (int) $mut->amount_cents;
                        $afterCents = $mut->balance_after_cents instanceof \App\Domain\Shared\ValueObjects\Money
                            ? $mut->balance_after_cents->toCents()
                            : (int) $mut->balance_after_cents;
                        $beforeCents = $mut->type === 'credit'
                            ? ($afterCents - $amtCents)
                            : ($afterCents + $amtCents);
                        $refLabel = strtoupper((string) $mut->reference_type).($mut->reference_id ? ' #'.$mut->reference_id : '');
                        $isTxRef = in_array($mut->reference_type, ['transaction', 'refund'], true) && ! empty($mut->reference_id);
                        $isTopupRef = $mut->reference_type === 'topup' && ! empty($mut->reference_id);
                        $isCredit = $mut->type === 'credit';
                        $journalId = 'JRN-'.str_pad((string) $mut->id, 6, '0', STR_PAD_LEFT);
                        $refTitle = match($mut->reference_type) {
                            'transaction' => 'Transaksi Produk',
                            'topup' => 'Top-Up Saldo',
                            'refund' => 'Refund Transaksi',
                            'adjustment' => 'Penyesuaian Manual',
                            default => ucfirst((string) $mut->reference_type),
                        };
                        $timeFormatted = ($mut->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? '-').' WIB';
                        $amtFormatted = number_format((int) round($amtCents / 100), 0, ',', '.');
                        $afterFormatted = number_format((int) round($afterCents / 100), 0, ',', '.');
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md whitespace-nowrap">
                            <div class="font-mono text-mono-sm font-semibold text-primary">{{ $journalId }}</div>
                            <div class="font-mono text-mono-sm text-on-surface-variant tabular-nums">{{ $timeFormatted }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface font-medium">{{ $mut->user?->name ?? '-' }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant">{{ $mut->user?->phone ?: ($mut->user?->email ?: '-') }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface">{{ $mut->note ?: $refTitle }}</div>
                            <div class="font-mono text-mono-sm text-on-surface-variant">{{ $refTitle }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md font-semibold tabular-nums whitespace-nowrap {{ $isCredit ? 'text-success' : 'text-error' }}">
                            {{ $isCredit ? '+' : '-' }}Rp {{ $amtFormatted }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md text-on-surface font-semibold tabular-nums whitespace-nowrap">
                            Rp {{ $afterFormatted }}
                        </td>
                        <td class="px-gutter-xl py-gutter-md whitespace-nowrap">
                            @if($isTxRef)
                                <a href="{{ route('admin.v2.transactions.show', $mut->reference_id) }}" class="inline-flex items-center gap-1 font-mono text-mono-sm text-primary hover:underline">
                                    <span class="material-symbols-outlined text-label-md">link</span>
                                    <span>{{ $refLabel }}</span>
                                </a>
                            @elseif($isTopupRef)
                                <a href="{{ route('admin.v2.finance.topups.show', $mut->reference_id) }}" class="inline-flex items-center gap-1 font-mono text-mono-sm text-primary hover:underline">
                                    <span class="material-symbols-outlined text-label-md">link</span>
                                    <span>{{ $refLabel }}</span>
                                </a>
                            @else
                                <span class="font-mono text-mono-sm text-on-surface-variant">{{ $refLabel }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Belum ada mutasi ledger pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($mutations->hasPages())
        <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface" data-pagination-links>
            {{ $mutations->links() }}
        </div>
    @endif
</div>
