@extends('admin.layouts.app')

@section('title', 'Top-Up #'.$topup->id)

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <header>
        <a href="{{ route('admin.finance.topups.index') }}" class="text-sm font-medium text-indigo-300 hover:underline">Kembali ke daftar top-up</a>
        <div class="mt-3 flex flex-wrap items-center gap-3">
            <h1 class="text-3xl font-semibold tracking-tight text-white">Top-Up #{{ $topup->id }}</h1>
            @include('admin.finance.topups._status')
        </div>
        <p class="mt-1 text-sm text-slate-400">Dibuat {{ $topup->created_at?->format('d M Y, H:i T') }}</p>
    </header>

    <div class="grid gap-4 sm:grid-cols-2">
        <section class="space-y-4 rounded-xl border border-slate-800 bg-slate-900 p-5">
            <div>
                <h2 class="text-sm font-medium text-slate-300">Nominal top-up</h2>
                <p class="mt-1 text-3xl font-semibold tabular-nums text-white">{{ $topup->amount_cents->format() }}</p>
            </div>
            <dl class="grid grid-cols-2 gap-3 border-t border-slate-800 pt-3 text-sm">
                <dt class="text-slate-400">Metode pembayaran</dt>
                <dd class="text-slate-200">{{ $topup->isManualTransfer() ? 'Transfer bank manual' : ($topup->payment_gateway ?: 'Payment gateway') }}</dd>
                <dt class="text-slate-400">Referensi pembayaran</dt>
                <dd class="break-all text-slate-200">{{ $topup->gateway_ref ?: 'Belum tercatat' }}</dd>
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

    @if($topup->isPending() && $topup->isManualTransfer())
        <section class="space-y-4 rounded-xl border border-slate-800 bg-slate-900 p-5">
            <div>
                <h2 class="text-lg font-semibold text-white">Verifikasi transfer</h2>
                <p class="mt-1 text-sm text-slate-300">Cocokkan {{ $topup->amount_cents->format() }} dengan dana yang masuk di mutasi rekening bank sebelum menyetujui tiket.</p>
                <p class="mt-1 text-sm text-slate-400">Lampiran bukti transfer belum tersedia di FillBill.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <form action="{{ route('admin.finance.topups.approve', $topup) }}" method="POST" class="space-y-3 rounded-lg border border-slate-700 p-4">
                    @csrf
                    <label for="approval-notes" class="block text-sm font-medium text-slate-200">Catatan verifikasi (opsional)</label>
                    <input id="approval-notes" name="notes" value="{{ old('notes') }}" maxlength="255" placeholder="Contoh: Nominal sesuai mutasi bank"
                           class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">
                    @error('notes') <p class="text-sm text-rose-300">{{ $message }}</p> @enderror
                    <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
                        Setujui dan tambah saldo
                    </button>
                </form>
                <form action="{{ route('admin.finance.topups.reject', $topup) }}" method="POST" class="space-y-3 rounded-lg border border-slate-700 p-4">
                    @csrf
                    <label for="rejection-reason" class="block text-sm font-medium text-slate-200">Alasan penolakan</label>
                    <textarea id="rejection-reason" name="reason" rows="2" required placeholder="Contoh: Dana belum masuk rekening tujuan"
                              class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">{{ old('reason') }}</textarea>
                    @error('reason') <p class="text-sm text-rose-300">{{ $message }}</p> @enderror
                    <button type="submit" class="rounded-lg border border-rose-500/40 px-4 py-2 text-sm font-medium text-rose-300 hover:bg-rose-500/10">
                        Tolak top-up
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
            <p class="text-sm text-slate-300">{{ $decision->action === 'finance.topup_approved' ? 'Disetujui' : 'Ditolak' }} oleh {{ $decision->admin?->name ?? 'admin' }} · {{ $decision->created_at?->format('d M Y, H:i T') }}</p>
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
                <div><dt class="text-slate-400">ID mutasi</dt><dd class="mt-1 text-white">#{{ $mutation->id }} · {{ $mutation->created_at?->format('d M Y, H:i T') }}</dd></div>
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
