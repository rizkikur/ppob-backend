<section class="space-y-5" aria-labelledby="transaction-logs-heading">
    <h2 id="transaction-logs-heading" class="text-xl font-semibold text-white">Log transaksi</h2>

    <div class="overflow-hidden rounded-xl border border-slate-700/70 bg-slate-900">
        <div class="border-b border-slate-800 px-5 py-4">
            <h3 class="text-base font-semibold text-white">Log klien</h3>
            <p class="mt-1 text-sm text-slate-400">Request klien dan respons API yang terkait dengan transaksi ini.</p>
        </div>

        <div class="divide-y divide-slate-800">
            @forelse($telemetry['client_logs'] as $log)
                <details class="px-5 py-3" @if($loop->first) open @endif>
                    <summary class="cursor-pointer text-sm leading-6 text-slate-200">
                        <strong>{{ $log->client_name ?: 'Klien' }}</strong>
                        <span class="text-slate-400">{{ $log->client_type === 'b2b_partner' ? 'Partner' : 'Mobile' }} #{{ $log->client_id }} · {{ $log->ip_address }}</span>
                        <span class="ml-2 font-mono">{{ $log->method }} {{ $log->endpoint }}</span>
                        <span class="ml-2 {{ $log->getStatusBadgeClass() }} rounded px-1.5 py-0.5">HTTP {{ $log->http_status }}</span>
                    </summary>
                    <p class="my-2 break-all text-sm text-slate-400">{{ $log->created_at?->format('d M Y H:i:s T') }} · {{ $log->response_time_ms }} ms · Request ID {{ $log->request_id }}</p>
                    @include('admin.transactions.components._log_payload_pair', [
                        'requestLabel' => 'Request klien', 'responseLabel' => 'Respons sistem',
                        'requestPayload' => $log->request_body, 'responsePayload' => $log->response_body,
                    ])
                </details>
            @empty
                <p class="px-5 py-4 text-sm text-slate-400">Belum ada log klien yang dapat dikaitkan dengan transaksi ini.</p>
            @endforelse
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-700/70 bg-slate-900">
        <div class="border-b border-slate-800 px-5 py-4">
            <h3 class="text-base font-semibold text-white">Log supplier</h3>
            <p class="mt-1 text-sm text-slate-400">Panggilan ke supplier dan callback yang tercatat.</p>
        </div>

        <div class="divide-y divide-slate-800">
            @forelse($telemetry['supplier_logs'] as $log)
                <details class="px-5 py-3" @if($loop->first) open @endif>
                    <summary class="cursor-pointer text-sm leading-6 text-slate-200">
                        <strong>{{ $log->provider_slug }}</strong>
                        <span class="ml-2 text-slate-400">{{ $log->isCallback() ? 'Callback masuk' : $log->action }}</span>
                        @if($log->http_status)
                            <span class="ml-2 rounded bg-slate-800 px-1.5 py-0.5">HTTP {{ $log->http_status }}</span>
                        @endif
                    </summary>
                    <p class="mt-2 break-all text-sm text-slate-400">{{ $log->endpoint ? preg_replace('/[?#].*$/', '', $log->endpoint) : 'Endpoint tidak tercatat' }}</p>
                    <p class="mb-2 break-all text-sm text-slate-400">
                        {{ $log->created_at?->format('d M Y H:i:s T') }}
                        @if($log->duration_ms > 0) · {{ $log->duration_ms }} ms @endif
                        @if($log->tracer_id) · Trace {{ $log->tracer_id }} @endif
                    </p>
                    @include('admin.transactions.components._log_payload_pair', [
                        'requestLabel' => $log->isCallback() ? 'Payload callback' : 'Request ke supplier',
                        'responseLabel' => $log->isCallback() ? 'Respons sistem' : 'Respons supplier',
                        'requestPayload' => $log->request_payload, 'responsePayload' => $log->response_payload,
                    ])
                </details>
            @empty
                <p class="px-5 py-4 text-sm text-slate-400">Belum ada panggilan atau callback supplier yang tercatat untuk transaksi ini.</p>
            @endforelse
        </div>
    </div>
</section>
