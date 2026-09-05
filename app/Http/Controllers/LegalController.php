<?php

namespace App\Http\Controllers;

use App\Services\Lgpd\AceiteDocumentoService;
use App\Support\DocumentoLegal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Leitura e aceite dos documentos legais DENTRO do produto.
 *
 * `/termos` e `/privacidade` continuam existindo, mas viraram superfície PÚBLICA
 * (SEO, visitante sem conta). Quem já está no sistema lê no leitor em modal — sair
 * do app para ler jogava o usuário na landing (o SPA faz full-load em rota pública)
 * e, no signup, perdia o formulário inteiro pelo caminho.
 *
 * `conteudo` é público de propósito: o formulário de criação de conta precisa
 * mostrar o texto ANTES de existir sessão. Só devolve texto já público — nada aqui
 * depende de titular.
 */
class LegalController extends Controller
{
    public function conteudo(string $documento): JsonResponse
    {
        abort_unless(DocumentoLegal::existe($documento), 404);

        $vigencia = DocumentoLegal::vigenteDesde($documento);

        return response()->json([
            'slug' => $documento,
            'titulo' => DocumentoLegal::titulo($documento),
            'resumo' => DocumentoLegal::resumo($documento),
            'versao' => DocumentoLegal::versao($documento),
            'vigente_desde' => $vigencia?->format('d/m/Y'),
            'url_publica' => DocumentoLegal::rotaPublica($documento),
            'html' => view(DocumentoLegal::view($documento))->render(),
        ]);
    }

    public function aceitar(Request $request, string $documento, AceiteDocumentoService $aceite): JsonResponse
    {
        abort_unless(DocumentoLegal::existe($documento), 404);

        $user = $request->user();

        $aceite->aceitar($user, $documento, $request->ip(), $request->userAgent());

        return response()->json([
            'success' => true,
            'documento' => $documento,
            'versao' => DocumentoLegal::versao($documento),
            // O front usa isto para decidir se ainda sobra documento pendente antes de
            // liberar a navegação (interstitial de re-aceite).
            'pendentes' => DocumentoLegal::desatualizados($user->fresh()),
            'message' => DocumentoLegal::titulo($documento).' aceito. Registramos na sua trilha de consentimento.',
        ]);
    }
}
