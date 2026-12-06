<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminUserWebController;
use App\Http\Controllers\AdminProductWebController;
use App\Http\Controllers\AdminCategoryWebController;
use App\Http\Controllers\AdminWantedItemWebController;
use App\Http\Controllers\AdminReportWebController;

Route::get('/', function () {
    return redirect('/admin/login');
});

// 1. RUTE AUTENTIKASI (Bisa diakses tanpa login)
Route::get('/admin/login', [AdminAuthController::class, 'showLogin'])->name('login');
Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::post('/admin/logout', [AdminAuthController::class, 'logout'])->name('logout');

// 2. RUTE ADMIN (Dikunci menggunakan middleware 'auth' dan 'admin')
Route::prefix('admin')->middleware(['auth', 'admin'])->group(function () {
    
    // Dashboard
    Route::get('/dashboard', function () {
        return view('admin.dashboard');
    });

    // Manajemen Pengguna
    Route::get('/users', [AdminUserWebController::class, 'index']);
    Route::get('/users/{user}', [AdminUserWebController::class, 'show']);


    // Manajemen Produk
    Route::get('/products', [AdminProductWebController::class, 'index']);

    // Edit produk: harus berada sebelum route detail
    Route::get('/products/{product}/edit', [AdminProductWebController::class, 'edit']);
    Route::put('/products/{product}', [AdminProductWebController::class, 'update']);

    // Detail dan hapus produk
    Route::get('/products/{product}', [AdminProductWebController::class, 'show']);
    Route::delete('/products/{product}', [AdminProductWebController::class, 'destroy']);


    // Manajemen Kategori (Menggunakan Resource karena CRUD-nya lengkap)
    // 1 baris ini otomatis membuatkan rute: index, create, store, show, edit, update, destroy
    Route::resource('categories', AdminCategoryWebController::class);

    // Manajemen Barang Dicari (Wanted Items)
    Route::get('/wanted-items', [AdminWantedItemWebController::class, 'index']);
    Route::get('/wanted-items/{wantedItem}', [AdminWantedItemWebController::class, 'show']);
    Route::delete('/wanted-items/{wantedItem}', [AdminWantedItemWebController::class, 'destroy']);

    // Manajemen Laporan
    Route::get('/reports', [AdminReportWebController::class, 'index']);
    Route::get('/reports/{report}', [AdminReportWebController::class, 'show']);
    Route::put('/reports/{report}', [AdminReportWebController::class, 'update']);
});