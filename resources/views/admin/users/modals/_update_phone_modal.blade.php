<div x-data="{ show: {{ $errors->has('phone') || $errors->has('reason') ? 'true' : 'false' }} }"
     @open-phone-modal.window="show = true"
     x-show="show"
     x-cloak
     class="fixed inset-0 z-50 overflow-y-auto"
     role="dialog"
     aria-modal="true">
    <div class="fixed inset-0 bg-slate-950/80 backdrop-blur-sm" @click="show = false"></div>

    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-md rounded-2xl bg-slate-900 border border-slate-800 p-6 shadow-2xl space-y-4">
            <h3 class="text-base font-bold text-white flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                <span>Ubah Nomor HP Pengguna</span>
            </h3>

            <p class="text-xs text-slate-300">
                Nomor HP saat ini: <strong class="font-mono text-white">{{ $user->phone ?: '-' }}</strong>. Seluruh sesi login aktif milik <strong class="text-white">{{ $user->name }}</strong> akan otomatis diakhiri setelah nomor diubah.
            </p>

            <form action="{{ route('admin.users.phone.update', $user) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="v1_new_phone" class="block text-xs font-semibold text-slate-300 mb-1">Nomor HP Baru</label>
                    <input type="text" id="v1_new_phone" name="phone" value="{{ old('phone') }}" placeholder="Contoh: 081234567890" required
                           class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs font-mono text-white focus:outline-none focus:border-indigo-500">
                    @error('phone')
                        <p class="text-xs text-rose-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="v1_phone_reason" class="block text-xs font-semibold text-slate-300 mb-1">Alasan Perubahan (Wajib)</label>
                    <input type="text" id="v1_phone_reason" name="reason" value="{{ old('reason') }}" placeholder="Contoh: Kartu SIM lama mati, verifikasi CS selesai" required
                           class="w-full bg-slate-950 border border-slate-800 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-indigo-500">
                    @error('reason')
                        <p class="text-xs text-rose-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                    <button type="button" @click="show = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold">Batal</button>
                    <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-lg shadow-indigo-600/30">Simpan Nomor Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>
