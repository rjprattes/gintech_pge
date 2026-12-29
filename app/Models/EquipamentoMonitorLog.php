<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipamentoMonitorLog extends Model
{
    protected $table = 'equipamento_monitor_logs';

    protected $fillable = [
        'equipamento_id',
        'tipo_evento',
        'posicao_anterior',
        'posicao_nova',
        'monitor_anterior',
        'monitor_novo',
        'equipamento_relacionado_id',
        'detalhes',
        'data_coleta',
    ];

    protected $casts = [
        'monitor_anterior' => 'array',
        'monitor_novo'     => 'array',
        'data_coleta'      => 'datetime',
    ];

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }

    public function equipamentoRelacionado()
    {
        return $this->belongsTo(Equipamento::class, 'equipamento_relacionado_id');
    }
}
