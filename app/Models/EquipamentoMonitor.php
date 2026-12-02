<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipamentoMonitor extends Model
{
    protected $table = 'equipamento_monitores';

    protected $fillable = [
        'equipamento_id', 'posicao', 'fabricante', 'modelo', 'numero_serie', 'raw_info'
    ];

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }
}