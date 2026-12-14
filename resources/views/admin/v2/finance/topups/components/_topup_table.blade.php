<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[820px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Ref / Waktu</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Pengguna</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Metode</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Nominal</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($topups as $topup)
                    @php
                        $badgeClass = match($topup->displayStatus(now())) {
                            'paid' => 'bg-success-container text-on-success-container',
                            'pending' => 'bg-accent-container text-on-accent-container',
                            default => 'bg-error-container text-on-error-container',
                        };
                        $amountFormatted = $topup->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money
                            ? $topup->amount_cents->format()
                            : 'Rp '.number_format((int) round(((int) $topup->amount_cents) / 100), 0, ',', '.');
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md">
                            <div class="font-mono text-mono-md text-on-surface">{{ $topup->gateway_ref ?? 'TOPUP-#'.$topup->id }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant">{{ $topup->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface">{{ $topup->user?->name ?? '-' }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant">{{ $topup->user?->phone ?? '-' }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface-variant uppercase">
                            {{ $topup->isManualTransfer() ? 'Transfer Manual' : ($topup->payment_gateway ?: 'Gateway') }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right tabular-nums">
                            @if($topup->isManualTransfer() && $topup->unique_code !== null)
                                <div class="font-mono text-mono-md font-semibold text-primary">{{ \App\Domain\Shared\ValueObjects\Money::fromCents($topup->expectedTransferCents())->format() }}</div>
                                <div class="font-label text-label-sm text-on-surface-variant">Pokok {{ $amountFormatted }} &middot; Kode {{ $topup->formattedUniqueCode() }}</div>
                            @else
                                <div class="font-mono text-mono-md text-on-surface">{{ $amountFormatted }}</div>
                            @endif
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center">
                            <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                                <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full font-label text-label-sm uppercase {{ $badgeClass }}">
                                    {{ $topup->requiresReconciliation() ? 'Dalam Rekonsiliasi' : $topup->displayStatus(now()) }}
                                </span>
                                @if($topup->hasProof())
                                    <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">
                                        Ada Bukti
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="px-gutter-xl py-gutter-md text-right">
                            <a href="{{ route('admin.v2.finance.topups.show', $topup) }}"
                               class="inline-flex items-center gap-1 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface transition-colors">
                                <span class="material-symbols-outlined text-title-sm">visibility</span>
                                <span>Periksa</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Tidak ada permintaan top-up yang cocok.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($topups->hasPages())
        <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface" data-pagination-links>
            {{ $topups->links() }}
        </div>
    @endif
</div>
