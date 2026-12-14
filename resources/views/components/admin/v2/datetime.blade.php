@props([
    'id' => null,
    'name',
    'label' => null,
    'value' => '',
    'placeholder' => 'Pilih tanggal & waktu',
    'required' => false,
    'triggerClass' => null,
])

@php
    $inputId = $id ?? 'datetime-'.$name;
    $btnClass = $triggerClass ?? 'min-h-10 w-full px-gutter-md py-gutter-xs bg-surface border rounded-xl font-label text-label-sm text-left flex items-center justify-between gap-gutter-sm transition-colors duration-100 focus:outline-none focus:ring-1 focus:ring-primary';
@endphp

<div data-datetime-name="{{ $name }}"
     x-data="singleDateTimePicker({
        value: @js((string) $value),
        placeholder: @js($placeholder)
     })"
     x-modelable="value"
     @click.window="handleOutsideClick($event)"
     @scroll.window.capture="if (open) updatePosition()"
     @resize.window="if (open) updatePosition()"
     @keydown.escape.window="open = false"
     {{ $attributes->merge(['class' => 'relative flex flex-col gap-gutter-xs']) }}>
    @if($label)
        <label for="{{ $inputId }}" class="font-label text-label-sm text-on-surface-variant">{{ $label }}</label>
    @endif

    <input type="text"
           name="{{ $name }}"
           :value="value"
           tabindex="-1"
           aria-hidden="true"
           class="sr-only"
           @if($required) required @endif>

    <button type="button"
            id="{{ $inputId }}"
            x-ref="trigger"
            @click="toggle()"
            :aria-expanded="open"
            class="{{ $btnClass }}"
            :class="open ? 'border-primary ring-1 ring-primary' : 'border-outline hover:border-on-surface-variant'">
        <span class="flex items-center gap-gutter-sm min-w-0">
            <span class="material-symbols-outlined text-title-md text-primary shrink-0">calendar_today</span>
            <span class="tabular-nums truncate" :class="value ? 'text-on-surface font-medium' : 'text-on-surface-variant'" x-text="displayValue">{{ $placeholder }}</span>
        </span>
        <span class="material-symbols-outlined text-title-md text-on-surface-variant shrink-0 transition-transform duration-150" :class="open ? 'rotate-180' : ''">expand_more</span>
    </button>

    {{-- Modern DateTime Calendar Popover --}}
    <template x-teleport="body">
        <div x-show="open"
             x-ref="panel"
             x-cloak
             x-transition.opacity.duration.150ms
             :style="panelStyle"
             class="w-[304px] bg-surface-card border border-outline-variant rounded-xl shadow-xl p-gutter-lg flex flex-col gap-gutter-md">

            {{-- Month Header --}}
            <div class="flex items-center justify-between">
                <button type="button" @click="prevMonth()" class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center text-on-surface-variant hover:text-on-surface transition-colors" aria-label="Bulan sebelumnya">
                    <span class="material-symbols-outlined text-title-md">chevron_left</span>
                </button>
                <span class="font-headline text-label-lg text-on-surface" x-text="monthLabel"></span>
                <button type="button" @click="nextMonth()" class="w-8 h-8 rounded-lg hover:bg-surface-container flex items-center justify-center text-on-surface-variant hover:text-on-surface transition-colors" aria-label="Bulan berikutnya">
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
                                    @click="pickDate(cell.iso)"
                                    class="w-8 h-8 font-label text-label-sm tabular-nums flex items-center justify-center rounded-lg transition-colors duration-100"
                                    :class="datePart === cell.iso
                                        ? 'bg-primary text-on-primary font-semibold'
                                        : 'text-on-surface hover:bg-surface-container'"
                                    x-text="cell.day">
                            </button>
                        </template>
                    </div>
                </template>
            </div>

            {{-- Time Selector (WIB) --}}
            <div class="pt-gutter-sm border-t border-outline-variant flex items-center justify-between gap-2">
                <span class="font-label text-label-sm text-on-surface-variant">Jam (WIB)</span>
                <div class="flex items-center gap-1 font-mono text-sm">
                    <input type="number" min="0" max="23" x-model="hour" @change="onTimeInput()"
                           aria-label="Jam"
                           class="w-12 rounded-lg border border-outline bg-surface px-1.5 py-1 text-center text-on-surface tabular-nums focus:outline-none focus:border-primary">
                    <span class="text-on-surface-variant font-bold">:</span>
                    <input type="number" min="0" max="59" x-model="minute" @change="onTimeInput()"
                           aria-label="Menit"
                           class="w-12 rounded-lg border border-outline bg-surface px-1.5 py-1 text-center text-on-surface tabular-nums focus:outline-none focus:border-primary">
                    <span class="text-on-surface-variant font-bold">:</span>
                    <input type="number" min="0" max="59" x-model="second" @change="onTimeInput()"
                           aria-label="Detik"
                           class="w-12 rounded-lg border border-outline bg-surface px-1.5 py-1 text-center text-on-surface tabular-nums focus:outline-none focus:border-primary">
                </div>
            </div>

            {{-- Quick Actions --}}
            <div class="pt-gutter-sm border-t border-outline-variant flex items-center justify-between font-label text-label-sm">
                <button type="button" @click="pickNow()" class="text-primary font-semibold hover:underline">Sekarang</button>
                <div class="flex items-center gap-3">
                    @if(!$required)
                        <button type="button" @click="clear()" class="text-on-surface-variant hover:text-on-surface">Kosongkan</button>
                    @endif
                    <button type="button" @click="open = false" class="rounded-lg bg-primary px-3 py-1 text-on-primary font-semibold hover:opacity-90">Selesai</button>
                </div>
            </div>
        </div>
    </template>
</div>
