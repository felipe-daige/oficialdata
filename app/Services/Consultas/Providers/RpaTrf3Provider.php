<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Trf3\CertidaoTrf3Documento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Certidão judicial do TRF3 (Justiça Federal de SP e MS) pelo robô próprio — caminho direto da
 * `certidao_trf3`, cuja revenda (InfoSimples `tribunal/trf3/certidao-distr`) está PAUSADA na origem
 * deles e nunca chegou a vender. A certidão é gratuita no tribunal.
 *
 * Medido em 2026-09-28 (`docs/plataforma/rpa/trf3-trf6-certidao.md`): Chrome honesto passa o Akamai
 * e o Turnstile, o tribunal devolve a certidão em HTML e o robô a imprime em PDF. 13–18 s de ponta a
 * ponta, PF e PJ, negativa e positiva (a positiva lista os processos). O nome não é pedido: o
 * tribunal resolve pelo documento.
 */
class RpaTrf3Provider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'rpa_trf3';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';

        if (! in_array(strlen($documento), [11, 14], true)) {
            return $this->falha('fatal', 'Pedido ao TRF3 sem CPF ou CNPJ válido.');
        }

        $r = $this->rpa()->trf3Certidao($documento, (string) ($params['tipo'] ?? 'CIVEL'));

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
            Log::warning('trf3: certidão não entregue', ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

            return $this->falha(
                in_array($codigo, RpaClient::CODIGOS_HUMANOS, true) ? 'fatal' : 'retry',
                (string) ($r['mensagem'] ?? 'O robô do TRF3 não concluiu.'),
            );
        }

        // A origem FALOU e não emitiu: documento recusado, ou a certidão que o TRF3 não gera pela
        // internet (visto com a CAIXA: "Ocorreu um evento inesperado", com e sem nome). `fatal`, nada
        // cobrado e sem voto no breaker — é desfecho daquele alvo, não queda da fonte.
        if (($r['emitida'] ?? false) !== true) {
            $recado = trim((string) ($r['mensagem'] ?? ''));

            return $this->falha(
                'fatal',
                ($r['documento_recusado'] ?? false) === true
                    ? 'O TRF3 recusou o documento'.($recado !== '' ? " (\"{$recado}\")" : '').'. Ele sequer chegou a ser '
                        .'pesquisado — isso não diz nada sobre existirem processos. Nada foi cobrado.'
                    : 'O TRF3 não emite esta certidão pela internet para este documento (a origem respondeu '
                        .'"Ocorreu um evento inesperado"). Acontece com partes de volume processual muito grande. '
                        .'Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        $doc = CertidaoTrf3Documento::deTexto((string) ($r['texto'] ?? ''));

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'veredito' => $doc->veredito(),
            'certidao_codigo' => $doc->numero(),
            'codigo_seguranca' => $doc->codigoSeguranca(),
            'emissao_data' => $doc->emissao(),
            'abrangencia' => $doc->abrangencia(),
            'processos' => $doc->processos(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'nome_origem' => $doc->nome(),
            // Relativo a `storage/app`; o job adota via `CertidaoTrf3DiretaFonte::arquivoDoRpa()`.
            'arquivo_rpa' => $r['arquivo'] ?? null,
        ]]], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(string $status, string $mensagem, ?bool $origemRespondeu = null): RespostaProvider
    {
        return new RespostaProvider(
            $status,
            0,
            ['errors' => [$mensagem], 'data' => []],
            $mensagem,
            billable: false,
            price: 0.0,
            origemRespondeu: $origemRespondeu,
        );
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
