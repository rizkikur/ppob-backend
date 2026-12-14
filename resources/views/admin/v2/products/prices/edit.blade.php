@php
    $hppRupiah = $product->base_price_cents instanceof \App\Domain\Shared\ValueObjects\Money
        ? (int) round($product->base_price_cents->toCents() / 100)
        : (int) round(((int) $product->base_price_cents) / 100);
    $feeRupiah = $product->admin_fee_cents instanceof \App\Domain\Shared\ValueObjects\Money
        ? (int) round($product->admin_fee_cents->toCents() / 100)
        : (int) round(((int) $product->admin_fee_cents) / 100);

    $initialTierPrices = [];
    foreach ($tiers as $t) {
        $initialTierPrices[$t->id] = old('tier_prices.'.$t->id, $tierPricesMap[$t->id] ?? ($hppRupiah + $feeRupiah));
    }
@endphp

<x-admin.v2.layouts.app :title="'Edit Harga '.$product->sku_code" :pageTitle="'Konfigurasi & Edit Harga ('.$product->sku_code.')'" pageSubtitle="Penyesuaian harga jual per tier dan validasi margin laba kotor sebelum diterapkan.">
    @include('admin.v2.products.components._subnav')

    <div x-data="{
             hpp: {{ $hppRupiah }},
             fee: {{ $feeRupiah }},
             tierPrices: @js($initialTierPrices),
             get minMargin() {
                 const vals = Object.values(this.tierPrices).map(v => Number(v || 0) - this.hpp);
                 return vals.length ? Math.min(...vals) : 0;
             },
             get minMarginPct() {
                 return this.hpp > 0 ? ((this.minMargin / this.hpp) * 100).toFixed(2) : '0.00';
             },
             marginFor(id) {
                 return Number(this.tierPrices[id] || 0) - this.hpp;
             },
             pctFor(id) {
                 return this.hpp > 0 ? ((this.marginFor(id) / this.hpp) * 100).toFixed(2) : '0.00';
             },
             applyPreset(id, addRp) {
                 this.tierPrices[id] = this.hpp + addRp;
             },
             formatRp(val) {
                 const n = Number(val || 0);
                 return (n < 0 ? '-Rp ' : 'Rp ') + Math.abs(Math.round(n)).toLocaleString('id-ID');
             }
         }"
         class="flex flex-col gap-gutter-xl">

        {{-- Top Action Strip --}}
        <div class="flex flex-wrap items-center justify-between gap-gutter-md">
            <a href="{{ route('admin.v2.products.prices.index') }}"
               class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
                <span class="material-symbols-outlined text-title-md">arrow_back</span>
                <span>Batal &amp; Kembali</span>
            </a>

            <div class="flex items-center gap-gutter-sm">
                <a href="{{ route('admin.v2.products.edit', $product) }}" data-no-seamless
                   class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs">
                    <span class="material-symbols-outlined text-title-md text-primary">alt_route</span>
                    <span>Info Produk &amp; Rute Supplier</span>
                </a>
            </div>
        </div>

        {{-- Product Identity Header Card (Stitch Detail / Edit Harga) --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-wrap items-center justify-between gap-gutter-lg">
            <div class="flex items-center gap-gutter-md">
                <div class="w-12 h-12 rounded-lg bg-primary-container text-on-primary-container font-mono text-mono-md font-bold flex items-center justify-center shrink-0">
                    {{ strtoupper(mb_substr((string) ($product->operator?->name ?? $product->sku_code), 0, 4)) }}
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-gutter-sm">
                        <h2 class="font-headline text-headline-md text-on-surface">{{ $product->name }}</h2>
                        <span class="px-2 py-0.5 rounded bg-surface font-mono text-mono-sm text-primary font-semibold border border-outline-variant">SKU: {{ $product->sku_code }}</span>
                        <span class="px-2 py-0.5 rounded-full font-label text-label-sm {{ $product->is_active ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container' }}">
                            {{ $product->is_active ? 'LIVE ON SWITCH' : 'NONAKTIF' }}
                        </span>
                    </div>
                    <p class="mt-1 font-label text-label-sm text-on-surface-variant">
                        Kategori: <strong class="text-on-surface">{{ $product->category?->name ?? '-' }}</strong>
                        &bull; Supplier Utama: <strong class="text-on-surface">{{ $product->provider?->name ?? '-' }}</strong>
                        &bull; Override Partner Aktif: <strong class="text-on-surface">{{ $partnerOverridesCount ?? 0 }}</strong>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-gutter-xl">
                <div>
                    <span class="font-label text-label-sm text-on-surface-variant block">HPP Supplier</span>
                    <span class="font-mono text-headline-md text-on-surface font-bold tabular-nums">Rp {{ number_format($hppRupiah, 0, ',', '.') }}</span>
                </div>
                <div>
                    <span class="font-label text-label-sm text-on-surface-variant block">Biaya Admin</span>
                    <span class="font-mono text-headline-md text-on-surface tabular-nums">Rp {{ number_format($feeRupiah, 0, ',', '.') }}</span>
                </div>
            </div>
        </section>

        {{-- Live Margin Validation Banner (Stitch Detail / Edit Harga) --}}
        <section class="rounded-lg border p-gutter-lg flex items-start gap-gutter-md transition-colors"
                 :class="minMargin >= 0 ? 'border-success/40 bg-success-container text-on-success-container' : 'border-error/40 bg-error-container text-on-error-container'">
            <span class="material-symbols-outlined text-title-lg shrink-0 mt-0.5" x-text="minMargin >= 0 ? 'verified_user' : 'warning'"></span>
            <div class="flex-1 flex flex-wrap items-center justify-between gap-gutter-md">
                <div>
                    <h3 class="font-headline text-label-lg font-semibold uppercase"
                        x-text="minMargin >= 0 ? 'Validasi Laba: POSITIF & AMAN' : 'PERINGATAN MARGIN NEGATIF (DITOLAK SISTEM)'"></h3>
                    <p class="mt-0.5 font-body text-label-md"
                       x-text="minMargin >= 0
                           ? 'Seluruh harga tier berada di atas atau sama dengan HPP supplier. Aman diterapkan ke sistem live.'
                           : 'Terdapat harga tier di bawah HPP supplier (Rp ' + hpp.toLocaleString('id-ID') + '). Sistem akan menolak penyimpanan untuk mencegah kerugian.'"></p>
                </div>
                <div class="font-mono text-headline-md font-bold tabular-nums"
                     x-text="(minMargin >= 0 ? '+' : '') + formatRp(minMargin) + ' (' + minMarginPct + '%)'"></div>
            </div>
        </section>

        {{-- Matriks Harga Tier Form --}}
        <form method="POST" action="{{ route('admin.v2.products.prices.update', $product) }}"
              class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            @csrf
            @method('PUT')

            <div class="flex items-center justify-between border-b border-outline-variant pb-gutter-md">
                <div>
                    <h3 class="font-headline text-headline-md text-on-surface">Parameter Kalkulasi &amp; Matriks Harga per Tier</h3>
                    <p class="font-label text-label-sm text-on-surface-variant">Atur harga jual final per tier pengguna. Gunakan tombol cepat untuk simulasi markup dari HPP.</p>
                </div>
                <span class="material-symbols-outlined text-title-lg text-primary">tune</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-gutter-lg">
                @foreach($tiers as $tier)
                    <div class="rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col gap-gutter-md">
                        <div class="flex items-center justify-between gap-gutter-sm">
                            <div>
                                <div class="font-headline text-label-lg text-on-surface font-semibold">{{ $tier->label ?? $tier->name }}</div>
                                <div class="font-mono text-mono-sm text-on-surface-variant uppercase">{{ $tier->name }}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full font-mono text-mono-sm font-semibold tabular-nums"
                                  :class="marginFor({{ $tier->id }}) >= 0 ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container'"
                                  x-text="(marginFor({{ $tier->id }}) >= 0 ? '+' : '') + formatRp(marginFor({{ $tier->id }})) + ' (' + pctFor({{ $tier->id }}) + '%)'">
                            </span>
                        </div>

                        <div>
                            <label for="tier-{{ $tier->id }}" class="block font-label text-label-sm text-on-surface-variant mb-1">Harga Jual (Rp) *</label>
                            <div class="relative">
                                <span class="absolute left-gutter-md top-1/2 -translate-y-1/2 font-label text-label-md text-on-surface-variant">Rp</span>
                                <input id="tier-{{ $tier->id }}"
                                       type="number"
                                       name="tier_prices[{{ $tier->id }}]"
                                       x-model="tierPrices[{{ $tier->id }}]"
                                       min="0"
                                       step="1"
                                       required
                                       class="w-full min-h-10 pl-10 pr-gutter-md py-gutter-sm bg-surface-card border border-outline rounded-md font-mono text-mono-md font-semibold text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                            </div>
                            @error('tier_prices.'.$tier->id)
                                <p class="mt-1 font-label text-label-sm text-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach([500, 1000, 1500, 2000] as $preset)
                                <button type="button"
                                        @click="applyPreset({{ $tier->id }}, {{ $preset }})"
                                        class="px-2 py-1 rounded border border-outline-variant bg-surface-card hover:bg-primary-container hover:text-on-primary-container font-mono text-[11px] text-on-surface transition-colors">
                                    +{{ number_format($preset, 0, ',', '.') }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-gutter-md border-t border-outline-variant flex items-center justify-end gap-gutter-sm">
                <a href="{{ route('admin.v2.products.prices.index') }}"
                   class="min-h-10 px-gutter-lg py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface-variant inline-flex items-center">
                    Batal
                </a>
                <button type="submit"
                        class="min-h-10 px-gutter-xl py-gutter-xs rounded-md bg-primary text-on-primary hover:opacity-95 font-label text-label-sm inline-flex items-center gap-gutter-sm transition-opacity">
                    <span class="material-symbols-outlined text-title-md">save</span>
                    <span>Simpan Perubahan Harga</span>
                </button>
            </div>
        </form>
    </div>
</x-admin.v2.layouts.app>
