<?php

namespace App\Services\Admin;

use App\Services\Monitoramento\RegistroExecucaoMonitoramento as Execucao;
use App\Support\NomeFonte;
use App\Support\Trilha\AutoriaMonitoramento;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * A metade da trilha admin (`/app/admin/consultas`) que não é lote: as execuções do monitoramento
 * de processo, da vigilância de parte e da varredura de OAB (`monitoramento_execucoes`).
 *
 * Mora fora da `TrilhaConsultasService` porque a unidade é outra — lá é o PEDIDO, com fontes dentro;
 * aqui é UMA verificação automática, sem pedido, sem autor e sem débito próprio no lote.
 *
 * Também lista o monitoramento de CNPJ/CPF (`monitoramento_assinaturas`, aba de certidões): um por
 * alvo, como os de processo. Os disparos dele viram lote e ficam com a `TrilhaConsultasService`.
 */
class TrilhaMonitoramentoService
{
    public const PAGINA = 'pagina_monitoramento';

    /** Situação do alvo AGORA, não na hora da verificação (`monitoramento_situacao`). */
    public const SITUACOES = ['ativo', 'pausado', 'encerrado'];

    /**
     * Se o alvo daquela linha ainda é acompanhado. A linha é história e fica (a verificação
     * aconteceu, e pode ter cobrado); sem isto a trilha seguia dizendo "OAB monitorada" para a OAB
     * que o cliente já tinha removido (20/10/2026).
     *
     * Cada tipo para de um jeito: a OAB é APAGADA, o processo desliga `monitorado` (ou é arquivado
     * ou excluído), a vigilância vira `cancelada`. Alvo que sumiu da tabela também é encerrado.
     * Pausa é o que volta sozinho: processo sem saldo (segue `monitorado`) e vigilância `pausada`.
     * Consulta única de processo (`detalhes.monitorado = false`) nunca foi monitoramento: NULL.
     */
    private const SITUACAO_SQL = "CASE
        WHEN e.tipo = 'oab' THEN CASE WHEN EXISTS (SELECT 1 FROM oabs_monitoradas o WHERE o.id = e.alvo_id)
            THEN 'ativo' ELSE 'encerrado' END
        WHEN e.tipo = 'parte' THEN coalesce((SELECT CASE v.status WHEN 'ativa' THEN 'ativo' WHEN 'pausada' THEN 'pausado'
            ELSE 'encerrado' END FROM vigilancias_parte v WHERE v.id = e.alvo_id), 'encerrado')
        WHEN e.tipo = 'processo' AND e.detalhes->>'monitorado' = 'false' THEN NULL
        WHEN e.tipo = 'processo' THEN coalesce((SELECT CASE
            WHEN p.arquivado_em IS NOT NULL OR p.excluido_em IS NOT NULL OR NOT p.monitorado THEN 'encerrado'
            WHEN p.monitoramento_pausado_motivo = 'saldo' THEN 'pausado'
            ELSE 'ativo' END FROM processos p WHERE p.id = e.alvo_id), 'encerrado')
    END";

    /**
     * Quando o processo parou. `monitorado_ate` só vale se for posterior à última ativação
     * (`monitorado_desde` renasce a cada ativação, `monitorado_ate` não é limpo); arquivar não o
     * carimba, então a data cai no arquivamento.
     */
    private const FIM_PROCESSO_SQL = 'CASE
            WHEN p.monitorado AND p.arquivado_em IS NULL AND p.excluido_em IS NULL THEN NULL
            WHEN p.monitorado_ate >= coalesce(p.monitorado_desde, p.monitorado_ate) THEN p.monitorado_ate
            ELSE coalesce(p.excluido_em, p.arquivado_em) END';

    /** OAB e vigilância: a linha não guarda a hora; `monitoramento_encerramentos` guarda (desde 20/10/2026). */
    private const ENCERRADO_EM_SQL = "CASE WHEN e.tipo = 'processo'
            THEN (SELECT ".self::FIM_PROCESSO_SQL.' FROM processos p WHERE p.id = e.alvo_id)
        ELSE (SELECT max(x.encerrado_em) FROM monitoramento_encerramentos x WHERE x.tipo = e.tipo AND x.alvo_id = e.alvo_id)
    END';

    public const PAGINA_MONITORAMENTOS = 'pagina_monitorados';

    /**
     * Um monitoramento por linha — o alvo, não a verificação —, com início e fim. Lê as tabelas de
     * origem, não `monitoramento_execucoes`: o processo monitorado desde agosto começou em agosto,
     * não no dia em que o registro de verificações nasceu.
     *
     * - processo: só o que já foi ativado (`monitorado_desde`); consulta única e achado do DJEN não
     *   são monitoramento. Início é a ÚLTIMA ativação.
     * - parte: a vigilância. Cancelada antes de 20/10/2026 não tem encerramento gravado: o fim cai
     *   na última alteração da linha e sai marcado como aproximado.
     * - OAB: a viva vem da tabela; a removida só existe no encerramento (a linha foi apagada).
     */
    private const MONITORAMENTOS_SQL = "
        SELECT 'processo' AS tipo, p.id AS alvo_id, p.user_id, coalesce(p.numero_formatado, p.numero_cnj) AS rotulo,
            p.fonte_chave, p.monitorado_desde AS inicio, ".self::FIM_PROCESSO_SQL." AS fim, false AS fim_aproximado,
            CASE WHEN p.arquivado_em IS NOT NULL OR p.excluido_em IS NOT NULL OR NOT p.monitorado THEN 'encerrado'
                WHEN p.monitoramento_pausado_motivo = 'saldo' THEN 'pausado' ELSE 'ativo' END AS situacao,
            NULL AS parte_tribunal, NULL::integer AS parte_grau
        FROM processos p WHERE p.monitorado_desde IS NOT NULL
        UNION ALL
        SELECT 'parte', v.id, v.user_id,
            -- Espelho de `VigilanciaParte::nomeDaParte()`.
            CASE WHEN pa.id IS NOT NULL THEN coalesce(nullif(trim(pa.razao_social), ''), pa.documento, '—')
                ELSE coalesce(nullif(trim(c.razao_social), ''), nullif(trim(c.nome), ''), c.documento, '—') END,
            NULL, v.created_at,
            CASE WHEN v.status = 'cancelada' THEN coalesce(x.encerrado_em, v.updated_at) END,
            v.status = 'cancelada' AND x.encerrado_em IS NULL,
            CASE v.status WHEN 'ativa' THEN 'ativo' WHEN 'pausada' THEN 'pausado' ELSE 'encerrado' END,
            -- A mesma parte vigiada em dois graus são duas vigilâncias: sem isto pareciam duplicadas.
            v.tribunal, v.grau
        FROM vigilancias_parte v
        LEFT JOIN participantes pa ON pa.id = v.participante_id
        LEFT JOIN clientes c ON c.id = v.cliente_id
        LEFT JOIN (SELECT alvo_id, max(encerrado_em) AS encerrado_em FROM monitoramento_encerramentos
            WHERE tipo = 'parte' GROUP BY alvo_id) x ON x.alvo_id = v.id
        UNION ALL
        SELECT 'oab', o.id, o.user_id, trim('OAB ' || o.numero || o.complemento || '/' || o.uf || coalesce(' — ' || o.titular_nome, '')),
            'djen', o.created_at, NULL, false, 'ativo', NULL, NULL
        FROM oabs_monitoradas o
        UNION ALL
        SELECT 'oab', x.alvo_id, x.user_id, x.alvo_rotulo, 'djen', x.iniciado_em, x.encerrado_em, false, 'encerrado', NULL, NULL
        FROM monitoramento_encerramentos x
        WHERE x.tipo = 'oab' AND NOT EXISTS (SELECT 1 FROM oabs_monitoradas o WHERE o.id = x.alvo_id)
    ";

    /**
     * Lote, resultado e código são vocabulário do lote de consulta. Com algum deles marcado o
     * operador está atrás de um pedido, e misturar varreduras na resposta só atrapalharia.
     */
    public function aplicavel(array $filtros): bool
    {
        return ! filled($filtros['lote'] ?? null)
            && ! filled($filtros['status'] ?? null)
            && ! filled($filtros['codigo'] ?? null);
    }

    /** @param  array<string, mixed>  $filtros  user, fonte, de, ate, q (os da trilha), monitoramento_tipo e monitoramento_situacao */
    public function execucoes(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        return $this->base($filtros)
            ->select('e.*', 'u.name as user_nome', 'u.email as user_email')
            ->selectRaw(self::SITUACAO_SQL.' AS situacao_alvo')
            ->selectRaw(self::ENCERRADO_EM_SQL.' AS encerrado_em')
            ->orderByDesc('e.created_at')->orderByDesc('e.id')
            ->paginate($porPagina, ['*'], self::PAGINA)
            ->through(fn (object $r) => $this->montar($r));
    }

    /**
     * Os números do período, sobre o MESMO recorte da lista — um total que ignorasse o filtro de
     * pessoa contaria o escritório errado.
     */
    public function resumo(array $filtros): object
    {
        $r = $this->base($filtros)->selectRaw("
            count(*) AS verificacoes,
            count(*) FILTER (WHERE e.desfecho = 'novidade') AS com_novidade,
            count(*) FILTER (WHERE e.desfecho IN ('sem_resposta', 'indisponivel', 'nao_executada')) AS sem_resposta,
            coalesce(sum(e.valor_cobrado), 0) AS cobrado,
            coalesce(sum(e.valor_estornado), 0) AS estornado,
            count(*) FILTER (WHERE e.valor_cobrado IS NULL) AS sem_valor
        ")->first();

        $r->liquido = round((float) $r->cobrado - (float) $r->estornado, 2);

        return $r;
    }

    /**
     * Os monitoramentos do recorte, um por alvo: em monitoramento primeiro, depois pausados, depois
     * encerrados — dentro de cada grupo, o mais recente (início do ativo, fim do encerrado) no topo.
     */
    public function monitoramentos(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        // O que a linha resume das verificações do alvo, no período escolhido: quantas, a última (data,
        // desfecho e motivo da cobrança) e o líquido cobrado.
        $verificacoes = DB::table('monitoramento_execucoes')
            ->selectRaw('tipo, alvo_id, count(*) AS verificacoes, max(created_at) AS ultima_verificacao,
                (array_agg(desfecho ORDER BY created_at DESC, id DESC))[1] AS ultimo_desfecho,
                (array_agg(novidades ORDER BY created_at DESC, id DESC))[1] AS ultimas_novidades,
                (array_agg(cobranca ORDER BY created_at DESC, id DESC))[1] AS ultima_cobranca,
                (array_agg(detalhes ORDER BY created_at DESC, id DESC))[1] AS ultimos_detalhes,
                coalesce(sum(coalesce(valor_cobrado, 0) - valor_estornado), 0) AS cobrado')
            ->when(filled($filtros['de'] ?? null), fn ($q) => $q->where('created_at', '>=', $filtros['de'].' 00:00:00'))
            ->when(filled($filtros['ate'] ?? null), fn ($q) => $q->where('created_at', '<=', $filtros['ate'].' 23:59:59'))
            ->groupBy('tipo', 'alvo_id');

        $pagina = $this->baseMonitoramentos($filtros)
            ->leftJoinSub($verificacoes, 'ex', fn ($j) => $j->on('ex.tipo', '=', 'm.tipo')->on('ex.alvo_id', '=', 'm.alvo_id'))
            ->select('m.*', 'u.name as user_nome', 'u.email as user_email', 'ex.ultima_verificacao', 'ex.ultimo_desfecho',
                'ex.ultimas_novidades', 'ex.ultima_cobranca', 'ex.ultimos_detalhes')
            ->selectRaw('coalesce(ex.verificacoes, 0) AS verificacoes, coalesce(ex.cobrado, 0) AS cobrado')
            // Quem ativou (21/10/2026): a linha guarda o dono; o membro que clicou vem do log da conta.
            ->selectRaw(AutoriaMonitoramento::atorSql(
                // Postgres com `standard_conforming_strings`: a barra invertida do FQCN é literal.
                "CASE m.tipo WHEN 'processo' THEN '".\App\Models\Processo::class."' WHEN 'parte' THEN '".\App\Models\VigilanciaParte::class."' ELSE '".\App\Models\OabMonitorada::class."' END",
                'm.alvo_id', 'm.user_id', 'm.inicio').' AS ator_id')
            ->orderByRaw("CASE m.situacao WHEN 'ativo' THEN 0 WHEN 'pausado' THEN 1 ELSE 2 END")
            ->orderByRaw('coalesce(m.fim, m.inicio) DESC NULLS LAST')
            ->orderByDesc('m.alvo_id')
            ->paginate($porPagina, ['*'], self::PAGINA_MONITORAMENTOS);
        AutoriaMonitoramento::anexarNomes($pagina->items());

        return $pagina->through(function (object $m) {
            $m->tipo_rotulo = match ($m->tipo) {
                Execucao::TIPO_PROCESSO => 'Processo',
                Execucao::TIPO_PARTE => 'Parte',
                Execucao::TIPO_OAB => 'OAB',
                default => $m->tipo,
            };
            $m->fonte_nome = match (true) {
                (bool) $m->fonte_chave => $this->nomeFonte($m->fonte_chave),
                filled($m->parte_tribunal) => \App\Support\Monitoramento\TribunalCnj::sigla($m->parte_tribunal)
                    .($m->parte_grau ? " · {$m->parte_grau}º grau" : ''),
                default => null,
            };
            $m->fim_aproximado = (bool) $m->fim_aproximado;
            $m->cobrado = round((float) $m->cobrado, 2);
            $m->ultimo_rotulo = $m->ultimo_desfecho !== null
                ? $this->rotuloDesfecho($m->tipo, $m->ultimo_desfecho, (int) $m->ultimas_novidades,
                    json_decode((string) $m->ultimos_detalhes, true) ?: [])
                : null;
            $m->cobranca_rotulo = $m->ultima_cobranca !== null ? $this->rotuloCobranca($m->ultima_cobranca) : null;

            return $m;
        });
    }

    /**
     * As verificações dos alvos da página, as mais recentes primeiro — o miolo que abre dentro de cada
     * monitoramento (redesenho de 21/10/2026). Uma consulta só para a página inteira.
     *
     * @param  list<string>  $chaves  "tipo:alvo_id" dos monitoramentos da página
     * @param  int|null  $porAlvo  corte por alvo; `null` = todas (o "ver todas" de um alvo só)
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, object>>
     */
    public function verificacoesDosAlvos(array $chaves, array $filtros, ?int $porAlvo = 10): \Illuminate\Support\Collection
    {
        $pares = collect($chaves)->map(fn (string $c) => explode(':', $c, 2))
            ->filter(fn (array $p) => count($p) === 2 && in_array($p[0], [Execucao::TIPO_PROCESSO, Execucao::TIPO_PARTE, Execucao::TIPO_OAB], true) && ctype_digit($p[1]));
        if ($pares->isEmpty()) {
            return collect();
        }

        $q = DB::table('monitoramento_execucoes as e')
            ->where(fn ($w) => $pares->each(fn (array $p) => $w->orWhere(fn ($x) => $x->where('e.tipo', $p[0])->where('e.alvo_id', (int) $p[1]))))
            ->when(filled($filtros['fonte'] ?? null), fn ($w) => $w->where('e.fonte_chave', (string) $filtros['fonte']))
            ->when(filled($filtros['de'] ?? null), fn ($w) => $w->where('e.created_at', '>=', $filtros['de'].' 00:00:00'))
            ->when(filled($filtros['ate'] ?? null), fn ($w) => $w->where('e.created_at', '<=', $filtros['ate'].' 23:59:59'))
            ->select('e.*')
            ->selectRaw('row_number() OVER (PARTITION BY e.tipo, e.alvo_id ORDER BY e.created_at DESC, e.id DESC) AS ordem');

        return DB::query()->fromSub($q, 'v')
            ->when($porAlvo !== null, fn ($w) => $w->where('v.ordem', '<=', $porAlvo))
            ->orderBy('v.tipo')->orderBy('v.alvo_id')->orderBy('v.ordem')
            ->get()
            ->map(fn (object $r) => $this->comMedida($this->montar($r)))
            ->groupBy(fn (object $r) => $r->tipo.':'.$r->alvo_id);
    }

    /**
     * Verificação cujo alvo não está em monitoramento nenhum da lista — consulta avulsa de processo, OAB
     * apagada antes do encerramento ser gravado, alvo removido. Sem esta linha ela sumiria da trilha
     * quando a lista de verificações virou o miolo de cada monitoramento.
     *
     * @return object{itens: \Illuminate\Support\Collection<int, object>, total: int}
     */
    public function verificacoesSemMonitoramento(array $filtros, int $limite = 25): object
    {
        $base = $this->base($filtros)->whereRaw('NOT EXISTS (SELECT 1 FROM ('.self::MONITORAMENTOS_SQL.') m WHERE m.tipo = e.tipo AND m.alvo_id = e.alvo_id)');

        return (object) [
            'total' => (clone $base)->count(),
            'itens' => $base->select('e.*', 'u.name as user_nome', 'u.email as user_email')
                ->selectRaw(self::SITUACAO_SQL.' AS situacao_alvo')
                ->selectRaw(self::ENCERRADO_EM_SQL.' AS encerrado_em')
                ->orderByDesc('e.created_at')->orderByDesc('e.id')->limit($limite)->get()
                ->map(fn (object $r) => $this->comMedida($this->montar($r))),
        ];
    }

    /** Tempo e custo da verificação para a tela; nulo continua "—", não zero. */
    private function comMedida(object $r): object
    {
        $r->tempo_texto = \App\Support\Duracao::humana($r->duracao_ms !== null ? (int) $r->duracao_ms : null);
        $r->custo_provedor = $r->custo_provedor !== null ? (float) $r->custo_provedor : null;

        return $r;
    }

    /** Quantos monitoramentos o recorte tem em cada situação — o mesmo recorte da lista. */
    public function contagemMonitoramentos(array $filtros): object
    {
        // A situação escolhida no filtro não pode zerar as outras duas no placar.
        $c = $this->baseMonitoramentos(['monitoramento_situacao' => null] + $filtros)->selectRaw("
            count(*) FILTER (WHERE m.situacao = 'ativo') AS ativos,
            count(*) FILTER (WHERE m.situacao = 'pausado') AS pausados,
            count(*) FILTER (WHERE m.situacao = 'encerrado') AS encerrados,
            count(*) FILTER (WHERE m.situacao = 'ativo' AND m.tipo = 'processo') AS ativos_processo,
            count(*) FILTER (WHERE m.situacao = 'ativo' AND m.tipo = 'parte') AS ativos_parte,
            count(*) FILTER (WHERE m.situacao = 'ativo' AND m.tipo = 'oab') AS ativos_oab
        ")->first();

        return (object) ['ativos' => (int) $c->ativos, 'pausados' => (int) $c->pausados, 'encerrados' => (int) $c->encerrados,
            // O cartão "em monitoramento" diz de quê: processo, parte e OAB são preços e robôs diferentes.
            'por_tipo' => ['processo' => (int) $c->ativos_processo, 'parte' => (int) $c->ativos_parte, 'oab' => (int) $c->ativos_oab]];
    }

    public const PAGINA_CERTIDOES = 'pagina_certidoes';

    /**
     * O monitoramento de CNPJ/CPF, um por assinatura: renovação de certidão pelo vencimento ou
     * consulta a cada N dias. Mesma ordem dos de processo — em monitoramento primeiro.
     *
     * 🔴 A assinatura cancelada não guarda a hora do cancelamento: o fim é a última alteração da
     * linha e sai sempre como aproximado.
     */
    public function certidoes(array $filtros, int $porPagina = 25): LengthAwarePaginator
    {
        $disparos = DB::table('monitoramento_consultas')
            ->selectRaw('assinatura_id, count(*) AS disparos, coalesce(sum(creditos_cobrados), 0) AS cobrado')
            ->whereNotNull('assinatura_id')->groupBy('assinatura_id');

        $pagina = $this->baseCertidoes($filtros)
            ->leftJoin('monitoramento_planos as mp', 'mp.id', '=', 'a.plano_id')
            ->leftJoinSub($disparos, 'd', 'd.assinatura_id', '=', 'a.id')
            ->select('a.id', 'a.user_id', 'a.modo', 'a.fontes', 'a.frequencia_dias', 'a.pausada_motivo',
                'a.proxima_execucao_em', 'a.ultima_execucao_em', 'a.created_at as inicio',
                'u.name as user_nome', 'u.email as user_email', 'mp.nome as plano_nome')
            ->selectRaw(self::SITUACAO_CERTIDAO_SQL.' AS situacao')
            ->selectRaw("CASE WHEN a.status = 'cancelado' THEN a.updated_at END AS fim")
            ->selectRaw(self::ALVO_CERTIDAO_SQL.' AS rotulo')
            ->selectRaw('coalesce(pa.documento, c.documento) AS documento')
            ->selectRaw("CASE WHEN a.grupo_id IS NOT NULL THEN 'grupo' WHEN a.cliente_id IS NOT NULL THEN 'cliente' ELSE 'participante' END AS alvo_tipo")
            ->selectRaw('coalesce(d.disparos, 0) AS disparos, coalesce(d.cobrado, 0) AS cobrado')
            // Quem ativou (21/10/2026): a assinatura guarda o dono; o membro que clicou vem do log da conta.
            ->selectRaw(AutoriaMonitoramento::atorSql("'".\App\Models\MonitoramentoAssinatura::class."'", 'a.id', 'a.user_id', 'a.created_at').' AS ator_id')
            ->orderByRaw('CASE '.self::SITUACAO_CERTIDAO_SQL." WHEN 'ativo' THEN 0 WHEN 'pausado' THEN 1 ELSE 2 END")
            ->orderByRaw("coalesce(CASE WHEN a.status = 'cancelado' THEN a.updated_at END, a.created_at) DESC")
            ->orderByDesc('a.id')
            ->paginate($porPagina, ['*'], self::PAGINA_CERTIDOES);
        AutoriaMonitoramento::anexarNomes($pagina->items());

        return $pagina->through(function (object $a) {
            $fontes = json_decode((string) $a->fontes, true);
            $a->fontes_nomes = is_array($fontes) && $fontes !== []
                ? array_map(fn (string $chave) => NomeFonte::de($chave), array_values($fontes))
                : array_filter([$a->plano_nome ? 'Plano '.$a->plano_nome : null]);
            $a->modo_rotulo = $a->modo === \App\Models\MonitoramentoAssinatura::MODO_VENCIMENTO
                ? 'renova antes de vencer'
                : 'a cada '.(int) $a->frequencia_dias.' '.((int) $a->frequencia_dias === 1 ? 'dia' : 'dias');
            $a->alvo_tipo_rotulo = match ($a->alvo_tipo) {
                'grupo' => 'Grupo',
                'cliente' => 'Cliente',
                default => 'Participante',
            };
            $a->disparos = (int) $a->disparos;
            $a->cobrado = (float) $a->cobrado;

            return $a;
        });
    }

    /** Quantas assinaturas o recorte tem em cada situação, como o placar dos de processo. */
    public function contagemCertidoes(array $filtros): object
    {
        $c = $this->baseCertidoes(['monitoramento_situacao' => null] + $filtros)->selectRaw('
            count(*) FILTER (WHERE '.self::SITUACAO_CERTIDAO_SQL." = 'ativo') AS ativos,
            count(*) FILTER (WHERE ".self::SITUACAO_CERTIDAO_SQL." = 'pausado') AS pausados,
            count(*) FILTER (WHERE ".self::SITUACAO_CERTIDAO_SQL." = 'encerrado') AS encerrados
        ")->first();

        return (object) ['ativos' => (int) $c->ativos, 'pausados' => (int) $c->pausados, 'encerrados' => (int) $c->encerrados];
    }

    private const SITUACAO_CERTIDAO_SQL = "(CASE a.status WHEN 'ativo' THEN 'ativo' WHEN 'pausado' THEN 'pausado' ELSE 'encerrado' END)";

    /** Grupo pelo nome; cliente e participante pela razão social, e o documento quando não há nome. */
    private const ALVO_CERTIDAO_SQL = "coalesce(g.nome, nullif(trim(pa.razao_social), ''), nullif(trim(c.razao_social), ''),
        nullif(trim(c.nome), ''), pa.documento, c.documento, '—')";

    private function baseCertidoes(array $filtros): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('monitoramento_assinaturas as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('participantes as pa', 'pa.id', '=', 'a.participante_id')
            ->leftJoin('clientes as c', 'c.id', '=', 'a.cliente_id')
            ->leftJoin('participantes_grupos as g', 'g.id', '=', 'a.grupo_id');

        $this->recortarConta($q, 'a.user_id', $filtros);
        // Recorte pelos disparos (resultado/código) ou pelo link direto de um disparo.
        if (is_array($filtros['assinaturas'] ?? null)) {
            $q->whereIn('a.id', $filtros['assinaturas'] === [] ? [0] : array_map('intval', $filtros['assinaturas']));
        }
        if (filled($filtros['fonte'] ?? null)) {
            $q->whereRaw('jsonb_exists(coalesce(a.fontes, \'[]\'::jsonb), ?)', [(string) $filtros['fonte']]);
        }
        if (in_array($filtros['monitoramento_situacao'] ?? null, self::SITUACOES, true)) {
            $q->whereRaw(self::SITUACAO_CERTIDAO_SQL.' = ?', [$filtros['monitoramento_situacao']]);
        }
        if (filled($filtros['de'] ?? null)) {
            $q->where(fn ($w) => $w->where('a.status', '<>', 'cancelado')->orWhere('a.updated_at', '>=', $filtros['de'].' 00:00:00'));
        }
        if (filled($filtros['ate'] ?? null)) {
            $q->where('a.created_at', '<=', $filtros['ate'].' 23:59:59');
        }
        if (filled($filtros['q'] ?? null)) {
            $termo = (string) $filtros['q'];
            $digitos = (string) preg_replace('/\D/', '', $termo);
            $q->where(fn ($w) => $w->whereRaw(self::ALVO_CERTIDAO_SQL.' ILIKE ?', ['%'.$termo.'%'])
                ->orWhere('u.email', 'ilike', '%'.$termo.'%')
                ->when(strlen($digitos) >= 5, fn ($w) => $w->orWhere('pa.documento', 'like', '%'.$digitos.'%')
                    ->orWhere('c.documento', 'like', '%'.$digitos.'%')));
        }

        return $q;
    }

    private function baseMonitoramentos(array $filtros): \Illuminate\Database\Query\Builder
    {
        $q = DB::query()->fromRaw('('.self::MONITORAMENTOS_SQL.') AS m')->join('users as u', 'u.id', '=', 'm.user_id');

        $this->recortarConta($q, 'm.user_id', $filtros);
        if (filled($filtros['fonte'] ?? null)) {
            // A vigilância não guarda fonte na linha: vale a das verificações dela.
            $fonte = (string) $filtros['fonte'];
            $q->where(fn ($w) => $w->where('m.fonte_chave', $fonte)->orWhereExists(fn ($e) => $e->from('monitoramento_execucoes as fe')
                ->whereColumn('fe.tipo', 'm.tipo')->whereColumn('fe.alvo_id', 'm.alvo_id')->where('fe.fonte_chave', $fonte)));
        }
        if (filled($filtros['monitoramento_tipo'] ?? null)) {
            $q->where('m.tipo', (string) $filtros['monitoramento_tipo']);
        }
        // "Ver todas as verificações deste alvo": a lista fica com ele só.
        if (preg_match('/^(processo|parte|oab):(\d+)$/', (string) ($filtros['alvo'] ?? ''), $alvo)) {
            $q->where('m.tipo', $alvo[1])->where('m.alvo_id', (int) $alvo[2]);
        }
        if (in_array($filtros['monitoramento_situacao'] ?? null, self::SITUACOES, true)) {
            $q->where('m.situacao', $filtros['monitoramento_situacao']);
        }
        // Período: o monitoramento que esteve de pé em algum momento do intervalo.
        if (filled($filtros['de'] ?? null)) {
            $q->where(fn ($w) => $w->whereNull('m.fim')->orWhere('m.fim', '>=', $filtros['de'].' 00:00:00'));
        }
        if (filled($filtros['ate'] ?? null)) {
            $q->where(fn ($w) => $w->whereNull('m.inicio')->orWhere('m.inicio', '<=', $filtros['ate'].' 23:59:59'));
        }
        if (filled($filtros['q'] ?? null)) {
            $termo = (string) $filtros['q'];
            $digitos = (string) preg_replace('/\D/', '', $termo);
            $q->where(fn ($w) => $w->where('m.rotulo', 'ilike', '%'.$termo.'%')
                ->orWhere('u.email', 'ilike', '%'.$termo.'%')
                ->when(strlen($digitos) >= 5, fn ($w) => $w->orWhereRaw(
                    "regexp_replace(coalesce(m.rotulo, ''), '[^0-9]', '', 'g') LIKE ?", ['%'.$digitos.'%'])));
        }

        return $q;
    }

    /**
     * O monitoramento é da CONTA e roda sozinho: não há assento que tenha "apertado". Por isso o
     * recorte é o mesmo nos dois escopos — o dono do caixa a que a pessoa pertence.
     */
    private function recortarConta(\Illuminate\Database\Query\Builder $q, string $coluna, array $filtros): void
    {
        if (! filled($filtros['user'] ?? null)) {
            return;
        }
        $user = (int) $filtros['user'];
        $q->where(fn ($w) => $w->where($coluna, $user)
            ->orWhereIn($coluna, DB::table('accounts as conta')
                ->join('account_members as vinculo', 'vinculo.account_id', '=', 'conta.id')
                ->where('vinculo.user_id', $user)
                ->select('conta.owner_user_id')));
    }

    private function base(array $filtros): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('monitoramento_execucoes as e')->join('users as u', 'u.id', '=', 'e.user_id');

        $this->recortarConta($q, 'e.user_id', $filtros);
        if (filled($filtros['fonte'] ?? null)) {
            $q->where('e.fonte_chave', (string) $filtros['fonte']);
        }
        if (filled($filtros['monitoramento_tipo'] ?? null)) {
            $q->where('e.tipo', (string) $filtros['monitoramento_tipo']);
        }
        if (in_array($filtros['monitoramento_situacao'] ?? null, self::SITUACOES, true)) {
            $q->whereRaw(self::SITUACAO_SQL.' = ?', [$filtros['monitoramento_situacao']]);
        }
        if (filled($filtros['de'] ?? null)) {
            $q->where('e.created_at', '>=', $filtros['de'].' 00:00:00');
        }
        if (filled($filtros['ate'] ?? null)) {
            $q->where('e.created_at', '<=', $filtros['ate'].' 23:59:59');
        }
        if (filled($filtros['q'] ?? null)) {
            $termo = (string) $filtros['q'];
            $digitos = (string) preg_replace('/\D/', '', $termo);
            $q->where(fn ($w) => $w->where('e.alvo_rotulo', 'ilike', '%'.$termo.'%')
                ->orWhere('u.email', 'ilike', '%'.$termo.'%')
                // O número CNJ é gravado formatado; o operador cola só os dígitos.
                ->when(strlen($digitos) >= 5, fn ($w) => $w->orWhereRaw(
                    "regexp_replace(coalesce(e.alvo_rotulo, ''), '[^0-9]', '', 'g') LIKE ?", ['%'.$digitos.'%'])));
        }

        return $q;
    }

    /** @return \Illuminate\Support\Collection<string, string> chave → nome, para o filtro de fonte */
    public function fontes(): \Illuminate\Support\Collection
    {
        return DB::table('monitoramento_execucoes')->whereNotNull('fonte_chave')->distinct()->pluck('fonte_chave')
            ->mapWithKeys(fn (string $chave) => [$chave => $this->nomeFonte($chave)]);
    }

    private function montar(object $r): object
    {
        $detalhes = json_decode((string) $r->detalhes, true) ?: [];
        $r->detalhes = $detalhes;
        $r->tipo_rotulo = match ($r->tipo) {
            Execucao::TIPO_PROCESSO => ($detalhes['monitorado'] ?? true) ? 'Processo monitorado' : 'Consulta de processo',
            Execucao::TIPO_PARTE => 'Parte monitorada',
            Execucao::TIPO_OAB => 'OAB monitorada',
            default => $r->tipo,
        };
        $r->fonte_nome = $r->fonte_chave ? $this->nomeFonte($r->fonte_chave) : '—';
        $r->desfecho_rotulo = $this->rotuloDesfecho($r->tipo, $r->desfecho, (int) $r->novidades, $detalhes);
        $r->valor_cobrado = $r->valor_cobrado !== null ? (float) $r->valor_cobrado : null;
        $r->valor_estornado = (float) $r->valor_estornado;
        $r->cobranca_rotulo = $this->rotuloCobranca($r->cobranca);

        return $r;
    }

    private function rotuloCobranca(?string $cobranca): string
    {
        return match ($cobranca) {
            Execucao::COBRANCA_VERIFICACAO => 'por verificação',
            Execucao::COBRANCA_FRANQUIA => 'franquia do plano',
            Execucao::COBRANCA_MENSALIDADE => 'mensalidade de 30 dias',
            Execucao::COBRANCA_MENSALIDADE_VIGENTE => 'mês já pago',
            Execucao::COBRANCA_SEM_CUSTO => 'preço zero',
            Execucao::COBRANCA_CONSULTA_UNICA => 'consulta única',
            Execucao::COBRANCA_COTA_PLANO => 'incluso no plano',
            Execucao::COBRANCA_CONTINUACAO => 'continuação já paga',
            // Linha anterior à anotação, ou débito que expirou antes de a varredura terminar.
            default => 'valor não registrado',
        };
    }

    private function nomeFonte(string $chave): string
    {
        return $chave === 'djen' ? 'DJEN (comunicações processuais)' : NomeFonte::de($chave);
    }

    private function rotuloDesfecho(string $tipo, string $desfecho, int $novidades, array $detalhes): string
    {
        $novas = match ($tipo) {
            Execucao::TIPO_PARTE => $novidades === 1 ? '1 processo novo' : "{$novidades} processos novos",
            Execucao::TIPO_OAB => $novidades === 1 ? '1 comunicação nova' : "{$novidades} comunicações novas",
            default => $novidades === 1 ? '1 movimentação nova' : "{$novidades} movimentações novas",
        };

        return match ($desfecho) {
            Execucao::NOVIDADE => $novas,
            Execucao::SEM_NOVIDADE => 'sem novidade',
            Execucao::NAO_LOCALIZADO => 'não localizado no tribunal',
            Execucao::SEM_RESPOSTA => ($tipo === Execucao::TIPO_OAB ? 'DJEN não respondeu'
                // O tribunal disse "não tenho" pelo CNPJ ou num sistema, e o número não abriu.
                : (($detalhes['tribunal_respondeu'] ?? false) ? 'tribunal respondeu, processo não aberto' : 'tribunal não respondeu'))
                .($novidades > 0 ? " · {$novas} antes da falha" : ''),
            Execucao::INDISPONIVEL => 'tribunal fora do ar · adiado',
            Execucao::SEM_PROCESSOS => 'nenhum processo retornado',
            Execucao::PARCIAL => 'coleta parcial · retomada pendente',
            Execucao::NAO_EXECUTADA => 'não executada · '.match ($detalhes['motivo'] ?? null) {
                'cobertura' => 'tribunal fora do ar',
                'documento' => 'documento inválido',
                default => 'sem cota ou sem documento',
            },
            default => $desfecho,
        };
    }
}
