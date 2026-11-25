<?php

namespace App\Support\Trilha;

use Illuminate\Support\Collection;

/**
 * As fontes de um pedido grande separadas pelo desfecho — o miolo da trilha admin.
 *
 * A busca processual nacional tem ~103 fontes. Numa lista só, em ordem alfabética, as duas que
 * falharam (e que custaram R$ 8,96 dos R$ 10,67 do lote 1170) ficavam no meio de 55 "nada consta".
 * Falha vem primeiro e aberta; dentro do grupo, a que custou mais vem primeiro.
 *
 * Pedido pequeno (até `LIMITE`) segue numa tabela só: grupo de uma linha é cerimônia.
 */
final class GruposDeFontes
{
    /** Até quantas linhas o pedido cabe numa tabela sem grupos. */
    public const LIMITE = 8;

    private const GRUPOS = [
        'falhou' => ['Falhou', ['fatal', 'retry']],
        'atencao' => ['Precisa de atenção', null],
        'sucesso' => ['Com resultado', ['sucesso']],
        'nada_consta' => ['Nada consta', ['nao_encontrado']],
        'nao_aplicavel' => ['Não se aplica', ['nao_aplicavel']],
    ];

    /**
     * Vazio = a tabela única dá conta. `status` é o representante do grupo, para o selo.
     *
     * @param  Collection<int, object>  $linhas
     * @return list<object{chave: string, titulo: string, status: ?string, linhas: Collection<int, object>, custo: float, aberto: bool}>
     */
    public static function de(Collection $linhas): array
    {
        if ($linhas->count() <= self::LIMITE) {
            return [];
        }

        $porGrupo = $linhas->groupBy(fn (object $l) => self::grupoDe($l->status));
        $grupos = [];
        foreach (self::GRUPOS as $chave => [$titulo, $statuses]) {
            $do = $porGrupo->get($chave);
            if ($do === null) {
                continue;
            }
            $grupos[] = (object) [
                'chave' => $chave,
                'titulo' => $titulo,
                'status' => $statuses[0] ?? $do->first()->status,
                'linhas' => $do->sortBy([
                    fn ($a, $b) => ((float) $b->custo) <=> ((float) $a->custo),
                    fn ($a, $b) => strcmp((string) $a->fonte_nome, (string) $b->fonte_nome),
                ])->values(),
                'custo' => round((float) $do->sum(fn ($l) => (float) $l->custo), 2),
                'aberto' => in_array($chave, ['falhou', 'atencao'], true),
            ];
        }

        if (count($grupos) < 2) {
            return [];
        }
        // Nada errado: abre o primeiro, senão abrir o pedido mostraria só títulos fechados.
        if (! array_filter($grupos, fn ($g) => $g->aberto)) {
            $grupos[0]->aberto = true;
        }

        return $grupos;
    }

    /**
     * Onde o dinheiro foi: as fontes mais caras do pedido e o resto somado. `null` quando nenhuma
     * linha tem custo atribuível ou quando o pedido é pequeno.
     *
     * @param  Collection<int, object>  $linhas
     * @return object{itens: list<object{nome: string, status: ?string, custo: float, pct: int, chamadas: ?int}>, outras: int, outras_custo: float}|null
     */
    public static function ondeCustou(Collection $linhas, int $quantas = 3): ?object
    {
        $pagas = $linhas->filter(fn ($l) => (float) ($l->custo ?? 0) > 0)->sortByDesc(fn ($l) => (float) $l->custo)->values();
        $total = (float) $pagas->sum(fn ($l) => (float) $l->custo);
        if ($linhas->count() <= self::LIMITE || $total <= 0) {
            return null;
        }

        // Fonte abaixo de 1% vai para "outras": listar R$ 0,04 (0%) é ruído ao lado de R$ 8,96.
        $quantas = max(1, $pagas->take($quantas)->filter(fn ($l) => (float) $l->custo / $total >= 0.01)->count());

        return (object) [
            'itens' => $pagas->take($quantas)->map(fn ($l) => (object) [
                'nome' => $l->fonte_nome,
                'status' => $l->status,
                'custo' => (float) $l->custo,
                'pct' => (int) round((float) $l->custo / $total * 100),
                'chamadas' => $l->custo_chamadas ?? null,
            ])->values()->all(),
            'outras' => max(0, $pagas->count() - $quantas),
            'outras_custo' => round((float) $pagas->slice($quantas)->sum(fn ($l) => (float) $l->custo), 2),
        ];
    }

    private static function grupoDe(?string $status): string
    {
        foreach (self::GRUPOS as $chave => [, $statuses]) {
            if ($statuses !== null && in_array($status, $statuses, true)) {
                return $chave;
            }
        }

        return 'atencao';
    }
}
