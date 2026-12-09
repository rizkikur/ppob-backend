@extends('admin.layouts.app')

@section('title', 'Buku Besar & Ledger Mutasi Saldo (Double-Entry)')

@section('content')
<div class="space-y-6"
     x-data="{
         activeExportJob: null,
         exportPollingTimer: null,
         isExporting: false,
         async startAsyncExport() {
             if (this.isExporting) return;
             this.isExporting = true;
             this.activeExportJob = { status: 'pending', filename: 'Menyiapkan export CSV...', progress_pct: 0, total_rows: 0, processed_rows: 0, is_completed: false, is_failed: false };
             const payload = {};
             if (this.$refs.filterForm) {
                 for (const [k, v] of new FormData(this.$refs.filterForm).entries()) {
                     if (typeof v === 'string' && v.trim() !== '') payload[k] = v.trim();
                 }
             }
             try {
                 const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                 const res = await fetch('{{ route('admin.exports.async', 'ledger') }}', {
                     method: 'POST',
                     headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                     body: JSON.stringify(payload)
                 });
                 const data = await res.json();
                 if (res.ok && data.success && data.job) {
                     this.activeExportJob = data.job;
                     this.pollExportStatus(data.job.status_url);
                 } else {
                     this.isExporting = false;
                     this.activeExportJob = { status: 'failed', is_failed: true, is_completed: false, error_message: data.message || 'Gagal menjadwalkan export.' };
                 }
             } catch (e) {
                 this.isExporting = false;
                 this.activeExportJob = { status: 'failed', is_failed: true, is_completed: false, error_message: 'Terjadi kesalahan jaringan.' };
             }
         },
         pollExportStatus(statusUrl) {
             if (!statusUrl) return;
             if (this.exportPollingTimer) clearInterval(this.exportPollingTimer);
             const check = async () => {
                 try {
                     const res = await fetch(statusUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                     if (!res.ok) return;
                     const data = await res.json();
                     if (data.success && data.job) {
                         this.activeExportJob = data.job;
                         if (data.job.is_completed || data.job.is_failed) {
                             clearInterval(this.exportPollingTimer);
                             this.exportPollingTimer = null;
                             this.isExporting = false;
                             if (data.job.is_completed && data.job.download_url) window.location.assign(data.job.download_url);
                         }
                     }
                 } catch (e) {}
             };
             this.exportPollingTimer = setInterval(check, 2000);
             check();
         },
         dismissExportJob() {
             if (this.exportPollingTimer) clearInterval(this.exportPollingTimer);
             this.exportPollingTimer = null;
             this.activeExportJob = null;
             this.isExporting = false;
         }
     }">
    {{-- Header & Quick Actions --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-semibold tracking-tight text-white">Riwayat Mutasi Saldo</h1>
            <p class="mt-1 text-base text-slate-400">Telusuri saldo masuk, saldo keluar, dan referensi tiap mutasi.</p>
        </div>

        <div class="flex items-center gap-3">
            <button type="button"
                    @click="startAsyncExport()"
                    :disabled="isExporting"
                    class="px-4 py-2 bg-emerald-600/10 hover:bg-emerald-600/20 disabled:opacity-60 text-emerald-400 border border-emerald-500/30 font-semibold text-xs rounded-xl transition-all flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                <span x-text="isExporting ? 'Memproses...' : 'Ekspor CSV'">Ekspor CSV</span>
            </button>

            <a href="{{ route('admin.finance.adjustments.create') }}"
               class="px-4 py-2 bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 text-white font-bold text-xs rounded-xl transition-all shadow-lg shadow-indigo-600/30 flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                <span>Penyesuaian Saldo</span>
            </a>
        </div>
    </div>

    {{-- Async Export Progress Banner --}}
    <div x-show="activeExportJob" x-cloak class="bg-slate-900/80 border border-slate-700 rounded-2xl p-4 space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold text-white" x-text="activeExportJob?.filename || 'Export CSV'"></p>
                <p class="text-[11px] text-slate-400"
                   x-text="activeExportJob?.is_failed
                       ? (activeExportJob?.error_message || 'Export gagal diproses.')
                       : (activeExportJob?.is_completed
                           ? ('Selesai (' + (activeExportJob?.total_rows ?? 0) + ' baris)')
                           : ('Memproses ' + (activeExportJob?.processed_rows ?? 0) + ' / ' + (activeExportJob?.total_rows ?? 0) + ' baris (' + (activeExportJob?.progress_pct ?? 0) + '%)'))"></p>
            </div>
            <div class="flex items-center gap-2">
                <a x-show="activeExportJob?.is_completed && activeExportJob?.download_url"
                   :href="activeExportJob?.download_url"
                   class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold">Unduh CSV</a>
                <button type="button" @click="dismissExportJob()" class="px-3 py-1.5 rounded-lg border border-slate-700 text-slate-300 text-xs hover:bg-slate-800">Tutup</button>
            </div>
        </div>
        <div x-show="!activeExportJob?.is_completed && !activeExportJob?.is_failed" class="w-full h-1.5 rounded-full bg-slate-800 overflow-hidden">
            <div class="h-full bg-emerald-500 transition-all duration-300" :style="'width: ' + (activeExportJob?.progress_pct ?? 0) + '%'"></div>
        </div>
    </div>

    {{-- Filter Bar --}}
    <div class="bg-slate-900/60 backdrop-blur-md border border-slate-800 rounded-2xl p-4">
        <form x-ref="filterForm" method="GET" action="{{ route('admin.finance.ledger.index') }}" class="grid grid-cols-1 sm:grid-cols-5 gap-3">
            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Cari Pengguna</label>
                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nama / email / phone..."
                       class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500">
            </div>

            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Jenis Mutasi</label>
                <select name="type" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-300 focus:outline-none focus:border-indigo-500">
                    <option value="">Semua (Credit / Debit)</option>
                    <option value="credit" {{ ($filters['type'] ?? '') === 'credit' ? 'selected' : '' }}>Credit (Masuk)</option>
                    <option value="debit" {{ ($filters['type'] ?? '') === 'debit' ? 'selected' : '' }}>Debit (Keluar)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Referensi</label>
                <select name="reference_type" class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-slate-300 focus:outline-none focus:border-indigo-500">
                    <option value="">Semua Referensi</option>
                    <option value="topup" {{ ($filters['reference_type'] ?? '') === 'topup' ? 'selected' : '' }}>Topup Deposit</option>
                    <option value="transaction" {{ ($filters['reference_type'] ?? '') === 'transaction' ? 'selected' : '' }}>Transaksi Pembelian</option>
                    <option value="refund" {{ ($filters['reference_type'] ?? '') === 'refund' ? 'selected' : '' }}>Refund Transaksi</option>
                    <option value="adjustment" {{ ($filters['reference_type'] ?? '') === 'adjustment' ? 'selected' : '' }}>Manual Adjustment</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1">Rentang Tanggal</label>
                <input type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}"
                       class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-indigo-500">
            </div>

            <div class="flex items-end gap-2">
                <button type="submit"
                        class="w-full py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-xs rounded-xl transition-all shadow-md shadow-indigo-600/20">
                    Terapkan
                </button>
                @if(!empty($filters['search']) || !empty($filters['type']) || !empty($filters['reference_type']) || !empty($filters['start_date']))
                    <a href="{{ route('admin.finance.ledger.index') }}"
                       class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-medium rounded-xl transition-colors">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Ledger Table --}}
    <div class="bg-slate-900/60 backdrop-blur-md border border-slate-800 rounded-2xl overflow-hidden shadow-xl">
        @if($mutations->isEmpty())
            <div class="p-12 text-center">
                <svg class="w-12 h-12 text-slate-600 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <h3 class="text-sm font-bold text-white mb-1">Belum Ada Catatan Mutasi</h3>
                <p class="text-xs text-slate-400">Tidak ada baris mutasi buku besar yang sesuai kriteria pencarian.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-800 bg-slate-900/80 font-semibold text-slate-300">
                            <th class="py-3 px-4">ID & Waktu</th>
                            <th class="py-3 px-4">Pengguna / Mitra</th>
                            <th class="py-3 px-4">Jenis</th>
                            <th class="py-3 px-4">Nominal Mutasi</th>
                            <th class="py-3 px-4">Saldo setelah mutasi</th>
                            <th class="py-3 px-4">Referensi</th>
                            <th class="py-3 px-4">Keterangan / Alasan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/60 text-slate-300">
                        @foreach($mutations as $m)
                            @php
                                $isCredit = $m->type === 'credit';
                            @endphp
                            <tr class="hover:bg-slate-800/40 transition-colors">
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-mono font-medium text-white">#{{ $m->id }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $m->created_at?->format('d M Y H:i:s') }}</div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-white">{{ $m->user?->name ?? 'User #' . $m->user_id }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $m->user?->email ?: $m->user?->phone }}</div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider {{ $isCredit ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-rose-500/10 text-rose-400 border border-rose-500/20' }}">
                                        {{ $isCredit ? '+ CREDIT' : '- DEBIT' }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 font-mono font-bold whitespace-nowrap text-sm {{ $isCredit ? 'text-emerald-400' : 'text-rose-400' }}">
                                    {{ $isCredit ? '+' : '-' }}{{ $m->amount_cents->format() }}
                                </td>
                                <td class="py-3.5 px-4 font-mono font-bold text-white whitespace-nowrap">
                                    {{ $m->balance_after_cents->format() }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded bg-slate-800 text-[10px] uppercase font-bold text-slate-300 mr-1">{{ $m->reference_type }}</span>
                                    @if($m->reference_id && $m->reference_type === 'topup')
                                        <a href="{{ route('admin.finance.topups.show', $m->reference_id) }}" class="font-medium text-indigo-300 hover:underline">Top-Up #{{ $m->reference_id }}</a>
                                    @elseif($m->reference_id && in_array($m->reference_type, ['transaction', 'refund'], true))
                                        <a href="{{ route('admin.transactions.show', $m->reference_id) }}" class="font-medium text-indigo-300 hover:underline">Transaksi #{{ $m->reference_id }}</a>
                                    @else
                                        <span class="font-mono text-sm text-slate-300">{{ $m->reference_id ? '#'.$m->reference_id : '—' }}</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 max-w-xs truncate text-[11px] text-slate-400" title="{{ $m->note }}">
                                    {{ $m->note ?: '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-800">
                {{ $mutations->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
