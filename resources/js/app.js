import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.hasAttribute('data-admin-confirm')) {
        if (!window.confirm(form.dataset.adminConfirm)) {
            event.preventDefault();
        }
    }
});

document.addEventListener('change', ({ target }) => {
    if (target instanceof HTMLSelectElement && target.hasAttribute('data-admin-submit-on-change')) {
        target.form?.requestSubmit();
    }
});

document.addEventListener('click', ({ target }) => {
    if (target instanceof Element && target.closest('[data-admin-print]')) {
        window.print();
    }
});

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
        window.dispatchEvent(new CustomEvent('v2:filters-reset'));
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
                this.$dispatch('v2-table-updated', { url });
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

Alpine.data('selectSearch', (config = {}) => ({
    open: false,
    query: '',
    value: config.value ?? '',
    defaultValue: config.defaultValue ?? '',
    placeholder: config.placeholder ?? 'Pilih...',
    options: config.options ?? [],

    get selectedLabel() {
        const found = this.options.find(o => String(o.value) === String(this.value));
        return found ? found.label : this.placeholder;
    },

    get filteredOptions() {
        const q = this.query.trim().toLowerCase();
        if (!q) return this.options;
        return this.options.filter(o => String(o.label).toLowerCase().includes(q));
    },

    toggle() {
        this.open = !this.open;
        if (this.open) {
            this.query = '';
            this.$nextTick(() => this.$refs.searchBox?.focus());
        }
    },

    choose(val) {
        this.value = String(val);
        this.open = false;
        this.query = '';
        this.$dispatch('v2-select-change', { name: this.$root.dataset.selectName || '', value: this.value });
    },

    reset() {
        this.value = String(this.defaultValue);
        this.open = false;
        this.query = '';
    },
}));

Alpine.data('dateRangePicker', (config = {}) => ({
    open: false,
    startDate: config.startDate || '',
    endDate: config.endDate || '',
    hoverDate: '',
    maxDays: config.maxDays ?? 31,
    rangeError: '',
    viewYear: new Date().getFullYear(),
    viewMonth: new Date().getMonth(),
    monthNames: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
    shortMonths: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],

    init() {
        if (this.startDate) {
            const parts = this.startDate.split('-').map(Number);
            if (parts.length === 3 && !isNaN(parts[0]) && !isNaN(parts[1])) {
                this.viewYear = parts[0];
                this.viewMonth = parts[1] - 1;
            }
        }
    },

    get monthLabel() {
        return `${this.monthNames[this.viewMonth]} ${this.viewYear}`;
    },

    get displayRange() {
        const fmt = (iso) => {
            if (!iso) return '';
            const [y, m, d] = iso.split('-').map(Number);
            return `${String(d).padStart(2, '0')} ${this.shortMonths[m - 1]} ${y}`;
        };
        if (this.startDate && this.endDate) {
            return this.startDate === this.endDate
                ? fmt(this.startDate)
                : `${fmt(this.startDate)} – ${fmt(this.endDate)}`;
        }
        return this.startDate ? `${fmt(this.startDate)} – Pilih akhir` : 'Pilih rentang tanggal';
    },

    get calendarDays() {
        const firstDay = new Date(this.viewYear, this.viewMonth, 1).getDay();
        const daysInMonth = new Date(this.viewYear, this.viewMonth + 1, 0).getDate();
        const cells = [];
        for (let i = 0; i < firstDay; i++) cells.push(null);
        for (let d = 1; d <= daysInMonth; d++) {
            const iso = `${this.viewYear}-${String(this.viewMonth + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
            cells.push({ day: d, iso });
        }
        return cells;
    },

    prevMonth() {
        if (this.viewMonth === 0) { this.viewMonth = 11; this.viewYear--; }
        else { this.viewMonth--; }
    },

    nextMonth() {
        if (this.viewMonth === 11) { this.viewMonth = 0; this.viewYear++; }
        else { this.viewMonth++; }
    },

    pick(iso) {
        if (!this.startDate || (this.startDate && this.endDate)) {
            this.startDate = iso;
            this.endDate = '';
            this.hoverDate = iso;
            this.rangeError = '';
        } else {
            const start = iso < this.startDate ? iso : this.startDate;
            const end = iso < this.startDate ? this.startDate : iso;
            const diffDays = Math.round((new Date(`${end}T00:00:00`) - new Date(`${start}T00:00:00`)) / 86400000) + 1;
            if (diffDays > this.maxDays) {
                this.rangeError = `Maksimal rentang ${this.maxDays} hari.`;
                return;
            }
            this.startDate = start;
            this.endDate = end;
            this.hoverDate = '';
            this.rangeError = '';
            this.$dispatch('v2-date-range-change', { start: this.startDate, end: this.endDate });
            this.open = false;
        }
    },

    isStartOrEnd(iso) {
        return iso === this.startDate || iso === this.endDate;
    },

    isInRange(iso) {
        const end = this.endDate || this.hoverDate;
        if (!this.startDate || !end) return false;
        const min = this.startDate <= end ? this.startDate : end;
        const max = this.startDate <= end ? end : this.startDate;
        return iso > min && iso < max;
    },
}));

Alpine.start();
