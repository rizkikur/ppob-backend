<x-admin.v2.layouts.app title="Konfirmasi Keamanan" pageTitle="Konfirmasi Password Admin" pageSubtitle="Verifikasi ulang kata sandi Anda sebelum mengakses intervensi finansial sensitif.">
    <div class="max-w-lg mx-auto py-gutter-xl">
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg shadow-sm">
            <div class="flex items-start gap-gutter-md">
                <div class="w-12 h-12 rounded-lg bg-primary-container text-on-primary-container flex items-center justify-center shrink-0">
                    <span class="material-symbols-outlined text-headline-md">shield_lock</span>
                </div>
                <div class="flex flex-col gap-gutter-xs">
                    <h2 class="font-headline text-headline-md text-on-surface">Otorisasi Keamanan Diperlukan</h2>
                    <p class="font-body text-label-md text-on-surface-variant">
                        Untuk melindungi integritas saldo dan audit finansial, masukkan password akun admin Anda sebelum melanjutkan.
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.password.confirm.submit') }}" class="flex flex-col gap-gutter-md">
                @csrf

                <div class="flex flex-col gap-gutter-xs">
                    <label for="confirm-password" class="font-label text-label-sm text-on-surface-variant">Password Admin *</label>
                    <input id="confirm-password"
                           type="password"
                           name="password"
                           required
                           autofocus
                           autocomplete="current-password"
                           placeholder="Masukkan password admin Anda..."
                           class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    @error('password')
                        <p class="font-label text-label-sm text-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="pt-gutter-sm flex items-center justify-end gap-gutter-sm">
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.v2.dashboard') }}"
                       class="min-h-10 px-gutter-lg py-gutter-xs rounded-md border border-outline bg-surface-card hover:bg-surface-container font-label text-label-sm text-on-surface-variant inline-flex items-center">
                        Batal
                    </a>
                    <button type="submit"
                            class="min-h-10 px-gutter-xl py-gutter-xs rounded-md bg-primary text-on-primary hover:opacity-95 font-label text-label-sm inline-flex items-center gap-gutter-sm transition-opacity">
                        <span class="material-symbols-outlined text-title-md">verified_user</span>
                        <span>Konfirmasi &amp; Lanjutkan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-admin.v2.layouts.app>
