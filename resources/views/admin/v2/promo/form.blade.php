@php
    $isEdit = isset($promo) && $promo->exists;
    $typeOptions = [
        ['value' => 'discount', 'label' => 'Diskon Langsung (Potong Harga Bayar)'],
        ['value' => 'cashback', 'label' => 'Cashback Saldo (Masuk Wallet Setelah Sukses)'],
    ];
    $valueTypeOptions = [
        ['value' => 'fixed', 'label' => 'Nominal Tetap (Rp)'],
        ['value' => 'percentage', 'label' => 'Persentase (%)'],
    ];
    $categoryOptions = collect($categories ?? [])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name])->values()->all();
    $tierOptions = collect($tiers ?? [])->map(fn ($t) => ['value' => $t->id, 'label' => $t->label ?? $t->name])->values()->all();

    $defaultValue = '';
    if ($isEdit) {
        $defaultValue = $promo->isPercentage()
            ? rtrim(rtrim(number_format($promo->value / 100, 2, '.', ''), '0'), '.')
            : (string) round($promo->value / 100);
    }
    $defaultMaxDiscount = $isEdit && $promo->max_discount_cents ? (string) round($promo->max_discount_cents->toCents() / 100) : '';
    $defaultMinTrx = $isEdit && $promo->min_transaction_cents ? (string) round($promo->min_transaction_cents->toCents() / 100) : '0';
    $defaultBudgetLimit = $isEdit && $promo->budget_limit_cents ? (string) round($promo->budget_limit_cents->toCents() / 100) : '';
    $defaultStartsAt = $isEdit && $promo->starts_at ? $promo->starts_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') : '';
    $defaultEndsAt = $isEdit && $promo->ends_at ? $promo->ends_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i') : '';
@endphp

@if($errors->any())
    <div role="alert" class="rounded-md border border-error/30 bg-error-container px-gutter-lg py-gutter-md text-label-md text-on-error-container">
        <ul class="list-disc list-inside space-y-1">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div x-data="{
        valueType: '{{ old('value_type', $isEdit ? $promo->value_type : 'fixed') }}',
        promoType: '{{ old('type', $isEdit ? $promo->type : 'discount') }}'
     }"
     @v2-select-change="if ($event.detail.name === 'value_type') valueType = $event.detail.value; if ($event.detail.name === 'type') promoType = $event.detail.value;"
     class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-xl">

    <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-lg">
        <div class="flex flex-col gap-gutter-xs">
            <label for="code" class="font-label text-label-sm text-on-surface-variant">Kode Promo *</label>
            <input id="code" type="text" name="code" required maxlength="40"
                   value="{{ old('code', $isEdit ? $promo->code : '') }}"
                   placeholder="Contoh: PAYDAY50"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-mono uppercase text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
            <span class="font-label text-label-sm text-on-surface-variant">Huruf kapital, angka, tanda hubung (-), atau garis bawah (_).</span>
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="name" class="font-label text-label-sm text-on-surface-variant">Nama Kampanye *</label>
            <input id="name" type="text" name="name" required maxlength="120"
                   value="{{ old('name', $isEdit ? $promo->name : '') }}"
                   placeholder="Contoh: Promo Gajian Pulsa & Data"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <x-admin.v2.select
            id="p-type"
            name="type"
            label="Tipe Promo *"
            placeholder="Pilih Tipe"
            :value="old('type', $isEdit ? $promo->type : 'discount')"
            :options="$typeOptions"
            :includeBlank="false"
            :searchable="false" />

        <x-admin.v2.select
            id="p-value-type"
            name="value_type"
            label="Skema Perhitungan *"
            placeholder="Pilih Skema"
            :value="old('value_type', $isEdit ? $promo->value_type : 'fixed')"
            :options="$valueTypeOptions"
            :includeBlank="false"
            :searchable="false" />

        <div class="flex flex-col gap-gutter-xs">
            <label for="value" class="font-label text-label-sm text-on-surface-variant"
                   x-text="valueType === 'percentage' ? 'Persentase (%) *' : 'Nominal Potongan / Cashback (Rp) *'"></label>
            <input id="value" type="number" name="value" required min="1" step="0.01"
                   value="{{ old('value', $defaultValue) }}"
                   placeholder="Contoh: 10 atau 5000"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="max_discount_rupiah" class="font-label text-label-sm text-on-surface-variant">Maksimal Potongan / Cashback (Rp)</label>
            <input id="max_discount_rupiah" type="number" name="max_discount_rupiah" min="0" step="1"
                   value="{{ old('max_discount_rupiah', $defaultMaxDiscount) }}"
                   placeholder="Kosongkan jika tanpa batas maksimal"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="min_transaction_rupiah" class="font-label text-label-sm text-on-surface-variant">Minimal Transaksi (Rp)</label>
            <input id="min_transaction_rupiah" type="number" name="min_transaction_rupiah" min="0" step="1"
                   value="{{ old('min_transaction_rupiah', $defaultMinTrx) }}"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="per_user_limit" class="font-label text-label-sm text-on-surface-variant">Batas Klaim per User *</label>
            <input id="per_user_limit" type="number" name="per_user_limit" required min="1" max="1000"
                   value="{{ old('per_user_limit', $isEdit ? $promo->per_user_limit : 1) }}"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="quota" class="font-label text-label-sm text-on-surface-variant">Total Kuota Klaim</label>
            <input id="quota" type="number" name="quota" min="1" step="1"
                   value="{{ old('quota', $isEdit ? $promo->quota : '') }}"
                   placeholder="Kosongkan jika kuota tak terbatas"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="budget_limit_rupiah" class="font-label text-label-sm text-on-surface-variant">Plafon Anggaran Subsidi (Rp)</label>
            <input id="budget_limit_rupiah" type="number" name="budget_limit_rupiah" min="0" step="1"
                   value="{{ old('budget_limit_rupiah', $defaultBudgetLimit) }}"
                   placeholder="Kosongkan jika tanpa batas anggaran"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <x-admin.v2.select
            id="p-category"
            name="target_category_id"
            label="Target Kategori Produk"
            placeholder="Semua Kategori"
            :value="(string) old('target_category_id', $isEdit ? $promo->target_category_id : '')"
            :options="$categoryOptions"
            :searchable="false" />

        <x-admin.v2.select
            id="p-tier"
            name="target_user_tier_id"
            label="Target Tier Pengguna"
            placeholder="Semua Tier"
            :value="(string) old('target_user_tier_id', $isEdit ? $promo->target_user_tier_id : '')"
            :options="$tierOptions"
            :searchable="false" />

        <div class="flex flex-col gap-gutter-xs">
            <label for="starts_at" class="font-label text-label-sm text-on-surface-variant">Mulai Berlaku (WIB)</label>
            <input id="starts_at" type="datetime-local" name="starts_at"
                   value="{{ old('starts_at', $defaultStartsAt) }}"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>

        <div class="flex flex-col gap-gutter-xs">
            <label for="ends_at" class="font-label text-label-sm text-on-surface-variant">Berakhir Pada (WIB)</label>
            <input id="ends_at" type="datetime-local" name="ends_at"
                   value="{{ old('ends_at', $defaultEndsAt) }}"
                   class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
        </div>
    </div>

    <div class="flex flex-col gap-gutter-xs">
        <label for="description" class="font-label text-label-sm text-on-surface-variant">Deskripsi / Syarat &amp; Ketentuan</label>
        <textarea id="description" name="description" rows="3" maxlength="1000"
                  placeholder="Jelaskan syarat dan ketentuan promo untuk referensi internal dan mobile app..."
                  class="w-full px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-body text-body-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ old('description', $isEdit ? $promo->description : '') }}</textarea>
    </div>

    <div class="flex items-center gap-gutter-sm">
        <input type="hidden" name="is_active" value="0">
        <input id="is_active" type="checkbox" name="is_active" value="1"
               @checked(old('is_active', $isEdit ? $promo->is_active : true))
               class="w-4 h-4 rounded border-outline text-primary focus:ring-primary">
        <label for="is_active" class="font-label text-label-md text-on-surface">Aktifkan kampanye promo ini</label>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-gutter-sm pt-gutter-lg border-t border-outline-variant">
        <a href="{{ route('admin.v2.promo.index') }}"
           class="min-h-10 px-gutter-lg py-gutter-sm rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-md text-on-surface-variant inline-flex items-center">
            Batal
        </a>
        <button type="submit"
                class="min-h-10 px-gutter-xl py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined text-title-md">save</span>
            <span>{{ $isEdit ? 'Simpan Perubahan' : 'Buat Kampanye Promo' }}</span>
        </button>
    </div>
</div>
