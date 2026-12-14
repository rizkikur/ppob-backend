@php
    $canManage = auth('admin')->user()?->can('manage-promos') ?? false;
    $typeOptions = [
        ['value' => 'discount', 'label' => 'Diskon Langsung'],
        ['value' => 'cashback', 'label' => 'Cashback Saldo'],
    ];
    $statusOptions = [
        ['value' => 'active', 'label' => 'Aktif'],
        ['value' => 'scheduled', 'label' => 'Terjadwal'],
        ['value' => 'expired', 'label' => 'Berakhir'],
        ['value' => 'inactive', 'label' => 'Nonaktif'],
    ];
    $categoryOptions = collect($categories ?? [])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name])->values()->all();

    $activeCount = $kpi['active_count'] ?? 0;
    $totalUsed = $kpi['total_used_count'] ?? 0;
    $discountUsed = $kpi['discount_used_count'] ?? 0;
    $cashbackUsed = $kpi['cashback_used_count'] ?? 0;
    $discountPct = $totalUsed > 0 ? round(($discountUsed / $totalUsed) * 100, 1) : 0;

    $budgetUsedRupiah = (int) round(($kpi['total_budget_used_cents'] ?? 0) / 100);
    $activeLimitRupiah = (int) round(($kpi['active_budget_limit_cents'] ?? 0) / 100);
    $remainingRupiah = (int) round(($kpi['remaining_budget_cents'] ?? 0) / 100);
    $utilizationPct = $kpi['budget_utilization_pct'] ?? 0;

    $budgetHealth = $utilizationPct >= 90 ? ['label' => 'Kritis', 'class' => 'bg-error-container text-on-error-container'] :
        ($utilizationPct >= 70 ? ['label' => 'Waspada', 'class' => 'bg-accent-container text-on-accent-container'] :
        ['label' => 'Sehat', 'class' => 'bg-success-container text-on-success-container']);
@endphp

<x-admin.v2.layouts.app title="Promo & Cashback" pageTitle="Promo & Cashback" pageSubtitle="Kelola kode promo, kuota klaim, dan anggaran subsidi kampanye secara real-time">
    {{-- Header Actions Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div class="flex items-center gap-gutter-sm text-label-sm text-on-surface-variant">
            <span class="material-symbols-outlined text-title-md text-primary">local_offer</span>
            <span>Total {{ number_format($kpi['total_campaigns'] ?? 0, 0, ',', '.') }} kampanye terdaftar</span>
        </div>

        <div class="flex flex-wrap items-center gap-gutter-sm">
            <button type="button"
                    x-data="{ exporting: false }"
                    @v2:export-state.window="exporting = $event.detail.isExporting"
                    @click="$dispatch('v2:start-export')"
                    :disabled="exporting"
                    class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface-card hover:bg-surface-container disabled:opacity-60 font-label text-label-md text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
                <span class="material-symbols-outlined text-title-md" :class="exporting ? 'animate-spin' : ''" x-text="exporting ? 'progress_activity' : 'download'">download</span>
                <span x-text="exporting ? 'Memproses Export...' : 'Unduh Laporan (CSV)'">Unduh Laporan (CSV)</span>
            </button>

            @if($canManage)
                <a href="{{ route('admin.v2.promo.create') }}" data-no-seamless
                   class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90 transition-opacity">
                    <span class="material-symbols-outlined text-title-md">add_circle</span>
                    <span>Buat Promo Baru</span>
                </a>
            @endif
        </div>
    </div>

    {{-- 4 KPI Summary Cards (Stitch Promo & Cashback) --}}
    <section aria-label="Ringkasan Promo & Cashback" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg items-stretch">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Promo Aktif</span>
                <span class="px-gutter-sm py-gutter-xs rounded-full bg-success-container text-on-success-container font-label text-label-sm font-medium">
                    Live
                </span>
            </div>
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($activeCount, 0, ',', '.') }} Kampanye</span>
                <div class="flex flex-wrap items-center gap-gutter-md font-label text-label-sm text-on-surface-variant">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-primary"></span>
                        {{ $kpi['active_discount_count'] ?? 0 }} Diskon Langsung
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-success"></span>
                        {{ $kpi['active_cashback_count'] ?? 0 }} Cashback Saldo
                    </span>
                </div>
            </div>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Total Penggunaan</span>
                <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center">
                    <span class="material-symbols-outlined text-title-md">confirmation_number</span>
                </span>
            </div>
            <div class="flex flex-col gap-gutter-sm">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($totalUsed, 0, ',', '.') }} Klaim</span>
                <div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden flex">
                    <div class="h-full bg-primary" style="width: {{ $discountPct }}%"></div>
                    <div class="h-full bg-success" style="width: {{ $totalUsed > 0 ? max(0, 100 - $discountPct) : 0 }}%"></div>
                </div>
                <span class="font-label text-label-sm text-on-surface-variant tabular-nums">
                    Diskon: {{ number_format($discountUsed, 0, ',', '.') }} • Cashback: {{ number_format($cashbackUsed, 0, ',', '.') }}
                </span>
            </div>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Subsidi Terpakai</span>
                <span class="px-gutter-sm py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-label text-label-sm font-medium tabular-nums">
                    {{ number_format($utilizationPct, 1, ',', '.') }}% Terserap
                </span>
            </div>
            <div class="flex flex-col gap-gutter-sm">
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">Rp {{ number_format($budgetUsedRupiah, 0, ',', '.') }}</span>
                <div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
                    <div class="h-full bg-primary rounded-full" style="width: {{ min(100, $utilizationPct) }}%"></div>
                </div>
                <span class="font-label text-label-sm text-on-surface-variant tabular-nums">
                    Plafon aktif: {{ $activeLimitRupiah > 0 ? 'Rp '.number_format($activeLimitRupiah, 0, ',', '.') : 'Tak Terbatas' }}
                </span>
            </div>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col justify-between gap-gutter-md">
            <div class="flex items-center justify-between gap-gutter-sm">
                <span class="font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Sisa Anggaran Aktif</span>
                <span class="px-gutter-sm py-gutter-xs rounded-full {{ $budgetHealth['class'] }} font-label text-label-sm font-medium">
                    {{ $budgetHealth['label'] }}
                </span>
            </div>
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-headline text-headline-lg text-success tabular-nums">
                    {{ $activeLimitRupiah > 0 ? 'Rp '.number_format($remainingRupiah, 0, ',', '.') : 'Tak Terbatas' }}
                </span>
                <span class="font-label text-label-sm text-on-surface-variant">
                    Dipotong dari alokasi pool anggaran kampanye aktif
                </span>
            </div>
        </div>
    </section>

    {{-- Filter & AJAX Table --}}
    <div x-data="{
            ...ajaxTable('{{ route('admin.v2.promo.index') }}'),
            ...asyncExport('{{ route('admin.v2.exports.async', 'promos') }}'),
            copiedCode: '',
            toggleModal: false,
            toggleAction: '',
            toggleCode: '',
            toggleActive: true,
            copyCode(code) {
                navigator.clipboard?.writeText(code);
                this.copiedCode = code;
                setTimeout(() => { if (this.copiedCode === code) this.copiedCode = ''; }, 1800);
            },
            openToggle(actionUrl, code, isActive) {
                this.toggleAction = actionUrl;
                this.toggleCode = code;
                this.toggleActive = isActive;
                this.toggleModal = true;
            }
         }"
         @popstate.window="fetchTable(window.location.href, false)"
         @v2:global-search.window="if ($refs.qInput) { $refs.qInput.value = $event.detail; submitFilter(); }"
         @v2:start-export.window="startAsyncExport()"
         @v2-select-change="if (['type', 'status', 'category_id'].includes($event.detail.name)) $nextTick(() => submitFilter())"
         class="flex flex-col gap-gutter-xl">

        <x-admin.v2.async-export-banner />

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg">
            <form x-ref="filterForm" method="GET" action="{{ route('admin.v2.promo.index') }}" @submit.prevent="submitFilter()" class="flex flex-col gap-gutter-md">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-gutter-md items-end">
                    <div class="lg:col-span-2 flex flex-col gap-gutter-xs">
                        <label for="q" class="font-label text-label-sm text-on-surface-variant">Cari Kode Promo / Nama Kampanye</label>
                        <div class="relative flex items-center">
                            <span class="material-symbols-outlined text-on-surface-variant text-title-md absolute left-gutter-md pointer-events-none">search</span>
                            <input x-ref="qInput" type="search" id="q" name="q"
                                   value="{{ request('q', $filters['q'] ?? '') }}"
                                   @input.debounce.300ms="submitFilter()"
                                   placeholder="Contoh: PAYDAY50, PLNHEMAT..."
                                   class="w-full min-h-10 pl-10 pr-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        </div>
                    </div>

                    <x-admin.v2.select
                        id="f-promo-type"
                        name="type"
                        label="Tipe Promo"
                        placeholder="Semua Tipe"
                        :value="(string) request('type', $filters['type'] ?? '')"
                        :options="$typeOptions"
                        :searchable="false" />

                    <x-admin.v2.select
                        id="f-promo-status"
                        name="status"
                        label="Status"
                        placeholder="Semua Status"
                        :value="(string) request('status', $filters['status'] ?? '')"
                        :options="$statusOptions"
                        :searchable="false" />

                    <x-admin.v2.select
                        id="f-promo-category"
                        name="category_id"
                        label="Target Kategori"
                        placeholder="Semua Kategori"
                        :value="(string) request('category_id', $filters['category_id'] ?? '')"
                        :options="$categoryOptions"
                        :searchable="false" />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-gutter-md pt-gutter-md border-t border-outline-variant">
                    <div class="flex items-center gap-gutter-sm">
                        <button type="submit" class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90 transition-opacity">
                            <span class="material-symbols-outlined text-title-md">filter_list</span>
                            <span x-text="isFetching ? 'Memuat...' : 'Terapkan Filter'">Terapkan Filter</span>
                        </button>
                        <button type="button" @click="resetFilter()" class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-md text-on-surface-variant transition-colors">
                            Reset
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div x-show="tableError" x-cloak class="rounded-md border border-error/30 bg-error-container px-gutter-lg py-gutter-md text-label-md text-on-error-container" x-text="tableError"></div>

        <div x-ref="tableContainer" @click="handleTableClick($event)" :class="{ 'opacity-60 pointer-events-none': isFetching }" class="transition-opacity duration-150">
            @include('admin.v2.promo.components._promo_table')
        </div>

        {{-- Protokol Subsidi Banner --}}
        <div class="bg-surface-card border border-outline-variant rounded-lg px-gutter-lg py-gutter-md flex flex-wrap items-center justify-between gap-gutter-md">
            <div class="flex items-center gap-gutter-sm font-label text-label-sm text-on-surface-variant">
                <span class="material-symbols-outlined text-title-md text-success">verified_user</span>
                <span><strong class="text-on-surface">Protokol Subsidi PPOB:</strong> Diskon memotong nominal tagihan saat checkout; Cashback dikreditkan ke Wallet user setelah transaksi berstatus SUCCESS.</span>
            </div>
        </div>

        {{-- Alpine Modal Konfirmasi Toggle Status --}}
        <div x-show="toggleModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-gutter-lg bg-slate-950/50">
            <div @click.away="toggleModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg shadow-xl">
                <div class="flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface" x-text="toggleActive ? 'Nonaktifkan Promo?' : 'Aktifkan Promo?'"></h3>
                    <button type="button" @click="toggleModal = false" class="w-8 h-8 rounded-md hover:bg-surface-container flex items-center justify-center text-on-surface-variant">
                        <span class="material-symbols-outlined text-title-md">close</span>
                    </button>
                </div>
                <p class="font-body text-body-md text-on-surface-variant">
                    Anda akan <strong x-text="toggleActive ? 'menonaktifkan' : 'mengaktifkan kembali'"></strong> kode promo
                    <span class="font-mono font-semibold text-on-surface" x-text="toggleCode"></span>. Perubahan langsung berlaku di API checkout.
                </p>
                <form method="POST" :action="toggleAction" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div class="flex flex-col gap-gutter-xs">
                        <label for="toggle-reason" class="font-label text-label-sm text-on-surface-variant">Catatan Audit (Opsional)</label>
                        <input id="toggle-reason" type="text" name="reason" maxlength="255" placeholder="Contoh: Penghentian sementara evaluasi anggaran..."
                               class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface focus:border-primary focus:outline-none">
                    </div>
                    <div class="flex items-center justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="toggleModal = false" class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-md text-on-surface-variant">
                            Batal
                        </button>
                        <button type="submit"
                                :class="toggleActive ? 'bg-error text-on-error' : 'bg-primary text-on-primary'"
                                class="min-h-10 px-gutter-lg py-gutter-sm rounded-md font-label text-label-md hover:opacity-90">
                            <span x-text="toggleActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
