<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;

class Funcionario extends Model
{
    use HasApiTokens, HasFactory, SoftDeletes;

    protected $fillable = [
        'unidade_id',
        'setor',
        'cargo',
        'nome',
        'cpf',
        'tipo_usuario',
        'situacao',
        'nivel_acesso',
        'perfil_id',
        'email',
        'data_nascimento',
        'senha',
    ];

    // Oculta a senha e o token em retornos de API por segurança
    protected $hidden = [
        'senha',
        'remember_token',
    ];

    public function isMaster(): bool
    {
        return $this->nivel_acesso === 'superadmin';
    }

    public function isAdminOuSuperior(): bool
    {
        return in_array($this->nivel_acesso, ['admin', 'superadmin'], true);
    }

    public function unidade()
    {
        return $this->belongsTo(Unidade::class);
    }

    public function movimentacoesCadastradas()
    {
        return $this->hasMany(Movimentacao::class, 'cadastrador_id');
    }

    public function movimentacoesSolicitadas()
    {
        return $this->hasMany(Movimentacao::class, 'solicitante_id');
    }
}