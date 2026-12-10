<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EquipamentoController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MovimentacaoController;

// Rota pública de login
Route::post('/login', [AuthController::class, 'login']);

// Grupo de rotas protegidas (Operador e Admin)
Route::middleware('auth:sanctum')->group(function () {
    // Dashboard (visão geral e resumo público de movimentações recentes)
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Equipamentos (visualização, cadastro e edição cadastral)
    Route::get('/equipamentos', [EquipamentoController::class, 'index']);
    Route::get('/equipamentos/{equipamento}', [EquipamentoController::class, 'show']);
    Route::post('/equipamentos', [EquipamentoController::class, 'store']);
    Route::put('/equipamentos/{equipamento}', [EquipamentoController::class, 'update']);

    // Movimentações (opções de preenchimento e registro)
    Route::get('/movimentacoes/opcoes', [MovimentacaoController::class, 'opcoes']);
    Route::post('/movimentacoes', [MovimentacaoController::class, 'store']);

    // Rotas exclusivas de Admin (exclusão, restauração, logs e painel de administração)
    Route::middleware('admin')->group(function () {
        Route::delete('/equipamentos/{id}', [EquipamentoController::class, 'destroy']);
        Route::post('/equipamentos/{id}/restaurar', [EquipamentoController::class, 'restore']);
        Route::get('/equipamentos/{id}/movimentacoes', [MovimentacaoController::class, 'porEquipamento']);
        Route::get('/logs-auditoria', [LogController::class, 'index']);

        // Painel de Administração (usuários, acessos e controle geral de atividades)
        Route::get('/admin/usuarios', [AdminController::class, 'usuarios']);
        Route::post('/admin/usuarios', [AdminController::class, 'criarUsuario']);
        Route::put('/admin/usuarios/{id}', [AdminController::class, 'atualizarUsuario']);
        Route::patch('/admin/usuarios/{id}/senha', [AdminController::class, 'redefinirSenha']);
        Route::post('/admin/usuarios/{id}/revogar-sessoes', [AdminController::class, 'revogarSessoes']);
        Route::get('/admin/usuarios/{id}/atividades', [AdminController::class, 'atividadesUsuario']);
        Route::get('/admin/atividades', [AdminController::class, 'atividades']);
    });
});