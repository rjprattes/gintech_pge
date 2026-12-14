<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Verifica se está autenticado e se o nível de acesso é admin ou superadmin (Nível 100)
        if (!$request->user() || !$request->user()->isAdminOuSuperior()) {
            return response()->json(['message' => 'Acesso negado. Requer privilégios de administrador.'], 403);
        }

        return $next($request);
    }
}