<?php

namespace App\Http\Controllers\Concerns;

/** Envelope canônico para páginas administrativas; fragmentos continuam HTML no SPA. */
trait RespondeAdmin
{
    protected function adminView(string $view, array $data)
    {
        if (request()->ajax() || request()->wantsJson()) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }
}
