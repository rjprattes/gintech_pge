<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipamentoMonitor extends Model
{
    protected $table = 'equipamento_monitores';

    protected $fillable = [
        'equipamento_id', 'posicao', 'eh_tela_integrada', 'fabricante', 'modelo', 'numero_serie', 'raw_info'
    ];

    protected $casts = [
        'eh_tela_integrada' => 'boolean',
    ];

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }
}