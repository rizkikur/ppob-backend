@extends('admin.layouts.app')

@section('title', 'Top-Up #'.$topup->id)

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <header>
        <a href="{{ route('admin.finance.topups.index') }}"
           class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-900 px-3.5 py-2 text-sm font-medium text-slate-200 hover:border-indigo-500/50 hover:bg-slate-800 hover:text-white transition-colors">
            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Kembali ke daftar top-up</span>
        </a>
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="text-3xl font-semibold tracking-tight text-white">Top-Up #{{ $topup->id }}</h1>
            @include('admin.finance.topups._status')
        </div>
        <p class="mt-1 text-sm text-slate-400">Dibuat {{ $topup->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' }}</p>
    </header>

    <div class="grid gap-4 sm:grid-cols-2">
        @php
            $expectedTransferCents = $topup->expectedTransferCents();
            $expectedTransferRupiah = (int) round($expectedTransferCents / 100);
            $expectedTransferFormatted = \App\Domain\Shared\ValueObjects\Money::fromCents($expectedTransferCents)->format();
        @endphp
        <section class="space-y-4 rounded-xl border border-slate-800 bg-slate-900 p-5">
            <div>
                <h2 class="text-sm font-medium text-slate-300">Nominal pokok masuk dompet</h2>
                <p class="mt-1 text-3xl font-semibold tabular-nums text-white">{{ $topup->amount_cents->format() }}</p>
            </div>
            <dl class="grid grid-cols-2 gap-3 border-t border-slate-800 pt-3 text-sm">
                <dt class="text-slate-400">Kode unik</dt>
                <dd class="font-mono font-semibold text-amber-300">{{ $topup->formattedUniqueCode() ? $topup->formattedUniqueCode().' (Rp '.number_format($topup->unique_code, 0, ',', '.').')' : 'Tidak ada' }}</dd>
                <dt class="text-slate-400">Total harus ditransfer</dt>
                <dd class="font-semibold tabular-nums text-emerald-300">{{ $expectedTransferFormatted }}</dd>
                <dt class="text-slate-400">Metode pembayaran</dt>
                <dd class="text-slate-200">{{ $topup->isManualTransfer() ? 'Transfer bank manual' : ($topup->payment_gateway ?: 'Payment gateway') }}</dd>
                <dt class="text-slate-400">Batas waktu transfer</dt>
                <dd class="text-slate-200">{{ $topup->expires_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ? $topup->expires_at->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : '-' }}</dd>
                <dt class="text-slate-400">Referensi pembayaran</dt>
                <dd class="break-all text-slate-200">{{ $topup->gateway_ref ?: 'Belum tercatat' }}</dd>
                @if($topup->bank_received_at)
                    <dt class="text-slate-400">Waktu dana masuk</dt>
                    <dd class="text-slate-200">{{ $topup->bank_received_at->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</dd>
                    <dt class="text-slate-400">Referensi mutasi bank</dt>
                    <dd class="break-all text-slate-200">{{ $topup->bank_transfer_reference }}</dd>
                @endif
                @if($topup->verified_amount_cents)
                    <dt class="text-slate-400">Nominal aktual diverifikasi</dt>
                    <dd class="font-semibold tabular-nums text-white">{{ $topup->verified_amount_cents->format() }}</dd>
                    <dt class="text-slate-400">Pendapatan kode unik</dt>
                    <dd class="font-semibold tabular-nums text-indigo-300">{{ $topup->unique_code_revenue_cents?->format() ?? 'Rp 0' }}</dd>
                @endif
            </dl>
        </section>

        <section class="space-y-4 rounded-xl border border-slate-800 bg-slate-900 p-5">
            <div>
                <h2 class="text-sm font-medium text-slate-300">Penerima saldo</h2>
                <p class="mt-1 text-lg font-semibold text-white">{{ $topup->user?->name ?? 'Pengguna tidak tersedia' }}</p>
                <p class="text-sm text-slate-400">{{ $topup->user?->phone ?: $topup->user?->email }}</p>
            </div>
            <dl class="flex flex-wrap justify-between gap-2 border-t border-slate-800 pt-3 text-sm">
                <dt class="text-slate-400">Saldo dompet saat ini</dt>
                <dd class="font-medium tabular-nums text-white">{{ $topup->user?->wallet?->balance()->format() ?? 'Belum tersedia' }}</dd>
            </dl>
        </section>
    </div>

    @if($topup->isManualTransfer())
        {{-- Bukti Transfer (Selalu tampil untuk kebutuhan verifikasi & audit setelah approval/reject) --}}
        <section class="rounded-xl border border-slate-800 bg-slate-900 p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-300">Bukti Transfer Pelanggan</h2>
                @if($topup->hasProof())
                    <a href="{{ route('admin.finance.topups.proof', $topup) }}" target="_blank" data-no-seamless
                       class="text-xs font-semibold text-indigo-400 hover:text-indigo-300 hover:underline">
                        Buka ukuran penuh ↗
                    </a>
                @endif
            </div>
            @if($topup->hasProof())
                <div>
                    <a href="{{ route('admin.finance.topups.proof', $topup) }}" target="_blank" data-no-seamless class="inline-block">
                        <img src="{{ route('admin.finance.topups.proof', $topup) }}" alt="Bukti transfer Top-Up #{{ $topup->id }}"
                             class="max-h-72 rounded-xl border border-slate-700 object-contain bg-slate-950">
                    </a>
                    <p class="mt-2 text-xs text-slate-400">Diunggah {{ $topup->proof_uploaded_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</p>
                </div>
            @else
                <p class="text-xs text-slate-400">Pelanggan belum mengunggah bukti transfer.{{ $topup->canReviewManualTransfer() ? ' Anda tetap dapat menyetujui jika mutasi bank sudah sesuai dengan total transfer.' : '' }}</p>
            @endif
        </section>
    @endif

    @if($topup->canReviewManualTransfer())
        <section class="space-y-4 rounded-xl border border-slate-800 bg-slate-900 p-5">
            <div>
                <h2 class="text-lg font-semibold text-white">Verifikasi transfer</h2>
                <p class="mt-1 text-sm text-slate-300">Cocokkan total transfer <strong class="text-emerald-300">{{ $expectedTransferFormatted }}</strong> dengan dana yang masuk di mutasi rekening bank sebelum menyetujui tiket.</p>
                @if($topup->requiresReconciliation())
                    <p>Dana tercatat untuk rekonsiliasi Finance. Saldo belum dikreditkan.</p>
                @elseif($topup->isExpired())
                    <p class="mt-2 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs font-medium text-rose-300">
                        Tiket ini sudah melewati batas transfer. Jika mutasi masuk sebelum batas, saldo dapat dikreditkan. Dana yang datang pada atau setelah batas masuk antrean rekonsiliasi.
                    </p>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2 items-stretch">
                @unless($topup->requiresReconciliation())
                    <div x-data="{ showPasswordModal: {{ $errors->has('admin_password') ? 'true' : 'false' }}, adminPassword: '' }" class="h-full">
                    <form x-ref="approveForm" action="{{ route('admin.finance.topups.approve', $topup) }}" method="POST"
                          class="h-full flex flex-col justify-between gap-4 rounded-xl border border-slate-800 bg-slate-950/60 p-4 sm:p-5">
                        @csrf
                        <input type="hidden" name="admin_password" x-ref="hiddenAdminPassword" value="">
                        <div class="space-y-3">
                            <div>
                                <label for="bank_received_at" class="block text-sm font-medium text-slate-200 mb-1.5">Waktu Dana Masuk (WIB)</label>
                                <x-admin.v2.datetime
                                    id="bank_received_at"
                                    name="bank_received_at"
                                    :value="old('bank_received_at', '')"
                                    :required="$topup->expires_at !== null || $topup->isExpired()"
                                    triggerClass="w-full min-h-10 rounded-xl border bg-slate-950 px-3.5 py-2 text-sm text-white flex items-center justify-between gap-2 transition-colors focus:outline-none focus:ring-1 focus:ring-indigo-500" />
                                @error('bank_received_at') <p class="text-xs text-rose-400 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="bank_transfer_reference" class="block text-sm font-medium text-slate-200 mb-1.5">Referensi Mutasi Bank</label>
                                <input id="bank_transfer_reference" name="bank_transfer_reference" type="text" maxlength="100"
                                       value="{{ old('bank_transfer_reference') }}" @required($topup->expires_at !== null || $topup->isExpired())
                                       class="w-full min-h-10 rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2 text-sm text-white focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors">
                                @error('bank_transfer_reference') <p class="text-xs text-rose-400 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="verified_amount_rupiah" class="block text-sm font-medium text-slate-200 mb-1.5">Nominal aktual diterima (Rp) <span class="text-rose-400">*</span></label>
                                <input id="verified_amount_rupiah" type="number" name="verified_amount_rupiah" min="1" step="1" required
                                       value="{{ old('verified_amount_rupiah', $expectedTransferRupiah) }}"
                                       class="w-full min-h-10 rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2 text-sm font-mono text-white focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors">
                                <p class="mt-1 text-[11px] text-slate-400">Saldo masuk dompet tetap <strong>{{ $topup->amount_cents->format() }}</strong>; selisih dicatat sebagai pendapatan kode unik.</p>
                                @error('verified_amount_rupiah') <p class="text-xs text-rose-400 mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="approval-notes" class="block text-sm font-medium text-slate-200 mb-1.5">Catatan verifikasi (wajib jika nominal berbeda)</label>
                                <textarea id="approval-notes" name="notes" rows="2" maxlength="255" placeholder="Contoh: Nominal sesuai mutasi bank"
                                          class="w-full min-h-[76px] resize-none rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition-colors">{{ old('notes') }}</textarea>
                                @error('notes') <p class="text-xs text-rose-400">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <button type="button"
                                @click="if ($refs.approveForm.reportValidity()) { showPasswordModal = true; $nextTick(() => $refs.adminPasswordInput?.focus()); }"
                                class="w-full min-h-10 inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-indigo-600/25 transition-colors">
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>{{ $topup->isExpired() ? 'Verifikasi mutasi' : 'Setujui dan tambah saldo' }}</span>
                        </button>
                    </form>

                    {{-- Modal Konfirmasi Password Admin --}}
                    <div x-show="showPasswordModal"
                         x-cloak
                         @keydown.escape.window="showPasswordModal = false"
                         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 backdrop-blur-sm p-4">
                        <div @click.outside="showPasswordModal = false"
                             class="w-full max-w-md rounded-2xl border border-slate-800 bg-slate-900 p-6 shadow-2xl space-y-4">
                            <div>
                                <h3 class="text-lg font-semibold text-white">Konfirmasi Password Admin</h3>
                                <p class="mt-1 text-sm text-slate-400">Masukkan password akun admin Anda untuk menyetujui top-up dan mengkreditkan saldo.</p>
                            </div>
                            <div>
                                <label for="modal_admin_password" class="block text-sm font-medium text-slate-200 mb-1.5">Password Admin</label>
                                <input id="modal_admin_password"
                                       x-ref="adminPasswordInput"
                                       x-model="adminPassword"
                                       type="password"
                                       autocomplete="current-password"
                                       @keydown.enter.prevent="if (adminPassword) { $refs.hiddenAdminPassword.value = adminPassword; $refs.approveForm.submit(); }"
                                       placeholder="Masukkan password Anda"
                                       class="w-full min-h-10 rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                                @error('admin_password') <p class="text-xs text-rose-400 mt-1.5">{{ $message }}</p> @enderror
                            </div>
                            <div class="flex items-center justify-end gap-2 pt-2">
                                <button type="button"
                                        @click="showPasswordModal = false"
                                        class="rounded-xl border border-slate-700 bg-slate-800 px-4 py-2 text-sm font-medium text-slate-200 hover:bg-slate-700 transition-colors">
                                    Batal
                                </button>
                                <button type="button"
                                        @click="if (!adminPassword) { $refs.adminPasswordInput.focus(); return; } $refs.hiddenAdminPassword.value = adminPassword; $refs.approveForm.submit();"
                                        class="rounded-xl bg-indigo-600 hover:bg-indigo-500 px-4 py-2 text-sm font-semibold text-white shadow-sm shadow-indigo-600/25 transition-colors">
                                    Konfirmasi & Setujui
                                </button>
                            </div>
                        </div>
                    </div>
                    </div>
                @endunless

                <form action="{{ route('admin.finance.topups.reject', $topup) }}" method="POST"
                      class="h-full flex flex-col justify-between gap-4 rounded-xl border border-slate-800 bg-slate-950/60 p-4 sm:p-5">
                    @csrf
                    <div class="space-y-2">
                        <label for="rejection-reason" class="block text-sm font-medium text-slate-200">Alasan penolakan <span class="text-rose-400">*</span></label>
                        <textarea id="rejection-reason" name="reason" rows="2" required placeholder="Contoh: Dana belum masuk rekening tujuan"
                                  class="w-full min-h-[76px] resize-none rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:outline-none focus:border-rose-500 focus:ring-1 focus:ring-rose-500 transition-colors">{{ old('reason') }}</textarea>
                        @error('reason') <p class="text-xs text-rose-400">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit"
                            class="w-full min-h-10 inline-flex items-center justify-center gap-2 rounded-xl border border-rose-500/40 bg-rose-500/10 hover:bg-rose-500/20 px-4 py-2 text-sm font-semibold text-rose-300 transition-colors">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Tolak top-up</span>
                    </button>
                </form>
            </div>
        </section>
    @elseif($topup->isPending())
        <p class="rounded-xl border border-slate-800 bg-slate-900 p-4 text-sm text-slate-300">Saldo ditambahkan setelah gateway mengonfirmasi pembayaran.</p>
    @endif

    @if($decision)
        <section class="space-y-2 rounded-xl border border-slate-800 bg-slate-900 p-5">
            <h2 class="text-lg font-semibold text-white">Riwayat persetujuan</h2>
            <p class="text-sm text-slate-300">{{ $decision->action === 'finance.topup_approved' ? 'Disetujui' : 'Ditolak' }} oleh {{ $decision->admin?->name ?? 'admin' }} · {{ $decision->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' }}</p>
            @if($note = $decision->changes['reason'] ?? $decision->changes['notes'] ?? null)
                <p class="whitespace-pre-wrap break-words text-sm text-slate-300">{{ $note }}</p>
            @endif
        </section>
    @endif

    <section class="space-y-3 rounded-xl border border-slate-800 bg-slate-900 p-5">
        <h2 class="text-lg font-semibold text-white">Mutasi saldo</h2>
        @if($mutation)
            <dl class="grid gap-4 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-400">Kredit masuk</dt><dd class="mt-1 font-semibold tabular-nums text-emerald-300">{{ $mutation->amount_cents->format() }}</dd></div>
                <div><dt class="text-slate-400">Saldo setelah mutasi</dt><dd class="mt-1 font-semibold tabular-nums text-white">{{ $mutation->balance_after_cents->format() }}</dd></div>
                <div><dt class="text-slate-400">ID mutasi</dt><dd class="mt-1 text-white">#{{ $mutation->id }} · {{ $mutation->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' }}</dd></div>
            </dl>
            @if($mutation->note)
                <p class="break-words text-sm text-slate-400">{{ $mutation->note }}</p>
            @endif
        @else
            <p class="text-sm text-slate-400">Belum ada kredit saldo tercatat untuk tiket ini.</p>
        @endif
    </section>
</div>
@endsection
