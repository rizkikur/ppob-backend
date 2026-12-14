<x-admin.v2.layouts.app title="Monitoring Traffic" pageTitle="Monitoring — API Traffic" pageSubtitle="Pantau traffic API real-time, status HTTP, latensi server, dan inspeksi payload.">
    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.traffic.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'traffic') }}'),
             modalOpen: false,
             currentLog: null,
             activeTab: 'summary',
             copied: false,
             showDetail(log) {
                 this.currentLog = log;
                 this.activeTab = 'summary';
                 this.modalOpen = true;
                 this.copied = false;
             },
             copyJson(data) {
                 const text = typeof data === 'string' ? data : JSON.stringify(data ?? {}, null, 2);
                 navigator.clipboard?.writeText(text);
                 this.copied = true;
                 setTimeout(() => this.copied = false, 2000);
             }
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         class="flex flex-col gap-gutter-xl">

        <div class="flex justify-end">
            <button type="button"
                    @click="startAsyncExport()"
                    :disabled="isExporting"
                    class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs">
                <span class="material-symbols-outlined text-title-md text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                <span x-text="isExporting ? 'Memproses...' : 'Export CSV'">Export CSV</span>
            </button>
        </div>

        {{-- 5 KPI Summary Cards (sesuai V1 dengan gaya V2) --}}
        <section aria-label="Metrik API" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-lg">
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface-variant">Total Permintaan</span>
                    <span class="material-symbols-outlined text-title-md text-primary">trending_up</span>
                </div>
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($metrics['total_requests'] ?? 0, 0, ',', '.') }}</span>
                <span class="font-label text-label-sm text-on-surface-variant">{{ number_format($metrics['unique_ips'] ?? 0, 0, ',', '.') }} IP unik</span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface-variant">Success Rate (2xx)</span>
                    <span class="w-2.5 h-2.5 rounded-full {{ ($metrics['success_rate'] ?? 0) >= 99 ? 'bg-success' : (($metrics['success_rate'] ?? 0) >= 95 ? 'bg-accent' : 'bg-error') }}"></span>
                </div>
                <span class="font-headline text-headline-lg text-success tabular-nums">{{ $metrics['success_rate'] ?? 0 }}%</span>
                <span class="font-label text-label-sm text-on-surface-variant">{{ number_format($metrics['success_count'] ?? 0, 0, ',', '.') }} sukses</span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface-variant">Client Error (4xx)</span>
                    <span class="w-2.5 h-2.5 rounded-full bg-accent"></span>
                </div>
                <span class="font-headline text-headline-lg text-accent tabular-nums">{{ number_format($metrics['client_error_count'] ?? 0, 0, ',', '.') }}</span>
                <span class="font-label text-label-sm text-on-surface-variant">401, 404, 422, 429</span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface-variant">Server Error (5xx)</span>
                    <span class="w-2.5 h-2.5 rounded-full {{ ($metrics['server_error_count'] ?? 0) > 0 ? 'bg-error animate-pulse' : 'bg-outline' }}"></span>
                </div>
                <span class="font-headline text-headline-lg {{ ($metrics['server_error_count'] ?? 0) > 0 ? 'text-error' : 'text-on-surface' }} tabular-nums">
                    {{ number_format($metrics['server_error_count'] ?? 0, 0, ',', '.') }}
                </span>
                <span class="font-label text-label-sm text-on-surface-variant">500, 502, 504 Provider</span>
            </div>

            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-label text-label-md text-on-surface-variant">Rata-rata Latensi</span>
                    <span class="material-symbols-outlined text-title-md text-primary">schedule</span>
                </div>
                <span class="font-headline text-headline-lg text-primary tabular-nums">{{ number_format((int) ($metrics['avg_response_time'] ?? $metrics['avg_duration_ms'] ?? 0), 0, ',', '.') }} ms</span>
                <span class="font-label text-label-sm text-on-surface-variant">p95: {{ number_format((int) ($metrics['p95_response_time'] ?? 0), 0, ',', '.') }} ms</span>
            </div>
        </section>

        {{-- Filter Panel (input sesuai V1, tombol Filter & Reset gaya V2) --}}
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.traffic.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-gutter-md items-end">
                    <div class="lg:col-span-2 flex flex-col gap-gutter-xs">
                        <label for="traffic_search" class="font-label text-label-sm text-on-surface-variant">Pencarian</label>
                        <input type="search" id="traffic_search" name="search" value="{{ $filters['search'] ?? request('search', '') }}" @input.debounce.300ms="submitFilter()"
                               placeholder="Cari Endpoint, Request ID, IP, Client..."
                               class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>

                    <div @v2-select-change="submitFilter()">
                        <x-admin.v2.select
                            id="status_category"
                            name="status_category"
                            label="Status HTTP"
                            placeholder="Semua Status"
                            :value="(string) ($filters['status_category'] ?? request('status_category', ''))"
                            :searchable="false"
                            :options="[
                                ['value' => '2xx', 'label' => '2xx Berhasil'],
                                ['value' => '4xx', 'label' => '4xx Client Error'],
                                ['value' => '5xx', 'label' => '5xx Server Error'],
                            ]" />
                    </div>

                    <div @v2-select-change="submitFilter()">
                        <x-admin.v2.select
                            id="method"
                            name="method"
                            label="Metode HTTP"
                            placeholder="Semua Method"
                            :value="(string) ($filters['method'] ?? request('method', ''))"
                            :searchable="false"
                            :options="[
                                ['value' => 'GET', 'label' => 'GET'],
                                ['value' => 'POST', 'label' => 'POST'],
                                ['value' => 'PUT', 'label' => 'PUT'],
                                ['value' => 'DELETE', 'label' => 'DELETE'],
                            ]" />
                    </div>

                    <div @v2-select-change="submitFilter()">
                        <x-admin.v2.select
                            id="client_type"
                            name="client_type"
                            label="Tipe Client"
                            placeholder="Semua Client"
                            :value="(string) ($filters['client_type'] ?? request('client_type', ''))"
                            :searchable="false"
                            :options="[
                                ['value' => 'mobile_user', 'label' => 'Mobile User'],
                                ['value' => 'b2b_partner', 'label' => 'Mitra B2B'],
                                ['value' => 'vendor_callback', 'label' => 'Vendor Callback'],
                                ['value' => 'public_guest', 'label' => 'Public / Guest'],
                            ]" />
                    </div>

                    <div @v2-date-change="submitFilter()">
                        <x-admin.v2.date
                            id="from_date"
                            name="from_date"
                            label="Tanggal"
                            placeholder="Pilih tanggal"
                            :value="(string) ($filters['from_date'] ?? request('from_date', ''))" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-gutter-sm pt-gutter-sm border-t border-outline-variant">
                    <button type="submit" class="min-h-10 px-gutter-md py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center justify-center gap-gutter-xs">
                        <span class="material-symbols-outlined text-title-md">filter_list</span>
                        <span>Filter</span>
                    </button>
                    <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-md text-on-surface-variant">Reset</button>
                </div>
            </form>
        </div>

        <x-admin.v2.async-export-banner />

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.traffic.components._traffic_table')
        </div>

        {{-- Detail Inspector Modal (isi sesuai V1 dengan gaya V2) --}}
        <div x-show="modalOpen"
             x-cloak
             @keydown.escape.window="modalOpen = false"
             class="fixed inset-0 z-50 overflow-y-auto"
             aria-labelledby="traffic-modal-title" role="dialog" aria-modal="true">
            <div class="flex min-h-screen items-center justify-center p-gutter-md">
                <div x-show="modalOpen"
                     x-transition.opacity.duration.150ms
                     @click="modalOpen = false"
                     class="fixed inset-0 bg-scrim/60 backdrop-blur-sm"></div>

                <div x-show="modalOpen"
                     x-transition.duration.150ms
                     class="relative w-full max-w-4xl rounded-xl border border-outline-variant bg-surface-card shadow-xl overflow-hidden">
                    {{-- Modal Header --}}
                    <div class="p-gutter-lg border-b border-outline-variant bg-surface flex items-center justify-between gap-gutter-md">
                        <div class="flex items-center gap-gutter-md min-w-0">
                            <span class="inline-flex px-2 py-0.5 rounded font-mono text-label-sm font-bold shrink-0"
                                  :class="{
                                      'bg-primary-container text-on-primary-container': currentLog?.method === 'GET',
                                      'bg-success-container text-on-success-container': currentLog?.method === 'POST',
                                      'bg-accent-container text-on-accent-container': currentLog?.method === 'PUT' || currentLog?.method === 'PATCH',
                                      'bg-error-container text-on-error-container': currentLog?.method === 'DELETE'
                                  }"
                                  x-text="currentLog?.method"></span>
                            <div class="min-w-0">
                                <h3 id="traffic-modal-title" class="font-mono text-title-md text-on-surface truncate" x-text="currentLog?.endpoint"></h3>
                                <p class="font-mono text-label-sm text-on-surface-variant">Request ID: <span class="text-on-surface" x-text="currentLog?.request_id"></span></p>
                            </div>
                        </div>

                        <div class="flex items-center gap-gutter-sm shrink-0">
                            <span class="inline-flex px-gutter-sm py-0.5 rounded-full font-mono text-label-sm font-bold"
                                  :class="{
                                      'bg-success-container text-on-success-container': currentLog?.http_status >= 200 && currentLog?.http_status < 300,
                                      'bg-accent-container text-on-accent-container': currentLog?.http_status >= 400 && currentLog?.http_status < 500,
                                      'bg-error-container text-on-error-container': currentLog?.http_status >= 500
                                  }"
                                  x-text="(currentLog?.http_status ?? '') + ' HTTP'"></span>
                            <button type="button" @click="modalOpen = false" class="p-1.5 rounded-md text-on-surface-variant hover:bg-surface-container hover:text-on-surface transition-colors">
                                <span class="material-symbols-outlined text-title-md">close</span>
                            </button>
                        </div>
                    </div>

                    {{-- Modal Tabs --}}
                    <div class="flex border-b border-outline-variant bg-surface px-gutter-lg gap-gutter-lg font-label text-label-sm">
                        <button type="button" @click="activeTab = 'summary'"
                                :class="activeTab === 'summary' ? 'text-primary border-b-2 border-primary py-gutter-md' : 'text-on-surface-variant hover:text-on-surface py-gutter-md'">
                            Ringkasan Metadata
                        </button>
                        <button type="button" @click="activeTab = 'request'"
                                :class="activeTab === 'request' ? 'text-primary border-b-2 border-primary py-gutter-md' : 'text-on-surface-variant hover:text-on-surface py-gutter-md'">
                            Request (Headers & Body)
                        </button>
                        <button type="button" @click="activeTab = 'response'"
                                :class="activeTab === 'response' ? 'text-primary border-b-2 border-primary py-gutter-md' : 'text-on-surface-variant hover:text-on-surface py-gutter-md'">
                            Response (Headers & Body)
                        </button>
                        <button type="button" x-show="currentLog?.error_message" @click="activeTab = 'error'"
                                :class="activeTab === 'error' ? 'text-error border-b-2 border-error py-gutter-md' : 'text-error/70 hover:text-error py-gutter-md'">
                            Error Exception
                        </button>
                    </div>

                    {{-- Modal Body --}}
                    <div class="p-gutter-lg max-h-[65vh] overflow-y-auto space-y-gutter-md">
                        {{-- Tab 1: Summary --}}
                        <div x-show="activeTab === 'summary'" class="space-y-gutter-md">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                                <div class="p-gutter-md rounded-lg bg-surface border border-outline-variant">
                                    <span class="font-label text-label-sm text-on-surface-variant block mb-1">Identitas Client</span>
                                    <div class="font-label text-title-sm text-on-surface" x-text="currentLog?.client_name || 'Guest / Anonim'"></div>
                                    <div class="font-mono text-label-sm text-on-surface-variant mt-0.5">
                                        Tipe: <span class="text-primary" x-text="currentLog?.client_type"></span>
                                        <template x-if="currentLog?.client_id">
                                            <span> | ID: <span class="text-on-surface" x-text="currentLog?.client_id"></span></span>
                                        </template>
                                    </div>
                                </div>

                                <div class="p-gutter-md rounded-lg bg-surface border border-outline-variant">
                                    <span class="font-label text-label-sm text-on-surface-variant block mb-1">Jaringan & Waktu Eksekusi</span>
                                    <div class="font-mono text-title-sm text-on-surface" x-text="(currentLog?.response_time_ms ?? 0) + ' ms'"></div>
                                    <div class="font-mono text-label-sm text-on-surface-variant mt-0.5">
                                        IP: <span class="text-on-surface" x-text="currentLog?.ip_address"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="p-gutter-md rounded-lg bg-surface border border-outline-variant space-y-2 text-label-sm">
                                <div class="flex items-center justify-between gap-gutter-md">
                                    <span class="text-on-surface-variant">Waktu Transaksi</span>
                                    <span class="font-mono text-on-surface" x-text="currentLog?.created_at"></span>
                                </div>
                                <div class="flex items-center justify-between gap-gutter-md">
                                    <span class="text-on-surface-variant">Nama Route Laravel</span>
                                    <span class="font-mono text-on-surface" x-text="currentLog?.route_name || '—'"></span>
                                </div>
                                <div class="flex items-center justify-between gap-gutter-md">
                                    <span class="text-on-surface-variant">User Agent</span>
                                    <span class="font-mono text-label-sm text-on-surface truncate max-w-md" x-text="currentLog?.user_agent || '—'"></span>
                                </div>
                            </div>
                        </div>

                        {{-- Tab 2: Request Payload --}}
                        <div x-show="activeTab === 'request'" class="space-y-gutter-md">
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="font-label text-label-sm font-semibold text-on-surface">Request Headers (Sanitized)</span>
                                    <button type="button" @click="copyJson(currentLog?.request_headers)" class="font-label text-label-sm text-primary hover:underline">Salin Headers</button>
                                </div>
                                <pre class="p-gutter-md rounded-lg bg-surface border border-outline-variant font-mono text-label-sm text-on-surface overflow-x-auto max-h-48"
                                     x-text="JSON.stringify(currentLog?.request_headers ?? {}, null, 2)"></pre>
                            </div>

                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="font-label text-label-sm font-semibold text-on-surface">Request Body (Masked)</span>
                                    <button type="button" @click="copyJson(currentLog?.request_body)" class="font-label text-label-sm text-primary hover:underline">Salin Body</button>
                                </div>
                                <pre class="p-gutter-md rounded-lg bg-surface border border-outline-variant font-mono text-label-sm text-success overflow-x-auto max-h-56"
                                     x-text="JSON.stringify(currentLog?.request_body ?? {}, null, 2)"></pre>
                            </div>
                        </div>

                        {{-- Tab 3: Response Payload --}}
                        <div x-show="activeTab === 'response'" class="space-y-gutter-md">
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="font-label text-label-sm font-semibold text-on-surface">Response Headers</span>
                                    <button type="button" @click="copyJson(currentLog?.response_headers)" class="font-label text-label-sm text-primary hover:underline">Salin Headers</button>
                                </div>
                                <pre class="p-gutter-md rounded-lg bg-surface border border-outline-variant font-mono text-label-sm text-on-surface overflow-x-auto max-h-48"
                                     x-text="JSON.stringify(currentLog?.response_headers ?? {}, null, 2)"></pre>
                            </div>

                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <span class="font-label text-label-sm font-semibold text-on-surface">Response Body</span>
                                    <button type="button" @click="copyJson(currentLog?.response_body)" class="font-label text-label-sm text-primary hover:underline">Salin Body</button>
                                </div>
                                <pre class="p-gutter-md rounded-lg bg-surface border border-outline-variant font-mono text-label-sm text-primary overflow-x-auto max-h-64"
                                     x-text="typeof currentLog?.response_body === 'string' ? currentLog?.response_body : JSON.stringify(currentLog?.response_body ?? {}, null, 2)"></pre>
                            </div>
                        </div>

                        {{-- Tab 4: Error Message --}}
                        <div x-show="activeTab === 'error'" class="space-y-2">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-label text-label-sm font-semibold text-error">Exception Message & Trace</span>
                                <button type="button" @click="copyJson(currentLog?.error_message)" class="font-label text-label-sm text-error hover:underline">Salin Error</button>
                            </div>
                            <pre class="p-gutter-md rounded-lg bg-error-container/30 border border-error/30 font-mono text-label-sm text-error overflow-x-auto whitespace-pre-wrap"
                                 x-text="currentLog?.error_message || 'Tidak ada exception tercatat.'"></pre>
                        </div>
                    </div>

                    {{-- Modal Footer --}}
                    <div class="p-gutter-md border-t border-outline-variant bg-surface flex items-center justify-between">
                        <span class="font-label text-label-sm text-success" x-show="copied">✓ Tersalin ke clipboard!</span>
                        <span class="font-label text-label-sm text-on-surface-variant" x-show="!copied">Sensitive data (PIN, Password, Token) otomatis dimasking</span>

                        <button type="button" @click="modalOpen = false"
                                class="min-h-9 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
