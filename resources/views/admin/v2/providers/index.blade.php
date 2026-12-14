<x-admin.v2.layouts.app title="Supplier" pageTitle="Supplier" pageSubtitle="Pantau saldo deposit, status koneksi, dan konfigurasi supplier PPOB.">
@if(\App\Domain\Ppob\Drivers\SandboxDriver::enabled())
    <div class="flex flex-wrap items-center justify-between gap-gutter-md rounded-lg border border-outline-variant bg-surface-card p-gutter-md text-label-sm">
        <p><strong>Development</strong> · Supplier simulasi untuk Flutter dan klien.</p>
        <a href="{{ route('admin.v2.products.index') }}#development-scenarios" data-no-seamless class="font-semibold text-primary">Lihat skenario produk</a>
    </div>
@elseif($providers->contains('name', 'M-Link Dev'))
    <p class="rounded-lg border border-outline-variant bg-surface-card p-gutter-md text-label-sm">
        <strong>M-Link Dev</strong> · Koneksi HTTP nyata ke endpoint pengujian supplier.
    </p>
@endif
<div x-data="{ checking: false, message: '', async checkAll() { this.checking = true; let ok = 0; let failed = 0; for (const url of @js($providers->map(fn ($p) => route('admin.v2.providers.check_balance', $p))->values())) { try { const response = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } }); const data = await response.json(); if (response.ok &amp;&amp; data.success) { ok++; } else { failed++; } } catch (e) { failed++; } } this.message = ok + ' supplier diperbarui; ' + failed + ' belum tersedia atau gagal. Muat ulang untuk melihat saldo terbaru.'; this.checking = false; } }" class="flex flex-wrap justify-end items-center gap-gutter-md">
<p role="status" x-text="message" class="text-label-sm text-on-surface-variant"></p>
<button type="button" @click="checkAll()" :disabled="checking" class="min-h-10 rounded-md border border-outline px-gutter-lg disabled:opacity-50" x-text="checking ? 'Memeriksa saldo…' : 'Cek Semua Saldo'">Cek Semua Saldo</button>
@if(auth('admin')->user()->isSuperAdmin())<a href="{{ route('admin.v2.providers.create') }}" class="inline-flex items-center min-h-10 rounded-md bg-primary text-on-primary px-gutter-lg">Tambah Supplier</a>@endif
</div>
<section class="grid grid-cols-2 xl:grid-cols-4 gap-gutter-lg">
@foreach(['Supplier aktif' => $providers->where('is_active', true)->count().' / '.$providers->count(), 'Total deposit' => 'Belum tersedia', 'Latensi rata-rata' => 'Belum diperiksa', 'Success rate (24 jam)' => 'Belum tersedia'] as $label => $value)
<article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-xl"><p class="text-label-sm text-on-surface-variant">{{ $label }}</p><p class="mt-gutter-md font-headline text-headline-md">{{ $value }}</p></article>
@endforeach
</section>
<section class="rounded-lg border border-outline-variant bg-surface-card overflow-x-auto" aria-label="Manajemen Supplier">
<table class="w-full min-w-[1000px] text-left text-label-sm">
<thead class="bg-surface-container text-on-surface-variant"><tr>@foreach(['Supplier', 'Saldo deposit', 'SKU', 'Latensi', 'Success', 'Status', 'Circuit', 'Aksi'] as $heading)<th class="p-gutter-lg">{{ $heading }}</th>@endforeach</tr></thead>
<tbody class="divide-y divide-outline-variant">
@forelse($providers as $provider)
@php
$state = strtoupper(str_replace('_', '-', $provider->circuit_state ?? 'CLOSED'));
$balance = cache()->get('provider:v2:'.$provider->id.':balance');
$style = match($state) { 'CLOSED' => 'bg-success-container text-on-success-container', 'HALF-OPEN' => 'bg-accent-container text-on-accent-container', default => 'bg-error-container text-on-error-container' };
@endphp
<tr class="hover:bg-surface">
<td class="p-gutter-lg"><p class="font-semibold text-label-md">{{ $provider->name }}</p><p class="font-mono text-on-surface-variant">{{ $provider->code }}</p></td>
<td class="p-gutter-lg">{{ $balance['balance_formatted'] ?? 'Belum diperiksa' }}@if($balance)<p class="text-on-surface-variant">{{ $balance['checked_at'] }}</p>@endif</td>
<td class="p-gutter-lg">{{ number_format($provider->upstream_products_count ?? 0) }}</td>
<td class="p-gutter-lg">Belum tersedia</td><td class="p-gutter-lg">Belum tersedia</td>
<td class="p-gutter-lg">{{ $provider->is_active ? 'Aktif' : 'Nonaktif' }}</td>
<td class="p-gutter-lg"><span class="rounded-full px-gutter-sm py-gutter-xs {{ $style }}">{{ $state }}</span></td>
<td class="p-gutter-lg"><a href="{{ route('admin.v2.providers.show', $provider) }}" data-no-seamless class="inline-flex min-h-10 items-center rounded-md border border-outline px-gutter-md text-primary">Konfigurasi</a></td>
</tr>
@empty
<tr><td colspan="8" class="p-gutter-xl text-center">Belum ada supplier terdaftar.</td></tr>
@endforelse
</tbody></table>
</section>
</x-admin.v2.layouts.app>
