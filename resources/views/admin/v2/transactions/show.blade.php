@php
    $txCode = $transaction->reference_no ?? ('TRX-'.$transaction->id);
    $hppRupiah = $transaction->amount_cents ? (int) round($transaction->amount_cents->toCents() / 100) : 0;
    $sellRupiah = $transaction->sell_price_cents ? (int) round($transaction->sell_price_cents->toCents() / 100) : 0;
    $profitRupiah = $sellRupiah - $hppRupiah;
    $sn = $transaction->provider_response['sn'] ?? $transaction->provider_response['serial_number'] ?? '-';
    $badgeClass = match($transaction->status) {
        'success' => 'bg-success-container text-on-success-container',
        'pending', 'processing' => 'bg-accent-container text-on-accent-container',
        'refunded' => 'bg-surface-container text-on-surface-variant',
        default => 'bg-error-container text-on-error-container',
    };
    $statusLabel = match($transaction->status) {
        'success' => 'Sukses',
        'pending' => 'Pending',
        'processing' => 'Diproses',
        'refunded' => 'Refund',
        default => 'Gagal',
    };
    $slaSeconds = ($transaction->created_at && $transaction->updated_at)
        ? round(max(0, $transaction->created_at->diffInMilliseconds($transaction->updated_at)) / 1000, 1)
        : 0;
    $paymentMethodLabel = $transaction->partner_id ? 'Deposit Mitra B2B' : 'Dompet Saldo Internal';
    $execSupplier = $transaction->supplier ?? $transaction->product?->provider;
    $waReceipt = "*STRUK TRANSAKSI FILL BILL*\n"
        ."Ref: {$txCode}\n"
        ."Tanggal: ".($transaction->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-')." WIB\n"
        ."Produk: ".($transaction->product?->name ?? '-')."\n"
        ."Tujuan: ".($transaction->customer_number ?? '-')."\n"
        ."Status: ".strtoupper($statusLabel)."\n"
        .($sn && $sn !== '-' ? "SN/Token: {$sn}\n" : '')
        ."Total: Rp ".number_format($sellRupiah, 0, ',', '.');
@endphp

<x-admin.v2.layouts.app :title="'Detail Transaksi '.$txCode" :pageTitle="'Detail Transaksi '.$txCode" pageSubtitle="Inspeksi payload integrasi, timeline lifecycle, dan intervensi admin.">
    <div x-data="{ activeLogTab: 'client', showLogs: false, showOverrideModal: false, showRefundModal: false, snCopied: false, idempCopied: false, waCopied: false }"
         class="flex flex-col gap-gutter-xl">

        {{-- Top Breadcrumb & Status Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-gutter-md">
            <a href="{{ route('admin.v2.transactions.index') }}"
               data-no-seamless
               @click.prevent="const indexUrl = '{{ route('admin.v2.transactions.index') }}'; const indexPath = new URL(indexUrl, window.location.origin).pathname; const saved = sessionStorage.getItem('v2_tx_list_url'); let target = indexUrl; if (saved) { try { const u = new URL(saved, window.location.origin); if (u.pathname === indexPath) target = u.href; } catch (e) {} } window.Seamless ? window.Seamless.navigateTo(target) : (window.location.href = target)"
               class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
                <span class="material-symbols-outlined text-title-md">arrow_back</span>
                <span>Kembali ke Daftar Transaksi</span>
            </a>

            <div class="flex flex-wrap items-center gap-gutter-sm">
                <button type="button"
                        @click="navigator.clipboard?.writeText(@js($waReceipt)); waCopied = true; setTimeout(() => waCopied = false, 1800)"
                        class="min-h-9 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs transition-colors">
                    <span class="material-symbols-outlined text-label-lg text-primary" x-text="waCopied ? 'check' : 'content_copy'">content_copy</span>
                    <span x-text="waCopied ? 'Struk Disalin!' : 'Salin Struk WA'">Salin Struk WA</span>
                </button>
                <span class="font-mono text-label-sm text-on-surface-variant">DB #{{ $transaction->id }}</span>
                <span class="inline-flex items-center px-gutter-md py-gutter-xs rounded-full font-label text-label-sm {{ $badgeClass }}">
                    {{ $statusLabel }}
                </span>
            </div>
        </div>

        {{-- 4 KPI Summary Cards (Stitch Detail Transaksi) --}}
        <section aria-label="Ringkasan Finansial & SN" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg items-stretch">
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">Harga Jual</span>
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format($sellRupiah, 0, ',', '.') }}</span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">HPP Supplier</span>
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format($hppRupiah, 0, ',', '.') }}</span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">Profit Bersih</span>
                <span class="font-headline text-headline-lg {{ $profitRupiah >= 0 ? 'text-success' : 'text-error' }} tabular-nums">
                    {{ $profitRupiah >= 0 ? '+' : '-' }}Rp {{ number_format(abs($profitRupiah), 0, ',', '.') }}
                </span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">Serial Number (SN)</span>
                <div class="flex items-center justify-between gap-gutter-sm">
                    <span class="font-mono text-title-md text-on-surface truncate" title="{{ is_string($sn) ? $sn : '-' }}">
                        {{ is_string($sn) && $sn !== '' ? $sn : '-' }}
                    </span>
                    @if(is_string($sn) && $sn !== '' && $sn !== '-')
                        <button type="button"
                                @click="navigator.clipboard?.writeText(@js($sn)); snCopied = true; setTimeout(() => snCopied = false, 1500)"
                                class="w-9 h-9 rounded-md border border-outline-variant hover:bg-surface-container text-on-surface-variant hover:text-primary flex items-center justify-center shrink-0 transition-colors"
                                title="Salin SN">
                            <span class="material-symbols-outlined text-title-md" x-text="snCopied ? 'check' : 'content_copy'">content_copy</span>
                        </button>
                    @endif
                </div>
            </div>
        </section>

        {{-- Main 2-Column Detail Grid --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter-xl items-start">
            {{-- Left Column (2/3): Customer & Operational Info, Upstream Driver, & Integration Logs --}}
            <div class="lg:col-span-2 flex flex-col gap-gutter-xl">
                {{-- Informasi Transaksi & Pelanggan (Stitch + V1 Operational Fields) --}}
                <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
                    <h2 class="font-headline text-headline-md text-on-surface">Informasi Transaksi & Pelanggan</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-lg">
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Nama Klien</span>
                            <span class="font-label text-label-md text-on-surface">{{ $transaction->partner?->name ?? $transaction->user?->name ?? 'Fill Bill App' }}</span>
                        </div>
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">No. Pelanggan / Tujuan</span>
                            <span class="font-mono text-mono-md text-on-surface tabular-nums">{{ $transaction->customer_number ?? '-' }}</span>
                        </div>
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Metode Pembayaran</span>
                            <span class="font-label text-label-md text-on-surface">{{ $paymentMethodLabel }}</span>
                        </div>
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Jalur Eksekusi</span>
                            <div>
                                @if($transaction->is_failover)
                                    <span class="inline-flex items-center gap-1 px-gutter-sm py-0.5 rounded-full bg-accent-container text-on-accent-container font-label text-label-sm">
                                        Failover Route
                                    </span>
                                    @if($transaction->originalSupplier)
                                        <span class="block mt-1 font-label text-label-sm text-on-surface-variant">Dari {{ $transaction->originalSupplier->name }}</span>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 px-gutter-sm py-0.5 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">
                                        Primary Route
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="sm:col-span-2 flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Idempotency Key</span>
                            <div class="flex items-center gap-gutter-xs">
                                <span class="font-mono text-label-sm text-on-surface truncate" title="{{ $transaction->idempotency_key ?? '-' }}">
                                    {{ $transaction->idempotency_key ?? '-' }}
                                </span>
                                @if($transaction->idempotency_key)
                                    <button type="button"
                                            @click="navigator.clipboard?.writeText(@js($transaction->idempotency_key)); idempCopied = true; setTimeout(() => idempCopied = false, 1500)"
                                            class="w-7 h-7 rounded-sm text-on-surface-variant hover:bg-surface-container hover:text-primary flex items-center justify-center shrink-0 transition-colors"
                                            title="Salin Idempotency Key">
                                        <span class="material-symbols-outlined text-label-md" x-text="idempCopied ? 'check' : 'content_copy'">content_copy</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Produk & Upstream Driver --}}
                <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
                    <h2 class="font-headline text-headline-md text-on-surface">Produk & Upstream Driver</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-gutter-lg">
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Produk & Kode SKU</span>
                            <span class="font-label text-label-md text-on-surface">{{ $transaction->product?->name ?? '-' }}</span>
                            <span class="font-mono text-label-sm text-primary">{{ $transaction->product?->sku_code ?? '-' }}</span>
                        </div>
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Operator & Kategori</span>
                            <span class="font-label text-label-md text-on-surface">{{ $transaction->product?->operator?->name ?? '-' }}</span>
                            <span class="font-label text-label-sm text-on-surface-variant">{{ $transaction->product?->category?->name ?? '-' }}</span>
                        </div>
                        <div class="flex flex-col gap-gutter-xs">
                            <span class="font-label text-label-sm text-on-surface-variant">Supplier & Upstream Driver</span>
                            <span class="font-label text-label-md text-on-surface">{{ $execSupplier?->name ?? '-' }}</span>
                            <span class="font-mono text-label-sm text-on-surface-variant">Driver: {{ $execSupplier?->driver ?? $execSupplier?->code ?? '-' }}</span>
                        </div>
                        <div class="sm:col-span-2 lg:col-span-3 flex flex-col gap-gutter-xs pt-gutter-sm border-t border-outline-variant">
                            <span class="font-label text-label-sm text-on-surface-variant">Provider Reference ID</span>
                            <span class="font-mono text-mono-md text-on-surface">{{ $transaction->provider_ref ?? '-' }}</span>
                        </div>
                        @if($transaction->failure_reason)
                            <div class="sm:col-span-2 lg:col-span-3 p-gutter-md rounded-md bg-error-container text-on-error-container font-label text-label-sm">
                                <strong>Alasan Gagal / Catatan:</strong> {{ $transaction->failure_reason }}
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Log Integrasi & Debug (Collapsible by default untuk UX mobile, 2 Tab Kronologis) --}}
                <section class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
                    <div class="px-gutter-xl py-gutter-lg flex flex-wrap items-center justify-between gap-gutter-md"
                         :class="showLogs ? 'border-b border-outline-variant' : ''">
                        <div class="flex items-center gap-gutter-sm">
                            <h2 class="font-headline text-headline-md text-on-surface">Log Integrasi & Debug</h2>
                            <span class="px-gutter-sm py-0.5 rounded-full bg-surface-container text-on-surface-variant font-mono text-label-sm">
                                {{ collect($telemetry['client_logs'] ?? [])->count() + collect($telemetry['supplier_logs'] ?? [])->count() }} Log
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-gutter-sm">
                            <div x-show="showLogs" x-cloak class="flex flex-wrap items-center gap-gutter-xs" role="tablist">
                                <button type="button"
                                        @click="activeLogTab = 'client'"
                                        :class="activeLogTab === 'client' ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:text-on-surface'"
                                        class="min-h-9 px-gutter-md py-gutter-xs rounded-full font-label text-label-sm transition-colors">
                                    Request Klien
                                </button>
                                <button type="button"
                                        @click="activeLogTab = 'supplier'"
                                        :class="activeLogTab === 'supplier' ? 'bg-primary text-on-primary' : 'bg-surface-container text-on-surface-variant hover:text-on-surface'"
                                        class="min-h-9 px-gutter-md py-gutter-xs rounded-full font-label text-label-sm transition-colors">
                                    Request Supplier
                                </button>
                            </div>

                            <button type="button"
                                    @click="showLogs = !showLogs"
                                    :aria-expanded="showLogs"
                                    class="min-h-9 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface hover:bg-surface-container text-on-surface font-label text-label-sm inline-flex items-center gap-gutter-xs transition-colors">
                                <span class="material-symbols-outlined text-title-md text-primary transition-transform duration-150"
                                      :class="showLogs ? 'rotate-180' : ''">expand_more</span>
                                <span x-text="showLogs ? 'Sembunyikan Log' : 'Tampilkan Log'">Tampilkan Log</span>
                            </button>
                        </div>
                    </div>

                    @php
                        $clientLogs = collect($telemetry['client_logs'] ?? [])->sortBy('id');
                        $supplierLogs = collect($telemetry['supplier_logs'] ?? [])->sortBy('id');
                        $webhookDeliveries = collect($transaction->webhookDeliveries ?? [])->sortBy('id');
                    @endphp

                    <div x-show="showLogs" x-cloak x-transition.opacity.duration.150ms class="p-gutter-xl bg-surface flex flex-col gap-gutter-md">
                        {{-- Tab 1: Request Klien ([IN] Request, [OUT] Response BE, [CALLBACK] Callback BE) --}}
                        <div x-show="activeLogTab === 'client'" class="flex flex-col gap-gutter-md">
                            @forelse($clientLogs as $cLog)
                                <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                    <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex flex-wrap items-center gap-gutter-sm">
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $cLog->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                        <span class="px-2 py-0.5 rounded bg-primary-container text-on-primary-container font-mono text-label-sm font-semibold">[IN]</span>
                                        <span class="font-label text-label-sm text-on-surface">Request Klien ({{ $cLog->method }} {{ $cLog->endpoint }})</span>
                                    </div>
                                    <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($cLog->request_body) ?? '{}' }}</pre>
                                </div>

                                <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                    <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex flex-wrap items-center gap-gutter-sm">
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $cLog->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                        <span class="px-2 py-0.5 rounded bg-success-container text-on-success-container font-mono text-label-sm font-semibold">[OUT]</span>
                                        <span class="font-label text-label-sm text-on-surface">Response BE ke Klien (HTTP {{ $cLog->http_status }} • {{ $cLog->duration_ms ?? 0 }}ms)</span>
                                    </div>
                                    <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($cLog->response_body) ?? '{}' }}</pre>
                                </div>
                            @empty
                                <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                    <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex items-center gap-gutter-sm">
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $transaction->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                        <span class="px-2 py-0.5 rounded bg-primary-container text-on-primary-container font-mono text-label-sm font-semibold">[IN]</span>
                                        <span class="font-label text-label-sm text-on-surface">Request Klien</span>
                                    </div>
                                    <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ json_encode([
                                        'reference_no' => $txCode,
                                        'user_id' => $transaction->user_id,
                                        'partner' => $transaction->partner?->code,
                                        'sku_code' => $transaction->product?->sku_code,
                                        'customer_number' => $transaction->customer_number,
                                        'idempotency_key' => $transaction->idempotency_key,
                                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                </div>

                                <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                    <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex items-center gap-gutter-sm">
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $transaction->updated_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                        <span class="px-2 py-0.5 rounded bg-success-container text-on-success-container font-mono text-label-sm font-semibold">[OUT]</span>
                                        <span class="font-label text-label-sm text-on-surface">Response BE ke Klien</span>
                                    </div>
                                    <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ json_encode([
                                        'status' => strtoupper($transaction->status),
                                        'reference_no' => $txCode,
                                        'sn' => $sn,
                                        'sell_price_rupiah' => $sellRupiah,
                                        'sla_seconds' => $slaSeconds,
                                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                </div>
                            @endforelse

                            @foreach($webhookDeliveries as $wh)
                                <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                    <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex flex-wrap items-center gap-gutter-sm">
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $wh->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                        <span class="px-2 py-0.5 rounded bg-accent-container text-on-accent-container font-mono text-label-sm font-semibold">[CALLBACK]</span>
                                        <span class="font-label text-label-sm text-on-surface">Callback BE ke Klien (HTTP {{ $wh->http_status ?? '-' }})</span>
                                    </div>
                                    <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($wh->payload) ?? '{}' }}</pre>
                                </div>
                            @endforeach
                        </div>

                        {{-- Tab 2: Request Supplier ([OUT] Request ke Supplier, [IN] Response Supplier, [CALLBACK] Callback Supplier) --}}
                        <div x-show="activeLogTab === 'supplier'" x-cloak class="flex flex-col gap-gutter-md">
                            @forelse($supplierLogs as $sLog)
                                @if($sLog->direction === 'INCOMING_CALLBACK')
                                    <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                        <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex flex-wrap items-center gap-gutter-sm">
                                            <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $sLog->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                            <span class="px-2 py-0.5 rounded bg-accent-container text-on-accent-container font-mono text-label-sm font-semibold">[CALLBACK]</span>
                                            <span class="font-label text-label-sm text-on-surface">Callback Supplier ({{ strtoupper($sLog->provider_slug) }} • {{ $sLog->action }})</span>
                                        </div>
                                        <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($sLog->request_payload ?? $sLog->response_payload) ?? '{}' }}</pre>
                                    </div>
                                @else
                                    <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                        <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex flex-wrap items-center gap-gutter-sm">
                                            <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $sLog->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                            <span class="px-2 py-0.5 rounded bg-primary-container text-on-primary-container font-mono text-label-sm font-semibold">[OUT]</span>
                                            <span class="font-label text-label-sm text-on-surface">Request ke Supplier ({{ strtoupper($sLog->provider_slug) }} • {{ $sLog->action }})</span>
                                        </div>
                                        <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($sLog->request_payload) ?? '{}' }}</pre>
                                    </div>

                                    @if(!empty($sLog->response_payload))
                                        <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                            <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex flex-wrap items-center gap-gutter-sm">
                                                <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $sLog->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                                <span class="px-2 py-0.5 rounded bg-success-container text-on-success-container font-mono text-label-sm font-semibold">[IN]</span>
                                                <span class="font-label text-label-sm text-on-surface">Response dari Supplier (HTTP {{ $sLog->http_status ?? '-' }} • {{ $sLog->duration_ms ?? 0 }}ms)</span>
                                            </div>
                                            <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ \App\Domain\Transaction\Services\TransactionTelemetryService::displayPayload($sLog->response_payload) ?? '{}' }}</pre>
                                        </div>
                                    @endif
                                @endif
                            @empty
                                <div class="bg-surface-card border border-outline-variant rounded-md overflow-hidden">
                                    <div class="px-gutter-md py-gutter-sm border-b border-outline-variant bg-surface flex items-center gap-gutter-sm">
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $transaction->updated_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                        <span class="px-2 py-0.5 rounded bg-accent-container text-on-accent-container font-mono text-label-sm font-semibold">[CALLBACK]</span>
                                        <span class="font-label text-label-sm text-on-surface">Response / Callback Supplier</span>
                                    </div>
                                    <pre class="p-gutter-md font-mono text-label-sm text-on-surface overflow-x-auto">{{ json_encode($maskedProviderResponse ?? ['message' => 'Belum ada log integrasi supplier.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </section>
            </div>

            {{-- Right Column (1/3): Timeline Lifecycle & Audit Trail + Tindakan Admin + Mutasi --}}
            <div class="flex flex-col gap-gutter-xl">
                {{-- Timeline Lifecycle & Audit Trail (Stitch + V1 Detail) --}}
                <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
                    <div class="flex items-center justify-between gap-gutter-sm">
                        <h2 class="font-headline text-headline-md text-on-surface">Timeline Lifecycle & Audit Trail</h2>
                        <span class="px-gutter-sm py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-label text-label-sm tabular-nums shrink-0">
                            SLA {{ number_format($slaSeconds, 1, ',', '.') }} dtk
                        </span>
                    </div>

                    <div class="relative pl-6 space-y-5 before:content-[''] before:absolute before:left-[7px] before:top-2 before:bottom-2 before:w-0.5 before:bg-outline-variant">
                        {{-- 1. Order Initiated --}}
                        <div class="relative">
                            <span class="absolute -left-6 top-1 w-4 h-4 rounded-full bg-primary border-2 border-surface-card"></span>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-label text-label-md text-on-surface font-semibold">Order Diinisiasi</span>
                                <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $transaction->created_at?->timezone('Asia/Jakarta')->format('H:i:s') }}</span>
                            </div>
                            <p class="font-label text-label-sm text-on-surface-variant mt-0.5">
                                Oleh {{ $transaction->partner?->name ?? $transaction->user?->name ?? 'User #'.$transaction->user_id }} ({{ $paymentMethodLabel }})
                            </p>
                        </div>

                        {{-- 2. Dynamic Audit Log Interventions --}}
                        @foreach($auditLogs as $log)
                            <div class="relative">
                                <span class="absolute -left-6 top-1 w-4 h-4 rounded-full bg-accent border-2 border-surface-card"></span>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-label text-label-md text-on-surface font-semibold">{{ str_replace('_', ' ', ucfirst($log->action)) }}</span>
                                    <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $log->created_at?->timezone('Asia/Jakarta')->format('H:i:s') }}</span>
                                </div>
                                <p class="font-label text-label-sm text-on-surface-variant mt-0.5">
                                    {{ $log->admin?->name ?? 'Admin' }} ({{ $log->admin?->role?->label() ?? 'Admin' }})
                                </p>
                                @if($log->reason)
                                    <p class="font-label text-label-sm text-on-surface mt-1 p-2 rounded bg-surface border border-outline-variant">{{ $log->reason }}</p>
                                @endif
                            </div>
                        @endforeach

                        {{-- 3. Current / Final Status --}}
                        <div class="relative">
                            <span class="absolute -left-6 top-1 w-4 h-4 rounded-full border-2 border-surface-card {{ $transaction->status === 'success' ? 'bg-success' : ($transaction->status === 'failed' ? 'bg-error' : 'bg-accent') }}"></span>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-label text-label-md text-on-surface font-semibold">Status Terkini: {{ $statusLabel }}</span>
                                <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">{{ $transaction->updated_at?->timezone('Asia/Jakarta')->format('H:i:s') }}</span>
                            </div>
                            <p class="font-mono text-label-sm text-on-surface-variant mt-0.5">
                                {{ $transaction->updated_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }} WIB
                            </p>
                        </div>
                    </div>
                </section>

                {{-- Tindakan Admin --}}
                @php
                    $hasRefundMutation = $walletMutations->contains('reference_type', \App\Domain\Wallet\Models\WalletMutation::REF_REFUND);
                    $canOverride = $transaction->status === 'pending';
                    $canRefund = in_array($transaction->status, ['failed', 'pending'], true) && ! $hasRefundMutation;
                @endphp
                <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md">
                    <h2 class="font-headline text-headline-md text-on-surface">Tindakan Admin</h2>

                    <form method="POST" action="{{ route('admin.v2.transactions.requery', $transaction) }}">
                        @csrf
                        <button type="submit"
                                class="w-full min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface hover:bg-surface-container text-on-surface font-label text-label-sm flex items-center justify-center gap-gutter-sm transition-colors">
                            <span class="material-symbols-outlined text-title-md text-primary">sync</span>
                            <span>Cek Status Supplier</span>
                        </button>
                    </form>

                    @if($transaction->partner_id)
                        <form method="POST" action="{{ route('admin.v2.transactions.webhook.retry', $transaction) }}">
                            @csrf
                            <button type="submit"
                                    class="w-full min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface hover:bg-surface-container text-on-surface font-label text-label-sm flex items-center justify-center gap-gutter-sm transition-colors">
                                <span class="material-symbols-outlined text-title-md text-primary">send</span>
                                <span>Kirim Ulang Callback</span>
                            </button>
                        </form>
                    @endif

                    @if($canOverride)
                        <button type="button"
                                @click="showOverrideModal = true"
                                class="w-full min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface hover:bg-surface-container text-on-surface font-label text-label-sm flex items-center justify-center gap-gutter-sm transition-colors">
                            <span class="material-symbols-outlined text-title-md text-accent">edit</span>
                            <span>Override Status Manual</span>
                        </button>
                    @endif

                    @if($canRefund)
                        <button type="button"
                                @click="showRefundModal = true"
                                class="w-full min-h-10 px-gutter-md py-gutter-xs rounded-md bg-error-container text-on-error-container hover:opacity-90 font-label text-label-sm flex items-center justify-center gap-gutter-sm transition-opacity">
                            <span class="material-symbols-outlined text-title-md">undo</span>
                            <span>Refund Manual</span>
                        </button>
                    @elseif($hasRefundMutation || $transaction->status === 'refunded')
                        <div class="w-full min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface-container text-on-surface-variant font-label text-label-sm flex items-center justify-center gap-gutter-sm">
                            <span class="material-symbols-outlined text-title-md text-success">check_circle</span>
                            <span>Saldo Sudah Direfund</span>
                        </div>
                    @endif
                </section>

                {{-- Mutasi Buku Besar Dompet Terkait --}}
                <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md">
                    <div class="flex items-center justify-between gap-gutter-sm">
                        <h2 class="font-headline text-headline-md text-on-surface">Mutasi Dompet</h2>
                        <span class="px-gutter-sm py-gutter-xs rounded-full bg-surface-container text-on-surface-variant font-mono text-label-sm">
                            {{ $walletMutations->count() }} Record
                        </span>
                    </div>

                    @if($walletMutations->isNotEmpty())
                        <div class="flex flex-col gap-gutter-sm">
                            @foreach($walletMutations as $mut)
                                @php
                                    $isCredit = $mut->type === 'credit';
                                    $mutAmountFormatted = $mut->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money
                                        ? $mut->amount_cents->format()
                                        : 'Rp '.number_format((int) round(((int) $mut->amount_cents) / 100), 0, ',', '.');
                                    $afterFormatted = $mut->balance_after_cents instanceof \App\Domain\Shared\ValueObjects\Money
                                        ? $mut->balance_after_cents->format()
                                        : ($mut->balance_after_cents ? 'Rp '.number_format((int) round(((int) $mut->balance_after_cents) / 100), 0, ',', '.') : '-');
                                @endphp
                                <div class="p-gutter-md rounded-md bg-surface border border-outline-variant flex flex-col gap-gutter-xs">
                                    <div class="flex items-center justify-between gap-gutter-sm">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full font-label text-label-sm {{ $isCredit ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container' }}">
                                            {{ $isCredit ? '+ CREDIT (Masuk)' : '- DEBIT (Keluar)' }}
                                        </span>
                                        <span class="font-mono text-label-sm text-on-surface-variant">#{{ $mut->id }}</span>
                                    </div>

                                    <div class="flex items-baseline justify-between gap-gutter-sm pt-1">
                                        <span class="font-headline text-title-md tabular-nums {{ $isCredit ? 'text-success' : 'text-error' }}">
                                            {{ $isCredit ? '+' : '-' }}{{ $mutAmountFormatted }}
                                        </span>
                                        <span class="font-mono text-label-sm text-on-surface-variant tabular-nums">
                                            Saldo akhir: <strong class="text-on-surface">{{ $afterFormatted }}</strong>
                                        </span>
                                    </div>

                                    @if($mut->note)
                                        <p class="font-label text-label-sm text-on-surface-variant">{{ $mut->note }}</p>
                                    @endif

                                    <div class="flex items-center justify-between font-mono text-label-sm text-on-surface-variant pt-1 border-t border-outline-variant">
                                        <span>Ref: {{ $mut->reference_type ?? '-' }}</span>
                                        <span class="tabular-nums">{{ $mut->created_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="py-gutter-md text-center font-label text-label-sm text-on-surface-variant">
                            Tidak ditemukan mutasi saldo langsung untuk transaksi ini.
                        </p>
                    @endif
                </section>
            </div>
        </div>

        {{-- Override Modal --}}
        <div x-show="showOverrideModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showOverrideModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <h3 class="font-headline text-headline-md text-on-surface">Override Status Transaksi</h3>
                <form method="POST" action="{{ route('admin.v2.transactions.override', $transaction) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div>
                        <label class="block font-label text-label-sm text-on-surface-variant mb-1">Status Baru</label>
                        <select name="status" required class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                            <option value="success">Sukses</option>
                            <option value="failed">Gagal</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                    <div>
                        <label class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan Audit *</label>
                        <input type="text" name="reason" required placeholder="Alasan perubahan status..." class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showOverrideModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Refund Modal --}}
        <div x-show="showRefundModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showRefundModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <h3 class="font-headline text-headline-md text-on-surface">Refund Manual Transaksi</h3>
                <p class="font-body text-label-md text-on-surface-variant">Saldo sebesar Rp {{ number_format($sellRupiah, 0, ',', '.') }} akan dikembalikan ke dompet user.</p>
                <form method="POST" action="{{ route('admin.v2.transactions.refund', $transaction) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div>
                        <label class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan Refund *</label>
                        <input type="text" name="reason" required placeholder="Contoh: Transaksi gagal di supplier..." class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showRefundModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-error text-on-error font-label text-label-sm">Proses Refund</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
