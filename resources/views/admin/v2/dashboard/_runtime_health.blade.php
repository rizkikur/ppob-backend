@php
    $backlogSeconds = \App\Domain\Admin\Services\QueueHealthService::BACKLOG_SECONDS;
    $outboxSeconds = \App\Domain\Admin\Services\QueueHealthService::OUTBOX_SECONDS;
    $incidentLabels = [
        'unavailable' => 'Antrean tidak terbaca',
        'backlog' => 'Job menunggu lama',
        'outbox' => 'Outbox tertahan',
        'saturated' => 'Indikasi worker penuh',
    ];
    $formatAge = fn ($seconds) => $seconds === null ? '—' : ($seconds < 60
        ? $seconds.' dtk'
        : intdiv($seconds, 60).' mnt '.($seconds % 60).' dtk');
@endphp

<div class="space-y-gutter-lg p-gutter-xl">
    <div class="flex flex-wrap items-center justify-between gap-gutter-sm font-label text-label-sm text-on-surface-variant">
        <span>{{ $health['profile'] ? 'Profil lokal · port '.$health['profile'] : 'Antrean aplikasi' }}</span>
        <time datetime="{{ $health['sampledAt']->toIso8601String() }}">Diukur {{ $health['sampledAt']->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</time>
    </div>

    <dl class="grid grid-cols-1 gap-gutter-md md:grid-cols-3">
        @foreach([
            ['Worker antrean aktif', $health['workerCount'], 'Proses worker launcher yang terpantau pada profil ini.'],
            ['Worker yang melayani supplier', $health['supplierWorkerCount'], 'Worker unik yang mendengarkan antrean supplier aktif.'],
            ['Total Max Workers', $health['configuredMaxWorkers'], 'Jumlah nilai pengaturan pada supplier aktif.'],
        ] as [$label, $value, $description])
            <div class="rounded-lg bg-surface-container p-gutter-md">
                <dt class="font-label text-label-sm text-on-surface-variant">{{ $label }}</dt>
                <dd>
                    <span class="my-gutter-xs block font-headline text-headline-md text-on-surface tabular-nums">{{ $value ?? 'Tidak tersedia' }}</span>
                    <span class="block font-label text-label-sm text-on-surface-variant">{{ $description }}</span>
                </dd>
            </div>
        @endforeach
    </dl>

    <div>
        <h3 class="mb-gutter-sm font-label text-label-md font-semibold text-on-surface">Proses Laravel</h3>
        @if($health['processes'] === null)
            <p class="font-label text-label-sm text-on-surface-variant">CPU, RAM, dan jumlah worker aktual tersedia saat dashboard dapat membaca proses dari launcher Windows lokal.</p>
        @else
            <div class="overflow-x-auto rounded-md border border-outline-variant">
                <table aria-label="Proses Laravel" class="w-full text-left text-label-sm">
                    <thead class="bg-surface text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-gutter-md py-gutter-sm">Proses</th>
                            <th scope="col" class="px-gutter-md py-gutter-sm">PID</th>
                            <th scope="col" class="px-gutter-md py-gutter-sm text-right">CPU</th>
                            <th scope="col" class="px-gutter-md py-gutter-sm text-right">RAM fisik</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @foreach($health['processes'] as $process)
                            <tr>
                                <th scope="row" class="px-gutter-md py-gutter-sm font-medium text-on-surface">
                                    {{ $process['role'] === 'http' ? 'Laravel HTTP' : 'Queue worker' }}
                                    @if($process['queues'])
                                        <span class="mt-1 block font-mono text-label-sm font-normal text-on-surface-variant">{{ implode(', ', $process['queues']) }}</span>
                                    @endif
                                </th>
                                <td class="px-gutter-md py-gutter-sm font-mono text-on-surface-variant">{{ $process['pid'] }}</td>
                                <td class="whitespace-nowrap px-gutter-md py-gutter-sm text-right tabular-nums">{{ $process['cpuPercent'] === null ? '—' : number_format($process['cpuPercent'], 1, ',', '.').'%' }}</td>
                                <td class="whitespace-nowrap px-gutter-md py-gutter-sm text-right tabular-nums">{{ number_format($process['memoryMiB'], 1, ',', '.') }} MiB</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-gutter-sm font-label text-label-sm text-on-surface-variant">CPU adalah rata-rata sejak pengukuran sebelumnya dan muncul setelah dua sampel. 100% setara satu CPU logis. RAM menunjukkan working set saat pengukuran.</p>
        @endif
    </div>

    <div>
        <h3 class="mb-gutter-sm font-label text-label-md font-semibold text-on-surface">Kondisi antrean</h3>
        <div class="overflow-x-auto rounded-md border border-outline-variant">
            <table aria-label="Antrean supplier dan job umum" class="w-full text-left text-label-sm">
                <thead class="bg-surface text-on-surface-variant">
                    <tr>
                        <th scope="col" class="px-gutter-md py-gutter-sm">Supplier / Antrean</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm text-right">Worker aktif</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm text-right">Max Workers</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm text-right">Job antrean</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm text-right">Outbox</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm text-right">Gagal 24 jam</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @foreach($health['suppliers']->concat($health['otherQueues']) as $supplier)
                        @php
                            $condition = match (true) {
                                $supplier['unavailable'] === true => $incidentLabels['unavailable'],
                                $supplier['saturated'] === true => $incidentLabels['saturated'],
                                $supplier['workers'] === 0 && $supplier['pending'] > 0 => 'Worker launcher tidak terdeteksi',
                                ($supplier['oldestSeconds'] ?? 0) >= $backlogSeconds => $incidentLabels['backlog'],
                                $supplier['pending'] > 0 && $supplier['reserved'] > 0 => 'Job diproses dan masih menunggu',
                                default => null,
                            };
                        @endphp
                        <tr>
                            <th scope="row" class="px-gutter-md py-gutter-sm font-medium text-on-surface">
                                {{ $supplier['name'] }}@if($supplier['active'] === false) <span class="text-on-surface-variant">(nonaktif)</span>@endif
                                <span class="mt-1 block font-mono text-label-sm font-normal text-on-surface-variant">{{ $supplier['queue'] }}</span>
                                @if($condition)
                                    <span class="mt-1 inline-block rounded-md bg-accent-container px-gutter-xs text-on-accent-container">{{ $condition }}</span>
                                @endif
                            </th>
                            <td class="whitespace-nowrap px-gutter-md py-gutter-sm text-right tabular-nums">
                                @if($supplier['workers'] === null)
                                    —
                                @else
                                    {{ $supplier['workers'] }}
                                    @if($supplier['sharedWorkers'] > 0)
                                        <span class="block text-on-surface-variant">{{ $supplier['sharedWorkers'] }} bersama</span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-gutter-md py-gutter-sm text-right tabular-nums">{{ $supplier['maxWorkers'] ?? '—' }}</td>
                            <td class="whitespace-nowrap px-gutter-md py-gutter-sm text-right tabular-nums">
                                @if($supplier['pending'] === null)
                                    —
                                @else
                                    <span class="block font-medium">{{ $supplier['pending'] }} menunggu</span>
                                    <span class="block text-on-surface-variant">{{ $supplier['reserved'] }} direservasi</span>
                                    @if($supplier['saturated'] && $supplier['poolReserved'] > $supplier['reserved'])
                                        <span class="block text-on-surface-variant">{{ $supplier['poolReserved'] }} direservasi di pool bersama</span>
                                    @endif
                                    @if($supplier['pending'] > 0)
                                        <span class="block text-on-surface-variant">Tertua {{ $formatAge($supplier['oldestSeconds']) }}</span>
                                    @endif
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-gutter-md py-gutter-sm text-right tabular-nums">
                                {{ $supplier['outbox'] ?? '—' }}
                                @if($supplier['outboxSeconds'] !== null)
                                    <span class="block {{ $supplier['outboxSeconds'] >= $outboxSeconds ? 'text-error' : 'text-on-surface-variant' }}">
                                        {{ $supplier['outboxSeconds'] >= $outboxSeconds ? 'Tertahan' : 'Tertua' }} {{ $formatAge($supplier['outboxSeconds']) }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-gutter-md py-gutter-sm text-right tabular-nums">{{ $supplier['failed'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="mt-gutter-sm font-label text-label-sm text-on-surface-variant">
            Antrean berisi job yang siap diproses. Reservasi menunjukkan job yang sudah diambil. Outbox berisi catatan yang masih menunggu konfirmasi pengiriman ke antrean.
        </p>
        <p class="mt-gutter-xs font-label text-label-sm text-on-surface-variant">
            Indikasi worker penuh muncul saat ada job menunggu dan seluruh kapasitas worker launcher yang terpantau sedang terpakai. Satu worker bersama dihitung sekali. Max Workers adalah nilai pengaturan supplier.
        </p>
    </div>

    <div>
        <h3 class="mb-gutter-sm font-label text-label-md font-semibold text-on-surface">Riwayat kondisi antrean</h3>
        <p class="mb-gutter-sm font-label text-label-sm text-on-surface-variant">
            Mencatat saat masalah terdeteksi dan saat pulih. Ambang job menunggu {{ $backlogSeconds }} detik, outbox tertahan {{ $outboxSeconds }} detik.
            @if($health['auditOnDashboard'])
                Di lokal, dashboard terbuka ikut mencatat kondisi.
            @endif
            Scheduler mengambil sampel tiap menit. Tampil 15 kejadian terakhir.
        </p>
        <div class="overflow-x-auto rounded-md border border-outline-variant">
            <table aria-label="Riwayat kondisi antrean" class="w-full text-left text-label-sm">
                <thead class="bg-surface text-on-surface-variant">
                    <tr>
                        <th scope="col" class="px-gutter-md py-gutter-sm">Antrean / Kondisi</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm">Saat terdeteksi</th>
                        <th scope="col" class="px-gutter-md py-gutter-sm">Terdeteksi / Pulih</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant">
                    @forelse($health['incidents'] as $incident)
                        <tr>
                            <th scope="row" class="whitespace-nowrap px-gutter-md py-gutter-sm font-medium text-on-surface">
                                {{ $incidentLabels[$incident->kind] ?? $incident->kind }}
                                <span class="block font-mono text-label-sm font-normal text-on-surface-variant">{{ $incident->queue }}</span>
                            </th>
                            <td class="px-gutter-md py-gutter-sm tabular-nums text-on-surface-variant">
                                {{ $incident->pending ?? '—' }} menunggu · {{ $incident->reserved ?? '—' }} direservasi · {{ $incident->outbox ?? '—' }} di outbox
                                <span class="block">Job tertua {{ $formatAge($incident->oldest_seconds) }} · Outbox tertua {{ $formatAge($incident->outbox_seconds) }}</span>
                                @if($incident->kind === 'saturated' && $incident->pool_reserved > $incident->reserved)
                                    <span class="block">{{ $incident->pool_reserved }} direservasi di pool bersama</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-gutter-md py-gutter-sm tabular-nums">
                                <span class="block">{{ \Illuminate\Support\Carbon::parse($incident->detected_at)->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</span>
                                @if($incident->resolved_at)
                                    <span class="block text-success">{{ \Illuminate\Support\Carbon::parse($incident->resolved_at)->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB</span>
                                @else
                                    <span class="block text-on-surface-variant">Pemulihan belum tercatat</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-gutter-md py-gutter-lg text-center text-on-surface-variant">Belum ada kejadian antrean yang tercatat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
