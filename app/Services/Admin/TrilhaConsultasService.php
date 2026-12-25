<?php

namespace App\Services\Admin;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\PesquisaPreviaPedido;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteAtendimentoAssistido;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\ChavesDaFonte;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\Trilha\CodigoDesfecho;
use App\Support\Trilha\TrilhaCadeiaDominial;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A trilha de consultas de TODOS os usuários (`/app/admin/consultas`): uma linha por LOTE, com
 * as fontes daquele pedido dentro dela.
 *
 * Existe porque o operador não entra na conta do cliente: quando alguém liga dizendo "minha
 * consulta não veio", a única evidência disponível era o log de aplicação — que não sabe quem
 * pagou, nem qual das dez fontes do lote foi a que falhou. Aqui fonte, código do provedor e dono
 * ficam na mesma linha.
 *
 * 🔴 A expansão fonte-a-fonte acontece NO POSTGRES (`jsonb_object_keys` num LATERAL), não em PHP.
 * Puxar os lotes e explodir as fontes na memória pagina errado: a página 2 não existe até a 1 ser
 * expandida, e o custo cresce com o histórico inteiro, não com a página pedida.
 *
 * 🔴 A linha da trilha só NASCE quando o alvo termina — mas o crédito do cliente sai no INSTANTE
 * do pedido. Entre um e outro a tela dizia "nenhuma consulta" para um lote de R$ 165 já debitado,
 * e o operador concluía que o cliente pagou por nada. Daí `emAndamento()` (o que está em voo,
 * lido de `consulta_lotes`, não de resultado) e `resumo()` (o dinheiro dos dois lados).
 */
class TrilhaConsultasService
{
    /** Lotes que ainda não fecharam — o que já saiu do saldo e ainda não virou linha. */
    private const STATUS_EM_VOO = ['pendente', 'processando'];

    /** Tudo que a CONTA da pessoa consumiu — dono e assentos na mesma lista. */
    public const ESCOPO_CONTA = 'conta';

    /** Só o que ESTA pessoa pediu. */
    public const ESCOPO_PESSOA = 'pessoa';

    /** `tipo_lote`: o pedido de alguém (tela, API, investigação, relatório). */
    public const LOTE_PEDIDO = 'pedido';

    /** `tipo_lote`: o disparo do monitoramento de CNPJ e da renovação de certidão. */
    public const LOTE_MONITORAMENTO = 'monitoramento';

    /**
     * O lote que o agendador disparou, não uma pessoa. A amarra é `monitoramento_consultas`; a
     * origem cobre a renovação pedida à mão, que nasce sem essa linha.
     */
    private const LOTE_DE_MONITORAMENTO_SQL = "(EXISTS (SELECT 1 FROM monitoramento_consultas mc WHERE mc.consulta_lote_id = l.id)
        OR coalesce(l.origem, '') IN ('monitoramento_auto', 'renovacao_certidao'))";

    /** Da entrega para a falha — a ordem em que o cabeçalho do lote lê os desfechos. */
    private const ORDEM_DESFECHO = ['em_orcamento', 'em_emissao', 'sucesso', 'nao_encontrado', 'parcial', 'indeterminado', 'sem_emissao', 'cancelado', 'erro_participante', 'retry', 'fatal'];

    /** Desfechos em que a origem respondeu sobre o alvo (contagem da busca nacional). */
    private const RESPONDEU = ['sucesso', 'nao_encontrado', 'indeterminado', 'parcial', 'em_emissao', 'em_orcamento'];

    /** Resultado de parte (região/tribunal) que NÃO entregou — ver `parcial` em `montarBase()`. */
    private const PARTES_SEM_ENTREGA = ['nao_emitida', 'ilegivel'];

    public function __construct(
        private FonteRegistry $registry,
        private AuditoriaReceitaService $auditoria = new AuditoriaReceitaService,
        private TrilhaBuscaNacional $buscaNacional = new TrilhaBuscaNacional,
    ) {}

    /** Quantidade de alvos por lote, na ordem da paginação, para a lista e os cartões. */
    public function alvosPorLote(array $filtros): array
    {
        [$base, $bind] = $this->montarBase($filtros);

        return collect(DB::select("
            SELECT l.id, count(DISTINCT r.id) AS alvos {$base}
            GROUP BY l.id ORDER BY max(r.consultado_em) DESC NULLS LAST, l.id DESC", $bind))
            ->pluck('alvos', 'id')->all();
    }

    /**
     * Uma linha por LOTE — o que a tela pagina. As fontes ficam dentro, em `linhasDosLotes()`.
     *
     * 🔴 A página conta PEDIDO, não fonte. Paginando por linha, um lote de 60 fontes ocupava duas
     * páginas inteiras e o pedido seguinte sumia da primeira; o operador não conseguia dizer de
     * quantos pedidos a tela estava falando.
     *
     * 🔴 O filtro continua sendo de LINHA: ele decide quais lotes aparecem E o que sobra dentro
     * deles. Por isso `fontes` sai de `count(*)` sobre a base filtrada, e não do lote inteiro —
     * um cabeçalho dizendo "10 fontes" sob o filtro de uma só mentiria sobre o que a expansão
     * mostra.
     *
     * @param  array<string, mixed>  $filtros  user, lote, fonte, status, codigo, de, ate, q
     */
    public function lotes(array $filtros, int $porPagina = 25, ?int $pagina = null, ?array $alvosPorLote = null): LengthAwarePaginator
    {
        $alvosPorLote ??= $this->alvosPorLote($filtros);
        $total = count($alvosPorLote);
        $pagina = $pagina ?: LengthAwarePaginator::resolveCurrentPage();
        $paginaIds = array_slice(array_keys($alvosPorLote), ($pagina - 1) * $porPagina, $porPagina);
        [$base, $bind] = $this->montarBase(['lote_ids' => $paginaIds] + $filtros);

        $registros = DB::select("
            SELECT
                l.id,
                l.user_id,
                l.status,
                EXISTS (SELECT 1 FROM certidao_pedidos cp WHERE cp.consulta_lote_id = l.id
                    AND cp.estado IN ('solicitada', 'processando', 'disponivel', 'cert_protocolando')) AS aguardando_emissao,
                (SELECT cp.estado FROM certidao_pedidos cp WHERE cp.consulta_lote_id = l.id
                    AND cp.tipo = '".\App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::CHAVE."'
                    ORDER BY cp.id DESC LIMIT 1) AS cadeia_estado,
                l.origem,
                l.resultado_resumo->>'modo' AS resumo_modo,
                l.resultado_resumo->>'tier' AS resumo_tier,
                l.resultado_resumo->>'api_slug' AS resumo_api_slug,
                l.resultado_resumo->'busca_nacional'->'fontes' AS resumo_nacional_fontes,
                EXISTS (SELECT 1 FROM monitoramento_consultas mc WHERE mc.consulta_lote_id = l.id) AS eh_monitoramento,
                l.creditos_cobrados,
                l.created_at AS lote_criado_em,
                l.processado_em AS lote_processado_em,
                u.name AS user_nome,
                u.email AS user_email,
                count(*) AS fontes,
                count(DISTINCT f.chave) AS fontes_distintas,
                min(f.chave) AS primeira_fonte,
                count(DISTINCT r.id) AS alvos,
                min(x.alvo_nome) AS alvo_nome,
                min(x.alvo_documento) AS alvo_documento,
                bool_or(x.meta->>'billable' = 'true') AS teve_billable,
                max(r.consultado_em) AS ultima
            {$base}
            GROUP BY l.id, l.user_id, l.status, l.origem, l.creditos_cobrados, l.created_at, l.processado_em, u.name, u.email
            ORDER BY max(r.consultado_em) DESC NULLS LAST, l.id DESC", $bind);

        $loteIds = array_map(fn ($r) => (int) $r->id, $registros);
        // "Com falha" escolhe QUAIS pedidos aparecem, não o que se conta dentro deles: com o filtro
        // nos desfechos, o pedido de 10 fontes com 1 falha leria "Falhou" em vez de falha parcial.
        $desfechos = $this->desfechosPorLote(array_diff_key($filtros, ['falha' => true]), $loteIds);
        $custos = $this->custoDoProvedor($loteIds);
        $estornos = $this->estornosPorLote($loteIds);
        $bonus = $this->bonusPorLote($loteIds);
        $internos = array_flip($this->lotesInternos($loteIds));
        $nacionais = $this->nacionais($registros);
        // Filtro de LINHA aberto: o que sobrou dentro do pedido não é o pedido inteiro.
        $recortado = array_filter(array_intersect_key($filtros, array_flip(['fonte', 'status', 'codigo'])), 'filled') !== []
            || ! empty($filtros['falha']);

        $itens = collect($registros)->map(fn ($r) => $this->montarCabecalho(
            $r,
            $desfechos[(int) $r->id] ?? [],
            $custos[(int) $r->id] ?? null,
            (float) ($estornos[(int) $r->id] ?? 0),
            $bonus[(int) $r->id] ?? null,
            isset($internos[(int) $r->id]),
            $nacionais[(int) $r->id] ?? null,
            $recortado,
        ));

        return new LengthAwarePaginator($this->comExecutores($itens), $total, $porPagina, $pagina, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);
    }

    /**
     * Marcos dos pedidos assíncronos da página. O fechamento do lote mede só o protocolo;
     * receber o documento e disponibilizá-lo ao cliente são dois marcos posteriores.
     */
    public function temposAssincronos(array $loteIds, ?string $fonte = null, ?\Illuminate\Support\Collection $linhas = null): \Illuminate\Support\Collection
    {
        if ($loteIds === []) {
            return collect();
        }

        $agora = CarbonImmutable::now('UTC');

        $pedidos = DB::table('certidao_pedidos as cp')
            ->join('consulta_lotes as l', 'l.id', '=', 'cp.consulta_lote_id')
            ->whereIn('cp.consulta_lote_id', $loteIds)
            ->when($linhas !== null, fn ($q) => $q->whereIn('cp.id', $linhas->pluck('pedido_id')->filter()->unique()->all()))
            ->orderBy('cp.id')
            ->get(['cp.id', 'cp.consulta_lote_id', 'cp.tipo', 'cp.estado', 'cp.alvo_documento', 'cp.solicitado_em',
                'cp.correlacao', 'cp.concluido_em', 'l.created_at as inicio', 'l.processado_em as protocolo']);

        // A Pesquisa Prévia tem protocolo/pagamento e resposta posteriores, em ledger próprio.
        // A fila Laravel ou o HTTP 202, sozinhos, não tornam uma fonte síncrona em três etapas.
        if (! filled($fonte) || $fonte === 'pesquisa_previa_bens') {
            $pesquisas = DB::table('pesquisa_previa_pedidos as pp')
                ->join('consulta_lotes as l', 'l.id', '=', 'pp.consulta_lote_id')
                ->leftJoin('consulta_resultados as r', function ($join) {
                    $join->on('r.consulta_lote_id', '=', 'pp.consulta_lote_id')->where(function ($alvo) {
                        $alvo->where(fn ($q) => $q->where('pp.referencia_tipo', 'cliente')->whereColumn('r.cliente_id', 'pp.referencia_id'))
                            ->orWhere(fn ($q) => $q->where('pp.referencia_tipo', 'participante')->whereColumn('r.participante_id', 'pp.referencia_id'))
                            ->orWhereRaw("r.resultado_dados->'pesquisa_previa_bens'->>'pedido_id' = pp.id::text");
                    });
                })
                ->whereIn('pp.consulta_lote_id', $loteIds)
                ->when($linhas !== null, fn ($q) => $q->whereIn('r.id', $linhas->where('fonte_chave', 'pesquisa_previa_bens')->pluck('resultado_id')->all()))
                ->where(fn ($q) => $q->where('pp.estado', '!=', PesquisaPreviaPedido::FALHA)->orWhereNotNull('pp.pago_em'))
                ->get(['pp.id', 'pp.consulta_lote_id', 'pp.estado', 'pp.documento', 'pp.pago_em', 'pp.respondido_em',
                    'l.created_at as inicio', DB::raw("r.resultado_dados->'pesquisa_previa_bens'->>'entregue_em' as entregue_em")])
                ->map(fn ($p) => (object) [
                    'id' => 'pesquisa-'.$p->id, 'consulta_lote_id' => $p->consulta_lote_id,
                    'tipo' => 'pesquisa_previa_bens', 'alvo_documento' => $p->documento, 'inicio' => $p->inicio,
                    'protocolo' => $p->pago_em, 'solicitado_em' => $p->pago_em, 'concluido_em' => $p->entregue_em,
                    'estado' => match ($p->estado) {
                        PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO => CertidaoPedido::BAIXADA,
                        PesquisaPreviaPedido::FALHA, PesquisaPreviaPedido::DIVERGENTE => CertidaoPedido::FALHOU,
                        default => CertidaoPedido::PROCESSANDO,
                    },
                    'correlacao' => json_encode(['medicao_entrega' => ['resultado_recebido_em' => $p->respondido_em]]),
                ]);
            $pedidos = $pedidos->concat($pesquisas);
        }

        $vendida = array_search($fonte, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true) ?: $fonte;
        $chaves = filled($vendida) ? ChavesDaFonte::de($vendida) : [];

        return $pedidos->filter(function ($pedido) use ($chaves) {
            if ($chaves !== [] && ! in_array($pedido->tipo, $chaves, true)) {
                return false;
            }
            $c = json_decode((string) $pedido->correlacao, true) ?: [];

            // Cotação/aceite ainda não são emissão. Recusa antes do ato não criou espera na origem.
            return ! in_array($pedido->estado, ['orcamento', 'aguarda_aprovacao', 'cancelado'], true)
                && ($c['certidao_fase'] ?? $c['vm_fase'] ?? null) !== 'recusado_sem_ato';
        })
            ->map(function ($pedido) use ($agora) {
                $correlacao = json_decode((string) $pedido->correlacao, true) ?: [];
                $data = fn ($valor) => filled($valor) ? CarbonImmutable::parse($valor, 'UTC') : null;
                $inicio = $data($pedido->inicio);
                $onr = in_array($pedido->tipo, ['registradores_certidao', 'registradores_matricula'], true);
                $assistido = isset($correlacao['aprovado_em'])
                    || $this->registry->get($pedido->tipo) instanceof FonteAtendimentoAssistido;
                $protocolando = $pedido->estado === 'cert_protocolando';
                $protocolo = $data($correlacao['certidao_protocolo_confirmado_em'] ?? $correlacao['protocolado_em']
                    ?? ($assistido || $protocolando ? null : ($onr ? $pedido->protocolo : $pedido->solicitado_em)));
                // Sem medição histórica do recebimento, não inventar que ele coincidiu com o repasse.
                $recebido = $data($correlacao['medicao_entrega']['pdf_validado_em']
                    ?? $correlacao['medicao_entrega']['resultado_recebido_em'] ?? null);
                $disponivel = $pedido->estado === CertidaoPedido::BAIXADA ? $data($pedido->concluido_em) : null;
                $aberto = in_array($pedido->estado, [...CertidaoPedido::ABERTOS, 'cert_preparando', 'cert_protocolando'], true);
                $resultadoRecebido = $recebido !== null || in_array($pedido->estado, [CertidaoPedido::DISPONIVEL, CertidaoPedido::BAIXADA], true);
                $etapa = function ($rotulo, $de, $ate, $espera, $contar = true) use ($agora, $aberto) {
                    $correndo = $contar && $de !== null && $ate === null && $aberto;
                    $fim = $ate ?? ($correndo ? $agora : null);

                    return (object) [
                        'rotulo' => $rotulo, 'inicio' => $de, 'fim' => $ate, 'em_andamento' => $correndo,
                        'ms' => $de !== null && $fim !== null && $fim->greaterThanOrEqualTo($de)
                            ? (int) $de->diffInMilliseconds($fim) : null,
                        'espera' => ! $aberto ? 'não medido' : $espera,
                    ];
                };

                return (object) [
                    'id' => $pedido->id, 'lote_id' => (int) $pedido->consulta_lote_id,
                    'fonte' => NomeFonte::de($pedido->tipo), 'documento' => $pedido->alvo_documento,
                    'inicio' => $inicio,
                    'etapas' => [
                        $etapa('Pedido', $inicio, $protocolo, 'aguardando protocolo', ! $resultadoRecebido),
                        $etapa('Resultado', $protocolo, $recebido, $resultadoRecebido ? 'recebido · tempo não medido' : 'aguardando pedido', ! $resultadoRecebido),
                        $etapa('Repasse', $recebido, $disponivel, $resultadoRecebido ? 'disponibilizando · tempo não medido' : 'aguardando resultado'),
                    ],
                ];
            })->groupBy('lote_id');
    }

    /**
     * As linhas de fonte, uma por fonte de cada alvo — o miolo que abre dentro do lote.
     *
     * 🔴 `$loteIds` não é opcional na prática: a tela SEMPRE passa os lotes da página. Sem ele a
     * consulta varre o histórico inteiro, que é exatamente o custo que a paginação por lote
     * existe para evitar. O parâmetro nulo serve à leitura de teste e a comandos pontuais.
     *
     * @param  array<string, mixed>  $filtros  user, lote, fonte, status, codigo, de, ate, q
     * @param  list<int>|null  $loteIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function linhasDosLotes(array $filtros, ?array $loteIds = null): \Illuminate\Support\Collection
    {
        if ($loteIds !== null && $loteIds === []) {
            return collect();
        }

        [$base, $bind] = $this->montarBase($filtros);
        $recorte = $loteIds === null ? '' : ' AND l.id IN ('.implode(',', array_map('intval', $loteIds)).')';

        $registros = DB::select("
            SELECT
                r.id AS resultado_id,
                r.consulta_lote_id AS lote_id,
                r.consultado_em,
                r.status AS linha_status,
                pedido.id AS pedido_id,
                r.error_message,
                l.user_id,
                u.name AS user_nome,
                u.email AS user_email,
                f.chave AS fonte_chave,
                x.codigo,
                x.status,
                x.regioes,
                x.alvo_documento,
                x.alvo_nome,
                x.meta->>'billable' AS billable,
                x.meta->>'preco' AS preco_cobrado,
                x.meta->>'em' AS fonte_em,
                (x.erro IS NOT NULL) AS tem_erro,
                x.erro->>'mensagem' AS erro_mensagem,
                r.resultado_dados->f.chave->>'mensagem' AS bloco_mensagem,
                (SELECT count(*) FROM jsonb_object_keys(
                    CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_erro') = 'object'
                         THEN r.resultado_dados->'_fontes_erro' ELSE '{}'::jsonb END)) AS erros_no_alvo,
                x.erro->>'origem' AS erro_origem,
                (x.erro->>'tentativas')::int AS tentativas,
                x.meta->'backfill'->>'em' AS reexecucao_em,
                x.meta->'backfill'->>'motivo' AS reexecucao_motivo,
                x.meta->'backfill'->>'status_anterior' AS reexecucao_status_anterior,
                (x.meta->'backfill'->>'codigo_anterior')::int AS reexecucao_codigo_anterior,
                l.fontes_selecionadas
            {$base}{$recorte}
            ORDER BY r.consultado_em DESC NULLS LAST, r.id DESC, f.chave", $bind);

        $linhas = TrilhaCadeiaDominial::detalhar(collect($registros)->map(fn ($r) => $this->montarLinha($r)));

        return $this->atribuirCusto($linhas);
    }

    /**
     * Põe em cada linha o que o FORNECEDOR faturou por aquela fonte, quando dá para atribuir.
     *
     * 🔴 `provedor_custos` não guarda o alvo — a chave que existe é (lote, fonte). Num lote de um
     * alvo isso é exato; num lote de vários, a mesma fonte gerou N chamadas e não há como dizer
     * qual linha levou qual real. Aí a linha fica em `null` (a tela mostra "—") e o número honesto
     * aparece no cabeçalho do lote, que soma tudo. Ratear por igual inventaria precisão que o
     * ledger não tem, e é exatamente o tipo de número que alguém levaria para uma conversa com o
     * provedor.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $linhas
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function atribuirCusto(\Illuminate\Support\Collection $linhas): \Illuminate\Support\Collection
    {
        $custos = $this->custoDoProvedor($linhas->pluck('lote_id')->unique()->values()->all());
        $tempos = $this->tempoDasChamadas($linhas->pluck('lote_id')->unique()->values()->all());

        // Quantas linhas disputam o mesmo par (lote, fonte). Uma só → atribuição exata.
        $disputa = $linhas->countBy(fn ($l) => $l->lote_id.'|'.$l->fonte_chave);

        foreach ($linhas as $linha) {
            $doPar = $custos[$linha->lote_id]['por_fonte'][$linha->fonte_chave] ?? null;

            $exato = $doPar !== null && $disputa[$linha->lote_id.'|'.$linha->fonte_chave] === 1;

            $linha->custo = $exato ? round($doPar['soma'], 2) : null;
            $linha->custo_chamadas = $exato ? $doPar['chamadas'] : null;
            // A sequência só diz algo quando houve MAIS DE UMA chamada: uma só já está na coluna
            // Código, e repeti-la ali viraria ruído em toda linha da tela.
            $linha->codigos_chamadas = $exato && count($doPar['codigos']) > 1 ? $doPar['codigos'] : null;
            $linha->chamadas_rotulos = $linha->codigos_chamadas !== null
                ? CodigoDesfecho::sequencia($doPar['detalhe']) : null;

            // Tempo pela MESMA regra do custo: `fonte_chamadas` também só tem (lote, fonte). Num lote
            // de vários alvos a linha fica `null` em vez de ratear.
            $tempoDoPar = $tempos[$linha->lote_id][$linha->fonte_chave] ?? null;
            $linha->tempo_ms = $tempoDoPar !== null && $disputa[$linha->lote_id.'|'.$linha->fonte_chave] === 1
                ? $tempoDoPar
                : null;
        }

        return $linhas;
    }

    /**
     * Quanto as chamadas de cada (lote, fonte) somaram em `fonte_chamadas` — medido só a partir de
     * 2026-09-25, quando a tabela nasceu.
     *
     * @param  list<int>  $loteIds
     * @return array<int, array<string, int>>
     */
    private function tempoDasChamadas(array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        $porLote = [];

        foreach (DB::table('fonte_chamadas')
            ->selectRaw('consulta_lote_id, fonte_chave, SUM(duracao_ms) AS soma')
            ->whereIn('consulta_lote_id', $loteIds)
            ->whereNotNull('fonte_chave')
            ->groupBy('consulta_lote_id', 'fonte_chave')
            ->get() as $linha) {
            $porLote[(int) $linha->consulta_lote_id][$linha->fonte_chave] = (int) $linha->soma;
        }

        return $porLote;
    }

    /**
     * Quantas fontes de cada desfecho em cada lote da página — a quebra que o cabeçalho mostra
     * fechado ("7 sucesso · 2 nada consta · 1 falha").
     *
     * Consulta própria em vez de `count(*) FILTER` no agregado do lote porque o vocabulário de
     * status é aberto: fonte nova que devolva desfecho ainda não previsto aparece aqui sozinha,
     * em vez de sumir numa coluna que ninguém lembrou de somar.
     *
     * @param  list<int>  $loteIds
     * @return array<int, array<string, int>>
     */
    private function desfechosPorLote(array $filtros, array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        [$base, $bind] = $this->montarBase($filtros);
        $lista = implode(',', array_map('intval', $loteIds));

        // `coalesce(..., 'sucesso')` repete a inferência de `montarLinha()`: o histórico anterior
        // ao `_fontes_meta` não gravou status, e um resultado persistido só existe porque a
        // origem respondeu. Sem isto o cabeçalho contaria essas fontes como desfecho vazio.
        $registros = DB::select("
            SELECT l.id AS lote_id, coalesce(x.status, 'sucesso') AS status, count(*) AS n
            {$base} AND l.id IN ({$lista})
            GROUP BY l.id, coalesce(x.status, 'sucesso')", $bind);

        $porLote = [];
        foreach ($registros as $r) {
            $porLote[(int) $r->lote_id][(string) $r->status] = (int) $r->n;
        }

        foreach ($porLote as $lote => $contagem) {
            uksort($contagem, fn ($a, $b) => $this->pesoDesfecho($a) <=> $this->pesoDesfecho($b));
            $porLote[$lote] = $contagem;
        }

        return $porLote;
    }

    /** Ordem de leitura do cabeçalho: o que deu certo primeiro, a falha nossa por último. */
    private function pesoDesfecho(string $status): int
    {
        $posicao = array_search($status, self::ORDEM_DESFECHO, true);

        return $posicao === false ? count(self::ORDEM_DESFECHO) : $posicao;
    }

    /**
     * @param  array{total: float, por_fonte: array<string, array{soma: float, chamadas: int}>}|null  $custos
     *                                                                                                         linhas de `provedor_custos` deste lote; `null` = nenhuma
     * @param  float  $estornado  o que voltou para o cliente (`credit_transactions`)
     * @param  float|null  $bonus  quanto do cobrado líquido saiu de saldo promocional; `null` =
     *                             débito sem rateio no ledger (receita não medida)
     * @param  bool  $interna  lote de conta nossa (`lotesInternos()`): sem margem, fica fora do dinheiro
     * @param  object|null  $nacional  o item de `TrilhaBuscaNacional::dosLotes()` deste lote
     * @param  bool  $recortado  há filtro de linha (fonte, resultado, código): a contagem é do recorte
     */
    private function montarCabecalho(object $r, array $desfechos, ?array $custos, float $estornado, ?float $bonus, bool $interna = false, ?object $nacional = null, bool $recortado = false): object
    {
        $alvos = (int) $r->alvos;
        if ($nacional !== null) {
            $nacional->recortado = $recortado;
            $nacional->responderam = array_sum(array_intersect_key($desfechos, array_flip(self::RESPONDEU)));
        }

        // 🔴 `creditos_cobrados` é o BRUTO da abertura do lote: não desconta o estorno por fonte
        // que não entregou. A regra é a mesma do `ExtratoConsumoService`, que já lê o ledger em vez
        // desta coluna justamente por isso. No lote 570 o bruto dizia R$ 0,44 sobre R$ 0,24 que o
        // cliente de fato pagou — e a margem saía R$ 0,20 acima da verdade.
        $cobrado = round((float) $r->creditos_cobrados - $estornado, 2);

        // 🔴 Custo ZERO não é custo BARATO — quase sempre é custo AINDA NÃO MEDIDO (mesma regra do
        // `MargemFonteService`). Publicar zero aqui inverteria o defeito que esta correção existe
        // para consertar: em vez de margem falsamente negativa, margem falsamente cheia. O lote só
        // é medido quando tem linha no ledger, OU quando nenhuma fonte dele foi faturada pela
        // origem — aí o zero é real, e é o caso do pedido só de fontes gratuitas.
        $medido = $custos !== null || ! (bool) $r->teve_billable;
        $custo = $custos !== null ? round($custos['total'], 2) : 0.0;

        // 🔴 Cobrado NÃO é receita. Consulta paga com saldo de trial, ajuste do admin ou saldo do
        // plano não trouxe dinheiro nenhum — e a margem mostrava lucro nela. Receita é só a parte
        // do débito que veio do Mercado Pago (`RateioPromocional`). Lote sem débito rateado no
        // ledger fica "não medido", pela mesma razão do custo: zero inventado mente.
        if ($cobrado == 0.0) {
            $bonus ??= 0.0;
        }
        $receita = $bonus !== null ? round($cobrado - $bonus, 2) : null;

        return (object) [
            'id' => (int) $r->id,
            'user_id' => (int) $r->user_id,
            'user_nome' => $r->user_nome,
            'user_email' => $r->user_email,
            'status' => $r->status,
            // Cadeia dominial: o lote nasce concluído e o estado é do pedido (orçamento, aprovação, pagamento).
            'status_label' => TrilhaCadeiaDominial::rotulo($r->cadeia_estado ?? null)
                ?? (((bool) $r->aguardando_emissao || ($desfechos['em_emissao'] ?? 0) > 0) ? 'Aguardando emissão' : $r->status),
            'origem' => $r->origem,
            'tela' => $this->telaDe($r),
            // O que foi pedido, quando tem nome: o produto (busca nacional) ou a única fonte do
            // pedido. Sob filtro de linha sobra uma fonte de um pedido maior, e o nome mentiria.
            'produto' => match (true) {
                $nacional !== null => TrilhaBuscaNacional::PRODUTO,
                ! $recortado && (int) $r->fontes_distintas === 1 => NomeFonte::de($r->primeira_fonte),
                default => null,
            },
            'nacional' => $nacional,
            'alvos' => $alvos,
            // O alvo só identifica o pedido quando ele tem UM: com dois, o `min()` devolveria o
            // primeiro em ordem alfabética passando por "o alvo do lote", que é mentira.
            'alvo_nome' => $alvos === 1 ? $r->alvo_nome : null,
            'alvo_documento' => $alvos === 1 ? $r->alvo_documento : null,
            'fontes' => (int) $r->fontes,
            'desfechos' => $desfechos,
            'custo' => $medido ? $custo : null,
            'custo_medido' => $medido,
            'custo_falha' => round((float) ($custos['falha'] ?? 0), 2),
            'maior_custo' => $this->maiorCusto($custos),
            'cobrado' => $cobrado,
            'estornado' => $estornado,
            'bonus' => $bonus,
            'receita' => $receita,
            'interna' => $interna,
            'margem' => ! $interna && $medido && $receita !== null ? round($receita - $custo, 2) : null,
            'ultima' => $r->ultima ? \Illuminate\Support\Carbon::parse($r->ultima) : null,
            // Quando o pedido nasceu — a coluna "Quando" da trilha (redesenho de 21/10/2026).
            'criado_em' => $r->lote_criado_em ? \Illuminate\Support\Carbon::parse($r->lote_criado_em) : null,
            // Do pedido ao fechamento do lote — existe para trás, porque as duas datas sempre foram
            // gravadas. Lote em andamento fica `null`: medir até "agora" seria um número que muda
            // a cada recarga. Fonte de duas etapas fecha o lote no protocolo, então isto é a espera
            // da tela; a entrega do documento está em /app/admin/fontes/tempos.
            'duracao_ms' => ($r->lote_criado_em && $r->lote_processado_em)
                ? max(0, (int) \Illuminate\Support\Carbon::parse($r->lote_criado_em)
                    ->diffInMilliseconds(\Illuminate\Support\Carbon::parse($r->lote_processado_em)))
                : null,
        ];
    }

    /**
     * As buscas processuais nacionais da página, com o que foi pedido e nunca rodou.
     *
     * @param  list<object>  $registros
     * @return array<int, object>
     */
    private function nacionais(array $registros): array
    {
        $pedidas = [];
        $abertos = [];
        foreach ($registros as $r) {
            $fontes = json_decode((string) $r->resumo_nacional_fontes, true);
            if (! is_array($fontes) || ! TrilhaBuscaNacional::ehNacional($r->resumo_api_slug, $fontes !== [])) {
                continue;
            }
            $pedidas[(int) $r->id] = array_values(array_map('strval', $fontes));
            $abertos[(int) $r->id] = in_array($r->status, self::STATUS_EM_VOO, true);
        }

        return $this->buscaNacional->dosLotes($pedidas, $abertos);
    }

    /**
     * A fonte que concentrou o gasto do pedido (metade ou mais, de R$ 1,00 para cima) — o "foi tudo
     * TJBA" que só aparecia abrindo o pedido e procurando no meio de 70 fontes.
     *
     * @param  array{total: float, por_fonte: array<string, array{soma: float, chamadas: int}>}|null  $custos
     */
    private function maiorCusto(?array $custos): ?object
    {
        if ($custos === null || $custos['total'] < 1 || count($custos['por_fonte']) < 2) {
            return null;
        }
        $somas = array_map(fn (array $f) => $f['soma'], $custos['por_fonte']);
        arsort($somas);
        $pct = (int) round(reset($somas) / $custos['total'] * 100);

        return $pct < 50 ? null : (object) ['nome' => NomeFonte::de((string) array_key_first($somas)), 'custo' => round(reset($somas), 2), 'pct' => $pct];
    }

    /**
     * O dinheiro dos dois lados do mesmo recorte: o que a OficialData PAGOU aos provedores
     * (`provedor_custos`, o ledger do que o fornecedor faturou) e o que o cliente pagou de fato.
     *
     * 🔴 **O custo NÃO sai de `_fontes_meta.custo`.** Aquele campo é `Fonte::custoCreditos()` — o
     * preço de TABELA da fonte, escrito por `PersistenciaCnpj` para a trilha ter o desfecho por
     * fonte. Lê-lo como custo de provedor punha preço de venda na coluna "custo provedor": o lote
     * 570 anunciava R$ 2,00 (2 × R$ 1,00 de tabela) contra R$ 0,24 que a InfoSimples faturou, e a
     * margem saía −R$ 1,56 sobre uma operação de margem zero. Custo de provedor tem UM lugar, e é
     * o ledger — a mesma fonte que `MargemFonteService` já usava.
     *
     * 🔴 O cobrado é por LOTE, não por linha: o débito acontece uma vez, no pedido inteiro. Com
     * filtro de fonte aberto o número segue sendo o do lote inteiro — por isso a tela diz
     * "cobrado nos N lote(s)", e não "cobrado nestas linhas". E é LÍQUIDO: o estorno por fonte que
     * não entregou volta para o cliente e não pode continuar contado como receita.
     */
    public function resumo(array $filtros, ?array $alvosPorLote = null): object
    {
        $alvosPorLote ??= $this->alvosPorLote($filtros);
        $todos = array_keys($alvosPorLote);

        // 🔴 Dinheiro é só de CLIENTE — regra do `/app/admin`. Teste nosso não traz receita e
        // queimava custo de provedor: em 18/10/2026, 463 dos 603 lotes eram internos e a margem da
        // faixa caía para R$ 43. O uso interno segue nas contagens e sai à parte, em `custo_interno`.
        $internos = $this->lotesInternos($todos);
        $ids = array_values(array_diff($todos, $internos));

        $custos = $this->custoDoProvedor($ids);
        $custoTotal = round(array_sum(array_column($custos, 'total')), 2);
        $custoInterno = round(array_sum(array_column($this->custoDoProvedor($internos), 'total')), 2);
        $estornos = $this->estornosPorLote($ids);

        // Receita = cobrado − bônus. Lote que cobrou e não tem débito rateado no ledger fica de
        // fora da receita e é CONTADO, para a tela dizer que a receita está subestimada.
        $bonusPorLote = $this->bonusPorLote($ids);
        $cobradoPorLote = $ids === [] ? [] : DB::table('consulta_lotes')->whereIn('id', $ids)
            ->pluck('creditos_cobrados', 'id')->map(fn ($v) => (float) $v)->all();
        $cobradoTotal = round(array_sum($cobradoPorLote) - array_sum($estornos), 2);
        $bonusTotal = 0.0;
        $receitaTotal = 0.0;
        $semReceita = 0;
        foreach ($cobradoPorLote as $id => $bruto) {
            $liquido = round($bruto - (float) ($estornos[$id] ?? 0), 2);
            if ($liquido == 0.0) {
                continue;
            }
            if (! array_key_exists($id, $bonusPorLote) || $bonusPorLote[$id] === null) {
                $semReceita++;

                continue;
            }
            $bonusTotal += $bonusPorLote[$id];
            $receitaTotal += $liquido - $bonusPorLote[$id];
        }
        $receitaTotal = round($receitaTotal, 2);

        // Quantos lotes do recorte queimaram chamada faturada e não têm linha no ledger. Enquanto
        // for > 0 o custo está SUBESTIMADO, e a tela precisa dizer isso — margem cheia por falta de
        // medição é a mentira mais convincente que uma tela de dinheiro pode contar.
        $semCusto = $ids === [] ? 0 : (int) (DB::selectOne('
            SELECT count(*) AS n FROM (
                SELECT r.consulta_lote_id AS lote
                FROM consulta_resultados r
                CROSS JOIN LATERAL jsonb_each(
                    CASE WHEN jsonb_typeof(r.resultado_dados->\'_fontes_meta\') = \'object\'
                         THEN r.resultado_dados->\'_fontes_meta\' ELSE \'{}\'::jsonb END) AS m(chave, meta)
                WHERE r.consulta_lote_id IN ('.implode(',', $ids).')
                  AND meta->>\'billable\' = \'true\'
                  AND NOT EXISTS (
                      SELECT 1 FROM provedor_custos pc WHERE pc.consulta_lote_id = r.consulta_lote_id
                  )
                GROUP BY r.consulta_lote_id
            ) faturados')->n ?? 0);

        return (object) [
            'custo' => $custoTotal,
            'custo_medido' => $semCusto === 0,
            'lotes_sem_custo' => $semCusto,
            'cobrado' => $cobradoTotal,
            'bonus' => round($bonusTotal, 2),
            'receita' => $receitaTotal,
            'receita_medida' => $semReceita === 0,
            'lotes_sem_receita' => $semReceita,
            'margem' => round($receitaTotal - $custoTotal, 2),
            'lotes_internos' => count($internos),
            'custo_interno' => $custoInterno,
            'lotes' => count($todos),
            'alvos' => (int) array_sum($alvosPorLote),
        ];
    }

    /**
     * Lotes de conta interna (`AuditoriaReceitaService::usuariosInternos()`) ou de smoke. O lote é
     * cobrado do DONO da conta, então é ele — não o assento que clicou — quem decide.
     *
     * @param  list<int>  $loteIds
     * @return list<int>
     */
    private function lotesInternos(array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        return DB::table('consulta_lotes')->whereIn('id', $loteIds)
            ->where(fn ($q) => $q->where('origem', 'smoke')
                ->orWhereIn('user_id', $this->auditoria->usuariosInternos()))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * O que os fornecedores faturaram em cada lote, do ledger `provedor_custos`.
     *
     * ⚠️ **`consulta_lote_id` só passou a ser preenchido em 2026-09-08** (`ProcessarConsultaJob`
     * marca o contexto no `RegistroCustoProvedor`). Lote anterior a isso não tem linha aqui e volta
     * ausente — quem chama distingue "custou zero" de "não medido" e a tela DIZ qual dos dois é.
     *
     * @param  list<int>  $loteIds
     * @return array<int, array{total: float, por_fonte: array<string, array{soma: float, chamadas: int}>}>
     */
    private function custoDoProvedor(array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        $linhas = DB::table('provedor_custos')
            ->selectRaw('consulta_lote_id, fonte_chave, SUM(custo_reais) AS soma, COUNT(*) AS chamadas,'
                // Pago por chamada que não entregou nada: no lote 1170, R$ 8,96 de R$ 10,67.
                ." COALESCE(SUM(custo_reais) FILTER (WHERE status IN ('retry', 'fatal')), 0) AS falha,"
                ." json_agg(json_build_object('code', code, 'status', status) ORDER BY created_at, id) AS detalhe,"
                // Um código por chamada, na ordem do RELÓGIO e não do id: a sequência conta a
                // história ("607 depois 200"), e trocar a ordem inverteria o sentido dela.
                .' array_agg(code ORDER BY created_at, id) AS codigos')
            ->whereIn('consulta_lote_id', $loteIds)
            ->groupBy('consulta_lote_id', 'fonte_chave')
            ->get();

        $out = [];
        foreach ($linhas as $linha) {
            $lote = (int) $linha->consulta_lote_id;
            $out[$lote]['total'] = ($out[$lote]['total'] ?? 0) + (float) $linha->soma;
            $out[$lote]['falha'] = ($out[$lote]['falha'] ?? 0) + (float) $linha->falha;

            // Chamada de slug fora do catálogo (probe de descoberta) entra no total do lote e não
            // tem fonte para atribuir. Some do rateio por fonte, nunca do dinheiro.
            if ($linha->fonte_chave !== null) {
                $out[$lote]['por_fonte'][(string) $linha->fonte_chave] = [
                    'soma' => (float) $linha->soma,
                    'chamadas' => (int) $linha->chamadas,
                    'codigos' => $this->codigosDoAgregado($linha->codigos ?? null),
                    'detalhe' => array_map(fn (array $c) => [
                        'code' => isset($c['code']) ? (int) $c['code'] : null,
                        'status' => $c['status'] ?? null,
                    ], (array) json_decode((string) $linha->detalhe, true)),
                ];
            }
        }

        foreach ($out as $lote => $dados) {
            $out[$lote] = ['total' => $dados['total'], 'falha' => $dados['falha'], 'por_fonte' => $dados['por_fonte'] ?? []];
        }

        return $out;
    }

    /**
     * O que voltou para o cliente em cada lote. O débito de abertura NÃO preenche `source_id`
     * (por isso a receita continua saindo de `consulta_lotes`), mas o estorno preenche — é o único
     * jeito exato de descontar a fonte que cobrou e não entregou.
     *
     * @param  list<int>  $loteIds
     * @return array<int, float>
     */
    /**
     * Quanto do cobrado líquido de cada lote saiu de saldo PROMOCIONAL (trial, ajuste, plano),
     * lido de `credit_transactions.valor_promocional` — débito menos o que o estorno devolveu.
     *
     * Duas pernas de débito: a consulta avulsa debita contra o LOTE (`consulta_lote`), e o
     * monitoramento de CNPJ debita contra a `MonitoramentoConsulta` (`monitoramento_assinatura`),
     * que só depois aponta o lote em `consulta_lote_id`. O estorno das duas é `consulta_refund`
     * contra o lote. Sem a segunda perna todo lote de monitoramento ficava "não medido".
     *
     * `null` quando o lote tem lançamento sem rateio ou não tem débito amarrado: aí não dá para
     * separar receita de bônus, e quem chama trata como "não medido".
     *
     * @param  list<int>  $loteIds
     * @return array<int, float|null>
     */
    private function bonusPorLote(array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        $ids = implode(',', array_map('intval', $loteIds));

        return collect(DB::select("
            SELECT lote_id,
                   -SUM(valor_promocional) AS bonus,
                   COUNT(*) FILTER (WHERE amount < 0) AS debitos,
                   COUNT(*) - COUNT(valor_promocional) AS sem_rateio
            FROM (
                SELECT t.source_id AS lote_id, t.amount, t.valor_promocional
                FROM credit_transactions t
                WHERE t.source_type = ? AND t.type IN ('consulta_lote', 'consulta_refund')
                  AND t.source_id IN ({$ids})
                UNION ALL
                SELECT mc.consulta_lote_id, t.amount, t.valor_promocional
                FROM credit_transactions t
                JOIN monitoramento_consultas mc ON mc.id = t.source_id
                WHERE t.source_type = ? AND t.type = 'monitoramento_assinatura'
                  AND mc.consulta_lote_id IN ({$ids})
            ) pernas
            GROUP BY lote_id", [\App\Models\ConsultaLote::class, \App\Models\MonitoramentoConsulta::class]))
            ->mapWithKeys(fn ($r) => [(int) $r->lote_id => ((int) $r->debitos > 0 && (int) $r->sem_rateio === 0)
                ? round((float) $r->bonus, 2) : null])
            ->all();
    }

    private function estornosPorLote(array $loteIds): array
    {
        if ($loteIds === []) {
            return [];
        }

        return DB::table('credit_transactions')
            ->selectRaw('source_id, SUM(amount) AS total')
            ->where('source_type', \App\Models\ConsultaLote::class)
            ->where('type', 'consulta_refund')
            ->whereIn('source_id', $loteIds)
            ->groupBy('source_id')
            ->pluck('total', 'source_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /**
     * Os lotes que já cobraram e ainda não fecharam, com quantos alvos saíram de quantos.
     *
     * É o antídoto do "não consta na trilha": o crédito sai no pedido, a linha nasce no fim de
     * cada alvo. Um lote de 15 alvos leva minutos, e nesse intervalo a tabela de baixo está
     * legitimamente vazia. Aqui o operador vê o pedido existindo, andando e quanto custou.
     *
     * @param  array<string, mixed>  $filtros  user, lote
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function emAndamento(array $filtros, int $limite = 20): \Illuminate\Support\Collection
    {
        $where = ['l.status IN (\'pendente\', \'processando\')'];
        $bind = [];

        if (filled($filtros['user'] ?? null)) {
            $where[] = $this->filtroUsuarioSql((string) ($filtros['escopo'] ?? self::ESCOPO_CONTA));
            $bind['user'] = (int) $filtros['user'];
        }
        if (filled($filtros['lote'] ?? null)) {
            $where[] = 'l.id = :lote';
            $bind['lote'] = (int) $filtros['lote'];
        }

        if (($filtros['origem'] ?? null) === ConsultaLote::ORIGEM_API) {
            $where[] = 'l.origem = :origem';
            $bind['origem'] = ConsultaLote::ORIGEM_API;
        }

        $filtro = implode(' AND ', $where);

        $registros = DB::select("
            SELECT
                l.id, l.user_id, l.status, l.total_participantes, l.creditos_cobrados,
                l.created_at, l.fontes_selecionadas, l.origem,
                l.resultado_resumo->>'modo' AS resumo_modo,
                l.resultado_resumo->>'tier' AS resumo_tier,
                l.resultado_resumo->>'api_slug' AS resumo_api_slug,
                (l.resultado_resumo->'busca_nacional') IS NOT NULL AS tem_nacional,
                EXISTS (SELECT 1 FROM monitoramento_consultas mc WHERE mc.consulta_lote_id = l.id) AS eh_monitoramento,
                u.name AS user_nome, u.email AS user_email,
                (SELECT count(*) FROM consulta_resultados r WHERE r.consulta_lote_id = l.id) AS concluidos
            FROM consulta_lotes l
            JOIN users u ON u.id = l.user_id
            WHERE {$filtro}
            ORDER BY l.created_at DESC
            LIMIT {$limite}", $bind);

        return $this->comExecutores(collect($registros)->map(function (object $r) {
            $fontes = json_decode((string) $r->fontes_selecionadas, true);
            $total = max((int) $r->total_participantes, 0);
            $concluidos = (int) $r->concluidos;
            $criado = \Illuminate\Support\Carbon::parse($r->created_at);

            return (object) [
                'id' => (int) $r->id,
                'user_id' => (int) $r->user_id,
                'user_nome' => $r->user_nome,
                'user_email' => $r->user_email,
                'status' => $r->status,
                'tela' => $this->telaDe($r),
                'produto' => TrilhaBuscaNacional::ehNacional($r->resumo_api_slug, (bool) $r->tem_nacional) ? TrilhaBuscaNacional::PRODUTO : null,
                'total' => $total,
                'concluidos' => $concluidos,
                'percentual' => $total > 0 ? (int) round($concluidos / $total * 100) : 0,
                'fontes' => is_array($fontes) ? count($fontes) : 0,
                'cobrado' => (float) $r->creditos_cobrados,
                'criado_em' => $criado,
                'minutos' => (int) $criado->diffInMinutes(now()),
            ];
        }));
    }

    /** Se o lote é disparo de monitoramento — decide a aba de um link direto para ele. */
    /**
     * Os disparos (lotes de monitoramento) de uma página de assinaturas, já com o cabeçalho completo
     * de `lotes()` — o miolo que abre dentro de cada assinatura (redesenho de 21/10/2026). E os
     * disparos que não ligam a assinatura nenhuma, que sem linha própria sumiriam da tela.
     *
     * @param  list<int>  $assinaturaIds
     * @return array{por_assinatura: \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, object>>, sem_assinatura: \Illuminate\Support\Collection<int, object>}
     */
    public function disparosDasAssinaturas(array $filtros, array $assinaturaIds): array
    {
        // O que é do DISPARO recorta os disparos; a busca por alvo já recortou as assinaturas.
        $doDisparo = array_intersect_key($filtros, array_flip(['user', 'escopo', 'fonte', 'status', 'codigo', 'de', 'ate', 'lote']))
            + ['tipo_lote' => self::LOTE_MONITORAMENTO];

        $mapa = $assinaturaIds === [] ? collect() : DB::table('monitoramento_consultas')
            ->whereIn('assinatura_id', $assinaturaIds)->whereNotNull('consulta_lote_id')
            ->get(['consulta_lote_id', 'assinatura_id']);
        $porAssinatura = collect();
        if ($mapa->isNotEmpty()) {
            $lotes = collect($this->lotes($doDisparo + ['lote_ids' => $mapa->pluck('consulta_lote_id')->all()], 500, 1)->items())->keyBy('id');
            $porAssinatura = $mapa->groupBy('assinatura_id')->map(fn ($linhas) => $linhas->pluck('consulta_lote_id')->unique()
                ->map(fn ($id) => $lotes->get((int) $id))->filter()->sortByDesc(fn ($l) => $l->criado_em)->values());
        }

        $orfaos = DB::table('consulta_lotes as l')->whereRaw(self::LOTE_DE_MONITORAMENTO_SQL)
            ->whereNotExists(fn ($q) => $q->from('monitoramento_consultas as mc')->whereColumn('mc.consulta_lote_id', 'l.id')->whereNotNull('mc.assinatura_id'))
            ->pluck('l.id')->all();
        $semAssinatura = $orfaos === [] ? collect() : collect($this->lotes($doDisparo + ['lote_ids' => $orfaos], 25, 1)->items());

        return ['por_assinatura' => $porAssinatura, 'sem_assinatura' => $semAssinatura];
    }

    /**
     * As assinaturas com algum disparo que passa no filtro de resultado ou código — `null` quando
     * nenhum dos dois está marcado (aí a lista não se recorta pelos disparos).
     *
     * @return list<int>|null
     */
    public function assinaturasComDisparo(array $filtros): ?array
    {
        if (! filled($filtros['status'] ?? null) && ! filled($filtros['codigo'] ?? null)) {
            return null;
        }
        [$base, $bind] = $this->montarBase(['tipo_lote' => self::LOTE_MONITORAMENTO] + $filtros);
        $lotes = array_map(fn ($r) => (int) $r->id, DB::select("SELECT DISTINCT l.id {$base}", $bind));

        return $lotes === [] ? [] : DB::table('monitoramento_consultas')->whereIn('consulta_lote_id', $lotes)
            ->whereNotNull('assinatura_id')->distinct()->orderBy('assinatura_id')->pluck('assinatura_id')
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    /** A assinatura de um disparo — o link direto `?lote=` abre ela. */
    public function assinaturaDoLote(int $loteId): ?int
    {
        $id = DB::table('monitoramento_consultas')->where('consulta_lote_id', $loteId)->whereNotNull('assinatura_id')->value('assinatura_id');

        return $id !== null ? (int) $id : null;
    }

    public function loteDeMonitoramento(int $loteId): bool
    {
        return DB::table('consulta_lotes as l')->where('l.id', $loteId)
            ->whereRaw(self::LOTE_DE_MONITORAMENTO_SQL)->exists();
    }

    /**
     * De que tela (ou API/monitoramento) saiu o pedido — ver `TelaOrigemConsulta`. Lote de antes
     * do registro, sem sinal nenhum, diz isso em vez de chutar.
     */
    private function telaDe(object $r): string
    {
        return \App\Support\TelaOrigemConsulta::rotulo($r->origem, [
            'monitoramento' => (bool) ($r->eh_monitoramento ?? false),
            'modo' => $r->resumo_modo ?? null,
            'tier' => $r->resumo_tier ?? null,
        ]) ?? 'tela não registrada';
    }

    /**
     * TODA pessoa do sistema, com a conta a que pertence e quantos lotes respondeu.
     *
     * 🔴 Antes esta lista era montada a partir da EVIDÊNCIA (donos e executores históricos), e
     * assento que nunca consultou não existia no seletor. Para o operador, "não aparece" é
     * indistinguível de "não usou" e de "a trilha quebrou" — e foi o que aconteceu: de 11 pessoas
     * de duas contas do mesmo escritório, 8 sumiam da tela. Quem nunca consultou aparece com
     * ZERO, que é uma resposta; ausência não é.
     *
     * `LEFT JOIN` de propósito nos dois lados: pessoa sem conta e pessoa sem lote continuam na
     * lista.
     */
    public function usuariosDaTrilha(): \Illuminate\Support\Collection
    {
        $autores = $this->autoresSql();

        return collect(DB::select("
            SELECT u.id, u.name, u.email,
                   conta.id AS conta_id,
                   conta.owner_user_id AS dono_id,
                   dono.email AS dono_email,
                   (conta.owner_user_id = u.id) AS eh_dono,
                   count(DISTINCT v.lote_id) AS lotes
            FROM users u
            LEFT JOIN account_members vinculo ON vinculo.user_id = u.id
            LEFT JOIN accounts conta ON conta.id = vinculo.account_id
            LEFT JOIN users dono ON dono.id = conta.owner_user_id
            LEFT JOIN (SELECT id AS lote_id, user_id AS actor_user_id FROM consulta_lotes
                       UNION {$autores}) v ON v.actor_user_id = u.id
            GROUP BY u.id, u.name, u.email, conta.id, conta.owner_user_id, dono.email
            ORDER BY coalesce(dono.email, u.email), (conta.owner_user_id = u.id) DESC, u.email"));
    }

    private function autoresSql(): string
    {
        $tipo = DB::getPdo()->quote(\App\Models\ConsultaLote::class);

        return "SELECT t.source_id AS lote_id, t.actor_user_id
            FROM credit_transactions t JOIN consulta_lotes origem ON origem.id = t.source_id AND origem.user_id = t.user_id
            WHERE t.source_type = {$tipo} AND t.actor_user_id IS NOT NULL
            UNION
            SELECT a.subject_id AS lote_id, a.actor_user_id
            FROM account_activity_logs a
            JOIN accounts conta ON conta.id = a.account_id
            JOIN consulta_lotes origem ON origem.id = a.subject_id AND origem.user_id = conta.owner_user_id
            WHERE a.subject_type = {$tipo} AND a.acao = 'consulta_criada' AND a.actor_user_id IS NOT NULL
            UNION
            {$this->autoriaPeloRedirectSql()}";
    }

    /**
     * A terceira perna: o redirect que leva à página do lote logo depois de executar.
     *
     * 🔴 A consulta GRÁTIS anterior a 2026-09-09 não deixava rastro legível nenhum — sem débito não
     * há linha no ledger, e o log `consulta_criada` ainda não existia. O lote caía no dono por
     * descarte, e a tela dizia que o titular consultou quando quem consultou foi um assento (foi o
     * lote #535: quem executou foi a Cecília, e a trilha respondia "Mariana").
     *
     * O caminho da página carrega o ID do lote, então não há adivinhação de qual lote é. O que
     * precisa de trava é o TEMPO: abrir o lote de um colega meia hora depois é leitura, não
     * autoria. Cinco segundos é o redirect e nada mais — medido em produção, recupera 31 lotes e
     * nenhum deles fica com dois atores.
     */
    private function autoriaPeloRedirectSql(): string
    {
        return "SELECT origem.id AS lote_id, a.actor_user_id
            FROM account_activity_logs a
            JOIN consulta_lotes origem
              ON a.detalhes->>'caminho' = '/app/consulta/lote/' || origem.id
             AND a.created_at BETWEEN origem.created_at AND origem.created_at + interval '5 seconds'
            WHERE a.acao = 'pagina_vista' AND a.actor_user_id IS NOT NULL";
    }

    /**
     * O recorte por pessoa, nas duas leituras que o operador precisa.
     *
     * 🔴 `conta` é o padrão porque o lote é SEMPRE cobrado do dono e pode ser executado por
     * qualquer assento: marcar um nome e ver só o que aquele login apertou esconderia o resto do
     * escritório, que é justamente o que o operador está tentando enxergar. `pessoa` é o recorte
     * fino, para responder "o que FULANO fez".
     *
     * Em `pessoa`, lote sem NENHUM registro de autoria responde ao dono — é dele que o dinheiro
     * saiu, e todo o histórico anterior a 2026-09-09 é assim. Sem essa cláusula o dono apareceria
     * com zero consultas numa conta que gastou milhares.
     */
    private function filtroUsuarioSql(string $escopo = self::ESCOPO_CONTA): string
    {
        $autores = $this->autoresSql();
        $daPessoa = "EXISTS (SELECT 1 FROM ({$autores}) autoria
            WHERE autoria.lote_id = l.id AND autoria.actor_user_id = :user)";

        if ($escopo === self::ESCOPO_PESSOA) {
            $semAutor = "NOT EXISTS (SELECT 1 FROM ({$autores}) qualquer
                WHERE qualquer.lote_id = l.id)";

            return "({$daPessoa} OR (l.user_id = :user AND {$semAutor}))";
        }

        // Conta inteira: os lotes cobrados do caixa a que esta pessoa pertence, MAIS o que ela
        // executou em conta de terceiro (assento que atende dois escritórios).
        return "(l.user_id IN (SELECT conta.owner_user_id FROM accounts conta
                    JOIN account_members vinculo ON vinculo.account_id = conta.id
                    WHERE vinculo.user_id = :user)
            OR l.user_id = :user OR {$daPessoa})";
    }

    private function comExecutores(\Illuminate\Support\Collection $lotes): \Illuminate\Support\Collection
    {
        if ($lotes->isEmpty()) {
            return $lotes;
        }
        $ids = $lotes->pluck('id')->map(fn ($id) => (int) $id)->implode(',');
        $autores = $this->autoresSql();
        $porLote = collect(DB::select("SELECT DISTINCT autoria.lote_id, u.id, u.name, u.email
            FROM ({$autores}) autoria JOIN users u ON u.id = autoria.actor_user_id
            WHERE autoria.lote_id IN ({$ids}) ORDER BY u.name"))->groupBy('lote_id');

        return $lotes->each(function ($lote) use ($porLote) {
            $lote->executores = $porLote->get($lote->id, collect());
        });
    }

    /** Fontes que já apareceram em algum resultado — as opções do filtro por fonte. */
    public function fontesComConsulta(): \Illuminate\Support\Collection
    {
        $catalogo = $this->catalogoSql();

        return collect(DB::select("
            SELECT DISTINCT chave FROM consulta_resultados r,
            LATERAL (
                SELECT chave FROM jsonb_array_elements_text(
                    CASE WHEN jsonb_typeof(r.resultado_dados->'consultas_realizadas') = 'array'
                         THEN r.resultado_dados->'consultas_realizadas' ELSE '[]'::jsonb END) AS chave
                WHERE chave IN ({$catalogo})
                UNION
                SELECT jsonb_object_keys(
                    CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_erro') = 'object'
                         THEN r.resultado_dados->'_fontes_erro' ELSE '{}'::jsonb END)
            ) t
            ORDER BY chave"))
            ->pluck('chave')
            ->filter()
            ->mapWithKeys(fn (string $chave) => [$chave => NomeFonte::de($chave)])
            ->sort();
    }

    /**
     * O FROM/WHERE da trilha, compartilhado pela listagem, pela contagem e pelo resumo.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function montarBase(array $filtros): array
    {
        $where = ['1 = 1'];
        $bind = [];

        if (filled($filtros['user'] ?? null)) {
            $where[] = $this->filtroUsuarioSql((string) ($filtros['escopo'] ?? self::ESCOPO_CONTA));
            $bind['user'] = (int) $filtros['user'];
        }
        if (filled($filtros['lote'] ?? null)) {
            $where[] = 'l.id = :lote';
            $bind['lote'] = (int) $filtros['lote'];
        }
        // Os disparos de uma página de assinaturas (aba de certidões): ids já resolvidos, só inteiros.
        if (is_array($filtros['lote_ids'] ?? null)) {
            $ids = array_values(array_unique(array_map('intval', $filtros['lote_ids'])));
            $where[] = $ids === [] ? '1 = 0' : 'l.id IN ('.implode(',', $ids).')';
        }
        if (filled($filtros['fonte'] ?? null)) {
            $where[] = 'f.chave = :fonte';
            $bind['fonte'] = (string) $filtros['fonte'];
        }
        if (filled($filtros['codigo'] ?? null)) {
            $where[] = 'x.codigo = :codigo';
            $bind['codigo'] = (int) $filtros['codigo'];
        }
        if (($filtros['origem'] ?? null) === ConsultaLote::ORIGEM_API) {
            $where[] = 'l.origem = :origem';
            $bind['origem'] = ConsultaLote::ORIGEM_API;
        }
        // Recortes do admin novo (Hoje, 7 dias): instante UTC já calculado no PHP pelo dia de
        // São Paulo, comparado com a criação do pedido, a mesma régua da contagem dos chips.
        if (filled($filtros['desde'] ?? null)) {
            $where[] = 'l.created_at >= :desde';
            $bind['desde'] = (string) $filtros['desde'];
        }
        // "Com falha": só as fontes que falharam, temporária, permanente ou recusada.
        if (! empty($filtros['falha'])) {
            $where[] = "x.status IN ('fatal', 'retry', 'erro_participante')";
        }

        if (filled($filtros['status'] ?? null)) {
            $where[] = 'x.status = :status';
            $bind['status'] = (string) $filtros['status'];
        }
        // A aba escolhe a família (20/10/2026): o disparo do monitoramento fica com as certidões
        // monitoradas, o resto nos pedidos. Sem a chave vêm os dois.
        if (($filtros['tipo_lote'] ?? null) === self::LOTE_PEDIDO) {
            $where[] = 'NOT '.self::LOTE_DE_MONITORAMENTO_SQL;
        } elseif (($filtros['tipo_lote'] ?? null) === self::LOTE_MONITORAMENTO) {
            $where[] = self::LOTE_DE_MONITORAMENTO_SQL;
        }
        if (filled($filtros['de'] ?? null)) {
            $where[] = 'r.consultado_em >= :de';
            $bind['de'] = $filtros['de'].' 00:00:00';
        }
        if (filled($filtros['ate'] ?? null)) {
            $where[] = 'r.consultado_em <= :ate';
            $bind['ate'] = $filtros['ate'].' 23:59:59';
        }
        if (filled($filtros['q'] ?? null)) {
            // Documento OU nome do alvo OU e-mail do dono. O documento é comparado só por dígito: o
            // operador cola o CNPJ formatado que o cliente mandou por e-mail, e o banco guarda cru.
            $where[] = '(x.alvo_documento LIKE :qdoc OR x.alvo_nome ILIKE :qnome OR u.email ILIKE :qnome OR u.name ILIKE :qnome)';
            $documento = Documento::normalizar((string) $filtros['q']);
            $bind['qdoc'] = $documento === '' ? null : '%'.$documento.'%';
            $bind['qnome'] = '%'.$filtros['q'].'%';
        }

        $filtro = implode(' AND ', $where);
        $catalogo = $this->catalogoSql();
        $cadeia = \App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte::CHAVE;
        $cadeiaPrevios = "'".implode("', '", \App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial::PREVIOS)."'";
        $cadeiaCancelado = \App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial::CANCELADO;

        // O pedido persiste a chave comercial; a linha pode usar a chave do caminho direto.
        $fonteComercial = 'CASE f.chave';
        foreach (\App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS as $vendida => $direta) {
            if (preg_match('/^[a-z0-9_]+$/D', $vendida) && preg_match('/^[a-z0-9_]+$/D', $direta)) {
                $fonteComercial .= " WHEN '{$direta}' THEN '{$vendida}'";
            }
        }
        $fonteComercial .= ' ELSE f.chave END';

        // A fonte aparece em até três lugares e nenhum deles é completo sozinho:
        // `consultas_realizadas` só lista quem chegou ao fim, `_fontes_erro` só quem falhou, e
        // `_fontes_meta` só existe a partir de 2026-08-30. A UNION dos três é a lista honesta.
        //
        // 🔴 E são SÓ esses três — as chaves de topo cruas de `resultado_dados` ficam de fora: a
        // `CadastroFonte` grava ali os CAMPOS do cadastro (`capital_social`, `email`), e cada
        // campo virava uma "fonte consultada" com 200 derivado.
        //
        // 🔴 `consultas_realizadas` ainda por cima mistura ITEM com FONTE: o cadastro lista
        // `cnaes`, `qsa`, `situacao_cadastral` — partes de uma consulta só. Daí o filtro pelo
        // catálogo NESTE ramo apenas. `_fontes_meta`/`_fontes_erro` guardam a chave que o DTO
        // usou, então valem por si e não passam pelo filtro: fonte tirada do catálogo continua
        // auditável. Medido em prod (30/08): 882 linhas viraram as 306 que de fato existem.
        $base = "
            FROM consulta_resultados r
            JOIN consulta_lotes l ON l.id = r.consulta_lote_id
            JOIN users u ON u.id = l.user_id
            LEFT JOIN participantes p ON p.id = r.participante_id
            LEFT JOIN clientes c ON c.id = r.cliente_id
            CROSS JOIN LATERAL (
                SELECT DISTINCT chave FROM (
                    SELECT chave FROM jsonb_array_elements_text(
                        CASE WHEN jsonb_typeof(r.resultado_dados->'consultas_realizadas') = 'array'
                             THEN r.resultado_dados->'consultas_realizadas' ELSE '[]'::jsonb END) AS chave
                    WHERE chave IN ({$catalogo})
                    UNION
                    SELECT jsonb_object_keys(
                        CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_erro') = 'object'
                             THEN r.resultado_dados->'_fontes_erro' ELSE '{}'::jsonb END)
                    UNION
                    SELECT jsonb_object_keys(
                        CASE WHEN jsonb_typeof(r.resultado_dados->'_fontes_meta') = 'object'
                             THEN r.resultado_dados->'_fontes_meta' ELSE '{}'::jsonb END)
                ) t(chave)
                WHERE chave IS NOT NULL AND chave <> ''
            ) f
            LEFT JOIN LATERAL (
                SELECT cp.id, cp.estado FROM certidao_pedidos cp
                WHERE cp.consulta_lote_id = l.id
                  AND cp.tipo IN (f.chave, {$fonteComercial})
                  AND ((r.participante_id IS NOT NULL AND cp.participante_id = r.participante_id)
                    OR (r.cliente_id IS NOT NULL AND cp.cliente_id = r.cliente_id))
                ORDER BY cp.id DESC LIMIT 1
            ) pedido ON true
            CROSS JOIN LATERAL (
                SELECT
                    r.resultado_dados->'_fontes_meta'->f.chave AS meta,
                    r.resultado_dados->'_fontes_erro'->f.chave AS erro,
                    coalesce(p.documento, c.documento) AS alvo_documento,
                    coalesce(p.razao_social, p.nome_fantasia, c.razao_social, c.nome_fantasia) AS alvo_nome,
                    -- Código: o do sucesso vive em `_fontes_meta`, o da falha em `_fontes_erro`.
                    -- Nulo nos dois = resultado anterior ao metadado; a derivação fica em PHP,
                    -- que é onde a linha sabe dizer que o número foi inferido.
                    coalesce(
                        (r.resultado_dados->'_fontes_meta'->f.chave->>'codigo')::int,
                        (r.resultado_dados->'_fontes_erro'->f.chave->>'codigo')::int
                    ) AS codigo,
                    -- 🔴 `200` da fonte não é todos-os-tribunais-responderam. A Certidão Unificada do
                    -- CJF volta `200` com o PDF de 3 das 5 regiões (lote 782): o código fala da
                    -- CHAMADA, e a trilha lia como se falasse da certidão. Fonte com partes
                    -- (`regioes` no bloco) em que alguma não entregou vira desfecho `parcial`.
                    CASE
                        -- Cadeia dominial antes da emissão: orçamento do cartório, aprovação e pagamento
                        -- são do PEDIDO (o lote nasce concluído). Sem isto a linha dizia 'sucesso'.
                        WHEN f.chave = '{$cadeia}' AND pedido.estado IN ({$cadeiaPrevios}) THEN '".TrilhaCadeiaDominial::EM_ORCAMENTO."'
                        WHEN f.chave = '{$cadeia}' AND pedido.estado = '{$cadeiaCancelado}' THEN '".TrilhaCadeiaDominial::CANCELADO."'
                        -- O lote fecha no protocolo; sucesso só depois da entrega do documento.
                        WHEN pedido.estado IN ('solicitada', 'processando', 'disponivel', 'cert_protocolando')
                          OR (pedido.id IS NULL AND upper(r.resultado_dados->f.chave->>'status_consulta') = 'EM_EMISSAO')
                        THEN 'em_emissao'
                        -- 🔴 A origem respondeu e não havia o que emitir (CPF sem empregador na
                        -- CAIXA, certidão do TJRJ pedida há menos de 30 dias, matrícula já pedida
                        -- no ONR). O `fatal` gravado existe só para estornar; mostrá-lo como
                        -- falha permanente dizia que quebrou o que funcionou (lote #951).
                        WHEN r.resultado_dados->'_fontes_erro'->f.chave->>'origem_respondeu' = 'true'
                        THEN 'sem_emissao'
                        WHEN coalesce(
                                r.resultado_dados->'_fontes_meta'->f.chave->>'status',
                                r.resultado_dados->'_fontes_erro'->f.chave->>'status',
                                'sucesso'
                             ) = 'sucesso'
                         AND EXISTS (
                             SELECT 1 FROM jsonb_array_elements(
                                 CASE WHEN jsonb_typeof(r.resultado_dados->f.chave->'regioes') = 'array'
                                      THEN r.resultado_dados->f.chave->'regioes' ELSE '[]'::jsonb END) e
                             WHERE e->>'resultado' IN ('nao_emitida', 'ilegivel'))
                        THEN 'parcial'
                        ELSE coalesce(
                            r.resultado_dados->'_fontes_meta'->f.chave->>'status',
                            r.resultado_dados->'_fontes_erro'->f.chave->>'status'
                        )
                    END AS status,
                    r.resultado_dados->f.chave->'regioes' AS regioes
            ) x
            WHERE {$filtro}";

        return [$base, $bind];
    }

    /**
     * As chaves do catálogo como lista SQL literal.
     *
     * Interpolada, não vinculada: `IN (:chaves)` com 119 valores exigiria 119 binds nomeados por
     * subquery, e a lista não vem de entrada do usuário — é o registry da aplicação. A regex é o
     * cinto de segurança de sempre; chave de fonte é `[a-z0-9_]`.
     */
    private function catalogoSql(): string
    {
        $chaves = collect(array_keys($this->registry->todas()))
            ->filter(fn ($chave) => (bool) preg_match('/^[a-z0-9_]+$/', (string) $chave));

        // Lista vazia (registry sem fontes) tornaria o `IN ()` um erro de sintaxe; `NULL` casa com
        // nada, que é a leitura certa: sem catálogo, `consultas_realizadas` não prova fonte alguma.
        return $chaves->isEmpty() ? 'NULL' : "'".$chaves->implode("','")."'";
    }

    private function mensagemDaFonte(object $r): ?string
    {
        $mensagem = $r->erro_mensagem ?: $r->bloco_mensagem
            ?: ((int) $r->erros_no_alvo === 1 ? $r->error_message : null);

        return filled($mensagem) ? Str::limit((string) $mensagem, 140) : null;
    }

    private function montarLinha(object $r): object
    {
        // Histórico anterior ao `_fontes_meta`: a fonte está gravada, o código não. Um resultado
        // persistido só existe porque a origem respondeu, então `200` é a leitura certa — mas a
        // linha DIZ que inferiu, senão o operador citaria à InfoSimples um número que ninguém viu.
        $derivado = $r->codigo === null;
        $status = $r->status ?: ($derivado ? 'sucesso' : null);
        $codigo = $r->codigo !== null ? (int) $r->codigo : ($status === 'sucesso' ? 200 : null);

        // 🔴 A hora é da FONTE (`_fontes_meta.em`), não da linha. `consultado_em` é do RESULTADO
        // inteiro e anda a cada retentativa: no lote 570, uma reconsulta do TJSP 2º grau em
        // 07/09 09:28 carimbou essa hora nas 17 fontes, inclusive nas 15 que tinham rodado em
        // 04/09 entre 17:38 e 17:41. O operador lia 17 chamadas simultâneas onde houve duas
        // sessões com três dias de distância. `consultado_em` fica de reserva para o histórico
        // anterior ao `_fontes_meta`.
        $em = $r->fonte_em ?: $r->consultado_em;

        return (object) [
            'resultado_id' => (int) $r->resultado_id,
            'lote_id' => (int) $r->lote_id,
            'pedido_id' => $r->pedido_id !== null ? (int) $r->pedido_id : null,
            'consultado_em' => $em ? \Illuminate\Support\Carbon::parse($em) : null,
            'user_id' => (int) $r->user_id,
            'user_nome' => $r->user_nome,
            'user_email' => $r->user_email,
            'fonte_chave' => $r->fonte_chave,
            'fonte_nome' => NomeFonte::de($r->fonte_chave),
            // O cadastral grátis entra sozinho em alvo PJ (`fontesExecutaveisPara()`). Sem o aviso, a
            // trilha lia como escolha do cliente (lote 1174).
            'automatica' => $r->fonte_chave === 'cadastro'
                && ($escolhidas = json_decode((string) ($r->fontes_selecionadas ?? ''), true))
                && is_array($escolhidas) && ! in_array('cadastro', $escolhidas, true),
            'codigo' => $codigo,
            'codigo_derivado' => $derivado,
            'codigo_rotulo' => CodigoDesfecho::de($codigo, $status),
            'codigo_http' => CodigoDesfecho::escondeHttp($codigo, $status) ? $codigo : null,
            'status' => $status,
            // O resultado de CADA parte (hoje: TRF1–TRF5 da Certidão Unificada do CJF). É o que
            // separa "a chamada deu 200" de "todos os tribunais emitiram".
            'partes' => $this->partes($r->regioes ?? null),
            'alvo_documento' => $r->alvo_documento,
            'alvo_nome' => $r->alvo_nome,
            'billable' => $r->billable === null ? null : $r->billable === 'true',
            // O que o cliente pagou por ESTA fonte deste alvo (`_fontes_meta.preco`, bruto, antes de
            // estorno). Gravado desde 2026-09-30 e só no lote avulso — o de plano não tem preço por
            // fonte. `null` = não registrado, e a tela diz "—" em vez de inventar rateio.
            'cobrado' => $r->preco_cobrado === null ? null : (float) $r->preco_cobrado,
            // Preenchido por `atribuirCusto()`: o ledger é por lote, não por linha.
            'custo' => null,
            // Quantas chamadas pagas o ledger tem para este par (lote, fonte) — duas significa
            // que a fonte foi cobrada mais de uma vez, e a tela DIZ isso em vez de só somar.
            'custo_chamadas' => null,
            'erro_origem' => $r->erro_origem,
            'tentativas' => $r->tentativas === null ? null : (int) $r->tentativas,
            // 🔴 A fonte foi RE-EXECUTADA depois do lote fechar (`consultas:backfill-fonte`). Sem
            // dizê-lo, a linha do lote 622 se apresentava como uma CEAT que deu certo às 23:55 —
            // e o que houve foi um `607` pago às 13:34, estorno ao cliente, e uma SEGUNDA chamada
            // paga por nós. Quem confere dinheiro precisa distinguir as duas histórias.
            'reexecutada' => $r->reexecucao_em !== null,
            'reexecucao_em' => $r->reexecucao_em ? \Illuminate\Support\Carbon::parse($r->reexecucao_em) : null,
            'reexecucao_motivo' => $r->reexecucao_motivo,
            'reexecucao_status_anterior' => $r->reexecucao_status_anterior,
            'reexecucao_codigo_anterior' => $r->reexecucao_codigo_anterior === null
                ? null
                : (int) $r->reexecucao_codigo_anterior,
            // Preenchido por `atribuirCusto()`, do ledger: um código por chamada paga, do mais
            // antigo para o mais novo. É a prova que sobrevive à limpeza do `_fontes_erro`.
            'codigos_chamadas' => null,
            'chamadas_rotulos' => null,
            // 🔴 `error_message` é UMA coluna do RESULTADO (o alvo), não uma por fonte — quem a
            // escreve é a última fonte que não entregou bloco. Só pode aparecer ao lado da fonte
            // que de fato falhou, e quem sabe disso é `_fontes_erro`, que só nasce na falha e é
            // apagado quando a fonte volta a entregar.
            //
            // O guard antigo era `status !== 'sucesso'`, e isso incluía `nao_encontrado`: no lote
            // 570 as 15 fontes que responderam "nada consta" — todas com bloco, comprovante e a
            // página do tribunal arquivada — exibiram "Um erro inesperado ocorreu e será
            // analisado", que era o `600` do TJSP 2º grau, a ÚNICA fonte que falhou. A dona da
            // consulta concluiu, com razão, que não podia confiar em nenhuma das 17 linhas.
            //
            // E nem isso basta com DUAS falhas no mesmo alvo: no lote #949 a CND Federal (608)
            // exibia "A CAIXA não encontrou inscrição de empregador", do CRF FGTS. A mensagem vem
            // da própria fonte (`_fontes_erro.mensagem`, gravada desde 2026-10-15, ou do bloco);
            // a coluna do alvo só vale quando ele tem UMA falha — senão, nada em vez de errado.
            'error_message' => $r->tem_erro ? $this->mensagemDaFonte($r) : null,
            // Andamento de pedido em várias etapas (hoje: cadeia dominial), por `TrilhaCadeiaDominial::detalhar`.
            'detalhe' => null,
        ];
    }

    /**
     * `regioes` do bloco como lista `{sigla, entregou, resultado}`; vazio quando a fonte não tem partes.
     *
     * @return list<array{sigla: string, entregou: bool, resultado: string}>
     */
    private function partes(mixed $bruto): array
    {
        $lista = is_string($bruto) ? json_decode($bruto, true) : $bruto;

        return array_values(array_map(fn ($p) => [
            'sigla' => (string) ($p['sigla'] ?? '?'),
            'resultado' => (string) ($p['resultado'] ?? ''),
            'entregou' => ! in_array($p['resultado'] ?? null, self::PARTES_SEM_ENTREGA, true),
        ], array_filter(is_array($lista) ? $lista : [], 'is_array')));
    }

    /**
     * `array_agg` do Postgres volta como texto (`{607,200}`) pelo driver, e como array quando a
     * camada já converteu. Aceita os dois e descarta o NULL de chamada sem código.
     *
     * @return list<int>
     */
    private function codigosDoAgregado(mixed $bruto): array
    {
        $itens = is_array($bruto)
            ? $bruto
            : explode(',', trim((string) $bruto, '{}'));

        return array_values(array_map('intval', array_filter(
            $itens,
            fn ($c) => is_numeric(is_string($c) ? trim($c) : $c),
        )));
    }
}
