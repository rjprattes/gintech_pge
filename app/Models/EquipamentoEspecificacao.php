<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipamentoEspecificacao extends Model
{
    protected $table = 'equipamento_especificacoes';

    protected $fillable = [
        'equipamento_id', 'fabricante_modelo', 'sistema_operacional', 'ultimo_boot', 'uptime_minutos',
        'bios', 'processador',
        'ram_total', 'slots_memoria', 'placas_video', 'discos_fisicos',
        'particoes_logicas', 'dominio_ad', 'endereco_ip', 'usuario_login', 'usuario_nome',
        'usuario_email', 'usuario_cargo', 'diretorio_arquivo', 'data_coleta'
    ];

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }
}