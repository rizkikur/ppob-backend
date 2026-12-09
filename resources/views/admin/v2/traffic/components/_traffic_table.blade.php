<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[880px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu & Request ID</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Klien</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Method & Endpoint</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">HTTP Status</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Durasi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($logs as $log)
                    @php
                        $statusBadge = $log->http_status < 400
                            ? 'bg-success-container text-on-success-container'
                            : ($log->http_status < 500 ? 'bg-accent-container text-on-accent-container' : 'bg-error-container text-on-error-container');
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md">
                            <div class="font-mono text-mono-md text-on-surface">{{ $log->request_id }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant tabular-nums">{{ $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface">{{ $log->client_name ?? $log->client_type ?? 'Guest' }}</div>
                            <div class="font-mono text-label-sm text-on-surface-variant">{{ $log->ip_address }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <span class="px-1.5 py-0.5 rounded bg-surface-container font-mono text-label-sm text-on-surface mr-1">{{ $log->method }}</span>
                            <span class="font-mono text-label-sm text-on-surface-variant">{{ $log->path }}</span>
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center">
                            <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full font-mono text-label-sm {{ $statusBadge }}">
                                {{ $log->http_status }}
                            </span>
                        </td>
                        <td class="px-gutter-xl py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums">
                            {{ number_format((int) ($log->duration_ms ?? 0), 0, ',', '.') }} ms
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Belum ada log traffic API pada filter ini.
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
