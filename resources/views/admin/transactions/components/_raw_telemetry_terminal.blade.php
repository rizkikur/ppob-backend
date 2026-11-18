<div x-data="{
        telemetryTab: 'all',
        copied: false,
        copiedClient: false,
        copiedSupplier: false,
        copiedInternal: false,
        copyText(text, flag) {
            navigator.clipboard.writeText(text);
            this[flag] = true;
            setTimeout(() => this[flag] = false, 2000);
        }
     }"
     class="bg-slate-900/90 backdrop-blur-md rounded-2xl border border-slate-800 shadow-2xl overflow-hidden space-y-0">

    {{-- Card Header ala Terminal Console --}}
    <div class="px-5 py-4 border-b border-slate-800 bg-slate-950/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
                <svg class="w-4 h-4 font-mono" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-sm font-bold text-white tracking-wide uppercase font-mono">Telemetry & Percakapan Engine</h2>
                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                        RAW ENGINE STREAM
                    </span>
                </div>
                <p class="text-[11px] text-slate-400 font-mono">Jejak telemetri presisi milidetik: Request Klien, Outbound Vendor, Webhook Callback & Lifecycle</p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button type="button"
                    @click="copyText({{ json_encode($telemetry['raw_terminal_output'] ?? '') }}, 'copied')"
                    class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 hover:text-white border border-slate-700 text-xs font-mono font-medium transition-colors flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                <span x-text="copied ? 'Tersalin!' : 'Salin Seluruh Log'">Salin Seluruh Log</span>
            </button>
        </div>
    </div>

    {{-- Terminal Navigation Tabs --}}
    <div class="flex flex-wrap items-center gap-2 px-5 py-2.5 bg-slate-950/40 border-b border-slate-800/80 text-xs font-mono">
        <button type="button"
                @click="telemetryTab = 'all'"
                :class="telemetryTab === 'all' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white hover:bg-slate-800'"
                class="px-3 py-1.5 rounded-lg transition-colors flex items-center gap-1.5">
            <span>Semua Stream</span>
        </button>

        <button type="button"
                @click="telemetryTab = 'client'"
                :class="telemetryTab === 'client' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white hover:bg-slate-800'"
                class="px-3 py-1.5 rounded-lg transition-colors flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
            <span>1. Log Klien (In/Out)</span>
        </button>

        <button type="button"
                @click="telemetryTab = 'supplier'"
                :class="telemetryTab === 'supplier' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white hover:bg-slate-800'"
                class="px-3 py-1.5 rounded-lg transition-colors flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-amber-400"></span>
            <span>2. Log Supplier (Out/In)</span>
        </button>

        <button type="button"
                @click="telemetryTab = 'internal'"
                :class="telemetryTab === 'internal' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-400 hover:text-white hover:bg-slate-800'"
                class="px-3 py-1.5 rounded-lg transition-colors flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
            <span>3. Log Internal Lifecycle</span>
        </button>
    </div>

    {{-- Terminal Body Console --}}
    <div class="p-5 bg-slate-950 font-mono text-xs leading-relaxed space-y-4 max-h-[500px] overflow-y-auto">
        {{-- SECTION 1: LOG KLIEN --}}
        <div x-show="telemetryTab === 'all' || telemetryTab === 'client'" class="space-y-2">
            <div class="flex items-center justify-between text-[11px] text-slate-400 uppercase tracking-wider pb-1 border-b border-slate-800/80">
                <span class="text-cyan-400 font-bold flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-cyan-400 animate-pulse"></span>
                    LOG KLIEN (INBOUND DARI MOBILE / PARTNER & OUTBOUND RESPON)
                </span>
                <button type="button"
                        @click="copyText({{ json_encode(collect($telemetry['client_logs'] ?? [])->pluck('raw')->implode("\n")) }}, 'copiedClient')"
                        class="text-indigo-400 hover:text-indigo-300 text-[10px]">
                    <span x-text="copiedClient ? 'Tersalin!' : 'Salin Log Klien'">Salin Log Klien</span>
                </button>
            </div>

            <div class="space-y-1.5 pl-1">
                @forelse($telemetry['client_logs'] ?? [] as $cl)
                    <div class="p-2 rounded-lg bg-slate-900/60 border border-slate-800/80 hover:border-slate-700 transition-colors">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-slate-400 text-[11px]">{{ $cl['time'] }}</span>
                            <span class="text-slate-600">|</span>
                            @if($cl['type'] === 'IN')
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-cyan-500/10 text-cyan-400 border border-cyan-500/30">[IN ]</span>
                                <span class="text-slate-300">Fr: <span class="text-white">{{ $cl['ip'] }}</span></span>
                            @else
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/30">[OUT]</span>
                                <span class="text-slate-300">To: <span class="text-white">{{ $cl['ip'] }}</span></span>
                            @endif
                        </div>
                        <div class="mt-1.5 text-slate-300 break-all select-all font-mono text-[11px] pl-2 border-l-2 {{ $cl['type'] === 'IN' ? 'border-cyan-500/50' : 'border-emerald-500/50' }}">
                            <span class="text-slate-500 font-bold">D:</span>
                            <span class="{{ $cl['type'] === 'IN' ? 'text-cyan-300' : 'text-emerald-300' }}">{{ json_encode($cl['data'], JSON_UNESCAPED_SLASHES) }}</span>
                        </div>
                    </div>
                @empty
                    <div class="text-slate-600 italic text-[11px]">Belum ada stream data klien tercatat.</div>
                @endforelse
            </div>
        </div>

        {{-- SECTION 2: LOG SUPPLIER --}}
        <div x-show="telemetryTab === 'all' || telemetryTab === 'supplier'" class="space-y-2 pt-2">
            <div class="flex items-center justify-between text-[11px] text-slate-400 uppercase tracking-wider pb-1 border-b border-slate-800/80">
                <span class="text-amber-400 font-bold flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                    LOG SUPPLIER / VENDOR (OUTBOUND HIT & INBOUND RESPON / CALLBACK)
                </span>
                <button type="button"
                        @click="copyText({{ json_encode(collect($telemetry['supplier_logs'] ?? [])->pluck('raw')->implode("\n")) }}, 'copiedSupplier')"
                        class="text-indigo-400 hover:text-indigo-300 text-[10px]">
                    <span x-text="copiedSupplier ? 'Tersalin!' : 'Salin Log Supplier'">Salin Log Supplier</span>
                </button>
            </div>

            <div class="space-y-1.5 pl-1">
                @forelse($telemetry['supplier_logs'] ?? [] as $sl)
                    <div class="p-2 rounded-lg bg-slate-900/60 border border-slate-800/80 hover:border-slate-700 transition-colors">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-slate-400 text-[11px]">{{ $sl['time'] }}</span>
                            <span class="text-slate-600">|</span>
                            @if($sl['type'] === 'OUT')
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-500/10 text-amber-400 border border-amber-500/30">[OUT]</span>
                                <span class="text-slate-400">TLSv1.3 To: <span class="text-white">{{ $sl['target'] }}</span></span>
                            @elseif($sl['type'] === 'IN')
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-500/10 text-sky-400 border border-sky-500/30">[IN ]</span>
                                <span class="text-slate-400">TLSv1.3 Fr: <span class="text-white">{{ $sl['target'] }}</span></span>
                            @else
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-500/10 text-purple-400 border border-purple-500/30">[CALLBACK]</span>
                                <span class="text-slate-400">TLSv1.3 Webhook Fr: <span class="text-white">{{ $sl['target'] }}</span></span>
                            @endif
                        </div>
                        <div class="mt-1.5 text-slate-300 break-all select-all font-mono text-[11px] pl-2 border-l-2 {{ $sl['type'] === 'OUT' ? 'border-amber-500/50' : ($sl['type'] === 'IN' ? 'border-sky-500/50' : 'border-purple-500/50') }}">
                            <span class="text-slate-500 font-bold">D:</span>
                            <span class="{{ $sl['type'] === 'OUT' ? 'text-amber-300' : ($sl['type'] === 'IN' ? 'text-sky-300' : 'text-purple-300') }}">{{ json_encode($sl['data'], JSON_UNESCAPED_SLASHES) }}</span>
                        </div>
                    </div>
                @empty
                    <div class="text-slate-600 italic text-[11px]">Belum ada stream percakapan supplier tercatat.</div>
                @endforelse
            </div>
        </div>

        {{-- SECTION 3: LOG INTERNAL LIFECYCLE --}}
        <div x-show="telemetryTab === 'all' || telemetryTab === 'internal'" class="space-y-2 pt-2">
            <div class="flex items-center justify-between text-[11px] text-slate-400 uppercase tracking-wider pb-1 border-b border-slate-800/80">
                <span class="text-emerald-400 font-bold flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    LOG INTERNAL LIFECYCLE & ROUTING ENGINE
                </span>
                <button type="button"
                        @click="copyText({{ json_encode(collect($telemetry['internal_logs'] ?? [])->pluck('raw')->implode("\n")) }}, 'copiedInternal')"
                        class="text-indigo-400 hover:text-indigo-300 text-[10px]">
                    <span x-text="copiedInternal ? 'Tersalin!' : 'Salin Log Internal'">Salin Log Internal</span>
                </button>
            </div>

            <div class="space-y-1.5 pl-1">
                @forelse($telemetry['internal_logs'] ?? [] as $il)
                    <div class="p-2 rounded-lg bg-slate-900/60 border border-slate-800/80 hover:border-slate-700 transition-colors">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-slate-400 text-[11px]">{{ $il['time'] }}</span>
                            <span class="text-slate-600">|</span>
                            @php
                                $stageBadge = match($il['stage']) {
                                    'RCV' => 'bg-indigo-500/10 text-indigo-400 border-indigo-500/30',
                                    'RTE' => 'bg-cyan-500/10 text-cyan-400 border-cyan-500/30',
                                    'WLT' => 'bg-amber-500/10 text-amber-400 border-amber-500/30',
                                    'FIN' => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
                                    default => 'bg-slate-500/10 text-slate-400 border-slate-500/30',
                                };
                            @endphp
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold border {{ $stageBadge }}">[{{ $il['stage'] }}]</span>
                            <span class="text-slate-200">{{ $il['message'] }}</span>
                        </div>
                    </div>
                @empty
                    <div class="text-slate-600 italic text-[11px]">Belum ada lifecycle internal tercatat.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

