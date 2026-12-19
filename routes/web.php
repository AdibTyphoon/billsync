<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\BillController;
use App\Http\Controllers\BillerController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Kumpulan laluan untuk Profil
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

// Laluan untuk tarik bil dari Gmail (Sync)
Route::post('/baca-emel', [BillController::class, 'ekstrakDanSimpan'])
    ->middleware('auth'); // Wajib login untuk tekan sync


// ==============================================================
// KUMPULAN LALUAN SELAMAT (Wajib Login & Verified)
// ==============================================================
Route::middleware(['auth', 'verified'])->group(function () {
    
    // --- 1. LALUAN UNTUK MONITORED BILLERS (CRUD) ---
    // Papar senarai Biller
    Route::get('/monitored-billers', [BillerController::class, 'index'])->name('monitored-billers');
    // Tambah Biller Baru
    Route::post('/billers', [BillerController::class, 'store']);
    // Padam Biller
    Route::delete('/billers/{id}', [BillerController::class, 'destroy']);

    // --- 2. LALUAN UNTUK ADMIN PORTAL ---
    Route::middleware('admin')->group(function () {
        Route::get('/admin-portal', [AdminController::class, 'index'])->name('admin-portal');
        Route::post('/admin/billers', [AdminController::class, 'store']);
        Route::put('/admin/billers/{id}', [AdminController::class, 'update']);
        Route::delete('/admin/billers/{id}', [AdminController::class, 'destroy']);
        Route::put('/admin/subscriptions/{id}/approve', [AdminController::class, 'approve']);
        Route::delete('/admin/subscriptions/{id}/reject', [AdminController::class, 'reject']);
    });

    // --- 3. LALUAN UNTUK TELEGRAM BOT ---
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/telegram/link', [TelegramController::class, 'beginLink']);
        Route::post('/telegram/sync', [TelegramController::class, 'sync']);
        Route::post('/telegram/test', [TelegramController::class, 'testMessage']);
    });

    // --- 4. LALUAN UNTUK PENGURUSAN BIL ---
    Route::patch('/bills/{id}/mark-as-paid', [BillController::class, 'markAsPaid'])->name('bills.mark-as-paid');

});
