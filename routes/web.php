<?php

use App\Http\Controllers\ImpersonationController;
use App\Models\PermissionLetter;
use App\Services\PermissionLetterService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Auth::loginUsingId(1);

Route::view('/', 'welcome')->name('home');

Route::get('/surat-izin/verifikasi/{token}', function (string $token) {
    $letter = PermissionLetter::query()
        ->with([
            'formalInstitution:id,name',
            'permission.santri.area:id,name',
            'permission.santri.formalInstitutionClass:id,name',
            'permission.permissionType:id,name',
        ])
        ->where('verification_token', $token)
        ->first();

    $isValid = $letter?->isCurrentlyValid() ?? false;
    $hasNewerActiveLetter = ($letter && ! $letter->status)
        ? app(PermissionLetterService::class)->hasAnotherActiveLetter($letter)
        : false;

    return response()->view(
        'permission-letters.verify',
        compact('letter', 'isValid', 'token', 'hasNewerActiveLetter'),
        $letter ? 200 : 404
    );
})->name('permission-letters.verify');    
    
Route::middleware(['auth'])->group(function () {
    Route::post('/impersonate/leave', [ImpersonationController::class, 'leave'])
        ->middleware('throttle:20,1')
        ->name('impersonate.leave');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/dashboard', 'pages::dashboard')->name('dashboard');
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start'])
        ->whereNumber('user')
        ->middleware('throttle:20,1')
        ->name('impersonate.start');
    // Data Master (urutan FK)
    Route::prefix('master')->name('master.')->group(function () {
        // Admin penuh; DOK, KAMTIB, BK hanya melihat
        Route::middleware('role:admin|kamtib|dok|bk')->group(function () {
            Route::livewire('/formal-institutions', 'pages::master.formal-institutions.index')
                ->name('formal-institutions.index');
            Route::livewire('/classes', 'pages::master.classes.index')
                ->name('classes.index');
            Route::livewire('/areas', 'pages::master.areas.index')
                ->name('areas.index');
            Route::livewire('/santris', 'pages::master.santris.index')
                ->name('santris.index');
        });

        // Jenis Izin: hanya Admin & KAMTIB
        Route::middleware('role:admin|kamtib')->group(function () {
            Route::livewire('/permission-types', 'pages::master.permission-types.index')
                ->name('permission-types.index');
        });

        // Jenis Layanan & Anamnesa: hanya Admin & DOK
        Route::middleware('role:admin|dok')->group(function () {
            Route::livewire('/service-types', 'pages::master.service-types.index')
                ->name('service-types.index');
            Route::livewire('/anamnesias', 'pages::master.anamnesias.index')
                ->name('anamnesias.index');
        });
    });

    // Perizinan
    Route::livewire('/permissions', 'pages::permissions.index')
        ->middleware('can:permissions.view')
        ->name('permissions.index');
    Route::livewire('/permission-extensions', 'pages::permission-extensions.index')
        ->middleware('can:permission-extensions.view')
        ->name('permission-extensions.index');
    Route::livewire('/permission-letters', 'pages::permission-letters.index')
        ->middleware('can:permission-letters.view')
        ->name('permission-letters.index');
    Route::livewire('/violations', 'pages::santri-violations.index')
        ->middleware('can:violations.view')
        ->name('santri-violations.index');

    // Administrasi
    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::livewire('/users', 'pages::admin.users.index')->name('users.index');
        Route::livewire('/roles', 'pages::admin.roles.index')->name('roles.index');
    });
});

require __DIR__.'/settings.php';
