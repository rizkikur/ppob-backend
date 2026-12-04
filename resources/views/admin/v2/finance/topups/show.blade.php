@php
    $statusBadgeClass = match($topup->status) {
        'paid' => 'bg-success-container text-on-success-container',
        'pending' => 'bg-accent-container text-on-accent-container',
        default => 'bg-error-container text-on-error-container',
    };
    $amountFormatted = $topup->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money
        ? $topup->amount_cents->format()
        : 'Rp '.number_format((int) round(((int) $topup->amount_cents) / 100), 0, ',', '.');
@endphp

<x-admin.v2.layouts.app :title="'Detail Top-Up #'.$topup->id" :pageTitle="'Top-Up #'.$topup->id" pageSubtitle="Verifikasi permintaan isi saldo dan mutasi ledger terkait.">
    @include('admin.v2.finance.components._subnav')

    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <a href="{{ route('admin.v2.finance.topups.index') }}"
           class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
            <span class="material-symbols-outlined text-title-md">arrow_back</span>
            <span>Kembali ke Daftar Top-Up</span>
        </a>

        <div class="flex items-center gap-gutter-sm">
            <span class="inline-flex items-center px-gutter-md py-gutter-xs rounded-full font-label text-label-sm uppercase {{ $statusBadgeClass }}">
                {{ $topup->status }}
            </span>
            <span class="font-label text-label-sm text-on-surface-variant">
                Dibuat {{ $topup->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-gutter-lg">
        {{-- Nominal & Metode --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md">
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">Nominal Top-Up</span>
                <span class="font-headline text-headline-xl text-on-surface tabular-nums">{{ $amountFormatted }}</span>
            </div>
            <dl class="grid grid-cols-2 gap-gutter-md border-t border-outline-variant pt-gutter-md font-label text-label-md">
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Metode Pembayaran</dt>
                    <dd class="mt-0.5 text-on-surface font-medium">{{ $topup->isManualTransfer() ? 'Transfer Bank Manual' : ($topup->payment_gateway ?: 'Payment Gateway') }}</dd>
                </div>
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Referensi Pembayaran</dt>
                    <dd class="mt-0.5 font-mono text-mono-md text-on-surface break-all">{{ $topup->gateway_ref ?: 'Belum tercatat' }}</dd>
                </div>
            </dl>
        </section>

        {{-- Penerima Saldo --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md">
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">Penerima Saldo</span>
                <span class="font-headline text-headline-md text-on-surface">{{ $topup->user?->name ?? 'Pengguna tidak tersedia' }}</span>
                <span class="font-label text-label-sm text-on-surface-variant">{{ $topup->user?->phone ?: ($topup->user?->email ?: '-') }}</span>
            </div>
            <dl class="flex flex-wrap items-center justify-between gap-gutter-md border-t border-outline-variant pt-gutter-md font-label text-label-md">
                <dt class="text-label-sm text-on-surface-variant">Saldo Dompet Saat Ini</dt>
                <dd class="font-mono text-mono-md font-semibold text-on-surface tabular-nums">{{ $topup->user?->wallet?->balance()->format() ?? 'Belum tersedia' }}</dd>
            </dl>
        </section>
    </div>

    @if($topup->isPending() && $topup->isManualTransfer())
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            <div>
                <h2 class="font-headline text-headline-md text-on-surface">Verifikasi Transfer Manual</h2>
                <p class="mt-1 font-body text-label-md text-on-surface-variant">Cocokkan nominal <strong>{{ $amountFormatted }}</strong> dengan mutasi rekening bank sebelum menyetujui tiket. Aksi ini memerlukan konfirmasi password admin.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-lg items-stretch">
                <form action="{{ route('admin.v2.finance.topups.approve', $topup) }}" method="POST"
                      class="h-full rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col justify-between gap-gutter-md">
                    @csrf
                    <div class="flex flex-col gap-gutter-xs">
                        <label for="approval-notes" class="block font-label text-label-sm text-on-surface-variant">Catatan Verifikasi (Opsional)</label>
                        <textarea id="approval-notes" name="notes" rows="2" maxlength="255" placeholder="Contoh: Nominal sesuai mutasi bank BCA"
                                  class="w-full min-h-[72px] resize-none px-gutter-md py-gutter-sm bg-surface-card border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ old('notes') }}</textarea>
                        @error('notes') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit"
                            class="w-full min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center justify-center gap-gutter-sm hover:opacity-95 transition-opacity">
                        <span class="material-symbols-outlined text-title-md">check_circle</span>
                        <span>Setujui &amp; Tambah Saldo</span>
                    </button>
                </form>

                <form action="{{ route('admin.v2.finance.topups.reject', $topup) }}" method="POST"
                      class="h-full rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col justify-between gap-gutter-md">
                    @csrf
                    <div class="flex flex-col gap-gutter-xs">
                        <label for="rejection-reason" class="block font-label text-label-sm text-on-surface-variant">Alasan Penolakan *</label>
                        <textarea id="rejection-reason" name="reason" rows="2" required placeholder="Contoh: Dana belum masuk rekening tujuan"
                                  class="w-full min-h-[72px] resize-none px-gutter-md py-gutter-sm bg-surface-card border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ old('reason') }}</textarea>
                        @error('reason') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit"
                            class="w-full min-h-10 px-gutter-lg py-gutter-sm rounded-md border border-error text-error hover:bg-error-container font-label text-label-md inline-flex items-center justify-center gap-gutter-sm transition-colors">
                        <span class="material-symbols-outlined text-title-md">cancel</span>
                        <span>Tolak Top-Up</span>
                    </button>
                </form>
            </div>
        </section>
    @elseif($topup->isPending())
        <div class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg font-body text-label-md text-on-surface-variant">
            Saldo akan ditambahkan otomatis setelah payment gateway mengonfirmasi pembayaran.
        </div>
    @endif

    @if($decision)
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-sm">
            <h2 class="font-headline text-headline-md text-on-surface">Riwayat Persetujuan</h2>
            <p class="font-label text-label-md text-on-surface-variant">
                {{ $decision->action === 'finance.topup_approved' ? 'Disetujui' : 'Ditolak' }} oleh
                <strong class="text-on-surface">{{ $decision->admin?->name ?? 'Admin' }}</strong>
                &bull; {{ $decision->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB
            </p>
            @if($note = $decision->changes['reason'] ?? $decision->changes['notes'] ?? null)
                <p class="font-body text-label-md text-on-surface bg-surface rounded-md p-gutter-md border border-outline-variant">{{ $note }}</p>
            @endif
        </section>
    @endif

    <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md">
        <h2 class="font-headline text-headline-md text-on-surface">Mutasi Saldo Terkait</h2>
        @if($mutation)
            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-gutter-md font-label text-label-md">
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Kredit Masuk</dt>
                    <dd class="mt-0.5 font-mono text-mono-md font-semibold text-success tabular-nums">{{ $mutation->amount_cents->format() }}</dd>
                </div>
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Saldo Setelah Mutasi</dt>
                    <dd class="mt-0.5 font-mono text-mono-md font-semibold text-on-surface tabular-nums">{{ $mutation->balance_after_cents->format() }}</dd>
                </div>
                <div>
                    <dt class="text-label-sm text-on-surface-variant">ID Mutasi</dt>
                    <dd class="mt-0.5 font-mono text-mono-md text-on-surface">#{{ $mutation->id }} &bull; {{ $mutation->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</dd>
                </div>
            </dl>
            @if($mutation->note)
                <p class="font-body text-label-sm text-on-surface-variant">{{ $mutation->note }}</p>
            @endif
        @else
            <p class="font-label text-label-md text-on-surface-variant">Belum ada kredit saldo tercatat untuk tiket ini.</p>
        @endif
    </section>
</x-admin.v2.layouts.app>
