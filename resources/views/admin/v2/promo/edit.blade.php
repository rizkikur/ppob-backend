<x-admin.v2.layouts.app :title="'Edit Promo ' . $promo->code" :pageTitle="'Edit Kampanye: ' . $promo->code" :pageSubtitle="$promo->name">
    <form method="POST" action="{{ route('admin.v2.promo.update', $promo) }}">
        @csrf
        @method('PUT')
        @include('admin.v2.promo.form')
    </form>
</x-admin.v2.layouts.app>
