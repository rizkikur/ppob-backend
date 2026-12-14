<x-admin.v2.layouts.app title="Rekening Tujuan Top-Up" pageTitle="Rekening Tujuan Top-Up" pageSubtitle="Kelola rekening tujuan transfer manual yang ditampilkan kepada pelanggan saat membuat top-up.">
    <div class="space-y-gutter-lg" x-data="{ pendingForm: null }" @confirm-delete.window="pendingForm = $event.detail.form">
        @include('admin.v2.finance.components._subnav')

        @if(session('success'))
            <p role="status" class="rounded-md border border-success/30 bg-success-container/20 px-gutter-md py-gutter-sm text-label-sm text-success">{{ session('success') }}</p>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-md border border-error/30 bg-error-container/20 px-gutter-md py-gutter-sm text-label-sm text-error">
                @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif

        <section class="overflow-hidden rounded-lg border border-outline-variant bg-surface-card">
            <header class="flex flex-col gap-gutter-md border-b border-outline-variant p-gutter-lg sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">Daftar rekening</h2>
                    <p class="mt-1 text-label-sm text-on-surface-variant">Hanya satu rekening aktif yang digunakan untuk instruksi transfer top-up baru. Tiket lama menyimpan rekening saat dibuat.</p>
                </div>
                @can('manage-topup-destination')
                    <a href="{{ route('admin.v2.finance.topup-destination.create') }}" data-no-seamless class="inline-flex min-h-10 items-center justify-center gap-gutter-sm rounded-md bg-primary px-gutter-lg text-label-sm font-semibold text-on-primary hover:opacity-95">
                        <span class="material-symbols-outlined text-title-md">add</span>
                        <span>Tambah rekening</span>
                    </a>
                @endcan
            </header>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-label-sm">
                    <thead class="bg-surface-container-low text-label-sm uppercase tracking-wide text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-gutter-lg py-gutter-md font-semibold">Bank</th>
                            <th scope="col" class="px-gutter-lg py-gutter-md font-semibold">Nomor rekening</th>
                            <th scope="col" class="px-gutter-lg py-gutter-md font-semibold">Pemilik rekening</th>
                            <th scope="col" class="px-gutter-lg py-gutter-md font-semibold">Status</th>
                            <th scope="col" class="px-gutter-lg py-gutter-md text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse($destinations as $destination)
                            <tr class="hover:bg-surface-container-low/60">
                                <td class="px-gutter-lg py-gutter-md font-semibold text-on-surface">{{ $destination->bank_name }}</td>
                                <td class="px-gutter-lg py-gutter-md font-mono text-on-surface">{{ $destination->account_number }}</td>
                                <td class="px-gutter-lg py-gutter-md text-on-surface-variant">{{ $destination->account_name }}</td>
                                <td class="px-gutter-lg py-gutter-md">
                                    @if($destination->is_active)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-success-container/25 px-2.5 py-1 text-label-sm font-semibold text-success"><span class="h-1.5 w-1.5 rounded-full bg-success"></span>Aktif untuk top-up</span>
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-surface-container-high px-2.5 py-1 text-label-sm font-medium text-on-surface-variant">Tidak aktif</span>
                                    @endif
                                </td>
                                <td class="px-gutter-lg py-gutter-md">
                                    <div class="flex items-center justify-end gap-gutter-sm">
                                        @can('manage-topup-destination')
                                            @unless($destination->is_active)
                                                <form method="POST" action="{{ route('admin.v2.finance.topup-destination.activate', $destination) }}" class="flex items-center gap-1.5" data-no-seamless>
                                                    @csrf
                                                    <input type="password" name="current_password" autocomplete="current-password" required aria-label="Password untuk mengaktifkan rekening" placeholder="Password admin" class="min-h-9 w-36 rounded-md border border-outline-variant bg-surface px-2 text-label-sm text-on-surface placeholder:text-outline focus:border-primary focus:outline-none">
                                                    <button type="submit" class="min-h-9 rounded-md border border-outline px-2.5 text-label-sm font-medium text-primary hover:bg-surface-container">Aktifkan</button>
                                                </form>
                                            @endunless
                                            <a href="{{ route('admin.v2.finance.topup-destination.accounts.edit', $destination) }}" data-no-seamless class="inline-flex min-h-9 items-center rounded-md border border-outline px-2.5 text-label-sm font-medium text-on-surface hover:bg-surface-container">Ubah</a>
                                            <form method="POST" action="{{ route('admin.v2.finance.topup-destination.destroy', $destination) }}" data-no-seamless>
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="current_password" value="">
                                                <button type="button" @click="$dispatch('confirm-delete', { form: $el.closest('form') })" class="min-h-9 rounded-md border border-error/40 px-2.5 text-label-sm font-medium text-error hover:bg-error-container/20">Hapus</button>
                                            </form>
                                        @else
                                            <span class="text-on-surface-variant">-</span>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-gutter-lg py-gutter-xl text-center">
                                    <p class="font-semibold text-on-surface">Belum ada rekening tersimpan</p>
                                    <p class="mt-1 text-label-sm text-on-surface-variant">Tambahkan rekening agar pelanggan dapat melihat tujuan transfer saat membuat top-up manual.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($destinations->hasPages())
                <footer class="border-t border-outline-variant p-gutter-md">{{ $destinations->links() }}</footer>
            @endif
        </section>

    @can('manage-topup-destination')
        <div x-show="pendingForm !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-gutter-lg" @keydown.escape.window="pendingForm = null">
            <div role="dialog" aria-modal="true" aria-labelledby="delete-destination-title" class="w-full max-w-md rounded-lg border border-outline-variant bg-surface-card p-gutter-xl">
                <h2 id="delete-destination-title" class="font-headline text-headline-md text-on-surface">Hapus rekening?</h2>
                <p class="mt-gutter-sm text-label-sm text-on-surface-variant">Rekening ini akan dihapus dari pilihan tujuan top-up. Masukkan password admin untuk melanjutkan.</p>
                <div class="mt-gutter-md">
                    <label for="delete-destination-password" class="mb-1 block text-label-sm font-medium text-on-surface">Password admin</label>
                    <input id="delete-destination-password" type="password" autocomplete="current-password" x-ref="deletePassword" class="min-h-10 w-full rounded-md border border-outline-variant bg-surface px-gutter-md text-label-sm text-on-surface focus:border-primary focus:outline-none">
                </div>
                <div class="mt-gutter-xl flex justify-end gap-gutter-sm">
                    <button type="button" @click="pendingForm = null" class="min-h-10 rounded-md border border-outline px-gutter-md text-label-sm text-on-surface">Batal</button>
                    <button type="button" @click="if (pendingForm) { pendingForm.querySelector('[name=current_password]').value = $refs.deletePassword.value; pendingForm.submit(); }" class="min-h-10 rounded-md bg-error-container px-gutter-md text-label-sm font-semibold text-on-error-container">Hapus rekening</button>
                </div>
            </div>
        </div>
    @endcan
    </div>
</x-admin.v2.layouts.app>
