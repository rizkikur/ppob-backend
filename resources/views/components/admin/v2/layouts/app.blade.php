@props(['title' => 'Dashboard Admin', 'pageTitle' => 'Ringkasan Operasional', 'pageSubtitle' => null])
@include('admin.v2.layouts.app', [
    'slot' => $slot,
    'title' => $title,
    'pageTitle' => $pageTitle,
    'pageSubtitle' => $pageSubtitle,
])
