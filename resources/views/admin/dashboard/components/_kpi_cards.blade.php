<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    {{-- Card 1: GMV --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
        <div class="flex items-center justify-between">
            <span class="text-sm font-medium text-slate-300">GMV</span>
        </div>
        <div class="mt-4">
            <div class="text-2xl font-semibold tabular-nums text-white tracking-tight" x-text="formatRupiah(metrics.gmv_today)">
                Rp {{ number_format($metrics['gmv_today'] ?? 0, 0, ',', '.') }}
            </div>
            <p class="mt-1 text-xs text-slate-400 flex items-center gap-1.5">
                <span class="text-emerald-400 font-medium">Omzet Sukses</span>
            </p>
        </div>
    </div>

    {{-- Card 2: Gross Profit --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
        <div class="flex items-center justify-between">
            <span class="text-sm font-medium text-slate-300">Gross Profit</span>
        </div>
        <div class="mt-4">
            @if(is_null($metrics['profit_today']))
                <div class="text-2xl font-semibold tabular-nums text-slate-500 tracking-wider">
                    Rp ***
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Disamarkan (Akses Terbatas Peran)
                </p>
            @else
                <div class="text-2xl font-semibold tabular-nums text-emerald-400 tracking-tight" x-text="formatRupiah(metrics.profit_today)">
                    Rp {{ number_format($metrics['profit_today'] ?? 0, 0, ',', '.') }}
                </div>
                <p class="mt-1 text-xs text-slate-400">
                    Margin transaksi sukses
                </p>
            @endif
        </div>
    </div>

    {{-- Card 3: Total Transaksi --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
        <div class="flex items-center justify-between">
            <span class="text-sm font-medium text-slate-300">Volume Transaksi</span>
        </div>
        <div class="mt-4">
            <div class="text-2xl font-semibold tabular-nums text-white tracking-tight" x-text="metrics.transactions_count">
                {{ number_format($metrics['transactions_count'] ?? 0) }}
            </div>
            <div class="mt-1 flex items-center gap-2 text-xs text-slate-400">
                <span class="text-emerald-400 font-medium" x-text="`${metrics.success_count} Sukses`">{{ $metrics['success_count'] ?? 0 }} Sukses</span>
                <span>•</span>
                <span class="text-rose-400 font-medium" x-text="`${metrics.failed_count} Gagal`">{{ $metrics['failed_count'] ?? 0 }} Gagal</span>
            </div>
        </div>
    </div>

    {{-- Card 4: Success Rate --}}
    <div class="bg-slate-900 border border-slate-800 rounded-xl p-5">
        <div class="flex items-center justify-between">
            <span class="text-sm font-medium text-slate-300">Success Rate</span>
        </div>
        <div class="mt-4">
            <div class="text-2xl font-semibold tabular-nums text-white tracking-tight" x-text="`${metrics.success_rate}%`">
                {{ $metrics['success_rate'] ?? 0 }}%
            </div>
            <div class="mt-2 w-full bg-slate-800 rounded-full h-1.5 overflow-hidden">
                <div class="bg-indigo-500 h-1.5 rounded-full transition-all duration-500"
                     :style="`width: ${metrics.success_rate}%`"
                     style="width: {{ $metrics['success_rate'] ?? 0 }}%"></div>
            </div>
        </div>
    </div>
</div>
