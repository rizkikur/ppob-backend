@php
    $categoryOptions = collect($categories ?? [])->map(fn ($c) => ['value' => $c->id, 'label' => $c->name])->values()->all();
    $providerOptions = collect($providers ?? [])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name])->values()->all();
@endphp

<x-admin.v2.layouts.app title="Aturan Harga" pageTitle="Mesin Aturan Harga &amp; Margin Otomatis" pageSubtitle="Hierarki resolusi harga jual (L1–L4), aturan tier pengguna, override partner B2B, dan proteksi margin minimum.">
    @include('admin.v2.products.components._subnav')

    <div x-data="{ showBulkModal: false }" class="flex flex-col gap-gutter-xl">
        {{-- Top Status & Action Strip --}}
        <div class="flex flex-wrap items-center justify-between gap-gutter-md">
            <div class="flex flex-wrap items-center gap-gutter-sm">
                <span class="inline-flex items-center gap-1.5 px-gutter-md py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-mono text-mono-sm font-semibold">
                    <span class="material-symbols-outlined text-label-md">rule</span>
                    <span>PRICING RULE ENGINE ACTIVE</span>
                </span>
                <span class="inline-flex items-center gap-1.5 px-gutter-md py-gutter-xs rounded-full bg-success-container text-on-success-container font-label text-label-sm font-semibold">
                    <span class="material-symbols-outlined text-label-md">lock</span>
                    <span>Auto Loss Guard: ON (Anti-Margin Negatif)</span>
                </span>
            </div>

            <button type="button" @click="showBulkModal = true"
                    class="min-h-10 px-gutter-lg py-gutter-xs rounded-md bg-primary text-on-primary hover:opacity-95 font-label text-label-sm inline-flex items-center gap-gutter-sm transition-opacity">
                <span class="material-symbols-outlined text-title-md">auto_fix_high</span>
                <span>Atur Harga Massal</span>
            </button>
        </div>

        {{-- 4 KPI Cards (Stitch Aturan Harga) --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-lg">
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-on-surface-variant">Override Partner B2B (L1)</span>
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($totalPartnerOverrides ?? 0, 0, ',', '.') }}</span>
                <span class="font-label text-label-sm text-primary">Prioritas tertinggi per mitra</span>
            </div>
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-on-surface-variant">Matriks Harga Tier (L2)</span>
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ number_format($totalTierPrices ?? 0, 0, ',', '.') }}</span>
                <span class="font-label text-label-sm text-on-surface-variant">{{ count($tiers ?? []) }} tier terdaftar</span>
            </div>
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-on-surface-variant">Kategori Produk (L3)</span>
                <span class="font-headline text-headline-lg text-on-surface tabular-nums">{{ count($categories ?? []) }}</span>
                <span class="font-label text-label-sm text-on-surface-variant">Segmentasi kategori PPOB</span>
            </div>
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-xs">
                <span class="font-label text-label-md text-on-surface-variant">Total SKU Termonitor (L4)</span>
                <span class="font-headline text-headline-lg text-success tabular-nums">{{ number_format($totalProducts ?? 0, 0, ',', '.') }}</span>
                <span class="font-label text-label-sm text-on-surface-variant">0 Konflik prioritas</span>
            </div>
        </section>

        {{-- Hierarki Urutan Resolusi Rule Engine (L1 -> L4) (Stitch) --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            <div class="flex flex-wrap items-center justify-between gap-gutter-md">
                <div class="flex items-center gap-gutter-sm">
                    <span class="material-symbols-outlined text-title-lg text-primary">account_tree</span>
                    <div>
                        <h2 class="font-headline text-headline-md text-on-surface">Hierarki Urutan Resolusi Rule Engine (L1 &rarr; L4)</h2>
                        <p class="font-label text-label-sm text-on-surface-variant">Sistem mengevaluasi aturan secara berurutan dari kiri ke kanan. Aturan dengan prioritas lebih tinggi menimpa formula di bawahnya.</p>
                    </div>
                </div>
                <span class="px-gutter-sm py-1 rounded-full bg-success-container text-on-success-container font-label text-label-sm font-semibold">Strict Non-Ambiguity</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-gutter-md">
                <div class="rounded-lg border border-primary/40 bg-surface p-gutter-lg flex flex-col gap-gutter-xs">
                    <span class="font-mono text-mono-sm font-bold text-primary">PRIORITAS #1 (TERTINGGI)</span>
                    <h3 class="font-headline text-label-lg text-on-surface">Client-Specific Override</h3>
                    <p class="font-body text-label-sm text-on-surface-variant">Harga khusus per Partner B2B / H2H (`partner_product_prices`). Menimpa tier, kategori, dan default.</p>
                </div>
                <div class="rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col gap-gutter-xs">
                    <span class="font-mono text-mono-sm font-bold text-secondary">PRIORITAS #2</span>
                    <h3 class="font-headline text-label-lg text-on-surface">Client Tier Grouping</h3>
                    <p class="font-body text-label-sm text-on-surface-variant">Harga jual berdasarkan level akun (`product_tier_prices`: Reguler, Agen, Reseller, VIP).</p>
                </div>
                <div class="rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col gap-gutter-xs">
                    <span class="font-mono text-mono-sm font-bold text-on-surface-variant">PRIORITAS #3</span>
                    <h3 class="font-headline text-label-lg text-on-surface">Kategori Produk</h3>
                    <p class="font-body text-label-sm text-on-surface-variant">Penyesuaian massal per kategori (Pulsa, Paket Data, PLN, E-Wallet) via Bulk Pricing.</p>
                </div>
                <div class="rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col gap-gutter-xs">
                    <span class="font-mono text-mono-sm font-bold text-on-surface-variant">PRIORITAS #4 (FALLBACK)</span>
                    <h3 class="font-headline text-label-lg text-on-surface">Default Platform Global</h3>
                    <p class="font-body text-label-sm text-on-surface-variant">Fallback standar: HPP Supplier (`base_price_cents`) + Biaya Admin (`admin_fee_cents`).</p>
                </div>
            </div>
        </section>

        {{-- Tier Rules Summary (L2) --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
            <div class="px-gutter-xl py-gutter-md border-b border-outline-variant flex items-center justify-between">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">Aturan Segmentasi Tier Pengguna (L2)</h2>
                    <p class="font-label text-label-sm text-on-surface-variant">Daftar tier aktif yang digunakan pada matriks harga produk.</p>
                </div>
                <a href="{{ route('admin.v2.products.prices.index') }}" class="font-label text-label-sm text-primary hover:underline">Kelola di Daftar Harga &rarr;</a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[640px]">
                    <thead>
                        <tr class="bg-surface border-b border-outline-variant">
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Kode Tier</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Nama Tampilan</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Deskripsi</th>
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Total Akun</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse($tiers as $tier)
                            <tr class="hover:bg-surface">
                                <td class="px-gutter-xl py-gutter-md font-mono text-mono-sm font-semibold text-primary uppercase">{{ $tier->name }}</td>
                                <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface font-medium">{{ $tier->label ?? $tier->name }}</td>
                                <td class="px-gutter-lg py-gutter-md font-body text-label-sm text-on-surface-variant">{{ $tier->description ?: '-' }}</td>
                                <td class="px-gutter-xl py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums">{{ number_format($tier->users_count ?? 0, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-gutter-xl py-8 text-center font-label text-label-md text-on-surface-variant">Belum ada tier terdaftar.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Partner Override Rules Table (L1) --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
            <div class="px-gutter-xl py-gutter-md border-b border-outline-variant flex flex-wrap items-center justify-between gap-gutter-md">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">Override Harga Khusus Partner B2B (L1)</h2>
                    <p class="font-label text-label-sm text-on-surface-variant">Harga kontrak khusus yang menimpa aturan tier standar.</p>
                </div>
                <form method="GET" action="{{ route('admin.v2.products.rules.index') }}" class="flex items-center gap-gutter-sm">
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari partner / SKU..."
                           class="min-h-9 px-gutter-md py-1 bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    <button type="submit" class="min-h-9 px-gutter-md rounded-md bg-primary text-on-primary font-label text-label-sm">Cari</button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[820px]">
                    <thead>
                        <tr class="bg-surface border-b border-outline-variant">
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Partner B2B</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Produk &amp; SKU</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">HPP</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Harga Khusus</th>
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse($partnerOverrides as $ov)
                            @php
                                $hppC = $ov->product?->base_price_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $ov->product->base_price_cents->toCents() : (int) ($ov->product?->base_price_cents ?? 0);
                                $sellC = $ov->sell_price_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $ov->sell_price_cents->toCents() : (int) $ov->sell_price_cents;
                            @endphp
                            <tr class="hover:bg-surface">
                                <td class="px-gutter-xl py-gutter-md">
                                    <div class="font-label text-label-md text-on-surface font-medium">{{ $ov->partner?->name ?? '-' }}</div>
                                    <div class="font-mono text-mono-sm text-on-surface-variant">{{ $ov->partner?->code ?? '-' }}</div>
                                </td>
                                <td class="px-gutter-lg py-gutter-md">
                                    <div class="font-label text-label-md text-on-surface">{{ $ov->product?->name ?? '-' }}</div>
                                    <div class="font-mono text-mono-sm text-primary">{{ $ov->product?->sku_code ?? '-' }}</div>
                                </td>
                                <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-sm text-on-surface-variant tabular-nums">
                                    Rp {{ number_format((int) round($hppC / 100), 0, ',', '.') }}
                                </td>
                                <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md font-semibold text-on-surface tabular-nums">
                                    Rp {{ number_format((int) round($sellC / 100), 0, ',', '.') }}
                                </td>
                                <td class="px-gutter-xl py-gutter-md text-center">
                                    <span class="inline-flex items-center px-gutter-sm py-0.5 rounded-full font-label text-label-sm {{ $ov->is_active ? 'bg-success-container text-on-success-container' : 'bg-surface-container text-on-surface-variant' }}">
                                        {{ $ov->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-gutter-xl py-10 text-center font-label text-label-md text-on-surface-variant">
                                    Belum ada override harga khusus partner B2B.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($partnerOverrides->hasPages())
                <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface">
                    {{ $partnerOverrides->links() }}
                </div>
            @endif
        </section>

        {{-- Modal: Atur Harga Massal --}}
        <div x-show="showBulkModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showBulkModal = false" class="w-full max-w-lg bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <div class="flex items-center justify-between border-b border-outline-variant pb-gutter-md">
                    <h3 class="font-headline text-headline-md text-on-surface">Penyesuaian Harga Tier Massal</h3>
                    <button type="button" @click="showBulkModal = false" class="w-8 h-8 rounded-md hover:bg-surface-container flex items-center justify-center">
                        <span class="material-symbols-outlined text-title-md">close</span>
                    </button>
                </div>
                <form method="POST" action="{{ route('admin.v2.products.bulk.prices') }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                        <x-admin.v2.select id="rules-bulk-cat" name="category_id" label="Kategori (Opsional)" placeholder="Semua Kategori" value="" :options="$categoryOptions" :searchable="false" />
                        <x-admin.v2.select id="rules-bulk-prov" name="provider_id" label="Supplier (Opsional)" placeholder="Semua Supplier" value="" :options="$providerOptions" :searchable="false" />
                    </div>
                    <div class="grid grid-cols-2 gap-gutter-md">
                        <div>
                            <label class="block font-label text-label-sm text-on-surface-variant mb-1">Arah *</label>
                            <select name="direction" required class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                                <option value="increase">Naikkan (+)</option>
                                <option value="decrease">Turunkan (-)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-label text-label-sm text-on-surface-variant mb-1">Tipe *</label>
                            <select name="adjustment_type" required class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                                <option value="fixed">Nominal Tetap (Rp)</option>
                                <option value="percentage">Persentase (%)</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block font-label text-label-sm text-on-surface-variant mb-1">Nilai *</label>
                        <input type="number" name="amount" min="0.01" step="0.01" required placeholder="500" class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-mono text-mono-md text-on-surface">
                    </div>
                    <div>
                        <label class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan Audit *</label>
                        <input type="text" name="reason" required minlength="5" placeholder="Penyesuaian margin kategori..." class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm border-t border-outline-variant">
                        <button type="button" @click="showBulkModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Terapkan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
