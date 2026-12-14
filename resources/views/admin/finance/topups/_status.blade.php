@php
    [$label, $tone] = match ($topup->displayStatus(now())) {
        'pending' => [$topup->requiresReconciliation() ? 'Dalam rekonsiliasi' : ($topup->isManualTransfer() ? 'Menunggu verifikasi' : 'Menunggu pembayaran'), 'bg-amber-500/10 text-amber-300'],
        'paid' => ['Dibayar', 'bg-emerald-500/10 text-emerald-300'],
        'failed' => [$topup->isManualTransfer() ? 'Ditolak' : 'Gagal', 'bg-rose-500/10 text-rose-300'],
        'expired' => ['Kedaluwarsa', 'bg-slate-800 text-slate-300'],
        default => [$topup->displayStatus(now()), 'bg-slate-800 text-slate-300'],
    };
@endphp
<span class="inline-block rounded-md px-2 py-1 text-sm font-medium {{ $tone }}">{{ $label }}</span>
