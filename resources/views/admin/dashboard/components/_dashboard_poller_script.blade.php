    <script nonce="{{ $csp_nonce ?? '' }}">
        window.dashboardPoller = function dashboardPoller() {
            return {
                eventSource: null,
                isLive: false,
                isRefreshing: false,
                refreshError: '',
                metrics: @json($metrics),
                providers: @json($providers),
                chartData: @json($chartData),
                chartInstance: null,

                init() {
                    this.initChart();
                    window.addEventListener('seamless:before-swap', () => {
                        this.stopStream();
                        if (this.chartInstance) {
                            try { this.chartInstance.destroy(); } catch (e) {}
                            this.chartInstance = null;
                        }
                    }, { once: true });

                    this.handleVisibility = () => {
                        if (!document.hidden && this.isLive) {
                            this.startStream();
                        } else {
                            this.stopStream(false);
                        }
                    };
                    document.addEventListener('visibilitychange', this.handleVisibility);
                },

                handleVisibility: null,

                destroy() {
                    document.removeEventListener('visibilitychange', this.handleVisibility);
                    this.stopStream(false);
                },

                // Buka koneksi Server-Sent Events (SSE)
                startStream() {
                    if (this.eventSource) return;

                    try {
                        this.eventSource = new EventSource('{{ route('admin.dashboard.stream') }}');

                        this.eventSource.addEventListener('initial', (e) => {
                            try {
                                const data = JSON.parse(e.data);
                                this.metrics = data.metrics;
                                this.providers = data.providers;
                            } catch (err) {}
                        });

                        this.eventSource.addEventListener('update', (e) => {
                            try {
                                const data = JSON.parse(e.data);
                                this.metrics = data.metrics;
                                this.providers = data.providers;
                            } catch (err) {}
                        });

                        this.eventSource.onerror = () => {
                            // EventSource otomatis mencoba reconnect setelah 3 detik
                        };
                    } catch (e) {
                        console.warn('SSE tidak didukung browser, fallback ke manual refresh:', e);
                    }
                },

                // Tutup koneksi SSE
                stopStream(setInactive = true) {
                    if (this.eventSource) {
                        this.eventSource.close();
                        this.eventSource = null;
                    }
                    if (setInactive) {
                        this.isLive = false;
                    }
                },

                // Toggle saklar Live SSE ON/OFF
                toggleLiveStream() {
                    this.isLive = !this.isLive;
                    if (this.isLive) {
                        this.startStream();
                    } else {
                        this.stopStream(true);
                    }
                },

                async fetchMetrics() {
                    if (this.isRefreshing) return;
                    this.isRefreshing = true;
                    this.refreshError = '';
                    try {
                        const response = await fetch('{{ route('admin.dashboard.metrics') }}', {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });

                        if (!response.ok) throw new Error();
                        const data = await response.json();
                        this.metrics = data.metrics;
                        this.providers = data.providers;
                    } catch (e) {
                        this.refreshError = 'Ringkasan gagal diperbarui. Coba lagi.';
                    } finally {
                        this.isRefreshing = false;
                    }
                },

                formatRupiah(value) {
                    if (value === null || value === undefined) return 'Rp 0';
                    return 'Rp ' + Number(value).toLocaleString('id-ID');
                },

                initChart() {
                    const ctx = document.getElementById('hourlyTrendChart');
                    if (!ctx || typeof Chart === 'undefined') return;

                    const existingChart = (typeof Chart.getChart === 'function') ? Chart.getChart(ctx) : null;
                    if (existingChart) {
                        try { existingChart.destroy(); } catch (e) {}
                    }
                    if (this.chartInstance) {
                        try { this.chartInstance.destroy(); } catch (e) {}
                        this.chartInstance = null;
                    }

                    this.chartInstance = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: this.chartData.labels,
                            datasets: [
                                {
                                    label: 'Sukses',
                                    data: this.chartData.success,
                                    borderColor: getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-success').trim() || '#6366f1',
                                    backgroundColor: (getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-success').trim() || '#6366f1') + '1A',
                                    borderWidth: 2,
                                    tension: 0.3,
                                    fill: true,
                                    pointRadius: 2,
                                    pointHoverRadius: 5
                                },
                                {
                                    label: 'Gagal',
                                    data: this.chartData.failed,
                                    borderColor: getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-failed').trim() || '#f43f5e',
                                    backgroundColor: (getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-failed').trim() || '#f43f5e') + '0D',
                                    borderWidth: 2,
                                    tension: 0.3,
                                    fill: true,
                                    pointRadius: 2,
                                    pointHoverRadius: 5
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: {
                                intersect: false,
                                mode: 'index'
                            },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    backgroundColor: '#0f172a',
                                    titleColor: '#e2e8f0',
                                    bodyColor: '#e2e8f0',
                                    borderColor: '#334155',
                                    borderWidth: 1,
                                    padding: 10,
                                    cornerRadius: 8
                                }
                            },
                            scales: {
                                x: {
                                    grid: { color: getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-grid').trim() || '#1e293b' },
                                    ticks: { color: getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-ticks').trim() || '#64748b', font: { size: 10 } }
                                },
                                y: {
                                    grid: { color: getComputedStyle(document.documentElement).getPropertyValue('--dashboard-chart-grid').trim() || '#1e293b' },
                                    ticks: { color: '#64748b', font: { size: 10 }, stepSize: 1 },
                                    beginAtZero: true
                                }
                            }
                        }
                    });
                }
            };
        }

        if (window.Alpine) {
            try {
                window.Alpine.data('dashboardPoller', window.dashboardPoller);
            } catch (e) {}
        }
    </script>

