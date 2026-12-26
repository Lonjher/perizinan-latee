@php
    $state = ! $letter ? 'not_found' : ($isValid ? 'valid' : 'inactive');

    $pageTitle = match ($state) {
        'valid' => __('Surat Izin Valid'),
        'inactive' => __('Surat Izin Tidak Aktif'),
        default => __('Surat Tidak Ditemukan'),
    };

    // Warna pekat untuk animate-pulse-glow karena keyframe di app.css mengatur opacity 0.15 - 0.3
    $orbTopClass = match ($state) {
        'valid' => 'bg-teal-400 dark:bg-teal-500',
        'inactive' => 'bg-amber-400 dark:bg-amber-500',
        default => 'bg-rose-400 dark:bg-rose-500',
    };

    $orbBottomClass = match ($state) {
        'valid' => 'bg-brand-300/25 dark:bg-brand-500/15',
        'inactive' => 'bg-orange-300/25 dark:bg-orange-500/15',
        default => 'bg-red-300/25 dark:bg-red-500/15',
    };

    $panelViaClass = match ($state) {
        'valid' => 'via-teal-50 dark:via-slate-900',
        'inactive' => 'via-amber-50 dark:via-slate-900',
        default => 'via-rose-50 dark:via-slate-900',
    };

    $panelOrbClass = match ($state) {
        'valid' => 'bg-teal-400 dark:bg-teal-500',
        'inactive' => 'bg-amber-400 dark:bg-amber-500',
        default => 'bg-rose-400 dark:bg-rose-500',
    };

    $pillClass = match ($state) {
        'valid' => 'border-teal-200 text-teal-800 dark:border-teal-900 dark:text-teal-300',
        'inactive' => 'border-amber-200 text-amber-800 dark:border-amber-900 dark:text-amber-300',
        default => 'border-rose-200 text-rose-800 dark:border-rose-900 dark:text-rose-300',
    };

    $dotClass = match ($state) {
        'valid' => 'bg-teal-500',
        'inactive' => 'bg-amber-500',
        default => 'bg-rose-500',
    };

    $eyebrowClass = match ($state) {
        'valid' => 'text-teal-700 dark:text-teal-300',
        'inactive' => 'text-amber-700 dark:text-amber-300',
        default => 'text-rose-700 dark:text-rose-300',
    };

    $headlineGradient = match ($state) {
        'valid' => 'from-brand-600 via-brand-500 to-teal-500 dark:from-brand-300 dark:via-brand-400 dark:to-teal-300',
        'inactive' => 'from-amber-600 via-amber-500 to-orange-500 dark:from-amber-300 dark:via-amber-400 dark:to-orange-300',
        default => 'from-rose-600 via-rose-500 to-orange-500 dark:from-rose-300 dark:via-rose-400 dark:to-orange-300',
    };

    $permission = $letter?->permission;
    $santri = $permission?->santri;
    $effectiveEnd = $permission?->effective_end_date ?? $permission?->last_date;
    $jenisIzin = $permission
        ? ($permission->is_sick ? 'Izin Sakit' : ($permission->permissionType?->name ?? 'Izin Keperluan'))
        : '—';
@endphp

<x-layouts::auth :title="$pageTitle">
    <div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-50 px-4 py-8 font-sans text-slate-800 transition-colors duration-300 dark:bg-slate-950 dark:text-slate-100 sm:px-6 lg:px-8">
        {{-- Latar dekoratif (mengikuti struktur login.blade.php) --}}
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 overflow-hidden bg-texture-grid">
            <div class="animate-pulse-glow absolute -left-32 -top-32 h-96 w-96 rounded-full blur-3xl {{ $orbTopClass }}"></div>
            <div class="animate-float absolute -bottom-32 -right-32 h-96 w-96 rounded-full blur-3xl {{ $orbBottomClass }}"></div>
        </div>

        <div class="relative z-10 w-full max-w-4xl overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-2xl shadow-slate-900/10 transition-colors duration-300 dark:border-slate-800 dark:bg-slate-900 dark:shadow-black/40">
            <div class="grid lg:grid-cols-12">
                {{-- Panel branding --}}
                <section class="relative hidden flex-col justify-between overflow-hidden border-r border-slate-200 bg-gradient-to-br from-slate-100 to-white p-8 dark:border-slate-800 dark:from-slate-800 dark:to-slate-950 lg:col-span-5 lg:flex xl:p-9 {{ $panelViaClass }}">
                    <div aria-hidden="true" class="animate-pulse-glow pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full blur-3xl {{ $panelOrbClass }}"></div>

                    <div class="relative z-10 flex items-center gap-3 flex justify-center flex-col">
                        <div class="flex w-30 items-center justify-center overflow-hidden rounded-full">
                            <img src="{{ asset('images/logo.webp') }}" alt="Logo Annuqayah Latee" class="h-full w-full object-cover">
                        </div>
                        <span class="font-bold">PP ANNUQAYAH LATEE</span>
                    </div>

                    <div class="relative z-10 my-auto py-10">
                        <div class="mb-5 inline-flex items-center gap-2 rounded-full border bg-white/80 px-3 py-1.5 text-[9px] font-semibold tracking-wide shadow-sm backdrop-blur dark:bg-slate-900/70 {{ $pillClass }}">
                            @if ($state === 'valid')
                                <span class="relative flex h-2 w-2">
                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full opacity-75 {{ $dotClass }}"></span>
                                    <span class="relative inline-flex h-2 w-2 rounded-full {{ $dotClass }}"></span>
                                </span>
                                Dokumen Valid &amp; Aktif
                            @elseif ($state === 'inactive')
                                <span class="h-2 w-2 rounded-full {{ $dotClass }}"></span>
                                Dokumen Nonaktif
                            @else
                                <span class="h-2 w-2 rounded-full {{ $dotClass }}"></span>
                                Tidak Ditemukan
                            @endif
                        </div>

                        <h1 class="font-display text-3xl font-extrabold leading-tight tracking-tight text-brand-700 dark:text-white xl:text-4xl">
                            @if ($state === 'valid')
                                Surat izin<br>
                                <span class="animate-gradient-x bg-gradient-to-r bg-[length:200%_200%] bg-clip-text text-transparent {{ $headlineGradient }}">terverifikasi.</span>
                            @elseif ($state === 'inactive')
                                Surat izin<br>
                                <span class="animate-gradient-x bg-gradient-to-r bg-[length:200%_200%] bg-clip-text text-transparent {{ $headlineGradient }}">tidak aktif.</span>
                            @else
                                Surat tidak<br>
                                <span class="animate-gradient-x bg-gradient-to-r bg-[length:200%_200%] bg-clip-text text-transparent {{ $headlineGradient }}">terdaftar.</span>
                            @endif
                        </h1>

                        <p class="mt-4 max-w-md text-xs leading-6 text-slate-600 dark:text-slate-400">
                            @if ($state === 'valid')
                                Dokumen ini tercatat resmi di sistem perizinan Pondok Pesantren Annuqayah Latee dan berlaku untuk lembaga pendidikan tujuan.
                            @elseif ($state === 'inactive')
                                Dokumen ini terdaftar dalam sistem Pondok Pesantren Annuqayah Latee, namun status surat atau masa perizinannya sudah tidak berlaku.
                            @else
                                Kode verifikasi yang dipindai tidak ditemukan dalam basis data resmi Pondok Pesantren Annuqayah Latee atau telah dihapus.
                            @endif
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

                {{-- Konten hasil verifikasi --}}
                <main class="flex min-w-0 items-center justify-center px-5 py-8 sm:px-8 lg:col-span-7 lg:px-10 lg:py-10">
                    <div class="w-full min-w-0 max-w-md">
                        {{-- Bar atas mobile + toggle tema --}}
                        <div class="mb-4 flex items-center justify-between gap-4 lg:justify-end">
                            <div class="flex min-w-0 items-center gap-3 lg:hidden">
                                <div class="h-10 w-10 shrink-0 overflow-hidden rounded-full bg-white shadow ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700">
                                    <img src="{{ asset('images/logo.webp') }}" alt="Logo Annuqayah Latee" class="h-full w-full object-cover">
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-extrabold tracking-wider text-slate-900 dark:text-white">PP ANNUQAYAH LATEE</p>
                                    <p class="truncate text-[9px] uppercase tracking-wider text-slate-500 dark:text-slate-400">Sistem Informasi Pesantren</p>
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

                        {{-- Header status --}}
                        <header class="mb-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-[10px] font-bold uppercase tracking-[0.22em] {{ $eyebrowClass }}">
                                    Verifikasi Surat Izin
                                </p>
                                <span class="inline-flex items-center gap-1.5 rounded-full border bg-white px-2 py-0.5 text-[9.5px] font-semibold lg:hidden dark:bg-slate-900 {{ $pillClass }}">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $dotClass }}"></span>
                                    {{ $state === 'valid' ? 'Valid' : ($state === 'inactive' ? 'Nonaktif' : 'Tidak Valid') }}
                                </span>
                            </div>

                            <h2 class="mt-3 font-display text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white sm:text-3xl">
                                @if ($state === 'valid')
                                    Surat Izin Valid &amp; Aktif
                                @elseif ($state === 'inactive')
                                    Surat Izin Tidak Aktif
                                @else
                                    Surat Tidak Ditemukan
                                @endif
                            </h2>

                            <p class="mt-2 text-xs leading-5 text-slate-500 dark:text-slate-400">
                                @if ($state === 'valid')
                                    Berikut rincian santri dan masa berlaku perizinan yang tercatat di sistem.
                                @elseif ($state === 'inactive')
                                    Surat ini terdaftar, namun tidak lagi aktif digunakan sebagai bukti izin berjalan.
                                @else
                                    Kode verifikasi tidak terdaftar dalam sistem atau surat telah dihapus.
                                @endif
                            </p>
                        </header>

                        @if ($state === 'not_found')
                            <div class="space-y-4 text-xs">
                                <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs leading-5 text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">
                                    Pastikan QR code yang dipindai berasal dari <strong>surat izin resmi PP Annuqayah Latee</strong>. Jika terdapat surat fisik yang tidak terdeteksi, harap konfirmasikan ke <strong>KAMTIB</strong> atau admin pesantren.
                                </div>

                                <div>
                                    <p class="mb-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Token yang Dipindai
                                    </p>
                                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 font-mono text-[11px] break-all text-slate-600 dark:border-slate-700 dark:bg-slate-800/60 dark:text-slate-300">
                                        {{ $token }}
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="space-y-4 text-xs">
                                @if ($permission?->isFinished())
                                    Masa perizinan terkait surat ini telah <strong>selesai</strong>
                                    @if ($permission->actual_finished_date)
                                        pada <strong class="tabular-nums">{{ $permission->actual_finished_date->format('d/m/Y') }}</strong>
                                    @endif
                                    dan surat tidak lagi berlaku.
                                @elseif (! $letter->status)
                                    Surat ini telah <strong>dicabut / dinonaktifkan</strong> dan tidak dapat digunakan sebagai bukti izin aktif.
                                @elseif ($permission?->is_due)
                                    Perizinan ini telah <strong>melewati batas waktu berlaku</strong>. Harap konfirmasi ke KAMTIB.
                                @else
                                    Status surat atau regulasi perizinan terkait saat ini sudah <strong>tidak aktif</strong>.
                                @endif
                                @if ($state === 'inactive')
                                    <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs leading-5 text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                        @if (! $letter->status)
                                            Surat ini telah <strong>dicabut / dinonaktifkan</strong> dan tidak dapat digunakan sebagai bukti izin aktif.
                                        @elseif ($permission?->permission_status)
                                            Masa perizinan terkait surat ini telah <strong>selesai</strong>.
                                        @elseif ($permission?->is_due)
                                            Perizinan ini telah <strong>melewati batas waktu berlaku</strong>. Harap konfirmasi ke KAMTIB.
                                        @else
                                            Status surat atau regulasi perizinan terkait saat ini sudah <strong>tidak aktif</strong>.
                                        @endif
                                    </div>
                                @endif

                                {{-- Identitas Santri & Lembaga --}}
                                <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-3.5 dark:border-slate-800 dark:bg-slate-800/40">
                                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 pb-2.5 dark:border-slate-700/70">
                                        <div class="min-w-0">
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Nama Santri</div>
                                            <div class="mt-0.5 text-sm font-bold text-slate-900 dark:text-white">{{ $santri?->name ?? '—' }}</div>
                                        </div>
                                        <span class="rounded-full bg-white px-2.5 py-0.5 font-mono text-[10.5px] font-semibold text-slate-700 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-700">
                                            NIS {{ $santri?->nis ?? '—' }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Lembaga Formal</div>
                                            <div class="mt-0.5 font-semibold text-slate-800 dark:text-slate-100">{{ $letter->formalInstitution?->name ?? '—' }}</div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Kelas</div>
                                            <div class="mt-0.5">
                                                <flux:badge size="sm" color="sky">
                                                    {{ $santri?->formalInstitutionClass?->name ?? '—' }}
                                                </flux:badge>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Asrama / Kamar</div>
                                            <div class="mt-0.5 font-semibold text-slate-800 dark:text-slate-100">
                                                {{ $santri?->area?->name ?? '—' }}
                                                @if ($santri?->room_number)
                                                    <span class="font-normal text-slate-500 dark:text-slate-400">· Kamar {{ $santri->room_number }}</span>
                                                @endif
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Tanggal Berlaku Surat</div>
                                            <div class="mt-0.5 font-semibold tabular-nums text-slate-800 dark:text-slate-100">
                                                {{ $letter->effective_date?->format('d/m/Y') ?? '—' }}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Rincian Perizinan --}}
                                @if ($permission)
                                    <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200/80 p-3.5 sm:grid-cols-2 dark:border-slate-800">
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Jenis Izin</div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                <span class="font-semibold text-slate-900 dark:text-white">{{ $jenisIzin }}</span>
                                                @if ($permission->is_home !== null)
                                                    <flux:badge size="sm" :color="$permission->is_home ? 'indigo' : 'zinc'">
                                                        {{ $permission->is_home ? 'Pulang' : 'Tidak Pulang' }}
                                                    </flux:badge>
                                                @endif
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Periode Izin</div>
                                            <div class="mt-0.5 font-semibold tabular-nums text-slate-900 dark:text-white">
                                                {{ $permission->start_date?->format('d/m/Y') ?? '—' }}
                                                –
                                                {{ $effectiveEnd?->format('d/m/Y') ?? '—' }}
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Status Regulasi</div>
                                            <div class="mt-0.5">
                                                <flux:badge size="sm" :color="$isValid ? 'emerald' : 'amber'">
                                                    {{ $permission->regulation_status?->label ?? '—' }}
                                                </flux:badge>
                                            </div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400">Jumlah Cetak</div>
                                            <div class="mt-0.5 font-semibold tabular-nums text-slate-900 dark:text-white">
                                                {{ $letter->print_count }} kali
                                                @if ($letter->last_printed_at)
                                                    <span class="block text-[10px] font-normal text-slate-500 dark:text-slate-400">
                                                        Terakhir: {{ $letter->last_printed_at->format('d/m/Y H:i') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                {{-- Token Verifikasi --}}
                                <div class="flex flex-col gap-2 rounded-xl border border-slate-200/80 bg-slate-50 px-3 py-2.5 sm:flex-row sm:items-center dark:border-slate-700/80 dark:bg-slate-800/50">
                                    <span class="min-w-0 flex-1 font-mono text-[10px] break-all text-slate-600 dark:text-slate-300">
                                        {{ $letter->verification_token }}
                                    </span>
                                    <button type="button" id="copy-token-btn"
                                        data-token="{{ $letter->verification_token }}"
                                        class="inline-flex w-fit shrink-0 cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[10px] font-medium text-slate-700 shadow-sm transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800">
                                        <span id="copy-token-label">Salin</span>
                                    </button>
                                </div>
                            </div>
                        @endif

                        {{-- Footer divider --}}
                        <div class="mt-7 flex items-center gap-4">
                            <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                            <span class="whitespace-nowrap text-[10px] font-medium uppercase tracking-wider text-slate-400 tabular-nums">
                                Diperiksa {{ now()->format('d/m/Y H:i') }}
                            </span>
                            <span class="h-px flex-1 bg-slate-200 dark:bg-slate-800"></span>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const copyBtn = document.getElementById('copy-token-btn');
            const copyLabel = document.getElementById('copy-token-label');
            copyBtn?.addEventListener('click', async () => {
                const token = copyBtn.getAttribute('data-token') || '';
                try {
                    await navigator.clipboard.writeText(token);
                } catch (_) {
                    const input = document.createElement('textarea');
                    input.value = token;
                    document.body.appendChild(input);
                    input.select();
                    document.execCommand('copy');
                    document.body.removeChild(input);
                }
                if (copyLabel) {
                    copyLabel.textContent = 'Disalin';
                    setTimeout(() => { copyLabel.textContent = 'Salin'; }, 1800);
                }
            });
        })();
    </script>
</x-layouts::auth>