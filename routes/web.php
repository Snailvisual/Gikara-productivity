<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\InsightController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\GoogleCalendarController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Di sini adalah tempat di mana Anda dapat mendaftarkan rute web untuk
| aplikasi Anda. Rute-rute ini dimuat oleh RouteServiceProvider
| dan semuanya akan ditugaskan ke grup middleware "web".
|
*/

// Rute halaman utama, langsung alihkan ke dashboard jika sudah login
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Rute Dashboard utama setelah login
Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Grup untuk rute yang memerlukan otentikasi
Route::middleware(['auth', 'verified'])->group(function () {
    // Rute untuk Manajemen Tugas (CRUD)
    Route::resource('tasks', TaskController::class);
    Route::post('/tasks/{task}/schedule', [TaskController::class, 'schedule'])->name('tasks.schedule');
    Route::post('/tasks/quick-create', [TaskController::class, 'quickCreate'])->name('tasks.quick_create');
    Route::post('/tasks/toggle-complete', [TaskController::class, 'toggleComplete'])->name('tasks.toggle_complete');

    // Rute untuk Manajemen Kategori
    Route::resource('categories', CategoryController::class);

    // Rute untuk Halaman Kalender
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');
    Route::get('/calendar/refresh', [CalendarController::class, 'refresh'])->name('calendar.refresh');

    // Rute untuk Halaman Insight
    Route::get('/insights', [InsightController::class, 'index'])->name('insights.index');

    // Rute untuk Pengaturan Notifikasi
    Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
    Route::patch('/settings', [SettingController::class, 'update'])->name('settings.update');

    // Rute untuk Profil Pengguna
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Rute untuk Otentikasi Google Calendar
    Route::get('/google/redirect', [GoogleCalendarController::class, 'redirectToGoogle'])->name('google.redirect');
    Route::get('/google/callback', [GoogleCalendarController::class, 'handleGoogleCallback'])->name('google.callback');
    // Alias untuk menyesuaikan nilai GOOGLE_REDIRECT_URI lama
    Route::get('/google-calendar/callback', [GoogleCalendarController::class, 'handleGoogleCallback']);

    // Putuskan akun Google yang tertaut
    Route::post('/google/disconnect', [GoogleCalendarController::class, 'disconnect'])->name('google.disconnect');

    // Buat event Google Calendar secara langsung
    Route::post('/google/events', [GoogleCalendarController::class, 'createEvent'])->name('google.events.create');

    // Kelola daftar kalender Google yang diikutkan
    Route::get('/google/calendars', [GoogleCalendarController::class, 'listCalendars'])->name('google.calendars');
    Route::post('/google/calendars', [GoogleCalendarController::class, 'saveCalendars'])->name('google.calendars.save');
});

// Memuat rute otentikasi default (login, register, dll.)
require __DIR__.'/auth.php';
