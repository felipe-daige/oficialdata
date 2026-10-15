<?php

namespace App\Services\Consultas\Providers;

use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Log;

/**
 * CRF FGTS pelo robô próprio na CAIXA — R$ 0 de provedor, no lugar da InfoSimples `caixa/regularidade`.
 *
 * 🔴 **Devolve o envelope no FORMATO DA INFOSIMPLES**, e não um shape novo — o mesmo desenho do
 * `RpaCndtProvider`. A fonte continua sendo a `CrfFgtsFonte`, com a MESMA chave `crf_fgts`, e é por
 * isso que score, alertas, relatório e Minha Empresa seguem lendo o resultado sem saber por onde ele
 * saiu. E as regras de veredito que aquela classe já tem valem para os dois caminhos sem cópia:
 *
 *  - `REGULAR` + certificado → `200` com `data[0]` (situação, número, validade, `arquivo_rpa`);
 *  - `NAO_VERIFICADA` → `620` com a frase da CAIXA, que `CrfFgtsFonte::normalizar()` reconhece e
 *    transforma em SEM_REGISTRO cobrado (não há empregador inscrito; desde 2026-10-15 a resposta
 *    basta, sem estorno);
 *  - `IRREGULAR` → `620` com a frase, que `blocoSituacaoEmpregador()` transforma em INDETERMINADO
 *    com a situação lida — cobrado, porque a CAIXA respondeu sobre o alvo (mesma regra do lote 450).
 *
 * 🔴 **`REGULAR` sem número de certificado é FALHA, não regular.** A regra da casa é "sem certidão
 * emitida não há veredito" (`CndFederal::analisar`); a tela dizer REGULAR sem o robô ter chegado ao
 * número é defeito de navegação, e entregar verde ali seria afirmar o que não se provou.
 *
 * ⚠️ `billable` é sempre `false`: robô nosso não é faturado por ninguém. Quando a CAIXA respondeu
 * sobre o alvo, quem diz isso ao breaker é `origemRespondeu` — senão CNPJ sem empregador contaria
 * como queda da origem (a lição da CNDT em 2026-09-14, memory
 * `feedback_breaker_billable_nao_cobre_robo_proprio`).
 *
 * Contrato e medições: docs/provedores/caixa/crf-fgts.md
 */
class RpaCrfFgtsProvider implements ConsultaProvider
{
    /** Falhas em que repetir não adianta: exigem gente (proxy/config do nó) ou a entrada está errada. */
    private const FATAIS = ['CREDENCIAL_AUSENTE', 'CREDENCIAL_INCOMPATIVEL', 'CREDENCIAL_RECUSADA', 'RPA_NAO_CONFIGURADO'];

    public function __construct(private ?RpaClient $rpa = null) {}

    public function nome(): string
    {
        return 'rpa_crf_fgts';
    }

    /**
     * @param  array{cnpj?:string, cpf?:string}  $params  os MESMOS params da InfoSimples
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $documento = preg_replace('/\D/', '', (string) ($params['cnpj'] ?? $params['cpf'] ?? '')) ?? '';

        if (strlen($documento) !== 14 && strlen($documento) !== 11) {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'documento'],
                'O CRF FGTS precisa do CNPJ ou CPF do empregador.', billable: false, price: 0.0);
        }

        $r = $this->rpa()->crfFgtsConsultar($documento);

        if (($r['estado'] ?? '') !== 'SUCESSO') {
            return $this->falha($r);
        }

        $frase = trim((string) ($r['frase'] ?? ''));

        return match ($r['situacao'] ?? null) {
            'REGULAR' => $this->regular($r, $frase),
            'NAO_VERIFICADA', 'IRREGULAR' => new RespostaProvider(
                'erro_participante',
                // O MESMO `620` do envelope, como a revenda devolve: é o código que a trilha do
                // admin e o ledger exibem. Com `200` o lote #951 saía "falha permanente · 200".
                620,
                // `620` + `errors[]` com a frase CRUA da CAIXA: é a assinatura que a `CrfFgtsFonte`
                // já lê para decidir entre Sem registro (sem empregador) e situação da PGFN.
                ['code' => 620, 'errors' => [$frase !== '' ? $frase : (string) ($r['texto'] ?? '')]],
                $frase !== '' ? $frase : null,
                billable: false,
                price: 0.0,
                origemRespondeu: true,
            ),
            default => $this->falha([
                'codigo' => 'FORMA_INESPERADA',
                'mensagem' => 'O robô do CRF devolveu uma situação desconhecida.',
            ]),
        };
    }

    private function regular(array $r, string $frase): RespostaProvider
    {
        $certificado = is_array($r['certificado'] ?? null) ? $r['certificado'] : [];
        $numero = trim((string) ($certificado['numero'] ?? ''));

        if ($numero === '') {
            return $this->falha([
                'codigo' => 'FORMA_INESPERADA',
                'mensagem' => 'A CAIXA disse REGULAR, mas o certificado não foi lido. Nada foi cobrado.',
            ]);
        }

        return new RespostaProvider('sucesso', 200, ['data' => [array_filter([
            // Vocabulário da InfoSimples, para `CrfFgtsFonte::mapearSucesso()` ler sem ramo novo.
            'situacao' => 'Regular',
            'numero_certificado' => $numero,
            // O CRF não imprime data de emissão: a validade começa no dia em que ele foi gerado.
            'emissao_data' => $certificado['validade_inicio'] ?? null,
            'validade_data' => $certificado['validade_fim'] ?? null,
            'conseguiu_emitir_certidao_negativa' => true,
            'mensagem' => $frase !== '' ? $frase : null,
            'razao_social' => $r['razao_social'] ?? null,
            'inscricao' => $r['inscricao'] ?? null,
            'consulta_datahora' => $certificado['obtido_em'] ?? null,
            // Caminho RELATIVO a `storage/app`; o job adota via `CrfFgtsFonte::arquivoDoRpa()`.
            'arquivo_rpa' => $r['arquivo'] ?? null,
        ], fn ($v) => $v !== null && $v !== '')]], null, billable: false, price: 0.0, origemRespondeu: true);
    }

    private function falha(array $r): RespostaProvider
    {
        $codigo = (string) ($r['codigo'] ?? 'DESCONHECIDO');
        $mensagem = (string) ($r['mensagem'] ?? 'O robô do CRF FGTS não concluiu.');

        Log::warning('crf-fgts: robô não entregou', ['codigo' => $codigo, 'mensagem' => $mensagem]);

        return new RespostaProvider(
            in_array($codigo, self::FATAIS, true) ? 'fatal' : 'retry',
            0,
            ['_codigo' => $codigo, '_motivo' => $mensagem],
            $mensagem,
            billable: false,
            price: 0.0,
        );
    }

    private function rpa(): RpaClient
    {
        return $this->rpa ??= app(RpaClient::class);
    }
}
