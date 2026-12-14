<div class="mt-gutter-lg border-t border-outline-variant pt-gutter-md" x-data="{
    previewUrl: @js(route('admin.v2.providers.products.preview', $provider)),
    importUrl: @js(route('admin.v2.providers.products.import_selected', $provider)),
    products: [], selectedSkus: [], summary: {}, loading: false, open: false, error: '',
    async loadPreview() {
        this.loading = true; this.error = '';
        try {
            const response = await fetch(this.previewUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const payload = await response.json();
            if (!response.ok || payload.success !== true) throw new Error(payload.message || 'Gagal memuat katalog supplier.');
            this.products = payload.data.products || [];
            this.summary = payload.data.summary || {};
            this.selectedSkus = this.products.filter(item => !item.is_existing).map(item => item.supplier_sku);
            this.open = true;
        } catch (error) { this.error = error.message || 'Gagal memuat katalog supplier.'; }
        finally { this.loading = false; }
    },
    toggleAll(checked) { this.selectedSkus = checked ? this.products.map(item => item.supplier_sku) : []; }
}">
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div><h3 class="font-label text-label-md font-semibold text-on-surface">Jelajahi katalog upstream</h3><p class="mt-1 font-label text-label-sm text-on-surface-variant">Preview membaca pricelist dari driver provider. Tinjau perubahan sebelum mengimpor.</p></div>
        <button type="button" @click="loadPreview()" :disabled="loading" class="inline-flex min-h-9 items-center gap-1 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container disabled:opacity-60"><span class="material-symbols-outlined text-title-sm">sync</span><span x-text="loading ? 'Memuat...' : 'Preview & pilih produk'">Preview &amp; pilih produk</span></button>
    </div>
    <p x-show="error" x-cloak x-text="error" role="alert" class="mt-2 font-label text-label-sm text-error"></p>
    <div x-show="open" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-label="Preview katalog upstream">
        <button type="button" class="fixed inset-0 h-full w-full bg-slate-950/50" @click="open = false" aria-label="Tutup preview"></button>
        <div class="relative mx-auto my-8 w-[calc(100%-2rem)] max-w-5xl rounded-lg border border-outline-variant bg-surface-card p-gutter-lg shadow-xl">
            <div class="flex flex-wrap items-start justify-between gap-gutter-md"><div><h3 class="font-headline text-headline-md text-on-surface">Preview produk upstream</h3><p class="mt-1 font-label text-label-sm text-on-surface-variant"><span x-text="summary.total_upstream || 0"></span> produk &bull; <span x-text="summary.total_new || 0"></span> baru &bull; <span x-text="summary.total_existing || 0"></span> sudah tersimpan</p></div><button type="button" @click="open = false" class="rounded-md px-2 py-1 text-on-surface-variant hover:bg-surface-container" aria-label="Tutup"><span class="material-symbols-outlined">close</span></button></div>
            <template x-if="products.length === 0"><p class="py-10 text-center font-label text-label-sm text-on-surface-variant">Driver belum mengembalikan produk untuk preview.</p></template>
            <form method="POST" :action="importUrl" class="mt-gutter-md flex flex-col gap-gutter-md">@csrf
                <div class="max-h-[55vh] overflow-auto rounded-md border border-outline-variant"><table class="w-full min-w-[700px] text-left"><thead class="sticky top-0 bg-surface"><tr class="border-b border-outline-variant font-label text-label-sm text-on-surface-variant"><th class="p-2"><input type="checkbox" @change="toggleAll($event.target.checked)" aria-label="Pilih semua produk"></th><th class="p-2">SKU / Nama</th><th class="p-2">Kategori</th><th class="p-2">Harga upstream</th><th class="p-2">Harga tersimpan</th><th class="p-2">Status</th></tr></thead><tbody class="divide-y divide-outline-variant"><template x-for="item in products" :key="item.supplier_sku"><tr><td class="p-2"><input type="checkbox" name="selected_skus[]" :value="item.supplier_sku" x-model="selectedSkus" class="h-4 w-4 accent-teal-700"></td><td class="p-2"><p class="font-mono text-label-sm font-semibold text-on-surface" x-text="item.supplier_sku"></p><p class="text-label-sm text-on-surface-variant" x-text="item.name"></p></td><td class="p-2 text-label-sm text-on-surface-variant" x-text="item.category_name"></td><td class="p-2 font-mono text-label-sm text-on-surface" x-text="item.cost_formatted"></td><td class="p-2 font-mono text-label-sm text-on-surface-variant" x-text="item.existing_cost_formatted || 'Belum tersimpan'"></td><td class="p-2 text-label-sm text-on-surface-variant" x-text="item.status"></td></tr></template></tbody></table></div>
                <div class="flex flex-wrap items-center justify-between gap-gutter-md"><p class="font-label text-label-sm text-on-surface-variant"><span x-text="selectedSkus.length"></span> produk dipilih</p><div class="flex gap-gutter-sm"><button type="button" @click="open = false" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface">Batal</button><button type="submit" :disabled="selectedSkus.length === 0" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary disabled:opacity-50">Impor yang dipilih</button></div></div>
            </form>
        </div>
    </div>
</div>