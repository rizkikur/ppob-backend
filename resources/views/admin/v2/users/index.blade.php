@php
    $totalBalanceRupiah = (int) (($metrics['total_balance_cents'] ?? 0) / 100);
    $unverified = max(0, (int) ($metrics['total_users'] ?? 0) - (int) ($metrics['verified_users'] ?? 0));

    $tierOptions = collect($tiers ?? [])->map(fn ($t) => [
        'value' => $t->id,
        'label' => $t->label ?? $t->name,
    ])->values()->all();

    $kycOptions = [
        ['value' => '1', 'label' => 'Terverifikasi'],
        ['value' => '0', 'label' => 'Belum KYC'],
    ];

    $statusOptions = [
        ['value' => '1', 'label' => 'Aktif'],
        ['value' => '0', 'label' => 'Ditangguhkan'],
    ];
@endphp

<x-admin.v2.layouts.app title="Pengguna & Agen" pageTitle="Pengguna & Agen" pageSubtitle="Kelola akun konsumen, reseller, status KYC, dan saldo dompet.">
    <div x-data="{
             ...ajaxTable('{{ route('admin.v2.users.index') }}'),
             ...asyncExport('{{ route('admin.v2.exports.async', 'users') }}')
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         @v2:global-search.window="if ($refs.searchInput) { $refs.searchInput.value = $event.detail; submitFilter(); }"
         @v2-select-change="if (['user_tier_id', 'is_verified', 'is_active'].includes($event.detail.name)) $nextTick(() => submitFilter())"
         class="flex flex-col gap-gutter-xl">

        <div class="flex justify-end">
            <button type="button"
                    @click="startAsyncExport()"
                    :disabled="isExporting"
                    class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container disabled:opacity-60 font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs">
                <span class="material-symbols-outlined text-title-md text-primary" :class="isExporting ? 'animate-spin' : ''" x-text="isExporting ? 'progress_activity' : 'download'">download</span>
                <span x-text="isExporting ? 'Memproses...' : 'Export CSV'">Export CSV</span>
            </button>
        </div>

        {{-- 4 KPI Cards (Stitch Pengguna & Agen) --}}
    <section aria-label="Metrik Pengguna" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg items-stretch">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Total Pengguna</span>
                <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">group</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($metrics['total_users'] ?? 0, 0, ',', '.') }}</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Pengguna Aktif</span>
                <span class="w-9 h-9 rounded-md bg-success-container text-on-success-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">verified_user</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($metrics['active_users'] ?? 0, 0, ',', '.') }}</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Belum KYC</span>
                <span class="w-9 h-9 rounded-md bg-accent-container text-on-accent-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">pending_actions</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($unverified, 0, ',', '.') }}</span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Total Saldo Mengendap</span>
                <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">account_balance_wallet</span>
                </span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format($totalBalanceRupiah, 0, ',', '.') }}</span>
        </div>
    </section>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.users.index') }}" @submit.prevent="submitFilter()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-gutter-md items-end">
                <div class="lg:col-span-2 flex flex-col gap-gutter-xs">
                    <label for="search" class="font-label text-label-sm text-on-surface-variant">Cari Nama / No. HP / Email</label>
                    <div class="relative flex items-center">
                        <span class="material-symbols-outlined text-on-surface-variant text-title-md absolute left-gutter-md pointer-events-none">search</span>
                        <input x-ref="searchInput" type="search" id="search" name="search"
                               value="{{ request('search', $filters['search'] ?? '') }}"
                               @input.debounce.300ms="submitFilter()"
                               placeholder="Cari nama, nomor HP..."
                               class="w-full min-h-10 pl-10 pr-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>
                </div>

                <div>
                    <x-admin.v2.select
                        id="f-user-tier"
                        name="user_tier_id"
                        label="Tipe Akun"
                        placeholder="Semua Tipe"
                        :value="(string) request('user_tier_id', $filters['user_tier_id'] ?? '')"
                        :options="$tierOptions"
                        :searchable="false" />
                </div>

                <div>
                    <x-admin.v2.select
                        id="f-user-kyc"
                        name="is_verified"
                        label="Status KYC"
                        placeholder="Semua KYC"
                        :value="(string) request('is_verified', $filters['is_verified'] ?? '')"
                        :options="$kycOptions"
                        :searchable="false" />
                </div>

                <div>
                    <x-admin.v2.select
                        id="f-user-status"
                        name="is_active"
                        label="Status Akun"
                        placeholder="Semua Status"
                        :value="(string) request('is_active', $filters['is_active'] ?? '')"
                        :options="$statusOptions"
                        :searchable="false" />
                </div>

                <div class="flex items-center gap-gutter-sm">
                    <button type="submit" class="flex-1 min-h-10 px-gutter-md py-gutter-xs rounded-md bg-primary text-on-primary font-label text-label-sm hover:opacity-90 transition-opacity inline-flex items-center justify-center gap-gutter-xs">
                        <span class="material-symbols-outlined text-title-md">filter_list</span>
                        <span x-text="isFetching ? 'Memuat...' : 'Filter'">Filter</span>
                    </button>
                    <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface-variant transition-colors">
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <x-admin.v2.async-export-banner />

        <div x-ref="tableContainer" @click="handleTableClick($event)">
            @include('admin.v2.users.components._user_table')
        </div>
    </div>
</x-admin.v2.layouts.app>
