<div class="bg-slate-800/80 backdrop-blur-md rounded-2xl border border-slate-700/60 shadow-xl overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto scrollbar-thin scrollbar-thumb-slate-700 scrollbar-track-slate-900/60">
        <table class="w-full text-left border-collapse min-w-[980px]">
            <thead>
                <tr class="border-b border-slate-700/60 bg-slate-900/40 text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
                    <th class="py-3.5 px-4 w-[280px] min-w-[280px]">SKU & Nama Produk</th>
                    <th class="py-3.5 px-4 w-[140px] min-w-[140px] whitespace-nowrap">Kategori</th>
                    <th class="py-3.5 px-4 w-[150px] min-w-[150px] whitespace-nowrap">Provider Utama</th>
                    <th class="py-3.5 px-4 w-[140px] min-w-[140px] text-right whitespace-nowrap">Modal Provider</th>
                    <th class="py-3.5 px-4 w-[100px] min-w-[100px] text-center whitespace-nowrap">Tipe</th>
                    <th class="py-3.5 px-4 w-[120px] min-w-[120px] text-center whitespace-nowrap">Status</th>
                    <th class="py-3.5 px-4 w-[110px] min-w-[110px] text-right whitespace-nowrap">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-700/40 text-sm">
                @forelse($products as $prod)
                    <tr class="hover:bg-slate-700/30 transition-colors">
                        <td class="py-3.5 px-4">
                            <div class="flex items-center gap-1.5 mb-0.5">
                                <span class="font-mono text-xs font-bold text-indigo-400">{{ $prod->sku_code }}</span>
                                @if($prod->operator)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-700/80 text-slate-300 border border-slate-600/50">
                                        {{ $prod->operator->name }}
                                    </span>
                                @endif
                            </div>
                            <div class="font-medium text-slate-200 text-xs">{{ $prod->name }}</div>
                        </td>
                        <td class="py-3.5 px-4 text-xs text-slate-300">
                            {{ $prod->category?->name ?? '-' }}
                        </td>
                        <td class="py-3.5 px-4 text-xs text-slate-300">
                            {{ $prod->provider?->name ?? '-' }}
                        </td>
                        <td class="py-3.5 px-4 text-right whitespace-nowrap font-mono text-xs font-semibold text-slate-200">
                            {{ $prod->base_price_cents ? $prod->base_price_cents->format() : 'Rp 0,00' }}
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono uppercase {{ $prod->product_type === 'prepaid' ? 'bg-blue-500/10 text-blue-400 border border-blue-500/20' : 'bg-purple-500/10 text-purple-400 border border-purple-500/20' }}">
                                {{ $prod->product_type }}
                            </span>
                        </td>
                        <td class="py-3.5 px-4 text-center whitespace-nowrap" x-data="{ active: {{ $prod->is_active ? 'true' : 'false' }}, loading: false }">
                            <button type="button"
                                    @click="loading = true; fetch('{{ route('admin.products.toggle', $prod) }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' } }).then(r => r.json()).then(d => { if(d.success) active = d.is_active; }).finally(() => loading = false)"
                                    :disabled="loading"
                                    :class="active ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30 hover:bg-emerald-500/20' : 'bg-rose-500/10 text-rose-400 border-rose-500/30 hover:bg-rose-500/20'"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border transition-all cursor-pointer"
                                    title="Klik untuk ubah status secara instan">
                                <span class="w-1.5 h-1.5 rounded-full" :class="active ? 'bg-emerald-400 animate-pulse' : 'bg-rose-400'"></span>
                                <span x-text="loading ? '...' : (active ? 'Aktif' : 'Nonaktif')"></span>
                            </button>
                        </td>
                        <td class="py-3.5 px-4 text-right whitespace-nowrap">
                            <div class="flex items-center justify-end gap-2">
                                <a href="{{ route('admin.products.edit', $prod) }}"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 bg-slate-700/60 hover:bg-indigo-600 text-slate-200 hover:text-white rounded-xl text-xs font-semibold transition-all">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    <span>Kelola</span>
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="py-12 text-center text-slate-500 text-xs">
                            Tidak ada produk yang cocok dengan pencarian.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($products->hasPages())
        <div class="p-4 border-t border-slate-700/60 bg-slate-900/30" data-pagination-links>
            {{ $products->links() }}
        </div>
    @endif
</div>
