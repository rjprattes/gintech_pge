<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChamadoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EquipamentoController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MovimentacaoController;
use App\Http\Controllers\NotificacaoController;
use App\Http\Controllers\PerfilController;

// Rota pública de login
Route::post('/login', [AuthController::class, 'login']);

// Grupo de rotas protegidas (Operador e Admin)
Route::middleware('auth:sanctum')->group(function () {
    // Dashboard (visão geral e resumo público de movimentações recentes)
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Perfil do próprio usuário autenticado (operador ou admin)
    Route::get('/perfil', [PerfilController::class, 'show']);
    Route::patch('/perfil/senha', [PerfilController::class, 'alterarSenha']);

    // Equipamentos (visualização e edição cadastral)
    Route::get('/equipamentos', [EquipamentoController::class, 'index']);
    Route::get('/equipamentos/monitores-desktops', [EquipamentoController::class, 'monitoresDesktops']);
    Route::get('/equipamentos/{equipamento}', [EquipamentoController::class, 'show']);
    Route::put('/equipamentos/{equipamento}', [EquipamentoController::class, 'update']);

    // Movimentações (opções de preenchimento e registro)
    Route::get('/movimentacoes/opcoes', [MovimentacaoController::class, 'opcoes']);
    Route::post('/movimentacoes', [MovimentacaoController::class, 'store']);

    // Chamados / Solicitações de equipamentos e mudanças (Operadores e Admins)
    Route::get('/chamados/opcoes', [ChamadoController::class, 'opcoes']);
    Route::get('/chamados', [ChamadoController::class, 'index']);
    Route::post('/chamados', [ChamadoController::class, 'store']);
    Route::patch('/chamados/{id}/status', [ChamadoController::class, 'atualizarStatus']);

    // Central de Notificações (Operadores recebem Chamados; Admins+ recebem Acessos, Monitores e Chamados)
    Route::get('/notificacoes', [NotificacaoController::class, 'index']);
    Route::patch('/notificacoes/preferencias', [NotificacaoController::class, 'atualizarPreferencias']);
    Route::post('/notificacoes/marcar-lida', [NotificacaoController::class, 'marcarLida']);
    Route::post('/notificacoes/marcar-todas-lidas', [NotificacaoController::class, 'marcarTodasLidas']);

    // Rotas exclusivas de Admin (cadastro de equipamentos, exclusão, restauração, logs e painel de administração)
    Route::middleware('admin')->group(function () {
        Route::post('/equipamentos', [EquipamentoController::class, 'store']);
        Route::delete('/equipamentos/{id}', [EquipamentoController::class, 'destroy']);
        Route::post('/equipamentos/{id}/restaurar', [EquipamentoController::class, 'restore']);
        Route::get('/equipamentos/{id}/movimentacoes', [MovimentacaoController::class, 'porEquipamento']);
        Route::patch('/equipamentos/{id}/usuario-principal', [MovimentacaoController::class, 'definirUsuarioPrincipal']);
        Route::get('/logs-auditoria', [LogController::class, 'index']);

        // Painel de Administração (usuários, acessos e controle geral de atividades)
        Route::get('/admin/usuarios', [AdminController::class, 'usuarios']);
        Route::post('/admin/usuarios', [AdminController::class, 'criarUsuario']);
        Route::put('/admin/usuarios/{id}', [AdminController::class, 'atualizarUsuario']);
        Route::patch('/admin/usuarios/{id}/senha', [AdminController::class, 'redefinirSenha']);
        Route::post('/admin/usuarios/{id}/revogar-sessoes', [AdminController::class, 'revogarSessoes']);
        Route::get('/admin/usuarios/{id}/atividades', [AdminController::class, 'atividadesUsuario']);
        Route::get('/admin/atividades', [AdminController::class, 'atividades']);
        Route::get('/admin/uptime', [AdminController::class, 'uptime']);
        Route::post('/admin/uptime/{id}/verificar-atividade', [AdminController::class, 'verificarAtividade']);
    });
});