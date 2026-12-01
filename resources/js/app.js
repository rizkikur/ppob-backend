import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

Alpine.data('ajaxTable', (baseUrl = '') => ({
    baseUrl,
    isFetching: false,
    tableError: '',
    abortController: null,

    destroy() {
        if (this.abortController) {
            this.abortController.abort();
            this.abortController = null;
        }
    },

    submitFilter() {
        const form = this.$refs.filterForm;
        if (!form) return;
        const params = new URLSearchParams(new FormData(form));
        for (const [key, val] of [...params.entries()]) {
            if (!val) params.delete(key);
        }
        const qs = params.toString();
        const targetBase = this.baseUrl || form.action;
        const url = targetBase + (qs ? '?' + qs : '');
        this.fetchTable(url, true);
    },

    resetFilter() {
        if (this.$refs.filterForm) {
            this.$refs.filterForm.reset();
        }
        const targetBase = this.baseUrl || this.$refs.filterForm?.action || window.location.pathname;
        this.fetchTable(targetBase, true);
    },

    handleTableClick(e) {
        const link = e.target.closest('[data-pagination-links] a');
        if (link && link.href) {
            e.preventDefault();
            this.fetchTable(link.href, true);
        }
    },

    async fetchTable(url, pushState = true) {
        if (this.abortController) {
            this.abortController.abort();
        }
        this.abortController = new AbortController();
        this.isFetching = true;
        this.tableError = '';

        try {
            const res = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
                signal: this.abortController.signal,
            });
            if (!res.ok) throw new Error('Gagal memuat data.');

            const html = await res.text();
            const container = this.$refs.tableContainer;
            if (container) {
                Alpine.destroyTree(container);
                container.innerHTML = html;
                Alpine.initTree(container);
            }

            if (pushState) {
                window.history.pushState({}, '', url);
            }
        } catch (err) {
            if (err.name !== 'AbortError') {
                this.tableError = 'Gagal memuat data. Silakan coba lagi.';
            }
        } finally {
            this.isFetching = false;
        }
    },
}));

Alpine.start();
