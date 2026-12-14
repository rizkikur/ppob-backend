<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[920px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Kode SKU</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Produk & Operator</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Kategori</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Provider Utama</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">HPP Supplier</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Harga Jual</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Tipe</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($products as $prod)
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md font-mono text-mono-md text-primary font-semibold">
                            {{ $prod->sku_code }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface">{{ $prod->name }}</div>
                            @if($prod->operator)
                                <span class="font-label text-label-sm text-on-surface-variant">{{ $prod->operator->name }}</span>
                            @endif
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface-variant">
                            {{ $prod->category?->name ?? '-' }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface">
                            {{ $prod->provider?->name ?? '-' }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">
                            {{ $prod->base_price_cents ? $prod->base_price_cents->format() : 'Rp 0' }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md font-semibold text-primary tabular-nums whitespace-nowrap">
                            @php($sellPrice = $prod->selling_price_cents ?? $prod->base_price_cents)
                            {{ $sellPrice instanceof \App\Domain\Shared\ValueObjects\Money ? $sellPrice->format() : ($sellPrice ? 'Rp '.number_format($sellPrice / 100, 0, ',', '.') : 'Rp 0') }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center">
                            <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-surface-container text-on-surface-variant font-label text-label-sm uppercase">
                                {{ $prod->product_type }}
                            </span>
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center" x-data="{ active: {{ $prod->is_active ? 'true' : 'false' }}, loading: false }">
                            <button type="button"
                                    @click="loading = true; fetch('{{ route('admin.v2.products.toggle', $prod) }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } }).then(r => r.json()).then(d => { if(d.success) active = d.is_active; }).finally(() => loading = false)"
                                    :disabled="loading"
                                    :class="active ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container'"
                                    class="inline-flex items-center gap-1.5 px-gutter-sm py-gutter-xs rounded-full font-label text-label-sm cursor-pointer transition-opacity">
                                <span x-text="loading ? '...' : (active ? 'Aktif' : 'Nonaktif')">{{ $prod->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </button>
                        </td>
                        <td class="px-gutter-xl py-gutter-md text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-gutter-xs">
                                <a href="{{ route('admin.v2.products.prices.edit', $prod) }}"
                                   class="inline-flex items-center gap-1 px-gutter-md py-gutter-xs rounded-md border border-primary/40 bg-surface-card hover:bg-primary-container font-label text-label-sm text-primary transition-colors">
                                    Edit Harga
                                </a>
                                <a href="{{ route('admin.v2.products.edit', $prod) }}" data-no-seamless
                                   class="inline-flex items-center gap-1 px-gutter-md py-gutter-xs rounded-md border border-outline-variant bg-surface hover:bg-surface-container font-label text-label-sm text-on-surface transition-colors">
                                    Kelola
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Tidak ada produk yang cocok dengan pencarian.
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
