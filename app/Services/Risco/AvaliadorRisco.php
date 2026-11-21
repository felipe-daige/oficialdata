<?php

namespace App\Services\Risco;

use Carbon\Carbon;

/**
 * Sinais → Score de Risco por eixo e global.
 *
 * O pior sinal domina — nunca média: a média diluía 113 protestos entre vinte certidões limpas
 * (lote 997). Fonte não consultada não entra como limpa: eixo sem sinal avaliado é
 * `nao_consultado`, e o selo verde só sai com cobertura mínima. Regras:
 * docs/produtos/score-risco/score-risco-eixos.md.
 */
class AvaliadorRisco
{
    /** Eixos cobertos (sem o cadastral) para o selo verde "Baixo Risco". */
    public const EIXOS_PARA_SELO = 2;

    public const DIAS_DESATUALIZADO = 90;

    private const RANK_CLASSIFICACAO = ['baixo' => 1, 'medio' => 2, 'alto' => 3, 'critico' => 4];

    /**
     * @param  list<Sinal>  $sinais
     * @return array{eixos: array<string, array>, score_total: ?int, classificacao: string, cobertura: array, a_favor: list<string>}
     */
    public function avaliar(array $sinais, bool $ehCpf): array
    {
        $porEixo = array_fill_keys(Eixo::TODOS, []);
        $aFavor = [];
        foreach ($sinais as $sinal) {
            if ($sinal->gravidade === Gravidade::A_FAVOR) {
                $aFavor[] = $sinal->motivo;

                continue;
            }
            if (isset($porEixo[$sinal->eixo])) {
                $porEixo[$sinal->eixo][] = $sinal;
            }
        }

        $eixos = [];
        foreach ($porEixo as $eixo => $lista) {
            $eixos[$eixo] = $this->eixo($eixo, $lista, $ehCpf);
        }

        $avaliados = array_filter($eixos, fn (array $e) => $e['score'] !== null);
        $cobertos = array_keys(array_filter(
            $eixos,
            fn (array $e, string $k) => $k !== Eixo::CADASTRAL && $e['coberto'],
            ARRAY_FILTER_USE_BOTH,
        ));

        $pior = null;
        foreach ($avaliados as $e) {
            if ($pior === null || self::RANK_CLASSIFICACAO[$e['classificacao']] > self::RANK_CLASSIFICACAO[$pior]) {
                $pior = $e['classificacao'];
            }
        }

        $classificacao = match (true) {
            $pior === null => 'nao_avaliado',
            $pior !== 'baixo' => $pior,
            count($cobertos) >= self::EIXOS_PARA_SELO => 'baixo',
            default => 'inconclusivo',
        };

        return [
            'eixos' => $eixos,
            'score_total' => $avaliados === [] ? null : max(array_column($avaliados, 'score')),
            'classificacao' => $classificacao,
            'cobertura' => [
                'eixos_cobertos' => $cobertos,
                'eixos_nao_consultados' => array_keys(array_filter($eixos, fn (array $e) => $e['score'] === null)),
                'falta' => $classificacao === 'inconclusivo' ? $this->falta($eixos, count($cobertos)) : '',
            ],
            'a_favor' => $aFavor,
        ];
    }

    /** @param list<Sinal> $sinais */
    private function eixo(string $eixo, array $sinais, bool $ehCpf): array
    {
        $avaliados = array_values(array_filter($sinais, fn (Sinal $s) => Gravidade::avaliada($s->gravidade)));
        $adversos = array_values(array_filter($avaliados, fn (Sinal $s) => Gravidade::adversa($s->gravidade)));
        usort($adversos, fn (Sinal $a, Sinal $b) => Gravidade::rank($b->gravidade) <=> Gravidade::rank($a->gravidade));

        $score = null;
        $classificacao = 'nao_consultado';
        if ($avaliados !== []) {
            $pior = $adversos[0]->gravidade ?? Gravidade::LIMPO;
            $extra = min(Gravidade::TETO_ADVERSO_EXTRA, max(0, count($adversos) - 1) * Gravidade::PONTOS_POR_ADVERSO_EXTRA);
            $score = $pior === Gravidade::LIMPO ? 0 : min(100, Gravidade::PONTOS[$pior] + $extra);
            $classificacao = Gravidade::CLASSIFICACAO[$pior];
        }

        $datas = array_filter(array_map(fn (Sinal $s) => $s->data, $avaliados));
        $maisAntiga = $datas === [] ? null : min($datas);

        return [
            'classificacao' => $classificacao,
            'score' => $score,
            'coberto' => $this->coberto($eixo, $avaliados, $ehCpf),
            'motivos' => array_map(fn (Sinal $s) => $s->motivo, $adversos),
            'fontes_avaliadas' => count($avaliados),
            'fontes_sem_resposta' => count(array_filter($sinais, fn (Sinal $s) => $s->gravidade === Gravidade::SEM_RESPOSTA)),
            'data_mais_antiga' => $maisAntiga,
            'desatualizado' => $maisAntiga !== null
                && Carbon::parse($maisAntiga)->lt(now()->subDays(self::DIAS_DESATUALIZADO)->startOfDay()),
        ];
    }

    /** @param list<Sinal> $avaliados */
    private function coberto(string $eixo, array $avaliados, bool $ehCpf): bool
    {
        if ($avaliados === []) {
            return false;
        }
        if ($eixo !== Eixo::FISCAL) {
            return true;
        }

        $fontes = array_map(fn (Sinal $s) => $s->fonte, $avaliados);
        $temFederal = (bool) array_filter($fontes, fn (string $f) => str_starts_with($f, 'cnd_federal'));

        return $temFederal && ($ehCpf || count($avaliados) >= 2);
    }

    private function falta(array $eixos, int $cobertos): string
    {
        $candidatos = [];
        foreach ([Eixo::FISCAL, Eixo::JUDICIAL, Eixo::CREDITO, Eixo::INTEGRIDADE] as $eixo) {
            if (! $eixos[$eixo]['coberto']) {
                $candidatos[] = Eixo::label($eixo);
            }
        }
        $n = max(1, self::EIXOS_PARA_SELO - $cobertos);

        return 'Para concluir, consulte '.($n === 1 ? 'mais um eixo' : "pelo menos {$n} eixos").' entre: '.implode(', ', $candidatos).'.';
    }
}
