@php
    $usrCode = 'USR-'.str_pad((string) $user->id, 5, '0', STR_PAD_LEFT);
    $balance = $user->wallet ? $user->wallet->balance() : \App\Domain\Shared\ValueObjects\Money::zero();
    $waNumber = $user->phone ? preg_replace('/^0/', '62', preg_replace('/[^\d]/', '', $user->phone)) : '';
    $tierSelectOptions = collect($tiers ?? [])->map(fn ($t) => [
        'value' => $t->id,
        'label' => ($t->label ?? $t->name).' ('.$t->name.')',
    ])->values()->all();
@endphp

<x-admin.v2.layouts.app :title="'Detail Pengguna '.$user->name" :pageTitle="$user->name" :pageSubtitle="$usrCode.' • Terdaftar '.($user->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB')">
    <div x-data="{ showTierModal: false, showPinModal: false, showBalanceModal: false, showKycModal: false, showSuspendModal: false, adjType: 'credit', activeTab: 'mutations' }"
         class="flex flex-col gap-gutter-xl">

        {{-- Top Breadcrumb & Action Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-gutter-md">
            <div class="flex flex-wrap items-center gap-gutter-sm">
                <a href="{{ route('admin.v2.users.index') }}"
                   class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-sm transition-colors">
                    <span class="material-symbols-outlined text-title-md">arrow_back</span>
                    <span>Kembali ke Pengguna &amp; Agen</span>
                </a>
                <span class="inline-flex items-center px-gutter-md py-1 rounded-full font-label text-label-sm font-semibold {{ $user->is_active ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container' }}">
                    {{ $user->is_active ? 'Aktif' : 'Ditangguhkan' }}
                </span>
                <span class="inline-flex items-center px-gutter-md py-1 rounded-full font-label text-label-sm font-semibold {{ $user->is_verified ? 'bg-primary-container text-on-primary-container' : 'bg-surface-container text-on-surface-variant' }}">
                    {{ $user->is_verified ? 'KYC Terverifikasi' : 'Belum KYC' }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-gutter-sm">
                @if($waNumber)
                    <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener noreferrer"
                       class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-success/40 bg-success-container text-on-success-container font-label text-label-sm inline-flex items-center gap-gutter-xs hover:opacity-90 transition-opacity">
                        <span class="material-symbols-outlined text-title-md">chat</span>
                        <span>Hubungi WA</span>
                    </a>
                @endif

                <button type="button" @click="showTierModal = true"
                        class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs transition-colors">
                    <span class="material-symbols-outlined text-title-md text-primary">workspace_premium</span>
                    <span>Ubah Tier</span>
                </button>

                <button type="button" @click="showPinModal = true"
                        class="min-h-10 px-gutter-md py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface inline-flex items-center gap-gutter-xs transition-colors">
                    <span class="material-symbols-outlined text-title-md text-accent">pin</span>
                    <span>Reset PIN</span>
                </button>

                <button type="button" @click="showKycModal = true"
                        class="min-h-10 px-gutter-md py-gutter-xs rounded-md border font-label text-label-sm inline-flex items-center gap-gutter-xs transition-colors {{ $user->is_verified ? 'border-accent/50 bg-accent-container text-on-accent-container' : 'border-primary/40 bg-primary-container text-on-primary-container' }}">
                    <span class="material-symbols-outlined text-title-md">{{ $user->is_verified ? 'gpp_bad' : 'verified_user' }}</span>
                    <span>{{ $user->is_verified ? 'Cabut KYC' : 'Setujui KYC' }}</span>
                </button>

                <button type="button" @click="showSuspendModal = true"
                        class="min-h-10 px-gutter-md py-gutter-xs rounded-md border font-label text-label-sm inline-flex items-center gap-gutter-xs transition-colors {{ $user->is_active ? 'border-error/40 bg-error-container text-on-error-container' : 'border-success/40 bg-success-container text-on-success-container' }}">
                    <span class="material-symbols-outlined text-title-md">{{ $user->is_active ? 'block' : 'check_circle' }}</span>
                    <span>{{ $user->is_active ? 'Suspend Akun' : 'Aktifkan Akun' }}</span>
                </button>
            </div>
        </div>

        {{-- 3 KPI & Profile Summary Cards --}}
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-gutter-lg">
            {{-- Wallet Balance Card --}}
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col justify-between gap-gutter-md">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-sm text-on-surface-variant">Saldo Dompet Pengguna</span>
                    <span class="w-9 h-9 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center">
                        <span class="material-symbols-outlined text-title-md">account_balance_wallet</span>
                    </span>
                </div>
                <div class="font-headline text-headline-xl text-on-surface tabular-nums">{{ $balance->format() }}</div>
                <div class="pt-gutter-md border-t border-outline-variant flex items-center justify-between gap-gutter-sm">
                    <span class="font-mono text-mono-sm text-on-surface-variant">Wallet #{{ $user->wallet?->id ?? '-' }}</span>
                    <button type="button" @click="showBalanceModal = true"
                            class="min-h-9 px-gutter-md py-1 rounded-md bg-primary text-on-primary font-label text-label-sm inline-flex items-center gap-1 hover:opacity-95 transition-opacity">
                        <span class="material-symbols-outlined text-title-sm">tune</span>
                        <span>Penyesuaian Saldo</span>
                    </button>
                </div>
            </div>

            {{-- Tier Card --}}
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col justify-between gap-gutter-md">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-sm text-on-surface-variant">Level Tier &amp; Tipe Akun</span>
                    <span class="w-9 h-9 rounded-md bg-secondary-container text-on-secondary-container flex items-center justify-center">
                        <span class="material-symbols-outlined text-title-md">workspace_premium</span>
                    </span>
                </div>
                <div>
                    <div class="font-headline text-headline-lg text-on-surface">{{ $user->tier?->label ?? 'Reguler (Default)' }}</div>
                    <p class="mt-1 font-body text-label-sm text-on-surface-variant">{{ $user->tier?->description ?? 'Akun pengguna standar' }}</p>
                </div>
                <div class="pt-gutter-md border-t border-outline-variant flex items-center justify-between font-label text-label-sm">
                    <span class="text-on-surface-variant">Kode Tier</span>
                    <span class="font-mono text-mono-sm font-semibold text-on-surface uppercase">{{ $user->tier?->name ?? 'reguler' }}</span>
                </div>
            </div>

            {{-- Contact & Security Card --}}
            <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col justify-between gap-gutter-md">
                <div class="flex items-center justify-between">
                    <span class="font-label text-label-sm text-on-surface-variant">Kontak &amp; Keamanan Akun</span>
                    <span class="w-9 h-9 rounded-md bg-surface-container text-on-surface flex items-center justify-center">
                        <span class="material-symbols-outlined text-title-md">shield_person</span>
                    </span>
                </div>
                <dl class="flex flex-col gap-gutter-xs font-label text-label-sm">
                    <div class="flex items-center justify-between gap-gutter-sm">
                        <dt class="text-on-surface-variant">No. HP</dt>
                        <dd class="font-mono text-mono-sm text-on-surface tabular-nums">{{ $user->phone ?: '-' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-gutter-sm">
                        <dt class="text-on-surface-variant">Email</dt>
                        <dd class="text-on-surface truncate">{{ $user->email ?: '-' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-gutter-sm">
                        <dt class="text-on-surface-variant">PIN Transaksi</dt>
                        <dd class="font-semibold {{ $user->hasPin() ? 'text-success' : 'text-accent' }}">{{ $user->hasPin() ? 'Sudah Diatur' : 'Belum Diatur' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-gutter-sm">
                        <dt class="text-on-surface-variant">Notifikasi Push (FCM)</dt>
                        <dd class="{{ $user->fcm_token ? 'text-success font-medium' : 'text-on-surface-variant' }}">{{ $user->fcm_token ? 'Tersambung' : 'Tidak Aktif' }}</dd>
                    </div>
                </dl>
            </div>
        </section>

        {{-- Tabbed Activity: Mutasi Dompet & Riwayat Transaksi --}}
        <section class="bg-surface-card border border-outline-variant rounded-lg overflow-hidden">
            <div class="px-gutter-xl py-gutter-md border-b border-outline-variant flex flex-wrap items-center gap-gutter-sm">
                <button type="button" @click="activeTab = 'mutations'"
                        :class="activeTab === 'mutations' ? 'bg-primary-container text-on-primary-container font-semibold' : 'text-on-surface-variant hover:bg-surface-container'"
                        class="min-h-9 px-gutter-md py-1 rounded-md font-label text-label-sm transition-colors">
                    Mutasi Dompet Terakhir ({{ $user->wallet?->mutations?->count() ?? 0 }})
                </button>
                <button type="button" @click="activeTab = 'transactions'"
                        :class="activeTab === 'transactions' ? 'bg-primary-container text-on-primary-container font-semibold' : 'text-on-surface-variant hover:bg-surface-container'"
                        class="min-h-9 px-gutter-md py-1 rounded-md font-label text-label-sm transition-colors">
                    Riwayat Transaksi Terakhir ({{ $user->transactions?->count() ?? 0 }})
                </button>
            </div>

            {{-- Mutations Table --}}
            <div x-show="activeTab === 'mutations'" class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[780px]">
                    <thead>
                        <tr class="bg-surface border-b border-outline-variant">
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Waktu</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Keterangan &amp; Ref</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Nominal</th>
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Saldo Akhir</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse($user->wallet?->mutations ?? [] as $mut)
                            @php
                                $amtCents = $mut->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mut->amount_cents->toCents() : (int) $mut->amount_cents;
                                $afterCents = $mut->balance_after_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mut->balance_after_cents->toCents() : (int) $mut->balance_after_cents;
                                $isCr = $mut->type === 'credit';
                            @endphp
                            <tr class="hover:bg-surface">
                                <td class="px-gutter-xl py-gutter-md font-mono text-mono-sm text-on-surface-variant whitespace-nowrap">
                                    {{ $mut->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB
                                </td>
                                <td class="px-gutter-lg py-gutter-md">
                                    <div class="font-label text-label-md text-on-surface">{{ $mut->note ?: strtoupper((string) $mut->reference_type) }}</div>
                                    <div class="font-mono text-mono-sm text-on-surface-variant">{{ strtoupper((string) $mut->reference_type) }}{{ $mut->reference_id ? ' #'.$mut->reference_id : '' }}</div>
                                </td>
                                <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md font-semibold tabular-nums whitespace-nowrap {{ $isCr ? 'text-success' : 'text-error' }}">
                                    {{ $isCr ? '+' : '-' }}Rp {{ number_format((int) round($amtCents / 100), 0, ',', '.') }}
                                </td>
                                <td class="px-gutter-xl py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">
                                    Rp {{ number_format((int) round($afterCents / 100), 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-gutter-xl py-10 text-center font-label text-label-md text-on-surface-variant">Belum ada mutasi dompet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Transactions Table --}}
            <div x-show="activeTab === 'transactions'" x-cloak class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[780px]">
                    <thead>
                        <tr class="bg-surface border-b border-outline-variant">
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant">Ref &amp; Waktu</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant">Produk &amp; Tujuan</th>
                            <th class="px-gutter-lg py-gutter-md font-label text-label-sm text-on-surface-variant text-right">Harga Jual</th>
                            <th class="px-gutter-xl py-gutter-md font-label text-label-sm text-on-surface-variant text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse($user->transactions ?? [] as $trx)
                            @php
                                $sellCents = $trx->sell_price_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $trx->sell_price_cents->toCents() : (int) $trx->sell_price_cents;
                                $stClass = match($trx->status) {
                                    'success' => 'bg-success-container text-on-success-container',
                                    'pending', 'processing' => 'bg-accent-container text-on-accent-container',
                                    default => 'bg-error-container text-on-error-container',
                                };
                            @endphp
                            <tr class="hover:bg-surface">
                                <td class="px-gutter-xl py-gutter-md whitespace-nowrap">
                                    <a href="{{ route('admin.v2.transactions.show', $trx) }}" class="font-mono text-mono-sm font-semibold text-primary hover:underline">
                                        {{ $trx->reference_no ?? '#'.$trx->id }}
                                    </a>
                                    <div class="font-mono text-mono-sm text-on-surface-variant">{{ $trx->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</div>
                                </td>
                                <td class="px-gutter-lg py-gutter-md">
                                    <div class="font-label text-label-md text-on-surface">{{ $trx->product?->name ?? '-' }}</div>
                                    <div class="font-mono text-mono-sm text-on-surface-variant">{{ $trx->customer_number }}</div>
                                </td>
                                <td class="px-gutter-lg py-gutter-md text-right font-mono text-mono-md text-on-surface tabular-nums whitespace-nowrap">
                                    Rp {{ number_format((int) round($sellCents / 100), 0, ',', '.') }}
                                </td>
                                <td class="px-gutter-xl py-gutter-md text-center whitespace-nowrap">
                                    <span class="inline-flex items-center px-gutter-sm py-0.5 rounded-full font-label text-label-sm uppercase {{ $stClass }}">
                                        {{ $trx->status }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-gutter-xl py-10 text-center font-label text-label-md text-on-surface-variant">Belum ada riwayat transaksi.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Modal: Ubah Tier --}}
        <div x-show="showTierModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showTierModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <h3 class="font-headline text-headline-md text-on-surface">Ubah Tier Pengguna</h3>
                <form method="POST" action="{{ route('admin.v2.users.tier.update', $user) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <x-admin.v2.select
                        id="modal-user-tier"
                        name="user_tier_id"
                        label="Pilih Tier Baru"
                        placeholder="Pilih Tier..."
                        :value="(string) $user->user_tier_id"
                        :options="$tierSelectOptions"
                        :searchable="false"
                        :includeBlank="false" />
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showTierModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Simpan Tier</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: Reset PIN --}}
        <div x-show="showPinModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showPinModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <h3 class="font-headline text-headline-md text-on-surface">Reset PIN Transaksi</h3>
                <p class="font-body text-label-md text-on-surface-variant">Pengguna akan diminta membuat PIN baru pada aplikasi setelah PIN direset.</p>
                <form method="POST" action="{{ route('admin.v2.users.reset_pin', $user) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div>
                        <label for="pin-reason" class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan (Opsional)</label>
                        <input id="pin-reason" type="text" name="reason" placeholder="Contoh: Permintaan pengguna lupa PIN..."
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showPinModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Reset PIN</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: Penyesuaian Saldo --}}
        <div x-show="showBalanceModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showBalanceModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <h3 class="font-headline text-headline-md text-on-surface">Penyesuaian Saldo Dompet</h3>
                <form method="POST" action="{{ route('admin.v2.users.adjust_balance', $user) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div class="grid grid-cols-2 gap-gutter-sm">
                        <label class="p-gutter-sm rounded-md border cursor-pointer text-center font-label text-label-sm"
                               :class="adjType === 'credit' ? 'border-success bg-success-container text-on-success-container font-semibold' : 'border-outline-variant bg-surface text-on-surface-variant'">
                            <input type="radio" name="type" value="credit" x-model="adjType" class="sr-only">
                            <span>+ Tambah (Credit)</span>
                        </label>
                        <label class="p-gutter-sm rounded-md border cursor-pointer text-center font-label text-label-sm"
                               :class="adjType === 'debit' ? 'border-error bg-error-container text-on-error-container font-semibold' : 'border-outline-variant bg-surface text-on-surface-variant'">
                            <input type="radio" name="type" value="debit" x-model="adjType" class="sr-only">
                            <span>- Potong (Debit)</span>
                        </label>
                    </div>
                    <div>
                        <label for="bal-amount" class="block font-label text-label-sm text-on-surface-variant mb-1">Nominal (Rp) *</label>
                        <input id="bal-amount" type="number" name="amount" min="1" step="1" required placeholder="Contoh: 50000"
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-mono text-mono-md text-on-surface">
                    </div>
                    <div>
                        <label for="bal-note" class="block font-label text-label-sm text-on-surface-variant mb-1">Catatan Audit *</label>
                        <input id="bal-note" type="text" name="note" required placeholder="Alasan penyesuaian saldo..."
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showBalanceModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Proses Saldo</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: Konfirmasi KYC --}}
        <div x-show="showKycModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showKycModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <div class="flex items-start gap-gutter-md">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 {{ $user->is_verified ? 'bg-accent-container text-on-accent-container' : 'bg-primary-container text-on-primary-container' }}">
                        <span class="material-symbols-outlined text-title-lg">{{ $user->is_verified ? 'gpp_bad' : 'verified_user' }}</span>
                    </div>
                    <div>
                        <h3 class="font-headline text-headline-md text-on-surface">{{ $user->is_verified ? 'Cabut Verifikasi KYC?' : 'Setujui Verifikasi KYC?' }}</h3>
                        <p class="mt-1 font-body text-label-md text-on-surface-variant">
                            {{ $user->is_verified
                                ? "Status KYC akun {$user->name} akan dicabut dan kembali ke Belum KYC."
                                : "Akun {$user->name} akan ditandai sebagai KYC Terverifikasi." }}
                        </p>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.v2.users.toggle_kyc', $user) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div>
                        <label for="kyc-reason" class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan / Catatan Audit (Opsional)</label>
                        <input id="kyc-reason" type="text" name="reason" placeholder="Contoh: Dokumen KTP sesuai / perlu verifikasi ulang..."
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showKycModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm hover:bg-surface-container">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md font-label text-label-sm {{ $user->is_verified ? 'bg-error text-on-error' : 'bg-primary text-on-primary' }}">
                            {{ $user->is_verified ? 'Ya, Cabut KYC' : 'Ya, Setujui KYC' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: Konfirmasi Suspend / Aktifkan Akun --}}
        <div x-show="showSuspendModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showSuspendModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <div class="flex items-start gap-gutter-md">
                    <div class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 {{ $user->is_active ? 'bg-error-container text-on-error-container' : 'bg-success-container text-on-success-container' }}">
                        <span class="material-symbols-outlined text-title-lg">{{ $user->is_active ? 'block' : 'check_circle' }}</span>
                    </div>
                    <div>
                        <h3 class="font-headline text-headline-md text-on-surface">{{ $user->is_active ? 'Suspend Akun Pengguna?' : 'Aktifkan Kembali Akun?' }}</h3>
                        <p class="mt-1 font-body text-label-md text-on-surface-variant">
                            {{ $user->is_active
                                ? "Akun {$user->name} akan ditangguhkan dan tidak dapat melakukan transaksi hingga diaktifkan kembali."
                                : "Akun {$user->name} akan diaktifkan kembali dan dapat bertransaksi normal." }}
                        </p>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.v2.users.toggle', $user) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div>
                        <label for="suspend-reason" class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan / Catatan Audit (Opsional)</label>
                        <input id="suspend-reason" type="text" name="reason" placeholder="Contoh: Aktivitas mencurigakan / verifikasi selesai..."
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showSuspendModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm hover:bg-surface-container">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md font-label text-label-sm {{ $user->is_active ? 'bg-error text-on-error' : 'bg-primary text-on-primary' }}">
                            {{ $user->is_active ? 'Ya, Suspend Akun' : 'Ya, Aktifkan Akun' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
