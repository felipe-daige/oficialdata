<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use App\Services\Correcao\JurosMora;
use App\Services\Correcao\TaxaLegalMensal;
use Carbon\CarbonInterface;

class RegimePersonalizado implements RegimeCalculo
{
    /** @param  Fase[]  $fases  A 1ª fase tem início null (aberta no começo). */
    public function __construct(
        private CorrecaoMonetaria $correcao,
        private array $fases,
        private ?TaxaLegalMensal $taxaLegal = null,
    ) {
        // Opcional + app(): os testes constroem o regime à mão com dois argumentos, e o container
        // não autowira parâmetro opcional (mesma armadilha do SidraClient no RepositorioIndices).
        $this->taxaLegal ??= app(TaxaLegalMensal::class);
    }

    public function aplicar(
        int $valorCents,
        ?CarbonInterface $de,
        CarbonInterface $ate,
        bool $rendeJuros,
        ?CarbonInterface $deJuros = null,
    ): array {
        $fases = $this->fasesOrdenadas();
        $label = $this->montarLabel($fases);

        $vazio = [
            'correcao_cents' => 0, 'juros_cents' => 0, 'indice_label' => $label,
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null, 'trechos' => [], 'avisos' => [],
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        // Juros podem começar ANTES da correção: dano moral corrige desde o arbitramento (Súm. 362)
        // e rende juros desde o evento ou a citação (Súm. 54, art. 405 CC). O trecho anterior à
        // data-base rende juros sobre o valor NOMINAL e não corrige. Até 2026-09-24 esse trecho
        // sumia calado — ver docs/produtos/calculos/assistente.md.
        $inicio = ($rendeJuros && $deJuros && $deJuros->lessThan($de)) ? $deJuros : $de;
        $jurosInicio = ($deJuros && $deJuros->greaterThan($de)) ? $deJuros : $inicio;

        // Cortes do intervalo [inicio, ate] na data-base, nas transições de fase e em deJuros.
        $cortes = [$inicio->copy(), $de->copy()];
        foreach ($fases as $f) {
            if ($f->inicio !== null && $f->inicio->greaterThan($inicio) && $f->inicio->lessThan($ate)) {
                $cortes[] = $f->inicio->copy();
            }
        }
        if ($jurosInicio->greaterThan($de) && $jurosInicio->lessThan($ate)) {
            $cortes[] = $jurosInicio->copy();
        }
        $cortes[] = $ate->copy();

        // Ordena e remove duplicatas por timestamp.
        usort($cortes, fn ($a, $b) => $a->timestamp <=> $b->timestamp);
        $unicos = [];
        $prev = null;
        foreach ($cortes as $c) {
            if ($c->timestamp !== $prev) {
                $unicos[] = $c;
                $prev = $c->timestamp;
            }
        }
        $cortes = $unicos;

        $corrigido = $valorCents;
        $jurosTotal = 0;
        $defasado = false;
        $corrigidoAte = null;
        $erro = null;
        $trechos = [];
        $avisos = [];
        // Trecho anterior à data-base em fase SEM juros próprios (ex.: SELIC da EC 113, que só
        // existe como correção): não há regra para render nada ali. Vira aviso, nunca zero calado.
        $lacunaDe = null;
        $lacunaAte = null;

        for ($k = 0; $k < count($cortes) - 1; $k++) {
            $segDe = $cortes[$k];
            $segAte = $cortes[$k + 1];
            if ($segAte->lessThanOrEqualTo($segDe)) {
                continue;
            }
            $fase = $this->faseAtiva($fases, $segDe);
            // Fronteiras em MÊS: cada segmento vai do mês anterior ao seu início até o mês anterior
            // ao corte seguinte — o mês do corte já é da fase nova (dez/2021 é SELIC) —, e o último
            // vai até o mês da data-alvo. Sem sobreposição, e o 1º mês da data-base entra.
            $mesDe = CorrecaoMonetaria::mesBase($segDe);
            $mesAte = $k === count($cortes) - 2 ? $segAte->copy()->startOfMonth() : CorrecaoMonetaria::mesBase($segAte);

            // Antes da data-base não há correção: o valor só existe a partir dela.
            if (! $segDe->lessThan($de) && $fase->indice !== null && $fase->indice !== 'nenhum') {
                try {
                    $r = $this->correcao->corrigir(
                        $corrigido,
                        $mesDe,
                        $mesAte,
                        $fase->indice,
                    );
                    $corrigido = $r['valor_corrigido_cents'];
                    $trechos = $this->anexarTrecho($trechos, $r['trecho'] ?? null);
                    if (($r['aviso'] ?? null) !== null) {
                        $avisos[$r['aviso']] = $r['aviso'];
                    }
                    $defasado = $r['defasado'];
                    $corrigidoAte = $r['corrigido_ate'];
                } catch (IndiceIndisponivelException $e) {
                    $erro = 'Não foi possível corrigir agora — exibindo valores nominais.';
                }
            }

            if ($rendeJuros && $segDe->lessThan($de) && ! $segDe->lessThan($jurosInicio)
                && $fase->jurosIndice === null && $fase->taxaMensal <= 0) {
                $lacunaDe ??= $segDe;
                $lacunaAte = $segAte;
            }

            // Só acumula juros a partir de $jurosInicio.
            if ($rendeJuros && ! $segDe->lessThan($jurosInicio)) {
                if ($fase->jurosIndice === 'taxa_legal') {
                    // Taxa Legal é TAXA mensal publicada, não número-índice: soma simples pro rata
                    // die (art. 406 §1º CC), nunca fator acumulado.
                    try {
                        [$pct, $semTaxa] = $this->taxaLegal->somaPct($segDe, $segAte);
                        $jurosTotal += (int) round($corrigido * $pct / 100);
                        if (($aviso = TaxaLegalMensal::aviso($semTaxa)) !== null) {
                            $avisos[$aviso] = $aviso;
                        }
                    } catch (IndiceIndisponivelException $e) {
                        $erro = 'Não foi possível corrigir agora — exibindo valores nominais.';
                    }
                } elseif ($fase->jurosIndice !== null) {
                    // Juros indexados (ex.: poupança): fator acumulado da série no
                    // segmento, sobre o valor corrigido, sem capitalizar sobre
                    // juros anteriores (juros simples).
                    try {
                        $serie = $fase->jurosIndice === 'poupanca_juros' ? 'poupanca' : $fase->jurosIndice;
                        $rj = $this->correcao->corrigir($corrigido, $mesDe, $mesAte, $serie);
                        $fator = $rj['fator'];
                        if ($fase->jurosIndice === 'poupanca_juros') {
                            // Só a parte de JUROS da poupança (0,5% a.m. ou 70% da SELIC): o
                            // rendimento da série 196 já inclui a TR — somá-la de novo nos juros
                            // contava a TR duas vezes quando ela também corrige a fase.
                            $rt = $this->correcao->corrigir($corrigido, $mesDe, $mesAte, 'tr');
                            $fator = $rt['fator'] > 0 ? $fator / $rt['fator'] : $fator;
                            if (($rt['aviso'] ?? null) !== null) {
                                $avisos[$rt['aviso']] = $rt['aviso'];
                            }
                        }
                        $jurosTotal += (int) round($corrigido * ($fator - 1));
                        if (($rj['aviso'] ?? null) !== null) {
                            $avisos[$rj['aviso']] = $rj['aviso'];
                        }
                    } catch (IndiceIndisponivelException $e) {
                        $erro = 'Não foi possível corrigir agora — exibindo valores nominais.';
                    }
                } elseif ($fase->taxaMensal > 0) {
                    $dias = (int) $segDe->diffInDays($segAte);
                    $jurosTotal += $fase->composto
                        ? JurosMora::calcularComposto($corrigido, $fase->taxaMensal, $dias)
                        : JurosMora::calcular($corrigido, $fase->taxaMensal, $dias);
                }
            }
        }

        if ($lacunaDe !== null) {
            $aviso = 'Juros de '.$lacunaDe->format('d/m/Y').' a '.$lacunaAte->format('d/m/Y')
                .' não entraram: nesse período a regra é a SELIC, que só incide a partir da data de correção. Confira com a sentença.';
            $avisos[$aviso] = $aviso;
        }

        return [
            'correcao_cents' => $corrigido - $valorCents,
            'juros_cents' => $jurosTotal,
            'indice_label' => $label,
            'defasado' => $defasado,
            'corrigido_ate' => $corrigidoAte,
            'erro' => $erro,
            'trechos' => $trechos,
            'avisos' => array_values($avisos),
            // Data em que os juros DE FATO começam — pode ser anterior à data-base. O motor usa
            // esta quando o regime a informa (os demais regimes ainda cortam na data-base).
            'juros_desde' => $jurosTotal !== 0 ? $jurosInicio->toDateString() : null,
        ];
    }

    /**
     * Segmento contíguo do MESMO índice estende o trecho anterior em vez de abrir outro: o corte
     * de `deJuros` parte o intervalo só para os juros, e para quem confere a correção é uma conta
     * só. O fator do trecho estendido sai das pontas (mesma série, mesma base).
     *
     * @param  array<int,array<string,mixed>>  $trechos
     * @return array<int,array<string,mixed>>
     */
    private function anexarTrecho(array $trechos, ?array $novo): array
    {
        if ($novo === null) {
            return $trechos;
        }

        $ultimo = end($trechos);
        if ($ultimo && $ultimo['indice'] === $novo['indice'] && $ultimo['mes_ate'] === $novo['mes_de']) {
            $trechos[array_key_last($trechos)] = [
                ...$ultimo,
                'mes_ate' => $novo['mes_ate'],
                'indice_ate' => $novo['indice_ate'],
                'fator' => $novo['indice_ate'] / $ultimo['indice_de'],
            ];

            return $trechos;
        }

        $trechos[] = $novo;

        return $trechos;
    }

    /** @return Fase[] ordenadas; a 1ª (início null) vem primeiro. */
    private function fasesOrdenadas(): array
    {
        $fases = $this->fases;
        usort($fases, function (Fase $a, Fase $b) {
            if ($a->inicio === null) {
                return -1;
            }
            if ($b->inicio === null) {
                return 1;
            }

            return $a->inicio <=> $b->inicio;
        });

        return $fases;
    }

    /**
     * Fase vigente em $t = a última com início ≤ $t (a 1ª, de início null, é o default).
     *
     * @param  Fase[]  $fases
     */
    private function faseAtiva(array $fases, CarbonInterface $t): Fase
    {
        $ativa = $fases[0];
        foreach ($fases as $f) {
            if ($f->inicio !== null && $f->inicio->lessThanOrEqualTo($t)) {
                $ativa = $f;
            }
        }

        return $ativa;
    }

    /** @param  Fase[]  $fases */
    private function montarLabel(array $fases): string
    {
        $labels = [];
        foreach ($fases as $f) {
            $base = ($f->indice !== null && $f->indice !== 'nenhum') ? CatalogoIndices::rotulo($f->indice) : '—';
            if ($f->jurosIndice !== null) {
                $base .= ' + '.($f->jurosIndice === 'poupanca_juros'
                    ? 'Poupança (BCB), só os juros'
                    : CatalogoIndices::rotulo($f->jurosIndice));
            }
            $labels[] = $base;
        }

        return implode(' · ', array_values(array_unique($labels)));
    }

    public function rotulo(): string
    {
        return 'Personalizado';
    }

    public function baseLegal(): string
    {
        return 'Índice e juros definidos pelo usuário (conforme contrato ou sentença).';
    }
}
