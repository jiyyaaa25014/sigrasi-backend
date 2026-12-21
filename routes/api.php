<?php

use App\Http\Controllers\Api\AdminDataController;
use App\Http\Controllers\Api\ArsipDokumenController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\SertifikatIsoController;
use App\Http\Controllers\Api\TemuanAuditController;
use App\Http\Controllers\Api\VerifikasiDokumenController;
use Illuminate\Support\Facades\Route;

// Auth
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/users', [AdminDataController::class, 'users']);
    Route::post('/users', [AdminDataController::class, 'storeUser']);
    Route::put('/users/{id}', [AdminDataController::class, 'updateUser']);
    Route::get('/master/standar-iso/manage', [AdminDataController::class, 'standards']);
    Route::post('/master/standar-iso', [AdminDataController::class, 'storeStandard']);
    Route::put('/master/standar-iso/{id}', [AdminDataController::class, 'updateStandard']);
    Route::get('/master/unit-kerja/manage', [AdminDataController::class, 'departments']);
    Route::post('/master/unit-kerja', [AdminDataController::class, 'storeDepartment']);
    Route::put('/master/unit-kerja/{id}', [AdminDataController::class, 'updateDepartment']);
    Route::get('/activities', [AdminDataController::class, 'activities']);
    Route::post('/activities', [AdminDataController::class, 'storeActivity']);
    Route::get('/notifications', [AdminDataController::class, 'notifications']);
    Route::put('/notifications/{id}', [AdminDataController::class, 'updateNotification']);
    Route::delete('/notifications/{id}', [AdminDataController::class, 'deleteNotification']);
    Route::post('/notifications/read-all', [AdminDataController::class, 'readAllNotifications']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/master/unit-kerja', [MasterDataController::class, 'unitKerja']);
    Route::get('/master/standar-iso', [MasterDataController::class, 'standarIso']);

    Route::get('/temuan', [TemuanAuditController::class, 'index']);
    Route::get('/temuan/{id}/file', [TemuanAuditController::class, 'file']);
    Route::post('/temuan', [TemuanAuditController::class, 'store']);
    Route::put('/temuan/{id}', [TemuanAuditController::class, 'update']);

    Route::get('/verifikasi', [VerifikasiDokumenController::class, 'index']);
    Route::get('/verifikasi/{id}/file', [VerifikasiDokumenController::class, 'file']);
    Route::post('/verifikasi/upload', [VerifikasiDokumenController::class, 'store']);
    Route::put('/verifikasi/{id}/status', [VerifikasiDokumenController::class, 'verify']);

    Route::get('/arsip', [ArsipDokumenController::class, 'index']);
    Route::get('/arsip/{id}/file', [ArsipDokumenController::class, 'file']);
    Route::post('/arsip', [ArsipDokumenController::class, 'store']);
    Route::put('/arsip/{id}', [ArsipDokumenController::class, 'update']);
    Route::delete('/arsip/{id}', [ArsipDokumenController::class, 'destroy']);
    Route::get('/sertifikat', [SertifikatIsoController::class, 'index']);
    Route::get('/sertifikat/{id}/file', [SertifikatIsoController::class, 'file']);
    Route::post('/sertifikat', [SertifikatIsoController::class, 'store']);
    Route::put('/sertifikat/{id}', [SertifikatIsoController::class, 'update']);
    Route::delete('/sertifikat/{id}', [SertifikatIsoController::class, 'destroy']);
});
