@extends('admin.layouts.app')

@section('title', 'Audit Trail & Log Aktivitas Admin')

@section('content')
<script nonce="{{ $csp_nonce ?? '' }}">
    window.auditLogViewer = function auditLogViewer() {
        return {
            modalOpen: false,
            currentLog: null,
            copied: false,
            showDetail(log) {
                this.currentLog = log;
                this.modalOpen = true;
                this.copied = false;
            },
            copyPayload() {
                const text = JSON.stringify(this.currentLog?.changes ?? {}, null, 2);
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
            window.Alpine.data('auditLogViewer', window.auditLogViewer);
        } catch (e) {}
    }
</script>
<div class="space-y-6" x-data="{ ...auditLogViewer(), ...v1AsyncExport('{{ route('admin.exports.async', 'audit_logs') }}') }">
    {{-- Header Section --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white tracking-tight">Audit Trail & Log Aktivitas</h1>
                    <p class="text-sm text-slate-400">Pencatatan append-only seluruh tindakan administratif sistem dan intervensi operasional</p>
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
                Immutable Append-Only
            </span>
        </div>
    </div>

    @include('admin.components._async_export_banner')

    {{-- Filter Panel --}}
    <div class="relative z-20 rounded-2xl bg-slate-900/60 border border-slate-800 p-4 sm:p-5 backdrop-blur-sm">
        <form x-ref="filterForm" method="GET" action="{{ route('admin.audit_logs.index') }}" class="space-y-4">
            {{-- Row 1: Keyword & Dropdown Filters (4 Equal Columns) --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 items-end">
                {{-- Search Keyword --}}
                <div class="min-w-0 flex flex-col gap-gutter-xs">
                    <label for="audit_search" class="font-label text-label-sm text-on-surface-variant">Cari Keyword</label>
                    <div class="relative">
                        <input id="audit_search" type="text" name="search" value="{{ request('search') }}"
                               placeholder="Alasan, ID target, IP..."
                               class="w-full min-h-10 bg-surface border border-outline rounded-xl pl-9 pr-3.5 py-2 text-sm text-on-surface placeholder:text-on-surface-variant focus:outline-none focus:border-primary focus:ring-1 focus:ring-primary transition-colors">
                        <svg class="w-4 h-4 text-on-surface-variant absolute left-3 top-3 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                </div>

                {{-- Admin Filter --}}
                <div class="min-w-0">
                    <x-admin.v2.select
                        id="audit_admin_id"
                        name="admin_id"
                        label="Administrator"
                        placeholder="Semua Admin"
                        :value="(string) request('admin_id', '')"
                        :options="$admins->map(fn ($adm) => ['value' => (string) $adm->id, 'label' => $adm->name.' ('.($adm->role->value ?? $adm->role).')'])->values()->all()" />
                </div>

                {{-- Action Filter --}}
                <div class="min-w-0">
                    <x-admin.v2.select
                        id="audit_action"
                        name="action"
                        label="Aksi"
                        placeholder="Semua Aksi"
                        :value="(string) request('action', '')"
                        :options="collect($distinctActions)->map(fn ($act) => ['value' => (string) $act, 'label' => (string) $act])->values()->all()" />
                </div>

                {{-- Target Type Filter --}}
                <div class="min-w-0">
                    <x-admin.v2.select
                        id="audit_target_type"
                        name="target_type"
                        label="Tipe Target"
                        placeholder="Semua Target"
                        :value="(string) request('target_type', '')"
                        :options="collect($distinctTargets)->map(fn ($tgt) => ['value' => (string) $tgt, 'label' => (string) $tgt])->values()->all()" />
                </div>
            </div>

            {{-- Row 2: Date Range & Action Buttons --}}
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3.5 pt-3 border-t border-slate-800/80">
                <div class="w-full sm:w-80">
                    <x-admin.v2.date-range
                        label="Rentang Tanggal"
                        startName="date_from"
                        endName="date_to"
                        :startDate="(string) request('date_from', '')"
                        :endDate="(string) request('date_to', '')"
                        :maxDays="365" />
                </div>

                <div class="flex items-center gap-2.5 shrink-0">
                    @if(request()->hasAny(['search', 'admin_id', 'action', 'target_type', 'date_from', 'date_to']))
                        <a href="{{ route('admin.audit_logs.index') }}"
                           class="min-h-10 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-300 hover:text-white text-sm font-medium inline-flex items-center justify-center transition-colors">
                            Reset Filter
                        </a>
                    @endif
                    <button type="submit"
                            class="flex-1 sm:flex-initial min-h-10 px-5 py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm rounded-xl transition-colors inline-flex items-center justify-center gap-1.5 shadow-sm shadow-indigo-600/30">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                        <span>Terapkan Filter</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- Audit Logs Table Card --}}
    <div class="rounded-2xl bg-slate-900/60 border border-slate-800 overflow-hidden shadow-xl backdrop-blur-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-800 bg-slate-900/80 text-xs font-semibold text-slate-400 uppercase tracking-wider">
                        <th class="py-3.5 px-4">Waktu</th>
                        <th class="py-3.5 px-4">Administrator</th>
                        <th class="py-3.5 px-4">Aksi</th>
                        <th class="py-3.5 px-4">Target</th>
                        <th class="py-3.5 px-4">Alasan / Catatan</th>
                        <th class="py-3.5 px-4">IP & Browser</th>
                        <th class="py-3.5 px-4 text-right">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60 text-sm">
                    @forelse($logs as $log)
                        @php
                            // Semantic color for actions
                            $actionColor = match(true) {
                                str_contains($log->action, 'refund') || str_contains($log->action, 'reject') || str_contains($log->action, 'freeze') => 'bg-rose-500/10 text-rose-400 border-rose-500/20',
                                str_contains($log->action, 'approve') || str_contains($log->action, 'credit') => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
                                str_contains($log->action, 'override') || str_contains($log->action, 'reset') || str_contains($log->action, 'toggle') => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
                                str_contains($log->action, 'key') || str_contains($log->action, 'secret') || str_contains($log->action, 'create') => 'bg-indigo-500/10 text-indigo-400 border-indigo-500/20',
                                default => 'bg-slate-700/30 text-slate-300 border-slate-600/30',
                            };
                        @endphp
                        <tr class="hover:bg-slate-800/40 transition-colors">
                            {{-- Timestamp --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="font-medium text-slate-200">{{ $log->created_at->format('d M Y') }}</div>
                                <div class="text-xs text-slate-400">{{ $log->created_at->format('H:i:s') }} <span class="text-slate-600">({{ $log->created_at->diffForHumans() }})</span></div>
                            </td>

                            {{-- Admin --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($log->admin)
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-xs text-indigo-400">
                                            {{ strtoupper(substr($log->admin->name, 0, 1)) }}
                                        </div>
                                        <div>
                                            <div class="font-medium text-white">{{ $log->admin->name }}</div>
                                            <div class="text-xs text-slate-400">{{ $log->admin->email }}</div>
                                        </div>
                                    </div>
                                @else
                                    <span class="text-slate-500 italic">Sistem / ID #{{ $log->admin_id }}</span>
                                @endif
                            </td>

                            {{-- Action Badge --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-medium border font-mono {{ $actionColor }}">
                                    {{ $log->action }}
                                </span>
                            </td>

                            {{-- Target --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($log->target_type)
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded bg-slate-800 text-xs text-slate-300 border border-slate-700/60 font-medium">
                                            {{ $log->target_type }}
                                        </span>
                                        @if($log->target_id)
                                            <span class="text-xs font-mono text-indigo-400">#{{ $log->target_id }}</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-500 text-xs">—</span>
                                @endif
                            </td>

                            {{-- Reason --}}
                            <td class="py-3.5 px-4 max-w-xs">
                                @if($log->reason)
                                    <div class="text-xs text-slate-300 truncate" title="{{ $log->reason }}">
                                        {{ $log->reason }}
                                    </div>
                                @else
                                    <span class="text-slate-500 text-xs italic">Tanpa catatan</span>
                                @endif
                            </td>

                            {{-- IP & Agent --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div class="text-xs font-mono text-slate-300">{{ $log->ip_address ?? '127.0.0.1' }}</div>
                                <div class="text-xs text-slate-500 truncate max-w-[140px]" title="{{ $log->user_agent }}">
                                    {{ $log->user_agent }}
                                </div>
                            </td>

                            {{-- Action Button --}}
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <button type="button"
                                        @click="showDetail({{ json_encode($log) }})"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-medium text-slate-300 hover:text-white transition-colors border border-slate-700/60">
                                    <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>Diff</span>
                                </button>
                                <a href="{{ route('admin.audit_logs.show', $log) }}"
                                   title="Halaman Penuh"
                                   class="p-1.5 rounded-xl text-slate-500 hover:text-white transition-colors">
                                    <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400">
                                <svg class="w-12 h-12 mx-auto text-slate-600 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <p class="text-base font-semibold text-slate-300">Tidak ada log audit yang sesuai filter</p>
                                <p class="text-xs text-slate-500 mt-1">Gunakan tombol reset filter untuk melihat seluruh rekaman log.</p>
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

    {{-- Detail Diff Modal (Alpine.js) --}}
    <div x-show="modalOpen"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         style="display: none;">
        {{-- Backdrop --}}
        <div class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm transition-opacity"
             @click="modalOpen = false"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-3xl rounded-2xl bg-slate-900 border border-slate-800 shadow-2xl p-6 overflow-hidden">
                {{-- Modal Header --}}
                <div class="flex items-center justify-between pb-4 border-b border-slate-800">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-mono font-medium bg-indigo-500/10 text-indigo-400 border border-indigo-500/20"
                                  x-text="currentLog?.action"></span>
                            <span class="text-xs text-slate-400" x-text="formatDate(currentLog?.created_at)"></span>
                        </div>
                        <h3 class="text-lg font-bold text-white mt-1">Detail Perubahan & Payload (Diff)</h3>
                    </div>
                    <button type="button" @click="modalOpen = false" class="p-2 text-slate-400 hover:text-white rounded-xl hover:bg-slate-800">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Modal Body --}}
                <div class="mt-4 space-y-4">
                    {{-- Metadata Grid --}}
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-slate-800/40 p-3.5 rounded-xl border border-slate-800">
                        <div>
                            <div class="text-xs text-slate-500 uppercase">Administrator</div>
                            <div class="text-sm font-medium text-white truncate" x-text="currentLog?.admin?.name ?? 'Sistem'"></div>
                        </div>
                        <div>
                            <div class="text-xs text-slate-500 uppercase">Target</div>
                            <div class="text-sm font-medium text-indigo-400">
                                <span x-text="currentLog?.target_type ?? '—'"></span>
                                <span x-show="currentLog?.target_id" x-text="' #' + currentLog?.target_id"></span>
                            </div>
                        </div>
                        <div>
                            <div class="text-xs text-slate-500 uppercase">IP Address</div>
                            <div class="text-sm font-mono text-slate-300" x-text="currentLog?.ip_address ?? '—'"></div>
                        </div>
                        <div>
                            <div class="text-xs text-slate-500 uppercase">Waktu</div>
                            <div class="text-sm text-slate-300" x-text="formatDate(currentLog?.created_at)"></div>
                        </div>
                    </div>

                    {{-- Reason / Alasan --}}
                    <div class="bg-amber-500/5 border border-amber-500/20 rounded-xl p-3.5">
                        <div class="text-xs font-semibold text-amber-400 uppercase tracking-wider mb-1">Alasan / Catatan Admin</div>
                        <div class="text-sm text-amber-200" x-text="currentLog?.reason ?? 'Tidak ada catatan alasan yang dilampirkan.'"></div>
                    </div>

                    {{-- Payload Changes JSON Viewer --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-medium text-slate-400 uppercase tracking-wider">Payload Changes (`changes` JSON)</span>
                            <button type="button" @click="copyPayload()" class="text-xs text-indigo-400 hover:text-indigo-300 font-medium">
                                <span x-text="copied ? 'Tersalin!' : 'Salin JSON'"></span>
                            </button>
                        </div>
                        <pre class="bg-slate-950 p-4 rounded-xl border border-slate-800 text-xs font-mono text-slate-200 overflow-x-auto max-h-80"
                             x-text="JSON.stringify(currentLog?.changes ?? {}, null, 2)"></pre>
                    </div>

                    {{-- User Agent --}}
                    <div>
                        <div class="text-xs text-slate-500 uppercase mb-1">User Agent</div>
                        <div class="text-xs font-mono text-slate-400 bg-slate-950/60 p-2.5 rounded-lg border border-slate-800 break-all"
                             x-text="currentLog?.user_agent ?? '—'"></div>
                    </div>
                </div>

                {{-- Modal Footer --}}
                <div class="mt-6 flex justify-end">
                    <button type="button" @click="modalOpen = false"
                            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sm font-medium text-white transition-colors">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>


@endsection
