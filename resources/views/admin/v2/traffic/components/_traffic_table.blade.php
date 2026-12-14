<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[960px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu & Request ID</th>
                    <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                    <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant">Method & Endpoint</th>
                    <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant">Client</th>
                    <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant">IP & User-Agent</th>
                    <th class="px-gutter-md py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Durasi</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($logs as $log)
                    @php
                        $statusBadge = $log->http_status < 400
                            ? 'bg-success-container text-on-success-container'
                            : ($log->http_status < 500 ? 'bg-accent-container text-on-accent-container' : 'bg-error-container text-on-error-container');
                        $latencyMs = (int) ($log->response_time_ms ?? 0);
                        $latencyColor = $latencyMs > 1500
                            ? 'text-error font-bold'
                            : ($latencyMs > 500 ? 'text-accent' : 'text-success');
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-lg py-gutter-md whitespace-nowrap">
                            <div class="font-mono text-mono-md text-on-surface">{{ $log->request_id }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant tabular-nums">{{ $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</div>
                        </td>
                        <td class="px-gutter-md py-gutter-md text-center whitespace-nowrap">
                            <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full font-mono text-label-sm {{ $statusBadge }}">
                                {{ $log->http_status }}
                            </span>
                        </td>
                        <td class="px-gutter-md py-gutter-md">
                            <div class="flex items-center gap-gutter-xs">
                                <span class="px-1.5 py-0.5 rounded bg-surface-container font-mono text-label-sm font-semibold text-on-surface shrink-0">{{ $log->method }}</span>
                                <span class="font-mono text-label-sm text-on-surface truncate max-w-[280px]" title="{{ $log->endpoint }}">{{ $log->endpoint }}</span>
                            </div>
                            @if($log->route_name)
                                <div class="font-mono text-[11px] text-on-surface-variant mt-0.5">route: {{ $log->route_name }}</div>
                            @endif
                        </td>
                        <td class="px-gutter-md py-gutter-md whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-surface-container font-label text-[11px] font-medium text-on-surface-variant">
                                {{ $log->client_type ?? 'public_guest' }}
                            </span>
                            @if($log->client_name)
                                <div class="font-label text-label-sm text-on-surface mt-0.5 truncate max-w-[140px]" title="{{ $log->client_name }}">{{ $log->client_name }}</div>
                            @endif
                        </td>
                        <td class="px-gutter-md py-gutter-md whitespace-nowrap">
                            <div class="font-mono text-label-sm text-on-surface">{{ $log->ip_address }}</div>
                            <div class="font-label text-[11px] text-on-surface-variant truncate max-w-[180px]" title="{{ $log->user_agent }}">
                                {{ $log->user_agent ?: 'Unknown User-Agent' }}
                            </div>
                        </td>
                        <td class="px-gutter-md py-gutter-md text-right font-mono text-mono-md tabular-nums whitespace-nowrap {{ $latencyColor }}">
                            {{ number_format($latencyMs, 0, ',', '.') }} ms
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center whitespace-nowrap">
                            <button type="button"
                                    @click="showDetail({{ \Illuminate\Support\Js::from($log) }})"
                                    class="min-h-8 px-gutter-sm py-1 rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-1 transition-colors">
                                <span class="material-symbols-outlined text-label-lg text-primary">visibility</span>
                                <span>Detail</span>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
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
