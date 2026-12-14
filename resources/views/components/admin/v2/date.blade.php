@props([
    'id' => null,
    'name',
    'label' => null,
    'value' => '',
    'defaultValue' => '',
    'placeholder' => 'Pilih tanggal',
    'submitOnChange' => false,
    'required' => false,
])

@php
    $inputId = $id ?? 'date-'.$name;
@endphp

<div data-date-name="{{ $name }}"
     x-data="singleDatePicker({
        date: @js((string) $value),
        defaultDate: @js((string) $defaultValue),
        placeholder: @js($placeholder),
        submitOnChange: @js((bool) $submitOnChange)
     })"
     x-modelable="date"
     @v2:filters-reset.window="reset()"
     @v1:filters-reset.window="reset()"
     @click.window="handleOutsideClick($event)"
     @scroll.window.capture="if (open) updatePosition()"
     @resize.window="if (open) updatePosition()"
     @keydown.escape.window="open = false"
     {{ $attributes->merge(['class' => 'relative flex flex-col gap-gutter-xs']) }}>
    @if($label)
        <label for="{{ $inputId }}" class="font-label text-label-sm text-on-surface-variant">{{ $label }}</label>
    @endif

    <input type="hidden" name="{{ $name }}" :value="date" @if($required) required @endif>

    <button type="button"
            id="{{ $inputId }}"
            x-ref="trigger"
            @click="toggle()"
            :aria-expanded="open"
            class="min-h-10 w-full px-gutter-md py-gutter-xs bg-surface border rounded-xl font-label text-label-sm text-left flex items-center justify-between gap-gutter-sm transition-colors duration-100 focus:outline-none focus:ring-1 focus:ring-primary"
            :class="open ? 'border-primary ring-1 ring-primary' : 'border-outline hover:border-on-surface-variant'">
        <span class="flex items-center gap-gutter-sm min-w-0">
            <span class="material-symbols-outlined text-title-md text-primary shrink-0">calendar_today</span>
            <span class="tabular-nums truncate" :class="date ? 'text-on-surface font-medium' : 'text-on-surface-variant'" x-text="displayDate">{{ $placeholder }}</span>
        </span>
        <span class="material-symbols-outlined text-title-md text-on-surface-variant shrink-0 transition-transform duration-150" :class="open ? 'rotate-180' : ''">expand_more</span>
    </button>

    {{-- Modern Single Date Calendar Popover --}}
    <template x-teleport="body">
        <div x-show="open"
             x-ref="panel"
             x-cloak
             x-transition.opacity.duration.150ms
             :style="panelStyle"
             class="w-72 bg-surface-card border border-outline-variant rounded-xl shadow-xl p-gutter-lg flex flex-col gap-gutter-md">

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
                                    @click="pick(cell.iso)"
                                    class="w-8 h-8 font-label text-label-sm tabular-nums flex items-center justify-center rounded-lg transition-colors duration-100"
                                    :class="date === cell.iso
                                        ? 'bg-primary text-on-primary font-semibold'
                                        : 'text-on-surface hover:bg-surface-container'"
                                    x-text="cell.day">
                            </button>
                        </template>
                    </div>
                </template>
            </div>

            {{-- Quick Actions --}}
            <div class="pt-gutter-sm border-t border-outline-variant flex items-center justify-between font-label text-label-sm">
                <button type="button" @click="pickToday()" class="text-primary font-semibold hover:underline">Hari Ini</button>
                @if(!$required)
                    <button type="button" @click="clear()" class="text-on-surface-variant hover:text-on-surface">Kosongkan</button>
                @else
                    <button type="button" @click="open = false" class="text-on-surface-variant hover:text-on-surface">Tutup</button>
                @endif
            </div>
        </div>
    </template>
</div>
