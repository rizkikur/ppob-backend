<nav aria-label="Pilihan rekonsiliasi" class="flex flex-wrap gap-gutter-sm">
    @foreach([
        'admin.v2.finance.reconciliation.balances' => 'Saldo Supplier',
        'admin.v2.finance.reconciliation.index' => 'Settlement Transaksi',
    ] as $name => $label)
        @php $selected = request()->routeIs($name); @endphp
        <a href="{{ route($name) }}" @if($selected) aria-current="page" @endif
           class="rounded-md px-gutter-md py-gutter-sm font-label text-label-sm font-semibold {{ $selected ? 'bg-primary-container text-on-primary-container' : 'text-on-surface-variant hover:bg-surface-container' }}">
            {{ $label }}
        </a>
    @endforeach
</nav>
