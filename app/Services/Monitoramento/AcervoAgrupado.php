<?php

namespace App\Services\Monitoramento;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\ProcessoMovimentacao;
use App\Services\Consultas\ExpansaoPaginasService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O acervo de processos visto por PARTE, e não por processo.
 *
 * O acervo de um escritório é uma lista plana de centenas de números CNJ, e número de processo não
 * é como advogado pensa o próprio trabalho — ele pensa "o que está acontecendo com o cliente X".
 * Aqui a unidade vira a parte: uma linha por cliente, com o que ele precisa para decidir (quantos
 * processos, quantos já monitorados, quantas movimentações não vistas), e os processos só aparecem
 * quando ele abre aquele cliente.
 *
 * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
 */
class AcervoAgrupado
{
    /**
     * Quantos resultados de consulta olhar por parte ao procurar páginas pendentes.
     *
     * A relação de processos de um alvo é reconsultada com o tempo, e só a consulta MAIS RECENTE
     * descreve o estado atual da paginação — as antigas foram completadas ou ficaram obsoletas.
     * O teto existe porque a busca é por vitrine, não por auditoria: sem ele, um alvo consultado
     * 200 vezes arrastaria 200 linhas de jsonb para decidir a cor de uma caixinha.
     */
    private const RESULTADOS_POR_PARTE = 3;

    public function __construct(private ExpansaoPaginasService $expansao) {}

    /**
     * Uma página de GRUPOS (não de processos), já com nome, documento e contadores da parte.
     *
     * A paginação é sobre a parte porque é ela que virou a linha: paginar processos e agrupar
     * depois cortaria um cliente ao meio entre a página 1 e a 2, e o total do grupo mentiria.
     *
     * @param  Builder<\App\Models\Processo>  $base  listagem já filtrada (busca, situação, dono)
     * @return array{grupos: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginar(Builder $base, int $userId, int $page = 1, int $perPage = 25): array
    {
        // Sem vínculo cai num grupo único ("Sem vínculo"), diferente da contagem de partes do
        // painel — lá cada avulso é uma parte própria.
        $chaveSql = self::chaveParteSql();

        // `getQuery()` derruba os eager loads do Eloquent e mantém os WHERE: isto é agregação, não
        // hidratação de modelo, e um `with()` aqui carregaria relação de linha que não existe.
        //
        // O tier de ruído entra interpolado, e não como binding: a subquery mora dentro de um
        // `sum()` que também vai para o GROUP BY, e binding posicional repetido em SELECT + GROUP BY
        // troca de ordem na montagem do SQL. A constante é de código, nunca de request.
        $agregado = (clone $base)->getQuery()
            ->reorder()
            ->selectRaw("{$chaveSql} as grupo_chave")
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when monitorado then 1 else 0 end) as monitorados')
            // Novidade é o que o usuário ainda NÃO LEU (`visto_em`), não o que o robô ainda não
            // avisou (`notificada_em`): o notificador marca na varredura das 6h, então o contador
            // deste grupo já estava zerado quando o digest das 18h trazia o usuário para cá — que
            // é justamente esta tela, a do link "Ver os processos" do e-mail.
            ->selectRaw(
                'coalesce(sum((select count(*) from processo_movimentacoes m'
                .' where m.processo_id = processos.id'
                .' and not m.historica'
                .' and (processos.visto_em is null or m.detectada_em > processos.visto_em)'
                ." and m.tier <> '".ProcessoMovimentacao::TIER_RUIDO."')), 0) as nao_vistas",
            )
            // Alteração cadastral conta à parte: mudança de vara ou de parte frequentemente não
            // tem movimentação correspondente, e sem esta soma o grupo do cliente ficava mudo
            // sobre a única novidade que ele teve no dia.
            ->selectRaw(
                'coalesce(sum((select count(*) from processo_alteracoes a'
                .' where a.processo_id = processos.id'
                .' and (processos.visto_em is null or a.detectada_em > processos.visto_em)'
                .')), 0) as alteracoes_novas',
            )
            // Processos do grupo que movimentaram SEM assinatura — o tamanho da oferta naquele
            // cliente. Conta PROCESSOS (não movimentações): o badge convida a assinar, e assinatura
            // é por processo. "12 movimentações" faria o usuário esperar 12 cobranças.
            ->selectRaw(
                'coalesce(sum(case when not monitorado and exists ('
                .'select 1 from processo_movimentacoes m'
                .' where m.processo_id = processos.id'
                .' and not m.historica'
                ." and m.tier <> '".ProcessoMovimentacao::TIER_RUIDO."'"
                .' and m.detectada_em > processos.primeira_vez_em + interval \''
                .ProcessoMovimentacao::TOLERANCIA_DESCOBERTA_MINUTOS.' minutes\''
                // Segunda borda da trava: o que chegou dentro de uma assinatura já foi pago e
                // exibido, e não volta a travar quando ela é desligada. Gêmeo SQL de
                // `ProcessoMovimentacao::scopeForaDaCobertura()` — aqui é string crua porque o
                // agrupamento por parte não passa pelo scope.
                .' and (processos.monitorado_ate is null or m.detectada_em > processos.monitorado_ate)'
                .') then 1 else 0 end), 0) as travados',
            )
            ->selectRaw('max(ultima_verificacao_em) as verificado_em')
            ->groupByRaw($chaveSql)
            // Mesma ordem de utilidade da lista plana: quem tem novidade primeiro, depois quem já
            // é pago, e só então o resto. Ordem alfabética seria catálogo, não fila de trabalho.
            ->orderByDesc('nao_vistas')
            ->orderByDesc('alteracoes_novas')
            ->orderByDesc('monitorados')
            ->orderByDesc('total');

        $total = DB::query()->fromSub((clone $agregado), 'g')->count();
        $totalPaginas = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPaginas));

        $linhas = $agregado
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $grupos = $this->comNomes($linhas, $userId);

        return [
            'grupos' => $this->comExpansao($grupos, $userId),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPaginas,
        ];
    }

    /**
     * Identidade SQL de uma PARTE: `participante:12`, `cliente:5`, ou o que o chamador decidir
     * para o processo sem vínculo.
     *
     * O participante vence o cliente porque é o que a listagem já exibe como parte do processo, e
     * porque é a chave que o recorte `?alvo=` usa — divergir aqui faria o link do grupo devolver
     * um conjunto diferente do que o próprio grupo contou.
     *
     * O prefixo textual não é enfeite: `participantes` e `clientes` têm sequências independentes,
     * então `participante_id = 5` e `cliente_id = 5` convivem no mesmo acervo. Um `coalesce` cru
     * dos dois inteiros colapsaria duas partes distintas na mesma chave, e quem contasse
     * `distinct` sobre ele subcontaria — foi exatamente o defeito que fez esta função virar fonte
     * única (antes o painel tinha um `coalesce` próprio e divergia do acervo).
     *
     * Método público e estático porque a contagem do painel (`ProcessosController`) precisa da
     * MESMA definição de parte que o agrupamento — duas cópias já divergiram uma vez.
     *
     * @param  string  $semVinculo  expressão SQL para o processo sem parte. O agrupamento usa `''`
     *                              (todos num grupo "Sem vínculo"); a contagem de partes usa a
     *                              identidade do próprio processo, para 30 avulsos não virarem um
     *                              cliente só. Vem SEMPRE de código — nunca de request.
     */
    public static function chaveParteSql(string $semVinculo = "''"): string
    {
        return "case
            when participante_id is not null then 'participante:' || participante_id::text
            when cliente_id is not null then 'cliente:' || cliente_id::text
            else {$semVinculo} end";
    }

    /**
     * Resolve nome e documento de cada grupo em 2 queries — uma por tipo de parte.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @return list<array<string, mixed>>
     */
    private function comNomes(\Illuminate\Support\Collection $linhas, int $userId): array
    {
        $ids = ['participante' => [], 'cliente' => []];

        foreach ($linhas as $linha) {
            [$tipo, $id] = $this->partirChave((string) $linha->grupo_chave);
            if ($tipo !== null) {
                $ids[$tipo][] = $id;
            }
        }

        // Escopo do dono nas DUAS pontas: o processo já é do usuário, mas ler o cadastro sem
        // filtrar deixaria um vínculo órfão (parte apagada e id reaproveitado) exibir nome alheio.
        $participantes = $ids['participante'] === [] ? collect() : Participante::query()
            ->where('user_id', $userId)->whereIn('id', $ids['participante'])
            ->get(['id', 'razao_social', 'documento'])->keyBy('id');

        $clientes = $ids['cliente'] === [] ? collect() : Cliente::query()
            ->where('user_id', $userId)->whereIn('id', $ids['cliente'])
            ->get(['id', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia', 'documento'])
            ->keyBy('id');

        $grupos = [];

        foreach ($linhas as $linha) {
            [$tipo, $id] = $this->partirChave((string) $linha->grupo_chave);
            $parte = $tipo === 'participante' ? $participantes->get($id) : ($tipo === 'cliente' ? $clientes->get($id) : null);
            $nome = $parte instanceof Cliente
                ? $parte->nomeExibicao()
                : trim((string) ($parte?->razao_social ?? ''));

            $grupos[] = [
                'tipo' => $tipo,
                'id' => $id,
                'chave' => $tipo === null ? '' : "{$tipo}:{$id}",
                // Vínculo apontando para cadastro que não existe mais cai em "Sem vínculo" em vez
                // de sumir: o processo continua no acervo e precisa aparecer em algum lugar.
                'nome' => $nome !== '' ? $nome : 'Sem vínculo',
                'documento' => $parte->documento ?? null,
                'total' => (int) $linha->total,
                'monitorados' => (int) $linha->monitorados,
                'nao_vistas' => (int) $linha->nao_vistas,
                'alteracoes_novas' => (int) $linha->alteracoes_novas,
                'travados' => (int) $linha->travados,
                'verificado_em' => $linha->verificado_em,
                'expansao' => null,
            ];
        }

        return $grupos;
    }

    /**
     * Anexa a oferta de páginas restantes a cada grupo, quando a origem avisou que a relação
     * continua.
     *
     * Lê o resultado JÁ PERSISTIDO — a pergunta "veio tudo?" não pode custar dinheiro, que é a
     * mesma razão de `ProcessosController::loteTemMaisPaginas` não reconsultar. O preço mostrado é
     * vitrine; quem decide o valor cobrado é `ExpansaoPaginasService` no aceite.
     *
     * @param  list<array<string, mixed>>  $grupos
     * @return list<array<string, mixed>>
     */
    private function comExpansao(array $grupos, int $userId): array
    {
        $porTipo = ['participante' => [], 'cliente' => []];

        foreach ($grupos as $g) {
            if ($g['tipo'] !== null) {
                $porTipo[$g['tipo']][] = $g['id'];
            }
        }

        // Uma query por tipo de parte, não uma por grupo: 25 clientes na tela não podem virar 25
        // idas ao banco só para decidir se aparece uma caixinha âmbar.
        $resultados = collect();

        foreach ($porTipo as $tipo => $ids) {
            if ($ids === []) {
                continue;
            }

            $resultados = $resultados->merge(
                ConsultaResultado::query()
                    ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
                    ->whereIn($tipo.'_id', $ids)
                    ->orderByDesc('id')
                    ->get()
                    ->groupBy(fn ($r) => $tipo.':'.$r->{$tipo.'_id'})
                    ->map(fn ($rs) => $rs->take(self::RESULTADOS_POR_PARTE)),
            );
        }

        foreach ($grupos as $i => $g) {
            if ($g['chave'] === '') {
                continue;
            }

            $grupos[$i]['expansao'] = $this->ofertaDaParte($resultados->get($g['chave']));
        }

        return $grupos;
    }

    /**
     * Primeira fonte paginada com página faltando, entre os resultados recentes daquela parte.
     *
     * @param  \Illuminate\Support\Collection<int, ConsultaResultado>|null  $resultados
     * @return array<string, mixed>|null
     */
    private function ofertaDaParte(?\Illuminate\Support\Collection $resultados): ?array
    {
        foreach ($resultados ?? [] as $resultado) {
            $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];

            foreach (array_keys($dados) as $chave) {
                // `orcamento` é o oráculo: devolve null quando a fonte não pagina, quando a relação
                // já está completa ou quando expansões anteriores fecharam as lacunas.
                $orcamento = $this->expansao->orcamento($resultado, (string) $chave);

                if ($orcamento === null) {
                    continue;
                }

                // Expansão viva não pode virar segundo débito pelo mesmo trabalho.
                if ($this->expansao->emAndamento($resultado, (string) $chave)) {
                    return ['em_andamento' => true];
                }

                return [
                    'em_andamento' => false,
                    'fonte' => (string) $chave,
                    'fonte_nome' => \App\Support\NomeFonte::de($chave),
                    // Sugestão inicial do seletor = tudo o que cabe numa execução; o usuário reduz.
                    'paginas' => count($orcamento['paginas']),
                    'disponiveis' => $orcamento['paginas_disponiveis'],
                    'max_por_vez' => $orcamento['max_por_vez'],
                    'total_paginas' => $orcamento['total_paginas'],
                    'preco_pagina' => $orcamento['preco_pagina'],
                    'preco_label' => 'R$ '.number_format($orcamento['preco'], 2, ',', '.'),
                    'url' => route('app.consulta.paginas.expandir', [
                        'resultado' => $resultado->getKey(),
                        'fonte' => $chave,
                    ]),
                ];
            }
        }

        return null;
    }

    /** @return array{0: ?string, 1: ?int} */
    private function partirChave(string $chave): array
    {
        return preg_match('/^(participante|cliente):(\d+)$/', $chave, $m) === 1
            ? [$m[1], (int) $m[2]]
            : [null, null];
    }
}
