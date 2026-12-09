<div class="grid min-w-0 gap-3 xl:grid-cols-2">
    @foreach([[$requestLabel, $requestPayload], [$responseLabel, $responsePayload]] as [$label, $payload])
        @php($display = \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($payload))
        <div class="min-w-0 rounded-lg border border-slate-800 bg-slate-950 p-3">
            <h4 class="mb-2 text-sm font-medium text-slate-200">{{ $label }}</h4>
            @if($display !== null)
                <pre class="max-h-64 overflow-auto whitespace-pre-wrap break-all text-xs leading-relaxed text-slate-300">{{ $display }}</pre>
            @else
                <p class="text-sm text-slate-400">{{ $payload === null ? 'Payload tidak tercatat.' : 'Payload non-JSON tidak ditampilkan.' }}</p>
            @endif
        </div>
    @endforeach
</div>
