<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipamentoAcessoLog extends Model
{
    protected $table = 'equipamento_acesso_logs';

    protected $fillable = [
        'equipamento_id',
        'usuario_login',
        'usuario_nome',
        'usuario_email',
        'usuario_cargo',
        'tipo_evento',
        'eh_usuario_principal',
        'origem',
        'observacao',
        'registrado_por_id',
        'data_coleta',
    ];

    protected $casts = [
        'eh_usuario_principal' => 'boolean',
        'data_coleta'          => 'datetime',
    ];

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }

    public function registradoPor()
    {
        return $this->belongsTo(Funcionario::class, 'registrado_por_id');
    }
}
