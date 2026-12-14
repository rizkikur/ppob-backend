<div class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden transition-opacity duration-150"
     :class="isFetching ? 'opacity-60 pointer-events-none' : 'opacity-100'">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse min-w-[980px]">
            <thead>
                <tr class="bg-surface border-b border-outline-variant">
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">ID Pengguna</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Nama Lengkap</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">No. HP</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Tipe Akun</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">KYC</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Saldo Dompet</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Transaksi (Bln)</th>
                    <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                    <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @forelse($users as $user)
                    @php
                        $walletBalance = $user->wallet?->balance_cents;
                        $balanceFormatted = $walletBalance instanceof \App\Domain\Shared\ValueObjects\Money
                            ? $walletBalance->format()
                            : 'Rp '.number_format((int) round(((int) ($walletBalance ?? 0)) / 100), 0, ',', '.');
                        $tierLabel = $user->tier?->label ?? $user->tier?->name ?? 'Reguler';
                    @endphp
                    <tr class="hover:bg-surface transition-colors duration-100">
                        <td class="px-gutter-xl py-gutter-md whitespace-nowrap">
                            <a href="{{ route('admin.v2.users.show', $user) }}"
                               class="font-mono text-mono-sm font-semibold text-primary hover:underline">
                                USR-{{ str_pad((string) $user->id, 5, '0', STR_PAD_LEFT) }}
                            </a>
                        </td>
                        <td class="px-gutter-lg py-gutter-md">
                            <div class="font-label text-label-md text-on-surface font-semibold">{{ $user->name }}</div>
                            <div class="font-label text-label-sm text-on-surface-variant">Bergabung {{ $user->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y') ?? '-' }}</div>
                        </td>
                        <td class="px-gutter-lg py-gutter-md font-mono text-mono-sm text-on-surface tabular-nums whitespace-nowrap">
                            {{ $user->phone ?: '-' }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md whitespace-nowrap">
                            <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-surface-container text-on-surface font-label text-label-sm font-medium">
                                {{ $tierLabel }}
                            </span>
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center whitespace-nowrap">
                            @if($user->is_verified)
                                <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-success-container text-on-success-container font-label text-label-sm font-medium">Terverifikasi</span>
                            @else
                                <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-surface-container text-on-surface-variant font-label text-label-sm font-medium">Belum KYC</span>
                            @endif
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md font-semibold text-on-surface tabular-nums whitespace-nowrap">
                            {{ $balanceFormatted }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">
                            {{ number_format($user->transactions_this_month_count ?? 0, 0, ',', '.') }}
                        </td>
                        <td class="px-gutter-lg py-gutter-md text-center whitespace-nowrap">
                            <span class="inline-flex items-center px-gutter-sm py-gutter-xs rounded-full font-label text-label-sm font-medium {{ $user->is_active ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container' }}">
                                {{ $user->is_active ? 'Aktif' : 'Ditangguhkan' }}
                            </span>
                        </td>
                        <td class="px-gutter-xl py-gutter-md text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-gutter-xs">
                                <a href="{{ route('admin.v2.users.show', $user) }}"
                                   class="inline-flex items-center px-gutter-md py-1 rounded-md border border-outline-variant bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface transition-colors">
                                    Detail
                                </a>
                                @if(! $user->is_active)
                                    <form method="POST" action="{{ route('admin.v2.users.toggle', $user) }}" class="inline">
                                        @csrf
                                        <button type="submit"
                                                class="inline-flex items-center px-gutter-md py-1 rounded-md border border-success/50 bg-surface-card hover:bg-success-container font-label text-label-sm text-success transition-colors">
                                            Aktifkan
                                        </button>
                                    </form>
                                @elseif(! $user->is_verified)
                                    <a href="{{ route('admin.v2.users.show', $user) }}"
                                       class="inline-flex items-center px-gutter-md py-1 rounded-md border border-accent/50 bg-surface-card hover:bg-accent-container font-label text-label-sm text-on-accent-container transition-colors">
                                        Tinjau KYC
                                    </a>
                                @else
                                    <a href="{{ route('admin.v2.finance.adjustments.create', ['user_id' => $user->id]) }}" data-no-seamless
                                       class="inline-flex items-center px-gutter-md py-1 rounded-md border border-primary/40 bg-surface-card hover:bg-primary-container font-label text-label-sm text-primary transition-colors">
                                        Saldo
                                    </a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-gutter-xl py-12 text-center font-label text-label-md text-on-surface-variant">
                            Tidak ada pengguna yang cocok dengan filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($users->hasPages())
        <div class="px-gutter-xl py-gutter-md border-t border-outline-variant bg-surface" data-pagination-links>
            {{ $users->links() }}
        </div>
    @endif
</div>
