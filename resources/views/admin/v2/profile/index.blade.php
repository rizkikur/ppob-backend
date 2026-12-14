<x-admin.v2.layouts.app title="Pengaturan Akun" pageTitle="Pengaturan & Keamanan Akun" pageSubtitle="Kelola profil operator, kata sandi, dan autentikasi dua faktor (2FA).">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter-xl">
        {{-- Profile Summary Card --}}
        <div class="bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            <div class="flex items-center gap-gutter-md">
                <div class="w-14 h-14 rounded-full bg-primary text-on-primary flex items-center justify-center font-headline text-headline-md shrink-0">
                    {{ mb_strtoupper(mb_substr($admin->name, 0, 2)) }}
                </div>
                <div class="min-w-0">
                    <h2 class="font-headline text-headline-md text-on-surface truncate">{{ $admin->name }}</h2>
                    <p class="font-label text-label-sm text-on-surface-variant truncate">{{ $admin->email }}</p>
                    <span class="mt-1 inline-flex items-center px-gutter-sm py-gutter-xs rounded-full bg-primary-container text-on-primary-container font-label text-label-sm">
                        {{ $admin->role?->label() ?? 'Admin' }}
                    </span>
                </div>
            </div>

            <div class="pt-gutter-md border-t border-outline-variant flex items-center justify-between">
                <span class="font-label text-label-md text-on-surface-variant">Status 2FA</span>
                @if($admin->two_factor_confirmed_at)
                    <span class="px-gutter-sm py-gutter-xs rounded-full bg-success-container text-on-success-container font-label text-label-sm">2FA Aktif</span>
                @else
                    <span class="px-gutter-sm py-gutter-xs rounded-full bg-accent-container text-on-accent-container font-label text-label-sm">Belum Aktif</span>
                @endif
            </div>
        </div>

        {{-- Update Profile Form --}}
        <div class="lg:col-span-2 bg-surface-card border border-outline-variant rounded-lg p-gutter-xl flex flex-col gap-gutter-lg">
            <h2 class="font-headline text-headline-md text-on-surface">Perbarui Profil</h2>
            <form method="POST" action="{{ route('admin.v2.profile.update') }}" class="flex flex-col gap-gutter-md">
                @csrf
                @method('PUT')
                <div>
                    <label for="name" class="block font-label text-label-sm text-on-surface-variant mb-1">Nama Lengkap</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $admin->name) }}" required
                           @error('name') aria-invalid="true" aria-describedby="profile-name-error" @enderror
                           class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    @error('name')
                        <p id="profile-name-error" class="mt-1 text-sm text-error">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="email" class="block font-label text-label-sm text-on-surface-variant mb-1">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $admin->email) }}" required
                           @error('email') aria-invalid="true" aria-describedby="profile-email-error" @enderror
                           class="w-full min-h-10 px-gutter-md py-gutter-sm bg-surface border border-outline rounded-md font-label text-label-md text-on-surface focus:border-primary focus:ring-1 focus:ring-primary focus:outline-none">
                    @error('email')
                        <p id="profile-email-error" class="mt-1 text-sm text-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="pt-gutter-sm">
                    <button type="submit" class="min-h-10 px-gutter-lg py-gutter-sm rounded-md bg-primary text-on-primary font-label text-label-md hover:opacity-90 transition-opacity">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</x-admin.v2.layouts.app>
