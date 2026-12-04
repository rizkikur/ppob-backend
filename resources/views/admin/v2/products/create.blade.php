<x-admin.v2.layouts.app title="Tambah Produk" pageTitle="Tambah Produk" pageSubtitle="Daftarkan SKU baru ke katalog PPOB.">
    @include('admin.v2.products.components._subnav')
    @include('admin.v2.products.form', [
        'product' => null,
        'formAction' => route('admin.v2.products.store'),
        'formMethod' => 'POST',
        'submitLabel' => 'Simpan Produk',
    ])
</x-admin.v2.layouts.app>