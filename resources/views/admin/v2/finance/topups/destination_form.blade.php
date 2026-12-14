<x-admin.v2.layouts.app :title="$formTitle" pageTitle="Rekening Tujuan Top-Up" pageSubtitle="{{ $formTitle }} untuk transfer manual pelanggan.">
    <div class="space-y-gutter-lg">
        @include('admin.v2.finance.components._subnav')

        <section class="max-w-2xl rounded-lg border border-outline-variant bg-surface-card p-gutter-lg md:p-gutter-xl">
            <div class="mb-gutter-lg border-b border-outline-variant pb-gutter-md">
                <h2 class="font-headline text-headline-md text-on-surface">{{ $formTitle }}</h2>
                <p class="mt-1.5 text-label-sm text-on-surface-variant">Satu rekening dapat diaktifkan untuk ditampilkan pada instruksi transfer top-up yang baru.</p>
            </div>

            <form method="POST" action="{{ $formAction }}" class="space-y-gutter-lg" data-no-seamless>
                @csrf
                @if($formMethod !== 'POST')
                    @method($formMethod)
                @endif

                <div>
                    <label for="bank_name" class="mb-gutter-sm block text-label-sm font-medium text-on-surface">Nama bank</label>
                    <input id="bank_name" name="bank_name" type="text" maxlength="80" required value="{{ old('bank_name', $destination->bank_name) }}" class="min-h-10 w-full rounded-md border border-outline-variant bg-surface px-gutter-md text-label-sm text-on-surface focus:border-primary focus:outline-none">
                    @error('bank_name')<p class="mt-1 text-label-sm text-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="account_number" class="mb-gutter-sm block text-label-sm font-medium text-on-surface">Nomor rekening</label>
                    <input id="account_number" name="account_number" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="32" required value="{{ old('account_number', $destination->account_number) }}" class="min-h-10 w-full rounded-md border border-outline-variant bg-surface px-gutter-md font-mono text-label-sm text-on-surface focus:border-primary focus:outline-none">
                    @error('account_number')<p class="mt-1 text-label-sm text-error">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="account_name" class="mb-gutter-sm block text-label-sm font-medium text-on-surface">Nama pemilik rekening</label>
                    <input id="account_name" name="account_name" type="text" maxlength="120" required value="{{ old('account_name', $destination->account_name) }}" class="min-h-10 w-full rounded-md border border-outline-variant bg-surface px-gutter-md text-label-sm text-on-surface focus:border-primary focus:outline-none">
                    @error('account_name')<p class="mt-1 text-label-sm text-error">{{ $message }}</p>@enderror
                </div>

                @if($formMethod !== 'POST')
                    <div>
                        <x-admin.v2.select
                            id="is_active"
                            name="is_active"
                            label="Status rekening"
                            :value="(string) old('is_active', $destination->is_active ? '1' : '0')"
                            :defaultValue="$destination->is_active ? '1' : '0'"
                            :options="[
                                ['value' => '1', 'label' => 'Aktif'],
                                ['value' => '0', 'label' => 'Tidak Aktif'],
                            ]"
                            :searchable="false"
                            :includeBlank="false" />
                        @error('is_active')<p class="mt-1 text-label-sm text-error">{{ $message }}</p>@enderror
                    </div>
                @endif

                <div x-data="{ showPassword: false }">
                    <label for="current_password" class="mb-gutter-sm block text-label-sm font-medium text-on-surface">Password admin</label>
                    <div class="relative">
                        <input id="current_password" name="current_password" :type="showPassword ? 'text' : 'password'" autocomplete="current-password" required class="min-h-10 w-full rounded-md border border-outline-variant bg-surface px-gutter-md pr-10 text-label-sm text-on-surface focus:border-primary focus:outline-none">
                        <button type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 flex items-center px-3 text-on-surface-variant hover:text-on-surface"
                                :aria-label="showPassword ? 'Sembunyikan password' : 'Lihat password'">
                            <span class="material-symbols-outlined text-title-md" x-text="showPassword ? 'visibility_off' : 'visibility'">visibility</span>
                        </button>
                    </div>
                    @error('current_password')<p class="mt-1 text-label-sm text-error">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-wrap justify-end gap-gutter-sm border-t border-outline-variant pt-gutter-lg">
                    <a href="{{ route('admin.v2.finance.topup-destination.edit') }}" data-no-seamless class="inline-flex min-h-10 items-center rounded-md border border-outline px-gutter-md text-label-sm text-on-surface">Batal</a>
                    <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg text-label-sm font-semibold text-on-primary">{{ $formMethod === 'POST' ? 'Simpan rekening' : 'Simpan perubahan' }}</button>
                </div>
            </form>
        </section>
    </div>
</x-admin.v2.layouts.app>
