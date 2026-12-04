@php
    $productTabs = [
        ['route' => 'admin.v2.products.index', 'match' => 'admin.v2.products.index', 'icon' => 'inventory_2', 'label' => 'Katalog Produk'],
        ['route' => 'admin.v2.products.prices.index', 'match' => 'admin.v2.products.prices.*', 'icon' => 'sell', 'label' => 'Daftar Harga'],
        ['route' => 'admin.v2.products.rules.index', 'match' => 'admin.v2.products.rules.*', 'icon' => 'rule', 'label' => 'Aturan Harga'],
        ['route' => 'admin.v2.products.history.index', 'match' => 'admin.v2.products.history.*', 'icon' => 'history', 'label' => 'Riwayat Perubahan Harga'],
    ];
@endphp

<nav aria-label="Sub-menu Produk & Harga" class="flex flex-wrap items-center gap-gutter-sm border-b border-outline-variant pb-gutter-md">
    @foreach($productTabs as $tab)
        @php $active = request()->routeIs($tab['match']); @endphp
        <a href="{{ route($tab['route']) }}"
           class="min-h-10 px-gutter-lg py-gutter-xs rounded-md font-label text-label-md inline-flex items-center gap-gutter-sm transition-colors duration-100 {{ $active ? 'bg-primary-container text-on-primary-container font-semibold' : 'text-on-surface-variant hover:bg-surface-container hover:text-on-surface' }}">
            <span class="material-symbols-outlined text-title-md">{{ $tab['icon'] }}</span>
            <span>{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
