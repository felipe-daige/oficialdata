<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->password_change_required) {
            return $next($request);
        }

        $url = route('password.initial.show');
        if ($request->isMethod('GET') && $request->routeIs('app.api.conectar')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => 'Defina uma nova senha para continuar.',
                'redirect' => $url,
            ], 403);
        }

        return redirect($url);
    }
}
