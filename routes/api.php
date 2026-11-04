<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EquipamentoController;
use App\Http\Controllers\LogController;

// Rota pública de login
Route::post('/login', [AuthController::class, 'login']);

// Grupo de rotas protegidas (Exigirá o Token no Postman)
Route::middleware('auth:sanctum')->group(function () {
    // Aqui entrarão as rotas de Organização, Equipamentos, etc.
    Route::apiResource('/equipamentos', EquipamentoController::class);
    Route::get('/equipamentos', [EquipamentoController::class, 'index']);
    Route::post('/equipamentos', [EquipamentoController::class, 'store']);
    Route::put('/equipamentos/{equipamento}', [EquipamentoController::class, 'update']);
    // Rotas exclusivas de Admin
    Route::middleware('admin')->group(function () {
        Route::delete('/equipamentos/{id}', [EquipamentoController::class, 'destroy']);
        Route::get('/logs-auditoria', [LogController::class, 'index']);
    });
});