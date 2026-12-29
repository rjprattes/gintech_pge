<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificacaoLeitura extends Model
{
    protected $table = 'notificacao_leituras';

    protected $fillable = [
        'funcionario_id',
        'origem',
        'referencia_id',
        'lida_em',
        'dispensada',
    ];

    protected $casts = [
        'lida_em'    => 'datetime',
        'dispensada' => 'boolean',
    ];

    public function funcionario()
    {
        return $this->belongsTo(Funcionario::class);
    }
}
