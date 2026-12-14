@php
    $canManage = auth('admin')->user()?->can('manage-promos') ?? false;
    $status = $promo->computedStatus();
    $statusBadge = match ($status) {
        'active' => ['label' => 'Aktif', 'class' => 'bg-success-container text-on-success-container'],
        'scheduled' => ['label' => 'Terjadwal', 'class' => 'bg-primary-container text-on-primary-container'],
        'expired' => ['label' => 'Berakhir', 'class' => 'bg-surface-container text-on-surface-variant'],
        'exhausted', 'budget_exhausted' => ['label' => 'Kuota/Dana Habis', 'class' => 'bg-error-container text-on-error-container'],
        default => ['label' => 'Nonaktif', 'class' => 'bg-surface-container text-on-surface-variant'],
    };
@endphp

<x-admin.v2.layouts.app :title="'Detail Promo ' . $promo->code" :pageTitle="$promo->code . ' — ' . $promo->name" pageSubtitle="Detail konfigurasi kampanye, anggaran subsidi, dan riwayat klaim transaksi.">
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <a href="{{ route('admin.v2.promo.index') }}"
           class="min-h-10 px-gutter-md py-gutter-sm rounded-md border border-outline-variant bg-surface-card hover:bg-surface-container font-label text-label-md text-on-surface inline-flex items-center gap-gutter-sm">
            <span class="material-symbols-outlined text-title-md">arrow_back</span>
            <span>Kembali ke Daftar Promo</span>
        </a>

        @if($canManage)
            <a href="{{ route('admin.v2.promo.edit', $promo) }}" data-no-seamless
               class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90">
                <span class="material-symbols-outlined text-title-md">edit</span>
                <span>Edit Kampanye</span>
            </a>
        @endif
    </div>

    {{-- Summary Cards --}}
    <section class="grid grid-cols-1 md:grid-cols-3 gap-gutter-lg">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <span class="font-label text-label-sm text-on-surface-variant">Tipe &amp; Benefit</span>
                <span class="px-gutter-sm py-0.5 rounded-full {{ $statusBadge['class'] }} font-label text-label-sm font-medium">{{ $statusBadge['label'] }}</span>
            </div>
            <span class="font-headline text-headline-lg text-on-surface">{{ $promo->formattedValue() }}</span>
            <span class="font-label text-label-sm text-on-surface-variant">
                {{ $promo->isDiscount() ? 'Diskon Langsung' : 'Cashback Saldo Wallet' }}
                @if($promo->max_discount_cents)
                    • Maks {{ $promo->max_discount_cents->format() }}
                @endif
            </span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-sm">
            <span class="font-label text-label-sm text-on-surface-variant">Kuota Terpakai</span>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">
                {{ number_format($promo->used_count, 0, ',', '.') }} / {{ $promo->quota !== null ? number_format($promo->quota, 0, ',', '.') : '∞' }}
            </span>
            <span class="font-label text-label-sm text-on-surface-variant">
                Maks {{ $promo->per_user_limit }}x per user • Min. transaksi {{ ($promo->min_transaction_cents ?? \App\Domain\Shared\ValueObjects\Money::zero())->format() }}
            </span>
        </div>

        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg flex flex-col gap-gutter-sm">
            <span class="font-label text-label-sm text-on-surface-variant">Anggaran Subsidi Terpakai</span>
            <span class="font-headline text-headline-lg text-on-surface tabular-nums">
                {{ ($promo->budget_used_cents ?? \App\Domain\Shared\ValueObjects\Money::zero())->format() }}
            </span>
            <span class="font-label text-label-sm text-on-surface-variant">
                Plafon: {{ $promo->budget_limit_cents ? $promo->budget_limit_cents->format() : 'Tak Terbatas' }}
            </span>
        </div>
    </section>

    {{-- Metadata --}}
    <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-lg grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter-lg">
        <div>
            <span class="block font-label text-label-sm text-on-surface-variant">Target Kategori</span>
            <span class="font-label text-label-md font-medium text-on-surface">{{ $promo->category?->name ?? 'Semua Kategori' }}</span>
        </div>
        <div>
            <span class="block font-label text-label-sm text-on-surface-variant">Target Tier</span>
            <span class="font-label text-label-md font-medium text-on-surface">{{ $promo->userTier?->label ?? $promo->userTier?->name ?? 'Semua Tier' }}</span>
        </div>
        <div>
            <span class="block font-label text-label-sm text-on-surface-variant">Mulai Berlaku</span>
            <span class="font-label text-label-md font-medium text-on-surface">
                {{ $promo->starts_at ? $promo->starts_at->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : 'Segera' }}
            </span>
        </div>
        <div>
            <span class="block font-label text-label-sm text-on-surface-variant">Berakhir Pada</span>
            <span class="font-label text-label-md font-medium text-on-surface">
                {{ $promo->ends_at ? $promo->ends_at->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : 'Tanpa Batas Waktu' }}
            </span>
        </div>
    </div>

    {{-- Riwayat Klaim --}}
    <div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
        <div class="px-gutter-lg py-gutter-md border-b border-outline-variant flex items-center justify-between">
            <h2 class="font-headline text-headline-md text-on-surface">Riwayat Klaim &amp; Pemakaian</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-outline-variant bg-surface-container/50">
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase text-on-surface-variant">Waktu</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase text-on-surface-variant">Pengguna</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase text-on-surface-variant">Transaksi</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase text-on-surface-variant">Benefit</th>
                        <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase text-on-surface-variant">Status Klaim</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @forelse($usages as $usage)
                        <tr class="hover:bg-surface-container/30">
                            <td class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant whitespace-nowrap">
                                {{ $usage->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' }}
                            </td>
                            <td class="px-gutter-lg py-gutter-md font-label text-label-md text-on-surface">
                                {{ $usage->user?->name ?? 'User #'.$usage->user_id }}
                                <span class="block font-label text-label-sm text-on-surface-variant">{{ $usage->user?->phone }}</span>
                            </td>
                            <td class="px-gutter-lg py-gutter-md font-mono text-label-sm text-on-surface">
                                @if($usage->transaction)
                                    <a href="{{ route('admin.v2.transactions.show', $usage->transaction) }}" class="text-primary hover:underline">
                                        {{ $usage->transaction->reference_no ?? '#'.$usage->transaction_id }}
                                    </a>
                                @else
                                    #{{ $usage->transaction_id }}
                                @endif
                            </td>
                            <td class="px-gutter-lg py-gutter-md font-label text-label-md font-semibold text-on-surface tabular-nums">
                                {{ ($usage->benefit_cents ?? \App\Domain\Shared\ValueObjects\Money::zero())->format() }}
                            </td>
                            <td class="px-gutter-lg py-gutter-md font-label text-label-sm">
                                @if($usage->status === 'applied')
                                    <span class="px-gutter-sm py-0.5 rounded-full bg-success-container text-on-success-container font-medium">Diterapkan</span>
                                @elseif($usage->status === 'reserved')
                                    <span class="px-gutter-sm py-0.5 rounded-full bg-primary-container text-on-primary-container font-medium">Menunggu Sukses</span>
                                @else
                                    <span class="px-gutter-sm py-0.5 rounded-full bg-surface-container text-on-surface-variant font-medium">Dilepas (Gagal/Refund)</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-gutter-xl py-10 text-center font-label text-label-md text-on-surface-variant">
                                Belum ada klaim untuk promo ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($usages->hasPages())
            <div class="px-gutter-lg py-gutter-md border-t border-outline-variant">
                {{ $usages->links() }}
            </div>
        @endif
    </div>
</x-admin.v2.layouts.app>
