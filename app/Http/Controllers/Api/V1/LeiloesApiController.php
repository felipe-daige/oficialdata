<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Api\DocumentosApi;
use App\Services\Leiloes\LeiloesAbertos;
use App\Support\Api\RespostaApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LeiloesApiController extends Controller
{
    public function __construct(private readonly DocumentosApi $documentos, private readonly LeiloesAbertos $leiloes) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->documentos->podeUsar(Auth::guard('sanctum')->user())) {
            return RespostaApi::erroTransporte(403, 'Leilões não liberados.', ['Esta conta não tem acesso aos leilões pela API.'], $request);
        }

        // O mapa é um único objeto. O envelope padrão converte data em lista.
        $envelope = RespostaApi::envelope(200, 'OK', request: $request);
        $envelope['data'] = $this->leiloes->saoPaulo();
        $envelope['data_count'] = count($envelope['data']['leiloes']);

        return RespostaApi::json(200, $envelope, $request);
    }
}
