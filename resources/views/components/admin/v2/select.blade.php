@props([
    'id' => null,
    'name',
    'label' => null,
    'value' => '',
    'defaultValue' => '',
    'placeholder' => 'Semua',
    'options' => [],
    'searchable' => true,
    'includeBlank' => true,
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
    $inputId = $id ?? 'sel-'.$name;
@endphp

<div data-select-name="{{ $name }}"
     x-data="selectSearch({
        value: @js((string) $value),
        defaultValue: @js((string) $defaultValue),
        placeholder: @js($placeholder),
        options: @js($normalized)
     })"
     @v2:filters-reset.window="reset()"
     @click.outside="open = false"
     @keydown.escape.window="open = false"
     class="relative flex flex-col gap-gutter-xs">
    @if($label)
        <label for="{{ $inputId }}" class="font-label text-label-sm text-on-surface-variant">{{ $label }}</label>
    @endif

    <input type="hidden" name="{{ $name }}" :value="value">

    <button type="button"
            id="{{ $inputId }}"
            @click="toggle()"
            :aria-expanded="open"
            class="min-h-10 w-full px-gutter-sm py-gutter-xs bg-surface border rounded-md font-label text-label-sm text-left flex items-center justify-between gap-gutter-xs transition-colors duration-100 focus:outline-none focus:ring-1 focus:ring-primary"
            :class="open ? 'border-primary ring-1 ring-primary' : 'border-outline hover:border-on-surface-variant'">
        <span class="truncate" :class="value === '' ? 'text-on-surface-variant' : 'text-on-surface font-medium'" x-text="selectedLabel">{{ $placeholder }}</span>
        <span class="material-symbols-outlined text-title-md text-on-surface-variant shrink-0 transition-transform duration-150"
              :class="open ? 'rotate-180' : ''">expand_more</span>
    </button>

    <div x-show="open"
         x-cloak
         x-transition.opacity.duration.100ms
         class="absolute left-0 right-0 top-full mt-1 z-40 bg-surface-card border border-outline-variant rounded-md shadow-lg overflow-hidden">
        @if($searchable)
            <div class="p-gutter-xs border-b border-outline-variant bg-surface">
                <div class="relative flex items-center">
                    <span class="material-symbols-outlined text-label-lg text-on-surface-variant absolute left-2 pointer-events-none">search</span>
                    <input x-ref="searchBox"
                           type="search"
                           x-model="query"
                           placeholder="Cari..."
                           class="w-full min-h-8 pl-7 pr-2 py-1 bg-surface-card border border-outline rounded text-label-sm text-on-surface placeholder:text-on-surface-variant focus:border-primary focus:outline-none">
                </div>
            </div>
        @endif

        <ul role="listbox" class="max-h-52 overflow-y-auto py-1">
            <template x-for="opt in filteredOptions" :key="opt.value">
                <li>
                    <button type="button"
                            @click="choose(opt.value)"
                            class="w-full px-gutter-sm py-2 text-left font-label text-label-sm flex items-center justify-between gap-2 transition-colors"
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
</div>
