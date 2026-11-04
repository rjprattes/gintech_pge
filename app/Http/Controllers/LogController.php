<?php

namespace App\Http\Controllers;

use App\Models\Movimentacao;
use Illuminate\Http\Request;

class LogController extends Controller
{
    public function index()
    {
        // O "with" carrega os relacionamentos que você definiu nos Models
        $logs = Movimentacao::with([
            'tipo', 
            'cadastrador', 
            'itens.equipamento'
        ])
        ->orderBy('created_at', 'desc')
        ->paginate(20);

        return response()->json($logs, 200);
    }
}