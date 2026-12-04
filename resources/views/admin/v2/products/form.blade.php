@php
    $isEditing = $product !== null;
    $basePrice = $product?->base_price_cents?->toRupiah() ?? '';
    $adminFee = $product?->admin_fee_cents?->toRupiah() ?? 0;
@endphp

@if($errors->any())
    <div role="alert" class="rounded-md border border-error/30 bg-error-container p-gutter-lg text-label-sm text-on-error-container">
        <p class="font-semibold">Periksa kembali data produk.</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<form method="POST" action="{{ $formAction }}" class="flex flex-col gap-gutter-lg rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
    @csrf
    @if($formMethod !== 'POST')
        @method($formMethod)
    @endif
    <div>
        <h2 class="font-headline text-headline-md text-on-surface">Informasi dasar produk</h2>
        <p class="mt-1 font-label text-label-sm text-on-surface-variant">Harga dan status mengikuti validasi dan pencatatan audit dari service katalog yang sama dengan V1.</p>
    </div>
    <div class="grid grid-cols-1 gap-gutter-md md:grid-cols-2 xl:grid-cols-3">
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Kode SKU
            <input name="sku_code" value="{{ old('sku_code', $product?->sku_code) }}" required maxlength="50" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-md text-on-surface">
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Nama produk
            <input name="name" value="{{ old('name', $product?->name) }}" required maxlength="100" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Supplier utama
            <select name="provider_id" required class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                <option value="">Pilih supplier</option>
                @foreach($providers as $provider)
                    <option value="{{ $provider->id }}" @selected((string) old('provider_id', $product?->provider_id) === (string) $provider->id)>{{ $provider->name }} ({{ $provider->code }})</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Kategori
            <select name="category_id" required class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                <option value="">Pilih kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $product?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Operator (opsional)
            <select name="operator_id" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                <option value="">Tanpa operator</option>
                @foreach($operators as $operator)
                    <option value="{{ $operator->id }}" @selected((string) old('operator_id', $product?->operator_id) === (string) $operator->id)>{{ $operator->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Jenis produk
            <select name="product_type" required class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-md text-on-surface">
                <option value="prepaid" @selected(old('product_type', $product?->product_type ?? 'prepaid') === 'prepaid')>Prabayar</option>
                <option value="postpaid" @selected(old('product_type', $product?->product_type) === 'postpaid')>Pascabayar</option>
            </select>
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Harga modal supplier (Rp)
            <input type="number" name="base_price_rupiah" value="{{ old('base_price_rupiah', $basePrice) }}" min="0" step="0.01" required inputmode="decimal" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-md text-on-surface">
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant">Biaya admin default (Rp)
            <input type="number" name="admin_fee_rupiah" value="{{ old('admin_fee_rupiah', $adminFee) }}" min="0" step="0.01" inputmode="decimal" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-md text-on-surface">
        </label>
        <label class="flex flex-col gap-gutter-xs font-label text-label-sm text-on-surface-variant md:col-span-2 xl:col-span-3">Deskripsi
            <textarea name="description" rows="3" maxlength="500" class="rounded-md border border-outline bg-surface p-gutter-md text-label-md text-on-surface">{{ old('description', $product?->description) }}</textarea>
        </label>
    </div>
    <input type="hidden" name="form_submitted" value="1">
    <div class="flex flex-wrap gap-gutter-lg border-t border-outline-variant pt-gutter-md">
        <label class="inline-flex items-center gap-gutter-sm font-label text-label-sm text-on-surface">
            <input type="checkbox" name="is_active" value="1" @checked(old('form_submitted') ? old('is_active') : ($product?->is_active ?? true)) class="h-4 w-4 accent-teal-700"> Aktifkan produk
        </label>
        <label class="inline-flex items-center gap-gutter-sm font-label text-label-sm text-on-surface">
            <input type="checkbox" name="allow_failover" value="1" @checked(old('form_submitted') ? old('allow_failover') : ($product?->allow_failover ?? true)) class="h-4 w-4 accent-teal-700"> Izinkan failover supplier
        </label>
    </div>
    <div class="flex flex-wrap justify-end gap-gutter-sm border-t border-outline-variant pt-gutter-md">
        <a href="{{ route('admin.v2.products.index') }}" class="inline-flex min-h-10 items-center rounded-md border border-outline px-gutter-lg font-label text-label-sm text-on-surface hover:bg-surface-container">Batal</a>
        <button type="submit" class="inline-flex min-h-10 items-center gap-gutter-sm rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary hover:opacity-90">
            <span class="material-symbols-outlined text-title-sm">save</span>{{ $submitLabel }}
        </button>
    </div>
</form>