<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[980px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu &amp; ID Log</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Tipe Perubahan</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Target &amp; Detail Perubahan</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Alasan Perubahan</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Inisiator</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($logs as $log)
                    @php
                        $logId = 'LOG-PRC-'.($log->created_at?->format('Ymd') ?? now()->format('Ymd')).'-'.str_pad((string) $log->id, 4, '0', STR_PAD_LEFT);
                        $actionLabel = match($log->action) {
                            'product.tier_prices_update' => 'Update Matriks Tier',
                            'product.bulk_price_adjustment' => 'Penyesuaian Massal',
                            'product.update' => 'Update Info / HPP',
                            'product.create' => 'Produk Baru',
                            'partner.pricing_update' => 'Override Partner',
                            default => $log->action,
                        };
                        $changesSummary = is_array($log->changes)
                            ? collect($log->changes)->map(function ($v, $k) {
                                return is_scalar($v) ? "{$k}: {$v}" : "{$k}: ".json_encode($v);
                            })->take(3)->implode(' • ')
                            : '-';
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md whitespace-nowrap">
                            <div class="font-mono text-mono-sm font-semibold text-primary">{{ $logId }}</div>
                            <div class="font-mono text-mono-sm text-on-surface-variant tabular-nums">{{ $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md whitespace-nowrap">
                            <span class="inline-flex items-center px-gutter-sm py-0.5 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm font-medium">
                                {{ $actionLabel }}
                            </span>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-mono text-mono-sm text-on-surface font-medium">{{ class_basename((string) $log->target_type) }} #{{ $log->target_id }}</div>
                            <div class="font-mono text-[11px] text-on-surface-variant truncate max-w-sm" title="{{ $changesSummary }}">{{ $changesSummary }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-body text-label-sm text-on-surface max-w-xs">
                            {{ $log->reason ?: '-' }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md whitespace-nowrap">
                            <div class="font-label text-label-md text-on-surface font-medium">{{ $log->admin?->name ?? 'System' }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant">{{ $log->admin?->email ?? '-' }}</div>
                        </td>
                        <td class="px-gutter-xl py-gutter-md text-center whitespace-nowrap">
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-success-container text-on-success-container font-mono text-[10px] font-semibold">
                                <span class="material-symbols-outlined text-[12px]">verified_user</span>
                                <span>TERCATAT</span>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Belum ada riwayat perubahan harga.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($logs->hasPages())
        <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface" data-pagination-links>
            {{ $logs->links() }}
        </div>
    @endif
</div>
