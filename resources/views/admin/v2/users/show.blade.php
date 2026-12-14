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
    <div x-data="{ showTierModal: false, showPinModal: false, showPhoneModal: {{ $errors->has('phone') || $errors->has('reason') ? 'true' : 'false' }}, showBalanceModal: false, showKycModal: false, showSuspendModal: false, adjType: 'credit', activeTab: 'mutations' }"
         class="flex flex-col gap-gutter-xl">
        @if(session('newly_generated_secret'))
            <section class="rounded-lg border border-primary/40 bg-primary-container p-gutter-lg" role="status">
                <h2 class="font-headline text-title-md text-on-surface">Kredensial baru untuk {{ session('newly_generated_name') }}</h2>
                <p class="mt-1 font-label text-label-sm text-on-surface-variant">Secret ini hanya ditampilkan sekali. Salin dan simpan dengan aman.</p>
                <dl class="mt-gutter-md grid gap-gutter-sm sm:grid-cols-2">
                    <div><dt class="font-label text-label-sm text-on-surface-variant">API Key</dt><dd class="break-all font-mono text-mono-sm text-on-surface">{{ session('newly_generated_key') }}</dd></div>
                    <div><dt class="font-label text-label-sm text-on-surface-variant">API Secret</dt><dd class="break-all font-mono text-mono-sm text-on-surface">{{ session('newly_generated_secret') }}</dd></div>
                </dl>
            </section>
        @endif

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
                        <dd class="flex items-center gap-gutter-sm">
                            <span class="font-mono text-mono-sm text-on-surface tabular-nums">{{ $user->phone ?: '-' }}</span>
                            <button type="button" @click="showPhoneModal = true"
                                    class="text-primary hover:underline font-label text-label-sm font-semibold">
                                Ubah
                            </button>
                        </dd>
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

        {{-- Modal: Ubah Nomor HP Pengguna --}}
        <div x-show="showPhoneModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-gutter-lg">
            <div @click.outside="showPhoneModal = false" class="w-full max-w-md bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-md shadow-xl">
                <div class="flex items-start gap-gutter-md">
                    <div class="w-10 h-10 rounded-lg bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                        <span class="material-symbols-outlined text-title-lg">phone_iphone</span>
                    </div>
                    <div>
                        <h3 class="font-headline text-headline-md text-on-surface">Ubah Nomor HP Pengguna</h3>
                        <p class="mt-1 font-body text-label-md text-on-surface-variant">
                            Nomor saat ini: <strong class="font-mono text-on-surface">{{ $user->phone ?: '-' }}</strong>. Seluruh sesi login aktif akan otomatis diakhiri agar akun hanya dapat diakses lewat nomor baru.
                        </p>
                    </div>
                </div>
                <form method="POST" action="{{ route('admin.v2.users.phone.update', $user) }}" class="flex flex-col gap-gutter-md">
                    @csrf
                    <div>
                        <label for="v2-new-phone" class="block font-label text-label-sm text-on-surface-variant mb-1">Nomor HP Baru</label>
                        <input id="v2-new-phone" type="text" name="phone" value="{{ old('phone') }}" placeholder="Contoh: 081234567890" required
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-mono text-mono-sm text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        @error('phone')
                            <p class="mt-1 font-body text-label-sm text-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="v2-phone-reason" class="block font-label text-label-sm text-on-surface-variant mb-1">Alasan Perubahan (Wajib)</label>
                        <input id="v2-phone-reason" type="text" name="reason" value="{{ old('reason') }}" placeholder="Contoh: Kartu SIM lama mati, verifikasi CS selesai" required
                               class="w-full min-h-10 px-gutter-sm py-gutter-xs bg-surface border border-outline rounded-md font-label text-label-sm text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                        @error('reason')
                            <p class="mt-1 font-body text-label-sm text-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="flex justify-end gap-gutter-sm pt-gutter-sm">
                        <button type="button" @click="showPhoneModal = false" class="min-h-10 px-gutter-md rounded-md border border-outline text-on-surface-variant font-label text-label-sm hover:bg-surface-container">Batal</button>
                        <button type="submit" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary font-label text-label-sm">Simpan Nomor Baru</button>
                    </div>
                </form>
            </div>
        </div>

        @if ($partner)
            {{-- Panel Pengaturan B2B Partner (terintegrasi dari V1 Partners) --}}
            <div class="space-y-gutter-lg border-t border-outline-variant pt-gutter-xl">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="font-headline text-headline-md text-on-surface">Pengaturan B2B Partner</h2>
                        <p class="text-label-sm text-on-surface-variant">
                            API Key, IP Whitelist, Webhook URL, dan log pengiriman callback untuk mitra B2B.
                        </p>
                    </div>
                    <span class="inline-flex items-center rounded-full border border-primary/30 bg-primary-container px-3 py-1 font-label text-label-sm font-semibold text-on-primary-container">
                        PARTNER B2B #{{ $partner->id }} &bull; {{ $partner->is_active ? 'AKTIF' : 'NONAKTIF' }}
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-gutter-lg lg:grid-cols-2">
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg lg:col-span-2">
                        <div class="flex flex-wrap items-start justify-between gap-gutter-md">
                            <div>
                                <h3 class="font-headline text-title-md text-on-surface">Katalog Produk Partner</h3>
                                <p class="mt-1 max-w-3xl font-label text-label-sm text-on-surface-variant">
                                    Mode semua menampilkan setiap produk aktif. Mode produk terpilih hanya menampilkan SKU yang diizinkan di daftar ini. Partner lama tetap memakai mode semua.
                                </p>
                            </div>
                            <form method="POST" action="{{ route('admin.v2.partners.catalog.update', $partner) }}" class="flex flex-wrap items-end gap-gutter-sm">
                                @csrf
                                @method('PUT')
                                <div class="min-w-52">
                                    <x-admin.v2.select
                                        id="partner-product-catalog-mode"
                                        name="product_catalog_mode"
                                        label="Mode katalog produk"
                                        :value="old('product_catalog_mode', $partner->product_catalog_mode ?? 'all')"
                                        :includeBlank="false"
                                        :options="[['value' => 'all', 'label' => 'Semua produk aktif'], ['value' => 'selected', 'label' => 'Produk terpilih saja']]"
                                    />
                                </div>
                                @if($catalogSearch !== '')
                                    <input type="hidden" name="catalog_search" value="{{ $catalogSearch }}">
                                @endif
                                <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                                    Simpan Mode
                                </button>
                            </form>
                        </div>

                        @if(($partner->product_catalog_mode ?? 'all') === 'selected')
                            <p class="mt-gutter-md rounded-md border border-accent/30 bg-accent-container px-gutter-md py-gutter-sm font-label text-label-sm text-on-accent-container">
                                Partner ini hanya bisa melihat dan membeli SKU yang diizinkan. Produk baru tidak otomatis masuk daftar.
                            </p>
                        @endif

                        <form method="GET" action="{{ route('admin.v2.users.show', $user) }}" class="mt-gutter-md flex flex-wrap items-end gap-gutter-sm">
                            <label for="partner-catalog-search" class="flex-1 font-label text-label-sm text-on-surface-variant">
                                Cari produk berdasarkan SKU atau nama
                                <input id="partner-catalog-search" type="search" name="catalog_search" value="{{ $catalogSearch }}" placeholder="Contoh: TELKOMSEL20"
                                       class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                            </label>
                            <button type="submit" class="min-h-10 rounded-md border border-outline px-gutter-lg font-label text-label-sm text-on-surface">Cari</button>
                            @if($catalogSearch !== '')
                                <a href="{{ route('admin.v2.users.show', $user) }}" class="inline-flex min-h-10 items-center rounded-md border border-outline px-gutter-lg font-label text-label-sm text-on-surface-variant">Reset</a>
                            @endif
                        </form>

                        <div class="mt-gutter-md overflow-x-auto border-t border-outline-variant pt-gutter-md">
                            <table class="w-full min-w-[680px] text-left text-label-sm">
                                <thead class="bg-surface-container text-on-surface-variant">
                                    <tr>
                                        <th class="p-gutter-sm">SKU</th>
                                        <th class="p-gutter-sm">Produk</th>
                                        <th class="p-gutter-sm">Jenis</th>
                                        <th class="p-gutter-sm">Akses partner</th>
                                        <th class="p-gutter-sm text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-outline-variant">
                                    @forelse($catalogProducts as $catalogProduct)
                                        @php
                                            $hasCatalogAccess = ($partner->product_catalog_mode ?? 'all') === 'all' || (bool) $catalogProduct->has_partner_catalog_access;
                                        @endphp
                                        <tr>
                                            <td class="p-gutter-sm font-mono text-on-surface">{{ $catalogProduct->sku_code }}</td>
                                            <td class="p-gutter-sm text-on-surface">{{ $catalogProduct->name }}</td>
                                            <td class="p-gutter-sm text-on-surface-variant">{{ $catalogProduct->product_type }}</td>
                                            <td class="p-gutter-sm">
                                                <span class="rounded-full px-gutter-sm py-1 font-label text-label-sm {{ $hasCatalogAccess ? 'bg-success-container text-on-success-container' : 'bg-surface-container text-on-surface-variant' }}">
                                                    {{ $hasCatalogAccess ? 'Tersedia untuk partner' : 'Belum diizinkan' }}
                                                </span>
                                            </td>
                                            <td class="p-gutter-sm text-right">
                                                @if(($partner->product_catalog_mode ?? 'all') === 'selected' && $catalogProduct->has_partner_catalog_access)
                                                    <form method="POST" action="{{ route('admin.v2.partners.catalog.products.remove', [$partner, $catalogProduct->id]) }}" class="inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="rounded-md border border-outline px-gutter-sm py-1 font-label text-label-sm text-on-surface">Cabut akses</button>
                                                    </form>
                                                @elseif(($partner->product_catalog_mode ?? 'all') === 'selected')
                                                    <form method="POST" action="{{ route('admin.v2.partners.catalog.products.add', [$partner, $catalogProduct->id]) }}" class="inline">
                                                        @csrf
                                                        <button type="submit" class="rounded-md bg-primary px-gutter-sm py-1 font-label text-label-sm text-on-primary">Izinkan</button>
                                                    </form>
                                                @else
                                                    <span class="font-label text-label-sm text-on-surface-variant">Ikut mode semua</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="p-gutter-md text-center text-on-surface-variant">Tidak ada produk aktif yang cocok.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @if($catalogProducts->hasPages())
                            <div class="mt-gutter-sm">{{ $catalogProducts->links() }}</div>
                        @endif
                    </article>

                    {{-- API Key & Rotate Keys --}}
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
                        <h3 class="font-headline text-title-md text-on-surface">Kredensial API</h3>
                        <dl class="mt-gutter-md space-y-2 text-label-sm">
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-on-surface-variant">API Key</dt>
                                <dd class="font-mono text-on-surface">{{ $partner->api_key ?? '-' }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-on-surface-variant">ID Partner</dt>
                                <dd class="font-mono text-on-surface">#{{ $partner->id }}</dd>
                            </div>
                        </dl>
                        <form method="POST" action="{{ route('admin.v2.partners.rotate_keys', $partner) }}" class="mt-gutter-md">
                            @csrf
                            <button type="submit" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md font-label text-label-sm font-semibold text-on-surface hover:bg-surface-container">
                                Rotate API Key &amp; Secret
                            </button>
                        </form>
                    </article>

                    {{-- IP Whitelist --}}
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
                        <h3 class="font-headline text-title-md text-on-surface">IP Whitelist</h3>
                        <form method="POST" action="{{ route('admin.v2.partners.ip_whitelist', $partner) }}" class="mt-gutter-md space-y-3">
                            @csrf
                            @method('PUT')
                            <label class="block font-label text-label-sm text-on-surface-variant">
                                Daftar IP (pisahkan dengan koma atau baris baru)
                                <textarea
                                    name="allowed_ips"
                                    rows="2"
                                    placeholder="Contoh: 103.10.10.1, 103.10.10.2"
                                    class="mt-1 w-full rounded-md border border-outline bg-surface px-gutter-md py-2 font-mono text-label-sm text-on-surface"
                                >{{ is_array($partner->allowed_ips ?? null) ? implode(', ', $partner->allowed_ips) : '' }}</textarea>
                            </label>
                            <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                                Simpan IP Whitelist
                            </button>
                        </form>
                    </article>

                    {{-- Webhook Configuration --}}
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg lg:col-span-2">
                        <h3 class="font-headline text-title-md text-on-surface">Webhook Callback</h3>
                        <form method="POST" action="{{ route('admin.v2.partners.webhook.update', $partner) }}" class="mt-gutter-md grid grid-cols-1 gap-gutter-sm sm:grid-cols-2">
                            @csrf
                            @method('PUT')
                            <label class="font-label text-label-sm text-on-surface-variant">
                                Webhook URL
                                <input
                                    type="url"
                                    name="callback_url"
                                    value="{{ old('callback_url', $partner->callback_url) }}"
                                    placeholder="https://mitra.example.com/callback"
                                    class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"
                                >
                            </label>
                            <label class="font-label text-label-sm text-on-surface-variant">
                                Webhook Secret (opsional)
                                <input
                                    type="text"
                                    name="callback_secret"
                                    value=""
                                    placeholder="Kosongkan jika tidak ingin mengganti secret"
                                    class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface"
                                >
                            </label>
                            <div class="sm:col-span-2 flex flex-wrap items-center gap-2">
                                <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                                    Simpan Pengaturan Webhook
                                </button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('admin.v2.partners.webhook.ping', $partner) }}" class="mt-2 inline-block">
                            @csrf
                            <button type="submit" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md font-label text-label-sm font-semibold text-on-surface hover:bg-surface-container">
                                Ping Webhook (Test)
                            </button>
                        </form>

                        {{-- Webhook Deliveries Log --}}
                        <div class="mt-gutter-lg overflow-x-auto border-t border-outline-variant pt-gutter-md">
                            <h4 class="mb-2 font-label text-label-md font-semibold text-on-surface">Log Pengiriman Webhook Terbaru</h4>
                            <table class="w-full min-w-[600px] text-left text-label-sm">
                                <thead class="bg-surface-container text-on-surface-variant">
                                    <tr>
                                        <th class="p-gutter-sm">Waktu</th>
                                        <th class="p-gutter-sm">Event</th>
                                        <th class="p-gutter-sm">Status</th>
                                        <th class="p-gutter-sm text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-outline-variant">
                                    @forelse ($partner->webhookDeliveries as $delivery)
                                        <tr>
                                            <td class="p-gutter-sm text-on-surface-variant">{{ $delivery->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</td>
                                            <td class="p-gutter-sm font-mono text-on-surface">{{ $delivery->event ?? '-' }}</td>
                                            <td class="p-gutter-sm">{{ $delivery->status ?? '-' }} ({{ $delivery->http_status ?? '-' }})</td>
                                            <td class="p-gutter-sm text-right">
                                                <form method="POST" action="{{ route('admin.v2.partners.webhook.retry', [$partner, $delivery]) }}" class="inline">
                                                    @csrf
                                                    <button type="submit" class="rounded-md border border-outline bg-surface px-2.5 py-1 text-xs font-semibold text-on-surface hover:bg-surface-container">
                                                        Retry
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="p-gutter-md text-center text-on-surface-variant">Belum ada log pengiriman webhook.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </article>

                    {{-- Protokol & Konfigurasi Mitra --}}
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg lg:col-span-2">
                        <h3 class="font-headline text-title-md text-on-surface">Protokol &amp; Konfigurasi Mitra</h3>
                        <form method="POST" action="{{ route('admin.v2.partners.update', $partner) }}" class="mt-gutter-md grid grid-cols-1 gap-gutter-sm sm:grid-cols-3">
                            @csrf
                            @method('PUT')
                            <label class="font-label text-label-sm text-on-surface-variant">
                                Nama Mitra
                                <input name="name" value="{{ old('name', $partner->name) }}" required class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                            </label>
                            <div class="font-label text-label-sm text-on-surface-variant">
                                <span class="mb-1 block">Protokol API</span>
                                <x-admin.v2.select
                                    id="partner-protocol"
                                    name="protocol"
                                    :value="old('protocol', $partner->protocol ?? 'json')"
                                    :includeBlank="false"
                                    :options="[
                                        ['value' => 'json', 'label' => 'JSON'],
                                        ['value' => 'otomax', 'label' => 'Otomax'],
                                        ['value' => 'irs', 'label' => 'IRS'],
                                    ]"
                                />
                            </div>
                            <label class="font-label text-label-sm text-on-surface-variant">
                                Rate Limit / Menit
                                <input type="number" name="rate_limit_rpm" value="{{ old('rate_limit_rpm', $partner->rate_limit_rpm ?? 60) }}" min="10" max="1000" required class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                            </label>
                            <div class="font-label text-label-sm text-on-surface-variant">
                                <span class="mb-1 block">Mode Respons</span>
                                <x-admin.v2.select id="partner-response-mode" name="response_mode" :value="old('response_mode', $partner->response_mode ?? 'async')" :includeBlank="false" :options="[['value' => 'sync', 'label' => 'Sinkron'], ['value' => 'async', 'label' => 'Asinkron']]" />
                            </div>
                            <label class="font-label text-label-sm text-on-surface-variant">
                                Timeout Respons (ms)
                                <input type="number" name="response_timeout_ms" value="{{ old('response_timeout_ms', $partner->response_timeout_ms ?? 10000) }}" min="1000" max="30000" required class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                            </label>
                            <input type="hidden" name="callback_url" value="{{ $partner->callback_url }}">
                            <div class="sm:col-span-3">
                                <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                                    Simpan Protokol &amp; Konfigurasi
                                </button>
                            </div>
                        </form>
                    </article>

                    {{-- Harga Khusus Produk (Custom Pricing) --}}
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg lg:col-span-2">
                        <h3 class="font-headline text-title-md text-on-surface">Harga Khusus Produk (Custom Pricing)</h3>
                        <form method="POST" action="{{ route('admin.v2.partners.pricing.update', $partner) }}" class="mt-gutter-md grid grid-cols-1 gap-gutter-sm sm:grid-cols-3">
                            @csrf
                            <div class="font-label text-label-sm text-on-surface-variant sm:col-span-2">
                                <span class="mb-1 block">Pilih Produk</span>
                                <x-admin.v2.select
                                    name="product_id"
                                    :value="''"
                                    :includeBlank="true"
                                    placeholder="Pilih Produk..."
                                    :options="$allProducts->map(fn ($p) => ['value' => (string) $p->id, 'label' => $p->sku_code . ' — ' . $p->name])->all()"
                                />
                            </div>
                            <label class="font-label text-label-sm text-on-surface-variant">
                                Harga Khusus (Rp)
                                <input type="number" name="price" min="0" step="1" required placeholder="Contoh: 10200" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                            </label>
                            <div class="sm:col-span-3">
                                <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                                    Simpan Harga Khusus
                                </button>
                            </div>
                        </form>

                        <div class="mt-gutter-md overflow-x-auto border-t border-outline-variant pt-gutter-md">
                            <table class="w-full min-w-[540px] text-left text-label-sm">
                                <thead class="bg-surface-container text-on-surface-variant">
                                    <tr>
                                        <th class="p-gutter-sm">SKU</th>
                                        <th class="p-gutter-sm">Produk</th>
                                        <th class="p-gutter-sm text-right">Harga Khusus</th>
                                        <th class="p-gutter-sm text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-outline-variant">
                                    @forelse ($partner->productPrices ?? [] as $cp)
                                        <tr>
                                            <td class="p-gutter-sm font-mono text-on-surface">{{ $cp->product?->sku_code ?? '-' }}</td>
                                            <td class="p-gutter-sm text-on-surface">{{ $cp->product?->name ?? '-' }}</td>
                                            <td class="p-gutter-sm text-right font-mono font-semibold text-primary">
                                                Rp {{ number_format(($cp->price_cents ?? 0) / 100, 0, ',', '.') }}
                                            </td>
                                            <td class="p-gutter-sm text-right">
                                                <form method="POST" action="{{ route('admin.v2.partners.pricing.destroy', [$partner, $cp->product_id]) }}" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100">Hapus</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="p-gutter-md text-center text-on-surface-variant">Belum ada harga khusus produk.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </article>

                    {{-- Aturan Failover & Routing Mitra --}}
                    <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg lg:col-span-2">
                        <h3 class="font-headline text-title-md text-on-surface">Aturan Failover &amp; Routing Mitra</h3>
                        <p class="mt-1 font-label text-label-sm text-on-surface-variant">Aturan berlaku untuk semua produk pada kategori yang dipilih. Kosongkan kategori untuk menjadikannya aturan default partner.</p>
                        <form method="POST" action="{{ route('admin.v2.partners.routing_rules.store', $partner) }}" class="mt-gutter-md grid grid-cols-1 gap-gutter-sm sm:grid-cols-2 xl:grid-cols-4">
                            @csrf
                            <div class="font-label text-label-sm text-on-surface-variant">
                                <span class="mb-1 block">Kategori (Opsional)</span>
                                <x-admin.v2.select
                                    id="partner-routing-category"
                                    name="category_code"
                                    :value="''"
                                    :includeBlank="true"
                                    placeholder="Semua Kategori"
                                    :options="$allCategories->map(fn ($c) => ['value' => $c->code, 'label' => $c->name])->all()"
                                />
                            </div>
                            <div class="font-label text-label-sm text-on-surface-variant">
                                <span class="mb-1 block">Supplier Utama (Opsional)</span>
                                <x-admin.v2.select
                                    id="partner-routing-provider"
                                    name="preferred_provider_id"
                                    :value="''"
                                    :includeBlank="true"
                                    placeholder="Ikuti rute produk"
                                    :options="$allProviders->map(fn ($pr) => ['value' => (string) $pr->id, 'label' => $pr->name])->all()"
                                />
                            </div>
                            <div class="font-label text-label-sm text-on-surface-variant">
                                <span class="mb-1 block">Izinkan Failover</span>
                                <x-admin.v2.select id="partner-routing-failover" name="allow_failover" :value="'0'" :includeBlank="false" :options="[['value' => '0', 'label' => 'Tidak'], ['value' => '1', 'label' => 'Ya']]" />
                            </div>
                            <div class="font-label text-label-sm text-on-surface-variant">
                                <span class="mb-1 block">Kebijakan Failover</span>
                                <x-admin.v2.select id="partner-routing-policy" name="failover_policy" :value="'none'" :includeBlank="false" :options="[['value' => 'none', 'label' => 'Jangan pindah supplier'], ['value' => 'same_category', 'label' => 'Supplier lain pada rute produk'], ['value' => 'any', 'label' => 'Supplier aktif dengan driver sama']]" />
                            </div>
                            <div class="sm:col-span-2 xl:col-span-4">
                                <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                                    Simpan Aturan Routing
                                </button>
                            </div>
                        </form>

                        <div class="mt-gutter-md overflow-x-auto border-t border-outline-variant pt-gutter-md">
                            <table class="w-full min-w-[680px] text-left text-label-sm">
                                <thead class="bg-surface-container text-on-surface-variant">
                                    <tr>
                                        <th class="p-gutter-sm">Kategori</th>
                                        <th class="p-gutter-sm">Supplier Utama</th>
                                        <th class="p-gutter-sm">Failover</th>
                                        <th class="p-gutter-sm text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-outline-variant">
                                    @forelse ($partner->routingRules ?? [] as $rule)
                                        <tr>
                                            <td class="p-gutter-sm text-on-surface">{{ $rule->category_code ? ($allCategories->firstWhere('code', $rule->category_code)?->name ?? $rule->category_code) : 'Semua Kategori (default)' }}</td>
                                            <td class="p-gutter-sm font-semibold text-on-surface">{{ $rule->preferredProvider?->name ?? 'Ikuti rute produk' }}</td>
                                            <td class="p-gutter-sm text-on-surface">
                                                {{ $rule->allow_failover ? 'Diizinkan' : 'Tidak' }}
                                                @if($rule->allow_failover)
                                                    · {{ match($rule->failover_policy) { 'same_category' => 'Rute produk', 'any' => 'Driver sama', default => 'Tidak ada' } }}
                                                @endif
                                            </td>
                                            <td class="p-gutter-sm text-right">
                                                <form method="POST" action="{{ route('admin.v2.partners.routing_rules.destroy', [$partner, $rule]) }}" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100">Hapus</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="p-gutter-md text-center text-on-surface-variant">Belum ada aturan routing khusus mitra.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </article>
                </div>
            </div>
        @endif
    </div>
</x-admin.v2.layouts.app>
