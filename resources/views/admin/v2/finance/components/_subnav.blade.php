@php
    $financeTabs = [
        ['route' => 'admin.v2.finance.topups.index', 'match' => 'admin.v2.finance.topups.*', 'icon' => 'payments', 'label' => 'Approval Top-Up'],
        ['route' => 'admin.v2.finance.topup-destination.edit', 'match' => 'admin.v2.finance.topup-destination.*', 'icon' => 'account_balance', 'label' => 'Rekening Tujuan Top-Up'],
        ['route' => 'admin.v2.finance.ledger.index', 'match' => ['admin.v2.finance.ledger.*', 'admin.v2.finance.adjustments.*'], 'icon' => 'menu_book', 'label' => 'Ledger & Mutasi'],
        ['route' => 'admin.v2.finance.reconciliation.balances', 'match' => 'admin.v2.finance.reconciliation.*', 'icon' => 'account_balance', 'label' => 'Rekonsiliasi Provider'],
    ];
@endphp

<nav aria-label="Sub-menu Keuangan" class="flex flex-wrap items-center gap-gutter-sm border-b border-outline-variant pb-gutter-md">
    @foreach($financeTabs as $tab)
        @php $active = request()->routeIs(...(array) $tab['match']); @endphp
        <a href="{{ route($tab['route']) }}"
           class="min-h-10 px-gutter-lg py-gutter-xs rounded-md font-label text-label-md inline-flex items-center gap-gutter-sm transition-colors duration-100 {{ $active ? 'bg-primary-container text-on-primary-container font-semibold' : 'text-on-surface-variant hover:bg-surface-container hover:text-on-surface' }}">
            <span class="material-symbols-outlined text-title-md">{{ $tab['icon'] }}</span>
            <span>{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
