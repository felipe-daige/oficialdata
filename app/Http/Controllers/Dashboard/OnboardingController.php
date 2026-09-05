<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Lgpd\AceiteDocumentoService;
use App\Support\DocumentoLegal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Confirmação de onboarding pós-cadastro.
 *
 * O aceite legal já acontece no checkbox obrigatório do formulário de signup (gate).
 * Aqui o titular RECONFIRMA depois de ler os textos no leitor em modal — e é este
 * passo que tem a evidência forte: o botão só destrava quando os dois documentos
 * foram abertos e rolados até o fim.
 *
 * Passa pelo AceiteDocumentoService (e não só pelo ConsentLogService) para carimbar
 * de novo a versão vigente nas colunas do titular: se a versão subir entre o envio do
 * formulário e esta confirmação, o registro fica confirmado na versão que ele leu.
 */
class OnboardingController extends Controller
{
    public function confirmarTermos(Request $request, AceiteDocumentoService $aceite): JsonResponse
    {
        $aceite->aceitarVarios(
            $request->user(),
            DocumentoLegal::slugs(),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['success' => true]);
    }
}
