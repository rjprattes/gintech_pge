<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Chamado extends Model
{
    protected $table = 'chamados';

    protected $fillable = [
        'numero_protocolo',
        'aberto_por_id',
        'atendido_por_id',
        'equipamento_id',
        'solicitante_nome',
        'solicitante_email',
        'solicitante_cargo',
        'setor_origem',
        'setor_destino',
        'tipo_solicitacao',
        'itens_solicitados',
        'motivo',
        'prioridade',
        'status',
        'observacao_resolucao',
        'iniciado_em',
        'concluido_em',
    ];

    protected $casts = [
        'itens_solicitados' => 'array',
        'iniciado_em'       => 'datetime',
        'concluido_em'      => 'datetime',
    ];

    public function abertoPor()
    {
        return $this->belongsTo(Funcionario::class, 'aberto_por_id');
    }

    public function atendidoPor()
    {
        return $this->belongsTo(Funcionario::class, 'atendido_por_id');
    }

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }
}
