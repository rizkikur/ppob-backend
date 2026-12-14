<x-admin.v2.layouts.app title="Kontrol API" pageTitle="Kontrol API" pageSubtitle="Matikan akses API baru saat insiden tanpa menghentikan transaksi yang sudah diterima atau pekerjaan antrean.">
    <div class="space-y-gutter-lg">
        @if(session('success'))
            <p role="status" class="rounded-md border border-success/30 bg-success-container/20 px-gutter-md py-gutter-sm font-label text-label-sm text-success">{{ session('success') }}</p>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded-md border border-error/30 bg-error-container/20 px-gutter-md py-gutter-sm font-label text-label-sm text-error">
                @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif

        <section class="rounded-lg border border-primary/30 bg-primary-container/10 p-gutter-lg">
            <div class="flex items-start gap-gutter-md">
                <span class="material-symbols-outlined text-title-lg text-primary">info</span>
                <div class="space-y-gutter-xs">
                    <h2 class="font-headline text-headline-sm text-on-surface">Apa yang terjadi saat API dimatikan?</h2>
                    <p class="font-body text-label-sm text-on-surface-variant">Request baru pada cakupan yang dimatikan langsung mendapat respons HTTP 503. Request yang sudah diterima, transaksi yang sedang diproses, antrean, dan worker tidak dibatalkan. Webhook memiliki sakelar terpisah.</p>
                    <p class="font-body text-label-sm text-on-surface-variant">Perubahan berlaku langsung. Setiap perubahan meminta password Super Admin dan tercatat di audit log.</p>
                </div>
            </div>
        </section>

        @foreach($controls as $group => $groupControls)
            <section class="overflow-hidden rounded-lg border border-outline-variant bg-surface-card">
                <header class="border-b border-outline-variant px-gutter-lg py-gutter-md">
                    <h2 class="font-headline text-headline-md text-on-surface">{{ $group }}</h2>
                </header>
                <div class="divide-y divide-outline-variant">
                    @foreach($groupControls as $key => $control)
                        <article class="flex flex-col gap-gutter-md p-gutter-lg xl:flex-row xl:items-center xl:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-gutter-sm">
                                    <h3 class="font-label text-label-md font-semibold text-on-surface">{{ $control['label'] }}</h3>
                                    @if($control['is_enabled'])
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-success-container/20 px-2.5 py-1 font-label text-label-sm font-semibold text-success"><span class="h-1.5 w-1.5 rounded-full bg-success"></span>Aktif</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-error-container/25 px-2.5 py-1 font-label text-label-sm font-semibold text-error"><span class="h-1.5 w-1.5 rounded-full bg-error"></span>Mati</span>
                                    @endif
                                </div>
                                <p class="mt-1 font-body text-label-sm text-on-surface-variant">{{ $control['description'] }}</p>
                                <code class="mt-1 inline-block font-mono text-mono-sm text-outline">{{ $key }}</code>
                            </div>

                            <form method="POST" action="{{ route('admin.v2.api_controls.update', ['key' => $key]) }}" class="flex flex-col gap-gutter-sm sm:flex-row sm:items-end" data-no-seamless>
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="is_enabled" value="{{ $control['is_enabled'] ? '0' : '1' }}">
                                <div>
                                    <label for="password-{{ str_replace('.', '-', $key) }}" class="mb-1 block font-label text-label-sm text-on-surface-variant">Password admin</label>
                                    <input id="password-{{ str_replace('.', '-', $key) }}" type="password" name="current_password" autocomplete="current-password" required class="min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-label text-label-sm text-on-surface focus:border-primary focus:outline-none sm:w-52">
                                </div>
                                @if($control['is_enabled'])
                                    <button type="submit" class="min-h-10 rounded-md bg-error-container px-gutter-lg font-label text-label-sm font-semibold text-on-error-container hover:opacity-90">Matikan</button>
                                @else
                                    <button type="submit" class="min-h-10 rounded-md bg-success-container px-gutter-lg font-label text-label-sm font-semibold text-on-success-container hover:opacity-90">Aktifkan</button>
                                @endif
                            </form>
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-admin.v2.layouts.app>
