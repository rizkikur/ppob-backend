@once
    <script nonce="{{ $csp_nonce ?? '' }}">
        window.v1AsyncExport = function (asyncUrl) {
            return {
                activeExportJob: null,
                exportPollingTimer: null,
                isExporting: false,
                async startAsyncExport() {
                    if (this.isExporting) return;
                    this.isExporting = true;
                    this.activeExportJob = {
                        status: 'pending',
                        filename: 'Menyiapkan export CSV...',
                        progress_pct: 0,
                        total_rows: 0,
                        processed_rows: 0,
                        is_completed: false,
                        is_failed: false,
                    };

                    const payload = {};
                    const form = this.$refs?.filterForm || document.querySelector('form[data-export-filter-form]');
                    if (form) {
                        for (const [k, v] of new FormData(form).entries()) {
                            if (typeof v === 'string' && v.trim() !== '') {
                                payload[k] = v.trim();
                            }
                        }
                    }

                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                        const res = await fetch(asyncUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                            },
                            body: JSON.stringify(payload),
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
                                    if (data.job.is_completed && data.job.download_url) {
                                        window.location.assign(data.job.download_url);
                                    }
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
                },
            };
        };
    </script>
@endonce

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
