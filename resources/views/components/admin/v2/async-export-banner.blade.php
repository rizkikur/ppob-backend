@once
    <script nonce="{{ $csp_nonce ?? '' }}">
        window.asyncExport = function (asyncUrl) {
            return {
                activeExportJob: null,
                exportPollingTimer: null,
                isExporting: false,
                async startAsyncExport() {
                    if (this.isExporting) return;
                    this.isExporting = true;
                    window.dispatchEvent(new CustomEvent('v2:export-state', { detail: { isExporting: true } }));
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
                            this.finishExportError(data.message || 'Gagal menjadwalkan export.');
                        }
                    } catch (e) {
                        this.finishExportError('Terjadi kesalahan jaringan saat menjadwalkan export.');
                    }
                },
                pollExportStatus(statusUrl) {
                    if (!statusUrl) return;
                    if (this.exportPollingTimer) {
                        clearInterval(this.exportPollingTimer);
                        this.exportPollingTimer = null;
                    }
                    const check = async () => {
                        try {
                            const res = await fetch(statusUrl, {
                                headers: {
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'Accept': 'application/json',
                                },
                            });
                            if (!res.ok) return;
                            const data = await res.json();
                            if (data.success && data.job) {
                                this.activeExportJob = data.job;
                                if (data.job.is_completed || data.job.is_failed) {
                                    clearInterval(this.exportPollingTimer);
                                    this.exportPollingTimer = null;
                                    this.isExporting = false;
                                    window.dispatchEvent(new CustomEvent('v2:export-state', { detail: { isExporting: false } }));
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
                finishExportError(message) {
                    this.isExporting = false;
                    window.dispatchEvent(new CustomEvent('v2:export-state', { detail: { isExporting: false } }));
                    this.activeExportJob = {
                        status: 'failed',
                        is_completed: false,
                        is_failed: true,
                        error_message: message,
                    };
                },
                dismissExportJob() {
                    if (this.exportPollingTimer) {
                        clearInterval(this.exportPollingTimer);
                        this.exportPollingTimer = null;
                    }
                    this.activeExportJob = null;
                    this.isExporting = false;
                    window.dispatchEvent(new CustomEvent('v2:export-state', { detail: { isExporting: false } }));
                },
            };
        };
    </script>
@endonce

<section x-show="activeExportJob" x-cloak aria-live="polite"
         class="rounded-lg border px-gutter-lg py-gutter-md flex flex-col gap-gutter-sm"
         :class="activeExportJob?.is_failed ? 'border-error/30 bg-error-container text-on-error-container' : (activeExportJob?.is_completed ? 'border-success/30 bg-success-container text-on-success-container' : 'border-outline-variant bg-surface-card text-on-surface')">
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex items-center gap-gutter-sm min-w-0">
            <span class="material-symbols-outlined text-title-lg"
                  :class="!activeExportJob?.is_completed && !activeExportJob?.is_failed ? 'animate-spin text-primary' : ''"
                  x-text="activeExportJob?.is_failed ? 'error' : (activeExportJob?.is_completed ? 'check_circle' : 'progress_activity')"></span>
            <div class="min-w-0">
                <p class="font-label text-label-md font-semibold truncate" x-text="activeExportJob?.filename || 'Export CSV'"></p>
                <p class="font-label text-label-sm opacity-85"
                   x-text="activeExportJob?.is_failed
                       ? (activeExportJob?.error_message || 'Export gagal diproses.')
                       : (activeExportJob?.is_completed
                           ? ('Selesai (' + (activeExportJob?.total_rows ?? 0) + ' baris' + (activeExportJob?.formatted_size ? ' • ' + activeExportJob.formatted_size : '') + ')')
                           : ('Memproses ' + (activeExportJob?.processed_rows ?? 0) + ' / ' + (activeExportJob?.total_rows ?? 0) + ' baris (' + (activeExportJob?.progress_pct ?? 0) + '%)'))"></p>
            </div>
        </div>
        <div class="flex items-center gap-gutter-sm">
            <a x-show="activeExportJob?.is_completed && activeExportJob?.download_url"
               :href="activeExportJob?.download_url"
               data-no-seamless
               class="min-h-9 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm flex items-center gap-gutter-xs">
                <span class="material-symbols-outlined text-title-sm">download</span>
                <span>Unduh CSV</span>
            </a>
            <button type="button" @click="dismissExportJob()"
                    class="min-h-9 px-gutter-sm py-gutter-xs rounded-md border border-current/20 font-label text-label-sm hover:opacity-80">
                Tutup
            </button>
        </div>
    </div>
    <div x-show="!activeExportJob?.is_completed && !activeExportJob?.is_failed" class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
        <div class="h-full bg-primary transition-all duration-300" :style="'width: ' + (activeExportJob?.progress_pct ?? 0) + '%'"></div>
    </div>
</section>
