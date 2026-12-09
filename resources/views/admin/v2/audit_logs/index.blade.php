<x-admin.v2.layouts.app title="Audit Trail Log" pageTitle="Audit Trail Aktivitas Admin" pageSubtitle="Catatan seluruh intervensi manual, perubahan konfigurasi, dan keamanan.">
    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.audit_logs.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'audit_logs') }}')
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         class="flex flex-col gap-gutter-xl">

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.audit_logs.index') }}" @submit.prevent="submitFilter()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md items-end">
                <div class="lg:col-span-2">
                    <label for="search" class="block font-label text-label-sm text-on-surface-variant mb-1">Cari Aksi / Alasan / IP</label>
                    <input type="search" id="search" name="search" value="{{ request('search') }}" @input.debounce.300ms="submitFilter()" placeholder="Contoh: refund, override, 127.0.0.1..."
                           class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                </div>
                <div>
                    <label for="admin_id" class="block font-label text-label-sm text-on-surface-variant mb-1">Admin</label>
                    <select id="admin_id" name="admin_id" @change="submitFilter()"
                            class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        <option value="">Semua Admin</option>
                        @foreach($admins as $adm)
                            <option value="{{ $adm->id }}" @selected((string) request('admin_id') === (string) $adm->id)>{{ $adm->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="action" class="block font-label text-label-sm text-on-surface-variant mb-1">Aksi</label>
                    <select id="action" name="action" @change="submitFilter()"
                            class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        <option value="">Semua Aksi</option>
                        @foreach($distinctActions as $act)
                            <option value="{{ $act }}" @selected(request('action') === $act)>{{ $act }}</option>
                        @endforeach
                    </select>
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
            @include('admin.v2.audit_logs.components._audit_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
