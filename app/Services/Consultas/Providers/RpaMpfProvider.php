<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Mpf\CertidaoMpfDocumento;
use App\Services\Rpa\RpaClient;
use App\Support\Documento;
use Illuminate\Support\Facades\Log;

/**
 * Certidão Negativa do MPF pelo robô próprio — caminho direto da `certidao_mpf`, que a revenda
 * cobrava a R$ 0,25 médio (26 chamadas de 31/08 a 24/09/2026). A certidão é gratuita na origem.
 *
 * Medido em 2026-09-28 (`docs/plataforma/rpa/mpf-certidao.md`): a API pública do MPF emite por HTTP,
 * mas exige um token do Cloudflare Turnstile que só um Chrome honesto ganha (clique no checkbox,
 * ~1 s, sem desafio de imagem). O robô emite, baixa o PDF para o volume e devolve o texto; o
 * veredito sai daqui, por {@see CertidaoMpfDocumento}. ~8,5 s de ponta a ponta, PF e PJ.
 */
class RpaMpfProvider implements ConsultaProvider
{
    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'rpa_mpf';
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = Documento::normalizar((string) ($params['documento'] ?? '')) ?? '';

        if (! in_array(strlen($documento), [11, 14], true)) {
            return $this->falha('fatal', 'Pedido ao MPF sem CPF ou CNPJ válido.');
        }

        $r = $this->rpa()->mpfCertidao($documento);

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
            Log::warning('mpf: certidão não entregue', ['codigo' => $codigo, 'mensagem' => $r['mensagem'] ?? null]);

            return $this->falha(
                in_array($codigo, RpaClient::CODIGOS_HUMANOS, true) ? 'fatal' : 'retry',
                (string) ($r['mensagem'] ?? 'O robô do MPF não concluiu.'),
            );
        }

        // A origem FALOU: recusou o documento (DV errado ou fora da Receita). `fatal` sem cobrar e
        // sem voto no breaker — documento ruim de um cliente não tira a fonte da venda para todos.
        if (($r['documento_recusado'] ?? false) === true) {
            $recado = trim((string) ($r['mensagem'] ?? ''));

            return $this->falha(
                'fatal',
                'O MPF não emitiu a certidão'.($recado !== '' ? ": \"{$recado}\"" : '').'. O documento sequer '
                    .'chegou a ser pesquisado — isso não diz nada sobre existirem procedimentos. Nada foi cobrado.',
                origemRespondeu: true,
            );
        }

        $doc = CertidaoMpfDocumento::deTexto((string) ($r['texto'] ?? ''));

        return new RespostaProvider('sucesso', 200, ['data' => [[
            'veredito' => $doc->veredito(),
            'selo' => $doc->selo() ?? (isset($r['selo']) ? strtoupper((string) $r['selo']) : null),
            'emissao_data' => $doc->emissao(),
            'validade_dias' => $doc->validadeDias(),
            'procedimentos' => $doc->procedimentos(),
            'documento_certidao' => $doc->documento(),
            'documento_consultado' => $documento,
            'nome_origem' => $doc->nome(),
            // Relativo a `storage/app`; o job adota via `CertidaoMpfDiretaFonte::arquivoDoRpa()`.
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
