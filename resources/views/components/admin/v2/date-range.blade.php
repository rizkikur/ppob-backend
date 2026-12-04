@props([
    'startDate' => '',
    'endDate' => '',
    'maxDays' => 31,
])

<div x-data="dateRangePicker({ startDate: @js($startDate), endDate: @js($endDate), maxDays: @js($maxDays) })"
     x-init="$watch('dateStart', v => startDate = v); $watch('dateEnd', v => endDate = v)"
     @click.outside="open = false"
     @keydown.escape.window="open = false"
     class="relative">

    <button type="button"
            @click="open = !open"
            class="min-h-10 px-gutter-md py-gutter-xs bg-surface-card border rounded-md font-label text-label-sm text-on-surface flex items-center gap-gutter-sm transition-colors duration-100 focus:outline-none focus:ring-1 focus:ring-primary"
            :class="open ? 'border-primary ring-1 ring-primary' : 'border-outline hover:border-on-surface-variant'">
        <span class="material-symbols-outlined text-title-md text-primary">calendar_month</span>
        <span class="tabular-nums font-medium" x-text="displayRange">Pilih rentang tanggal</span>
        <span class="material-symbols-outlined text-title-md text-on-surface-variant transition-transform duration-150" :class="open ? 'rotate-180' : ''">expand_more</span>
    </button>

    {{-- Modern Calendar Popover --}}
    <div x-show="open"
         x-cloak
         x-transition.opacity.duration.150ms
         class="absolute left-0 top-full mt-2 z-50 w-80 bg-surface-card border border-outline-variant rounded-lg shadow-xl p-gutter-lg flex flex-col gap-gutter-md">

        {{-- Month Header --}}
        <div class="flex items-center justify-between">
            <button type="button" @click="prevMonth()" class="w-8 h-8 rounded-md hover:bg-surface-container flex items-center justify-center text-on-surface-variant hover:text-on-surface transition-colors" aria-label="Bulan sebelumnya">
                <span class="material-symbols-outlined text-title-md">chevron_left</span>
            </button>
            <span class="font-headline text-label-lg text-on-surface" x-text="monthLabel"></span>
            <button type="button" @click="nextMonth()" class="w-8 h-8 rounded-md hover:bg-surface-container flex items-center justify-center text-on-surface-variant hover:text-on-surface transition-colors" aria-label="Bulan berikutnya">
                <span class="material-symbols-outlined text-title-md">chevron_right</span>
            </button>
        </div>

        {{-- Weekday Labels --}}
        <div class="grid grid-cols-7 text-center">
            @foreach(['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'] as $wd)
                <span class="font-label text-label-sm text-on-surface-variant py-1">{{ $wd }}</span>
            @endforeach
        </div>

        {{-- Calendar Grid --}}
        <div class="grid grid-cols-7 gap-y-1">
            <template x-for="(cell, idx) in calendarDays" :key="idx">
                <div class="flex items-center justify-center">
                    <template x-if="cell">
                        <button type="button"
                                @click="pick(cell.iso)"
                                @mouseenter="if (startDate && !endDate) hoverDate = cell.iso"
                                class="w-9 h-9 font-label text-label-sm tabular-nums flex items-center justify-center transition-colors duration-100"
                                :class="{
                                    'bg-primary text-on-primary font-semibold rounded-md': isStartOrEnd(cell.iso),
                                    'bg-primary-container text-on-primary-container rounded-none': isInRange(cell.iso),
                                    'text-on-surface hover:bg-surface-container rounded-md': !isStartOrEnd(cell.iso) && !isInRange(cell.iso)
                                }"
                                x-text="cell.day">
                        </button>
                    </template>
                </div>
            </template>
        </div>

        {{-- Range Limit Error --}}
        <p x-show="rangeError" x-cloak x-text="rangeError" class="font-label text-label-sm text-error"></p>

        {{-- Helper Footer --}}
        <div class="pt-gutter-sm border-t border-outline-variant flex items-center justify-between font-label text-label-sm text-on-surface-variant">
            <span x-text="startDate && !endDate ? 'Klik tanggal akhir (maks. ' + maxDays + ' hari)...' : 'Pilih tanggal awal & akhir (maks. ' + maxDays + ' hari)'"></span>
            <button type="button" @click="open = false" class="text-primary font-semibold hover:underline">Tutup</button>
        </div>
    </div>
</div>
