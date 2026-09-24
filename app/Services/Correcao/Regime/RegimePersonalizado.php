<?php

namespace App\Services\Correcao\Regime;

use App\Services\Correcao\CatalogoIndices;
use App\Services\Correcao\CorrecaoMonetaria;
use App\Services\Correcao\IndiceIndisponivelException;
use App\Services\Correcao\JurosMora;
use Carbon\CarbonInterface;

class RegimePersonalizado implements RegimeCalculo
{
    /** @param  Fase[]  $fases  A 1ª fase tem início null (aberta no começo). */
    public function __construct(
        private CorrecaoMonetaria $correcao,
        private array $fases,
    ) {}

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
            'defasado' => false, 'corrigido_ate' => null, 'erro' => null,
        ];

        if ($de === null || $ate->lessThanOrEqualTo($de)) {
            return $vazio;
        }

        $jurosInicio = ($deJuros && $deJuros->greaterThan($de)) ? $deJuros : $de;

        // Cortes do intervalo [de, ate] nas transições de fase + deJuros.
        $cortes = [$de->copy()];
        foreach ($fases as $f) {
            if ($f->inicio !== null && $f->inicio->greaterThan($de) && $f->inicio->lessThan($ate)) {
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

        for ($k = 0; $k < count($cortes) - 1; $k++) {
            $segDe = $cortes[$k];
            $segAte = $cortes[$k + 1];
            if ($segAte->lessThanOrEqualTo($segDe)) {
                continue;
            }
            $fase = $this->faseAtiva($fases, $segDe);

            if ($fase->indice !== null && $fase->indice !== 'nenhum') {
                try {
                    $r = $this->correcao->corrigir(
                        $corrigido,
                        $segDe->copy()->startOfMonth(),
                        $segAte->copy()->startOfMonth(),
                        $fase->indice,
                    );
                    $corrigido = $r['valor_corrigido_cents'];
                    $defasado = $r['defasado'];
                    $corrigidoAte = $r['corrigido_ate'];
                } catch (IndiceIndisponivelException $e) {
                    $erro = 'Não foi possível corrigir agora — exibindo valores nominais.';
                }
            }

            // Só acumula juros a partir de $jurosInicio.
            if ($rendeJuros && ! $segDe->lessThan($jurosInicio)) {
                if ($fase->jurosIndice !== null) {
                    // Juros indexados (ex.: poupança): fator acumulado da série no
                    // segmento, sobre o valor corrigido, sem capitalizar sobre
                    // juros anteriores (juros simples).
                    try {
                        $rj = $this->correcao->corrigir(
                            $corrigido,
                            $segDe->copy()->startOfMonth(),
                            $segAte->copy()->startOfMonth(),
                            $fase->jurosIndice,
                        );
                        $jurosTotal += (int) round($corrigido * ($rj['fator'] - 1));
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

        return [
            'correcao_cents' => $corrigido - $valorCents,
            'juros_cents' => $jurosTotal,
            'indice_label' => $label,
            'defasado' => $defasado,
            'corrigido_ate' => $corrigidoAte,
            'erro' => $erro,
        ];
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
                $base .= ' + '.CatalogoIndices::rotulo($f->jurosIndice);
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
