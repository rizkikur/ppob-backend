import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

window.adminConfirm = function adminConfirm(options = {}) {
    window.dispatchEvent(new CustomEvent('admin:confirm', { detail: options }));
};

window.adminToast = function adminToast(message, type = 'success') {
    window.dispatchEvent(new CustomEvent('admin:toast', { detail: { message, type } }));
};

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.hasAttribute('data-admin-confirm') && !form.dataset.adminConfirmed) {
        event.preventDefault();
        window.adminConfirm({
            title: form.dataset.adminConfirmTitle || 'Konfirmasi Tindakan',
            message: form.dataset.adminConfirm,
            confirmLabel: form.dataset.adminConfirmLabel || 'Ya, Lanjutkan',
            onConfirm: () => {
                form.dataset.adminConfirmed = '1';
                form.submit();
            },
        });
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

    async fetchTable(url, pushState = true, { background = false, headers = {} } = {}) {
        if (this.abortController) {
            this.abortController.abort();
        }
        const request = new AbortController();
        this.abortController = request;
        this.isFetching = !background;
        if (!background) this.tableError = '';

        try {
            const res = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                    ...headers,
                },
                signal: request.signal,
            });
            if (!res.ok) throw new Error('Gagal memuat data.');

            const html = await res.text();
            if (this.abortController !== request) return false;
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
            return true;
        } catch (err) {
            if (!background && this.abortController === request && err.name !== 'AbortError') {
                this.tableError = 'Gagal memuat data. Silakan coba lagi.';
            }
            return false;
        } finally {
            if (this.abortController === request) {
                this.abortController = null;
                this.isFetching = false;
            }
        }
    },
}));

function floatingPortal(fixedWidth = null, estimatedHeight = 280) {
    return {
        panelStyle: '',
        updatePosition() {
            const trigger = this.$refs.trigger;
            if (!trigger) return;
            const rect = trigger.getBoundingClientRect();
            const rawWidth = fixedWidth ?? Math.max(rect.width, 180);
            const width = Math.min(rawWidth, window.innerWidth - 16);
            const spaceBelow = window.innerHeight - rect.bottom - 8;
            const spaceAbove = rect.top - 8;
            const openUpward = spaceBelow < estimatedHeight && spaceAbove > spaceBelow;
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8));
            const parts = [
                'position: fixed',
                `left: ${left}px`,
                `width: ${width}px`,
                'max-width: calc(100vw - 16px)',
                'z-index: 9999',
            ];
            if (openUpward) {
                parts.push(`bottom: ${Math.max(8, window.innerHeight - rect.top + 6)}px`);
            } else {
                parts.push(`top: ${Math.min(window.innerHeight - 40, rect.bottom + 6)}px`);
            }
            this.panelStyle = parts.join('; ') + ';';
        },
        handleOutsideClick(event) {
            if (!this.open) return;
            const target = event.target;
            if (this.$root.contains(target) || this.$refs.panel?.contains(target)) {
                return;
            }
            this.open = false;
        },
    };
}

Alpine.data('selectSearch', (config = {}) => ({
    ...floatingPortal(null, 260),
    open: false,
    query: '',
    value: config.value ?? '',
    defaultValue: config.defaultValue ?? '',
    placeholder: config.placeholder ?? 'Pilih...',
    options: config.options ?? [],
    submitOnChange: Boolean(config.submitOnChange),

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
            this.updatePosition();
            this.$nextTick(() => {
                this.updatePosition();
                this.$refs.searchBox?.focus();
            });
        }
    },

    choose(val) {
        this.value = String(val);
        this.open = false;
        this.query = '';
        this.$dispatch('v2-select-change', { name: this.$root.dataset.selectName || '', value: this.value });
        if (this.submitOnChange) {
            this.$nextTick(() => {
                const input = this.$root.querySelector('input[type="hidden"]');
                input?.form?.requestSubmit();
            });
        }
    },

    reset() {
        this.value = String(this.defaultValue);
        this.open = false;
        this.query = '';
    },
}));

Alpine.data('singleDatePicker', (config = {}) => ({
    ...floatingPortal(288, 340),
    open: false,
    date: config.date || '',
    defaultDate: config.defaultDate || '',
    placeholder: config.placeholder || 'Pilih tanggal',
    submitOnChange: Boolean(config.submitOnChange),
    viewYear: new Date().getFullYear(),
    viewMonth: new Date().getMonth(),
    monthNames: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
    shortMonths: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],

    init() {
        this.syncViewToDate(this.date);
    },

    toggle() {
        this.open = !this.open;
        if (this.open) {
            this.updatePosition();
            this.$nextTick(() => this.updatePosition());
        }
    },

    syncViewToDate(iso) {
        if (!iso) return;
        const parts = String(iso).split('-').map(Number);
        if (parts.length === 3 && !isNaN(parts[0]) && !isNaN(parts[1])) {
            this.viewYear = parts[0];
            this.viewMonth = parts[1] - 1;
        }
    },

    get monthLabel() {
        return `${this.monthNames[this.viewMonth]} ${this.viewYear}`;
    },

    get displayDate() {
        if (!this.date) return this.placeholder;
        const [y, m, d] = String(this.date).split('-').map(Number);
        if (!y || !m || !d) return this.placeholder;
        return `${String(d).padStart(2, '0')} ${this.shortMonths[m - 1]} ${y}`;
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
        this.date = iso;
        this.open = false;
        this.$dispatch('v2-date-change', { name: this.$root.dataset.dateName || '', value: this.date });
        if (this.submitOnChange) {
            this.$nextTick(() => {
                const input = this.$root.querySelector('input[type="hidden"]');
                input?.form?.requestSubmit();
            });
        }
    },

    pickToday() {
        const now = new Date();
        const iso = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        this.syncViewToDate(iso);
        this.pick(iso);
    },

    clear() {
        this.pick('');
    },

    reset() {
        this.date = this.defaultDate;
        this.syncViewToDate(this.date);
        this.open = false;
    },
}));

Alpine.data('singleDateTimePicker', (config = {}) => ({
    ...floatingPortal(304, 420),
    open: false,
    value: config.value || '',
    datePart: '',
    hour: '00',
    minute: '00',
    second: '00',
    placeholder: config.placeholder || 'Pilih tanggal & waktu',
    viewYear: new Date().getFullYear(),
    viewMonth: new Date().getMonth(),
    monthNames: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
    shortMonths: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],

    init() {
        this.parseFromValue(this.value);
    },

    parseFromValue(val) {
        if (!val) {
            this.datePart = '';
            return;
        }
        const [d, t] = String(val).split('T');
        if (d) {
            this.datePart = d;
            this.syncViewToDate(d);
        }
        if (t) {
            const parts = t.split(':');
            this.hour = String(Math.min(23, Math.max(0, parseInt(parts[0] || '0', 10) || 0))).padStart(2, '0');
            this.minute = String(Math.min(59, Math.max(0, parseInt(parts[1] || '0', 10) || 0))).padStart(2, '0');
            this.second = String(Math.min(59, Math.max(0, parseInt(parts[2] || '0', 10) || 0))).padStart(2, '0');
        }
    },

    toggle() {
        this.open = !this.open;
        if (this.open) {
            this.updatePosition();
            this.$nextTick(() => this.updatePosition());
        }
    },

    syncViewToDate(iso) {
        if (!iso) return;
        const parts = String(iso).split('-').map(Number);
        if (parts.length === 3 && !isNaN(parts[0]) && !isNaN(parts[1])) {
            this.viewYear = parts[0];
            this.viewMonth = parts[1] - 1;
        }
    },

    get monthLabel() {
        return `${this.monthNames[this.viewMonth]} ${this.viewYear}`;
    },

    get displayValue() {
        if (!this.value || !this.datePart) return this.placeholder;
        const [y, m, d] = String(this.datePart).split('-').map(Number);
        if (!y || !m || !d) return this.placeholder;
        return `${String(d).padStart(2, '0')} ${this.shortMonths[m - 1]} ${y}, ${this.hour}:${this.minute}:${this.second} WIB`;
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

    commit() {
        if (!this.datePart) {
            this.value = '';
            return;
        }
        const h = String(Math.min(23, Math.max(0, parseInt(this.hour || '0', 10) || 0))).padStart(2, '0');
        const m = String(Math.min(59, Math.max(0, parseInt(this.minute || '0', 10) || 0))).padStart(2, '0');
        const s = String(Math.min(59, Math.max(0, parseInt(this.second || '0', 10) || 0))).padStart(2, '0');
        this.hour = h;
        this.minute = m;
        this.second = s;
        this.value = `${this.datePart}T${h}:${m}:${s}`;
    },

    pickDate(iso) {
        this.datePart = iso;
        this.commit();
    },

    onTimeInput() {
        if (!this.datePart) {
            const now = new Date();
            this.datePart = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
            this.syncViewToDate(this.datePart);
        }
        this.commit();
    },

    pickNow() {
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        }).formatToParts(new Date());
        const get = (type) => parts.find((p) => p.type === type)?.value || '00';
        this.datePart = `${get('year')}-${get('month')}-${get('day')}`;
        this.hour = get('hour') === '24' ? '00' : get('hour');
        this.minute = get('minute');
        this.second = get('second');
        this.syncViewToDate(this.datePart);
        this.commit();
    },

    clear() {
        this.datePart = '';
        this.value = '';
        this.open = false;
    },
}));

Alpine.data('dateRangePicker', (config = {}) => ({
    ...floatingPortal(320, 360),
    open: false,
    startDate: config.startDate || '',
    endDate: config.endDate || '',
    defaultStartDate: config.defaultStartDate ?? '',
    defaultEndDate: config.defaultEndDate ?? '',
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

    toggle() {
        this.open = !this.open;
        if (this.open) {
            this.updatePosition();
            this.$nextTick(() => this.updatePosition());
        }
    },

    reset() {
        this.startDate = this.defaultStartDate;
        this.endDate = this.defaultEndDate;
        this.hoverDate = '';
        this.rangeError = '';
        this.open = false;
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
