@php
    $provider = new \App\Domain\Product\Models\Provider(['priority' => 1, 'max_workers' => 1, 'rate_limit_per_minute' => 60, 'timeout_seconds' => 30, 'balance_alert_threshold_cents' => 0, 'supports_balance_api' => false]);
    $config = [];
@endphp
<x-admin.v2.layouts.app title="Tambah Supplier" pageTitle="Tambah Supplier / Biller Baru" pageSubtitle="Daftarkan koneksi supplier, lalu periksa konfigurasi sebelum mengaktifkannya.">
    <a href="{{ route('admin.v2.providers.index') }}" class="text-primary">Kembali ke Supplier</a>
    @if($errors->any())<div role="alert" class="rounded-lg bg-error-container p-gutter-lg text-on-error-container"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
    @include('admin.v2.providers.components._settings')
</x-admin.v2.layouts.app>
