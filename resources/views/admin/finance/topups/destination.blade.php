@extends('admin.layouts.app')

@section('title', 'Rekening Tujuan Top-Up')

@section('content')
    <div class="space-y-5">
        <h1 class="text-xl font-semibold text-white">Rekening Tujuan Top-Up</h1>
        <section class="max-w-2xl rounded-xl border border-slate-800 bg-slate-900 p-5">
            @include('admin.finance.topups._destination_fields', ['isV2' => false])
        </section>
    </div>
@endsection
