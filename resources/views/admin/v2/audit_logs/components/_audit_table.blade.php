<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[820px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Pelaku (Admin)</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Aksi</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Target</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Alasan / IP</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($logs as $log)
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant tabular-nums">
                            {{ $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface">{{ $log->admin?->name ?? 'System' }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant">{{ $log->admin?->role?->label() ?? '-' }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-mono text-label-sm">
                                {{ $log->action }}
                            </span>
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-mono text-label-sm text-on-surface">
                            {{ $log->target_type ?? '-' }} {{ $log->target_id ? '#'.$log->target_id : '' }}
                        </td>
                        <td class="px-gutter-xl py-gutter-md">
                            <div class="font-label text-label-md text-on-surface">{{ $log->reason ?? '-' }}</div>
                            <div class="font-mono text-label-sm text-on-surface-variant">{{ $log->ip_address ?? '-' }}</div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Belum ada catatan audit log.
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
