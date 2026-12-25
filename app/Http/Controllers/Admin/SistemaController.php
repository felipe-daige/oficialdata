<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SistemaController extends Controller
{
    public function __invoke(Request $request)
    {
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        return view('admin.sistema', ['aba' => 'sistema']);
    }
}
