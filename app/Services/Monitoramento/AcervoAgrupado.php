<?php

namespace App\Services\Monitoramento;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\OabMonitorada;
use App\Models\Participante;
use App\Models\ProcessoMovimentacao;
use App\Services\Consultas\ExpansaoPaginasService;
use App\Support\Monitoramento\RecenciaMovimentacao;
use App\Support\Monitoramento\TextoProcessual;
use App\Support\Monitoramento\TipoMovimentacao;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\TitularesOab;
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
        // Sem cliente cai no grupo da OAB que o trouxe (`oab:3`) ou, fora da carteira de OAB, num
        // grupo único ("Sem cliente vinculado") — diferente da contagem de partes do painel, onde
        // cada avulso é uma parte própria.
        $chaveSql = self::chaveParteSql('coalesce('.self::chaveOabSql().", '')");
        // Data da movimentação que a linha do processo mostra (`RecenciaMovimentacao`). O corte
        // vem do PHP, no dia de SP, e entra interpolado pelo mesmo motivo do tier abaixo: é data
        // calculada aqui (Y-m-d), nunca valor de request.
        $ultimaSql = RecenciaMovimentacao::sqlUltimaData();
        $corteRecente = RecenciaMovimentacao::cortes()['recente'];

        // `toBase()` derruba os eager loads do Eloquent e mantém os WHERE: isto é agregação, não
        // hidratação de modelo, e um `with()` aqui carregaria relação de linha que não existe.
        // 🔴 Nunca `getQuery()`: ele devolve a query SEM os scopes globais, e o de arquivado
        // (`Processo::booted`) caía — o grupo contava processo excluído/arquivado que a lista do
        // próprio grupo já não mostrava (2026-10-20: "5 processos" num cliente com os 5 excluídos).
        //
        // O tier de ruído entra interpolado, e não como binding: a subquery mora dentro de um
        // `sum()` que também vai para o GROUP BY, e binding posicional repetido em SELECT + GROUP BY
        // troca de ordem na montagem do SQL. A constante é de código, nunca de request.
        $agregado = (clone $base)->toBase()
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
            // Carteira em tabela (2026-10-25): quando o cliente mexeu, quantos processos mexeram
            // em 30 dias e em que tribunais ele está.
            ->selectRaw("max({$ultimaSql}) as ultima_data")
            ->selectRaw("sum(case when {$ultimaSql} >= '{$corteRecente}' then 1 else 0 end) as recentes")
            ->selectRaw('string_agg(distinct tribunal, \',\') as tribunais')
            ->groupByRaw($chaveSql);

        // Contar grupos não exige calcular suas movimentações/alterações. Reusar o SELECT
        // completo fazia o PostgreSQL repetir todas as subconsultas apenas para a paginação.
        $contagem = (clone $base)->toBase()->reorder()
            ->selectRaw("{$chaveSql} as grupo_chave")
            ->groupByRaw($chaveSql);
        $total = DB::query()->fromSub($contagem, 'g')->count();
        $totalPaginas = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $totalPaginas));

        // Quem mexeu por último primeiro; sem cliente (e as carteiras de OAB) no fim, porque é
        // conserto, não cliente. A ordem mora fora do agregado para usar os apelidos.
        $linhas = DB::query()->fromSub($agregado, 'g')
            ->orderByRaw("case when grupo_chave = '' or grupo_chave like 'oab:%' then 1 else 0 end")
            ->orderByRaw('ultima_data desc nulls last')
            ->orderByDesc('nao_vistas')
            ->orderByDesc('total')
            ->orderBy('grupo_chave')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $grupos = $this->comUltimaMovimentacao($this->comNomes($linhas, $userId), $base, $chaveSql);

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
     * Grupo de conserto da carteira da OAB: `oab:{id}` do processo, ou null fora dela.
     *
     * Processo achado em duas OABs da mesma conta vai para a de MENOR id — um grupo só, senão a
     * contagem somaria o mesmo processo duas vezes. A listagem do grupo usa esta MESMA expressão
     * (`ProcessosController::grupo`), para o grupo abrir exatamente o que contou.
     *
     * Só vale para processo SEM cliente/participante: quem já tem pasta continua na pasta, e o
     * grupo da OAB é apenas o que falta classificar.
     */
    public static function chaveOabSql(): string
    {
        return "(select 'oab:' || min(op.oab_monitorada_id)::text from oab_processos op"
            .' join oabs_monitoradas om on om.id = op.oab_monitorada_id and om.user_id = processos.user_id'
            .' where op.processo_id = processos.id)';
    }

    /**
     * Resolve nome e documento de cada grupo em 2 queries — uma por tipo de parte.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @return list<array<string, mixed>>
     */
    private function comNomes(\Illuminate\Support\Collection $linhas, int $userId): array
    {
        $ids = ['participante' => [], 'cliente' => [], 'oab' => []];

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

        $oabs = $ids['oab'] === [] ? collect() : OabMonitorada::query()
            ->where('user_id', $userId)->whereIn('id', $ids['oab'])
            ->get(['id', 'uf', 'numero', 'complemento'])->keyBy('id');

        $grupos = [];

        foreach ($linhas as $linha) {
            [$tipo, $id] = $this->partirChave((string) $linha->grupo_chave);
            $parte = match ($tipo) {
                'participante' => $participantes->get($id),
                'cliente' => $clientes->get($id),
                default => null,
            };
            $nome = match (true) {
                $parte instanceof Cliente => $parte->nomeExibicao(),
                // Mesmo rótulo da tela de OAB, para o usuário reconhecer a carteira de onde veio.
                $tipo === 'oab' => ($oab = $oabs->get($id)) ? 'OAB '.TitularesOab::rotuloOab($oab) : '',
                default => trim((string) ($parte?->razao_social ?? '')),
            };

            $grupos[] = [
                'tipo' => $tipo,
                'id' => $id,
                'chave' => $tipo === null ? '' : "{$tipo}:{$id}",
                // A chave como o SQL a produziu (inclusive '' de sem vínculo): é ela que casa
                // com a consulta da última movimentação.
                'chave_sql' => (string) $linha->grupo_chave,
                // Grupo de conserto: não é parte, não se monitora como parte, abre pela sentinela
                // `grupo=` e oferece vincular em lote.
                'sem_cliente' => $tipo === null || $tipo === 'oab',
                // Vínculo apontando para cadastro que não existe mais cai em "Sem cliente vinculado"
                // em vez de sumir: o processo continua no acervo e precisa aparecer em algum lugar.
                // Mesma frase do card do processo; a sentinela da URL segue `sem-vinculo`.
                'nome' => $nome !== '' ? $nome : 'Sem cliente vinculado',
                'documento' => $parte->documento ?? null,
                'total' => (int) $linha->total,
                'monitorados' => (int) $linha->monitorados,
                'nao_vistas' => (int) $linha->nao_vistas,
                'alteracoes_novas' => (int) $linha->alteracoes_novas,
                'travados' => (int) $linha->travados,
                'verificado_em' => $linha->verificado_em,
                'recentes' => (int) ($linha->recentes ?? 0),
                'ultima_data' => $linha->ultima_data ?? null,
                'tribunais' => collect(explode(',', (string) ($linha->tribunais ?? '')))
                    ->filter()->map(fn ($t) => TribunalCnj::sigla($t))->unique()->sort()->values()->all(),
                'ultima' => null,
                'expansao' => null,
            ];
        }

        return $grupos;
    }

    /**
     * A movimentação mais recente de cada grupo da página, com o processo dela: é o "o que mexeu
     * por último" da carteira. Uma query para achar o processo de cada grupo (DISTINCT ON) e uma
     * para as movimentações desses processos — nunca uma por grupo.
     *
     * @param  list<array<string, mixed>>  $grupos
     * @param  Builder<\App\Models\Processo>  $base
     * @return list<array<string, mixed>>
     */
    private function comUltimaMovimentacao(array $grupos, Builder $base, string $chaveSql): array
    {
        $chaves = array_values(array_unique(array_map(fn ($g) => $g['chave_sql'] ?? $g['chave'], $grupos)));
        if ($chaves === []) {
            return $grupos;
        }

        $porProcesso = (clone $base)->toBase()->reorder()
            ->selectRaw("{$chaveSql} as grupo_chave")
            ->selectRaw('processos.id as processo_id')
            ->selectRaw(RecenciaMovimentacao::sqlUltimaData().' as ultima_data');

        $maisRecentes = DB::query()->fromSub($porProcesso, 'p')
            ->select(DB::raw('distinct on (grupo_chave) grupo_chave, processo_id'))
            ->whereIn('grupo_chave', $chaves)
            ->whereNotNull('ultima_data')
            ->orderBy('grupo_chave')
            ->orderByDesc('ultima_data')
            ->orderByDesc('processo_id')
            ->pluck('processo_id', 'grupo_chave');

        if ($maisRecentes->isEmpty()) {
            return $grupos;
        }

        $processos = \App\Models\Processo::query()->whereIn('id', $maisRecentes->values())
            ->get(['id', 'classe', 'tribunal', 'grau'])->keyBy('id');
        // Mesma regra da linha do processo: a mais recente fora do ruído, senão a mais recente.
        $movimentos = ProcessoMovimentacao::query()->whereIn('processo_id', $maisRecentes->values())
            ->orderByDesc('data')->orderByDesc('id')->get()->groupBy('processo_id')
            ->map(fn ($m) => $m->firstWhere('tier', '!=', ProcessoMovimentacao::TIER_RUIDO) ?? $m->first());

        foreach ($grupos as $i => $g) {
            $id = $maisRecentes->get($g['chave_sql'] ?? $g['chave']);
            $mov = $id ? $movimentos->get($id) : null;
            $processo = $id ? $processos->get($id) : null;
            if ($mov === null || $processo === null) {
                continue;
            }

            $grupos[$i]['ultima'] = [
                'data' => $mov->data,
                'texto' => (string) $mov->texto,
                'tipo' => TipoMovimentacao::de($mov->texto),
                'classe' => TextoProcessual::classe($processo->classe),
                'tribunal' => $processo->tribunal ? TribunalCnj::sigla($processo->tribunal) : '',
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
            if (isset($porTipo[$g['tipo']])) {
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
            // Grupo sem cliente não é alvo de consulta: não há página de origem a oferecer.
            if (! isset($porTipo[$g['tipo']])) {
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
                // Montagem da oferta é UMA só, no serviço — a tela da busca mostra a mesma conta.
                if (($oferta = $this->expansao->oferta($resultado, (string) $chave)) !== null) {
                    return $oferta;
                }
            }
        }

        return null;
    }

    /** @return array{0: ?string, 1: ?int} */
    private function partirChave(string $chave): array
    {
        return preg_match('/^(participante|cliente|oab):(\d+)$/', $chave, $m) === 1
            ? [$m[1], (int) $m[2]]
            : [null, null];
    }
}
