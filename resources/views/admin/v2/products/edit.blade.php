<x-admin.v2.layouts.app :title="'Edit Produk '.$product->sku_code" :pageTitle="'Kelola Produk — '.$product->name" pageSubtitle="Ubah informasi katalog dan konfigurasi rute supplier.">
    @include('admin.v2.products.components._subnav')
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <a href="{{ route('admin.v2.products.index') }}" class="inline-flex min-h-10 items-center gap-gutter-sm rounded-md border border-outline px-gutter-md text-label-sm text-on-surface hover:bg-surface-container">
            <span class="material-symbols-outlined text-title-sm">arrow_back</span>Kembali ke katalog
        </a>
        <a href="{{ route('admin.v2.products.prices.edit', $product) }}" class="inline-flex min-h-10 items-center gap-gutter-sm rounded-md bg-primary px-gutter-md text-label-sm font-semibold text-on-primary hover:opacity-90">
            <span class="material-symbols-outlined text-title-sm">sell</span>Atur harga tier
        </a>
    </div>
    @include('admin.v2.products.form', [
        'product' => $product,
        'formAction' => route('admin.v2.products.update', $product),
        'formMethod' => 'PUT',
        'submitLabel' => 'Simpan Perubahan',
    ])
    @include('admin.v2.products.components._supplier_routes', ['product' => $product, 'providers' => $providers])
    <section x-data class="rounded-lg border border-error/30 bg-error-container p-gutter-lg">
        <h2 class="font-label text-label-md font-semibold text-on-error-container">Hapus produk</h2>
        <p class="mt-1 font-label text-label-sm text-on-error-container">Penghapusan dicatat di audit log dan bisa berdampak pada SKU yang sedang ditawarkan.</p>
        <button type="button" @click="$refs.deleteDialog.showModal()" class="mt-gutter-md min-h-10 rounded-md bg-error px-gutter-lg font-label text-label-sm font-semibold text-on-error">
            Hapus produk
        </button>
        <dialog x-ref="deleteDialog" aria-labelledby="delete-product-title" class="m-auto w-full max-w-md rounded-lg border border-outline-variant bg-surface-card p-gutter-xl text-on-surface shadow-xl backdrop:bg-slate-950/50">
            <h3 id="delete-product-title" class="font-headline text-headline-md">Hapus {{ $product->sku_code }}?</h3>
            <p class="mt-gutter-sm font-label text-label-sm text-on-surface-variant">SKU ini tidak akan tersedia lagi di katalog.</p>
            <form method="POST" action="{{ route('admin.v2.products.destroy', $product) }}" class="mt-gutter-lg flex justify-end gap-gutter-sm">
                @csrf
                @method('DELETE')
                <button type="button" autofocus @click="$refs.deleteDialog.close()" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm">Batal</button>
                <button type="submit" class="min-h-10 rounded-md bg-error px-gutter-lg font-label text-label-sm font-semibold text-on-error">Hapus produk</button>
            </form>
        </dialog>
    </section>
</x-admin.v2.layouts.app>
