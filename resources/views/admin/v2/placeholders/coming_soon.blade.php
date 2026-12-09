<x-admin.v2.layouts.app :title="$title ?? 'Segera Hadir'" :pageTitle="$title ?? 'Segera Hadir'" pageSubtitle="Modul dalam tahap pengembangan">
    <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col items-center justify-center text-center gap-gutter-md min-h-80">
        <span class="w-14 h-14 rounded-full bg-primary-container text-on-primary-container flex items-center justify-center">
            <span class="material-symbols-outlined text-headline-lg">construction</span>
        </span>
        <div class="max-w-md flex flex-col gap-gutter-xs">
            <h2 class="font-headline text-headline-md text-on-surface">{{ $title ?? 'Segera Hadir' }}</h2>
            <p class="font-body text-body-md text-on-surface-variant">
                {{ $description ?? 'Fitur ini sedang disiapkan dan akan tersedia pada fase berikutnya.' }}
            </p>
        </div>
        <a href="{{ route('admin.v2.dashboard') }}"
           class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md inline-flex items-center gap-gutter-sm hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined text-title-md">arrow_back</span>
            <span>Kembali ke Ringkasan</span>
        </a>
    </div>
</x-admin.v2.layouts.app>
