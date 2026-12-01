@php
    [$label, $tone] = match ($topup->status) {
        'pending' => [$topup->isManualTransfer() ? 'Menunggu verifikasi' : 'Menunggu pembayaran', 'bg-amber-500/10 text-amber-300'],
        'paid' => ['Dibayar', 'bg-emerald-500/10 text-emerald-300'],
        'failed' => [$topup->isManualTransfer() ? 'Ditolak' : 'Gagal', 'bg-rose-500/10 text-rose-300'],
        'expired' => ['Kedaluwarsa', 'bg-slate-800 text-slate-300'],
        default => [$topup->status, 'bg-slate-800 text-slate-300'],
    };
@endphp
<span class="inline-block rounded-md px-2 py-1 text-sm font-medium {{ $tone }}">{{ $label }}</span>
