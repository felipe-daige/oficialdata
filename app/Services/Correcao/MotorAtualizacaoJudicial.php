<?php

namespace App\Services\Correcao;

use App\Services\Correcao\Regime\RegimeCalculo;
use App\Services\Correcao\Regime\RegimePersonalizado;
use App\Services\Correcao\Regime\RegimeTaxaLegal;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class MotorAtualizacaoJudicial
{
    /** Vigência da Taxa Legal (Lei 14.905/2024). */
    private const VIGENCIA_TAXA_LEGAL = '2024-08-30';

    /**
     * @param  array<int,array{tipo:string,descricao?:string,valor_cents:int|string,data:?string,data_inicio_juros?:?string}>  $lancamentos
     * @param  array<string,mixed>  $opcoes
     * @return array<string,mixed>
     */
    public function calcular(RegimeCalculo $regime, array $lancamentos, ?CarbonInterface $ate, array $opcoes): array
    {
        $linhas = [];
        $debitosCorrigido = 0;
        $creditosCorrigido = 0;
        $jurosDebitos = 0;
        $jurosCreditos = 0;
        $custasCorrigido = 0;
        $jurosCustas = 0;
        $defasado = false;
        $corrigidoAte = null;
        $erro = null;
        $avisos = [];

        foreach ($lancamentos as $l) {
            $tipo = $l['tipo'];
            $valor = (int) $l['valor_cents'];
            $de = ! empty($l['data']) ? Carbon::parse($l['data']) : null;
            $deJuros = ! empty($l['data_inicio_juros']) ? Carbon::parse($l['data_inicio_juros']) : null;
            // `rende_juros` explícito (assistente: escolha do usuário por verba) vence o padrão do tipo:
            // débito/crédito rendem, custas não.
            $rendeJuros = array_key_exists('rende_juros', $l)
                ? (bool) $l['rende_juros']
                : in_array($tipo, ['debito', 'credito'], true);

            if ($ate !== null && $de !== null) {
                $r = $regime->aplicar($valor, $de, ! empty($l['data_fim']) ? Carbon::parse($l['data_fim']) : $ate, $rendeJuros, $deJuros);
            } else {
                $r = ['correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => '',
                    'defasado' => false, 'corrigido_ate' => null, 'erro' => null];
            }

            $corrigido = $valor + $r['correcao_cents'];
            $juros = $r['juros_cents'];
            $defasado = $defasado || $r['defasado'];
            $corrigidoAte = $r['corrigido_ate'] ?? $corrigidoAte;
            if ($r['erro'] !== null) {
                $erro = $r['erro'];
            }
            // Só o Personalizado conta juros ANTES da data-base (Súm. 362 + Súm. 54). Os demais regimes
            // começam os juros na data de correção — dizer isso, em vez de descartar o trecho calado.
            if ($rendeJuros && $de !== null && $deJuros !== null && $deJuros->lessThan($de)
                && ! $regime instanceof RegimePersonalizado) {
                $aviso = 'Juros de '.$deJuros->format('d/m/Y').' a '.$de->format('d/m/Y')
                    .' não entraram: neste regime os juros começam na data de correção. Para contá-los, use o assistente ou o regime Personalizado.';
                $avisos[$aviso] = $aviso;
            }
            // Chave = texto: o mesmo aviso em N linhas aparece uma vez nas Ressalvas.
            foreach ($r['avisos'] ?? [] as $aviso) {
                $avisos[$aviso] = $aviso;
            }
            if ($de !== null && $regime instanceof RegimeTaxaLegal && $de->lessThan(Carbon::parse(self::VIGENCIA_TAXA_LEGAL))) {
                $avisos['taxa_legal'] = 'A Taxa Legal (Lei 14.905) só vale a partir de 30/08/2024; para o período anterior considere o Tema 810.';
            }

            $linhas[] = [
                'descricao' => $l['descricao'] ?? '',
                'tipo' => $tipo,
                'data' => $de?->toDateString(),
                'data_inicio_juros' => $deJuros?->toDateString(),
                'vencimento' => $l['data_fim'] ?? null,
                'valor_original_cents' => $valor,
                'indice_label' => $r['indice_label'],
                'correcao_cents' => $r['correcao_cents'],
                'valor_corrigido_cents' => $corrigido,
                'juros_cents' => $juros,
                'subtotal_cents' => $corrigido + $juros,
                // Data em que os juros DE FATO começam — o campo digitado sozinho deixava "—" em
                // linha com juros cobrados. Null quando a linha não teve juros.
                'juros_desde' => $juros !== 0 && $de !== null
                    ? ($r['juros_desde'] ?? ($deJuros && $deJuros->greaterThan($de) ? $deJuros : $de)->toDateString())
                    : null,
                // Rastreio da correção (índice e mês de cada ponta + fator), por trecho.
                'trechos' => $r['trechos'] ?? [],
            ];

            match ($tipo) {
                'credito' => [$creditosCorrigido += $corrigido, $jurosCreditos += $juros],
                'custas', 'despesas' => [$custasCorrigido += $corrigido + $juros, $jurosCustas += $juros],
                default => [$debitosCorrigido += $corrigido, $jurosDebitos += $juros],
            };
        }

        $totalDebitos = $debitosCorrigido + $jurosDebitos;
        $totalCreditos = $creditosCorrigido + $jurosCreditos;
        $principal = $totalDebitos - $totalCreditos;
        $principalSemJuros = $debitosCorrigido - $creditosCorrigido;

        // Custas reembolsáveis na base do art. 523 (STJ, REsp 1.757.033: "débito acrescido de custas").
        // Só o assistente liga; no avançado fica fora, para não mudar cálculo já salvo. Nunca entra
        // na base da sucumbência, que é sobre a condenação.
        $custasNaBase = ($opcoes['custas_na_base_523'] ?? false) ? $custasCorrigido : 0;

        // Multa
        $multaPct = (float) ($opcoes['multa_pct'] ?? 0);
        $baseMulta = (($opcoes['multa_sobre_juros'] ?? true) ? $principal : $principalSemJuros) + $custasNaBase;
        $multa = (int) round(max(0, $baseMulta) * $multaPct / 100);

        // Honorários (separados, nunca somados). Base nunca negativa (pagamento
        // maior que o débito não gera honorário negativo) — espelha a multa acima.
        $baseHon = max(0, $principal) + (($opcoes['honorarios_sobre_multa'] ?? false) ? $multa : 0);
        $honorario = fn (string $tipoKey, string $pctKey, string $fixoKey): int => ($opcoes[$tipoKey] ?? 'percentual') === 'fixo'
                ? (int) ($opcoes[$fixoKey] ?? 0)
                : (int) round($baseHon * (float) ($opcoes[$pctKey] ?? 0) / 100);
        $sucumbenciais = $honorario('tipo_sucumbenciais', 'pct_sucumbenciais', 'sucumbenciais_fixo_cents');
        $contratados = $honorario('tipo_contratados', 'pct_contratados', 'contratados_fixo_cents');

        // Honorários do cumprimento de sentença (art. 523 §1º CPC). Base = principal, SEM a multa
        // e SEM a sucumbência (decisões i e ii, docs/produtos/calculos/assistente.md) — por isso
        // não usa $baseHon, que soma a multa quando `honorarios_sobre_multa`.
        $cumprimento = (int) round(max(0, $principal + $custasNaBase) * (float) ($opcoes['pct_cumprimento'] ?? 0) / 100);

        return [
            'linhas' => $linhas,
            'total_debitos_cents' => $totalDebitos,
            'total_creditos_cents' => $totalCreditos,
            'total_custas_cents' => $custasCorrigido,
            // Parte de total_custas_cents que é juros (0 quando nenhuma custa rende juros).
            'juros_custas_cents' => $jurosCustas,
            'juros_total_cents' => $jurosDebitos - $jurosCreditos,
            'multa_cents' => $multa,
            'principal_atualizado_cents' => $principal,
            'sucumbenciais_cents' => $sucumbenciais,
            'contratados_cents' => $contratados,
            'cumprimento_cents' => $cumprimento,
            'total_geral_cents' => $principal + $multa + $custasCorrigido,
            // O que o réu deve: total_geral + honorários que ELE paga. Contratados ficam fora —
            // são despesa do cliente com o próprio advogado. total_geral_cents segue sem
            // honorários (PDF e goldens dependem disso).
            'total_devido_cents' => $principal + $multa + $custasCorrigido + $sucumbenciais + $cumprimento,
            'regime_label' => $regime->rotulo(),
            'base_legal' => $regime->baseLegal(),
            'defasado' => $defasado,
            'corrigido_ate' => $corrigidoAte,
            'avisos' => array_values($avisos),
            'erro' => $erro,
        ];
    }
}
