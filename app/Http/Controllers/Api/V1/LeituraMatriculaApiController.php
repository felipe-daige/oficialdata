<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Support\Api\EscoposApi;
use App\Support\Api\RespostaApi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Leitura da matrícula por IA na API — docs/plataforma/api/leitura-matricula.md.
 *
 * `POST /v1/consultas/{protocolo}/leitura` pede (e cobra) a leitura do documento que o protocolo
 * JÁ entregou: visualização de matrícula ou certidão de inteiro teor. `GET` acompanha e não cobra.
 *
 * 🔴 **Nunca fala com o cartório.** Lê o PDF arquivado; o único gasto é a IA. O motor é o mesmo da
 * tela ({@see LeituraMatriculaService}): uma leitura por documento por conta (`UNIQUE (account_id,
 * arquivo_sha256)`), estorno integral quando sai `ilegivel`/`falhou`, reuso a R$ 0.
 *
 * Sem `api.escopo` na rota pelo mesmo motivo do documento: o escopo depende da FONTE que o
 * protocolo executou, e o controller confere contra o lote.
 */
class LeituraMatriculaApiController extends Controller
{
    public function __construct(
        private readonly CatalogoApisProprias $catalogo,
        private readonly EscoposApi $escopos,
        private readonly LeituraMatriculaService $leituras,
    ) {}

    public function pedir(Request $request, string $protocolo): JsonResponse
    {
        $alvo = $this->protocolo($request, $protocolo);
        if ($alvo instanceof JsonResponse) {
            return $alvo;
        }
        [$conta, $lote, $resultado, $bloco] = $alvo;

        if (! (bool) config('api.leitura_matricula.ativa', true)) {
            return RespostaApi::erroTransporte(503, 'Leitura temporariamente indisponível.', [
                'A leitura da matrícula está pausada. Nada foi cobrado; tente mais tarde.',
            ], $request);
        }

        if (strtoupper(trim((string) ($bloco['status_consulta'] ?? ''))) === 'EM_EMISSAO') {
            return RespostaApi::erroTransporte(409, 'Documento ainda em emissão.', [
                'A leitura só pode ser pedida depois que o documento for entregue. Acompanhe em `GET /v1/consultas/'.$lote->id.'`. Nada foi cobrado.',
            ], $request);
        }

        if ($resultado === null || LeituraMatriculaService::documentoDoResultado($resultado) === null) {
            return RespostaApi::resultado6xx(602, 'Documento não arquivado.', [
                'Este protocolo não tem o PDF arquivado na plataforma, então não há o que ler. Nada foi cobrado.',
            ], $request);
        }

        $dono = User::findOrFail((int) $conta->owner_user_id);

        try {
            $leitura = $this->leituras->pedir($dono, $resultado->id, 'api');
        } catch (HttpException $e) {
            return match ($e->getStatusCode()) {
                402 => RespostaApi::erroTransporte(402, 'Saldo insuficiente.', [
                    'Faltou saldo para a leitura: são necessários R$ '.number_format(\App\Support\Api\PrecoLeituraApi::para($dono), 2, ',', '.').'.',
                ], $request),
                default => RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', [], $request),
            };
        }

        // Cobrou AGORA: linha nova, ou tentativa ilegível/falha anterior que recomeçou (débito novo).
        // Reuso devolve a linha existente intocada, a R$ 0.
        $cobrou = (float) $leitura->valor_cobrado > 0
            && ($leitura->wasRecentlyCreated || $leitura->wasChanged('saldo_transacao_id'));

        return $this->resposta($leitura->refresh(), $lote, $request, $cobrou);
    }

    public function acompanhar(Request $request, string $protocolo): JsonResponse
    {
        $alvo = $this->protocolo($request, $protocolo);
        if ($alvo instanceof JsonResponse) {
            return $alvo;
        }
        [$conta, $lote, $resultado] = $alvo;

        $documento = $resultado !== null ? LeituraMatriculaService::documentoDoResultado($resultado) : null;
        $leitura = $documento !== null
            ? LeituraMatriculaService::leituraDoArquivo((int) $conta->id, $documento['path'])
            : null;

        if ($leitura === null) {
            return RespostaApi::erroTransporte(404, 'Leitura não pedida.', [
                'Nenhuma leitura para o protocolo `'.$lote->id.'`. Peça com `POST /v1/consultas/'.$lote->id.'/leitura`.',
            ], $request);
        }

        return $this->resposta($leitura, $lote, $request, false);
    }

    /**
     * Confere dono, fonte e escopo do protocolo.
     *
     * @return JsonResponse|array{0: Account, 1: ConsultaLote, 2: ?ConsultaResultado, 3: array<string, mixed>}
     */
    private function protocolo(Request $request, string $protocolo): JsonResponse|array
    {
        /** @var Account $conta */
        $conta = Auth::guard('sanctum')->user();

        $lote = ConsultaLote::where('id', (int) $protocolo)
            ->where('user_id', (int) $conta->owner_user_id)
            ->first();

        // Protocolo de outra conta responde igual a inexistente (mesma regra do documento).
        if ($lote === null) {
            return RespostaApi::erroTransporte(404, 'Protocolo não encontrado.', [
                "Nenhuma consulta sua com o protocolo `{$protocolo}`.",
            ], $request);
        }

        [$slug, $chaveFonte] = $this->fonteDoLote($lote);

        if ($slug === null || ! in_array($chaveFonte, LeituraMatriculaService::FONTES, true)) {
            return RespostaApi::erroTransporte(422, 'Leitura disponível somente para matrícula.', [
                'A leitura por IA vale para protocolos de `visualizacao-matricula` e `certidao-inteiro-teor`.',
            ], $request);
        }

        if (! $this->escopos->permite($conta->currentAccessToken(), $slug)) {
            return RespostaApi::erroTransporte(403, 'Escopo insuficiente.', [
                "Este token não tem o escopo `{$this->escopos->paraSlug($slug)}`, que é o da consulta deste protocolo.",
            ], $request);
        }

        $resultado = ConsultaResultado::where('consulta_lote_id', $lote->id)->first();
        $bloco = (array) data_get($resultado?->resultado_dados, $chaveFonte, []);

        return [$conta, $lote, $resultado, $bloco];
    }

    /** Envelope da leitura. Só o `POST` que debitou agora declara cobrança. */
    private function resposta(MatriculaLeitura $leitura, ConsultaLote $lote, Request $request, bool $cobrou): JsonResponse
    {
        $consultarEm = '/'.config('api.versao', 'v1').'/consultas/'.$lote->id.'/leitura';
        $faturado = $cobrou && $leitura->estornado_em === null;
        $preco = $faturado ? (float) $leitura->valor_cobrado : 0.0;

        if ($leitura->semLeitura()) {
            // `ilegivel`: o documento não se lê com segurança (611, indeterminado). `falhou`: falha
            // nossa (615, tente de novo). Nos dois o valor já voltou ao saldo.
            $ilegivel = $leitura->status === MatriculaLeitura::STATUS_ILEGIVEL;

            return RespostaApi::resultado6xx(
                $ilegivel ? 611 : 615,
                $ilegivel ? 'Documento não lido com segurança.' : 'Leitura não concluída.',
                [$ilegivel
                    ? LeituraMatriculaService::MENSAGEM_ESTORNO.($leitura->motivo ? ' Motivo: '.$leitura->motivo : '')
                    : 'A leitura não pôde ser feita agora. O valor voltou ao saldo; peça de novo em alguns minutos com `POST '.$consultarEm.'`.'],
                $request,
            );
        }

        $dado = [
            'protocolo' => (string) $lote->id,
            'leitura_id' => (string) $leitura->id,
            'estado' => (string) $leitura->status,
            'consultar_em' => $consultarEm,
        ];

        if ($leitura->emAndamento()) {
            $dado['intervalo_consulta_segundos'] = (int) config('api.leitura_matricula.intervalo_consulta_segundos', 15);

            return RespostaApi::json(202, RespostaApi::envelope(
                code: 202,
                codeMessage: 'Leitura em andamento.',
                data: [$dado],
                billable: $faturado,
                price: $preco,
                request: $request,
            ), $request);
        }

        $dado += [
            'concluida_em' => $leitura->updated_at?->toIso8601String(),
            'leitura' => $leitura->leitura,
            'alertas' => $leitura->alertas ?? [],
            'campos_recusados' => (int) $leitura->recusados,
            'aviso' => 'Leitura automatizada por IA do documento arquivado. Não substitui a certidão nem a conferência profissional.',
        ];

        return RespostaApi::json(200, RespostaApi::envelope(
            code: 200,
            codeMessage: 'Leitura concluída.',
            data: [$dado],
            billable: $faturado,
            price: $preco,
            request: $request,
        ), $request);
    }

    /**
     * Slug e chave da fonte do lote, pela spec CANÔNICA da chave (ver `canonicas()`).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function fonteDoLote(ConsultaLote $lote): array
    {
        $fontes = (array) ($lote->fontes_selecionadas ?? []);

        foreach ($this->catalogo->canonicas() as $chave => $spec) {
            if (in_array($chave, $fontes, true)) {
                return [$spec->slug(), $chave];
            }
        }

        return [null, null];
    }
}
