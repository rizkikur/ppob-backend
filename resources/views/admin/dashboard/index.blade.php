@if (request()->query('ui') === 'v2')
    @include('admin.dashboard.v2')
@else
<x-admin.layouts.app>
    {{-- Poller & Chart Controller Script --}}
    @include('admin.dashboard.components._dashboard_poller_script')

    <div x-data="dashboardPoller()" class="space-y-6">
        {{-- Header Status Bar --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight text-white">Dashboard</h1>
                <p class="mt-1 text-base text-slate-400">Pantau transaksi, antrean kerja, dan kondisi supplier.</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('admin.dashboard', ['ui' => 'v2']) }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-700 px-3 text-sm font-medium text-slate-200 hover:bg-slate-800">Coba dashboard V2</a>
                {{-- Live SSE Toggle Button --}}
                <button type="button"
                        @click="toggleLiveStream()"
                        :class="isLive ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30' : 'bg-slate-900 text-slate-400 border-slate-800 hover:text-slate-200'"
                        :aria-pressed="isLive"
                        class="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3.5 text-sm font-medium">
                    <span class="relative flex h-2 w-2">
                        <span :class="isLive ? 'bg-emerald-500' : 'bg-slate-500'" class="relative inline-flex rounded-full h-2 w-2"></span>
                    </span>
                    <span x-text="isLive ? 'Live aktif' : 'Aktifkan live'">Aktifkan live</span>
                </button>

                <button type="button" @click="fetchMetrics()" :disabled="isRefreshing"
                        class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-700 px-3 text-sm font-medium text-slate-200 hover:bg-slate-800 disabled:opacity-60">
                    <svg class="w-4 h-4" :class="isRefreshing ? 'animate-spin text-indigo-400' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Perbarui</span>
                </button>
            </div>
        </div>

        <p x-show="refreshError" x-cloak x-text="refreshError" role="alert" class="text-sm text-rose-300"></p>

        <section aria-labelledby="work-queue-heading">
            <h2 id="work-queue-heading" class="mb-3 text-lg font-semibold text-white">Antrean kerja</h2>
            @include('admin.dashboard.components._action_queue_cards')
        </section>

        <section aria-labelledby="dashboard-summary-heading">
            <h2 id="dashboard-summary-heading" class="mb-3 text-lg font-semibold text-white">Ringkasan hari ini</h2>
            @include('admin.dashboard.components._kpi_cards')
        </section>

        {{-- 3. Trend Chart & Provider Status --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2">
                @include('admin.dashboard.components._transaction_chart')
            </div>
            <div class="lg:col-span-1">
                @include('admin.dashboard.components._provider_status_card')
            </div>
        </div>
    </div>
</x-admin.layouts.app>

@endif
