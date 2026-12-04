@extends('admin.layouts.app')

@section('title', 'API Traffic Monitoring')

@section('content')
<script nonce="{{ $csp_nonce ?? '' }}">
    window.trafficLogViewer = function trafficLogViewer() {
        return {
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
                navigator.clipboard.writeText(text);
                this.copied = true;
                setTimeout(() => this.copied = false, 2000);
            },
            formatDate(dateStr) {
                if (!dateStr) return '—';
                const d = new Date(dateStr);
                return d.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'medium' });
            }
        };
    };

    if (window.Alpine) {
        try {
            window.Alpine.data('trafficLogViewer', window.trafficLogViewer);
        } catch (e) {}
    }
</script>

<div class="space-y-6" x-data="{ ...trafficLogViewer(), ...v1AsyncExport('{{ route('admin.exports.async', 'traffic') }}') }">
    {{-- Header Section --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-500/10 border border-indigo-500/20 flex items-center justify-center text-indigo-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white tracking-tight">API Traffic Monitoring</h1>
                    <p class="text-sm text-slate-400">Pemantauan real-time traffic API, latensi transaksi PPOB, mitigasi error, dan inspeksi payload</p>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button type="button"
                    @click="startAsyncExport()"
                    :disabled="isExporting"
                    class="px-3 py-1.5 bg-emerald-600/10 hover:bg-emerald-600/20 disabled:opacity-60 text-emerald-400 border border-emerald-500/30 font-semibold text-xs rounded-xl transition-all flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span x-text="isExporting ? 'Memproses...' : 'Ekspor CSV'">Ekspor CSV</span>
            </button>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800/80 border border-slate-700/60 text-xs font-medium text-slate-300">
                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                Non-Blocking (0ms Latency Overhead)
            </span>
            <a href="{{ route('admin.traffic.index') }}" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-medium text-slate-300 hover:text-white transition-colors flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </a>
        </div>
    </div>

    @include('admin.components._async_export_banner')

    {{-- KPI Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        {{-- Total Requests --}}
        <div class="p-4 rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                <span>Total Permintaan</span>
                <svg class="w-4 h-4 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
            </div>
            <div class="text-2xl font-bold text-white tracking-tight">{{ number_format($metrics['total_requests']) }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ number_format($metrics['unique_ips']) }} IP unik</div>
        </div>

        {{-- Success Rate --}}
        <div class="p-4 rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                <span>Success Rate (2xx)</span>
                <span class="w-2 h-2 rounded-full {{ $metrics['success_rate'] >= 99 ? 'bg-emerald-400' : ($metrics['success_rate'] >= 95 ? 'bg-amber-400' : 'bg-rose-400') }}"></span>
            </div>
            <div class="text-2xl font-bold text-emerald-400 tracking-tight">{{ $metrics['success_rate'] }}%</div>
            <div class="text-xs text-slate-500 mt-1">{{ number_format($metrics['success_count']) }} sukses</div>
        </div>

        {{-- Client Errors (4xx) --}}
        <div class="p-4 rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                <span>Client Error (4xx)</span>
                <span class="w-2 h-2 rounded-full bg-amber-400"></span>
            </div>
            <div class="text-2xl font-bold text-amber-400 tracking-tight">{{ number_format($metrics['client_error_count']) }}</div>
            <div class="text-xs text-slate-500 mt-1">401, 404, 422, 429</div>
        </div>

        {{-- Server Errors (5xx) --}}
        <div class="p-4 rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                <span>Server Error (5xx)</span>
                <span class="w-2 h-2 rounded-full {{ $metrics['server_error_count'] > 0 ? 'bg-rose-400 animate-pulse' : 'bg-slate-600' }}"></span>
            </div>
            <div class="text-2xl font-bold {{ $metrics['server_error_count'] > 0 ? 'text-rose-400' : 'text-slate-400' }} tracking-tight">
                {{ number_format($metrics['server_error_count']) }}
            </div>
            <div class="text-xs text-slate-500 mt-1">500, 502, 504 Provider</div>
        </div>

        {{-- Avg & P95 Latency --}}
        <div class="p-4 rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm">
            <div class="flex items-center justify-between text-xs text-slate-400 mb-2">
                <span>Rata-Rata Latensi</span>
                <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="text-2xl font-bold text-sky-400 tracking-tight">{{ $metrics['avg_response_time'] }} <span class="text-sm font-normal text-slate-400">ms</span></div>
            <div class="text-xs text-slate-500 mt-1">p95: {{ $metrics['p95_response_time'] }} ms</div>
        </div>
    </div>

    {{-- Filter Panel --}}
    <div class="p-5 rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm">
        <form x-ref="filterForm" method="GET" action="{{ route('admin.traffic.index') }}" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                {{-- Search Box --}}
                <div class="lg:col-span-2">
                    <label class="block text-xs font-medium text-slate-400 mb-1">Pencarian</label>
                    <div class="relative">
                        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                               placeholder="Cari Endpoint, Request ID, IP, Client..."
                               class="w-full bg-slate-800/80 border border-slate-700/80 rounded-xl px-3 py-2 pl-9 text-xs text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                        <svg class="w-4 h-4 text-slate-500 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                </div>

                {{-- Status Filter --}}
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Status HTTP</label>
                    <select name="status_category"
                            class="w-full bg-slate-800/80 border border-slate-700/80 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">Semua Status</option>
                        <option value="2xx" {{ ($filters['status_category'] ?? '') === '2xx' ? 'selected' : '' }}>2xx Berhasil</option>
                        <option value="4xx" {{ ($filters['status_category'] ?? '') === '4xx' ? 'selected' : '' }}>4xx Client Error</option>
                        <option value="5xx" {{ ($filters['status_category'] ?? '') === '5xx' ? 'selected' : '' }}>5xx Server Error</option>
                    </select>
                </div>

                {{-- Method Filter --}}
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Metode HTTP</label>
                    <select name="method"
                            class="w-full bg-slate-800/80 border border-slate-700/80 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">Semua Method</option>
                        <option value="GET" {{ ($filters['method'] ?? '') === 'GET' ? 'selected' : '' }}>GET</option>
                        <option value="POST" {{ ($filters['method'] ?? '') === 'POST' ? 'selected' : '' }}>POST</option>
                        <option value="PUT" {{ ($filters['method'] ?? '') === 'PUT' ? 'selected' : '' }}>PUT</option>
                        <option value="DELETE" {{ ($filters['method'] ?? '') === 'DELETE' ? 'selected' : '' }}>DELETE</option>
                    </select>
                </div>

                {{-- Client Type Filter --}}
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Tipe Client</label>
                    <select name="client_type"
                            class="w-full bg-slate-800/80 border border-slate-700/80 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <option value="">Semua Client</option>
                        <option value="mobile_user" {{ ($filters['client_type'] ?? '') === 'mobile_user' ? 'selected' : '' }}>Mobile User</option>
                        <option value="b2b_partner" {{ ($filters['client_type'] ?? '') === 'b2b_partner' ? 'selected' : '' }}>Mitra B2B</option>
                        <option value="vendor_callback" {{ ($filters['client_type'] ?? '') === 'vendor_callback' ? 'selected' : '' }}>Vendor Callback</option>
                        <option value="public_guest" {{ ($filters['client_type'] ?? '') === 'public_guest' ? 'selected' : '' }}>Public / Guest</option>
                    </select>
                </div>

                {{-- Date Filter --}}
                <div>
                    <label class="block text-xs font-medium text-slate-400 mb-1">Tanggal</label>
                    <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}"
                           class="w-full bg-slate-800/80 border border-slate-700/80 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-800/80">
                <a href="{{ route('admin.traffic.index') }}"
                   class="px-4 py-2 rounded-xl text-xs font-medium text-slate-400 hover:text-white hover:bg-slate-800 transition-colors">
                    Reset Filter
                </a>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-xs font-medium text-white bg-indigo-600 hover:bg-indigo-500 transition-colors shadow-lg shadow-indigo-600/20">
                    Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    {{-- Traffic Table --}}
    <div class="rounded-2xl bg-slate-900/60 border border-slate-800/80 backdrop-blur-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-800/50 text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-800">
                    <tr>
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4">Method & Endpoint</th>
                        <th class="py-3 px-4">Client</th>
                        <th class="py-3 px-4">IP & User Agent</th>
                        <th class="py-3 px-4 text-right">Durasi</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60 text-slate-300">
                    @forelse($logs as $log)
                        <tr class="hover:bg-slate-800/40 transition-colors">
                            {{-- Time --}}
                            <td class="py-3 px-4 whitespace-nowrap text-slate-400 font-mono text-[11px]">
                                {{ $log->created_at ? $log->created_at->format('d M H:i:s') : '—' }}
                                <div class="text-[10px] text-slate-500 font-mono truncate max-w-[120px]" title="{{ $log->request_id }}">
                                    #{{ substr($log->request_id, 0, 8) }}
                                </div>
                            </td>

                            {{-- Status --}}
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-mono font-medium {{ $log->getStatusBadgeClass() }}">
                                    {{ $log->http_status }}
                                </span>
                            </td>

                            {{-- Method & Endpoint --}}
                            <td class="py-3 px-4">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-mono font-bold {{ $log->getMethodBadgeClass() }}">
                                        {{ $log->method }}
                                    </span>
                                    <span class="font-mono text-white text-xs truncate max-w-[280px]" title="{{ $log->endpoint }}">
                                        {{ $log->endpoint }}
                                    </span>
                                </div>
                                @if($log->route_name)
                                    <div class="text-[10px] text-slate-500 font-mono mt-0.5">
                                        route: {{ $log->route_name }}
                                    </div>
                                @endif
                            </td>

                            {{-- Client --}}
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium {{ $log->getClientBadgeClass() }}">
                                    {{ $log->client_type }}
                                </span>
                                @if($log->client_name)
                                    <div class="text-xs text-slate-300 font-medium mt-0.5 truncate max-w-[140px]" title="{{ $log->client_name }}">
                                        {{ $log->client_name }}
                                    </div>
                                @endif
                            </td>

                            {{-- IP & UA --}}
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="font-mono text-slate-300">{{ $log->ip_address }}</span>
                                <div class="text-[10px] text-slate-500 truncate max-w-[180px]" title="{{ $log->user_agent }}">
                                    {{ $log->user_agent ?: 'Unknown User-Agent' }}
                                </div>
                            </td>

                            {{-- Latency --}}
                            <td class="py-3 px-4 whitespace-nowrap text-right font-mono">
                                <span class="{{ $log->response_time_ms > 1500 ? 'text-rose-400 font-bold' : ($log->response_time_ms > 500 ? 'text-amber-400' : 'text-emerald-400') }}">
                                    {{ $log->response_time_ms }} ms
                                </span>
                            </td>

                            {{-- Action --}}
                            <td class="py-3 px-4 whitespace-nowrap text-center">
                                <button type="button"
                                        @click="showDetail({{ json_encode($log) }})"
                                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white border border-slate-700 text-[11px] font-medium transition-colors inline-flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    Detail
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-500">
                                <svg class="w-10 h-10 mx-auto text-slate-600 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <p class="text-sm font-medium">Belum ada data traffic log yang tercatat untuk filter ini</p>
                                <p class="text-xs text-slate-600 mt-1">Setiap permintaan API ke sistem akan otomatis tercatat secara non-blocking</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($logs->hasPages())
            <div class="p-4 border-t border-slate-800 bg-slate-900/40">
                {{ $logs->links() }}
            </div>
        @endif
    </div>

    {{-- Detail Inspector Modal --}}
    <div x-show="modalOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="modal-title" role="dialog" aria-modal="true">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            {{-- Backdrop --}}
            <div x-show="modalOpen"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 @click="modalOpen = false"
                 class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            {{-- Modal Panel --}}
            <div x-show="modalOpen"
                 x-transition:enter="ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-150"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="relative inline-block align-bottom bg-slate-900 border border-slate-800 rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-4xl sm:w-full">

                {{-- Modal Header --}}
                <div class="p-5 border-b border-slate-800 flex items-center justify-between bg-slate-900/80">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex px-2 py-0.5 rounded text-xs font-mono font-bold"
                              :class="{
                                  'bg-sky-500/10 text-sky-400 border border-sky-500/30': currentLog?.method === 'GET',
                                  'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30': currentLog?.method === 'POST',
                                  'bg-amber-500/10 text-amber-400 border border-amber-500/30': currentLog?.method === 'PUT' || currentLog?.method === 'PATCH',
                                  'bg-rose-500/10 text-rose-400 border border-rose-500/30': currentLog?.method === 'DELETE'
                              }"
                              x-text="currentLog?.method"></span>
                        <div>
                            <h3 class="text-base font-bold text-white font-mono" x-text="currentLog?.endpoint"></h3>
                            <p class="text-xs text-slate-400 font-mono">Request ID: <span class="text-slate-300" x-text="currentLog?.request_id"></span></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-mono font-bold"
                              :class="{
                                  'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30': currentLog?.http_status >= 200 && currentLog?.http_status < 300,
                                  'bg-amber-500/10 text-amber-400 border border-amber-500/30': currentLog?.http_status >= 400 && currentLog?.http_status < 500,
                                  'bg-rose-500/10 text-rose-400 border border-rose-500/30': currentLog?.http_status >= 500
                              }"
                              x-text="currentLog?.http_status + ' HTTP'"></span>
                        <button type="button" @click="modalOpen = false" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                {{-- Modal Tabs --}}
                <div class="flex border-b border-slate-800 bg-slate-900/40 px-5 text-xs font-medium">
                    <button type="button"
                            @click="activeTab = 'summary'"
                            :class="activeTab === 'summary' ? 'text-indigo-400 border-b-2 border-indigo-500 pb-3 pt-3' : 'text-slate-400 hover:text-white pb-3 pt-3'"
                            class="mr-6 transition-colors">
                        Ringkasan Metadata
                    </button>
                    <button type="button"
                            @click="activeTab = 'request'"
                            :class="activeTab === 'request' ? 'text-indigo-400 border-b-2 border-indigo-500 pb-3 pt-3' : 'text-slate-400 hover:text-white pb-3 pt-3'"
                            class="mr-6 transition-colors">
                        Request (Headers & Body)
                    </button>
                    <button type="button"
                            @click="activeTab = 'response'"
                            :class="activeTab === 'response' ? 'text-indigo-400 border-b-2 border-indigo-500 pb-3 pt-3' : 'text-slate-400 hover:text-white pb-3 pt-3'"
                            class="mr-6 transition-colors">
                        Response (Headers & Body)
                    </button>
                    <button type="button"
                            x-show="currentLog?.error_message"
                            @click="activeTab = 'error'"
                            :class="activeTab === 'error' ? 'text-rose-400 border-b-2 border-rose-500 pb-3 pt-3' : 'text-rose-400/70 hover:text-rose-300 pb-3 pt-3'"
                            class="transition-colors">
                        Error Exception
                    </button>
                </div>

                {{-- Modal Body --}}
                <div class="p-6 max-h-[65vh] overflow-y-auto text-xs">
                    {{-- Tab 1: Summary --}}
                    <div x-show="activeTab === 'summary'" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="p-3.5 rounded-xl bg-slate-800/40 border border-slate-800">
                                <span class="text-slate-400 block mb-1">Identitas Client</span>
                                <div class="font-semibold text-white text-sm" x-text="currentLog?.client_name || 'Guest / Anonim'"></div>
                                <div class="text-slate-400 font-mono text-[11px] mt-0.5">
                                    Tipe: <span class="text-indigo-400" x-text="currentLog?.client_type"></span>
                                    <template x-if="currentLog?.client_id">
                                        <span> | ID: <span class="text-slate-300" x-text="currentLog?.client_id"></span></span>
                                    </template>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-800/40 border border-slate-800">
                                <span class="text-slate-400 block mb-1">Jaringan & Waktu Eksekusi</span>
                                <div class="font-semibold text-white text-sm font-mono" x-text="currentLog?.response_time_ms + ' ms'"></div>
                                <div class="text-slate-400 font-mono text-[11px] mt-0.5">
                                    IP: <span class="text-slate-300" x-text="currentLog?.ip_address"></span>
                                </div>
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl bg-slate-800/40 border border-slate-800 space-y-2">
                            <div class="flex items-center justify-between text-slate-400">
                                <span>Waktu Transaksi</span>
                                <span class="text-white font-mono" x-text="currentLog?.created_at"></span>
                            </div>
                            <div class="flex items-center justify-between text-slate-400">
                                <span>Nama Route Laravel</span>
                                <span class="text-white font-mono" x-text="currentLog?.route_name || '—'"></span>
                            </div>
                            <div class="flex items-center justify-between text-slate-400">
                                <span>User Agent</span>
                                <span class="text-slate-300 text-[11px] truncate max-w-md" x-text="currentLog?.user_agent || '—'"></span>
                            </div>
                        </div>
                    </div>

                    {{-- Tab 2: Request Payload --}}
                    <div x-show="activeTab === 'request'" class="space-y-4">
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-semibold text-slate-300">Request Headers (Sanitized)</span>
                                <button type="button" @click="copyJson(currentLog?.request_headers)"
                                        class="text-indigo-400 hover:text-indigo-300 text-[11px]">
                                    Salin Headers
                                </button>
                            </div>
                            <pre class="p-3 rounded-xl bg-slate-950 border border-slate-800 text-[11px] font-mono text-slate-300 overflow-x-auto max-h-48"
                                 x-text="JSON.stringify(currentLog?.request_headers ?? {}, null, 2)"></pre>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-semibold text-slate-300">Request Body (Masked)</span>
                                <button type="button" @click="copyJson(currentLog?.request_body)"
                                        class="text-indigo-400 hover:text-indigo-300 text-[11px]">
                                    Salin Body
                                </button>
                            </div>
                            <pre class="p-3 rounded-xl bg-slate-950 border border-slate-800 text-[11px] font-mono text-emerald-400 overflow-x-auto max-h-56"
                                 x-text="JSON.stringify(currentLog?.request_body ?? {}, null, 2)"></pre>
                        </div>
                    </div>

                    {{-- Tab 3: Response Payload --}}
                    <div x-show="activeTab === 'response'" class="space-y-4">
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-semibold text-slate-300">Response Headers</span>
                                <button type="button" @click="copyJson(currentLog?.response_headers)"
                                        class="text-indigo-400 hover:text-indigo-300 text-[11px]">
                                    Salin Headers
                                </button>
                            </div>
                            <pre class="p-3 rounded-xl bg-slate-950 border border-slate-800 text-[11px] font-mono text-slate-300 overflow-x-auto max-h-48"
                                 x-text="JSON.stringify(currentLog?.response_headers ?? {}, null, 2)"></pre>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-semibold text-slate-300">Response Body</span>
                                <button type="button" @click="copyJson(currentLog?.response_body)"
                                        class="text-indigo-400 hover:text-indigo-300 text-[11px]">
                                    Salin Body
                                </button>
                            </div>
                            <pre class="p-3 rounded-xl bg-slate-950 border border-slate-800 text-[11px] font-mono text-sky-400 overflow-x-auto max-h-64"
                                 x-text="typeof currentLog?.response_body === 'string' ? currentLog?.response_body : JSON.stringify(currentLog?.response_body ?? {}, null, 2)"></pre>
                        </div>
                    </div>

                    {{-- Tab 4: Error Message --}}
                    <div x-show="activeTab === 'error'" class="space-y-2">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="font-semibold text-rose-400">Exception Message & Trace</span>
                            <button type="button" @click="copyJson(currentLog?.error_message)"
                                    class="text-rose-400 hover:text-rose-300 text-[11px]">
                                Salin Error
                            </button>
                        </div>
                        <pre class="p-4 rounded-xl bg-rose-950/20 border border-rose-900/40 text-[11px] font-mono text-rose-300 overflow-x-auto whitespace-pre-wrap"
                             x-text="currentLog?.error_message || 'Tidak ada exception tercatat.'"></pre>
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="p-4 border-t border-slate-800 bg-slate-900/80 flex items-center justify-between">
                    <span class="text-slate-400 text-[11px]" x-show="copied">✓ Tersalin ke clipboard!</span>
                    <span class="text-slate-500 text-[11px]" x-show="!copied">Sensitive data (PIN, Password, Token) otomatis dimasking</span>

                    <button type="button"
                            @click="modalOpen = false"
                            class="px-4 py-2 rounded-xl text-xs font-medium text-white bg-slate-800 hover:bg-slate-700 transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

