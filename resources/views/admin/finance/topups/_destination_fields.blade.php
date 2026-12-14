@php
    $canEdit = auth('admin')->user()->can('manage-topup-destination');
    $text = $isV2 ? 'text-on-surface' : 'text-slate-100';
    $muted = $isV2 ? 'text-on-surface-variant' : 'text-slate-300';
    $input = $isV2
        ? 'border-outline-variant bg-surface text-on-surface focus:border-primary focus:ring-primary'
        : 'border-slate-700 bg-slate-950 text-white focus:border-indigo-400 focus:ring-indigo-400';
    $button = $isV2 ? 'bg-primary text-on-primary' : 'bg-indigo-600 text-white hover:bg-indigo-500';
    $error = $isV2 ? 'text-error' : 'text-red-300';
    $fields = [
        'bank_name' => ['label' => 'Nama bank', 'max' => 80],
        'account_number' => ['label' => 'Nomor rekening', 'max' => 32],
        'account_name' => ['label' => 'Nama pemilik rekening', 'max' => 120],
    ];
@endphp

<div class="mb-5 space-y-2 text-sm {{ $muted }}">
    <p>Rekening ini digunakan untuk tiket top-up transfer manual yang baru dibuat. Tiket sebelumnya tetap memakai rekening yang tercatat saat dibuat.</p>
    @if($destination === null)
        <p class="font-medium {{ $text }}">Rekening tujuan belum diatur.</p>
    @endif
    @unless($canEdit)
        <p>Hanya Super Admin yang dapat mengubah rekening tujuan.</p>
    @endunless
</div>

@if(session('success'))
    <p role="status" class="mb-4 text-sm font-medium {{ $text }}">{{ session('success') }}</p>
@endif

<form method="POST" action="{{ $updateUrl }}" class="space-y-4" data-no-seamless>
    @csrf
    @method('PUT')

    @foreach($fields as $key => $field)
        <div>
            <label for="{{ $key }}" class="mb-1 block text-sm font-medium {{ $text }}">{{ $field['label'] }}</label>
            <input id="{{ $key }}" name="{{ $key }}" type="text" maxlength="{{ $field['max'] }}"
                   value="{{ $canEdit ? old($key, $destination[$key] ?? '') : ($destination[$key] ?? '') }}"
                   @if($key === 'account_number') inputmode="numeric" pattern="[0-9]+" @endif
                   @if($canEdit) required @else readonly @endif
                   @error($key) aria-invalid="true" aria-describedby="{{ $key }}_error" @enderror
                   class="min-h-11 w-full rounded-md border px-3 py-2 text-sm focus:outline-none focus:ring-1 {{ $input }}">
            @error($key)
                <p id="{{ $key }}_error" class="mt-1 text-sm {{ $error }}">{{ $message }}</p>
            @enderror
        </div>
    @endforeach

    @if($canEdit)
        <div>
            <label for="current_password" class="mb-1 block text-sm font-medium {{ $text }}">Password admin</label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required
                   @error('current_password') aria-invalid="true" aria-describedby="current_password_error" @enderror
                   class="min-h-11 w-full rounded-md border px-3 py-2 text-sm focus:outline-none focus:ring-1 {{ $input }}">
            @error('current_password')
                <p id="current_password_error" class="mt-1 text-sm {{ $error }}">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit" class="min-h-11 rounded-md px-5 py-2 text-sm font-semibold {{ $button }}">Simpan rekening</button>
    @endif
</form>
