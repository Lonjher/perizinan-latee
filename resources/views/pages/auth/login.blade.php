<x-layouts::auth :title="__('Masuk')">
    <div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-50 px-4 py-8 font-sans text-slate-800 transition-colors duration-300 dark:bg-slate-950 dark:text-slate-100 sm:px-6 lg:px-8">
        {{-- Latar dekoratif --}}
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 overflow-hidden bg-texture-grid">
            <div class="absolute -left-32 -top-32 h-96 w-96 rounded-full bg-brand-300/25 blur-3xl dark:bg-brand-500/15"></div>
            <div class="absolute -bottom-32 -right-32 h-96 w-96 rounded-full bg-teal-300/25 blur-3xl dark:bg-teal-500/10"></div>
        </div>

        <div class="relative z-10 w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-2xl shadow-slate-900/10 transition-colors duration-300 dark:border-slate-800 dark:bg-slate-900 dark:shadow-black/40">
            <div class="grid lg:grid-cols-12">
                {{-- Panel branding --}}
                <section class="relative hidden flex-col justify-between overflow-hidden border-r border-slate-200 bg-gradient-to-br from-slate-100 via-teal-50 to-white p-8 dark:border-slate-800 dark:from-slate-800 dark:via-slate-900 dark:to-slate-950 lg:col-span-5 lg:flex xl:p-9">
                    <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full bg-teal-300/30 blur-3xl"></div>
                    <div class="relative z-10 flex items-center gap-3">
                        <div class="flex w-20 items-center justify-center overflow-hidden rounded-full">
                            <img src="{{ asset('images/logo.webp') }}" alt="Logo Annuqayah Latee" class="h-full w-full object-cover">
                        </div>
                    </div>

                    <div class="relative z-10 my-auto py-10">
                        <div class="mb-5 inline-flex items-center gap-2 rounded-full border border-teal-200 bg-white/80 px-3 py-1.5 text-[9px] font-semibold tracking-wide text-teal-800 shadow-sm backdrop-blur dark:border-teal-900 dark:bg-slate-900/70 dark:text-teal-300">
                            <span class="h-2 w-2 rounded-full bg-teal-500"></span>
                            Portal Akses Resmi
                        </div>
                        <h1 class="font-display text-3xl font-extrabold leading-tight tracking-tight text-brand-700 dark:text-white xl:text-4xl">
                            Selamat datang<br>
                            <span class="text-transparent bg-gradient-to-r from-brand-600 via-brand-500 to-teal-500 bg-clip-text dark:from-brand-300 dark:via-brand-400 dark:to-teal-300">kembali.</span>
                        </h1>
                        <p class="mt-4 max-w-md text-xs leading-6 text-slate-600 dark:text-slate-400">
                            Masuk ke akun Anda untuk mengakses layanan dan informasi Pondok Pesantren Annuqayah Latee — mulai dari data santri, akademik, hingga administrasi pesantren.
                        </p>
                        <div class="my-6 h-px w-full bg-gradient-to-r from-slate-300 to-transparent dark:from-slate-700"></div>
                        <p class="text-[9px] font-bold uppercase tracking-[0.25em] text-slate-400 dark:text-slate-500">PP Annuqayah Latee</p>
                        <p class="mt-1.5 text-[10px] text-slate-500 dark:text-slate-400">Guluk-Guluk · Sumenep · Jawa Timur</p>
                    </div>

                    <div class="relative z-10 flex items-center justify-between text-[8px] tracking-wider text-slate-400 dark:text-slate-500">
                        <span>P2AL</span>
                        <span>© {{ date('Y') }} Annuqayah Latee</span>
                    </div>
                </section>

                {{-- Form login --}}
                <main class="flex items-center justify-center px-5 py-8 sm:px-8 lg:col-span-7 lg:px-10 lg:py-10">
                    <div class="w-full max-w-sm">
                        <div class="mb-7 flex items-center justify-between md:justify-end gap-4 mb-4">
                            <div class="flex items-center gap-3 lg:hidden">
                                <div class="h-10 w-10 overflow-hidden rounded-full bg-white shadow ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                                    <img src="{{ asset('images/logo.webp') }}" alt="Logo Annuqayah Latee" class="h-full w-full object-cover">
                                </div>
                                <div>
                                    <p class="text-xs font-extrabold tracking-wider text-slate-900 dark:text-white">PP ANNUQAYAH LATEE</p>
                                    <p class="text-[9px] uppercase tracking-wider text-slate-500 dark:text-slate-400">Sistem Informasi Pesantren</p>
                                </div>
                            </div>
                            <button type="button" x-data
                                x-on:click="$flux.appearance = $flux.appearance === 'dark' ? 'light' : 'dark'"
                                :aria-label="$flux.appearance === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
                                class="inline-flex size-9 shrink-0 items-center justify-center rounded-xl cursor-pointer mx-2
                                    bg-white/90 border border-slate-200/80 shadow-sm shadow-emerald-500/15
                                    text-slate-500 transition hover:bg-slate-100
                                    dark:bg-slate-800/80 dark:border-slate-700/80 dark:text-slate-400 dark:hover:bg-slate-800">
                                {{-- Ikon bulan (light mode) --}}
                                <svg x-show="$flux.appearance !== 'dark'" class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                                </svg>
                                {{-- Ikon matahari (dark mode) --}}
                                <svg x-show="$flux.appearance === 'dark'" x-cloak class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                                </svg>
                            </button>
                        </div>

                        <header class="mb-6">
                            <p class="text-[10px] font-bold uppercase tracking-[0.22em] text-teal-700 dark:text-teal-300">Akses Sistem</p>
                            <h2 class="mt-3 font-display text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white sm:text-3xl">Masuk ke akun Anda</h2>
                            <p class="mt-2 text-xs leading-5 text-slate-500 dark:text-slate-400">Masukkan email dan kata sandi Anda di bawah ini untuk melanjutkan.</p>
                        </header>

                        @if (session('status'))
                            <div role="status" class="mb-6 rounded-lg border border-teal-200 bg-teal-50 px-3 py-2.5 text-xs text-teal-800 dark:border-teal-900 dark:bg-teal-950/40 dark:text-teal-200">
                                {{ session('status') }}
                            </div>
                        @endif

                        @if ($errors->any())
                            <div role="alert" class="mb-6 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2.5 text-xs text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">
                                {{ $errors->first() }}
                            </div>
                        @endif

                        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
                            @csrf
                            <div>
                                <label for="email" class="mb-1.5 block text-xs font-semibold text-slate-700 dark:text-slate-300">Alamat Email</label>
                                <flux:input size="sm" id="email" name="email" type="email" :value="old('email')" required autofocus autocomplete="username" placeholder="nama@domain.com">
                                    <x-slot:icon-leading>
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5A2.25 2.25 0 0 1 19.5 19.5h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0-8.69 5.793a1.5 1.5 0 0 1-1.664 0L2.25 6.75"/></svg>
                                    </x-slot:icon-leading>
                                </flux:input>
                            </div>

                            <div x-data="{ showPassword: false }">
                                <div class="mb-2 flex items-center justify-between">
                                    <label for="password" class="block text-sm font-semibold text-slate-700 dark:text-slate-300">Kata Sandi</label>
                                    @if (Route::has('password.request'))
                                        <a href="{{ route('password.request') }}" wire:navigate class="text-[11px] font-semibold text-teal-700 hover:underline dark:text-teal-300">Lupa kata sandi?</a>
                                    @endif
                                </div>
                                <flux:input size="sm" id="password" name="password" ::type="showPassword ? 'text' : 'password'" required autocomplete="current-password" placeholder="Masukkan kata sandi">
                                    <x-slot:icon-leading>
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 0 0-9 0v3.75m-.75 0h10.5A2.25 2.25 0 0 1 19.5 12.75v6A2.25 2.25 0 0 1 17.25 21H6.75a2.25 2.25 0 0 1-2.25-2.25v-6a2.25 2.25 0 0 1 2.25-2.25Z"/></svg>
                                    </x-slot:icon-leading>
                                    <x-slot:icon-trailing>
                                        <button type="button" @click="showPassword = !showPassword" class="grid h-8 w-8 place-items-center rounded-full text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-700" aria-label="Tampilkan atau sembunyikan kata sandi">
                                            <svg x-show="!showPassword" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                            <svg x-show="showPassword" x-cloak xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65"/></svg>
                                        </button>
                                    </x-slot:icon-trailing>
                                </flux:input>
                            </div>

                            <label class="flex w-fit cursor-pointer items-center gap-2.5 text-xs text-slate-600 dark:text-slate-400">
                                <input type="checkbox" name="remember" value="1" @checked(old('remember')) class="h-4 w-4 rounded border-slate-300 text-teal-700 focus:ring-teal-600 dark:border-slate-600 dark:bg-slate-800">
                                <span>Ingat saya di perangkat ini</span>
                            </label>

                            <flux:button size="sm" type="submit" variant="primary" class="mt-1 w-full !bg-brand-700 hover:!bg-brand-800 dark:!bg-brand-500 dark:hover:!bg-brand-400">
                                Masuk ke Akun
                            </flux:button>
                        </form>

                        <div class="mt-7 flex items-center gap-4">
                            <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                            <span class="whitespace-nowrap text-[10px] font-medium uppercase tracking-wider text-slate-400">Sistem Informasi Pesantren</span>
                            <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>
</x-layouts::auth>