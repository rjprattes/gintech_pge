<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Verifica se está logado e se o nível é admin
        if ($request->user() && $request->user()->nivel_acesso !== 'admin') {
            return response()->json(['message' => 'Acesso negado. Requer privilégios de administrador.'], 403);
        }

        return $next($request);
    }
}