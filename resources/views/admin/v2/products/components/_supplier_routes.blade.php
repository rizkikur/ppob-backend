@php
    $initialRoutes = $product->supplierRoutes->map(fn ($route) => [
        'provider_id' => $route->provider_id,
        'supplier_sku' => $route->supplier_sku ?? '',
        'cost_rupiah' => $route->cost_cents !== null ? $route->cost_cents / 100 : ($product->base_price_cents?->toRupiah() ?? 0),
        'priority' => $route->priority,
        'is_active' => (bool) $route->is_active,
    ])->values();
@endphp
<section class="flex flex-col gap-gutter-md rounded-lg border border-outline-variant bg-surface-card p-gutter-lg" x-data="{ routes: @js($initialRoutes), addRoute() { this.routes.push({ provider_id: '', supplier_sku: '', cost_rupiah: 0, priority: this.routes.length + 1, is_active: true }); }, removeRoute(index) { this.routes.splice(index, 1); } }">
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <div>
            <h2 class="font-headline text-headline-md text-on-surface">Rute supplier &amp; failover</h2>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Urutan prioritas menentukan supplier utama dan jalur cadangan untuk SKU ini.</p>
        </div>
        <button type="button" @click="addRoute()" class="inline-flex min-h-9 items-center gap-1 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container">
            <span class="material-symbols-outlined text-title-sm">add</span>Tambah rute
        </button>
    </div>
    <form method="POST" action="{{ route('admin.v2.products.routes.update', $product) }}" class="flex flex-col gap-gutter-md">
        @csrf
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left">
                <thead><tr class="border-b border-outline-variant font-label text-label-sm text-on-surface-variant"><th class="py-2 pr-3">Supplier</th><th class="py-2 pr-3">SKU supplier</th><th class="py-2 pr-3">HPP (Rp)</th><th class="py-2 pr-3">Prioritas</th><th class="py-2 pr-3">Aktif</th><th class="py-2">Aksi</th></tr></thead>
                <tbody class="divide-y divide-outline-variant">
                    <template x-for="(supplierRoute, index) in routes" :key="index">
                        <tr>
                            <td class="py-2 pr-3 min-w-52">
                                <x-admin.v2.select
                                    size="sm"
                                    dynamicName="`routes[${index}][provider_id]`"
                                    x-model="supplierRoute.provider_id"
                                    placeholder="Pilih supplier"
                                    :options="$providers->map(fn ($p) => ['value' => (string) $p->id, 'label' => $p->name.' ('.$p->code.')'])->values()->all()" />
                            </td>
                            <td class="py-2 pr-3"><input :name="`routes[${index}][supplier_sku]`" x-model="supplierRoute.supplier_sku" maxlength="50" class="min-h-9 w-full rounded-md border border-outline bg-surface px-2 font-mono text-label-sm text-on-surface"></td>
                            <td class="py-2 pr-3"><input type="number" min="0" step="0.01" :name="`routes[${index}][cost_rupiah]`" x-model="supplierRoute.cost_rupiah" class="min-h-9 w-32 rounded-md border border-outline bg-surface px-2 font-mono text-label-sm text-on-surface"></td>
                            <td class="py-2 pr-3"><input type="number" min="1" max="10" :name="`routes[${index}][priority]`" x-model="supplierRoute.priority" required class="min-h-9 w-20 rounded-md border border-outline bg-surface px-2 font-mono text-label-sm text-on-surface"></td>
                            <td class="py-2 pr-3"><input type="hidden" :name="`routes[${index}][is_active]`" value="0"><input type="checkbox" :name="`routes[${index}][is_active]`" value="1" x-model="supplierRoute.is_active" class="h-4 w-4 accent-teal-700"></td>
                            <td class="py-2"><button type="button" @click="removeRoute(index)" class="min-h-9 rounded-md px-2 text-error hover:bg-error-container" aria-label="Hapus rute supplier"><span class="material-symbols-outlined">delete</span></button></td>
                        </tr>
                    </template>
                    <tr x-show="routes.length === 0"><td colspan="6" class="py-6 text-center font-label text-label-sm text-on-surface-variant">Belum ada rute supplier. Tambahkan minimal satu rute sebelum menyimpan.</td></tr>
                </tbody>
            </table>
        </div>
        @error('routes')<p role="alert" class="font-label text-label-sm text-error">{{ $message }}</p>@enderror
        <div class="flex justify-end border-t border-outline-variant pt-gutter-md"><button type="submit" :disabled="routes.length === 0" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary disabled:cursor-not-allowed disabled:opacity-50">Simpan rute supplier</button></div>
    </form>
</section>