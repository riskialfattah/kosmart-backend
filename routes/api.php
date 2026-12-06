<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\WantedItemController;
use App\Http\Controllers\Api\RatingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AdminCategoryController;
use App\Http\Controllers\Api\AdminProductController;
use App\Http\Controllers\Api\AdminWantedItemController;
use App\Http\Controllers\Api\ProductImageController;
use App\Http\Controllers\Api\CodProposalController;
use App\Http\Controllers\Api\NotificationController;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product}', [ProductController::class, 'show']);

Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/categories/{category}', [CategoryController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'update']);

    Route::get('/admin/users', [AdminUserController::class, 'index']);
    Route::get('/admin/users/{user}', [AdminUserController::class, 'show']);
    Route::put('/admin/users/{user}', [AdminUserController::class, 'update']);
    Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy']);

    Route::get('/admin/categories', [AdminCategoryController::class, 'index']);
    Route::get('/admin/categories/{category}', [AdminCategoryController::class, 'show']);
    Route::post('/admin/categories', [AdminCategoryController::class, 'store']);
    Route::put('/admin/categories/{category}', [AdminCategoryController::class, 'update']);
    Route::delete('/admin/categories/{category}', [AdminCategoryController::class, 'destroy']);

    Route::get('/admin/products', [AdminProductController::class, 'index']);
    Route::get('/admin/products/{product}', [AdminProductController::class, 'show']);
    Route::delete('/admin/products/{product}', [AdminProductController::class, 'destroy']);

    Route::get('/admin/wanted-items', [AdminWantedItemController::class, 'index']);
    Route::get('/admin/wanted-items/{wantedItem}', [AdminWantedItemController::class, 'show']);
    Route::patch('/admin/wanted-items/{wantedItem}/status', [AdminWantedItemController::class, 'updateStatus']);
    Route::delete('/admin/wanted-items/{wantedItem}', [AdminWantedItemController::class, 'destroy']);

    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/my-products', [ProductController::class, 'myProducts']);

    Route::post('/products/{product}/images', [ProductImageController::class, 'store']);
    Route::delete('/product-images/{productImage}', [ProductImageController::class, 'destroy']);

    Route::put('/products/{product}', [ProductController::class, 'update']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);
    Route::patch('/products/{product}/sold', [ProductController::class, 'markAsSold']);

    Route::post('/products/{product}/favorite', [FavoriteController::class, 'store']);
    Route::delete('/products/{product}/favorite', [FavoriteController::class, 'destroy']);
    Route::get('/favorites', [FavoriteController::class, 'index']);

    Route::post('/messages', [MessageController::class, 'store']);
    Route::get('/messages', [MessageController::class, 'index']);

    // Kesepakatan & Usulan COD
    Route::get('/cod-proposals', [CodProposalController::class, 'index']);
    Route::get('/cod-proposals/current', [CodProposalController::class, 'current']);
    Route::post('/cod-proposals', [CodProposalController::class, 'store']);
    Route::get('/cod-proposals/{codProposal}', [CodProposalController::class, 'show']);
    Route::post('/cod-proposals/{codProposal}/accept', [CodProposalController::class, 'accept']);
    Route::post('/cod-proposals/{codProposal}/reject', [CodProposalController::class, 'reject']);
    Route::post('/cod-proposals/{codProposal}/cancel', [CodProposalController::class, 'cancel']);
    Route::post('/cod-proposals/{codProposal}/simulate-payment', [CodProposalController::class, 'simulatePayment']);
    Route::post('/cod-proposals/{codProposal}/reject-item', [CodProposalController::class, 'rejectItem']);
    Route::post('/cod-proposals/{codProposal}/complete',[CodProposalController::class, 'complete']);

    Route::get('/wanted-items', [WantedItemController::class, 'index']);
    Route::post('/wanted-items', [WantedItemController::class, 'store']);
    Route::get('/wanted-items/{wantedItem}', [WantedItemController::class, 'show']);
    Route::put('/wanted-items/{wantedItem}', [WantedItemController::class, 'update']);
    Route::delete('/wanted-items/{wantedItem}', [WantedItemController::class, 'destroy']);

    Route::post('/products/{product}/ratings', [RatingController::class, 'store']);
    Route::get('/products/{product}/ratings', [RatingController::class, 'index']);

    Route::post('/products/{product}/reports', [ReportController::class, 'store']);
    Route::get('/reports', [ReportController::class, 'index']);
    Route::patch('/reports/{report}/status', [ReportController::class, 'updateStatus']);

    // Notifikasi In-App
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy']);

    
});
