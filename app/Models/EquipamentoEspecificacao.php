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
        'particoes_logicas', 'perifericos_conectados', 'softwares_instalados',
        'dominio_ad', 'endereco_ip', 'usuario_login', 'usuario_nome',
        'usuario_email', 'usuario_cargo',
        'ultimo_acesso_login', 'ultimo_acesso_nome', 'ultimo_acesso_email', 'ultimo_acesso_cargo', 'ultimo_acesso_em',
        'diretorio_arquivo', 'data_coleta'
    ];

    protected $casts = [
        'perifericos_conectados' => 'array',
        'softwares_instalados'   => 'array',
    ];

    public function equipamento()
    {
        return $this->belongsTo(Equipamento::class);
    }
}