<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\ToursGuiados;
use Illuminate\Http\JsonResponse;

/**
 * Registra que o ATOR já viu um tour guiado — é o que impede a abertura automática de repetir.
 * O tour conta como visto ao ABRIR, não ao terminar: quem fecha no meio não quer vê-lo de novo
 * sozinho, e o botão `?` da topbar recomeça quando quiser. docs/plataforma/tour-guiado.md
 */
class TourGuiadoController extends Controller
{
    public function __invoke(string $chave): JsonResponse
    {
        abort_unless(ToursGuiados::existe($chave), 404);

        $ator = ToursGuiados::ator();
        abort_unless($ator, 401);

        ToursGuiados::marcarVisto($ator, $chave);

        return response()->json(['success' => true]);
    }
}
