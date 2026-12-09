@php
    $userOptions = collect($users ?? [])->map(function ($u) {
        $bal = $u->wallet ? $u->wallet->balance()->format() : 'Rp 0';
        return [
            'value' => $u->id,
            'label' => $u->name.' ('.($u->phone ?: $u->email).') • Saldo: '.$bal,
        ];
    })->values()->all();

    $userBalancesMap = collect($users ?? [])->mapWithKeys(function ($u) {
        $cents = $u->wallet ? ($u->wallet->balance_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $u->wallet->balance_cents->toCents() : (int) $u->wallet->balance_cents) : 0;
        return [(string) $u->id => (int) round($cents / 100)];
    })->all();
@endphp

<x-admin.v2.layouts.app title="Penyesuaian Saldo" pageTitle="Keuangan — Penyesuaian Saldo & Koreksi Manual" pageSubtitle="Koreksi saldo akun melalui WalletService dengan otorisasi password admin dan jejak audit permanen.">
    @include('admin.v2.finance.components._subnav')

    {{-- Kebijakan Finansial & Audit Banner (Stitch Penyesuaian Saldo) --}}
    <section class="rounded-lg border border-accent/30 bg-accent-container p-gutter-lg flex items-start gap-gutter-md">
        <span class="material-symbols-outlined text-title-lg text-on-accent-container shrink-0 mt-0.5">gavel</span>
        <div class="flex flex-col gap-gutter-xs font-body text-label-md text-on-accent-container">
            <span class="font-headline text-label-lg font-semibold uppercase tracking-wide">Perhatian Kebijakan Finansial &amp; Tata Kelola Audit</span>
            <p>Penyesuaian saldo manual akan langsung mendebet atau mengkredit akun terkait melalui <code>WalletService</code>, menghasilkan entri jurnal <em>append-only</em> di buku besar tanpa kemungkinan penghapusan rekam jejak, serta mewajibkan konfirmasi password admin.</p>
        </div>
    </section>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter-xl items-start">
        {{-- Left 7 Cols: Formulir Pengajuan Penyesuaian Saldo --}}
        <form action="{{ route('admin.v2.finance.adjustments.store') }}" method="POST"
              x-data="{
                  type: '{{ old('type', 'credit') }}',
                  selectedUserId: '{{ old('user_id', $selectedUser?->id ?? '') }}',
                  amount: '{{ old('amount', '') }}',
                  balances: @js($userBalancesMap),
                  get currentBalance() {
                      return Number(this.balances[String(this.selectedUserId)] ?? 0);
                  },
                  get numericAmount() {
                      const n = Number(this.amount || 0);
                      return isNaN(n) || n < 0 ? 0 : n;
                  },
                  get projectedBalance() {
                      return this.type === 'credit'
                          ? this.currentBalance + this.numericAmount
                          : this.currentBalance - this.numericAmount;
                  },
                  formatRp(val) {
                      return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
                  }
              }"
              @v2-select-change="if ($event.detail.name === 'user_id') selectedUserId = $event.detail.value"
              class="lg:col-span-7 bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            @csrf

            <div class="flex items-start justify-between gap-gutter-md border-b border-outline-variant pb-gutter-md">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">Formulir Pengajuan Penyesuaian Saldo</h2>
                    <p class="mt-0.5 font-label text-label-sm text-on-surface-variant">Pilih akun tujuan, arah koreksi, nominal, dan alasan audit.</p>
                </div>
                <span class="px-gutter-sm py-gutter-xs rounded-md bg-surface font-mono text-mono-sm text-on-surface-variant">WALLET-ADJ</span>
            </div>

            {{-- 1. Select User --}}
            <div>
                <x-admin.v2.select
                    id="adj-user"
                    name="user_id"
                    label="Pilih Pengguna atau Mitra B2B *"
                    placeholder="-- Cari nama / nomor HP / email --"
                    :value="old('user_id', $selectedUser?->id ?? '')"
                    :options="$userOptions"
                    :searchable="true" />
                @error('user_id') <p class="mt-1 font-label text-label-sm text-error">{{ $message }}</p> @enderror
            </div>

            {{-- 2. Adjustment Type --}}
            <div class="flex flex-col gap-gutter-xs">
                <span class="font-label text-label-sm text-on-surface-variant">Arah Penyesuaian Saldo *</span>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-gutter-md">
                    <label class="p-gutter-md rounded-lg border cursor-pointer flex items-start gap-gutter-md transition-colors"
                           :class="type === 'credit' ? 'border-success bg-success-container text-on-success-container' : 'border-outline-variant bg-surface text-on-surface-variant hover:bg-surface-container'">
                        <input type="radio" name="type" value="credit" x-model="type" class="sr-only">
                        <span class="material-symbols-outlined text-title-lg mt-0.5" :class="type === 'credit' ? 'text-success' : 'text-on-surface-variant'">add_circle</span>
                        <div class="flex flex-col">
                            <span class="font-label text-label-md font-semibold text-on-surface">Penambahan Saldo (+ CR)</span>
                            <span class="font-label text-label-sm text-on-surface-variant">Kompensasi selisih / top-up manual</span>
                        </div>
                    </label>

                    <label class="p-gutter-md rounded-lg border cursor-pointer flex items-start gap-gutter-md transition-colors"
                           :class="type === 'debit' ? 'border-error bg-error-container text-on-error-container' : 'border-outline-variant bg-surface text-on-surface-variant hover:bg-surface-container'">
                        <input type="radio" name="type" value="debit" x-model="type" class="sr-only">
                        <span class="material-symbols-outlined text-title-lg mt-0.5" :class="type === 'debit' ? 'text-error' : 'text-on-surface-variant'">remove_circle</span>
                        <div class="flex flex-col">
                            <span class="font-label text-label-md font-semibold text-on-surface">Pengurangan Saldo (- DB)</span>
                            <span class="font-label text-label-sm text-on-surface-variant">Koreksi kelebihan / penarikan dana</span>
                        </div>
                    </label>
                </div>
                @error('type') <p class="mt-1 font-label text-label-sm text-error">{{ $message }}</p> @enderror
            </div>

            {{-- 3. Amount + Live Estimasi Pasca Koreksi --}}
            <div class="flex flex-col gap-gutter-sm">
                <label for="adj-amount" class="font-label text-label-sm text-on-surface-variant">Nominal Penyesuaian (Rp) *</label>
                <div class="relative">
                    <span class="absolute left-gutter-md top-1/2 -translate-y-1/2 font-label text-label-md text-on-surface-variant">Rp</span>
                    <input id="adj-amount" type="number" name="amount" x-model="amount" min="1" step="1" required placeholder="Contoh: 250000"
                           class="w-full min-h-10 pl-10 pr-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-mono text-mono-md text-on-surface tabular-nums focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                </div>
                @error('amount') <p class="font-label text-label-sm text-error">{{ $message }}</p> @enderror

                <div x-show="selectedUserId" x-cloak class="rounded-md border border-outline-variant bg-surface p-gutter-md grid grid-cols-3 gap-gutter-md font-label text-label-sm">
                    <div>
                        <span class="text-on-surface-variant block">Saldo Saat Ini</span>
                        <span class="font-mono text-mono-md font-semibold text-on-surface tabular-nums" x-text="formatRp(currentBalance)"></span>
                    </div>
                    <div>
                        <span class="text-on-surface-variant block">Koreksi</span>
                        <span class="font-mono text-mono-md font-semibold tabular-nums"
                              :class="type === 'credit' ? 'text-success' : 'text-error'"
                              x-text="(type === 'credit' ? '+' : '-') + formatRp(numericAmount)"></span>
                    </div>
                    <div>
                        <span class="text-on-surface-variant block">Estimasi Saldo Akhir</span>
                        <span class="font-mono text-mono-md font-semibold tabular-nums"
                              :class="projectedBalance < 0 ? 'text-error' : 'text-primary'"
                              x-text="formatRp(projectedBalance)"></span>
                    </div>
                </div>
            </div>

            {{-- 4. Reason --}}
            <div class="flex flex-col gap-gutter-xs">
                <label for="adj-reason" class="font-label text-label-sm text-on-surface-variant">Alasan Audit Lengkap (Min. 15 Karakter) *</label>
                <textarea id="adj-reason" name="reason" rows="3" required minlength="15" placeholder="Jelaskan dasar penyesuaian saldo (contoh: Koreksi selisih transaksi gagal #12345 berdasarkan tiket CS-992)"
                          class="w-full px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-body text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">{{ old('reason') }}</textarea>
                @error('reason') <p class="mt-1 font-label text-label-sm text-error">{{ $message }}</p> @enderror
            </div>

            <div class="pt-gutter-md border-t border-outline-variant flex items-center justify-end gap-gutter-sm">
                <a href="{{ route('admin.v2.finance.ledger.index') }}"
                   class="min-h-10 px-gutter-lg py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface-variant inline-flex items-center">
                    Batal
                </a>
                <button type="submit"
                        class="min-h-10 px-gutter-xl py-gutter-xs rounded-md bg-primary text-on-primary hover:opacity-95 font-label text-label-sm inline-flex items-center gap-gutter-sm transition-opacity">
                    <span class="material-symbols-outlined text-title-md">lock</span>
                    <span>Konfirmasi &amp; Eksekusi Penyesuaian</span>
                </button>
            </div>
        </form>

        {{-- Right 5 Cols: Statistik Hari Ini & Riwayat Penyesuaian Terkini (Stitch Penyesuaian Saldo) --}}
        <aside class="lg:col-span-5 flex flex-col gap-gutter-lg">
            <section class="grid grid-cols-3 gap-gutter-md">
                <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-md flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-sm text-on-surface-variant">Mutasi Hari Ini</span>
                    <span class="font-headline text-headline-md text-on-surface tabular-nums">{{ number_format($todayStats['count'] ?? 0, 0, ',', '.') }}</span>
                </div>
                <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-md flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-sm text-on-surface-variant">Kredit Hari Ini</span>
                    <span class="font-headline text-label-lg text-success tabular-nums">+Rp {{ number_format((int) round(($todayStats['credit_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
                </div>
                <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-md flex flex-col gap-gutter-xs">
                    <span class="font-label text-label-sm text-on-surface-variant">Debet Hari Ini</span>
                    <span class="font-headline text-label-lg text-error tabular-nums">-Rp {{ number_format((int) round(($todayStats['debit_cents'] ?? 0) / 100), 0, ',', '.') }}</span>
                </div>
            </section>

            <section class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md">
                <div class="flex items-center justify-between gap-gutter-sm">
                    <h2 class="font-headline text-headline-md text-on-surface">Riwayat Penyesuaian Terkini</h2>
                    <a href="{{ route('admin.v2.finance.ledger.index', ['reference_type' => 'adjustment']) }}" class="font-label text-label-sm text-primary hover:underline">Lihat Ledger &rarr;</a>
                </div>

                <div class="divide-y divide-outline-variant">
                    @forelse($recentAdjustments ?? [] as $adj)
                        @php
                            $adjCents = $adj->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money
                                ? $adj->amount_cents->toCents()
                                : (int) $adj->amount_cents;
                            $isCr = $adj->type === 'credit';
                        @endphp
                        <div class="py-gutter-sm flex items-start justify-between gap-gutter-md">
                            <div class="min-w-0">
                                <div class="font-label text-label-md text-on-surface font-medium truncate">{{ $adj->user?->name ?? '-' }}</div>
                                <div class="font-body text-label-sm text-on-surface-variant truncate" title="{{ $adj->note }}">{{ $adj->note ?: 'Penyesuaian manual' }}</div>
                                <div class="font-mono text-mono-sm text-on-surface-variant">{{ $adj->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB</div>
                            </div>
                            <span class="font-mono text-mono-md font-semibold tabular-nums shrink-0 {{ $isCr ? 'text-success' : 'text-error' }}">
                                {{ $isCr ? '+' : '-' }}Rp {{ number_format((int) round($adjCents / 100), 0, ',', '.') }}
                            </span>
                        </div>
                    @empty
                        <p class="py-gutter-lg text-center font-label text-label-sm text-on-surface-variant">
                            Belum ada riwayat penyesuaian saldo manual.
                        </p>
                    @endforelse
                </div>
            </section>
        </aside>
    </div>
</x-admin.v2.layouts.app>
