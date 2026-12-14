@props([
    'id' => null,
    'name' => '',
    'dynamicName' => null,
    'label' => null,
    'value' => '',
    'defaultValue' => '',
    'placeholder' => 'Semua',
    'options' => [],
    'searchable' => true,
    'includeBlank' => true,
    'submitOnChange' => false,
    'required' => false,
    'size' => 'md',
])

@php
    $baseOptions = $includeBlank ? [['value' => '', 'label' => $placeholder]] : [];
    $normalized = collect($baseOptions)
        ->merge(collect($options)->map(fn ($opt) => [
            'value' => (string) ($opt['value'] ?? ''),
            'label' => (string) ($opt['label'] ?? ''),
        ]))
        ->values()
        ->all();
    $inputId = $id ?? ($name !== '' ? 'sel-'.$name : 'sel-'.\Illuminate\Support\Str::random(6));
    $btnHeight = $size === 'sm' ? 'min-h-9 px-2 py-1 text-label-sm' : 'min-h-10 px-gutter-sm py-gutter-xs text-label-sm';
@endphp

<div data-select-name="{{ $name }}"
     x-data="selectSearch({
        value: @js((string) $value),
        defaultValue: @js((string) $defaultValue),
        placeholder: @js($placeholder),
        options: @js($normalized),
        submitOnChange: @js((bool) $submitOnChange)
     })"
     x-modelable="value"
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

    @if($dynamicName)
        <input type="hidden" :name="{{ $dynamicName }}" :value="value">
    @else
        <input type="hidden" name="{{ $name }}" :value="value">
    @endif

    <button type="button"
            id="{{ $inputId }}"
            x-ref="trigger"
            @click="toggle()"
            :aria-expanded="open"
            class="{{ $btnHeight }} w-full bg-surface border rounded-xl font-label text-left flex items-center justify-between gap-gutter-xs transition-colors duration-100 focus:outline-none focus:ring-1 focus:ring-primary"
            :class="open ? 'border-primary ring-1 ring-primary' : 'border-outline hover:border-on-surface-variant'">
        <span class="truncate" :class="value === '' ? 'text-on-surface-variant' : 'text-on-surface font-medium'" x-text="selectedLabel">{{ $placeholder }}</span>
        <span class="material-symbols-outlined text-title-md text-on-surface-variant shrink-0 transition-transform duration-150"
              :class="open ? 'rotate-180' : ''">expand_more</span>
    </button>

    <template x-teleport="body">
        <div x-show="open"
             x-ref="panel"
             x-cloak
             x-transition.opacity.duration.100ms
             :style="panelStyle"
             class="bg-surface-card border border-outline-variant rounded-xl shadow-xl overflow-hidden">
            @if($searchable)
                <div class="p-gutter-xs border-b border-outline-variant bg-surface">
                    <div class="relative flex items-center">
                        <span class="material-symbols-outlined text-label-lg text-on-surface-variant absolute left-2 pointer-events-none">search</span>
                        <input x-ref="searchBox"
                               type="search"
                               x-model="query"
                               placeholder="Cari..."
                               class="w-full min-h-8 pl-7 pr-2 py-1 bg-surface-card border border-outline rounded-lg text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:outline-none">
                    </div>
                </div>
            @endif

            <ul role="listbox" class="max-h-52 overflow-y-auto p-1 space-y-0.5">
                <template x-for="opt in filteredOptions" :key="opt.value">
                    <li>
                        <button type="button"
                                @click="choose(opt.value)"
                                class="w-full px-gutter-sm py-2 rounded-lg text-left font-label text-label-sm flex items-center justify-between gap-2 transition-colors"
                                :class="String(value) === String(opt.value)
                                    ? 'bg-primary-container text-on-primary-container font-semibold'
                                    : 'text-on-surface hover:bg-surface-container'">
                            <span class="truncate" x-text="opt.label"></span>
                            <span x-show="String(value) === String(opt.value)" class="material-symbols-outlined text-label-lg shrink-0">check</span>
                        </button>
                    </li>
                </template>
                <li x-show="filteredOptions.length === 0" class="px-gutter-sm py-3 text-center font-label text-label-sm text-on-surface-variant">
                    Tidak ditemukan
                </li>
            </ul>
        </div>
    </template>
</div>
