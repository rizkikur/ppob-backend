@php
    $statusBadgeClass = match($topup->displayStatus(now())) {
        'paid' => 'bg-success-container text-on-success-container',
        'pending' => 'bg-accent-container text-on-accent-container',
        default => 'bg-error-container text-on-error-container',
    };
    $amountFormatted = $topup->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money
        ? $topup->amount_cents->format()
        : 'Rp '.number_format((int) round(((int) $topup->amount_cents) / 100), 0, ',', '.');
    $expectedTransferCents = $topup->expectedTransferCents();
    $expectedTransferRupiah = (int) round($expectedTransferCents / 100);
    $expectedTransferFormatted = \App\Domain\Shared\ValueObjects\Money::fromCents($expectedTransferCents)->format();
@endphp

<x-admin.v2.layouts.app :title="'Detail Top-Up #'.$topup->id" :pageTitle="'Top-Up #'.$topup->id" pageSubtitle="Verifikasi permintaan isi saldo dan mutasi ledger terkait.">
    @include('admin.v2.finance.components._subnav')

    @if(session('success'))
        <p role="status" class="mb-gutter-lg rounded-md border border-success/30 bg-success-container/20 px-gutter-md py-gutter-sm font-label text-label-md text-success">{{ session('success') }}</p>
    @endif
    @if(session('error'))
        <p role="alert" class="mb-gutter-lg rounded-md border border-error/30 bg-error-container/20 px-gutter-md py-gutter-sm font-label text-label-md text-error">{{ session('error') }}</p>
    @endif
    @if($errors->any())
        <div role="alert" class="mb-gutter-lg rounded-md border border-error/30 bg-error-container/20 px-gutter-md py-gutter-sm font-label text-label-sm text-error">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <a href="{{ route('admin.v2.finance.topups.index') }}"
           class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
            <span class="material-symbols-outlined text-title-md">arrow_back</span>
            <span>Kembali ke Daftar Top-Up</span>
        </a>

        <div class="flex items-center gap-gutter-sm">
            <span class="inline-flex items-center px-gutter-md py-gutter-xs rounded-full font-label text-label-sm uppercase {{ $statusBadgeClass }}">
                {{ $topup->requiresReconciliation() ? 'Dalam Rekonsiliasi' : $topup->displayStatus(now()) }}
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
                <span class="font-label text-label-sm text-on-surface-variant">Nominal Pokok Masuk Dompet</span>
                <span class="font-headline text-headline-xl text-on-surface tabular-nums">{{ $amountFormatted }}</span>
            </div>
            <dl class="grid grid-cols-2 gap-gutter-md border-t border-outline-variant pt-gutter-md font-label text-label-md">
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Kode Unik</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-on-surface">{{ $topup->formattedUniqueCode() ? $topup->formattedUniqueCode().' (Rp '.number_format($topup->unique_code, 0, ',', '.').')' : 'Tidak ada' }}</dd>
                </div>
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Total Harus Ditransfer</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-primary tabular-nums">{{ $expectedTransferFormatted }}</dd>
                </div>
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Metode Pembayaran</dt>
                    <dd class="mt-0.5 text-on-surface font-medium">{{ $topup->isManualTransfer() ? 'Transfer Bank Manual' : ($topup->payment_gateway ?: 'Payment Gateway') }}</dd>
                </div>
                <div>
                    <dt class="text-label-sm text-on-surface-variant">Batas Waktu Transfer</dt>
                    <dd class="mt-0.5 text-on-surface">{{ $topup->expires_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ? $topup->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : '-' }}</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-label-sm text-on-surface-variant">Referensi Pembayaran</dt>
                    <dd class="mt-0.5 font-mono text-mono-md text-on-surface break-all">{{ $topup->gateway_ref ?: 'Belum tercatat' }}</dd>
                </div>
                @if($topup->bank_received_at)
                    <div>
                        <dt class="text-label-sm text-on-surface-variant">Waktu Dana Masuk</dt>
                        <dd class="mt-0.5 text-on-surface">{{ $topup->bank_received_at->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</dd>
                    </div>
                    <div>
                        <dt class="text-label-sm text-on-surface-variant">Referensi Mutasi Bank</dt>
                        <dd class="mt-0.5 font-mono text-on-surface break-all">{{ $topup->bank_transfer_reference }}</dd>
                    </div>
                @endif
                @if($topup->verified_amount_cents)
                    <div>
                        <dt class="text-label-sm text-on-surface-variant">Nominal Aktual Diverifikasi</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-on-surface tabular-nums">{{ $topup->verified_amount_cents->format() }}</dd>
                    </div>
                    <div>
                        <dt class="text-label-sm text-on-surface-variant">Pendapatan Kode Unik</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-success tabular-nums">{{ $topup->unique_code_revenue_cents?->format() ?? 'Rp 0' }}</dd>
                    </div>
                @endif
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

    @if($topup->isManualTransfer())
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-sm">
            <div class="flex items-center justify-between">
                <h2 class="font-headline text-label-lg text-on-surface">Bukti Transfer Pelanggan</h2>
                @if($topup->hasProof())
                    <a href="{{ route('admin.v2.finance.topups.proof', $topup) }}" target="_blank" data-no-seamless class="font-label text-label-sm text-primary hover:underline">Buka ukuran penuh ↗</a>
                @endif
            </div>
            @if($topup->hasProof())
                <a href="{{ route('admin.v2.finance.topups.proof', $topup) }}" target="_blank" data-no-seamless class="inline-block">
                    <img src="{{ route('admin.v2.finance.topups.proof', $topup) }}" alt="Bukti transfer Top-Up #{{ $topup->id }}" class="max-h-72 rounded-md border border-outline object-contain bg-surface">
                </a>
                <span class="font-label text-label-sm text-on-surface-variant">Diunggah {{ $topup->proof_uploaded_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</span>
            @else
                <p class="font-label text-label-sm text-on-surface-variant">Pelanggan belum mengunggah bukti transfer.{{ $topup->canReviewManualTransfer() ? ' Anda tetap dapat menyetujui jika mutasi bank sudah sesuai.' : '' }}</p>
            @endif
        </section>
    @endif

    @if($topup->canReviewManualTransfer())
        <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            <div>
                <h2 class="font-headline text-headline-md text-on-surface">Verifikasi Transfer Manual</h2>
                <p class="mt-1 font-body text-label-md text-on-surface-variant">Cocokkan total transfer <strong class="text-primary">{{ $expectedTransferFormatted }}</strong> dengan mutasi rekening bank sebelum menyetujui tiket. Aksi ini memerlukan konfirmasi password admin.</p>
                @if($topup->requiresReconciliation())
                    <p>Dana tercatat untuk rekonsiliasi Finance. Saldo belum dikreditkan.</p>
                @elseif($topup->isExpired())
                    <p class="mt-2 rounded-md border border-error bg-error-container px-gutter-md py-gutter-sm font-label text-label-sm text-on-error-container">
                        Tiket ini sudah melewati batas transfer. Jika mutasi masuk sebelum batas, saldo dapat dikreditkan. Dana yang datang pada atau setelah batas masuk antrean rekonsiliasi.
                    </p>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter-lg items-stretch">
                @unless($topup->requiresReconciliation())
                    <form action="{{ route('admin.v2.finance.topups.approve', $topup) }}" method="POST" data-no-seamless
                          class="h-full rounded-lg border border-outline-variant bg-surface p-gutter-lg flex flex-col justify-between gap-gutter-md">
                        @csrf
                        <div class="flex flex-col gap-gutter-md">
                            <div class="flex flex-col gap-gutter-xs">
                                <label for="bank_received_at" class="block font-label text-label-sm text-on-surface-variant">Waktu Dana Masuk (WIB)</label>
                                <x-admin.v2.datetime
                                    id="bank_received_at"
                                    name="bank_received_at"
                                    :value="old('bank_received_at', '')"
                                    :required="$topup->expires_at !== null || $topup->isExpired()" />
                                @error('bank_received_at') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex flex-col gap-gutter-xs">
                                <label for="bank_transfer_reference" class="block font-label text-label-sm text-on-surface-variant">Referensi Mutasi Bank</label>
                                <input id="bank_transfer_reference" name="bank_transfer_reference" type="text" maxlength="100"
                                       value="{{ old('bank_transfer_reference') }}" @required($topup->expires_at !== null || $topup->isExpired())
                                       class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface-card border border-outline rounded-md font-mono text-mono-md text-on-surface">
                                @error('bank_transfer_reference') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex flex-col gap-gutter-xs">
                                <label for="verified_amount_rupiah" class="block font-label text-label-sm text-on-surface-variant">Nominal Aktual Diterima (Rp) *</label>
                                <input id="verified_amount_rupiah" type="number" name="verified_amount_rupiah" min="1" step="1" required
                                       value="{{ old('verified_amount_rupiah', $expectedTransferRupiah) }}"
                                       class="w-full min-h-10 px-gutter-md py-gutter-xs bg-surface-card border border-outline rounded-md font-mono text-mono-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                                @error('verified_amount_rupiah') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex flex-col gap-gutter-xs">
                                <label for="approval-notes" class="block font-label text-label-sm text-on-surface-variant">Catatan Verifikasi (Wajib jika nominal berbeda)</label>
                                <textarea id="approval-notes" name="notes" rows="2" maxlength="255" placeholder="Contoh: Nominal sesuai mutasi bank BCA"
                                          class="w-full min-h-[72px] resize-none px-gutter-md py-gutter-sm bg-surface-card border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ old('notes') }}</textarea>
                                @error('notes') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                            </div>
                            <div x-data="{ showPassword: false }" class="flex flex-col gap-gutter-xs">
                                <label for="admin_password" class="block font-label text-label-sm text-on-surface-variant">Password Admin *</label>
                                <div class="relative">
                                    <input id="admin_password" name="admin_password" :type="showPassword ? 'text' : 'password'" autocomplete="current-password" required
                                           class="w-full min-h-10 px-gutter-md pr-10 py-gutter-xs bg-surface-card border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                                    <button type="button"
                                            @click="showPassword = !showPassword"
                                            class="absolute inset-y-0 right-0 flex items-center px-3 text-on-surface-variant hover:text-on-surface"
                                            :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'">
                                        <span class="material-symbols-outlined text-title-md" x-text="showPassword ? 'visibility_off' : 'visibility'">visibility</span>
                                    </button>
                                </div>
                                @error('admin_password') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <button type="submit"
                                class="w-full min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center justify-center gap-gutter-sm hover:opacity-95 disabled:opacity-50 disabled:cursor-not-allowed transition-opacity">
                            <span class="material-symbols-outlined text-title-md">check_circle</span>
                            <span>{{ $topup->isExpired() ? 'Verifikasi Mutasi' : 'Setujui & Tambah Saldo' }}</span>
                        </button>
                    </form>
                @endunless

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
