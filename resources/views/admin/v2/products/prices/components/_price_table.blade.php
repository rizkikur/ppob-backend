<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[1040px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Produk &amp; Kode SKU</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Supplier</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Harga Beli / HPP</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Biaya Admin</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Harga Jual Tier</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Estimasi Margin</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($products as $prod)
                    @php
                        $hppCents = $prod->base_price_cents instanceof \App\Domain\Shared\ValueObjects\Money
                            ? $prod->base_price_cents->toCents()
                            : (int) $prod->base_price_cents;
                        $feeCents = $prod->admin_fee_cents instanceof \App\Domain\Shared\ValueObjects\Money
                            ? $prod->admin_fee_cents->toCents()
                            : (int) $prod->admin_fee_cents;
                        $tierMap = $prod->tierPrices->keyBy('user_tier_id');
                        $firstTier = $prod->tierPrices->first();
                        $firstSellCents = $firstTier
                            ? ($firstTier->sell_price_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $firstTier->sell_price_cents->toCents() : (int) $firstTier->sell_price_cents)
                            : ($hppCents + $feeCents);
                        $marginCents = $firstSellCents - $hppCents;
                        $marginPct = $hppCents > 0 ? round(($marginCents / $hppCents) * 100, 2) : 0;
                        $abbr = strtoupper(mb_substr((string) ($prod->operator?->name ?? $prod->sku_code ?? 'SKU'), 0, 4));
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md">
                            <div class="flex items-center gap-gutter-md">
                                <div class="w-9 h-9 rounded-lg bg-primary-container text-on-primary-container font-mono text-mono-sm font-bold flex items-center justify-center shrink-0">
                                    {{ $abbr }}
                                </div>
                                <div>
                                    <div class="font-label text-label-md text-on-surface font-semibold">{{ $prod->name }}</div>
                                    <div class="font-mono text-mono-sm text-primary">{{ $prod->sku_code }} <span class="text-on-surface-variant">&bull; {{ $prod->category?->name ?? '-' }}</span></div>
                                </div>
                            </div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface">
                            {{ $prod->provider?->name ?? '-' }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">
                            Rp {{ number_format((int) round($hppCents / 100), 0, ',', '.') }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-sm text-on-surface-variant tabular-nums whitespace-nowrap">
                            Rp {{ number_format((int) round($feeCents / 100), 0, ',', '.') }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            @if($prod->tierPrices->isNotEmpty())
                                <div class="flex flex-wrap gap-1">
                                    @foreach($prod->tierPrices as $tp)
                                        @php
                                            $tpCents = $tp->sell_price_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $tp->sell_price_cents->toCents() : (int) $tp->sell_price_cents;
                                        @endphp
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-surface border border-outline-variant font-mono text-[11px] text-on-surface">
                                            <span class="text-on-surface-variant">{{ $tp->userTier?->label ?? $tp->userTier?->name }}:</span>
                                            <span class="font-semibold">Rp {{ number_format((int) round($tpCents / 100), 0, ',', '.') }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <span class="font-label text-label-sm text-on-surface-variant">Belum diatur</span>
                            @endif
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right whitespace-nowrap">
                            <div class="font-mono text-mono-md font-semibold tabular-nums {{ $marginCents >= 15000 ? 'text-success' : ($marginCents >= 0 ? 'text-accent' : 'text-error') }}">
                                {{ $marginCents >= 0 ? '+' : '' }}Rp {{ number_format((int) round($marginCents / 100), 0, ',', '.') }}
                            </div>
                            <div class="font-mono text-[11px] text-on-surface-variant tabular-nums">{{ $marginPct }}%</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center whitespace-nowrap">
                            <span class="inline-flex items-center px-gutter-sm py-0.5 rounded-full font-label text-label-sm {{ $prod->is_active ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container' }}">
                                {{ $prod->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="px-gutter-xl py-gutter-md text-right whitespace-nowrap">
                            <a href="{{ route('admin.v2.products.prices.edit', $prod) }}"
                               class="inline-flex items-center gap-1 px-gutter-md py-1 rounded-md border border-primary/40 bg-surface-card hover:bg-primary-container font-label text-label-sm text-primary transition-colors">
                                <span class="material-symbols-outlined text-title-sm">edit</span>
                                <span>Edit Harga</span>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Tidak ada data harga produk yang cocok.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($products->hasPages())
        <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface" data-pagination-links>
            {{ $products->links() }}
        </div>
    @endif
</div>
