<x-admin.v2.layouts.app
    title="Kategori Produk"
    pageTitle="Kategori Produk"
    pageSubtitle="Kelola pengelompokan kategori layanan PPOB yang tampil di web dan aplikasi mobile"
>
    <div
        class="space-y-6"
        x-data="{
            search: '',
            showAddModal: false,
            showEditModal: false,
            editAction: '',
            editName: '',
            editCode: '',
            editIcon: '',
            editSortOrder: 0,
            editIsActive: true,
            openEdit(action, name, code, icon, sortOrder, isActive) {
                this.editAction = action;
                this.editName = name;
                this.editCode = code;
                this.editIcon = icon;
                this.editSortOrder = sortOrder ?? 0;
                this.editIsActive = !!isActive;
                this.showEditModal = true;
            }
        }"
    >
        @include('admin.v2.products.components._subnav')

        @if (session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
                <ul class="list-disc space-y-1 pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Filter & Action Bar --}}
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <label class="min-w-[260px] flex-1 font-label text-label-sm text-on-surface-variant">
                    Cari Kategori
                    <input
                        type="text"
                        x-model="search"
                        placeholder="Ketik nama atau kode kategori..."
                        class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"
                    >
                </label>
                <div class="flex items-center gap-2">
                    <button type="button" @click="search = ''" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container">
                        Reset
                    </button>
                    <button type="button" @click="showAddModal = true" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                        + Tambah Kategori
                    </button>
                </div>
            </div>
        </article>

        {{-- Tabel Kategori --}}
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <div class="mb-gutter-md">
                <h2 class="font-headline text-headline-md text-on-surface">Daftar Kategori ({{ $categories->count() }})</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-left text-label-sm">
                    <thead class="bg-surface-container text-on-surface-variant">
                        <tr>
                            <th class="p-gutter-md">Urutan</th>
                            <th class="p-gutter-md">Nama Kategori</th>
                            <th class="p-gutter-md">Kode / Slug</th>
                            <th class="p-gutter-md">Status</th>
                            <th class="p-gutter-md text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse ($categories as $category)
                            <tr x-show="!search || (@js(strtolower($category->name . ' ' . ($category->code ?? $category->slug ?? '')))).includes(search.trim().toLowerCase())">
                                <td class="p-gutter-md font-mono text-on-surface-variant">{{ $category->sort_order ?? 0 }}</td>
                                <td class="p-gutter-md font-semibold text-on-surface">{{ $category->name }}</td>
                                <td class="p-gutter-md font-mono text-on-surface-variant">{{ $category->code ?? $category->slug ?? '-' }}</td>
                                <td class="p-gutter-md">
                                    @if ($category->is_active ?? true)
                                        <span class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">AKTIF</span>
                                    @else
                                        <span class="inline-flex rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700">NONAKTIF</span>
                                    @endif
                                </td>
                                <td class="p-gutter-md text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="openEdit(@js(route('admin.v2.products.categories.update', $category)), @js($category->name), @js($category->code ?? $category->slug ?? ''), @js($category->icon ?? ''), @js($category->sort_order ?? 0), @js((bool) ($category->is_active ?? true)))"
                                            class="inline-flex items-center rounded-md border border-outline bg-surface px-2.5 py-1 text-xs font-semibold text-on-surface hover:bg-surface-container"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.v2.products.categories.destroy', $category) }}" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-100">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-gutter-xl text-center text-on-surface-variant">Belum ada kategori.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        {{-- Modal Tambah Kategori --}}
        <div x-show="showAddModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="showAddModal = false">
            <div class="w-full max-w-md rounded-xl border border-outline-variant bg-surface-card p-6 shadow-xl" @click.outside="showAddModal = false">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface">Tambah Kategori</h3>
                    <button type="button" @click="showAddModal = false" class="text-on-surface-variant hover:text-on-surface">&times;</button>
                </div>
                <form method="POST" action="{{ route('admin.v2.products.categories.store') }}" class="space-y-4">
                    @csrf
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Nama Kategori
                        <input name="name" required maxlength="100" placeholder="Contoh: Pulsa" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Kode / Slug
                        <input name="code" required maxlength="50" placeholder="Contoh: pulsa" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Urutan Tampil
                        <input type="number" name="sort_order" value="0" min="0" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="inline-flex items-center gap-2 font-label text-label-sm text-on-surface">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 accent-teal-700">
                        Aktif
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showAddModal = false" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface">Batal</button>
                        <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Edit Kategori --}}
        <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="showEditModal = false">
            <div class="w-full max-w-md rounded-xl border border-outline-variant bg-surface-card p-6 shadow-xl" @click.outside="showEditModal = false">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface">Edit Kategori</h3>
                    <button type="button" @click="showEditModal = false" class="text-on-surface-variant hover:text-on-surface">&times;</button>
                </div>
                <form method="POST" :action="editAction" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Nama Kategori
                        <input name="name" x-model="editName" required maxlength="100" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Kode / Slug
                        <input name="code" x-model="editCode" required maxlength="50" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Urutan Tampil
                        <input type="number" name="sort_order" x-model="editSortOrder" min="0" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="inline-flex items-center gap-2 font-label text-label-sm text-on-surface">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="editIsActive" class="h-4 w-4 accent-teal-700">
                        Aktif
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showEditModal = false" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface">Batal</button>
                        <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-admin.v2.layouts.app>
