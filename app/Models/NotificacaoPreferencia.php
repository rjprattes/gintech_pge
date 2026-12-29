<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificacaoPreferencia extends Model
{
    protected $table = 'notificacao_preferencias';

    protected $fillable = [
        'funcionario_id',
        'ativo',
        'notificar_novo_acesso',
        'notificar_troca_monitor',
        'notificar_novo_chamado',
        'expirar_apos_horas',
        'toast_ativo',
        'toast_duracao_segundos',
        'marcado_tudo_lido_em',
    ];

    protected $casts = [
        'ativo'                   => 'boolean',
        'notificar_novo_acesso'   => 'boolean',
        'notificar_troca_monitor' => 'boolean',
        'notificar_novo_chamado'  => 'boolean',
        'expirar_apos_horas'      => 'integer',
        'toast_ativo'             => 'boolean',
        'toast_duracao_segundos'  => 'integer',
        'marcado_tudo_lido_em'    => 'datetime',
    ];

    public function funcionario()
    {
        return $this->belongsTo(Funcionario::class);
    }
}
