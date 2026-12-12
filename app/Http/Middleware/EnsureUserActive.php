<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserActive
{
    /**
     * Cierra la sesión inmediatamente si la cuenta autenticada fue pasada a estado inactivo.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user && method_exists($user, 'estaActivo') && !$user->estaActivo()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Su cuenta se encuentra inactiva o deshabilitada. Comuníquese con la administración de CEFI.'
                    ], 403);
                }

                return redirect()->route('login')->withErrors([
                    'email' => 'Su cuenta se encuentra inactiva o deshabilitada. Comuníquese con la administración de CEFI.',
                ]);
            }
        }

        return $next($request);
    }
}
