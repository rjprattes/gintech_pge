<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
// use Spatie\Activitylog\Traits\LogsActivity;
// use Spatie\Activitylog\LogOptions;

class Equipamento extends Model
{
    use HasFactory, SoftDeletes;

    // Liberar estas colunas para serem preenchidas via requisição POST
    protected $fillable = [
        'nome',
        'hostname',
        'numero_serie',
        'numero_patrimonio',
        'tipo',
        'categoria',
        'status',
        'setor',
        'quantidade',
        'detalhes_almoxarifado',
        'organizacao_id',
    ];

    protected $casts = [
        'quantidade'            => 'integer',
        'detalhes_almoxarifado' => 'array',
    ];
    // Configurações do Spatie Activity Log
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable() // Vigia todas as colunas do $fillable acima
            ->logOnlyDirty() // Só salva no log se o valor realmente mudar
            ->dontSubmitEmptyLogs(); // Não cria logs vazios
    }

    // Criar o relacionamento: Um Equipamento pertence a uma Organização
    public function organizacao()
    {
        return $this->belongsTo(Organizacao::class);
    }

    public function especificacao()
    {
        return $this->hasOne(EquipamentoEspecificacao::class);
    }

    public function monitores()
    {
        return $this->hasMany(EquipamentoMonitor::class);
    }

    public function acessoLogs()
    {
        return $this->hasMany(EquipamentoAcessoLog::class);
    }

    public function monitorLogs()
    {
        return $this->hasMany(EquipamentoMonitorLog::class);
    }
}