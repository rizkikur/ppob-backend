<x-admin.v2.layouts.app title="Monitoring Traffic" pageTitle="Monitoring — API Traffic" pageSubtitle="Pantau traffic API real-time, status HTTP, dan latensi server.">
    <section aria-label="Metrik API" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Total Request</span>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($metrics['total_requests'] ?? 0, 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Sukses (2xx)</span>
            <span class="font-headline text-headline-lg text-success tabular-nums">{{ number_format($metrics['success_count'] ?? 0, 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Error (4xx / 5xx)</span>
            <span class="font-headline text-headline-lg text-error tabular-nums">{{ number_format(($metrics['client_error_count'] ?? 0) + ($metrics['server_error_count'] ?? 0), 0, ',', '.') }}</span>
        </div>
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
            <span class="font-label text-label-md text-on-surface-variant">Rata-rata Latensi</span>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format((int) ($metrics['avg_duration_ms'] ?? 0), 0, ',', '.') }} ms</span>
        </div>
    </section>

    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.traffic.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'traffic') }}')
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         class="flex flex-col gap-gutter-xl">

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.traffic.index') }}" @submit.prevent="submitFilter()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md items-end">
                <div class="lg:col-span-2">
                    <label for="search" class="block font-label text-label-sm text-on-surface-variant mb-1">Cari Endpoint / Request ID / IP</label>
                    <input type="search" id="search" name="search" value="{{ request('search', $filters['search'] ?? '') }}" @input.debounce.300ms="submitFilter()" placeholder="/api/v1/..., IP address..."
                           class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                </div>
                <div>
                    <label for="status_category" class="block font-label text-label-sm text-on-surface-variant mb-1">Status HTTP</label>
                    <select id="status_category" name="status_category" @change="submitFilter()"
                            class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        <option value="">Semua</option>
                        <option value="2xx" @selected(($filters['status_category'] ?? '') === '2xx')>2xx Sukses</option>
                        <option value="4xx" @selected(($filters['status_category'] ?? '') === '4xx')>4xx Client Error</option>
                        <option value="5xx" @selected(($filters['status_category'] ?? '') === '5xx')>5xx Server Error</option>
                    </select>
                </div>
                <div>
                    <label for="from_date" class="block font-label text-label-sm text-on-surface-variant mb-1">Tanggal</label>
                    <input type="date" id="from_date" name="from_date" value="{{ request('from_date', $filters['from_date'] ?? now()->toDateString()) }}" @change="submitFilter()"
                           class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                </div>
                <div class="flex items-center gap-gutter-sm">
                    <button type="submit" class="flex-1 min-h-10 px-gutter-md py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md">Filter</button>
                    <button type="button"
                            @click="startAsyncExport()"
                            :disabled="isExporting"
                            class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs">
                        <span class="material-symbols-outlined text-title-sm text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                        <span x-text="isExporting ? 'Memproses...' : 'Export CSV'">Export CSV</span>
                    </button>
                    <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface font-label text-label-md text-on-surface-variant">Reset</button>
                </div>
            </form>
        </div>

        <x-admin.v2.async-export-banner />

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.traffic.components._traffic_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
