@php
    $canManage = auth('admin')->user()?->can('manage-promos') ?? false;
@endphp

<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-outline-variant bg-surface-container/50">
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Kode Promo</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Nama Kampanye</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Tipe &amp; Nilai</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Min. Trx &amp; Target</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Progres Kuota</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Anggaran Subsidi</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant">Periode &amp; Status</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm uppercase tracking-wider text-on-surface-variant text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($promos as $promo)
                    @php
                        $status = $promo->computedStatus();
                        $statusBadge = match ($status) {
                            'active' => ['label' => 'Aktif', 'class' => 'bg-success-container text-on-success-container'],
                            'scheduled' => ['label' => 'Terjadwal', 'class' => 'bg-primary-container text-on-primary-container'],
                            'expired' => ['label' => 'Berakhir', 'class' => 'bg-surface-container text-on-surface-variant'],
                            'exhausted', 'budget_exhausted' => ['label' => 'Kuota/Dana Habis', 'class' => 'bg-error-container text-on-error-container'],
                            default => ['label' => 'Nonaktif', 'class' => 'bg-surface-container text-on-surface-variant'],
                        };
                        $quotaPct = $promo->quotaProgressPercent();
                        $budgetPct = $promo->budgetProgressPercent();
                    @endphp
                    <tr class="hover:bg-surface-container/30 transition-colors">
                        <td class="px-gutter-lg py-gutter-md align-top whitespace-nowrap">
                            <div class="flex items-center gap-gutter-xs">
                                <span class="px-gutter-sm py-gutter-xs rounded bg-primary-container text-on-primary-container font-mono text-label-sm font-semibold">
                                    {{ $promo->code }}
                                </span>
                                <button type="button" @click="copyCode('{{ $promo->code }}')" title="Salin kode"
                                        class="w-7 h-7 rounded hover:bg-surface-container flex items-center justify-center text-on-surface-variant">
                                    <span class="material-symbols-outlined text-title-sm" x-text="copiedCode === '{{ $promo->code }}' ? 'check' : 'content_copy'">content_copy</span>
                                </button>
                            </div>
                            <span class="block mt-1 font-label text-label-sm text-on-surface-variant">Maks {{ $promo->per_user_limit }}x / user</span>
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top min-w-52">
                            <a href="{{ route('admin.v2.promo.show', $promo) }}" class="font-label text-label-md font-semibold text-on-surface hover:text-primary transition-colors">
                                {{ $promo->name }}
                            </a>
                            <div class="mt-1 font-label text-label-sm text-on-surface-variant">
                                ID: PRM-{{ str_pad((string) $promo->id, 4, '0', STR_PAD_LEFT) }}
                            </div>
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top whitespace-nowrap">
                            @if($promo->isDiscount())
                                <span class="inline-flex px-gutter-sm py-0.5 rounded-full bg-primary-container text-on-primary-container font-label text-label-sm font-medium">
                                    Diskon Langsung
                                </span>
                            @else
                                <span class="inline-flex px-gutter-sm py-0.5 rounded-full bg-success-container text-on-success-container font-label text-label-sm font-medium">
                                    Cashback Saldo
                                </span>
                            @endif
                            <div class="mt-1.5 font-label text-label-md font-semibold text-on-surface tabular-nums">
                                {{ $promo->formattedValue() }}
                            </div>
                            @if($promo->max_discount_cents)
                                <div class="font-label text-label-sm text-on-surface-variant tabular-nums">
                                    Maks {{ $promo->max_discount_cents->format() }}
                                </div>
                            @endif
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top whitespace-nowrap">
                            <div class="font-label text-label-md text-on-surface tabular-nums">
                                Min. {{ ($promo->min_transaction_cents ?? \App\Domain\Shared\ValueObjects\Money::zero())->format() }}
                            </div>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <span class="px-gutter-sm py-0.5 rounded bg-surface-container font-label text-label-sm text-on-surface-variant">
                                    {{ $promo->category?->name ?? 'Semua Kategori' }}
                                </span>
                                @if($promo->userTier)
                                    <span class="px-gutter-sm py-0.5 rounded bg-accent-container font-label text-label-sm text-on-accent-container">
                                        {{ $promo->userTier->label ?? $promo->userTier->name }}
                                    </span>
                                @endif
                            </div>
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top min-w-44">
                            <div class="flex items-center justify-between font-label text-label-sm tabular-nums">
                                <span class="text-on-surface font-medium">{{ number_format($promo->used_count, 0, ',', '.') }} / {{ $promo->quota !== null ? number_format($promo->quota, 0, ',', '.') : '∞' }}</span>
                                @if($promo->quota !== null)
                                    <span class="text-on-surface-variant">{{ number_format($quotaPct, 0) }}%</span>
                                @endif
                            </div>
                            @if($promo->quota !== null)
                                <div class="mt-1.5 w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
                                    <div class="h-full rounded-full {{ $quotaPct >= 100 ? 'bg-error' : ($quotaPct >= 80 ? 'bg-accent' : 'bg-primary') }}"
                                         style="width: {{ $quotaPct }}%"></div>
                                </div>
                                <span class="block mt-1 font-label text-label-sm text-on-surface-variant tabular-nums">
                                    Sisa {{ number_format($promo->remainingQuota() ?? 0, 0, ',', '.') }} klaim
                                </span>
                            @else
                                <span class="block mt-1 font-label text-label-sm text-on-surface-variant">Tanpa batas kuota</span>
                            @endif
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top min-w-44">
                            <div class="font-label text-label-sm font-medium text-on-surface tabular-nums">
                                {{ ($promo->budget_used_cents ?? \App\Domain\Shared\ValueObjects\Money::zero())->format() }}
                            </div>
                            @if($promo->budget_limit_cents)
                                <div class="mt-1.5 w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
                                    <div class="h-full rounded-full {{ $budgetPct >= 100 ? 'bg-error' : 'bg-success' }}"
                                         style="width: {{ $budgetPct }}%"></div>
                                </div>
                                <span class="block mt-1 font-label text-label-sm text-on-surface-variant tabular-nums">
                                    Plafon {{ $promo->budget_limit_cents->format() }}
                                </span>
                            @else
                                <span class="block mt-1 font-label text-label-sm text-on-surface-variant">Plafon tak terbatas</span>
                            @endif
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top whitespace-nowrap">
                            <span class="inline-flex px-gutter-sm py-0.5 rounded-full {{ $statusBadge['class'] }} font-label text-label-sm font-medium">
                                {{ $statusBadge['label'] }}
                            </span>
                            <div class="mt-1.5 font-label text-label-sm text-on-surface-variant">
                                {{ $promo->starts_at ? $promo->starts_at->timezone('Asia/Jakarta')->format('d M Y') : 'Langsung' }}
                                –
                                {{ $promo->ends_at ? $promo->ends_at->timezone('Asia/Jakarta')->format('d M Y') : 'Selamanya' }}
                            </div>
                        </td>

                        <td class="px-gutter-lg py-gutter-md align-top text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-gutter-xs">
                                <a href="{{ route('admin.v2.promo.show', $promo) }}" title="Detail &amp; Riwayat Klaim"
                                   class="w-9 h-9 rounded-md border border-outline-variant bg-surface hover:bg-surface-container inline-flex items-center justify-center text-on-surface-variant">
                                    <span class="material-symbols-outlined text-title-md">visibility</span>
                                </a>

                                @if($canManage)
                                    <a href="{{ route('admin.v2.promo.edit', $promo) }}" data-no-seamless title="Edit Promo"
                                       class="w-9 h-9 rounded-md border border-outline-variant bg-surface hover:bg-surface-container inline-flex items-center justify-center text-on-surface-variant">
                                        <span class="material-symbols-outlined text-title-md">edit</span>
                                    </a>
                                    <button type="button"
                                            @click="openToggle('{{ route('admin.v2.promo.toggle', $promo) }}', '{{ $promo->code }}', {{ $promo->is_active ? 'true' : 'false' }})"
                                            title="{{ $promo->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                            class="w-9 h-9 rounded-md border border-outline-variant bg-surface hover:bg-surface-container inline-flex items-center justify-center {{ $promo->is_active ? 'text-error' : 'text-success' }}">
                                        <span class="material-symbols-outlined text-title-md">{{ $promo->is_active ? 'pause_circle' : 'play_circle' }}</span>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-gutter-xl py-12 text-center">
                            <div class="flex flex-col items-center gap-gutter-sm">
                                <span class="material-symbols-outlined text-headline-lg text-on-surface-variant">local_offer</span>
                                <span class="font-label text-label-md text-on-surface">Belum ada kampanye promo yang cocok.</span>
                                <span class="font-label text-label-sm text-on-surface-variant">Coba ubah filter atau buat kampanye promo baru.</span>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($promos->hasPages())
        <div class="px-gutter-lg py-gutter-md border-t border-outline-variant">
            {{ $promos->links() }}
        </div>
    @endif
</div>
