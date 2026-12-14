@php
    $config = $provider->config ?? [];
    $circuitConfig = $config['circuit_breaker'] ?? [];
    $circuitState = strtolower(str_replace('-', '_', $provider->circuit_state ?? 'CLOSED'));
    $initialTab = request('tab', 'credentials');
    $initialTab = $initialTab === 'products' ? 'catalog' : $initialTab;
    $initialTab = in_array($initialTab, ['credentials', 'catalog', 'errors', 'security'], true) ? $initialTab : 'credentials';
    $mappingOptions = collect($standardErrors)->map(fn ($definition, $code) => [
        'value' => $code,
        'label' => ($definition['label'] ?? $code).' ('.$code.')',
    ])->values();
@endphp

<x-admin.v2.layouts.app :title="'Supplier '.$provider->name" :pageTitle="'Detail Supplier: '.$provider->name" pageSubtitle="Kredensial, katalog vendor, pemetaan error, dan keamanan koneksi.">
    <div class="flex flex-wrap items-center justify-between gap-gutter-md">
        <a href="{{ route('admin.v2.providers.index') }}" class="inline-flex min-h-10 items-center gap-gutter-sm rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container">
            <span class="material-symbols-outlined text-title-sm">arrow_back</span>Kembali ke supplier
        </a>
        <div class="flex flex-wrap items-center gap-gutter-sm">
            <span class="rounded-full px-gutter-md py-gutter-xs font-label text-label-sm {{ $provider->is_active ? 'bg-success-container text-on-success-container' : 'bg-error-container text-on-error-container' }}">{{ $provider->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
            <span class="rounded-full px-gutter-md py-gutter-xs font-label text-label-sm {{ $circuitState === 'closed' ? 'bg-success-container text-on-success-container' : ($circuitState === 'half_open' ? 'bg-accent-container text-on-accent-container' : 'bg-error-container text-on-error-container') }}">Circuit: {{ strtoupper($circuitState) }}</span>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-x-gutter-md gap-y-gutter-sm border-b border-outline-variant pb-gutter-lg text-label-sm text-on-surface-variant">
        <span class="font-mono font-semibold text-on-surface">{{ $provider->code }}</span>
        <span>{{ $provider->driver ?: 'Adapter belum ditentukan' }}</span>
        <span>Prioritas #{{ $provider->priority }}</span>
        @if($lastPing)<span>Ping terakhir {{ $lastPing['checked_at'] ?? '-' }}</span>@endif
    </div>
    @if($errors->any())
        <div role="alert" class="rounded-md border border-error/30 bg-error-container p-gutter-lg text-label-sm text-on-error-container">
            <p class="font-semibold">Periksa kembali data yang dikirim.</p>
            <ul class="mt-1 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif


<div x-data="{ activeTab: @js($initialTab), pendingForm: null }" class="flex flex-col gap-gutter-xl">
<nav role="tablist" aria-label="Detail supplier" class="flex gap-gutter-sm overflow-x-auto border-b border-outline-variant">
        <button type="button" role="tab" :aria-selected="activeTab === 'credentials'" @click="activeTab = 'credentials'" :class="activeTab === 'credentials' ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-on-surface'" class="inline-flex min-h-12 shrink-0 items-center gap-gutter-sm border-b-2 px-gutter-md font-label text-label-md font-semibold"><span class="material-symbols-outlined text-title-sm">vpn_key</span>Kredensial &amp; Parameter</button>
        <button type="button" role="tab" :aria-selected="activeTab === 'catalog'" @click="activeTab = 'catalog'" :class="activeTab === 'catalog' ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-on-surface'" class="inline-flex min-h-12 shrink-0 items-center gap-gutter-sm border-b-2 px-gutter-md font-label text-label-md font-semibold"><span class="material-symbols-outlined text-title-sm">inventory_2</span>Katalog Produk Vendor <span class="rounded-full bg-surface-container px-2 py-0.5 text-label-sm">{{ number_format($provider->upstream_products_count) }}</span></button>
        <button type="button" role="tab" :aria-selected="activeTab === 'errors'" @click="activeTab = 'errors'" :class="activeTab === 'errors' ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-on-surface'" class="inline-flex min-h-12 shrink-0 items-center gap-gutter-sm border-b-2 px-gutter-md font-label text-label-md font-semibold"><span class="material-symbols-outlined text-title-sm">rule</span>Mapping Kode Error</button>
        <button type="button" role="tab" :aria-selected="activeTab === 'security'" @click="activeTab = 'security'" :class="activeTab === 'security' ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-on-surface'" class="inline-flex min-h-12 shrink-0 items-center gap-gutter-sm border-b-2 px-gutter-md font-label text-label-md font-semibold"><span class="material-symbols-outlined text-title-sm">shield</span>Circuit Breaker &amp; Keamanan</button>
    </nav>
<div x-show="activeTab === 'credentials'" class="grid grid-cols-1 xl:grid-cols-3 gap-gutter-lg items-start">
<div class="xl:col-span-2">@include('admin.v2.providers.components._settings')</div>
    <section class="flex flex-col gap-gutter-lg">
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Uji koneksi</h2>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Pemeriksaan koneksi nyata belum tersedia untuk driver ini.</p>
            @if($lastPing)
                <p class="mt-gutter-sm font-label text-label-sm text-on-surface-variant">Pemeriksaan terakhir: {{ $lastPing['checked_at'] ?? '-' }} &bull; {{ $lastPing['message'] ?? '' }}</p>
            @endif
            <button type="button" disabled class="mt-gutter-md min-h-10 rounded-md border border-outline px-gutter-lg text-label-sm text-on-surface-variant opacity-60">Tes ping belum tersedia</button>
        </article>
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Saldo Deposit</h2><p class="mt-gutter-md font-headline text-headline-lg">{{ cache()->get('provider:v2:'.$provider->id.':balance')['balance_formatted'] ?? 'Belum diperiksa' }}</p>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Saldo diperiksa melalui koneksi nyata jika didukung driver. Data yang belum tersedia tidak ditampilkan sebagai saldo nol.</p>
            <form method="POST" action="{{ route('admin.v2.providers.check_balance', $provider) }}" class="mt-gutter-md">@csrf<button class="min-h-10 rounded-md border border-outline px-gutter-lg font-label text-label-sm font-semibold text-on-surface hover:bg-surface-container">Periksa saldo</button></form>
        </article>
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Status supplier</h2>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Perubahan status dicatat di audit log dan memengaruhi pemilihan supplier.</p>
            <form method="POST" action="{{ route('admin.v2.providers.toggle', $provider) }}" class="mt-gutter-md flex flex-col gap-gutter-sm">@csrf
                <input type="hidden" name="is_active" value="{{ $provider->is_active ? '0' : '1' }}">
                <input name="reason" required minlength="5" maxlength="255" placeholder="Alasan perubahan status" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                <button class="min-h-10 self-start rounded-md {{ $provider->is_active ? 'bg-error text-on-error' : 'bg-success text-on-success-container' }} px-gutter-lg font-label text-label-sm font-semibold">{{ $provider->is_active ? 'Nonaktifkan supplier' : 'Aktifkan supplier' }}</button>
            </form>
        </article>
    </section>
</div>
<div x-show="activeTab === 'catalog'" x-cloak><article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg ">
            <div class="flex flex-wrap items-center justify-between gap-gutter-md"><div><h2 class="font-headline text-headline-md text-on-surface">Katalog produk upstream</h2><p class="mt-1 font-label text-label-sm text-on-surface-variant">Data produk supplier yang tersimpan untuk mapping dan pemantauan harga.</p></div>
                @if($supportsPricelist)
                <div class="flex flex-wrap gap-gutter-sm">
                    <form method="POST" action="{{ route('admin.v2.providers.sync_products', $provider) }}">@csrf<button class="min-h-9 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface">Sinkron katalog</button></form>
                    <form method="POST" action="{{ route('admin.v2.providers.sync_existing_products', $provider) }}">@csrf<button class="min-h-9 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface">Perbarui produk terdaftar</button></form>
                </div>
                @else
                    <p class="font-label text-label-sm text-on-surface-variant">Sinkronisasi upstream dinonaktifkan karena driver ini belum menyediakan getPricelist.</p>
                @endif
            </div>
            @if($supportsPricelist)
            @include('admin.v2.providers.components._upstream_preview', ['provider' => $provider])
            @else
                <p class="mt-gutter-md rounded-md bg-surface p-gutter-md font-label text-label-sm text-on-surface-variant">Preview dan impor katalog tersedia setelah driver supplier mendukung getPricelist.</p>
            @endif
            <div class="mt-gutter-md overflow-x-auto"><table class="w-full min-w-[900px] text-left"><thead><tr class="border-b border-outline-variant font-label text-label-sm text-on-surface-variant"><th class="py-2 pr-3">SKU / Produk</th><th class="py-2 pr-3">SKU Fill Bill</th><th class="py-2 pr-3">Kategori</th><th class="py-2 pr-3">Modal</th><th class="py-2 pr-3">Status</th><th class="py-2 pr-3">Terakhir sinkron</th><th class="py-2">Aksi</th></tr></thead><tbody class="divide-y divide-outline-variant">
                @forelse($upstreamProducts as $upstreamProduct)
                    <tr><td class="py-3 pr-3"><p class="font-mono text-label-sm font-semibold text-on-surface">{{ $upstreamProduct->supplier_sku }}</p><p class="text-label-sm text-on-surface-variant">{{ $upstreamProduct->name }}</p></td><td class="py-3 pr-3 font-mono text-label-sm">{{ ($skuMappings[$upstreamProduct->supplier_sku] ?? collect())->map(fn ($route) => $route->product?->sku_code)->filter()->join(', ') ?: 'Belum dipetakan' }}</td><td class="py-3 pr-3 text-label-sm text-on-surface-variant">{{ $upstreamProduct->category_name ?: '-' }}</td><td class="py-3 pr-3 font-mono text-label-sm text-on-surface">{{ $upstreamProduct->cost()->format() }}</td><td class="py-3 pr-3 text-label-sm text-on-surface">{{ $upstreamProduct->status }}</td><td class="py-3 pr-3 font-label text-label-sm text-on-surface-variant">{{ $upstreamProduct->last_synced_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' ?? '-' }}</td><td class="py-3"><details><summary class="cursor-pointer font-label text-label-sm text-primary">Edit</summary><form method="POST" action="{{ route('admin.v2.providers.products.update', [$provider, $upstreamProduct]) }}" class="mt-2 flex min-w-64 flex-col gap-2">@csrf @method('PUT')<input name="supplier_sku" value="{{ $upstreamProduct->supplier_sku }}" required maxlength="50" class="min-h-9 rounded border border-outline bg-surface px-2 text-label-sm text-on-surface"><input name="name" value="{{ $upstreamProduct->name }}" required maxlength="150" class="min-h-9 rounded border border-outline bg-surface px-2 text-label-sm text-on-surface"><input name="category_name" value="{{ $upstreamProduct->category_name }}" maxlength="50" placeholder="Kategori" class="min-h-9 rounded border border-outline bg-surface px-2 text-label-sm text-on-surface"><input type="number" name="cost" value="{{ $upstreamProduct->cost_cents / 100 }}" min="0" step="0.01" required class="min-h-9 rounded border border-outline bg-surface px-2 text-label-sm text-on-surface"><x-admin.v2.select name="status" :value="$upstreamProduct->status ?? 'active'" :includeBlank="false" :options="collect(['active', 'inactive', 'empty', 'maintenance'])->map(fn ($s) => ['value' => $s, 'label' => $s])->all()" /><input name="inquiry_url" value="{{ $upstreamProduct->inquiry_url }}" maxlength="255" placeholder="Inquiry URL/path" class="min-h-9 rounded border border-outline bg-surface px-2 text-label-sm text-on-surface"><input name="payment_url" value="{{ $upstreamProduct->payment_url }}" maxlength="255" placeholder="Payment URL/path" class="min-h-9 rounded border border-outline bg-surface px-2 text-label-sm text-on-surface"><button class="min-h-9 rounded bg-primary px-3 font-label text-label-sm text-on-primary">Simpan</button></form><form method="POST" action="{{ route('admin.v2.providers.products.destroy', [$provider, $upstreamProduct]) }}" class="mt-2" @submit.prevent="pendingForm = $el">@csrf @method('DELETE')<button class="font-label text-label-sm text-error">Hapus</button></form></details></td></tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center font-label text-label-sm text-on-surface-variant">Belum ada produk upstream tersimpan.</td></tr>
                @endforelse
            </tbody></table></div>
            @if($upstreamProducts->hasPages())<div class="mt-gutter-md">{{ $upstreamProducts->appends(['tab' => 'products'])->links() }}</div>@endif
            <details class="mt-gutter-lg border-t border-outline-variant pt-gutter-md"><summary class="cursor-pointer font-label text-label-md font-semibold text-primary">Tambah produk upstream manual</summary><form method="POST" action="{{ route('admin.v2.providers.products.store', $provider) }}" class="mt-gutter-md grid grid-cols-1 gap-gutter-sm md:grid-cols-2">@csrf
                <input name="supplier_sku" required maxlength="50" placeholder="SKU supplier" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><input name="name" required maxlength="150" placeholder="Nama produk" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><input name="category_name" maxlength="50" placeholder="Kategori" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><input type="number" name="cost" min="0" step="0.01" required placeholder="Modal Rp" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><x-admin.v2.select name="status" :value="$upstreamProduct->status ?? 'active'" :includeBlank="false" :options="collect(['active', 'inactive', 'empty', 'maintenance'])->map(fn ($s) => ['value' => $s, 'label' => $s])->all()" /><input name="inquiry_url" maxlength="255" placeholder="Inquiry URL/path (opsional)" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><input name="payment_url" maxlength="255" placeholder="Payment URL/path (opsional)" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><button class="min-h-10 justify-self-start rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">Simpan produk</button>
            </form></details>
        </article></div>
<div x-show="activeTab === 'errors'" x-cloak x-data="{ editUpstream: '', editMessage: '', editRetryable: false }"><article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Pemetaan kode error</h2>
            <div class="mt-gutter-lg overflow-x-auto"><table class="w-full min-w-[750px] text-left text-label-sm"><thead class="bg-surface-container text-on-surface-variant"><tr><th class="p-gutter-md">RC Supplier</th><th class="p-gutter-md">Keterangan Supplier</th><th class="p-gutter-md">Routing RC Internal</th><th class="p-gutter-md">Retryable</th><th class="p-gutter-md">Aksi</th></tr></thead><tbody class="divide-y divide-outline-variant">
@forelse($provider->errorMappings as $mapping)
@php($rcInfo = $standardErrors[$mapping->internal_code] ?? null)
<tr>
    <td class="p-gutter-md font-mono font-semibold">{{ $mapping->upstream_code }}</td>
    <td class="p-gutter-md">{{ $mapping->custom_message ?: '-' }}</td>
    <td class="p-gutter-md">
        <span class="font-mono font-semibold text-primary">{{ $mapping->internal_code }}</span>
        @if($rcInfo)
            <span class="text-on-surface-variant"> — {{ $rcInfo['title'] ?? $rcInfo['default_message'] ?? '' }}</span>
        @endif
    </td>
    <td class="p-gutter-md">{{ $mapping->is_retryable ? 'Ya' : 'Tidak' }}</td>
    <td class="p-gutter-md">
        <div class="flex items-center gap-3">
            <button type="button" class="font-medium text-primary hover:underline" @click="editUpstream = @js($mapping->upstream_code); editMessage = @js($mapping->custom_message ?? ''); editRetryable = @js((bool) $mapping->is_retryable); $nextTick(() => $refs.errorForm?.scrollIntoView({ behavior: 'smooth', block: 'center' }))">Edit</button>
            <form method="POST" action="{{ route('admin.v2.providers.error_mappings.destroy', [$provider, $mapping]) }}" @submit.prevent="pendingForm = $el">@csrf @method('DELETE')<button class="text-error hover:underline">Hapus</button></form>
        </div>
    </td>
</tr>
@empty<tr><td colspan="5" class="p-gutter-xl text-center">Belum ada pemetaan khusus.</td></tr>@endforelse
</tbody></table></div><p class="mt-gutter-md text-label-sm text-on-surface-variant">Klik <strong>Edit</strong> pada baris di atas untuk mengisi form, atau isi kode supplier baru untuk menambah aturan.</p>
            <form x-ref="errorForm" method="POST" action="{{ route('admin.v2.providers.error_mappings.store', $provider) }}" class="mt-gutter-lg grid grid-cols-1 gap-gutter-sm border-t border-outline-variant pt-gutter-md sm:grid-cols-2">@csrf
                <label class="font-label text-label-sm text-on-surface-variant">RC Supplier<input name="upstream_code" x-model="editUpstream" required maxlength="50" placeholder="Contoh: 007" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"></label>
                <label class="font-label text-label-sm text-on-surface-variant">Routing RC Internal<x-admin.v2.select name="internal_code" :options="$mappingOptions" :includeBlank="false" :value="old('internal_code', $mappingOptions->first()['value'] ?? '')" /></label>
                <label class="font-label text-label-sm text-on-surface-variant sm:col-span-2">Keterangan Supplier (opsional)<input name="custom_message" x-model="editMessage" maxlength="255" placeholder="Contoh: Nomor tujuan tidak valid" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"></label>
                <label class="inline-flex items-center gap-gutter-sm font-label text-label-sm text-on-surface"><input type="hidden" name="is_retryable" value="0"><input type="checkbox" name="is_retryable" value="1" x-model="editRetryable" class="h-4 w-4 accent-teal-700">Dapat dicoba ulang</label>
                <button class="min-h-10 justify-self-start rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">Simpan mapping</button>
            </form>
        </article></div>
<div x-show="activeTab === 'security'" x-cloak class="grid grid-cols-1 xl:grid-cols-2 gap-gutter-lg items-start"><article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Circuit breaker</h2>
            <p class="mt-1 font-label text-label-sm text-on-surface-variant">Ambang gangguan dan waktu cooldown untuk routing provider.</p>
            <form method="POST" action="{{ route('admin.v2.providers.circuit_breaker.config', $provider) }}" class="mt-gutter-md flex flex-col gap-gutter-sm">@csrf @method('PUT')
                <label class="font-label text-label-sm text-on-surface-variant">Batas kegagalan<input type="number" name="failure_threshold" value="{{ old('failure_threshold', $circuitConfig['failure_threshold'] ?? 5) }}" min="1" max="50" required class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"></label>
                <label class="font-label text-label-sm text-on-surface-variant">Cooldown (detik)<input type="number" name="cooldown_seconds" value="{{ old('cooldown_seconds', $circuitConfig['cooldown_seconds'] ?? $provider->timeout_seconds) }}" min="10" max="600" required class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"></label>
                <input name="reason" maxlength="255" placeholder="Alasan perubahan (opsional)" class="min-h-10 rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"><button class="min-h-10 rounded-md border border-outline font-label text-label-sm text-on-surface">Simpan ambang</button>
            </form>
            <form method="POST" action="{{ route('admin.v2.providers.circuit_breaker.reset', $provider) }}" class="mt-gutter-md border-t border-outline-variant pt-gutter-md">@csrf
                <label class="font-label text-label-sm text-on-surface-variant">Alasan reset<input name="reason" required minlength="5" maxlength="255" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"></label>
                <button class="mt-2 min-h-10 rounded-md bg-accent px-gutter-md font-label text-label-sm font-semibold text-on-accent">Reset circuit breaker</button>
            </form>
        </article>@if(auth('admin')->user()->isSuperAdmin())
<article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-xl">
<h2 class="font-headline text-headline-md">Webhook Callback &amp; IP Whitelist</h2>
<p class="mt-gutter-md text-label-sm break-all">{{ $provider->getEffectiveCallbackUrl() }}</p>
<form method="POST" action="{{ route('admin.v2.providers.security', $provider) }}" class="mt-gutter-lg flex flex-col gap-gutter-md">@csrf @method('PUT')
<label class="text-label-sm">IP whitelist supplier<textarea name="allowed_ips" rows="4" class="mt-1 w-full rounded-md border border-outline bg-surface p-gutter-md">{{ old('allowed_ips', implode("\n", $config['callback_allowed_ips'] ?? [])) }}</textarea></label>
<p class="text-label-sm text-on-surface-variant">Satu alamat IPv4/IPv6 per baris. Kosong berarti tidak membatasi IP; validasi signature tetap berlaku.</p>
@if(in_array($provider->driver, ['MLinkGatewayDriver', \App\Domain\Ppob\Drivers\MLinkGatewayDriver::class], true))
<label class="text-label-sm">Webhook secret<input type="password" name="webhook_secret" autocomplete="new-password" minlength="16" maxlength="255" class="mt-1 w-full min-h-10 rounded-md border border-outline bg-surface px-gutter-md"></label>
<p class="text-label-sm text-on-surface-variant">Kosongkan untuk mempertahankan secret yang tersimpan.</p>
@endif
<button class="min-h-10 rounded-md bg-primary px-gutter-lg text-on-primary">Simpan keamanan callback</button>
</form>
<form method="POST" action="{{ route('admin.v2.providers.circuit_breaker.open', $provider) }}" @submit.prevent="pendingForm = $el" class="mt-gutter-xl border-t border-outline-variant pt-gutter-lg">@csrf
<label class="text-label-sm">Alasan paksa trip<input name="reason" required minlength="5" maxlength="255" class="mt-1 w-full min-h-10 rounded-md border border-outline bg-surface px-gutter-md"></label>
<button class="mt-gutter-md min-h-10 rounded-md bg-error-container text-on-error-container px-gutter-lg">Paksa trip (OPEN)</button>
</form>
</article>@endif<div class="xl:col-span-2"><article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Aktivitas supplier</h2>
            <div class="mt-gutter-md divide-y divide-outline-variant">@forelse($incidentLogs as $log)
                <div class="py-gutter-sm"><p class="font-label text-label-sm font-semibold text-on-surface">{{ str_replace('_', ' ', $log->action) }}</p><p class="mt-1 font-label text-label-sm text-on-surface-variant">{{ $log->reason ?: '-' }} &bull; {{ $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s').' WIB' }}</p></div>
            @empty<p class="font-label text-label-sm text-on-surface-variant">Belum ada aktivitas supplier tercatat.</p>@endforelse</div>
        </article></div></div>
<div x-show="pendingForm !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-gutter-lg" @keydown.escape.window="pendingForm = null">
<div role="dialog" aria-modal="true" aria-labelledby="supplier-confirm-title" class="w-full max-w-md rounded-lg bg-surface-card p-gutter-xl">
<h2 id="supplier-confirm-title" class="text-headline-md">Konfirmasi tindakan</h2><p class="mt-gutter-md text-label-md">Lanjutkan tindakan ini pada supplier {{ $provider->name }}?</p>
<div class="mt-gutter-xl flex justify-end gap-gutter-md"><button type="button" @click="pendingForm = null" class="min-h-10 px-gutter-lg rounded-md border border-outline">Batal</button><button type="button" @click="pendingForm.submit(); pendingForm = null" class="min-h-10 px-gutter-lg rounded-md bg-primary text-on-primary">Lanjutkan</button></div>
</div></div>
</div></x-admin.v2.layouts.app>
