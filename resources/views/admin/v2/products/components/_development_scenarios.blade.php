@use('App\Domain\Ppob\Drivers\SandboxDriver')

<details class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
    <summary class="cursor-pointer font-semibold text-on-surface">Development · Nomor dan ID uji Flutter</summary>
    <p class="mt-gutter-sm text-label-sm text-on-surface-variant">
        Gunakan nomor atau ID ini pada API transaksi biasa. Callback simulasi diproses oleh antrean supplier_sandbox.
    </p>
    <div id="development-scenarios" class="mt-gutter-md overflow-x-auto">
        <table class="w-full text-left text-label-sm">
            <thead class="bg-surface-container text-on-surface-variant">
                <tr>
                    @foreach(['SKU', 'Sukses', 'Gagal', 'Pending', 'Callback gagal', 'Callback sukses'] as $label)
                        <th scope="col" class="whitespace-nowrap p-gutter-md">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant">
                @foreach(array_keys(config('ppob.sandbox.products')) as $sku)
                    <tr>
                        <th scope="row" class="whitespace-nowrap p-gutter-md font-mono">{{ $sku }}</th>
                        @foreach(SandboxDriver::destinationsFor($sku) as $number)
                            <td class="whitespace-nowrap p-gutter-md font-mono">{{ $number }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
