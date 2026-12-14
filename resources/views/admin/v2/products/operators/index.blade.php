<x-admin.v2.layouts.app
    title="Operator Layanan"
    pageTitle="Operator Layanan"
    pageSubtitle="Kelola operator & prefix nomor tujuan agar selaras antara produk web dan aplikasi mobile"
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
            editCategoryId: '',
            editPrefixes: '',
            editIsActive: true,
            openEdit(action, name, code, categoryId, prefixes, isActive) {
                this.editAction = action;
                this.editName = name;
                this.editCode = code;
                this.editCategoryId = String(categoryId || '');
                this.editPrefixes = prefixes;
                this.editIsActive = !!isActive;
                this.showEditModal = true;
            }
        }"
        @v2-select-change.window="if ($event.detail.name === 'edit_category_id') editCategoryId = $event.detail.value;"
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
                    Cari Operator / Prefix
                    <input
                        type="text"
                        x-model="search"
                        placeholder="Ketik nama operator, kode, atau prefix (misal: 0812)..."
                        class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"
                    >
                </label>
                <div class="flex items-center gap-2">
                    <button type="button" @click="search = ''" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container">
                        Reset
                    </button>
                    <button type="button" @click="showAddModal = true" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">
                        + Tambah Operator
                    </button>
                </div>
            </div>
        </article>

        {{-- Tabel Operator --}}
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <div class="mb-gutter-md">
                <h2 class="font-headline text-headline-md text-on-surface">Daftar Operator ({{ $operators->count() }})</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[740px] text-left text-label-sm">
                    <thead class="bg-surface-container text-on-surface-variant">
                        <tr>
                            <th class="p-gutter-md">Nama Operator</th>
                            <th class="p-gutter-md">Kode</th>
                            <th class="p-gutter-md">Kategori</th>
                            <th class="p-gutter-md">Prefix Nomor</th>
                            <th class="p-gutter-md">Status</th>
                            <th class="p-gutter-md text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse ($operators as $operator)
                            @php
                                $prefixText = is_array($operator->prefixes ?? null)
                                    ? implode(', ', $operator->prefixes)
                                    : (string) ($operator->prefixes ?? '');
                            @endphp
                            <tr x-show="!search || (@js(strtolower($operator->name . ' ' . ($operator->code ?? '') . ' ' . $prefixText))).includes(search.trim().toLowerCase())">
                                <td class="p-gutter-md font-semibold text-on-surface">{{ $operator->name }}</td>
                                <td class="p-gutter-md font-mono text-on-surface-variant">{{ $operator->code ?? '-' }}</td>
                                <td class="p-gutter-md text-on-surface-variant">{{ $operator->category?->name ?? '-' }}</td>
                                <td class="p-gutter-md font-mono text-xs text-on-surface-variant">{{ $prefixText ?: '-' }}</td>
                                <td class="p-gutter-md">
                                    @if ($operator->is_active ?? true)
                                        <span class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">AKTIF</span>
                                    @else
                                        <span class="inline-flex rounded-full border border-rose-200 bg-rose-50 px-2.5 py-0.5 text-xs font-semibold text-rose-700">NONAKTIF</span>
                                    @endif
                                </td>
                                <td class="p-gutter-md text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="openEdit(@js(route('admin.v2.products.operators.update', $operator)), @js($operator->name), @js($operator->code ?? ''), @js($operator->category_id ?? ''), @js($prefixText), @js((bool) ($operator->is_active ?? true)))"
                                            class="inline-flex items-center rounded-md border border-outline bg-surface px-2.5 py-1 text-xs font-semibold text-on-surface hover:bg-surface-container"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.v2.products.operators.destroy', $operator) }}" class="inline">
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
                                <td colspan="6" class="p-gutter-xl text-center text-on-surface-variant">Belum ada operator.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        {{-- Modal Tambah Operator --}}
        <div x-show="showAddModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="showAddModal = false">
            <div class="w-full max-w-md rounded-xl border border-outline-variant bg-surface-card p-6 shadow-xl" @click.outside="showAddModal = false">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface">Tambah Operator</h3>
                    <button type="button" @click="showAddModal = false" class="text-on-surface-variant hover:text-on-surface">&times;</button>
                </div>
                <form method="POST" action="{{ route('admin.v2.products.operators.store') }}" class="space-y-4">
                    @csrf
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Nama Operator
                        <input name="name" required maxlength="100" placeholder="Contoh: Telkomsel" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Kode Operator
                        <input name="code" required maxlength="50" placeholder="Contoh: TSEL" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
                    </label>
                    <div class="font-label text-label-sm text-on-surface-variant">
                        <span class="mb-1 block">Kategori</span>
                        <x-admin.v2.select
                            name="category_id"
                            :value="''"
                            :includeBlank="true"
                            placeholder="Pilih Kategori"
                            :options="$categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all()"
                        />
                    </div>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Prefix Nomor (pisahkan dengan koma)
                        <input name="prefixes" placeholder="0811, 0812, 0813, 0821" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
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

        {{-- Modal Edit Operator --}}
        <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="showEditModal = false">
            <div class="w-full max-w-md rounded-xl border border-outline-variant bg-surface-card p-6 shadow-xl" @click.outside="showEditModal = false">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface">Edit Operator</h3>
                    <button type="button" @click="showEditModal = false" class="text-on-surface-variant hover:text-on-surface">&times;</button>
                </div>
                <form method="POST" :action="editAction" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="category_id" :value="editCategoryId">
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Nama Operator
                        <input name="name" x-model="editName" required maxlength="100" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Kode Operator
                        <input name="code" x-model="editCode" required maxlength="50" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
                    </label>
                    <div class="font-label text-label-sm text-on-surface-variant">
                        <span class="mb-1 block">Kategori</span>
                        <x-admin.v2.select
                            name="edit_category_id"
                            :value="''"
                            :includeBlank="true"
                            placeholder="Pilih Kategori"
                            :options="$categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all()"
                        />
                    </div>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Prefix Nomor (pisahkan dengan koma)
                        <input name="prefixes" x-model="editPrefixes" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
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
