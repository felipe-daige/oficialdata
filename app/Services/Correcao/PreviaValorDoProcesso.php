<?php

namespace App\Services\Correcao;

use App\Models\Processo;
use App\Services\Correcao\Regime\RegimeFactory;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Quanto o valor da causa vale hoje, partindo da distribuição.
 *
 * Existe para ligar dois produtos que não se conheciam: o acervo de processos traz `valor_acao` e
 * `distribuicao_em` em 201/201 do corpus, e a calculadora de atualização judicial sabe corrigir.
 * Sem isto o advogado lê "R$ 71.661,45 — distribuído em 12/08/2025" e sai do produto para fazer a
 * conta em outro lugar.
 *
 * **Só correção monetária, sem juros, multa ou honorários.** O que a fonte entrega é o valor da
 * causa NA DISTRIBUIÇÃO — não é o débito do processo, não há título, não há mora reconhecida.
 * Somar juros aqui seria inventar um número que a fonte não sustenta e que o usuário leria como
 * cálculo. A conta completa é a calculadora, com os parâmetros do caso na mão do advogado.
 *
 * Spec: docs/verticais/advocacia/feats/calculo-judicial-no-processo.md
 */
final class PreviaValorDoProcesso
{
    /** Índice da prévia. IPCA por ser o de uso mais amplo e o default da calculadora. */
    public const INDICE = 'ipca';

    public function __construct(
        private RegimeFactory $regimes,
        private MotorAtualizacaoJudicial $motor,
    ) {}

    /**
     * @return array<string,mixed>|null null quando não há base para a conta (sem valor da causa ou
     *                                  sem data de distribuição) ou quando a série está indisponível
     */
    public function calcular(Processo $processo, ?CarbonInterface $ate = null): ?array
    {
        $baseCents = $this->baseCents($processo);
        $dataBase = $processo->distribuicao_em;

        if ($baseCents <= 0 || $dataBase === null) {
            return null;
        }

        $ate ??= Carbon::now();

        // Processo distribuído hoje/ontem não tem correção nenhuma para mostrar — o card viraria
        // "vale exatamente o mesmo", que é ruído.
        if ($dataBase->greaterThanOrEqualTo($ate)) {
            return null;
        }

        try {
            $memoria = $this->motor->calcular(
                // Fase única sem juros: `personalizado` é o único regime que aceita taxa zero; os
                // demais embutem a mora da própria tese.
                $this->regimes->criar('personalizado', [
                    'indice' => self::INDICE,
                    'juros_taxa_mensal' => 0.0,
                    'juros_composto' => false,
                ]),
                [$this->lancamento($processo, $baseCents, $dataBase)],
                $ate,
                $this->semAcrescimos(),
            );
        } catch (\Throwable $e) {
            // Série fora do ar não pode derrubar a tela do processo: o card some e o resto fica.
            report($e);

            return null;
        }

        if (($memoria['erro'] ?? null) !== null) {
            return null;
        }

        $total = (int) ($memoria['total_geral_cents'] ?? 0);

        return [
            'base_cents' => $baseCents,
            'data_base' => $dataBase,
            'total_cents' => $total,
            'correcao_cents' => $total - $baseCents,
            'indice_label' => $memoria['linhas'][0]['indice_label'] ?? CatalogoIndices::rotulo(self::INDICE),
            // Mês real alcançado pela série quando ela está atrasada; a tela precisa dizer até
            // quando a conta vale, senão promete atualidade que o índice não tem.
            'corrigido_ate' => $memoria['corrigido_ate'] ?? null,
            'defasado' => (bool) ($memoria['defasado'] ?? false),
        ];
    }

    /** Valor da causa em centavos. `valor_acao` é `decimal:2` e chega como string. */
    private function baseCents(Processo $processo): int
    {
        return (int) round(((float) $processo->valor_acao) * 100);
    }

    /** @return array<string,mixed> */
    private function lancamento(Processo $processo, int $baseCents, CarbonInterface $dataBase): array
    {
        return [
            'tipo' => 'debito',
            'descricao' => 'Valor da causa',
            'valor_cents' => $baseCents,
            'data' => $dataBase->toDateString(),
        ];
    }

    /** @return array<string,mixed> */
    private function semAcrescimos(): array
    {
        return [
            'multa_pct' => 0.0,
            'multa_sobre_juros' => false,
            'honorarios_sobre_multa' => false,
            'tipo_sucumbenciais' => 'percentual',
            'pct_sucumbenciais' => 0.0,
            'sucumbenciais_fixo_cents' => 0,
            'tipo_contratados' => 'percentual',
            'pct_contratados' => 0.0,
            'contratados_fixo_cents' => 0,
        ];
    }
}
