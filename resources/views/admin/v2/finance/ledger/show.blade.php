<x-admin.v2.layouts.app
    title="Detail Ledger #{{ $mutation->id }}"
    pageTitle="Detail Jurnal Ledger"
    pageSubtitle="Rincian mutasi saldo pengguna #{{ $mutation->id }}"
>
    <div class="space-y-6">
        {{-- Breadcrumb & Action Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <a
                    href="{{ route('admin.v2.finance.ledger.index') }}"
                    class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                >
                    <span class="material-symbols-outlined text-[18px]">arrow_back</span>
                    Kembali ke Daftar Ledger
                </a>
            </div>

            <div class="flex items-center gap-2">
                <a
                    href="{{ route('admin.v2.finance.ledger.print', $mutation) }}"
                    target="_blank"
                    data-no-seamless
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                >
                    <span class="material-symbols-outlined text-[16px]">print</span>
                    Cetak Bukti
                </a>
                @if ($mutation->type === 'credit')
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                        CREDIT (MASUK)
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700 dark:bg-rose-500/10 dark:text-rose-400">
                        <span class="h-1.5 w-1.5 rounded-full bg-rose-500"></span>
                        DEBIT (KELUAR)
                    </span>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            {{-- Left Column: Rincian Jurnal & Saldo --}}
            <div class="space-y-6 lg:col-span-2">
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="mb-6 flex items-center justify-between border-b border-slate-100 pb-4 dark:border-slate-800">
                        <div>
                            <h2 class="text-base font-semibold text-slate-900 dark:text-white">Ringkasan Mutasi Saldo</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">ID Mutasi: #{{ $mutation->id }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Nominal Mutasi</p>
                            <p class="text-2xl font-bold {{ $mutation->type === 'credit' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $mutation->type === 'credit' ? '+' : '-' }}{{ $mutation->amount_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->amount_cents->format() : 'Rp '.number_format(($mutation->amount_cents ?? 0) / 100, 0, ',', '.') }}
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="rounded-lg bg-slate-50 p-4 dark:bg-slate-800/60">
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Saldo Sebelum</p>
                            <p class="mt-1 text-lg font-semibold text-slate-900 dark:text-white">
                                {{ $mutation->balance_before_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->balance_before_cents->format() : 'Rp '.number_format(($mutation->balance_before_cents ?? 0) / 100, 0, ',', '.') }}
                            </p>
                        </div>

                        <div class="rounded-lg bg-slate-50 p-4 dark:bg-slate-800/60">
                            <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Saldo Sesudah</p>
                            <p class="mt-1 text-lg font-semibold text-slate-900 dark:text-white">
                                {{ $mutation->balance_after_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->balance_after_cents->format() : 'Rp '.number_format(($mutation->balance_after_cents ?? 0) / 100, 0, ',', '.') }}
                            </p>
                        </div>
                    </div>

                    <dl class="mt-6 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        <div class="flex items-center justify-between py-3">
                            <dt class="text-slate-500 dark:text-slate-400">Tipe Referensi</dt>
                            <dd class="font-medium text-slate-900 dark:text-white">{{ strtoupper((string) ($mutation->reference_type ?? '-')) }}</dd>
                        </div>
                        <div class="flex items-center justify-between py-3">
                            <dt class="text-slate-500 dark:text-slate-400">ID Referensi</dt>
                            <dd class="font-mono text-slate-900 dark:text-white">{{ $mutation->reference_id ?? '-' }}</dd>
                        </div>
                        <div class="flex items-start justify-between gap-4 py-3">
                            <dt class="text-slate-500 dark:text-slate-400">Deskripsi / Keterangan</dt>
                            <dd class="text-right font-medium text-slate-900 dark:text-white">{{ $mutation->description ?? '-' }}</dd>
                        </div>
                        <div class="flex items-center justify-between py-3">
                            <dt class="text-slate-500 dark:text-slate-400">Waktu Tercatat</dt>
                            <dd class="font-medium text-slate-900 dark:text-white">
                                {{ $mutation->created_at ? $mutation->created_at->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' : '-' }}
                            </dd>
                        </div>
                    </dl>
                </div>
            </div>

            {{-- Right Column: Informasi Dompet & Pengguna --}}
            <div class="space-y-6">
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="mb-4 text-base font-semibold text-slate-900 dark:text-white">Pemilik Dompet</h2>

                    @if ($mutation->wallet && $mutation->wallet->user)
                        @php($walletUser = $mutation->wallet->user)
                        <div class="space-y-3 text-sm">
                            <div>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Nama Pengguna</p>
                                <p class="font-semibold text-slate-900 dark:text-white">{{ $walletUser->name }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Email / No. HP</p>
                                <p class="text-slate-700 dark:text-slate-300">{{ $walletUser->email ?? $walletUser->phone ?? '-' }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Saldo Dompet Saat Ini</p>
                                <p class="font-semibold text-slate-900 dark:text-white">
                                    {{ $mutation->wallet->balance_cents instanceof \App\Domain\Shared\ValueObjects\Money ? $mutation->wallet->balance_cents->format() : 'Rp '.number_format(($mutation->wallet->balance_cents ?? 0) / 100, 0, ',', '.') }}
                                </p>
                            </div>
                            <div class="pt-2">
                                <a
                                    href="{{ route('admin.v2.users.show', $walletUser) }}"
                                    class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700"
                                >
                                    Lihat Profil Pengguna
                                </a>
                            </div>
                        </div>
                    @else
                        <p class="text-sm text-slate-500 dark:text-slate-400">Data pemilik dompet tidak tersedia.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
