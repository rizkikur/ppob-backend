<x-admin.v2.layouts.app title="Buat Promo Baru" pageTitle="Buat Kampanye Promo &amp; Cashback" pageSubtitle="Atur kode promo, nominal diskon/cashback, kuota klaim, dan plafon anggaran subsidi.">
    <form method="POST" action="{{ route('admin.v2.promo.store') }}">
        @csrf
        @include('admin.v2.promo.form')
    </form>
</x-admin.v2.layouts.app>
