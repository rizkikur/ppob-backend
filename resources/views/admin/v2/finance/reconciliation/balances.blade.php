@use('App\Domain\Shared\ValueObjects\Money')
@use('Illuminate\Support\Carbon')

<x-admin.v2.layouts.app title="Saldo Supplier" pageTitle="Keuangan — Rekonsiliasi Provider" pageSubtitle="Pantau saldo deposit yang dikembalikan oleh supplier.">
    @include('admin.v2.finance.components._subnav')
    @include('admin.v2.finance.reconciliation._tabs')

    <section class="overflow-hidden rounded-lg border border-outline-variant bg-surface-card">
        <div class="border-b border-outline-variant p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Saldo Deposit Supplier</h2>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Hasil pemeriksaan berlaku selama lima menit. Ambang saldo berasal dari konfigurasi supplier.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[700px] text-left">
                <thead class="bg-surface-container text-on-surface-variant">
                    <tr>
                        <th scope="col" class="p-gutter-md">Supplier</th>
                        <th scope="col" class="p-gutter-md">Saldo Upstream</th>
                        <th scope="col" class="p-gutter-md">Ambang Saldo</th>
                        <th scope="col" class="p-gutter-md">Terakhir Dicek</th>
                        <th scope="col" class="p-gutter-md text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @forelse($providers as $provider)
                        @php
                            $balance = $provider->supports_balance_api ? ($balances['provider:v2:'.$provider->id.':balance'] ?? null) : null;
                            $threshold = $provider->balance_alert_threshold_cents;
                            $belowThreshold = $balance !== null && $threshold > 0 && $balance['balance_cents'] < $threshold;
                        @endphp
                        <tr class="text-on-surface">
                            <td class="p-gutter-md">
                                <a href="{{ route('admin.v2.providers.show', $provider) }}" class="font-semibold text-primary">{{ $provider->name }}</a>
                                <p class="font-mono text-mono-sm text-on-surface-variant">{{ $provider->code }} · {{ $provider->is_active ? 'Aktif' : 'Nonaktif' }}</p>
                            </td>
                            <td class="p-gutter-md">
                                @if($balance !== null)
                                    <span class="font-mono {{ $belowThreshold ? 'text-error' : '' }}">{{ Money::fromCents($balance['balance_cents'])->format() }}</span>
                                    @if($belowThreshold)
                                        <p class="text-label-sm text-error">Di bawah ambang</p>
                                    @endif
                                @else
                                    <span class="text-on-surface-variant">{{ $provider->supports_balance_api ? 'Belum tersedia' : 'API saldo tidak diaktifkan' }}</span>
                                @endif
                            </td>
                            <td class="p-gutter-md font-mono">{{ $threshold > 0 ? Money::fromCents($threshold)->format() : '—' }}</td>
                            <td class="p-gutter-md font-mono whitespace-nowrap">{{ $balance ? Carbon::parse($balance['checked_at'])->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : '—' }}</td>
                            <td class="p-gutter-md text-right">
                                @if($provider->supports_balance_api)
                                    <form method="POST" action="{{ route('admin.v2.finance.reconciliation.balances.check', $provider) }}">
                                        @csrf
                                        <button type="submit" class="min-h-10 rounded-md border border-outline px-gutter-md text-label-sm font-semibold hover:bg-surface-container">Periksa saldo</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-gutter-lg text-center text-on-surface-variant">Belum ada supplier.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-admin.v2.layouts.app>
