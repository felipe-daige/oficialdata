<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\RespostaApi;
use App\Support\Onr\AnexosOnr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Documentos do cliente para pedidos do registro de imóveis pela API pública (05/12/2026; hoje a certidão para fins de
 * usucapião). Guarda pelo mesmo {@see AnexosOnr} da tela, na pasta da conta, e devolve o código que a cotação leva em
 * `campos.anexos`. Não cobra nada. A rota leva o escopo da certidão (`api.escopo:certidao-usucapiao`) e só existe com
 * ela aberta; a conferência abaixo cobre a trava ligada depois do `route:cache`.
 */
class AnexosApiController extends Controller
{
    public const SLUG = 'certidao-usucapiao';

    /** APIs que recebem documento por aqui (07/12/2026: o título do e-Protocolo também). */
    public const SLUGS = [self::SLUG, EProtocoloApiController::SLUG];

    public function __construct(private readonly CatalogoApisProprias $catalogo) {}

    public function guardar(Request $request): JsonResponse
    {
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();
        $abertas = array_values(array_filter(self::SLUGS,
            fn (string $slug) => ($spec = $this->catalogo->porSlug($slug)) !== null && $this->catalogo->abertaPara($spec, $conta)));
        if ($abertas === [] || $conta->owner === null) {
            return RespostaApi::erroTransporte(404, 'Consulta ainda não integrável.', ['O envio de documentos ainda não está aberto pela API.'], $request);
        }
        $escopos = app(\App\Support\Api\EscoposApi::class);
        if (array_filter($abertas, fn (string $slug) => $escopos->permite($conta->currentAccessToken(), $slug)) === []) {
            return RespostaApi::erroTransporte(403, 'Escopo insuficiente.', ['Este token não tem o escopo de nenhuma API que recebe documentos ('
                .implode(', ', array_map(fn ($s) => '`'.$escopos->paraSlug($s).'`', $abertas)).').'], $request);
        }
        $v = Validator::make($request->all(), ['arquivo' => ['required', 'file', 'max:'.(AnexosOnr::LIMITE_ARQUIVO_MB * 1024)]], [
            'arquivo.required' => 'Envie o documento no campo `arquivo` (multipart).',
            'arquivo.file' => 'Envie o documento no campo `arquivo` (multipart).',
            'arquivo.max' => 'Cada documento pode ter até '.AnexosOnr::LIMITE_ARQUIVO_MB.' MB.',
        ]);
        if ($v->fails()) {
            return RespostaApi::erroTransporte(422, 'Documento recusado.', array_values($v->errors()->all()), $request);
        }
        try {
            $guardado = AnexosOnr::guardar($conta->owner, $request->file('arquivo'));
        } catch (ValidationException $e) {
            return RespostaApi::erroTransporte(422, 'Documento recusado.', array_values(array_map('strval', Arr::flatten($e->errors()))), $request);
        }

        return RespostaApi::sucessoSemCobranca([[
            'anexo' => $guardado['token'],
            'nome' => $guardado['nome'],
            'tamanho' => $guardado['tamanho'],
            'mensagem' => 'Documento guardado. Mande o código `anexo` no pedido: em `campos.anexos`, na caixa do documento (usucapião), ou em '
                .'`titulo` (protocolo eletrônico). Nada foi cobrado.',
        ]], $request);
    }
}
