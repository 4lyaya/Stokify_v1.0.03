<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BarangController;
use App\Http\Controllers\Api\RiwayatController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

// Public Routes
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [AuthController::class, 'register']);

// Protected Routes
Route::middleware('auth:sanctum')->group(function () {
    // Auth Routes
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    
    // Barang Routes
    Route::apiResource('barang', BarangController::class);
    
    // Riwayat Routes
    Route::get('riwayat', [RiwayatController::class, 'index']);
    
    // Additional Barang Routes
    Route::post('barang/import', [BarangController::class, 'import']);
    Route::get('barang/export', [BarangController::class, 'export']);
    
    // Additional Riwayat Routes
    Route::post('riwayat/masuk', [RiwayatController::class, 'storeMasuk']);
    Route::post('riwayat/keluar', [RiwayatController::class, 'storeKeluar']);
    Route::get('riwayat/export', [RiwayatController::class, 'export']);
});

// Fallback Route
Route::fallback(function () {
    return response()->json([
        'message' => 'Endpoint tidak ditemukan. Silakan periksa dokumentasi API.'
    ], 404);
});