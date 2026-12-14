<x-admin.v2.layouts.app
    title="Response Code (RC) Internal"
    pageTitle="Response Code (RC) Internal"
    pageSubtitle="Daftar kode respons standar backend Fill Bill (mapping per supplier dikelola di detail masing-masing Supplier)"
>
    <div
        class="space-y-6"
        x-data="{
            search: '',
            statusFilter: '',
            showAddModal: false,
            showEditModal: false,
            editAction: '',
            editRc: '',
            editSlug: '',
            editName: '',
            editStatusType: 'FAILED',
            editMessage: '',
            matchesRow(rc, slug, name, statusType, message) {
                const q = this.search.trim().toLowerCase();
                const st = this.statusFilter.trim().toUpperCase();
                if (st && (statusType || '').toUpperCase() !== st) return false;
                if (!q) return true;
                return [rc, slug, name, message].some(v => (v || '').toLowerCase().includes(q));
            },
            openEdit(action, rc, slug, name, statusType, message) {
                this.editAction = action;
                this.editRc = rc;
                this.editSlug = slug;
                this.editName = name;
                this.editStatusType = statusType || 'FAILED';
                this.editMessage = message;
                this.showEditModal = true;
            }
        }"
        @v2-select-change.window="if ($event.detail.name === 'status_filter') statusFilter = $event.detail.value; if ($event.detail.name === 'edit_status_type') editStatusType = $event.detail.value;"
    >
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

        {{-- Filter Bar (di atas) --}}
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="grid flex-1 grid-cols-1 gap-gutter-sm sm:grid-cols-3">
                    <label class="font-label text-label-sm text-on-surface-variant sm:col-span-2">
                        Cari Kode RC / Nama / Konstanta
                        <input
                            type="text"
                            x-model="search"
                            placeholder="Ketik kode (misal: 13), slug (ERR_DEST_INVALID), atau nama..."
                            class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface"
                        >
                    </label>
                    <div class="font-label text-label-sm text-on-surface-variant">
                        <span class="mb-1 block">Filter Status</span>
                        <x-admin.v2.select
                            name="status_filter"
                            :value="''"
                            :includeBlank="true"
                            placeholder="Semua Status"
                            :options="[
                                ['value' => 'SUCCESS', 'label' => 'SUCCESS'],
                                ['value' => 'FAILED', 'label' => 'FAILED'],
                                ['value' => 'PENDING', 'label' => 'PENDING'],
                            ]"
                        />
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="search = ''; statusFilter = ''"
                        class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface hover:bg-surface-container"
                    >
                        Reset
                    </button>
                    <button
                        type="button"
                        @click="showAddModal = true"
                        class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary"
                    >
                        + Tambah Response Code
                    </button>
                </div>
            </div>
        </article>

        {{-- Tabel Daftar Response Code (RC) Backend --}}
        <article class="rounded-lg border border-outline-variant bg-surface-card p-gutter-lg">
            <div class="mb-gutter-md flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="font-headline text-headline-md text-on-surface">Daftar Response Code (RC) Backend</h2>
                    <p class="mt-1 text-label-sm text-on-surface-variant">Total {{ $systemCodes->count() }} kode respons terdaftar.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-label-sm">
                    <thead class="bg-surface-container text-on-surface-variant">
                        <tr>
                            <th class="p-gutter-md">Kode RC</th>
                            <th class="p-gutter-md">Nama / Konstanta</th>
                            <th class="p-gutter-md">Status</th>
                            <th class="p-gutter-md">Pesan Default</th>
                            <th class="p-gutter-md text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant">
                        @forelse ($systemCodes as $code)
                            @php
                                $st = strtoupper((string) ($code->status_type ?? 'GENERAL'));
                                $badgeClass = match ($st) {
                                    'SUCCESS' => 'border border-emerald-200 bg-emerald-50 text-emerald-700',
                                    'FAILED' => 'border border-rose-200 bg-rose-50 text-rose-700',
                                    'PENDING' => 'border border-amber-200 bg-amber-50 text-amber-700',
                                    default => 'border border-outline-variant bg-surface-container text-on-surface-variant',
                                };
                            @endphp
                            <tr x-show="matchesRow(@js($code->rc ?? ''), @js($code->slug ?? ''), @js($code->name ?? ''), @js($code->status_type ?? ''), @js($code->default_message ?? ''))">
                                <td class="p-gutter-md font-mono font-semibold text-on-surface">{{ $code->rc ?? '-' }}</td>
                                <td class="p-gutter-md font-medium text-on-surface">
                                    <div>{{ $code->name ?? '-' }}</div>
                                    @if(!empty($code->slug))
                                        <div class="font-mono text-xs text-on-surface-variant">{{ $code->slug }}</div>
                                    @endif
                                </td>
                                <td class="p-gutter-md">
                                    <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badgeClass }}">
                                        {{ $st }}
                                    </span>
                                </td>
                                <td class="p-gutter-md text-on-surface-variant">{{ $code->default_message ?? '-' }}</td>
                                <td class="p-gutter-md text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="openEdit(@js(route('admin.v2.response_codes.system_codes.update', $code)), @js($code->rc ?? ''), @js($code->slug ?? ''), @js($code->name ?? ''), @js($code->status_type ?? 'FAILED'), @js($code->default_message ?? ''))"
                                            class="inline-flex items-center gap-1 rounded-md border border-outline bg-surface px-2.5 py-1 text-xs font-semibold text-on-surface transition hover:bg-surface-container"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.v2.response_codes.system_codes.destroy', $code) }}" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center gap-1 rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-700 transition hover:bg-rose-100">
                                                Hapus
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-gutter-xl text-center text-on-surface-variant">
                                    Belum ada Response Code internal terdaftar.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </article>

        {{-- Modal Tambah Response Code --}}
        <div
            x-show="showAddModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            @keydown.escape.window="showAddModal = false"
        >
            <div class="w-full max-w-lg rounded-xl border border-outline-variant bg-surface-card p-6 shadow-xl" @click.outside="showAddModal = false">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface">Tambah Response Code</h3>
                    <button type="button" @click="showAddModal = false" class="text-on-surface-variant hover:text-on-surface">&times;</button>
                </div>

                <form method="POST" action="{{ route('admin.v2.response_codes.system_codes.store') }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="font-label text-label-sm text-on-surface-variant">
                            Kode RC
                            <input name="rc" required maxlength="30" placeholder="Contoh: 13" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                        </label>
                        <div class="font-label text-label-sm text-on-surface-variant">
                            <span class="mb-1 block">Status Type</span>
                            <x-admin.v2.select
                                name="status_type"
                                value="FAILED"
                                :includeBlank="false"
                                :options="[
                                    ['value' => 'SUCCESS', 'label' => 'SUCCESS'],
                                    ['value' => 'FAILED', 'label' => 'FAILED'],
                                    ['value' => 'PENDING', 'label' => 'PENDING'],
                                ]"
                            />
                        </div>
                    </div>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Slug / Konstanta
                        <input name="slug" required maxlength="100" placeholder="Contoh: ERR_DEST_INVALID" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Nama
                        <input name="name" required maxlength="100" placeholder="Contoh: Nomor Tujuan Salah / Tidak Aktif" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Pesan Default
                        <input name="default_message" required maxlength="255" placeholder="Nomor tujuan tidak valid." class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showAddModal = false" class="min-h-10 rounded-md border border-outline px-gutter-md font-label text-label-sm text-on-surface">Batal</button>
                        <button type="submit" class="min-h-10 rounded-md bg-primary px-gutter-lg font-label text-label-sm font-semibold text-on-primary">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal Edit Response Code --}}
        <div
            x-show="showEditModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            @keydown.escape.window="showEditModal = false"
        >
            <div class="w-full max-w-lg rounded-xl border border-outline-variant bg-surface-card p-6 shadow-xl" @click.outside="showEditModal = false">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="font-headline text-headline-md text-on-surface">Edit Response Code</h3>
                    <button type="button" @click="showEditModal = false" class="text-on-surface-variant hover:text-on-surface">&times;</button>
                </div>

                <form method="POST" :action="editAction" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="status_type" :value="editStatusType">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="font-label text-label-sm text-on-surface-variant">
                            Kode RC
                            <input name="rc" x-model="editRc" required maxlength="30" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                        </label>
                        <div class="font-label text-label-sm text-on-surface-variant">
                            <span class="mb-1 block">Status Type</span>
                            <x-admin.v2.select
                                name="edit_status_type"
                                value="FAILED"
                                :includeBlank="false"
                                :options="[
                                    ['value' => 'SUCCESS', 'label' => 'SUCCESS'],
                                    ['value' => 'FAILED', 'label' => 'FAILED'],
                                    ['value' => 'PENDING', 'label' => 'PENDING'],
                                ]"
                            />
                        </div>
                    </div>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Slug / Konstanta
                        <input name="slug" x-model="editSlug" required maxlength="100" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md font-mono text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Nama
                        <input name="name" x-model="editName" required maxlength="100" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
                    </label>
                    <label class="block font-label text-label-sm text-on-surface-variant">
                        Pesan Default
                        <input name="default_message" x-model="editMessage" required maxlength="255" class="mt-1 min-h-10 w-full rounded-md border border-outline bg-surface px-gutter-md text-label-sm text-on-surface">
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
