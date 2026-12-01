@extends('admin.layouts.app')

@section('title', 'Top-Up Saldo')

@section('content')
<div class="space-y-6">
    <header>
        <h1 class="text-3xl font-semibold tracking-tight text-white">Top-Up Saldo</h1>
        <p class="mt-1 text-base text-slate-400">Buka tiket untuk memeriksa pembayaran dan melihat mutasi saldo.</p>
    </header>

    <dl class="grid gap-3 sm:grid-cols-3">
        @foreach([
            'Tiket menunggu pembayaran atau verifikasi' => number_format($metrics['pending_count'], 0, ',', '.'),
            'Total nominal menunggu' => \App\Domain\Shared\ValueObjects\Money::fromCents($metrics['pending_amount_cents'])->format(),
            'Disetujui admin hari ini' => \App\Domain\Shared\ValueObjects\Money::fromCents($metrics['today_approved_amount_cents'])->format(),
        ] as $label => $value)
            <div class="rounded-xl border border-slate-800 bg-slate-900 p-4">
                <dt class="text-sm text-slate-300">{{ $label }}</dt>
                <dd class="mt-2 text-2xl font-semibold tabular-nums text-white">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <form method="GET" action="{{ route('admin.finance.topups.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-800 bg-slate-900 p-4">
        <div class="min-w-48 flex-1">
            <label for="topup-search" class="mb-1 block text-sm font-medium text-slate-300">Cari tiket</label>
            <input id="topup-search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="ID tiket, nama, nomor HP, atau referensi"
                   class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus-visible:outline-indigo-400">
        </div>
        <div>
            <label for="topup-status" class="mb-1 block text-sm font-medium text-slate-300">Status</label>
            <select id="topup-status" name="status" class="rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white focus-visible:outline-indigo-400">
                @foreach(['' => 'Semua status', 'pending' => 'Menunggu', 'paid' => 'Dibayar', 'failed' => 'Gagal atau ditolak', 'expired' => 'Kedaluwarsa'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">Terapkan</button>
        <a href="{{ route('admin.finance.topups.index') }}" class="px-2 py-2 text-sm text-slate-300 hover:text-white">Reset</a>
    </form>

    <section class="overflow-hidden rounded-xl border border-slate-800 bg-slate-900" aria-label="Daftar tiket top-up">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-800/70 text-slate-300">
                    <tr>
                        <th scope="col" class="px-4 py-3">Tiket</th>
                        <th scope="col" class="px-4 py-3">Pengguna</th>
                        <th scope="col" class="px-4 py-3">Metode</th>
                        <th scope="col" class="px-4 py-3 text-right">Nominal</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800">
                    @forelse($topups as $topup)
                        <tr class="text-slate-200 hover:bg-slate-800/40">
                            <td class="whitespace-nowrap px-4 py-3">
                                <div class="font-semibold text-white">#{{ $topup->id }}</div>
                                <div class="text-xs text-slate-400">{{ $topup->created_at?->format('d M Y, H:i') }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div>{{ $topup->user?->name ?? 'Pengguna tidak tersedia' }}</div>
                                <div class="text-xs text-slate-400">{{ $topup->user?->phone }}</div>
                            </td>
                            <td class="px-4 py-3">
                                {{ $topup->isManualTransfer() ? 'Transfer bank manual' : ($topup->payment_gateway ?: 'Payment gateway') }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-white">{{ $topup->amount_cents->format() }}</td>
                            <td class="px-4 py-3">
                                @include('admin.finance.topups._status')
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('admin.finance.topups.show', $topup) }}" class="font-medium text-indigo-300 hover:underline">
                                    {{ $topup->isPending() && $topup->isManualTransfer() ? 'Tinjau tiket' : 'Lihat detail' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Tidak ada tiket yang cocok dengan filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($topups->hasPages())
            <div class="border-t border-slate-800 px-4 py-3">{{ $topups->links() }}</div>
        @endif
    </section>
</div>
@endsection
