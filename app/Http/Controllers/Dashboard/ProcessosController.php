<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CalculoAtualizacao;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Services\Correcao\PreviaValorDoProcesso;
use App\Services\Monitoramento\AcervoAgrupado;
use App\Services\Monitoramento\ConsultaUnicaProcesso;
use App\Services\Monitoramento\LinhaDoTempoProcesso;
use App\Services\Monitoramento\MonitorarProcessoService;
use App\Services\Monitoramento\ParteDoProcesso;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\SaldoService;
use App\Support\Monitoramento\NumeroCnj;
use App\Support\Monitoramento\RecenciaMovimentacao;
use App\Support\Monitoramento\TribunalCnj;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Monitoramento de movimentações processuais — listagem, timeline e assinatura por processo.
 *
 * Spec: docs/produtos/monitoramento-processos/README.md
 */
class ProcessosController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /**
     * Teto de movimentações carregadas por processo.
     *
     * Existia como `limit(200)` e se perdeu quando a trilha virou eager load. Feito antigo tem
     * milhares de atos; sem teto, uma tela de detalhe (e cada um dos 40 processos do PDF em lote)
     * hidrata todos em memória.
     */
    private const MOVIMENTACOES_MAX = 200;

    public function __construct(
        private MonitorarProcessoService $monitorar,
        private TribunalRouter $router,
        private SaldoService $saldo,
        private PrecoMonitoramento $precos,
        private \App\Services\Advocacia\CatalogoFontesAvulsas $catalogo,
        private AcervoAgrupado $agrupado,
        private LinhaDoTempoProcesso $linhaDoTempo,
        private PreviaValorDoProcesso $previaValor,
        private \App\Services\Monitoramento\PolosProcesso $polos,
        private \App\Services\Correcao\MemoriaAtualizacao $memoriaAtualizacao,
        private \App\Services\Monitoramento\AgendaPrazos $agenda,
    ) {}

    /**
     * Quantos processos monitorados o painel lista antes de mandar para o acervo.
     *
     * Teto e não paginação: o painel responde "o que está sob cobertura", e quem tem carteira
     * grande vai para o acervo, que é a tela com filtro, ordenação e paginação. Paginar aqui
     * reconstruiria o acervo dentro do painel.
     */
    private const MONITORADOS_NO_PAINEL = 8;

    /** Teto de itens em cada bloco de "precisa de você". Fila de trabalho, não relatório. */
    private const ITENS_POR_BLOCO = 5;

    /**
     * Painel do monitoramento: o que exige ação hoje, depois a carteira, depois o comércio.
     *
     * **Reformulado em 2026-08-10.** A tela anterior tinha 4 tiles, a faixa de preço e um botão
     * para o acervo — ~350px de conteúdo numa tela de 1400px, e nenhum processo. Ela repetia o
     * acervo em números ("82 conhecidos, 3 em monitoramento" aparecia duas vezes na mesma tela) e
     * calava justamente sobre o que perde valor com o tempo: prazo correndo, movimentação não
     * lida e processo que movimentou sem assinatura — sinais que só existiam na OUTRA tela.
     *
     * A ordem dos blocos é a ordem em que a informação apodrece. Prazo é irreversível; movimentação
     * não vista custa o dia de trabalho; a oferta comercial espera. Resumo e faixa de preço não
     * sumiram — viraram uma faixa de uma linha e um rodapé, porque número que não muda a decisão
     * de agora não merece um cartão.
     *
     * Não vira acervo: aqui é teto fixo, sem filtro e sem paginação. "Onde está o processo do
     * cliente X" continua em `/app/processos/acervo`.
     */
    public function index(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $userId = (int) Auth::id();
        $view = 'autenticado.processos.index';

        // A carteira paga, pelo MESMO caminho da lista do acervo (`pagina()` + `_lista-processos`):
        // o painel mostra um recorte daquela lista, não uma segunda leitura dela. Markup próprio
        // aqui faria o badge de prazo, o de novidade e o cadeado divergirem entre as duas telas.
        $monitorados = $this->pagina(
            Processo::query()
                ->where('user_id', $userId)
                ->where('monitorado', true)
                ->with([
                    'participante:id,razao_social,documento',
                    'cliente:id,tipo_pessoa,nome,razao_social,nome_fantasia,documento',
                    // `nomeDaParte()` cai na ficha quando não há cadastro.
                    'pessoa:id,user_id,nome',
                ]),
            1,
            self::MONITORADOS_NO_PAINEL,
            // Painel em tabela (2026-10-25): quem mexeu por último primeiro.
            'movimentacao',
        );
        $ids = $monitorados->pluck('id')->all();
        $agenda = $this->agendaDoPainel($userId);

        $data = $this->dadosComuns($userId) + [
            'totalAcervo' => Processo::where('user_id', $userId)->count(),
            'buscasRecentes' => $this->buscasRecentes($userId),
            // Um cliente é "em dia" quando não sobrou movimentação não vista nele. Contar PARTES,
            // e não processos, é o que responde "de quem eu preciso cuidar hoje".
            'partesComNovidade' => $this->partesComNovidade($userId),
            'monitorados' => $monitorados,
            'ultimas' => $this->ultimasMovimentacoes($ids),
            'prazos' => $this->prazosPorProcesso($ids),
            'verificadoRef' => $monitorados->max('ultima_verificacao_em'),
            'densidade' => $this->densidadeDaRequest($request),
            'agenda' => $agenda,
            // Classe, assunto e tribunal dos prazos do "Precisa de você": a agenda só traz parte e
            // número, e a linha nova diz QUAL processo é.
            'processosDaAgenda' => Processo::where('user_id', $userId)
                ->whereIn('id', collect($agenda['itens'])->pluck('processo_id')->all())
                ->get(['id', 'classe', 'assunto', 'tribunal', 'grau', 'foro'])
                ->keyBy('id'),
            'naoVistas' => $this->movimentacoesNaoVistas($userId),
            'gruposTravados' => $this->agrupado->paginar(
                $this->queryTravados($userId),
                $userId,
                1,
                self::ITENS_POR_BLOCO,
            )['grupos'],
            // Pausa silenciosa em produto de prazo é o risco jurídico do negócio: o processo
            // continua na lista com cara de coberto e o tribunal não está sendo relido.
            'pausados' => Processo::where('user_id', $userId)
                ->where('monitorado', true)
                ->whereNotNull('monitoramento_pausado_motivo')
                ->count(),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * O acervo: a lista de processos com filtros, em duas leituras da mesma massa.
     *
     * Três leituras: por pasta, por PARTE (uma linha por cliente, que expande sob demanda) e lista
     * plana. Desde 27/10/2026 o **default é por pasta** quando a conta tem pasta; sem pasta, ou
     * chegando com `?alvo=`, abre por parte — uma lista plana de números CNJ não diz de quem é nada.
     *
     * `?modo=clientes|pastas|lista` escolhe a leitura; só o que difere do default viaja na URL.
     */
    public function acervo(Request $request)
    {
        // Favoritos e histórico anteriores à renomeação conservam o recorte e os filtros.
        if ($request->has('gaveta')) {
            return redirect()->route('app.processos.acervo', array_replace(
                $request->except('gaveta'), ['pasta' => $request->query('pasta', $request->query('gaveta'))]
            ));
        }
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $userId = (int) Auth::id();
        $view = 'autenticado.processos.acervo';

        // `?lote=` era a aterrissagem da busca até 2026-09-06, e continua vivo em favorito, no
        // histórico do navegador e em qualquer aba aberta durante o deploy. A espera mudou de
        // casa — quem chega com o parâmetro vai para a tela dela, com a query intacta, em vez de
        // cair num acervo que não tem mais onde mostrar o progresso.
        if (ctype_digit((string) $request->get('lote'))) {
            return redirect()->route('app.processos.busca', array_filter([
                'loteId' => (int) $request->get('lote'),
                'alvo' => (string) $request->get('alvo'),
                'tab' => (string) $request->get('tab'),
            ]));
        }

        // Recorte por PARTE — a aterrissagem da busca por documento. O acervo de um escritório
        // mistura processos de dezenas de clientes; depois de pagar para descobrir os de um CPF/
        // CNPJ, o usuário precisa ver exatamente esses para decidir o que monitorar.
        $alvo = $this->alvoDaRequest($request);
        $query = $this->listagemFiltrada($request, $userId, $alvo);

        // Pastas da conta (faixa e filtro). A ativa vem da MESMA consulta escopada por dono:
        // id alheio não casa e, sem pasta, a listagem também não filtra (ver listagemFiltrada).
        $pastas = \App\Models\ProcessoPasta::where('user_id', $userId)
            ->withCount('processos')->orderBy('nome')->get();
        $pasta = ctype_digit((string) $request->get('pasta'))
            ? $pastas->firstWhere('id', (int) $request->get('pasta'))
            : null;
        // Volta à tela do acompanhamento: a colagem mais recente da pasta ativa, escopada pelo dono.
        // Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
        $colagemDaPasta = $pasta ? \App\Models\ProcessoColagem::where('user_id', $userId)
            ->where('pasta_id', $pasta->id)->latest('confirmada_em')->value('id') : null;

        $perPage = 25;
        $page = max(1, (int) $request->get('page', 1));
        // Default (27/10/2026): POR PASTA quando a conta tem pasta. Sem nenhuma, a visão por pasta
        // seria um cartão "Sem pasta" sozinho; e quem chega com `?alvo=` (busca, vigilância) vem
        // ver uma parte, que é a pergunta da visão por cliente. O modo que viaja na URL é o que
        // difere deste default (`modoPadrao` na view).
        $modoPadrao = $pastas->isNotEmpty() && ! $request->filled('alvo') ? 'pastas' : 'clientes';
        $modo = match ($request->get('modo')) {
            'pastas' => 'pastas',
            'lista', 'processos' => 'lista',
            'clientes' => 'clientes',
            default => $modoPadrao,
        };
        $semPasta = $request->get('pasta') === 'sem-pasta';
        $listarPastas = $modo === 'pastas' && ! $pasta && ! $semPasta;

        $data = $this->dadosComuns($userId) + [
            'modo' => $modo,
            'modoPadrao' => $modoPadrao,
            'listarPastas' => $listarPastas,
            'semPasta' => $semPasta,
            'ordem' => $this->ordemDaRequest($request),
            'densidade' => $this->densidadeDaRequest($request),
            'filtro' => $request->get('filtro'),
            'busca' => $request->get('busca'),
            'area' => $request->get('area'),
            'grau' => $request->get('grau'),
            'tribunal' => $request->get('tribunal'),
            'recencia' => array_key_exists((string) $request->get('recencia'), RecenciaMovimentacao::FAIXAS)
                ? (string) $request->get('recencia') : '',
            'pastas' => $pastas,
            'pasta' => $pasta,
            'colagemDaPasta' => $colagemDaPasta ? route('app.processos.colagens.show', $colagemDaPasta) : null,
            'tribunaisDisponiveis' => Processo::where('user_id', $userId)
                ->whereNotNull('tribunal')->distinct()->pluck('tribunal')
                ->mapWithKeys(fn ($codigo) => [$codigo => TribunalCnj::sigla($codigo)])
                ->sort()->all(),
            // Só as áreas que ESTE acervo tem: `<select>` que oferece opção sem resultado é ruído
            // que promete conteúdo inexistente.
            'areasDisponiveis' => Processo::where('user_id', $userId)
                ->whereNotNull('area')
                ->distinct()
                ->orderBy('area')
                ->pluck('area')
                ->all(),
            'alvoSelecionado' => $alvo,
            // Grupo sem cliente da OAB vindo da URL (`?alvo=oab:3`, que o JS grava ao abrir): não
            // é parte, então não vira `alvoSelecionado`, mas a carteira reabre nele.
            'grupoInicial' => preg_match('/^oab:\d+$/', (string) $request->get('alvo')) === 1 ? (string) $request->get('alvo') : '',
        ];

        if ($listarPastas) {
            $pastasVisiveis = \App\Models\ProcessoPasta::where('user_id', $userId)
                ->withCount(['processos' => fn ($q) => $q->whereIn('processos.id', (clone $query)->reorder()->select('processos.id'))])
                // Pasta com o andamento mais recente primeiro (a data da linha do acervo, entre os
                // processos visíveis dela), como os grupos por cliente; sem andamento por último.
                ->addSelect(['ultimo_andamento' => DB::table('processo_pasta_itens as ppi')
                    ->join('processos', 'processos.id', '=', 'ppi.processo_id')
                    ->whereColumn('ppi.pasta_id', 'processo_pastas.id')
                    ->whereIn('processos.id', (clone $query)->reorder()->select('processos.id'))
                    ->selectRaw('max('.RecenciaMovimentacao::sqlUltimaData().')')])
                ->orderByRaw('ultimo_andamento desc nulls last')->orderBy('nome')->get();
            // Pastas vazias permanecem acessíveis, inclusive para renomear/excluir.
            if ($request->filled('busca') || $request->filled('filtro') || $request->filled('area') || $request->filled('grau') || $request->filled('tribunal') || $request->filled('recencia') || $alvo) {
                $pastasVisiveis = $pastasVisiveis->filter(fn ($p) => $p->processos_count > 0)->values();
            }
            $semPastaTotal = (clone $query)->whereDoesntHave('pastas')->count();
            $total = $pastasVisiveis->count() + ($semPastaTotal > 0 ? 1 : 0);
            $data += [
                'pastasVisiveis' => $pastasVisiveis->slice(($page - 1) * $perPage, $perPage)->values(),
                'mostrarSemPasta' => $semPastaTotal > 0 && $page === max(1, (int) ceil($total / $perPage)),
                'semPastaTotal' => $semPastaTotal,
                'grupos' => [], 'processos' => collect(), 'ultimas' => collect(),
                'paginacao' => ['total' => $total, 'page' => $page, 'per_page' => $perPage,
                    'total_pages' => max(1, (int) ceil($total / $perPage)), 'total_processos' => (clone $query)->count()],
            ];
        } elseif ($modo === 'clientes') {
            // A carteira permanece disponível no link direto de uma parte; o painel lê apenas
            // o grupo escolhido. A seleção nunca marca movimentações como lidas.
            $carteiraQuery = $this->listagemFiltrada($request, $userId, null);
            $grupos = $this->agrupado->paginar($carteiraQuery, $userId, $page, $perPage);
            if ($alvo && ! collect($grupos['grupos'])->contains('chave', $alvo['chave'])) {
                $selecionado = $this->agrupado->paginar($query, $userId, 1, 1)['grupos'];
                $grupos['grupos'] = array_merge($grupos['grupos'], $selecionado);
            }

            $data += [
                'grupos' => $grupos['grupos'],
                'processos' => collect(),
                'ultimas' => collect(),
                'paginacao' => \Illuminate\Support\Arr::except($grupos, ['grupos'])
                    + ['total_processos' => (clone $carteiraQuery)->count()],
            ];
        } else {
            $total = (clone $query)->count();
            // Contagens ANTES de `pagina()`, que deixa offset/limit na própria query.
            // As faixas contam o recorte SEM a própria faixa: clicar em "1 a 6 meses" não pode
            // zerar as outras pílulas.
            $semFaixa = $this->listagemFiltrada($request->duplicate($request->except('recencia')), $userId, $alvo);
            $data += [
                'resumoRecencia' => $this->resumoRecencia($semFaixa),
                'totalSemFaixa' => (clone $semFaixa)->count(),
                // Um aviso só no topo, no lugar de "Sem cliente vinculado" em toda linha.
                'semClienteTotal' => (clone $query)->whereNull('participante_id')->whereNull('cliente_id')->count(),
                // "Monitorado" só é notícia quando há quem não esteja.
                'naoMonitoradosTotal' => (clone $query)->where('monitorado', false)->count(),
            ];
            $processos = $this->pagina($query, $page, $perPage, $data['ordem']);
            $ids = $processos->pluck('id')->all();

            $data += [
                'grupos' => [],
                'processos' => $processos,
                'ultimas' => $this->ultimasMovimentacoes($ids),
                'prazos' => $this->prazosPorProcesso($ids),
                // Referência da varredura: a linha só imprime "Verificado em" quando DIVERGE disto.
                // Antes, a data vinha em toda linha — 25 repetições do mesmo timestamp, porque a
                // varredura roda em lote. Informação de sistema idêntica em tudo não distingue nada
                // e comia uma das seis colunas da faixa.
                'verificadoRef' => $processos->max('ultima_verificacao_em'),
                'paginacao' => [
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => max(1, (int) ceil($total / $perPage)),
                    'total_processos' => $total,
                ],
            ];
        }

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * A tela de resultado da BUSCA em tribunais — e o processamento roda em cima dela.
     *
     * ## Por que ela existe (2026-09-06)
     *
     * Até aqui a busca era a ÚNICA consulta paga sem tela de destino: o modal disparava e jogava o
     * usuário em `/app/processos/acervo?alvo=…&lote=…`, onde a espera virava uma faixa espremida
     * entre a oferta de monitoramento e uma lista que já tinha 1219 linhas antes de ele clicar em
     * nada. Toda outra consulta do produto termina numa tela reservada
     * (`/app/consulta/lote/{id}`), com o progresso rodando por cima do próprio resultado.
     *
     * A decisão de 2026-08-01 (`espera-fora-do-modal.md` §"Por que não mandar a busca para a tela
     * de lote") continua correta no que ela afirma: a tela de lote entrega CONTADOR por fonte
     * ("TJCE — 3000 processos") e não deixa marcar processo nenhum, então mandar para lá é um
     * desvio que o usuário precisa desfazer. O erro foi a conclusão — em vez de dar à busca a tela
     * que ela merecia, tirou-se dela a tela **e** a espera.
     *
     * ## O que esta tela é
     *
     * O mesmo recorte por parte que o acervo já sabia montar (`listagemFiltrada` + `_lista-processos`
     * + `#barra-lote`), sem o mobiliário do acervo — sem oferta, sem filtros, sem alternador de
     * modo. Enquanto o lote não fecha ela mostra o progresso e o lugar VAZIO onde a relação vai
     * aparecer; quando fecha, o mesmo endereço já é a relação selecionável. Quem faz a virada é a
     * recarga única que o poll já dava (`proc-busca-{lote}`), não um segundo estado no cliente.
     *
     * O alvo e o `tab_id` saem do PRÓPRIO lote quando a URL não os traz: o endereço mínimo desta
     * tela é `/app/processos/busca/{lote}`, e ela precisa sobreviver a um link copiado sem a query.
     */
    public function busca(Request $request, int $loteId)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $userId = (int) Auth::id();
        $view = 'autenticado.processos.busca';

        // Escopo do dono no `where`, não num `abort` depois: lote de outra conta é 404, e nunca
        // uma tela montada com dado alheio.
        $lote = \App\Models\ConsultaLote::where('user_id', $userId)->findOrFail($loteId);

        $alvo = $this->alvoDoLote($lote) ?? $this->alvoDaRequest($request);

        $concluido = in_array($lote->status, [
            \App\Models\ConsultaLote::STATUS_CONCLUIDO,
            \App\Models\ConsultaLote::STATUS_FINALIZADO,
            \App\Models\ConsultaLote::STATUS_ERRO,
        ], true);

        $perPage = 25;
        $page = max(1, (int) $request->get('page', 1));

        // Sem alvo não há relação a listar — a tela ainda serve para a espera e para o link do
        // comprovante, mas prometer "os processos encontrados" e mostrar o acervo inteiro seria
        // creditar à busca o que ela não trouxe.
        $query = $alvo === null ? null : $this->listagemFiltrada($request, $userId, $alvo);

        // A relação normalizada prova os CNJs devolvidos, inclusive os já conhecidos. Quando
        // ela falta ou foi truncada, conservar a janela histórica do lote e das expansões,
        // com teto processado_em e ressalva explícita para consultas simultâneas.
        $totalDaParte = $query === null ? 0 : (clone $query)->count();

        $expansao = app(\App\Services\Consultas\ExpansaoPaginasService::class);

        $snapshot = app(\App\Services\Monitoramento\ResultadoBuscaProcessos::class)->snapshot($lote);
        if ($query !== null) {
            $this->recortarBusca($query, $lote, $snapshot);
        }

        // Resultado em tabela (2026-10-25): "Novo" é o processo que entrou no acervo por ESTA
        // busca (primeira vez visto depois que o lote abriu). Os novos vêm primeiro, e as pílulas
        // recortam Novos / Não monitorados / Já monitorados sobre a relação inteira.
        $novosDesde = $lote->created_at;
        $recorteBusca = in_array((string) $request->get('recorte'), ['novos', 'nao_monitorados', 'monitorados'], true)
            ? (string) $request->get('recorte') : '';
        $contagemRecorte = $query === null ? [] : [
            'todos' => (clone $query)->count(),
            'novos' => (clone $query)->where('primeira_vez_em', '>=', $novosDesde)->count(),
            'nao_monitorados' => (clone $query)->where('monitorado', false)->count(),
            'monitorados' => (clone $query)->where('monitorado', true)->count(),
        ];
        if ($query !== null) {
            match ($recorteBusca) {
                'novos' => $query->where('primeira_vez_em', '>=', $novosDesde),
                'nao_monitorados' => $query->where('monitorado', false),
                'monitorados' => $query->where('monitorado', true),
                default => null,
            };
            $query->orderByRaw('case when processos.primeira_vez_em >= ? then 0 else 1 end', [$novosDesde]);
        }

        $total = $query === null ? 0 : (clone $query)->count();
        $processos = $query === null
            ? collect()
            : $this->pagina($query, $page, $perPage, self::ORDEM_PADRAO);
        $ids = $processos->pluck('id')->all();

        // 🔴 `array_merge`, NUNCA o operador `+`: `dadosComuns()` já devolve `loteBusca` e
        // `tabBusca` lidos da QUERY, e com `+` a chave da esquerda vence — os valores desta tela
        // (que tira os dois do próprio lote quando a URL não os traz) seriam descartados em
        // silêncio, e a strip voltaria a ser um spinner cego num link copiado sem `?tab=`.
        $data = array_merge($this->dadosComuns($userId), [
            'lote' => $lote,
            'concluido' => $concluido,
            'erroLote' => $lote->status === \App\Models\ConsultaLote::STATUS_ERRO,
            'alvoSelecionado' => $alvo,
            // Os tribunais COBRADOS, com o rótulo e a sigla — os mesmos que a strip desenha. Depois
            // do desfecho eles continuam sendo a resposta de "o que eu comprei", que some junto com
            // o progresso se ficar só no cache.
            'fontesDoLote' => $snapshot['fontes'],
            'vinculoExato' => $snapshot['vinculo_exato'],
            'temMaisPaginas' => $this->loteTemMaisPaginas($lote),
            // A OFERTA de cada tribunal que declarou mais páginas — no topo da própria tela, não
            // num link para outra. Mesma montagem do grupo por cliente (`ExpansaoPaginasService::oferta`).
            'ofertasExpansao' => $this->ofertasExpansao($lote, $expansao),
            // Quantos processos desta parte o acervo já tinha e a busca NÃO tocou. É o que impede
            // a tela de parecer o acervo inteiro — e o que dá ao usuário o caminho para o resto.
            'jaNoAcervo' => max(0, $totalDaParte - ($contagemRecorte['todos'] ?? $total)),
            'recorteBusca' => $recorteBusca,
            'contagemRecorte' => $contagemRecorte,
            'novosDesde' => $novosDesde,
            // A parte buscada: a tabela troca "Partes" por "Contra".
            'parteDoGrupo' => $alvo['nome'] ?? null,
            'processos' => $processos,
            'ultimas' => $this->ultimasMovimentacoes($ids),
            'prazos' => $this->prazosPorProcesso($ids),
            'verificadoRef' => $processos->max('ultima_verificacao_em'),
            'densidade' => $this->densidadeDaRequest($request),
            'paginacao' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
            ],
            // A espera lê estes dois; sem `tab` a strip não sabe QUAL tribunal está rodando e
            // volta a ser um spinner cego.
            'loteBusca' => $lote->id,
            'tabBusca' => preg_match('/^[\w-]{1,64}$/', (string) $request->get('tab'))
                ? (string) $request->get('tab')
                : (preg_match('/^[\w-]{1,64}$/', (string) $lote->tab_id) ? (string) $lote->tab_id : null),
        ]);

        // Poll explícito; AJAX também é utilizado pela navegação SPA.
        if ($request->query('fragmento') === 'processos') {
            return response()->json([
                'html' => view('autenticado.processos._resultados-busca', $data)->render(),
                'total' => $total,
            ]);
        }

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    private function buscasRecentes(int $userId): \Illuminate\Support\Collection
    {
        $chaves = collect(app(\App\Services\Consultas\FonteRegistry::class)->todas())
            ->filter(fn ($fonte) => $fonte instanceof \App\Services\Consultas\Contracts\FonteProcessual)
            ->map(fn ($fonte) => $fonte->chave())->values()->all();

        return \App\Models\ConsultaLote::where('user_id', $userId)
            ->where(function ($q) use ($chaves) {
                foreach ($chaves as $chave) {
                    $q->orWhereJsonContains('fontes_selecionadas', $chave);
                }
            })
            ->with(['resultados.participante' => fn ($q) => $q->where('user_id', $userId),
                'resultados.cliente' => fn ($q) => $q->where('user_id', $userId)])
            ->latest('id')->limit(6)->get()->each(function ($lote) {
                $r = $lote->resultados->first();
                $lote->titulo_busca = $r?->participante?->razao_social
                    ?: ($r?->cliente?->nomeExibicao() ?: 'Busca #'.$lote->id);
            });
    }

    private function recortarBusca($query, \App\Models\ConsultaLote $lote, array $snapshot): void
    {
        if ($snapshot['vinculo_exato']) {
            $query->whereIn('numero_cnj', $snapshot['numeros']);

            return;
        }
        $janelas = array_merge(
            [[$lote->created_at, $lote->processado_em?->copy()->addMinute() ?? now()]],
            app(\App\Services\Consultas\ExpansaoPaginasService::class)->janelasDeExpansao($lote),
        );
        $query->where(function ($q) use ($janelas) {
            foreach ($janelas as [$inicio, $fim]) {
                $q->orWhereBetween('ultima_vez_visto_em', [$inicio, $fim]);
            }
        });
    }

    /**
     * O alvo do lote, quando a URL não o traz.
     *
     * `consulta_resultados` é quem sabe: o lote guarda só `cliente_id` (o dono da pasta), e a busca
     * pode ter sido disparada contra um PARTICIPANTE. Uma linha basta — a busca por documento é
     * sempre de um alvo só (o modal manda um id).
     */
    private function alvoDoLote(\App\Models\ConsultaLote $lote): ?array
    {
        $r = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
            ->select(['cliente_id', 'participante_id'])
            ->first();

        if ($r === null) {
            return null;
        }

        $chave = $r->participante_id !== null
            ? 'participante:'.$r->participante_id
            : ($r->cliente_id !== null ? 'cliente:'.$r->cliente_id : null);

        if ($chave === null) {
            return null;
        }

        return $this->alvoDaRequest(new Request(['alvo' => $chave]));
    }

    /**
     * Os processos de UMA parte, em HTML, para o grupo expandir sem recarregar a tela.
     *
     * Devolve o mesmo partial que a lista plana usa: dois markups para a mesma linha divergiriam,
     * e o que divergiria primeiro é o `data-selecionar-processo` de que a barra de lote depende.
     */
    public function grupo(Request $request)
    {
        if (! Auth::check()) {
            return response('Não autenticado', 401);
        }

        $userId = (int) Auth::id();
        $alvo = $this->alvoDaRequest($request);
        // Processo sem cliente é a AUSÊNCIA de parte, não uma parte de id vazio: ele não tem
        // `?alvo=` e precisa do próprio sentinela (`sem-vinculo` ou `oab:{id}`), senão o filtro
        // chega em branco e o endpoint devolve o acervo inteiro achando que o recorte não se aplicava.
        $semCliente = $this->grupoSemClienteDaRequest((string) $request->get('grupo'), $userId);

        // Sem alvo válido (ou de outra conta) não há grupo: 404 em vez de devolver o acervo
        // inteiro, que é o que um filtro silenciosamente ignorado faria.
        abort_if($alvo === null && $semCliente === null, 404);

        $query = $this->listagemFiltrada($request, $userId, $alvo);

        if ($semCliente !== null) {
            $this->restringirAoGrupoSemCliente($query, $semCliente);
        }

        // Faixas de recência do cliente, contadas sem a própria faixa (mesma regra da lista).
        $semFaixa = $this->listagemFiltrada($request->duplicate($request->except('recencia')), $userId, $alvo);
        if ($semCliente !== null) {
            $this->restringirAoGrupoSemCliente($semFaixa, $semCliente);
        }

        // Carteiras grandes precisam de páginas navegáveis, sem o antigo corte silencioso em 200.
        $perPage = 15;
        $total = (clone $query)->count();
        $resumoRecencia = $this->resumoRecencia($semFaixa);
        $totalSemFaixa = (clone $semFaixa)->count();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($totalPages, max(1, (int) $request->get('page', 1)));
        $processos = $this->pagina($query, $page, $perPage, $this->ordemDaRequest($request));
        $ids = $processos->pluck('id')->all();

        return response(view('autenticado.processos._grupo-resultados', [
            'processos' => $processos,
            'ultimas' => $this->ultimasMovimentacoes($ids),
            // As MESMAS variáveis da lista plana: o partial é um só, e faltar aqui faria o grupo
            // expandido perder o badge de prazo e a densidade escolhida — a divergência entre as
            // duas telas que o comentário do partial existe para impedir.
            'prazos' => $this->prazosPorProcesso($ids),
            'verificadoRef' => $processos->max('ultima_verificacao_em'),
            'densidade' => $this->densidadeDaRequest($request),
            // Dentro do grupo a parte é constante e já está no cabeçalho do acordeão; a área segue
            // a mesma regra da lista.
            'areasDisponiveis' => Processo::where('user_id', $userId)
                ->whereNotNull('area')->distinct()->pluck('area')->all(),
            'dentroDeGrupo' => true,
            'area' => $request->get('area'),
            'paginacaoGrupo' => [
                'total' => $total, 'page' => $page, 'per_page' => $perPage,
                'total_pages' => $totalPages,
            ],
            'grupoFiltros' => $request->only(['alvo', 'grupo', 'busca', 'filtro', 'area', 'grau', 'tribunal', 'pasta', 'ordem', 'densidade', 'recencia']),
            'resumoRecencia' => $resumoRecencia,
            'totalSemFaixa' => $totalSemFaixa,
            'recencia' => array_key_exists((string) $request->get('recencia'), RecenciaMovimentacao::FAIXAS)
                ? (string) $request->get('recencia') : '',
            // A parte do grupo: a tabela troca "Partes" por "Contra" (quem está do outro lado e o
            // papel do cliente). Grupo sem cliente não tem parte e mantém as duas partes.
            'parteDoGrupo' => $alvo['nome'] ?? null,
            // Grupo sem cliente oferece vincular o recorte inteiro: é como 700 processos de uma
            // OAB viram trabalho de minutos (busca "Azul" no grupo → vincular os 12 à Azul).
            'grupoSemCliente' => $semCliente !== null ? (string) $request->get('grupo') : null,
        ])->render())->header('Content-Type', 'text/html');
    }

    /**
     * Sentinela de grupo SEM CLIENTE: `sem-vinculo` (fora de qualquer OAB), `oab:{id}` (carteira
     * daquela OAB) ou `sem-cliente` (todos os sem cliente do recorte, com ou sem OAB — o aviso
     * único da lista do acervo). OAB de outra conta devolve null — o chamador transforma em 404.
     *
     * @return array{tipo: 'sem-vinculo'|'sem-cliente'}|array{tipo: 'oab', chave: string}|null
     */
    private function grupoSemClienteDaRequest(string $grupo, int $userId): ?array
    {
        if ($grupo === 'sem-vinculo' || $grupo === 'sem-cliente') {
            return ['tipo' => $grupo];
        }

        if (preg_match('/^oab:(\d+)$/', $grupo, $m) === 1
            && \App\Models\OabMonitorada::where('user_id', $userId)->whereKey((int) $m[1])->exists()) {
            return ['tipo' => 'oab', 'chave' => 'oab:'.(int) $m[1]];
        }

        return null;
    }

    /**
     * Restringe a listagem ao grupo sem cliente com a MESMA expressão que o agrupamento contou
     * (`AcervoAgrupado::chaveOabSql`): processo em duas OABs aparece só no grupo que o contou.
     *
     * @param  array{tipo: string, chave?: string}  $grupo
     */
    private function restringirAoGrupoSemCliente(\Illuminate\Database\Eloquent\Builder $query, array $grupo): void
    {
        $query->whereNull('participante_id')->whereNull('cliente_id');

        if ($grupo['tipo'] === 'oab') {
            $query->whereRaw(AcervoAgrupado::chaveOabSql().' = ?', [$grupo['chave']]);
        } elseif ($grupo['tipo'] === 'sem-vinculo') {
            $query->whereRaw(AcervoAgrupado::chaveOabSql().' is null');
        }
    }

    /**
     * Listagem base do acervo, já com escopo do dono, busca textual, recorte por parte e situação.
     *
     * Método único porque as três telas que leem o acervo (lista plana, grupos e expansão de um
     * grupo) precisam responder pelo MESMO conjunto: filtro aplicado em um lugar e esquecido no
     * outro faria o contador do grupo divergir do que ele abre.
     *
     * @param  array{tipo: string, id: int}|null  $alvo
     * @return \Illuminate\Database\Eloquent\Builder<Processo>
     */
    private function listagemFiltrada(Request $request, int $userId, ?array $alvo)
    {
        if (! $request->has('pasta') && $request->has('gaveta')) {
            $request->merge(['pasta' => $request->input('gaveta')]);
        }
        $query = Processo::query()
            ->where('user_id', $userId)
            ->with([
                'participante:id,razao_social,documento',
                'cliente:id,tipo_pessoa,nome,razao_social,nome_fantasia,documento',
                // `nomeDaParte()` cai na ficha quando não há cadastro.
                'pessoa:id,user_id,nome',
                // O botão Pasta da linha diz em quais pastas o processo já está (27/10/2026).
                'pastas' => fn ($q) => $q->select('processo_pastas.id'),
            ]);

        if ($busca = trim((string) $request->get('busca'))) {
            $digitos = Processo::normalizarNumero($busca);

            $query->where(function ($q) use ($busca, $digitos) {
                // Só casa o número quando há dígitos: busca textual ("execução fiscal") normaliza
                // para string vazia, e `LIKE '%%'` casa TODA linha não-nula — o OR virava
                // trivialmente verdadeiro e a tela devolvia o acervo inteiro fingindo ter
                // filtrado. Numa fila de trabalho isso leva o advogado ao processo errado.
                if ($digitos !== '') {
                    $q->orWhere('numero_cnj', 'like', "%{$digitos}%")
                        // Numeração ALTERNATIVA do mesmo feito (numeração física antiga, número
                        // local do foro). Processo de 1995 vive na pasta do escritório por esse
                        // número, e sem isto digitá-lo não achava nada — `286011995010693` tem 15
                        // dígitos e jamais casaria com o CNJ de 20.
                        // Ver docs/verticais/advocacia/feats/busca-por-numeracao-antiga.md.
                        ->orWhere('numeros_busca', 'like', "%{$digitos}%");
                }

                $q->orWhere('classe', 'ilike', "%{$busca}%")
                    ->orWhere('assunto', 'ilike', "%{$busca}%")
                    ->orWhere('foro', 'ilike', "%{$busca}%")
                    ->orWhere('vara', 'ilike', "%{$busca}%")
                    ->orWhereRaw('polos::text ilike ?', ["%{$busca}%"])
                    // Processo nascido do DJEN (carteira da OAB) não tem polos: o nome das partes
                    // só existe no teor publicado. Sem isto, buscar "Sicredi" no grupo da OAB não
                    // achava nada (2 de 760 órfãos tinham polos, medido em 2026-10-20).
                    ->orWhereExists(fn ($djen) => $djen->selectRaw('1')->from('djen_comunicacoes')
                        ->whereColumn('djen_comunicacoes.processo_id', 'processos.id')
                        ->where('djen_comunicacoes.texto', 'ilike', "%{$busca}%"))
                    ->orWhereHas('participante', fn ($parte) => $parte
                        ->where('razao_social', 'ilike', "%{$busca}%")
                        ->orWhere('documento', 'like', $digitos !== '' ? "%{$digitos}%" : '__sem_documento__'))
                    ->orWhereHas('cliente', fn ($parte) => $parte
                        ->where('nome', 'ilike', "%{$busca}%")
                        ->orWhere('razao_social', 'ilike', "%{$busca}%")
                        ->orWhere('nome_fantasia', 'ilike', "%{$busca}%")
                        ->orWhere('documento', 'like', $digitos !== '' ? "%{$digitos}%" : '__sem_documento__'));
            });
        }

        // Área do feito (Cível, Criminal, Fazenda Pública…): a única dimensão categórica confiável
        // da fonte, preenchida em 100% do corpus. O criminalista não quer a execução fiscal na
        // mesma lista.
        if ($area = trim((string) $request->get('area'))) {
            $query->where('area', $area);
        }

        // Arquivados: escondidos por padrão pelo scope global de `Processo`. `?arquivados=1` é o
        // único caminho até eles, e mostra SÓ eles — misturá-los ao acervo desfaria o motivo de
        // arquivar. É o que responde "cadê os processos do cliente que eu excluí".
        if ($request->boolean('arquivados')) {
            $query->somenteArquivados();
        }

        /*
         * Recorte por TRIBUNAL e GRAU (2026-09-06). Nasceu para a vigilância, que é uma assinatura
         * de parte × tribunal × grau: sem estes dois, um link vindo de lá cairia no acervo inteiro
         * da parte e não mostraria o que aquela assinatura de fato vigia (medido no INSS: 1.246
         * processos, 1.106 do 1º grau misturados a 140 do 2º).
         *
         * Tribunal também pode ser escolhido no acervo geral e no painel de cada cliente.
         * Links e formulários usam o mesmo recorte; ausente não filtra.
         *
         * 🔴 O grau é validado contra os valores que existem. Sem isso `?grau=9` viraria
         * `where grau = 9` e devolveria vazio: o usuário leria "não tenho processos" sobre um
         * acervo cheio — a pior resposta possível, porque é plausível.
         */
        if (in_array((string) $request->get('grau'), ['1', '2'], true)) {
            $query->where('grau', (int) $request->get('grau'));
        }

        if (preg_match('/^\d\.\d{2}$/', (string) $request->get('tribunal'))) {
            $query->where('tribunal', (string) $request->get('tribunal'));
        }

        // Pasta: só vale se for DESTA conta — id alheio é ignorado, sem filtrar nem vazar.
        if ($request->get('pasta') === 'sem-pasta') {
            $query->whereDoesntHave('pastas');
        }
        if (ctype_digit((string) $request->get('pasta'))
            && \App\Models\ProcessoPasta::where('user_id', $userId)->whereKey((int) $request->get('pasta'))->exists()) {
            $query->whereHas('pastas', fn ($q) => $q->whereKey((int) $request->get('pasta')));
        }

        if ($alvo !== null) {
            $query->where($alvo['tipo'].'_id', $alvo['id']);
        }

        if ($request->get('filtro') === 'monitorados') {
            $query->where('monitorado', true);
        } elseif ($request->get('filtro') === 'movimentados') {
            // "Mexeu e eu ainda não vi": a fila real de trabalho do advogado.
            //
            // Era `notificada_em IS NULL`, que parou de funcionar quando o gate de cobertura passou
            // a DRENAR a fila de aviso de processo sem assinatura — todo processo não pago ficava
            // com `notificada_em` preenchido e desaparecia justamente deste filtro, que é o que
            // alimenta a oferta de assinatura. O critério agora é o mesmo da tela: chegou depois da
            // última visita do usuário.
            $query->whereHas('movimentacoes', fn ($q) => $q
                ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
                ->tap($this->desdeAUltimaVisita('processo_movimentacoes')));
        } elseif ($request->get('filtro') === 'travados') {
            // A vitrine da conversão: processo SEM assinatura que movimentou depois da descoberta.
            // É exatamente o conjunto que o atalho "selecionar os que movimentaram" pré-marca — e
            // o mesmo que o bloco de oferta do painel conta, por isso a regra é uma função só.
            $this->somenteTravados($query);
        }

        // Faixas de recência da lista ("Mexeram em 30 dias", "Parados há mais de 6 meses"…).
        // A data é a da movimentação que a linha mostra; os cortes vêm do PHP, no dia de SP.
        $recencia = (string) $request->get('recencia');
        if (array_key_exists($recencia, RecenciaMovimentacao::FAIXAS)) {
            $ultima = RecenciaMovimentacao::sqlUltimaData();
            $cortes = RecenciaMovimentacao::cortes();
            match ($recencia) {
                'recente' => $query->whereRaw("{$ultima} >= ?", [$cortes['recente']]),
                'meses' => $query->whereRaw("{$ultima} >= ? and {$ultima} < ?", [$cortes['parado'], $cortes['recente']]),
                'parado' => $query->whereRaw("{$ultima} < ?", [$cortes['parado']]),
                'sem' => $query->whereDoesntHave('movimentacoes'),
            };
        }

        return $query;
    }

    /**
     * Quantos processos de cada faixa de recência o recorte tem (sem a própria faixa aplicada).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Processo>  $query
     * @return array<string, int>
     */
    private function resumoRecencia($query): array
    {
        $cortes = RecenciaMovimentacao::cortes();
        $base = (clone $query)->reorder()->setEagerLoads([])->toBase()
            ->select('processos.id')
            ->selectRaw(RecenciaMovimentacao::sqlUltimaData().' as ultima_data');

        $contagem = DB::query()->fromSub($base, 'p')
            ->selectRaw("case when ultima_data is null then 'sem' when ultima_data >= ? then 'recente'"
                ." when ultima_data >= ? then 'meses' else 'parado' end as faixa, count(*) as n",
                [$cortes['recente'], $cortes['parado']])
            ->groupBy('faixa')
            ->pluck('n', 'faixa');

        return collect(RecenciaMovimentacao::FAIXAS)
            ->map(fn ($rotulo, $faixa) => (int) ($contagem[$faixa] ?? 0))
            ->all();
    }

    /**
     * Uma página de processos na ordem de UTILIDADE, não cronológica: quem tem novidade primeiro,
     * depois os monitorados (é o que o usuário paga para acompanhar), e só então o resto do
     * acervo. A fonte ordena por distribuição, que não serve para nada aqui.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Processo>  $query
     * @return \Illuminate\Database\Eloquent\Collection<int, Processo>
     */
    private function pagina($query, int $page, int $perPage, string $ordem = self::ORDEM_PADRAO)
    {
        return $query
            ->withCount([
                'movimentacoes as movimentacoes_count',
                // Novidade não vista: é o que põe o processo no topo da fila de trabalho.
                //
                // O critério é `detectada_em > processos.visto_em`, e não `notificada_em IS NULL`:
                // o notificador marca `notificada_em` na própria varredura das 6h, então o contador
                // zerava antes do digest das 18h chegar — o usuário clicava no e-mail e via a
                // listagem intacta. "Avisado" não é "visto".
                'movimentacoes as nao_vistas_count' => $this->filtroAtosNaoVistos(),
                // Alteração cadastral conta como novidade pelo mesmo motivo que ela existe: a fonte
                // devolve só o estado atual, e mudança de vara ou de parte muitas vezes NÃO vem
                // acompanhada de movimentação. Fora daqui, o único aviso era o e-mail — e a tela
                // que ele mandava abrir não tinha o que mostrar.
                'alteracoes as alteracoes_novas_count' => $this->desdeAUltimaVisita('processo_alteracoes'),
                // TRAVADA: chegou depois da descoberta num processo SEM assinatura. Não é "novidade
                // que o usuário ainda não viu" — é novidade que ele ainda não COMPROU, e por isso
                // não zera quando ele abre a tela. Some quando ele assina.
                //
                // Conta aqui, e não em PHP, porque a listagem pagina 25 e a decisão de mostrar o
                // cadeado tem de vir na mesma query da linha.
                'movimentacoes as travadas_count' => fn ($q) => $q
                    ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
                    ->foraDaCobertura(),
            ])
            ->tap(fn ($q) => $this->aplicarOrdem($q, $ordem))
            // Desempate final SEMPRE, em toda ordenação: sem chave estável, duas páginas do mesmo
            // filtro podem repetir ou perder linhas (o PostgreSQL não promete ordem em empate, e
            // `prazo`/`valor` empatam muito — 60 dos 82 processos deste acervo têm prazo).
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();
    }

    /**
     * Ordenações oferecidas ao usuário. `utilidade` é o padrão e o que a tela sempre fez.
     *
     * Existe porque a ordem por utilidade era invisível E inegociável: o acervo já vinha ordenado
     * por "quem tem novidade primeiro", mas nada na tela dizia isso, e quem queria varrer por prazo
     * ou por valor da causa não tinha como.
     */
    public const ORDENS = [
        'utilidade' => 'Utilidade (novidade primeiro)',
        'prazo' => 'Prazo mais próximo',
        'movimentacao' => 'Movimentação mais recente',
        'valor' => 'Maior valor da ação',
    ];

    public const ORDEM_PADRAO = 'utilidade';

    /** @param  \Illuminate\Database\Eloquent\Builder<Processo>  $query */
    private function aplicarOrdem($query, string $ordem): void
    {
        match ($ordem) {
            // Prazo mais PRÓXIMO primeiro, e nulo por último: `NULLS LAST` explícito porque no
            // PostgreSQL o default de `ASC` é `NULLS LAST` mas de `DESC` é `NULLS FIRST` — deixar
            // implícito faria a mudança de sentido encher a primeira página de processos sem prazo.
            'prazo' => $query->orderByRaw(
                '(select max(m.prazo_inicio_em) from processo_movimentacoes m'
                .' where m.processo_id = processos.id) desc nulls last',
            ),
            // A data que a linha MOSTRA (fora do ruído quando há), não a de qualquer ato.
            'movimentacao' => $query->orderByRaw(RecenciaMovimentacao::sqlUltimaData().' desc nulls last'),
            'valor' => $query->orderByRaw('processos.valor_acao desc nulls last'),
            default => $this->ordenarPorUtilidade($query),
        };
    }

    /**
     * Novidade no topo, numa faixa só (ato novo OU alteração cadastral nova) e pelo SIM/NÃO, não
     * pela contagem: uma releitura marca dezenas de atos antigos de uma vez, e "quem tem mais" não
     * diz o que aconteceu por último. Dentro de cada faixa, o andamento mais recente primeiro (a
     * data que a linha mostra); a última verificação, o desempate antigo, era quase igual para
     * todos na mesma varredura.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Processo>  $query
     */
    private function ordenarPorUtilidade($query): void
    {
        [$atos, $bAtos] = $this->existeNaRelacao($query, 'movimentacoes', $this->filtroAtosNaoVistos());
        [$alteracoes, $bAlteracoes] = $this->existeNaRelacao($query, 'alteracoes', $this->desdeAUltimaVisita('processo_alteracoes'));

        $query->orderByRaw("({$atos} or {$alteracoes}) desc", [...$bAtos, ...$bAlteracoes])
            ->orderByDesc('monitorado')
            ->orderByRaw(RecenciaMovimentacao::sqlUltimaData().' desc nulls last');
    }

    /**
     * `exists(...)` de uma relação do processo com filtro, como o `withExists` monta, para compor
     * expressão no ORDER BY: o PostgreSQL não aceita alias de coluna dentro de expressão.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Processo>  $query
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function existeNaRelacao($query, string $relacao, \Closure $filtro): array
    {
        // Sem `noConstraints`, a relação de um model vazio traria `processo_id = null` junto.
        $rel = \Illuminate\Database\Eloquent\Relations\Relation::noConstraints(fn () => $query->getModel()->{$relacao}());
        $sub = $rel->getRelationExistenceQuery($rel->getRelated()->newQuery(), $query, ['*']);
        $filtro($sub);
        $base = $sub->mergeConstraintsFrom($rel->getQuery())->toBase();

        return ['exists('.$base->toSql().')', $base->getBindings()];
    }

    /** Ato do tribunal (fora do ruído) que o usuário ainda não viu: conta na linha e ordena a lista. */
    private function filtroAtosNaoVistos(): \Closure
    {
        return fn ($q) => $q
            ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
            ->tap($this->desdeAUltimaVisita('processo_movimentacoes'));
    }

    /** Ordenação pedida, validada contra o catálogo. Valor forjado degrada para o padrão. */
    private function ordemDaRequest(Request $request): string
    {
        $ordem = (string) $request->get('ordem', '');

        return isset(self::ORDENS[$ordem]) ? $ordem : self::ORDEM_PADRAO;
    }

    /**
     * Densidade da lista, LEMBRADA na sessão.
     *
     * Sessão e não query string: a escolha é preferência do usuário, não recorte do conteúdo —
     * carregar `densidade=` em toda URL sujaria os links, a paginação e o histórico do SPA, e
     * bastaria um link sem o parâmetro para a lista voltar sozinha ao outro modo.
     */
    private function densidadeDaRequest(Request $request): string
    {
        if (in_array($request->get('densidade'), ['compacto', 'detalhado'], true)) {
            $request->session()->put('processos.densidade', $request->get('densidade'));
        }

        return $request->session()->get('processos.densidade', 'detalhado');
    }

    /**
     * O prazo que importa em cada processo — o mais RECENTE que a trilha conhece.
     *
     * Sobe para o cabeçalho da linha porque é a informação mais cara do produto e vivia no rodapé
     * cinza, a zona de menor atenção: no acervo medido, 60 dos 82 processos têm prazo, e um deles
     * mostrava "Prazo a partir de 05/08" quando já era dia 06 — prazo correndo sussurrando.
     *
     * O mais recente, e não o mais próximo do futuro: prazo já iniciado é o que está CORRENDO, e é
     * ele que o advogado precisa ver. Prazo futuro aparece com outra cor.
     *
     * @param  list<int>  $processoIds
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Carbon>
     */
    private function prazosPorProcesso(array $processoIds): \Illuminate\Support\Collection
    {
        if ($processoIds === []) {
            return collect();
        }

        // `get()` e `mapWithKeys`, nunca `pluck('prazo', 'processo_id')`: o `pluck` do query builder
        // REESCREVE o select com as duas colunas pedidas, e o `max(prazo_inicio_em) as prazo` do
        // `selectRaw` era descartado silenciosamente — a coleção voltava vazia e o badge de prazo
        // simplesmente não aparecia, sem erro nenhum.
        return DB::table('processo_movimentacoes')
            ->whereIn('processo_id', $processoIds)
            ->whereNotNull('prazo_inicio_em')
            ->groupBy('processo_id')
            ->selectRaw('processo_id, max(prazo_inicio_em) as prazo')
            ->get()
            ->mapWithKeys(fn ($r) => [
                (int) $r->processo_id => \Illuminate\Support\Carbon::parse($r->prazo),
            ]);
    }

    /**
     * Filtro "entrou depois da última vez que o usuário abriu este processo".
     *
     * Subquery correlacionada com `processos.visto_em` — por isso o nome da tabela vem por
     * parâmetro em vez de a coluna ser adivinhada: movimentação e alteração usam a MESMA regra e
     * divergir entre as duas faria o badge contar uma e esquecer a outra.
     *
     * `visto_em` nulo ⇒ toda movimentação não histórica é nova. Só acontece em processo criado depois da migration, porque o
     * backfill carimbou o acervo existente.
     */
    private function desdeAUltimaVisita(string $tabela): \Closure
    {
        return function ($q) use ($tabela) {
            if ($tabela === 'processo_movimentacoes') {
                $q->novas();
            }

            return $q->where(fn ($w) => $w
                ->whereNull('processos.visto_em')
                ->orWhereColumn($tabela.'.detectada_em', '>', 'processos.visto_em'));
        };
    }

    /**
     * Movimentação de destaque de cada processo. Prefere a mais recente que NÃO seja ruído: 47% do
     * corpus é administrativo interno ("Remetidos os Autos para o Cartório Distribuidor"), e exibir
     * isso como a novidade do processo engana o usuário — ele conclui que nada relevante aconteceu.
     * Só quando não há nada além de ruído é que o ruído aparece.
     *
     * @param  list<int>  $processoIds
     * @return \Illuminate\Support\Collection<int, \App\Models\ProcessoMovimentacao>
     */
    private function ultimasMovimentacoes(array $processoIds): \Illuminate\Support\Collection
    {
        if ($processoIds === []) {
            return collect();
        }

        return \App\Models\ProcessoMovimentacao::query()
            ->whereIn('processo_id', $processoIds)
            ->orderByDesc('data')->orderByDesc('id')
            ->get()
            ->groupBy('processo_id')
            ->map(
                fn ($movs) => $movs->firstWhere('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
                    ?? $movs->first(),
            );
    }

    /**
     * Os compromissos que entram no painel — só os COBERTOS, e no máximo `ITENS_POR_BLOCO`.
     *
     * A fonte é a mesma `AgendaPrazos` de `/app/prazos`: uma regra própria aqui faria as duas
     * telas discordarem sobre o que está correndo, que é a divergência mais cara do produto
     * (memory feedback-fonte-unica-entre-features).
     *
     * **Fora do monitoramento não entra na lista, entra na contagem.** Em processo sem assinatura
     * a data do prazo é exatamente o que a trava comercial esconde — é o mesmo motivo pelo qual
     * `_linha-processo` não imprime o badge de prazo quando há novidade travada. A agenda completa
     * continua mostrando esses itens com a ressalva de cobertura; o painel só não os usa como
     * chamariz de urgência.
     *
     * Em curso ANTES dos futuros: prazo que já começou tem relógio correndo contra o advogado, e
     * é o único item desta tela cujo custo de perder é irreversível.
     *
     * @return array{itens: \Illuminate\Support\Collection<int, array<string,mixed>>, total: int, descobertos: int}
     */
    private function agendaDoPainel(int $userId): array
    {
        $compromissos = $this->agenda->montar($userId);
        [$cobertos, $descobertos] = $compromissos->partition(fn (array $c) => (bool) $c['monitorado']);

        $hoje = now()->startOfDay();
        [$emCurso, $futuros] = $cobertos->partition(fn (array $c) => $c['data']->lt($hoje));

        return [
            'itens' => $emCurso
                // Entre os que já começaram, o de ontem é o que ainda tem prazo sobrando — mesma
                // ordem do bloco "Em curso" da agenda.
                ->sortByDesc(fn (array $c) => $c['data']->timestamp)
                ->values()
                ->concat($futuros->values())
                // Vocabulário de distância pela fonte única (`PrazoRelativo`): a linha do acervo
                // usa o MESMO, e as duas convivem na mesma tela — quando cada uma tinha a própria
                // gramática, o painel dizia "Prazo em curso" e o card logo abaixo "PRAZO DESDE
                // 03/08/2026" para o mesmo prazo.
                //
                // `array_replace` e não `+`: a união de arrays PRESERVA a chave da esquerda, e
                // `cor` já vem do `AgendaPrazos` (âmbar) — o vermelho de "em curso" nunca chegaria
                // à tela, em silêncio.
                ->map(function (array $c) use ($hoje) {
                    $relativo = \App\Support\PrazoRelativo::de($c['data'], $hoje);

                    // Audiência guarda o roxo próprio: é data MARCADA pelo tribunal, não contagem
                    // que corre contra o advogado — pintá-la de vermelho diria a coisa errada.
                    if (($c['tipo'] ?? '') === \App\Services\Monitoramento\AgendaPrazos::TIPO_AUDIENCIA) {
                        unset($relativo['cor']);
                    }

                    return array_replace($c, $relativo);
                })
                // Um processo, uma linha. A unidade de ação aqui é o processo (abrir e despachar),
                // não o compromisso: o acervo medido tem feitos com dois e três prazos abertos, e
                // sem isto o painel repetia o mesmo número CNJ três vezes seguidas e empurrava os
                // outros clientes para fora do teto. A agenda continua listando um por um — lá a
                // unidade é a data.
                ->unique('processo_id')
                ->take(self::ITENS_POR_BLOCO)
                ->values(),
            'total' => $cobertos->count(),
            'descobertos' => $descobertos->count(),
        ];
    }

    /**
     * As movimentações que o usuário ainda não leu, em processos MONITORADOS.
     *
     * Monitorado só: em processo sem assinatura o que chegou depois da descoberta está travado, e
     * imprimir o teor aqui anularia a trava que o acervo e a linha do tempo sustentam. Esse
     * conjunto tem bloco próprio nesta tela — o da oferta.
     *
     * `visto_em` e não `notificada_em`: o notificador carimba na varredura das 6h, então contar
     * por aviso zerava a fila antes de o digest das 18h trazer o usuário até aqui. "Avisado" não é
     * "visto" — a mesma regra do acervo e do contador do topo.
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\ProcessoMovimentacao>
     */
    private function movimentacoesNaoVistas(int $userId): \Illuminate\Support\Collection
    {
        return \App\Models\ProcessoMovimentacao::query()
            ->novas()
            ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
            ->whereHas('processo', fn ($q) => $q
                ->where('user_id', $userId)
                ->where('monitorado', true)
                ->where(fn ($p) => $p->whereNull('processos.visto_em')
                    ->orWhereColumn('processo_movimentacoes.detectada_em', '>', 'processos.visto_em')))
            ->with([
                'processo:id,numero_cnj,numero_formatado,classe,assunto,tribunal,grau,foro,participante_id,cliente_id',
                'processo.participante:id,razao_social',
                'processo.cliente:id,tipo_pessoa,nome,razao_social,nome_fantasia',
            ])
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->limit(self::ITENS_POR_BLOCO)
            ->get();
    }

    /** O acervo do usuário reduzido aos processos travados — base do bloco de oferta do painel. */
    private function queryTravados(int $userId)
    {
        return $this->somenteTravados(Processo::query()->where('user_id', $userId));
    }

    /**
     * O recorte comercial: processo SEM assinatura que movimentou DEPOIS da descoberta.
     *
     * Uma definição só para o filtro do acervo e para o bloco do painel. Duas cópias fariam o
     * painel oferecer um número que a lista não confirma — e é sobre esse número que o usuário
     * clica em "assinar".
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Processo>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Processo>
     */
    private function somenteTravados($query)
    {
        return $query->where('monitorado', false)
            ->whereHas('movimentacoes', fn ($q) => $q
                ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
                ->foraDaCobertura());
    }

    /**
     * Quantas PARTES têm ao menos uma movimentação não vista — o "de quem cuidar hoje".
     *
     * A chave vem do `AcervoAgrupado` para o painel contar exatamente as partes que o acervo
     * mostra. Uma definição própria aqui já divergiu uma vez: um `coalesce` cru dos dois ids
     * colapsava `participante_id = 5` e `cliente_id = 5` na mesma chave (as sequências das duas
     * tabelas são independentes, então esse encontro é comum), e o painel dizia "em 1 parte"
     * enquanto o acervo abria 2 grupos.
     *
     * `avulso:{id}` dá a cada processo sem vínculo uma parte própria: somá-los como uma só faria
     * 30 processos avulsos com novidade aparecerem como um único cliente.
     */
    private function partesComNovidade(int $userId): int
    {
        return (int) (Processo::query()
            ->where('user_id', $userId)
            ->whereHas('movimentacoes', fn ($q) => $q->whereNull('notificada_em')
                ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO))
            ->selectRaw('count(distinct '.AcervoAgrupado::chaveParteSql("'avulso:' || id::text").') as partes')
            ->value('partes') ?? 0);
    }

    /**
     * O que painel e acervo compartilham: preço, saldo, carteira e as opções dos modais.
     *
     * @return array<string, mixed>
     */
    private function dadosComuns(int $userId): array
    {
        return [
            // Pastas para a busca do drawer "Colar vários" (`_modal-lote-cnj`, que vem em `_modais`).
            'pastasLote' => \App\Models\ProcessoPasta::paraDrawer($userId),
            // Oferta da busca por documento: uma linha por CHAMADA vendável, com o preço dela.
            'fontesBusca' => $this->fontesDeBusca(),
            // Cobertura do MONITORAMENTO — tudo que se vende, inclusive tribunal que só responde
            // por número de processo. Não confundir com a `coberturaPorDocumento()` da vigilância,
            // que é um subconjunto: lá o endereço é o CPF/CNPJ.
            // Com preço ANOTADO por tribunal: desde 2026-09-02 a varredura não custa o mesmo em
            // todo lugar (robô próprio tem escada por plano, a gêmea paga da InfoSimples não), e
            // um preço único no topo da tela deixou de valer para a lista inteira.
            'tribunaisCobertura' => $this->precos->anotarCoberturaMonitoramento(
                Auth::user(),
                $this->router->coberturaDetalhada(),
            ),
            // Nome do plano do usuário: o preço da lista é o DELE, e sem dizer qual plano está
            // sendo precificado a tabela lê como preço de tabela.
            'planoNome' => app(\App\Services\Entitlements\EntitlementService::class)->planFor(Auth::user())->nome,
            // Preço vigente do usuário (tabela + desconto do plano) — a mesma fonte que a
            // cobrança usa. Mostrar o preço cheio aqui e cobrar o com desconto (ou o contrário) é
            // o pior bug de billing. `precoVarredura` é o número CERTO; `mensalEstimado` é
            // projeção do ritmo atual e a tela precisa rotulá-la como tal.
            // Preço do MONITORAMENTO: mensal no Gratuito (2026-10-08), por verificação nos demais.
            'precoVarredura' => $this->precos->precoMonitoramentoDe(Auth::user()),
            'unidadeVarredura' => $this->precos->unidadeDe(Auth::user()),
            'mensalEstimado' => $this->precos->mensalEstimadoDe(Auth::user()),
            // O que JÁ saiu do caixa em varredura de processo nos últimos 30 dias, lido da trilha
            // de crédito. A projeção diz quanto deve custar; esta linha diz quanto está custando —
            // e as duas divergem de propósito (carteira nova, pausa por saldo, cadência afrouxada).
            'gastoMonitoramento30' => $this->precos->gastoUltimos30DiasDe(Auth::user()),
            'saldo' => $this->saldo->getBalance(Auth::user()),
            'totaisTopo' => [
                'monitorados' => Processo::where('user_id', $userId)->where('monitorado', true)->count(),
                // Mesma regra da listagem e da trilha: "não visto" é medido contra `visto_em` (a
                // leitura do usuário). Era `notificada_em IS NULL`, que o dreno do gate de cobertura
                // passou a preencher em todo processo sem assinatura — o número do topo caía para
                // perto de zero e a tela dizia que não havia nada a fazer.
                'nao_vistas' => \App\Models\ProcessoMovimentacao::query()
                    ->novas()
                    ->join('processos', 'processos.id', '=', 'processo_movimentacoes.processo_id')
                    ->where('processos.user_id', $userId)
                    ->whereNull('processos.arquivado_em')
                    ->where('processo_movimentacoes.tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
                    ->where(fn ($q) => $q->whereNull('processos.visto_em')
                        ->orWhereColumn('processo_movimentacoes.detectada_em', '>', 'processos.visto_em'))
                    ->count(),
                // Quantos processos movimentaram SEM assinatura — o tamanho da oferta. É o número
                // que o atalho de seleção em lote vai pré-marcar.
                'travados' => Processo::where('user_id', $userId)
                    ->where('monitorado', false)
                    ->whereHas('movimentacoes', fn ($q) => $q
                        ->where('tier', '!=', \App\Models\ProcessoMovimentacao::TIER_RUIDO)
                        ->foraDaCobertura())
                    ->count(),
            ],
            'clientes' => Cliente::where('user_id', $userId)
                // `is_empresa_propria` vem junto porque o modal separa "Minha empresa" dos demais:
                // a pasta virou obrigatória e a própria é o default honesto para processo do
                // escritório. Ver `ParteDoProcesso`.
                ->get(['id', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia', 'documento', 'is_empresa_propria'])
                ->sortBy(fn (Cliente $cliente) => mb_strtolower($cliente->nomeExibicao() ?: ($cliente->documento_formatado ?: 'Cliente #'.$cliente->id)))
                ->values(),
            // Lote da busca por documento em andamento. A espera saiu do modal e virou estado da
            // tela: com o id na URL ela sobrevive a reload, ao voltar do SPA e à aba fechada — o
            // modal não sobrevivia a nenhum dos três. Fica no comum porque painel e acervo são
            // duas aterrissagens possíveis da mesma busca.
            // Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md
            'loteBusca' => ctype_digit((string) request()->get('lote')) ? (int) request()->get('lote') : null,
            // Canal do progresso vivo. Viaja na URL pelo mesmo motivo do lote: sem ele, uma recarga
            // no meio da busca deixaria a tela sem saber em qual tribunal a consulta está e a
            // espera voltaria a ser um spinner cego.
            'tabBusca' => preg_match('/^[\w-]{1,64}$/', (string) request()->get('tab'))
                ? (string) request()->get('tab')
                : null,
        ];
    }

    /** Timeline completa de um processo. */
    public function show(Request $request, int $id)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        // `movimentacoes` com TETO: um feito antigo tem milhares, e o eager load sem limite
        // hidratava todas em memória a cada render (o smoke do TRT mediu 178 num processo só).
        // O teto vale para a trilha; a contagem honesta do rodapé vem de `withCount`.
        // `comArquivados()`: o processo dormente some do ACERVO, não do endereço dele. Link
        // antigo (e-mail de movimentação, PDF, histórico) não pode virar 404 porque o cadastro
        // dono foi excluído.
        $processo = Processo::comArquivados()
            ->where('user_id', Auth::id())
            ->with([
                'participante', 'cliente', 'alteracoes', 'vinculos.ligado',
                'movimentacoes' => fn ($q) => $q->limit(self::MOVIMENTACOES_MAX),
            ])
            ->withCount('movimentacoes')
            ->findOrFail($id);

        // Lido ANTES do carimbo: é este valor que decide o que a trilha marca como novo. Carimbar
        // primeiro apagaria o destaque na mesma request em que ele deveria aparecer — o usuário
        // abriria o processo vindo do e-mail e não veria nada realçado, que é o bug de origem.
        $vistoEm = $processo->visto_em;
        if (\Illuminate\Support\Facades\Schema::hasTable('processo_documentos')) {
            $processo->load('documentosDescobertos');
        }

        // A trilha única (movimentações + alterações + petições + audiências + marcos) vem do
        // service; a tela só desenha. `$movimentacoes` continua sendo passada porque é ela que
        // decide o banner de "primeira coleta a caminho" — petição antiga na timeline não prova
        // que já varremos o processo.
        $linhaDoTempo = $this->linhaDoTempo->montar($processo, vistoEm: $vistoEm);

        // Query crua de propósito: `Processo::update()` mexeria em `updated_at`, e abrir a tela
        // não é alteração do processo. Sem eventos também — visita não dispara observer.
        DB::table('processos')->where('id', $processo->id)->update(['visto_em' => now()]);

        $view = 'autenticado.processos.show';
        $progressoVarredura = \App\Services\Monitoramento\ProgressoVarredura::ler(
            (int) Auth::id(),
            (int) $processo->id,
        );
        $data = [
            'processo' => $processo,
            // O cadastro pode ser gravado antes do fim da coleta. Abrir o acervo só acompanha
            // a consulta existente; nunca despacha uma nova consulta ao tribunal.
            'consultaEmAndamento' => $progressoVarredura !== null && ! $progressoVarredura['concluido'],
            // A PRIMEIRA consulta ao tribunal terminou mal e ainda não há histórico dele: o desfecho
            // precisa sobreviver ao F5. Antes só o polling ao vivo dizia "o tribunal não respondeu";
            // recarregada, a tela ficava muda (processo 12159, 2026-09-30). O cartão religa o poll,
            // que lê o mesmo `ProgressoVarredura` e pinta a mensagem.
            'desfechoSemHistorico' => $progressoVarredura !== null && $progressoVarredura['concluido']
                && ($progressoVarredura['estado'] ?? null) !== 'concluido' && ! $processo->temHistoricoDoTribunal(),
            'movimentacoes' => $processo->movimentacoes,
            // Total real, para o rodapé não mentir quando a trilha bate no teto de 200.
            'totalMovimentacoes' => (int) ($processo->movimentacoes_count ?? $processo->movimentacoes->count()),
            'linhaDoTempo' => $linhaDoTempo,
            'contagensLinha' => $this->linhaDoTempo->contagens($linhaDoTempo),
            // Preço do MONITORAMENTO: mensal no Gratuito (2026-10-08), por verificação nos demais.
            'precoVarredura' => $this->precos->precoMonitoramentoDe(Auth::user()),
            'unidadeVarredura' => $this->precos->unidadeDe(Auth::user()),
            // Quanto o valor da causa vale hoje. Não persiste e não cobra — IPEADATA e BCB são
            // gratuitos. Ver docs/verticais/advocacia/feats/calculo-judicial-no-processo.md.
            'previaValor' => $this->previaValor->calcular($processo),
            'calculosDoProcesso' => $this->calculosDoProcesso($processo),
            // Partes com nome separado dos advogados e, quando o nome casa com EXATAMENTE um
            // cadastro do usuário, o link para a ficha. Ver docs/verticais/advocacia/feats/partes-do-processo.md
            'partes' => $this->partesDoProcesso($processo),
            /*
             * 🔴 O que o cliente precisa saber para LER esta ficha — não para comprá-la.
             *
             * A ressalva mora no chip da fonte (`especificidades[].leitura`) e já alimentava a
             * vitrine, o resultado da consulta e o e-mail de entrega. **Esta tela ficava de fora**,
             * e é justamente onde o processo é consultado depois: o TJDFT não publica valor da
             * causa, então o KPI saía "—" com cara de defeito nosso. Achado pelo usuário em
             * produção, no processo 11265 (2026-09-19).
             */
            'ressalvasFonte' => \App\Support\RessalvaDeLeitura::de((string) $processo->fonte_chave),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Partes do processo, legíveis e acionáveis.
     *
     * O card mostrava o texto cru da fonte, com nome e advogados grudados. Aqui o nome sai
     * separado, os advogados viram linha secundária e — quando o nome bate com EXATAMENTE um
     * cliente/participante do usuário — a ficha vira link.
     *
     * O documento (que é o que habilitaria consultar a parte) só existe quando ela já está no
     * cadastro: o e-SAJ manda o polo sem CPF/CNPJ, e nome não é chave.
     *
     * @return list<array<string,mixed>>
     */
    private function partesDoProcesso(Processo $processo): array
    {
        return array_map(function (array $parte) use ($processo) {
            $cadastro = $this->polos->noCadastro($processo->user_id, $parte['nome']);

            return $parte + [
                'cadastro' => $cadastro,
                'url' => $cadastro === null ? null : ($cadastro['tipo'] === 'cliente'
                    ? route('app.cliente.detalhes', $cadastro['id'])
                    : route('app.participante', $cadastro['id'])),
                // "Consultar esta parte" só existe com documento conhecido, e leva ao MESMO painel
                // à la carte de sempre (`?documento=` já resolve o alvo lá dentro). Sem fonte
                // pré-marcada: quem escolhe o que comprar é o usuário, e criar um segundo caminho
                // de cobrança aqui duplicaria a regra de preço em dois lugares.
                'consulta_url' => $cadastro === null || $cadastro['documento'] === null
                    ? null
                    : route('app.consulta.nova', ['documento' => $cadastro['documento']]),
            ];
        }, $this->polos->legiveis($processo));
    }

    /**
     * Cálculos de atualização judicial que apontam para este processo.
     *
     * O vínculo é por NÚMERO, não por FK: a decisão do porte de 2026-07-28 manteve
     * `calculos_atualizacao.numero_processo` como texto livre para que cálculo avulso — sem
     * processo no acervo — continuasse existindo. A comparação é por dígitos, do mesmo jeito que o
     * resto do sistema compara número de processo.
     *
     * @return \Illuminate\Support\Collection<int, CalculoAtualizacao>
     */
    private function calculosDoProcesso(Processo $processo): \Illuminate\Support\Collection
    {
        $atualizacoes = CalculoAtualizacao::doUsuario($processo->user_id)
            ->whereRaw("regexp_replace(coalesce(numero_processo, ''), '\\D', '', 'g') = ?", [$processo->numero_cnj])
            ->orderByDesc('updated_at')->limit(20)
            ->get(['id', 'titulo', 'data_correcao', 'updated_at'])
            ->each(fn ($calculo) => $calculo->setAttribute('tipo', 'atualizacao'));
        $custos = \App\Models\CalculoCustoProcesso::doUsuario($processo->user_id)
            ->whereRaw("regexp_replace(coalesce(numero_processo, ''), '\\D', '', 'g') = ?", [$processo->numero_cnj])
            ->orderByDesc('updated_at')->limit(20)
            ->get(['id', 'titulo', 'updated_at'])
            ->each(function ($calculo) {
                $calculo->setAttribute('tipo', 'custo');
                $calculo->setAttribute('data_correcao', null);
            });

        return $atualizacoes->toBase()->concat($custos)->sortByDesc('updated_at')->take(20)->values();
    }

    /**
     * O cálculo salvo mais recente deste processo, já com a memória rodada.
     *
     * É o que a prévia do cabeçalho NÃO é: a prévia corrige o valor da causa e nada mais, enquanto
     * o cálculo salvo carrega juros, multa e honorários do caso — os parâmetros que o advogado
     * definiu. Num relatório que vai ao cliente final, a prévia sozinha subestima o débito.
     *
     * Recalcula em vez de guardar total: a série de índices continua sendo publicada depois que o
     * usuário salvou, e um total congelado envelheceria em silêncio dentro do PDF.
     *
     * @return array{calculo:CalculoAtualizacao,memoria:array<string,mixed>}|null
     */
    private function calculoSalvoDoProcesso(Processo $processo): ?array
    {
        return $this->calculosSalvosDe(collect([$processo]))[$processo->numero_cnj] ?? null;
    }

    /**
     * O mesmo, para VÁRIOS processos — uma query só.
     *
     * O lote roda com até 40 processos. Chamar a versão de um por processo fazia 40 SELECTs em
     * `calculos_atualizacao`, cada um com `regexp_replace` sobre a coluna — expressão que nenhum
     * índice atende, então eram 40 varreduras sequenciais da tabela num único PDF. Aqui a
     * normalização acontece UMA vez, em SQL, e o casamento por dígitos é feito em memória.
     *
     * @param  \Illuminate\Support\Collection<int, Processo>  $processos
     * @return array<string, array{calculo:CalculoAtualizacao,memoria:array<string,mixed>}>
     *                                                                                      indexado pelo `numero_cnj` (só dígitos) do processo
     */
    private function calculosSalvosDe(\Illuminate\Support\Collection $processos): array
    {
        $numeros = $processos->pluck('numero_cnj')->filter()->unique()->values();

        if ($numeros->isEmpty()) {
            return [];
        }

        // Dono vem dos PRÓPRIOS processos, não de `Auth::id()`: o método precisa continuar correto
        // fora de uma request (comando, job) e o escopo por usuário é o que impede o cálculo de
        // outra conta com o mesmo número de entrar no relatório.
        $donos = $processos->pluck('user_id')->filter()->unique();

        if ($donos->count() !== 1) {
            return [];
        }

        $calculos = CalculoAtualizacao::doUsuario((int) $donos->first())
            ->whereRaw(
                "regexp_replace(coalesce(numero_processo, ''), '\\D', '', 'g') in (".
                    $numeros->map(fn () => '?')->implode(',').')',
                $numeros->all(),
            )
            ->with('lancamentos')
            // Mais recente por último: o `foreach` abaixo sobrescreve, então o que sobra no mapa é
            // o de `updated_at` maior — mesmo critério do `orderByDesc(...)->first()` de antes.
            ->orderBy('updated_at')
            ->get();

        $mapa = [];

        foreach ($calculos as $calculo) {
            $chave = Processo::normalizarNumero($calculo->numero_processo);

            // Fonte de índices fora do ar derruba a SEÇÃO, nunca o relatório: um PDF que falha
            // inteiro porque o IPEADATA caiu é pior que um PDF sem um bloco.
            $memoria = $this->memoriaAtualizacao->tentar(
                $this->memoriaAtualizacao->entradaDoModelo($calculo),
            );

            if ($memoria !== null) {
                $mapa[$chave] = ['calculo' => $calculo, 'memoria' => $memoria];
            }
        }

        return $mapa;
    }

    /**
     * Relatório PDF de UM processo — o entregável que o escritório repassa ao cliente final.
     *
     * Aceita o mesmo recorte da tela (`grupo` e `dias`): relatório de 500 eventos não é relatório.
     * Ver docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md.
     */
    public function relatorioPdf(Request $request, int $id)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        // `comArquivados()`: o processo dormente some do ACERVO, não do endereço dele. Link
        // antigo (e-mail de movimentação, PDF, histórico) não pode virar 404 porque o cadastro
        // dono foi excluído.
        $processo = Processo::comArquivados()
            ->where('user_id', Auth::id())
            ->with([
                'participante', 'cliente', 'alteracoes', 'vinculos.ligado',
                'movimentacoes' => fn ($q) => $q->limit(self::MOVIMENTACOES_MAX),
            ])
            ->findOrFail($id);

        $recorte = $this->recorteDoRelatorio($request);
        $numero = $processo->numero_formatado ?: $processo->numero_cnj;
        $vara = $processo->vara ?: ($processo->foro ?: '-');
        $calculo = $this->calculoSalvoDoProcesso($processo);
        $previa = $this->previaValor->calcular($processo);
        $brl = fn ($cents) => 'R$ '.number_format(((int) $cents) / 100, 2, ',', '.');
        $memoria = $calculo['memoria'] ?? null;
        $honorarios = $memoria ? (int) $memoria['sucumbenciais_cents'] + (int) $memoria['contratados_cents'] : 0;
        $valores = array_values(array_filter([
            $processo->valor_acao ? ['rotulo' => 'Valor da Causa', 'texto' => 'R$ '.number_format((float) $processo->valor_acao, 2, ',', '.').', declarado na distribuição'] : null,
            $previa ? ['rotulo' => 'Corrigido pelo '.$previa['indice_label'].': '.$brl($previa['total_cents']),
                'texto' => 'Só correção monetária desde '.$previa['data_base']->format('d/m/Y').(empty($previa['corrigido_ate']) ? '' : ', índice disponível até '.$previa['corrigido_ate'])
                    .'. Não inclui juros, multa, custas nem honorários.'] : null,
            $memoria ? ['rotulo' => 'Débito Atualizado: '.$brl($memoria['total_geral_cents']).($calculo['calculo']->titulo ? ', '.$calculo['calculo']->titulo : ''),
                'texto' => implode(', ', array_filter(['principal '.$brl($memoria['principal_atualizado_cents']), 'juros '.$brl($memoria['juros_total_cents']),
                    'multa '.$brl($memoria['multa_cents']), $memoria['regime_label'] ?? null, $memoria['base_legal'] ?? null,
                    $calculo['calculo']->data_correcao ? 'atualizado até '.$calculo['calculo']->data_correcao->format('d/m/Y') : null]))
                    .'. Parâmetros do cálculo salvo do escritório'.(empty($memoria['defasado']) ? '' : '; índice ainda não publicado para todo o período').'.'] : null,
            $honorarios > 0 ? ['rotulo' => 'Honorários, fora do Débito', 'texto' => 'sucumbenciais '.$brl($memoria['sucumbenciais_cents']).', contratados '.$brl($memoria['contratados_cents'])] : null,
        ]));
        $polos = array_filter($processo->polos ?? [], fn ($v) => trim((string) $v) !== '');

        return $this->pdfDeProcessos(collect([$processo]), $recorte, [
            'titulo' => 'Relatório do Processo',
            'chave' => 'processo|'.$processo->id.'|'.$recorte['rotulo'],
            'recorte' => ['Processo' => $numero, 'Vara' => $vara, 'Classe' => $processo->classe ?: '-', 'Recorte' => $recorte['rotulo']],
            'lembrete' => ['Processo' => $numero, 'Vara' => $vara],
            'avisos' => $processo->possivel_lacuna ? [['texto' => 'Há possível lacuna no histórico: confira o recorte e a origem antes de concluir.']] : [],
            'complemento' => implode(', ', array_filter([
                $processo->valor_acao ? 'Valor da Causa R$ '.number_format((float) $processo->valor_acao, 2, ',', '.') : null,
                $memoria ? 'Débito Atualizado '.$brl($memoria['total_geral_cents']) : null,
            ])),
            'secoes' => array_values(array_filter([
                $valores ? ['titulo' => 'Valores', 'icone' => 'dinheiro', 'itens' => $valores] : null,
                ['titulo' => 'Onde Tramita', 'icone' => 'predio', 'itens' => array_values(array_filter([
                    ['rotulo' => 'Tribunal', 'texto' => trim(($processo->tribunal ?: '-').($processo->grau ? ', '.$processo->grau.'º grau' : ''))],
                    ['rotulo' => 'Foro', 'texto' => $processo->foro ?: '-'],
                    ['rotulo' => 'Vara', 'texto' => $processo->vara ?: '-'],
                    $processo->juiz ? ['rotulo' => 'Juiz', 'texto' => $processo->juiz] : null,
                    ! empty($processo->extras['controle']) ? ['rotulo' => 'Controle', 'texto' => (string) $processo->extras['controle']] : null,
                    ! empty($processo->numeros_alternativos) ? ['rotulo' => 'Outros Números', 'texto' => collect($processo->numerosAlternativosDetalhados())
                        ->map(fn ($alt) => $alt['numero'].($alt['outro_tribunal'] ? ' ('.$alt['sigla'].')' : ''))->implode(', ')] : null,
                    ['rotulo' => 'Assunto', 'texto' => $processo->assunto ?: '-'],
                    ['rotulo' => 'Distribuição', 'texto' => $processo->distribuicao_em?->format('d/m/Y') ?: '-'],
                ]))],
                $polos ? ['titulo' => 'Partes', 'icone' => 'pessoas', 'itens' => array_map(fn ($polo, $parte) => ['rotulo' => (string) $polo, 'texto' => (string) $parte], array_keys($polos), $polos)] : null,
                $processo->vinculos->isNotEmpty() ? ['titulo' => 'Processos Ligados', 'icone' => 'balanca', 'itens' => $processo->vinculos->map(fn ($v) => [
                    'rotulo' => $v->numeroFormatado(), 'texto' => implode(', ', array_filter([$v->rotulo(), $v->classe, $v->motivo, $v->vinculado_em ? 'desde '.$v->vinculado_em->format('d/m/Y') : null])),
                ])->all()] : null,
            ])),
            'procedencia' => ['Fonte' => \App\Support\NomeFonte::de((string) $processo->fonte_chave) ?: ($processo->tribunal ?: '-'),
                'Última Verificação' => \App\Support\HoraBr::de($processo->ultima_verificacao_em ?? $processo->ultima_vez_visto_em) ?? '-'],
        ], 'processo_'.$processo->numero_cnj.'.pdf');
    }

    /**
     * Relatório PDF de TODOS os processos de uma PARTE, num documento só.
     *
     * A parte vem na chave canônica do acervo (`participante:12` / `cliente:5`, resolvida por
     * `alvoDaRequest`) — não em `?cliente=`. No acervo real os processos chegam vinculados ao
     * PARTICIPANTE, não ao cliente: uma versão que só aceitasse cliente nunca dispararia em
     * produção, e a existência dos dois campos é justamente o motivo de a chave ter prefixo.
     *
     * Teto de 40 processos pelo mesmo motivo do dossiê em lote: o render do dompdf é síncrono e a
     * trilha multiplica tabelas. Estourar o teto degrada para os 40 mais recentes com aviso na
     * capa, em vez de devolver erro ou um PDF truncado em silêncio.
     */
    public function relatorioLotePdf(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        // Parte inválida ou de outra conta devolve 404 em vez do acervo inteiro — que é o que um
        // filtro silenciosamente ignorado entregaria.
        $alvo = $this->alvoDaRequest($request);
        abort_if($alvo === null, 404);

        $buscaRelatorio = null;
        if ($request->has('busca')) {
            $request->validate(['busca' => 'required|integer|min:1']);
            $loteBusca = \App\Models\ConsultaLote::where('user_id', Auth::id())->findOrFail($request->integer('busca'));
            abort_unless(($this->alvoDoLote($loteBusca)['chave'] ?? null) === $alvo['chave'], 404);
            $buscaRelatorio = app(\App\Services\Monitoramento\ResultadoBuscaProcessos::class)->snapshot($loteBusca);
            $buscaRelatorio['lote_id'] = $loteBusca->id;
        }

        $query = Processo::where('user_id', Auth::id())
            ->where($alvo['tipo'] === 'participante' ? 'participante_id' : 'cliente_id', $alvo['id'])
            ->with(['participante', 'cliente', 'alteracoes', 'vinculos.ligado',
                'movimentacoes' => fn ($q) => $q->limit(self::MOVIMENTACOES_MAX)])
            ->orderByDesc('ultima_vez_visto_em')
            ->orderByDesc('id');

        if ($buscaRelatorio !== null) {
            $this->recortarBusca($query, $loteBusca, $buscaRelatorio);
            $query->reorder()->orderBy('numero_cnj')->orderBy('id');
        }
        $total = (clone $query)->count();
        $paginaRelatorio = 1;
        $volumesRelatorio = null;
        if ($buscaRelatorio !== null) {
            $request->validate(['volume' => 'sometimes|integer|min:1']);
            $paginaRelatorio = $request->integer('volume', 1);
            $totalVolumes = max(1, (int) ceil($total / self::LOTE_PDF_MAX));
            abort_if($paginaRelatorio > $totalVolumes, 404);
            $volumesRelatorio = ['atual' => $paginaRelatorio, 'total' => $totalVolumes, 'inicio' => ($paginaRelatorio - 1) * self::LOTE_PDF_MAX];
        }
        $processos = $query->offset(($paginaRelatorio - 1) * self::LOTE_PDF_MAX)->limit(self::LOTE_PDF_MAX)->get();
        $recorte = $this->recorteDoRelatorio($request);

        $nomeParte = $alvo['nome'] ?: ($alvo['documento'] ?: 'Parte');
        $calculos = $this->calculosSalvosDe($processos);
        $avisos = [];
        $secoes = [['titulo' => 'Processos', 'icone' => 'balanca', 'itens' => $processos->values()->map(fn (Processo $p, int $i) => [
            'rotulo' => ($volumesRelatorio['inicio'] ?? 0) + $i + 1 .'. '.($p->numero_formatado ?: $p->numero_cnj),
            'texto' => implode(', ', array_filter([$p->classe, $p->area, $p->tribunal, $p->monitorado ? 'monitorado' : null,
                $p->valor_acao ? 'valor da causa R$ '.number_format((float) $p->valor_acao, 2, ',', '.') : null,
                isset($calculos[$p->numero_cnj]) ? 'débito atualizado R$ '.number_format($calculos[$p->numero_cnj]['memoria']['total_geral_cents'] / 100, 2, ',', '.') : null,
            ])),
        ])->all()]];
        if ($total > $processos->count()) {
            $avisos[] = ['rotuloRessalva' => $volumesRelatorio ? 'Volume '.$volumesRelatorio['atual'].' de '.$volumesRelatorio['total'] : 'Recortado',
                'texto' => $volumesRelatorio
                    ? 'Até 40 processos por arquivo, em ordem de número. Os demais volumes saem da mesma tela.'
                    : 'Aqui vão os '.$processos->count().' processos mais recentes de '.number_format($total, 0, ',', '.').'. Gere um recorte menor para o restante.'];
        }
        if ($buscaRelatorio !== null) {
            $avisos[] = ['texto' => 'Resultado restrito aos acervos consultados: resposta vazia não comprova ausência de processos em outros sistemas, e somar as fontes de um tribunal não equivale à cobertura integral dele. Processo criminal não equivale a condenação; valor da causa não equivale a dívida.'];
            $secoes[] = ['titulo' => 'Cobertura da Busca '.$buscaRelatorio['lote_id'], 'icone' => 'lupa',
                'nota' => $buscaRelatorio['vinculo_exato'] ? null : 'Relação reconstruída pela janela da consulta',
                'itens' => array_map(fn ($f) => ['rotulo' => $f['nome'].': '.$f['rotulo'], 'texto' => implode(' ', array_filter([
                    ($f['limite_contratado'] ?? null) ? 'Escopo contratado: '.rtrim($f['limite_contratado'], '.').'.' : null,
                    $f['consultado_em'] ? 'Data informada: '.(\App\Support\HoraBr::de($f['consultado_em']) ?? $f['consultado_em']).'.'
                        : (($f['registrado_em'] ?? null) ? 'Atualização registrada pelo sistema: '.(\App\Support\HoraBr::de($f['registrado_em']) ?? $f['registrado_em']).'.' : 'Data não informada pela fonte.'),
                    ...$f['ressalvas'],
                ]))], $buscaRelatorio['fontes'])];
            $secoes[] = ['titulo' => 'Respostas Desta Busca', 'icone' => 'documento', 'itens' => $processos->flatMap(fn (Processo $p) => array_map(
                fn ($o) => ['rotulo' => ($p->numero_formatado ?: $p->numero_cnj).($o ? ', '.$o['nome'] : ''), 'texto' => $o === null
                    ? 'Sem relação individual guardada para comprovar origem, participação e situação nesta busca.'
                    : implode(' ', array_filter([$o['graus'] ? 'Acervo da fonte: grau(s) '.implode(', ', $o['graus']).'.' : null,
                        'Instância informada: '.($o['instancia_informada'] ?? (isset($o['grau_informado']) ? $o['grau_informado'].'º grau' : 'não informada nesta resposta')).'.',
                        'Participação informada: '.($o['participacao'] ?: 'não informada pela fonte').'.',
                        'Situação informada: '.($o['situacao'] ?: 'não informada pela fonte').'.']))],
                $buscaRelatorio['ocorrencias'][$p->numero_cnj] ?? [null]))->all()];
        }

        return $this->pdfDeProcessos($processos, $recorte, [
            'titulo' => 'Relatório de Processos',
            'chave' => 'processos-lote|'.$alvo['chave'].'|'.($buscaRelatorio['lote_id'] ?? '').'|'.$paginaRelatorio.'|'.$recorte['rotulo'],
            'recorte' => array_filter(['Parte' => $nomeParte, 'Documento' => $alvo['documento'] ? \App\Support\Documento::formatar($alvo['documento']) : null,
                'Processos' => $volumesRelatorio ? $processos->count().' de '.number_format($total, 0, ',', '.').', Volume '.$volumesRelatorio['atual']
                    : number_format($total, 0, ',', '.'), 'Recorte' => $recorte['rotulo']]),
            'lembrete' => ['Parte' => \Illuminate\Support\Str::limit($nomeParte, 48), 'Recorte' => $recorte['rotulo']],
            'colunas' => ['quem' => 'Processo'],
            'avisos' => $avisos,
            'secoes' => $secoes,
            'vazio' => $buscaRelatorio !== null ? 'Nenhum Processo no Recorte desta Busca' : 'Nenhum Evento no Recorte',
            'procedencia' => ['Parte' => $nomeParte, 'Processos Neste PDF' => (string) $processos->count()],
        ], 'processos_'.\Illuminate\Support\Str::slug($alvo['nome'] ?: 'parte')
            .($buscaRelatorio !== null ? '_busca_'.$loteBusca->id.'_volume_'.$paginaRelatorio : '').'.pdf');
    }

    /**
     * O PDF de um ou mais processos: a linha do tempo do recorte, do evento mais recente ao mais antigo, agrupada
     * por dia. No lote, cada linha diz de que processo é. O que tem prazo abre o documento em "Pedem Atenção".
     *
     * @param  \Illuminate\Support\Collection<int, Processo>  $processos
     * @param  array<string, mixed>  $doc
     */
    private function pdfDeProcessos(\Illuminate\Support\Collection $processos, array $recorte, array $doc, string $arquivo)
    {
        $icones = ['prazo' => 'relogio', 'andamento' => 'documento', 'alteracao' => 'historico', 'audiencia' => 'pessoas',
            'peticao' => 'enviar', 'interno' => 'alfinete', 'marco' => 'alvo'];
        $linhas = $processos->flatMap(fn (Processo $p) => $this->eventosDoRelatorio($p, $recorte)
            ->filter(fn (array $e) => $e['data'] !== null)
            ->map(fn (array $e) => ['instante' => $e['data']] + \App\Support\Pdf\Exportacao::quando($e['data'], comHora: false) + [
                'quem' => $p->numero_formatado ?: $p->numero_cnj,
                'icone' => $icones[$e['grupo'] ?? ''] ?? 'documento',
                'grupo' => $e['grupo'] ?? 'andamento',
                'acao' => (string) $e['titulo'],
                'descricao' => implode('. ', array_filter([
                    ($e['tipo'] ?? null) === 'alteracao'
                        ? 'De '.(($e['de'] ?? '') ?: '-').' para '.(($e['para'] ?? '') ?: '-').', detectado nesta data (o tribunal não informa quando mudou)'
                        : $this->restoDoTeor((string) $e['titulo'], (string) ($e['texto'] ?? '')),
                    ! empty($e['prazo_em']) ? 'Prazo a partir de '.$e['prazo_em']->format('d/m/Y') : null,
                ])),
                'alerta' => ! empty($e['prazo_em']),
            ]))
            ->sortByDesc(fn (array $l) => $l['instante']->getTimestamp())->values();
        $prazos = $linhas->where('alerta', true);
        $inicio = $processos->min(fn (Processo $p) => $p->primeira_vez_em);
        $doc['procedencia'] = ['Gerado por' => trim(Auth::user()->name.' '.Auth::user()->sobrenome)] + $doc['procedencia'];

        $pdf = \App\Support\Pdf\Exportacao::pdf($doc + [
            'prefixo' => 'PR',
            'acaoLiteral' => true,
            'tipo' => 'proc',
            'unidade' => ['Evento', 'Eventos'],
            'rotuloTotal' => 'Eventos no Recorte',
            'colunas' => [],
            'larguras' => ['quem' => 196],
            'quemMono' => true,
            'porTipo' => $linhas->countBy('grupo')->sortDesc()->map(fn ($n, $grupo) => ['icone' => $icones[$grupo] ?? 'documento',
                'rotulo' => LinhaDoTempoProcesso::GRUPOS[$grupo]['label'] ?? 'Outros', 'n' => $n])->values()->all(),
            'atencao' => ['rotulo' => ['Prazo', 'Prazos'], 'total' => $prazos->count(), 'linhas' => $prazos->take(5)
                ->map(fn (array $l) => ['quando' => $l['instante']->format('d/m/Y')] + $l)->all()],
            'restante' => 'ficam na tela de cada processo, na plataforma',
            'vazio' => 'Nenhum Evento no Recorte',
            'nota' => 'Serviço auxiliar de acompanhamento processual: não substitui a consulta ao Diário de Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo. '
                .'O tribunal devolve só as 5 últimas movimentações por consulta, então a trilha de andamentos começa '
                .($inicio ? 'em '.$inicio->format('d/m/Y').', ' : '').'quando o acompanhamento começou.',
        ], $linhas, $linhas->count());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$arquivo.'"',
        ]);
    }

    /** O teor da movimentação sem o trecho que já saiu como título. */
    private function restoDoTeor(string $titulo, string $texto): string
    {
        $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
        $base = rtrim($titulo, '…');
        if ($base === '' || ! str_starts_with($texto, $base)) {
            return $texto === $titulo ? '' : $texto;
        }
        $resto = trim(mb_substr($texto, mb_strlen($base)));

        return $resto !== '' && str_ends_with($titulo, '…') ? '…'.$resto : $resto;
    }

    /** Teto de processos por PDF em lote. */
    private const LOTE_PDF_MAX = 40;

    /**
     * Recorte pedido pela tela, já validado. Grupo desconhecido e período fora da lista viram
     * "tudo" — o PDF nunca sai vazio por causa de query param inventado.
     *
     * @return array{grupo:?string,dias:?int,rotulo:string}
     */
    private function recorteDoRelatorio(Request $request): array
    {
        $grupo = (string) $request->query('grupo', '');
        $grupo = isset(LinhaDoTempoProcesso::GRUPOS[$grupo]) ? $grupo : null;

        $dias = (int) $request->query('dias', 0);
        $dias = in_array($dias, [30, 90, 180, 365], true) ? $dias : null;

        $partes = array_filter([
            $grupo !== null ? LinhaDoTempoProcesso::GRUPOS[$grupo]['label'] : null,
            $dias !== null ? "Últimos {$dias} Dias" : null,
        ]);

        return [
            'grupo' => $grupo,
            'dias' => $dias,
            'rotulo' => $partes === [] ? 'Trilha Completa' : implode(', ', $partes),
        ];
    }

    /**
     * @param  array{grupo:?string,dias:?int,rotulo:string}  $recorte
     * @return \Illuminate\Support\Collection<int, array<string,mixed>>
     */
    private function eventosDoRelatorio(Processo $processo, array $recorte): \Illuminate\Support\Collection
    {
        // Sem teto ANTES do filtro: o recorte precisa ver a trilha inteira, senão um relatório de
        // "últimos 90 dias" sairia sem eventos que estão dentro da janela.
        $eventos = $this->linhaDoTempo->montar($processo, null)
            // Os cards COMERCIAIS ficam de fora: são aviso para o ASSINANTE, não fato do processo.
            // Este PDF sai com a marca do escritório e é repassado ao cliente final — mandar junto
            // um "ative o monitoramento" ou um "Assine para ver" seria upsell do OficialData dentro
            // do entregável do advogado, e ainda contaria ao cliente dele que o caso não está sendo
            // acompanhado. Ver docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md.
            //
            // Pela LISTA e não por um tipo nomeado à mão: o filtro já nasceu citando só `trava` e
            // o card `travado` entrou depois, vazando "Assine para ver" para o PDF.
            ->reject(fn (array $e) => in_array(
                $e['tipo'] ?? null,
                LinhaDoTempoProcesso::TIPOS_COMERCIAIS,
                true,
            ));

        if ($recorte['grupo'] !== null) {
            $eventos = $eventos->where('grupo', $recorte['grupo']);
        }

        if ($recorte['dias'] !== null) {
            $limite = now()->subDays($recorte['dias'])->startOfDay();
            $eventos = $eventos->filter(fn ($e) => $e['data']->greaterThanOrEqualTo($limite));
        }

        return $eventos->values();
    }

    /**
     * Checagem de cobertura ANTES de cobrar — o formulário chama no blur do campo.
     *
     * Existe porque a cobertura não é nacional (7 de 27 estaduais). Deixar o usuário assinar e
     * descobrir depois que o tribunal não é atendido seria vender silêncio.
     */
    /**
     * Consulta ÚNICA do processo no tribunal (sem monitoramento recorrente) — ver
     * `App\Services\Monitoramento\ConsultaUnicaProcesso`. Cobra uma verificação; o cartão de espera da
     * tela do processo acompanha até o desfecho.
     */
    public function consultarUmaVez(int $id, ConsultaUnicaProcesso $consulta)
    {
        $processo = Processo::comArquivados()->where('user_id', Auth::id())->findOrFail($id);
        $r = $consulta->iniciar(Auth::user(), $processo);

        return response()->json($r + ['processo_id' => $processo->id], $r['ok'] ? 200 : 422);
    }

    public function consultarNumero(Request $request, ConsultaUnicaProcesso $consulta)
    {
        $validacao = Validator::make($request->all(), [
            'numero' => ['required', 'string', 'max:25', 'regex:/^(?:\d{20}|\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})$/D'],
            'preco_confirmado' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
        ], ['numero.regex' => 'Número de processo fora do padrão CNJ.']);
        if ($validacao->fails()) {
            return response()->json(['ok' => false, 'erro' => $validacao->errors()->first()], 422);
        }

        $dados = $validacao->validated();
        $numero = Processo::normalizarNumero($dados['numero']);
        if (! NumeroCnj::dvValido($numero)) {
            return response()->json(['ok' => false, 'erro' => 'Número de processo fora do padrão CNJ.'], 422);
        }

        $resultado = DB::transaction(function () use ($consulta, $dados, $numero) {
            $user = Auth::user();
            $processo = Processo::comArquivados()->lockForUpdate()->firstOrCreate(
                ['user_id' => $user->id, 'numero_cnj' => $numero],
                [
                    'numero_formatado' => Processo::formatarNumero($numero),
                    'tribunal' => Processo::tribunalDoNumero($numero),
                    'grau' => Processo::grauDoNumero($numero),
                    'monitorado' => false,
                ],
            );
            $r = $consulta->iniciar($user, $processo, (float) $dados['preco_confirmado']);
            if (! $r['ok']) {
                throw new HttpResponseException(response()->json(
                    ['ok' => false, 'erro' => $r['erro']],
                    ($r['preco_alterado'] ?? false) ? 409 : 422,
                ));
            }

            // A confirmação pelo CNJ traz de volta a mesma linha e o histórico da Carteira.
            if ($processo->arquivado_em !== null || $processo->excluido_em !== null) {
                $processo->update(['arquivado_em' => null, 'excluido_em' => null]);
            }

            return $r + ['processo_id' => $processo->id];
        });

        return response()->json($resultado);
    }

    public function verificarCobertura(Request $request)
    {
        $numero = Processo::normalizarNumero((string) $request->input('numero', ''));
        $processo = Processo::comArquivados()->where('user_id', Auth::id())
            ->where('numero_cnj', $numero)->first();
        $motivo = $this->router->motivoNaoCobre($numero, $processo?->grau);
        $fonte = $motivo === null ? $this->precos->chaveFonteDe($numero, $processo?->grau) : null;
        $preco = $motivo === null ? round($this->precos->porVarreduraDe(Auth::user(), $fonte, $processo), 2) : null;
        $consultaInicial = ! $processo || ($processo->ultima_verificacao_em === null
            && ! $processo->temHistoricoDoTribunal());

        return response()->json([
            'coberto' => $motivo === null,
            'motivo' => $motivo,
            'portal_oficial_url' => \App\Support\Monitoramento\PortalProcessualOficial::url($numero, $processo?->grau ?? 1),
            'numero_formatado' => Processo::formatarNumero($numero),
            'tribunal' => Processo::tribunalDoNumero($numero),
            'preco_verificacao' => $preco,
            'preco_inicial' => $consultaInicial ? $preco : 0.0,
            'consulta_inicial' => $consultaInicial,
            // Agenda: o monitoramento pode ser mensal; a consulta avulsa mantém seu contrato.
            'monitoramento' => $motivo === null ? [
                'preco' => $this->precos->precoMonitoramentoDe(Auth::user(), $fonte, $processo),
                'unidade' => $this->precos->unidadeDe(Auth::user()),
                'frequencia_minima_dias' => $this->precos->frequenciaMinimaDias(Auth::user(), $fonte),
            ] : null,
            'ja_monitorado' => (bool) $processo?->monitorado,
            'processo_id' => $processo?->id,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * O que o botão "Monitorar" de um processo listado num card de resultado pode oferecer.
     *
     * Leve e sem custo: não cria processo, não assina, não consulta. Responde as DUAS opções juntas
     * (decisão de 2026-09-29) — monitorar AQUELE processo e vigiar o CPF/CNPJ do alvo no tribunal,
     * que é quem avisa de processo NOVO. As duas perguntam ao `TribunalRouter`, cuja cobertura sai
     * do `FonteRegistry`: fonte processual nova entra na oferta sem mexer aqui.
     *
     * 🔴 O alvo da vigilância é lido do RESULTADO, com a posse conferida no WHERE — nunca do
     * payload. `consulta_resultados` não tem `user_id`; a dona é a ficha do alvo.
     *
     * Confirmar é pelas rotas de sempre (`/app/processos/monitorar`, `/app/vigilancia`), ambas com
     * `preco_confirmado`. Spec: docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md
     */
    public function opcoesDoCard(Request $request, \App\Services\Monitoramento\VigilanciaPartes $vigilancias)
    {
        $validado = $request->validate([
            // Vazio = atalho "Cotar monitoramento de partes" da lista, sem processo específico.
            'numero' => ['nullable', 'string', 'max:40'],
            'resultado_id' => ['nullable', 'integer'],
        ]);

        $user = Auth::user();
        $parte = null;

        // A prévia precifica ~25 destinos de vigilância, e cada preço resolve de novo o dono da
        // conta e a assinatura (`accountOwner()` só reusa a relação se ela já estiver carregada):
        // eram ~750 queries e 1,4 s por clique. Carregada uma vez, cai para ~100 com preço
        // idêntico — `account_subscriptions.user_id` é único, a relação é a mesma linha.
        $user->loadMissing(['subscription.plan', 'accountMembership.account.owner.subscription.plan']);

        if (! empty($validado['resultado_id'])) {
            $resultado = \App\Models\ConsultaResultado::with(['participante', 'cliente'])->find($validado['resultado_id']);
            $parte = $resultado?->participante ?: $resultado?->cliente;

            if (! $parte || (int) $parte->user_id !== (int) $user->id) {
                return response()->json(['erro' => 'Resultado não encontrado.'], 404);
            }
        }

        $bruto = trim((string) ($validado['numero'] ?? ''));
        $numero = Processo::normalizarNumero($bruto);
        $tribunal = Processo::tribunalDoNumero($numero);

        // Sem número (atalho de vigilância da lista) não há processo a precificar. Número fora do
        // CNJ (TCU) também não: dizer o porquê em vez de "fora do padrão", que soa a erro do cliente.
        $processo = match (true) {
            $bruto === '' => null,
            $tribunal === null => [
                'coberto' => false,
                'motivo' => 'Este processo não segue a numeração do CNJ (é de órgão como o TCU), e ainda não acompanhamos esse órgão.',
                'portal_oficial_url' => null,
                'ja_monitorado' => false,
                'processo_id' => null,
            ],
            default => $this->verificarCobertura(new Request(['numero' => $numero]))->getData(true),
        };

        return response()->json([
            'numero' => $tribunal !== null ? $numero : ($bruto !== '' ? $bruto : null),
            'numero_formatado' => $tribunal !== null ? Processo::formatarNumero($numero) : ($bruto !== '' ? $bruto : null),
            'tribunal' => $tribunal,
            'tribunal_sigla' => $tribunal !== null ? TribunalCnj::sigla($tribunal) : null,
            // O que o número diz do processo, com ou sem cobertura (justiça, tribunal, estado, ano).
            'identificacao' => $bruto !== '' ? \App\Support\Monitoramento\NumeroCnj::identificar($bruto) : [],
            // Vínculo do processo com a mesma parte do card — o `monitorar()` confere a posse de novo.
            'cliente_id' => $parte instanceof Cliente ? $parte->id : null,
            'participante_id' => $parte instanceof Participante ? $parte->id : null,
            'processo' => $processo,
            'vigilancia' => $this->opcoesVigilancia($vigilancias, $user, $parte, $tribunal),
            // O que não cobrimos hoje pode virar cobertura: o pedido do cliente é o sinal de qual
            // tribunal ou órgão abrir primeiro. Canal COMERCIAL (`config/support.php`): pedido de
            // cobertura não é defeito da plataforma, e o técnico toca um celular pessoal.
            'suporte_url' => $this->urlPedidoCobertura($bruto, $tribunal, $parte),
        ]);
    }

    /** WhatsApp comercial com o pedido já escrito: qual processo, qual órgão, de quem. */
    private function urlPedidoCobertura(string $numero, ?string $tribunal, $parte): ?string
    {
        $base = trim((string) config('support.comercial_whatsapp_url'));

        if ($base === '') {
            return null;
        }

        $onde = $tribunal !== null ? ' no '.TribunalCnj::sigla($tribunal) : '';
        $texto = $numero !== ''
            ? "Olá! Quero acompanhar o processo {$numero}{$onde}, que a OficialData ainda não cobre. Conseguem incluir?"
            : 'Olá! Quero vigiar processos novos de um CPF/CNPJ num tribunal que a OficialData ainda não cobre. Conseguem incluir?';

        // Aspas e ponto final soltos vêm do cadastro importado (`'' SISTAL … LTDA.''`, lote 795) e
        // estragariam a frase que o cliente envia.
        $nome = rtrim(trim((string) ($parte->razao_social ?? $parte->nome ?? ''), " \t'\"`"), '.');

        if ($nome !== '') {
            $texto .= " Parte: {$nome}.";
        }

        return $base.(str_contains($base, '?') ? '&' : '?').'text='.rawurlencode($texto);
    }

    /**
     * Vigilância do CPF/CNPJ do alvo: TODOS os destinos vendáveis por documento, com o preço de
     * cada um, e o tribunal do processo pré-selecionado quando ele está entre eles.
     *
     * Todos, e não só o do processo, porque a vigilância é da PARTE: o card do TCU não tem tribunal
     * judicial nenhum e ainda assim o cliente quer saber se o CNPJ aparece em processo novo. A
     * lista sai de `coberturaPorDocumento()` (FonteRegistry) — tribunal novo entra sozinho.
     *
     * @return array<string,mixed>
     */
    private function opcoesVigilancia(\App\Services\Monitoramento\VigilanciaPartes $vigilancias, $user, $parte, ?string $tribunal): array
    {
        $motivo = match (true) {
            ! $vigilancias->habilitada() => 'A vigilância de partes ainda não está disponível.',
            $parte === null => 'Esta consulta não está ligada a um cliente ou participante do seu cadastro.',
            \App\Support\Documento::normalizar((string) $parte->documento) === '' => 'Esta parte não tem CPF/CNPJ cadastrado.',
            default => null,
        };

        if ($motivo !== null) {
            return ['disponivel' => false, 'motivo' => $motivo];
        }

        $frequencia = $vigilancias->cadenciaPadrao();
        $colunaParte = $parte instanceof Cliente ? 'cliente_id' : 'participante_id';
        $ativas = \App\Models\VigilanciaParte::where('user_id', $user->id)
            ->where($colunaParte, $parte->id)
            ->where('status', '!=', \App\Models\VigilanciaParte::STATUS_CANCELADA)
            ->get(['tribunal', 'grau'])
            ->map(fn ($v) => $v->tribunal.'|'.$v->grau)
            ->all();

        $destinos = [];

        foreach ($this->router->coberturaPorDocumento() as $linha) {
            foreach ($linha['graus'] as $grau) {
                $destinos[] = [
                    'tribunal' => $linha['segmento'],
                    'sigla' => $linha['sigla'],
                    'descricao' => $linha['descricao'],
                    'grau' => (int) $grau,
                    // O mesmo cálculo que `assinarUma()` crava na linha — é o que a cobrança debita.
                    'preco_mensal' => $vigilancias->precoMensal($frequencia, $user, $linha['segmento'], (int) $grau),
                    'ja_ativa' => in_array($linha['segmento'].'|'.$grau, $ativas, true),
                ];
            }
        }

        if ($destinos === []) {
            return ['disponivel' => false, 'motivo' => 'Nenhum tribunal atende vigilância por CPF/CNPJ agora.'];
        }

        // Mesma instância do monitoramento: o número não diz o grau, e é no 1º que vive o volume.
        $sugerido = $tribunal !== null && collect($destinos)->contains(fn ($d) => $d['tribunal'] === $tribunal && $d['grau'] === 1)
            ? $tribunal.'|1'
            : null;

        return [
            'disponivel' => true,
            'motivo' => null,
            'alvo' => $parte instanceof Cliente ? 'cliente:'.$parte->id : 'participante:'.$parte->id,
            'parte' => $parte->razao_social ?? $parte->nome ?? null,
            'frequencia_dias' => $frequencia,
            'cadencia' => $vigilancias->rotuloCadencia($frequencia),
            'sugerido' => $sugerido,
            // Tribunal do processo que NÃO se vigia por documento (TRT só por número, fora da
            // cobertura): a tela avisa, e oferece os outros.
            'tribunal_do_processo_coberto' => $tribunal === null ? null : $sugerido !== null,
            'destinos' => $destinos,
        ];
    }

    public function monitorar(Request $request)
    {
        $validado = $request->validate([
            'numero' => ['required', 'string', 'max:40'],
            'cliente_id' => ['nullable', 'integer'],
            'participante_id' => ['nullable', 'integer'],
            // Período de verificação escolhido pelo cliente; ausente = automático.
            'periodo' => ['nullable', 'integer'],
            'preco_confirmado' => ['sometimes', 'numeric', 'min:0'],
            'preco_monitoramento_confirmado' => ['sometimes', 'numeric', 'min:0'],
        ]);

        // A prévia pode envelhecer entre abrir o modal e confirmar (plano/fonte alterados).
        // O clique gratuito também envia zero: preço novo exige uma nova decisão, sem despacho.
        if (array_key_exists('preco_confirmado', $validado) || array_key_exists('preco_monitoramento_confirmado', $validado)) {
            $previa = $this->verificarCobertura($request)->getData(true);
            $mudouConsulta = array_key_exists('preco_confirmado', $validado)
                && round((float) $validado['preco_confirmado'], 2) !== round((float) $previa['preco_verificacao'], 2);
            $mudouMonitoramento = array_key_exists('preco_monitoramento_confirmado', $validado)
                && round((float) $validado['preco_monitoramento_confirmado'], 2) !== round((float) ($previa['monitoramento']['preco'] ?? 0), 2);
            if ($previa['coberto'] && ($mudouConsulta || $mudouMonitoramento)) {
                return response()->json([
                    'ok' => false,
                    'erro' => 'O preço mudou. Confira o valor atualizado antes de confirmar.',
                ], 409);
            }
        }

        // Escopo do dono e escolha da pasta moram em `ParteDoProcesso`, chamado lá dentro pelo
        // `MonitorarProcessoService`. Até 2026-09-16 este trecho ZERAVA em silêncio o id que não
        // fosse do usuário: o vínculo sumia, o processo nascia órfão e ninguém ficava sabendo.
        // Agora id alheio é 422 — descartar dado é pior que recusar.
        // Desde 2026-10-21 a pasta é OPCIONAL aqui (decisão do Felipe, revertendo a obrigatoriedade
        // de 2026-09-16): sem cliente o processo fica órfão de propósito e NÃO cai na empresa
        // própria, cujo documento a varredura buscaria sem ser parte do processo.
        $r = $this->monitorar->ativar(
            Auth::user(),
            $validado['numero'],
            $validado['cliente_id'] ?? null,
            $validado['participante_id'] ?? null,
            $validado['periodo'] ?? null,
            semPastaPermitido: true,
        );

        if (! $r['ok']) {
            // `codigo` é o que deixa a tela reagir: `sem_parte` abre o caminho de cadastro em vez
            // de mostrar um erro sem saída.
            return response()->json([
                'ok' => false,
                'erro' => $r['erro'],
                'codigo' => $r['codigo'] ?? null,
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'processo_id' => $r['processo']->id,
            'numero_formatado' => $r['processo']->numero_formatado,
            // Busca abatida: o usuário precisa VER o dinheiro voltar, senão a promessa da tela de
            // busca ("abatemos no primeiro processo") vira texto que ninguém confere.
            'abatido' => $r['abatido'],
        ]);
    }

    /**
     * Liga o monitoramento de VÁRIOS processos — o desfecho da busca por documento.
     *
     * A busca em si não é feita aqui: ela é uma consulta à la carte comum (a mesma que o painel
     * de consulta executa), porque é uma chamada paga ao provedor e reusar o motor evita um
     * segundo caminho de cobrança. O que este endpoint faz é o passo seguinte, que é nosso:
     * transformar em assinatura os processos que a consulta trouxe para o acervo.
     */
    public function monitorarLote(Request $request)
    {
        $validado = $request->validate([
            // Teto de 200: a página do TJSP devolve 25 e ninguém liga 200 processos de propósito.
            // Serve de guarda contra request forjado, não de limite de produto.
            'numeros' => ['required', 'array', 'min:1', 'max:200'],
            'numeros.*' => ['string', 'max:40'],
            'cliente_id' => ['nullable', 'integer'],
            'participante_id' => ['nullable', 'integer'],
            'periodo' => ['nullable', 'integer'],
        ]);

        // Mesma regra do `monitorar()`: a posse é julgada por `ParteDoProcesso`, e id alheio
        // recusa o lote inteiro em vez de virar 25 processos órfãos.
        $r = $this->monitorar->ativarVarios(
            Auth::user(),
            $validado['numeros'],
            $validado['cliente_id'] ?? null,
            $validado['participante_id'] ?? null,
            $validado['periodo'] ?? null,
        );

        return response()->json($r, $r['ok'] ? 200 : 422);
    }

    /**
     * Estado da consulta disparada pela busca por documento, para a tela esperar sem SSE.
     *
     * O lote roda em fila e a tela precisa saber quando parar de esperar. Devolve quantos
     * processos estão no recorte desta consulta e se a origem avisou que há mais páginas — a
     * paginação é chamada PAGA, então continuar tem de ser decisão explícita do usuário, nunca
     * fan-out automático.
     */
    public function statusBusca(Request $request, int $loteId)
    {
        $lote = \App\Models\ConsultaLote::where('user_id', Auth::id())->findOrFail($loteId);

        $terminais = [
            \App\Models\ConsultaLote::STATUS_CONCLUIDO,
            \App\Models\ConsultaLote::STATUS_FINALIZADO,
            \App\Models\ConsultaLote::STATUS_ERRO,
        ];

        $alvo = $this->alvoDoLote($lote) ?? $this->alvoDaRequest($request);
        $snapshot = app(\App\Services\Monitoramento\ResultadoBuscaProcessos::class)->snapshot($lote);
        $query = $alvo === null ? null : $this->listagemFiltrada($request, (int) Auth::id(), $alvo);
        if ($query !== null) {
            $this->recortarBusca($query, $lote, $snapshot);
        }
        $encontrados = $query === null ? 0 : (clone $query)->count();
        $versao = hash('sha256', json_encode([
            $lote->status,
            $query === null ? [] : (clone $query)->reorder()->selectRaw('COUNT(*) as total, MAX(id) as ultimo_id, MAX(updated_at) as atualizacao')->first()?->getAttributes(),
        ]));

        return response()->json([
            'concluido' => in_array($lote->status, $terminais, true),
            'erro' => $lote->status === \App\Models\ConsultaLote::STATUS_ERRO,
            'encontrados' => $encontrados,
            'versao_resultados' => $versao,
            'vinculo_exato' => $snapshot['vinculo_exato'],
            'tem_mais_paginas' => $this->loteTemMaisPaginas($lote),
            // Um tribunal por badge, todos visíveis desde o primeiro instante. Vêm do LOTE, não da
            // tela: é o que foi realmente cobrado, e listar o que o frontend achou que marcou
            // deixaria a barra prometer uma consulta que não foi paga.
            'fontes' => $snapshot['fontes'],
            'progresso' => $this->progressoDoLote($request),
            // Quanto tempo a espera já dura, medido no SERVIDOR. É o que permite à tarja estimar
            // o que falta ("6 de 17 · ~40s") em vez de só contar: com 17 tribunais no lote, saber
            // a posição sem saber o ritmo ainda deixa o usuário sem noção de quando acaba.
            // Relógio de navegador não serve de árbitro — erra por fuso e por máquina atrasada.
            'decorrido_segundos' => max(0, (int) $lote->created_at?->diffInSeconds(now())),
        ]);
    }

    /**
     * Progresso vivo da consulta, lido do MESMO cache que a tela de consulta usa.
     *
     * `ProcessarConsultaJob` já emite `progresso:{user}:{tab}` com a fonte da vez, o índice, o
     * percentual e o aviso de origem lenta — a busca só não estava lendo, e por isso a tela tinha
     * um spinner girando por tempo indeterminado. Fonte única: quem muda o contrato de progresso
     * muda para as duas telas de uma vez.
     *
     * Vem por POLL e não por SSE porque o banner já pergunta "acabou?" a cada ciclo; abrir uma
     * segunda conexão só para o mesmo cache seria dois canais com dois ciclos de vida para errar.
     *
     * @return array<string, mixed>|null
     */
    private function progressoDoLote(Request $request): ?array
    {
        $tab = (string) $request->get('tab', '');

        if ($tab === '' || ! preg_match('/^[\w-]{1,64}$/', $tab)) {
            return null;
        }

        $p = \Illuminate\Support\Facades\Cache::get('progresso:'.Auth::id().':'.$tab);

        if (! is_array($p)) {
            return null;
        }

        return [
            'fonte_nome' => $p['fonte_nome'] ?? null,
            // QUAL fonte, não só a posição: a strip lista `fontes_selecionadas` e o job conta a
            // lista dele (com o `cadastro` grátis à frente em PJ, reordenada por etapa e sem o que
            // está fora do ar). É a chave que casa os dois lados — ver `renderStrip` em
            // `public/js/processos.js`. Ausente em cache escrito por worker anterior ao contrato:
            // o front cai de volta no índice.
            'fonte_chave' => $p['fonte_chave'] ?? null,
            'fonte_indice' => $p['fonte_indice'] ?? null,
            'fonte_total' => $p['fonte_total'] ?? null,
            'pct' => $p['progresso'] ?? null,
            'mensagem' => $p['mensagem'] ?? null,
            // Origem lenta: dizer que a demora é do órgão evita o usuário fechar a página achando
            // que travou — é o motivo de o campo existir no contrato.
            'aviso_lento' => $p['fonte_aviso_lento'] ?? null,
        ];
    }

    /**
     * A linha de base já chegou? — o que a tela de destino pergunta enquanto espera.
     *
     * `ativar()` despacha `VarrerProcessosJob` para o processo que entrou sem histórico, e até ele
     * rodar a timeline fica vazia. Esta rota é o que troca o banner "coletando" pelo conteúdo.
     *
     * Lê o BANCO: `ultima_verificacao_em` e a contagem de movimentações. Nenhuma chamada externa —
     * pela mesma razão que `statusBusca` lê `tem_mais_paginas` do resultado já persistido: a
     * pergunta "já chegou?" não pode custar dinheiro.
     *
     * Aceita `?ids=1,2,3` para a listagem acompanhar um lote inteiro numa requisição só.
     */
    public function statusLinhaDeBase(Request $request, ?int $id = null)
    {
        $ids = $id !== null
            ? [$id]
            : array_slice(array_filter(array_map(
                'intval',
                explode(',', (string) $request->get('ids')),
            )), 0, 200);

        if ($ids === []) {
            return response()->json(['processos' => []]);
        }

        $processos = Processo::query()
            ->where('user_id', Auth::id())
            ->whereNull('excluido_em')
            ->whereIn('id', $ids)
            ->withCount('movimentacoes')
            ->get(['id', 'numero_formatado', 'tribunal', 'grau', 'ultima_verificacao_em', 'monitoramento_pausado_motivo']);

        // Id de outra conta simplesmente não volta na lista. Rota de leitura de estado, consultada
        // em loop: 404 por item transformaria o poll da listagem em falha inteira.
        if ($id !== null && $processos->isEmpty()) {
            return response()->json(['erro' => 'Processo não encontrado.'], 404);
        }

        return response()->json([
            // Rótulos da strip, na ordem — as mesmas 3 etapas para todo processo. Vêm do serviço
            // que EMITE o progresso, não redigitados aqui: rótulo divergente faria o badge da vez
            // não casar com a frase do banner.
            'etapas' => \App\Services\Monitoramento\ProgressoVarredura::ETAPAS,
            'processos' => $processos->map(fn (Processo $p) => [
                'id' => $p->id,
                'numero_formatado' => $p->numero_formatado,
                'tribunal_rotulo' => \App\Support\Monitoramento\TribunalCnj::sigla((string) $p->tribunal).($p->grau ? ' · '.$p->grau.'º grau' : ''),
                // "Coletado" é ter movimentação, não ter sido verificado: a varredura pode voltar
                // com a fonte fora do ar, e dizer "pronto" com a tela vazia é o defeito original.
                'coletado' => $p->movimentacoes_count > 0,
                'movimentacoes' => $p->movimentacoes_count,
                'verificado_em' => $p->ultima_verificacao_em?->toIso8601String(),
                'pausado_motivo' => $p->monitoramento_pausado_motivo,
                // Etapa da vez + desfecho EXPLÍCITO da varredura. Sem isto o frontend precisava
                // deduzir "acabou" da contagem de movimentações, e uma passada que não trouxe
                // nada novo deixava o spinner girando até o usuário dar F5.
                'progresso' => \App\Services\Monitoramento\ProgressoVarredura::ler(
                    (int) Auth::id(),
                    (int) $p->id,
                ),
            ])->values(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Uma oferta por (resultado × tribunal do lote) que ainda tem página para vender.
     *
     * @return list<array<string, mixed>>
     */
    private function ofertasExpansao(\App\Models\ConsultaLote $lote, \App\Services\Consultas\ExpansaoPaginasService $expansao): array
    {
        $ofertas = [];

        foreach (\App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->get() as $resultado) {
            foreach ((array) ($lote->fontes_selecionadas ?? []) as $chave) {
                if (($oferta = $expansao->oferta($resultado, (string) $chave)) !== null) {
                    $ofertas[] = $oferta;
                }
            }
        }

        return $ofertas;
    }

    /**
     * A origem avisou que a relação continua em outra página?
     *
     * Lê o resultado persistido em vez de reconsultar: cada página é uma chamada cobrada, e a
     * pergunta "vim tudo?" não pode custar dinheiro.
     */
    private function loteTemMaisPaginas(\App\Models\ConsultaLote $lote): bool
    {
        $chaves = (array) ($lote->fontes_selecionadas ?? []);

        foreach (\App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)->get() as $resultado) {
            $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];

            foreach ($chaves as $chave) {
                if (! empty($dados[$chave]['tem_mais_paginas'])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Parte escolhida no filtro `?alvo=participante:12` / `?alvo=cliente:5`, já com escopo do dono.
     *
     * Devolve null para qualquer coisa fora do padrão ou de outra conta — o filtro simplesmente
     * não se aplica, em vez de erro. É filtro de listagem, não rota de recurso.
     *
     * @return array{tipo: string, id: int, chave: string, nome: string, documento: string}|null
     */
    private function alvoDaRequest(Request $request): ?array
    {
        if (! preg_match('/^(participante|cliente):(\d+)$/', (string) $request->get('alvo'), $m)) {
            return null;
        }

        [$tipo, $id] = [$m[1], (int) $m[2]];

        $parte = $tipo === 'participante'
            ? Participante::where('user_id', Auth::id())->find($id)
            : Cliente::where('user_id', Auth::id())->find($id);

        if ($parte === null) {
            return null;
        }

        $documento = (string) ($parte->documento ?? '');

        return [
            'tipo' => $tipo,
            'id' => $id,
            'chave' => "{$tipo}:{$id}",
            'nome' => trim((string) ($parte->razao_social ?: ($parte->nome ?? ''))) ?: $documento,
            'documento' => $documento,
        ];
    }

    /**
     * Chamadas processuais que podem ser vendidas AGORA na busca por documento.
     *
     * Dupla condição, de propósito: a fonte precisa estar `pronta()` (cobertura real do
     * monitoramento) **e** selecionável no catálogo à la carte — é o motor à la carte que vai
     * executar a busca, e oferecer aqui uma chave que ele recusa seria um botão que só falha
     * depois do clique.
     *
     * @return list<array{chave: string, nome: string, preco: float, tipos_pessoa: list<string>}>
     */
    private function fontesDeBusca(): array
    {
        // O catálogo decide disponibilidade; a apresentação segue sigla e grau para manter
        // as instâncias de cada tribunal juntas, independentemente da ordem de inclusão da fonte.
        $vendaveis = [];

        foreach ($this->router->fontesVendaveis() as $fonte) {
            // A entrada desta seleção é CPF/CNPJ. Consulta por número conhecido não descobre
            // a carteira da parte, mesmo quando está disponível para monitoramento.
            if (! $fonte->aceitaBuscaPorDocumento()) {
                continue;
            }

            $vendaveis[$fonte->chave()] = $fonte;
        }

        $out = [];
        $ordem = [];
        $disponiveis = $this->catalogo->chavesDisponiveis(userId: Auth::id());

        // Tribunal cuja combinada (os dois graus numa chamada) está na lista não entra de novo pelas
        // consultas por grau: o modal nasce com tudo marcado e a busca rodaria as três (02/12/2026).
        $combinadas = array_filter(
            (array) config('advocacia.fontes_internas_busca_nacional', []),
            fn (string $c) => isset($vendaveis[$c]) && in_array($c, $disponiveis, true),
        );

        // PDPJ de reserva: só onde nenhuma fonte própria cobre o tribunal, a mesma regra da busca nacional
        // (`ComposicaoVarreduraJudicial`). Sem cobertura própria, a reserva inteira; com a própria em um grau
        // só, a do grau que falta. O modal oferecia a reserva ao lado da própria, com a combinada e as duas por
        // grau, tudo marcado: o lote 1175 (25/11/2026) pagou o TJMG próprio e três PDPJ do mesmo tribunal.
        // 🔴 Ali a combinada NÃO era repetida: achou 2 processos que o eproc não tem. O TJMG recebe as duas
        // (`advocacia.pdpj_ao_lado_da_propria`, regra em `PdpjProcessosFonte::cabeComoReserva`).
        $proprios = [];
        foreach ($disponiveis as $chave) {
            $fonte = $vendaveis[$chave] ?? null;
            if ($fonte !== null && ! ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte && $fonte->reserva())) {
                foreach ($fonte->tribunaisAtendidos() as $segmento) {
                    $proprios[$segmento] = array_merge($proprios[$segmento] ?? [], array_map('intval', $fonte->grausAtendidos()));
                }
            }
        }

        foreach ($disponiveis as $chave) {
            $fonte = $vendaveis[$chave] ?? null;

            if ($fonte === null || \Illuminate\Support\Str::startsWith($chave, array_map(fn (string $c) => $c.'_', $combinadas))) {
                continue;
            }

            if ($fonte instanceof \App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte && $fonte->reserva()) {
                if (! $fonte->cabeComoReserva($proprios[$fonte->segmento()] ?? null)) {
                    continue;
                }
            }

            $ordem[$chave] = [
                TribunalCnj::sigla($fonte->tribunaisAtendidos()[0] ?? ''),
                min($fonte->grausAtendidos() ?: [1]),
            ];

            $provasKit = [];
            if (config('varredura_judicial.habilitado', false)) {
                foreach (['PF', 'PJ'] as $tipo) {
                    $prova = app(\App\Services\Monitoramento\ElegibilidadeVarreduraJudicial::class)->evidencia($fonte, $tipo);
                    if ($prova !== null) {
                        $provasKit[$tipo] = $prova;
                    }
                }
            }

            $out[] = [
                'chave' => $chave,
                'nome' => \App\Support\NomeFonte::de($chave),
                // 🔴 COM o comprador. Sem `userId`, `precoDe()` pula os três blocos que dão
                // desconto — inclusão no plano, preço fixo por plano e escada por fonte — e cai no
                // preço CHEIO. A tela anunciava R$ 1,00 a todo mundo, inclusive ao Corporativo, que
                // tem estas fontes inclusas a R$ 0,00: o cliente lia um preço que não era o dele.
                // `planFor()` já resolve o dono da conta, então o id do usuário logado basta.
                'preco' => $this->catalogo->precoDe($chave, [], Auth::id()),
                'tipos_pessoa' => array_values(array_map('strtoupper', $fonte->aceitaPessoa())),
                // O que a origem DEVOLVE por documento (aceitos menos a falha medida): é o que a
                // janela de cobertura promete, por selo e grau ("e-SAJ 1ª só CNPJ" no CE).
                'pessoas_documento' => \App\Support\Monitoramento\PessoasPorDocumento::da($fonte),
                'kit_pessoas' => array_keys($provasKit),
                'kit_limite' => $provasKit['PF']['limite'] ?? $provasKit['PJ']['limite'] ?? null,
                // A cobertura da busca usa as mesmas fontes do seletor, sem herdar o preço
                // recorrente do monitoramento nem prometer cota em fonte extraordinária.
                'sigla' => TribunalCnj::sigla($fonte->tribunaisAtendidos()[0] ?? ''),
                'localidade' => TribunalCnj::descricao($fonte->tribunaisAtendidos()[0] ?? ''),
                'graus' => $fonte->grausAtendidos(),
                'segmento' => (string) ($fonte->tribunaisAtendidos()[0] ?? ''),
                // Sistema do tribunal para o selo do modal de cobertura, nunca o fornecedor.
                'sistema' => $fonte instanceof \App\Services\Consultas\Contracts\Fonte
                    ? \App\Support\Monitoramento\SistemaProcessual::daFonte($fonte) : null,
                'ordinaria' => \App\Support\Planos\EscadaPlanos::ordinaria($chave),
            ];
        }

        usort($out, static fn (array $a, array $b): int => strnatcasecmp($ordem[$a['chave']][0], $ordem[$b['chave']][0])
            ?: ($ordem[$a['chave']][1] <=> $ordem[$b['chave']][1])
            ?: strcmp($a['chave'], $b['chave'])
        );

        return $out;
    }

    /** Troca o período de verificação de um processo já monitorado. */
    /**
     * Guarda (ou apaga) a chave de acesso do eproc que o CLIENTE forneceu.
     *
     * 🔴 A porta pública do eproc mostra 10 eventos e para — 10 de 71 no processo medido, com oito
     * meses invisíveis. O "listar todos" leva ao login e não há brecha técnica: o que abre o feito
     * inteiro é a chave que o tribunal entrega a quem é PARTE. Colá-la aqui é o cliente nos
     * autorizando a ler o que ele já pode ler.
     *
     * ⚠️ Guardada `encrypted` (cast no modelo) — é credencial, não metadado. Campo vazio APAGA,
     * que é como o cliente revoga sem precisar falar com ninguém.
     *
     * ⚠️ Nunca devolvida na resposta. A tela diz se existe, jamais qual é: eco de credencial num
     * JSON é como ela vaza para log de proxy e histórico de navegador.
     */
    /**
     * O usuário decide se o processo achado PELO NOME (lista de distribuição do TJSP) é do cliente.
     * "Não é" tira o processo do acervo quando ninguém o monitora — é de um homônimo.
     */
    public function conferirCliente(Request $request, int $id)
    {
        $processo = Processo::where('user_id', Auth::id())->findOrFail($id);
        $resposta = $request->validate(['resposta' => ['required', 'in:sim,nao']])['resposta'];

        if (\Illuminate\Support\Facades\Schema::hasTable('processo_documentos')) {
            $vinculos = \App\Models\ProcessoDocumento::where('user_id', $processo->user_id)->where('processo_id', $processo->id)->get();
            if ($vinculos->isNotEmpty()) {
                $dados = $request->validate(['vinculo_documento_id' => ['nullable', 'integer']]);
                $vinculo = isset($dados['vinculo_documento_id']) ? $vinculos->firstWhere('id', $dados['vinculo_documento_id'])
                    : ($vinculos->count() === 1 ? $vinculos->first() : null);
                if (! $vinculo) {
                    return response()->json(['erro' => 'Escolha o vínculo do documento que está sendo conferido.'], 422);
                }
                app(\App\Services\Monitoramento\DescobertasTjsp::class)->conferirHumana($vinculo, $processo, $resposta === 'sim', Auth::id());

                return response()->json(['ok' => true, 'removido' => false, 'vinculo_documento_id' => $vinculo->id,
                    'nivel' => $resposta === 'sim' ? 'confirmado' : 'descartado']);
            }
        }

        $extras = (array) $processo->extras;
        $conferencia = (array) ($extras['conferencia'] ?? []);
        $conferencia['nivel'] = $resposta === 'sim' ? 'confirmado' : 'descartado';
        $conferencia['por'] = 'usuario';
        $conferencia['usuario_id'] = Auth::id();
        $conferencia['decidido_em'] = now()->toIso8601String();
        $extras['conferencia'] = $conferencia;
        $processo->extras = $extras;
        $processo->save();

        if ($resposta === 'nao' && ! $processo->monitorado) {
            $processo->delete();

            return response()->json(['ok' => true, 'removido' => true]);
        }

        return response()->json(['ok' => true, 'removido' => false, 'nivel' => $conferencia['nivel']]);
    }

    public function salvarChaveEproc(Request $request, int $id)
    {
        $processo = Processo::where('user_id', Auth::id())->findOrFail($id);

        $validado = $request->validate([
            'chave' => ['nullable', 'string', 'max:120'],
        ]);

        $chave = preg_replace('/\s+/', '', (string) ($validado['chave'] ?? ''));

        $processo->forceFill(['eproc_chave' => $chave === '' ? null : $chave])->save();

        if ($chave === '') {
            return response()->json(['ok' => true, 'tem_chave' => false, 'abriu' => null]);
        }

        // 🔴 TESTA NA HORA, e isto é o ponto do recurso estar em beta.
        //
        // O caminho de sucesso da chave nunca foi medido: sem uma chave válida, o POST do eproc
        // devolve o formulário com `200`, indistinguível de "faltou campo". Deixar a descoberta
        // para a próxima varredura significaria que ninguém — nem o usuário, nem nós — saberia se
        // funcionou. A primeira chave real de um cliente É o nosso smoke, e ela só vira medição se
        // alguém olhar o resultado no instante em que ela é colada.
        //
        // ⚠️ Custa ~R$ 0,01 de captcha NOSSO por tentativa, não do cliente. É barato pelo que
        // compra: a resposta honesta na tela e o layout que falta documentar.
        $abriu = $this->chaveAbreOProcesso($processo);

        Log::info('chave eproc testada', [
            'processo_id' => $processo->id,
            'tribunal' => $processo->tribunal,
            'abriu' => $abriu,
        ]);

        return response()->json([
            'ok' => true,
            'tem_chave' => true,
            'abriu' => $abriu,
            'mensagem' => $abriu
                ? 'Chave aceita, passamos a ler o processo inteiro nas próximas verificações.'
                : 'O tribunal não abriu o processo com esta chave. Ela fica guardada e tentamos de '
                    .'novo na próxima verificação; enquanto isso seguimos com a consulta pública, '
                    .'que mostra os atos mais recentes.',
        ]);
    }

    /**
     * A chave abre a ficha inteira? Uma consulta, sem persistir nada.
     *
     * Devolve `false` tanto para chave recusada quanto para porta fora do ar — do lado de fora as
     * duas são iguais (formulário de volta com `200`), e prometer distinguir seria inventar. O que
     * o usuário precisa saber é se funcionou, e essa resposta é honesta nos dois casos.
     */
    private function chaveAbreOProcesso(Processo $processo): bool
    {
        $fonte = app(\App\Services\Monitoramento\TribunalRouter::class)
            ->resolver($processo->numero_cnj, $processo->grau);

        if (! $fonte instanceof \App\Services\Consultas\Contracts\Fonte || ! in_array($fonte->provider(), ['esaj', 'eproc'], true)) {
            return false;
        }

        $alvo = ['processo' => $processo->numero_cnj, 'eproc_chave' => $processo->eproc_chave];

        try {
            $resposta = app(\App\Services\Consultas\ProviderResolver::class)
                ->resolver($fonte->provider())
                ->consultar($fonte->slugPara($alvo), $fonte->params($alvo));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        // Ficha SEM declaração de janela = veio pela chave (a porta pública sempre declara os 10).
        // É o único sinal que separa "a chave abriu" de "caiu para a consulta pública".
        $registro = $resposta->raw['data'][0]['processos'][0] ?? null;

        if ($fonte->provider() === 'eproc') {
            return $resposta->status === 'sucesso'
                && ($resposta->raw['data'][0]['chave_ampliou_historico'] ?? false) === true;
        }

        return $resposta->status === 'sucesso'
            && is_array($registro)
            && ! isset($registro['janela_movimentacoes']);
    }

    public function alterarPeriodo(Request $request, int $id)
    {
        $processo = Processo::where('user_id', Auth::id())->findOrFail($id);

        // String vazia da tela = "automático", que é diferente de período inválido.
        $periodo = $request->input('periodo');
        $periodo = ($periodo === null || $periodo === '') ? null : $periodo;

        if (! $this->monitorar->definirPeriodo($processo, $periodo)) {
            return response()->json(['ok' => false, 'erro' => 'Período inválido.'], 422);
        }

        $processo->refresh();

        return response()->json([
            'ok' => true,
            'frequencia_dias' => $processo->frequencia_dias,
            'automatico' => ! $processo->periodoFixadoPeloCliente(),
        ]);
    }

    /**
     * O que muda ao parar de monitorar ESTE processo — leitura pura de banco, sem custo.
     *
     * Mesma regra do precheck do clearance: a pergunta "o que eu perco?" não pode cobrar nada.
     *
     * Existe porque o `confirm()` nativo que ficava aqui não conseguia dizer nem QUAL processo
     * estava prestes a parar — numa listagem de 25 linhas, "este processo" é indistinguível entre a
     * linha certa e a de cima. E as três coisas que decidem o clique (o que fica, o que para de ser
     * verificado, e o que acontece com o dinheiro) só existem no servidor.
     *
     * ⚠️ Duas perguntas que este endpoint respondia em 2026-07-31 deixaram de existir com o preço
     * por varredura: "perco a faixa de volume?" (não há faixa) e "até quando o ciclo já pago
     * vale?" (não há ciclo pago — parar de monitorar para de cobrar na hora, sem resíduo). O modal
     * ganhou em troca a única resposta que importa agora: quanto este processo vinha custando no
     * ritmo dele.
     */
    public function previaDesmonitorar(Request $request, int $id)
    {
        $processo = Processo::where('user_id', Auth::id())
            ->withCount('movimentacoes')
            ->findOrFail($id);

        $user = Auth::user();
        $carteira = $this->precos->quantidadeMonitorada($user);

        return response()->json([
            'id' => $processo->id,
            'numero' => $processo->numero_formatado ?: $processo->numero_cnj,
            'classe' => $processo->classe,
            'tribunal' => $processo->tribunal,
            'monitorado' => (bool) $processo->monitorado,
            'movimentacoes' => (int) $processo->movimentacoes_count,
            // Prazos JÁ registrados continuam na agenda — a movimentação está persistida. O que
            // para é a detecção dos PRÓXIMOS, e é essa a distinção que o modal precisa fazer.
            'prazos_futuros' => $processo->movimentacoes()
                ->whereNotNull('prazo_inicio_em')
                ->whereDate('prazo_inicio_em', '>=', now()->toDateString())
                ->count(),
            // Deste processo, não da carteira: o preço depende do TRIBUNAL dele — robô próprio
            // tem escada própria. Um número genérico aqui mostraria custo que este processo não tem.
            'preco_varredura' => round($this->precos->precoMonitoramentoDe(
                $user,
                $this->precos->chaveFonteDe($processo->numero_cnj, $processo->grau),
            ), 2),
            'unidade_varredura' => $this->precos->unidadeDe($user),
            'carteira' => $carteira,
            // O que ESTE processo vinha custando no ritmo dele — é o número que para de ser
            // cobrado. Estimativa, porque a cadência pode ter mudado no meio do mês.
            'mensal_estimado' => round(
                $this->precos->mensalEstimadoPorProcesso($user, $processo->frequencia_dias),
                2,
            ),
            'frequencia_dias' => max(1, (int) $processo->frequencia_dias),
            // Vigilância da parte é OUTRA assinatura, com outra cobrança. Sem esta linha, quem
            // para o último processo de um cliente sai achando que zerou a conta dele.
            'vigilancia_parte' => $this->vigilanciaDaParte($processo),
        ]);
    }

    /** Nome da parte sob vigilância ATIVA ligada a este processo, ou null. */
    private function vigilanciaDaParte(Processo $processo): ?string
    {
        if ($processo->participante_id === null && $processo->cliente_id === null) {
            return null;
        }

        $vigilancia = \App\Models\VigilanciaParte::query()
            ->where('user_id', $processo->user_id)
            ->where('status', \App\Models\VigilanciaParte::STATUS_ATIVA)
            ->where(function ($q) use ($processo) {
                if ($processo->participante_id !== null) {
                    $q->orWhere('participante_id', $processo->participante_id);
                }
                if ($processo->cliente_id !== null) {
                    $q->orWhere('cliente_id', $processo->cliente_id);
                }
            })
            ->with(['participante', 'cliente'])
            ->first();

        return $vigilancia?->nomeDaParte();
    }

    /**
     * Opções para dar uma PASTA a um processo que ficou sem parte.
     *
     * Leitura pura de banco — vincular não consulta nem cobra. Devolve a sugestão antes da lista
     * porque na maioria dos casos ela já é a resposta: o órfão típico é um apenso, e o processo
     * principal dele já está numa pasta.
     */
    public function opcoesVinculo(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        // `comArquivados()`: processo dormente também precisa de pasta, e o endereço dele não é 404.
        $processo = Processo::comArquivados()->where('user_id', Auth::id())->findOrFail($id);

        return response()->json([
            'numero_formatado' => $processo->numero_formatado ?: $processo->numero_cnj,
            'ja_tem_pasta' => $processo->participante_id !== null || $processo->cliente_id !== null,
            'sugestao' => $this->sugestaoDePasta($processo),
            'clientes' => $this->clientesParaVinculo(),
            // Os nomes que a origem devolveu: é deles que sai o cadastro novo, sem redigitação.
            'polos' => collect($this->polos->legiveis($processo))
                ->pluck('nome')
                ->filter()
                ->unique()
                ->values(),
        ]);
    }

    /**
     * Põe o processo numa pasta — cliente existente, ou um criado na hora a partir dos polos.
     *
     * 🔴 Só conserta ÓRFÃO. Processo que já tem pasta devolve 409: a associação é "quem achou
     * primeiro" (`PersistenciaProcessos::gravarUm`), e trocá-la moveria o processo de dono na tela
     * de quem não pediu isso. Mudar de pasta é outra feature, com outra conversa.
     */
    public function vincularParte(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $validado = $request->validate([
            'cliente_id' => ['nullable', 'integer'],
            'participante_id' => ['nullable', 'integer'],
            'criar_nome' => ['nullable', 'string', 'max:200'],
            'criar_documento' => ['nullable', 'string', 'max:20'],
        ]);

        $processo = Processo::comArquivados()->where('user_id', Auth::id())->findOrFail($id);

        if ($processo->participante_id !== null || $processo->cliente_id !== null) {
            return response()->json([
                'ok' => false,
                'erro' => 'Este processo já está em uma pasta.',
                'codigo' => 'ja_tem_pasta',
            ], 409);
        }

        $parte = $this->pastaEscolhida($validado);

        if ($parte instanceof \Illuminate\Http\JsonResponse) {
            return $parte;
        }

        $processo->participante_id = $parte['participante_id'];
        $processo->cliente_id = $parte['cliente_id'];
        $this->alinharVarreduraAoGrupo($processo);
        $processo->save();

        return response()->json([
            'ok' => true,
            'parte' => [
                'tipo' => $parte['participante_id'] !== null ? 'participante' : 'cliente',
                'id' => $parte['participante_id'] ?? $parte['cliente_id'],
                'nome' => $processo->fresh()->nomeDaParte(),
            ],
            // Quantos processos passam a ser cobertos pela MESMA chamada. É o que o vínculo compra.
            'agrupado_com' => Processo::comArquivados()
                ->where('user_id', $processo->user_id)
                ->where('id', '!=', $processo->id)
                ->where('monitorado', true)
                ->get(['id', 'user_id', 'participante_id', 'cliente_id', 'tribunal', 'grau'])
                ->filter(fn (Processo $p) => $p->chaveDeVarredura() === $processo->chaveDeVarredura())
                ->count(),
        ]);
    }

    /** Teto do vínculo em lote: acima disso o recorte é largo demais para ser uma decisão só. */
    private const VINCULO_LOTE_MAXIMO = 1000;

    /** Clientes do modal de vínculo — também é o GET do modo lote, que não tem processo de referência. */
    public function opcoesVinculoLote(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        return response()->json(['clientes' => $this->clientesParaVinculo()]);
    }

    private const PASTA_LOTE_MAXIMO = 5000;

    /**
     * Põe processos do acervo numa pasta de ORGANIZAÇÃO (`ProcessoPasta`, não confundir com o
     * cliente do `vincularParteLote`): os marcados (`ids`) ou o recorte inteiro da tela (`recorte`,
     * mesma `listagemFiltrada` da lista — o "Adicionar os N a uma pasta" do Sem pasta). Pasta
     * existente (`pasta_id`) ou pelo nome (`pasta_nome`, que reaproveita a de mesmo nome).
     *
     * Devolve os ids que ENTRARAM agora: o Desfazer (`removerDaPasta`) tira só esses, nunca o que
     * já estava na pasta. A pasta nova só nasce quando há processo para pôr nela.
     *
     * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
     */
    public function adicionarAPasta(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $validado = $request->validate([
            'ids' => ['nullable', 'array', 'max:'.self::PASTA_LOTE_MAXIMO],
            'ids.*' => ['integer'],
            'recorte' => ['nullable', 'array'],
            'recorte.busca' => ['nullable', 'string', 'max:200'],
            'recorte.filtro' => ['nullable', 'string', 'max:20'],
            'recorte.area' => ['nullable', 'string', 'max:60'],
            'recorte.grau' => ['nullable', 'string', 'max:2'],
            'recorte.tribunal' => ['nullable', 'string', 'max:8'],
            'recorte.pasta' => ['nullable', 'regex:/^(\d+|sem-pasta)$/'],
            'recorte.recencia' => ['nullable', 'string', 'max:10'],
            'recorte.alvo' => ['nullable', 'string', 'max:40'],
            'pasta_id' => ['nullable', 'integer'],
            'pasta_nome' => ['nullable', 'string', 'max:120'],
        ]);

        $userId = (int) Auth::id();
        $pasta = null;
        $nome = trim((string) ($validado['pasta_nome'] ?? ''));

        if (! empty($validado['pasta_id'])) {
            $pasta = \App\Models\ProcessoPasta::where('user_id', $userId)->find((int) $validado['pasta_id']);
            if (! $pasta) {
                return response()->json(['ok' => false, 'erro' => 'Pasta não encontrada.'], 404);
            }
        }

        $ids = array_values(array_unique(array_map('intval', $validado['ids'] ?? [])));
        if ($ids !== []) {
            $query = Processo::where('user_id', $userId)->whereIn('id', $ids);
        } elseif (is_array($validado['recorte'] ?? null)) {
            $recorte = new Request($validado['recorte']);
            $query = $this->listagemFiltrada($recorte, $userId, $this->alvoDaRequest($recorte));
        } else {
            $query = null;
        }

        $encontrados = $query
            ? $query->reorder()->orderBy('processos.id')->limit(self::PASTA_LOTE_MAXIMO + 1)->pluck('processos.id')->map(fn ($id) => (int) $id)->all()
            : [];

        if ($encontrados === []) {
            return response()->json(['ok' => false, 'erro' => 'Nenhum processo para adicionar.', 'codigo' => 'sem_processos'], 422);
        }
        if (count($encontrados) > self::PASTA_LOTE_MAXIMO) {
            return response()->json([
                'ok' => false,
                'erro' => 'São mais de '.number_format(self::PASTA_LOTE_MAXIMO, 0, ',', '.').' processos. Refine os filtros antes.',
                'codigo' => 'recorte_grande',
            ], 422);
        }
        if (! $pasta && $nome === '') {
            return response()->json(['ok' => false, 'erro' => 'Escolha uma pasta ou dê um nome para a nova.', 'codigo' => 'sem_pasta'], 422);
        }

        $ator = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : Auth::user();
        $pasta ??= \App\Models\ProcessoPasta::paraNome($userId, $nome, $ator?->id);

        $jaEstavam = DB::table('processo_pasta_itens')->where('pasta_id', $pasta->id)
            ->whereIn('processo_id', $encontrados)->pluck('processo_id')->map(fn ($id) => (int) $id)->all();
        $novos = array_values(array_diff($encontrados, $jaEstavam));
        foreach (array_chunk($novos, 1000) as $lote) {
            $pasta->processos()->attach(collect($lote)->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all());
        }

        return response()->json([
            'ok' => true,
            'adicionados' => count($novos),
            'ja_estavam' => count($jaEstavam),
            // Selecionado de outra conta ou inexistente: ignorado em silêncio.
            'ignorados' => $ids !== [] ? count($ids) - count($encontrados) : 0,
            'ids' => $novos,
            'criada' => $pasta->wasRecentlyCreated,
            'pasta' => [
                'id' => $pasta->id,
                'nome' => $pasta->nome,
                'url' => route('app.processos.acervo', ['pasta' => $pasta->id, 'modo' => 'pastas']),
            ],
        ]);
    }

    /**
     * Desfazer do `adicionarAPasta`: tira da pasta só os ids informados (do dono). Com
     * `apagar_se_vazia`, a pasta criada naquela ação some se não sobrou ninguém nela.
     */
    public function removerDaPasta(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $validado = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::PASTA_LOTE_MAXIMO],
            'ids.*' => ['integer'],
            'apagar_se_vazia' => ['nullable', 'boolean'],
        ]);

        $userId = (int) Auth::id();
        $pasta = \App\Models\ProcessoPasta::where('user_id', $userId)->find($id);
        if (! $pasta) {
            return response()->json(['ok' => false, 'erro' => 'Pasta não encontrada.'], 404);
        }

        $meus = Processo::comArquivados()->where('user_id', $userId)
            ->whereIn('id', array_map('intval', $validado['ids']))->pluck('id')->all();
        $removidos = $meus === [] ? 0 : $pasta->processos()->detach($meus);

        $apagada = false;
        if (($validado['apagar_se_vazia'] ?? false) && ! $pasta->processos()->exists()) {
            $pasta->delete();
            $apagada = true;
        }

        return response()->json(['ok' => true, 'removidos' => $removidos, 'pasta_apagada' => $apagada]);
    }

    /**
     * Põe VÁRIOS processos sem cliente na mesma pasta: os selecionados (`ids`) ou o recorte inteiro
     * de um grupo sem cliente (`recorte`, com a mesma busca e os mesmos filtros da tela do grupo).
     *
     * Existe por causa da carteira da OAB: 702 processos de uma OAB numa conta, sem CPF/CNPJ das
     * partes para casar sozinho. Um a um era inviável; com a busca do grupo ("Azul") e este lote, o
     * usuário classifica por cliente em minutos.
     *
     * 🔴 Mesmas travas do vínculo de um processo: só ÓRFÃO entra (quem já tem pasta é ignorado e
     * contado, nunca movido), a escolha é humana e o recorte só existe para grupo sem cliente —
     * "todos de um cliente" seria mudar processo de dono em massa.
     */
    public function vincularParteLote(Request $request)
    {
        if ($request->has('recorte.gaveta') && ! $request->has('recorte.pasta')) {
            $request->merge(['recorte' => array_replace($request->input('recorte'), ['pasta' => $request->input('recorte.gaveta')])]);
        }
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $validado = $request->validate([
            'ids' => ['nullable', 'array', 'max:'.self::VINCULO_LOTE_MAXIMO],
            'ids.*' => ['integer'],
            'recorte' => ['nullable', 'array'],
            'recorte.grupo' => ['nullable', 'string', 'max:40'],
            'recorte.busca' => ['nullable', 'string', 'max:200'],
            'recorte.filtro' => ['nullable', 'string', 'max:20'],
            'recorte.area' => ['nullable', 'string', 'max:60'],
            'recorte.grau' => ['nullable', 'string', 'max:2'],
            'recorte.tribunal' => ['nullable', 'string', 'max:8'],
            // A pasta é filtro da listagem como os outros: o recorte remontado abaixo só enxerga
            // as chaves VALIDADAS, então sem esta linha a pasta caía e o vínculo pegava o grupo todo.
            'recorte.pasta' => ['nullable', 'regex:/^(\d+|sem-pasta)$/'],
            // Faixa de recência da lista (aviso "Vincular em lote" com a faixa ativa).
            'recorte.recencia' => ['nullable', 'string', 'max:10'],
            'cliente_id' => ['nullable', 'integer'],
            'participante_id' => ['nullable', 'integer'],
            'criar_nome' => ['nullable', 'string', 'max:200'],
            'criar_documento' => ['nullable', 'string', 'max:20'],
        ]);

        $userId = (int) Auth::id();
        $ids = array_values(array_unique(array_map('intval', $validado['ids'] ?? [])));

        if ($ids !== []) {
            $query = Processo::comArquivados()->where('user_id', $userId)->whereIn('id', $ids)
                ->whereNull('participante_id')->whereNull('cliente_id');
        } elseif (is_array($validado['recorte'] ?? null)) {
            $grupo = $this->grupoSemClienteDaRequest((string) ($validado['recorte']['grupo'] ?? ''), $userId);

            if ($grupo === null) {
                return response()->json([
                    'ok' => false,
                    'erro' => 'Só dá para vincular em bloco um grupo de processos sem cliente.',
                    'codigo' => 'recorte_invalido',
                ], 422);
            }

            $query = $this->listagemFiltrada(new Request($validado['recorte']), $userId, null);
            $this->restringirAoGrupoSemCliente($query, $grupo);
        } else {
            return response()->json([
                'ok' => false,
                'erro' => 'Selecione os processos que vão para a pasta.',
                'codigo' => 'sem_processos',
            ], 422);
        }

        $processos = $query->reorder()->orderBy('id')->limit(self::VINCULO_LOTE_MAXIMO + 1)->get();

        if ($processos->count() > self::VINCULO_LOTE_MAXIMO) {
            return response()->json([
                'ok' => false,
                'erro' => 'São mais de '.number_format(self::VINCULO_LOTE_MAXIMO, 0, ',', '.').' processos. Refine a busca do grupo antes de vincular.',
                'codigo' => 'recorte_grande',
            ], 422);
        }

        // A pasta só é decidida (e o cliente novo só nasce) quando há o que vincular.
        $parte = $this->pastaEscolhida($validado);

        if ($parte instanceof \Illuminate\Http\JsonResponse) {
            return $parte;
        }

        DB::transaction(function () use ($processos, $parte) {
            foreach ($processos as $processo) {
                $processo->participante_id = $parte['participante_id'];
                $processo->cliente_id = $parte['cliente_id'];
                $this->alinharVarreduraAoGrupo($processo);
                $processo->save();
            }
        });

        return response()->json([
            'ok' => true,
            'vinculados' => $processos->count(),
            // Selecionado que já tinha pasta, ou de outra conta: fica onde estava.
            'ignorados' => $ids !== [] ? count($ids) - $processos->count() : 0,
            'parte' => ['nome' => $processos->first()?->fresh()?->nomeDaParte()],
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, array{id: int, nome: string, propria: bool}> */
    private function clientesParaVinculo(): \Illuminate\Support\Collection
    {
        return Cliente::where('user_id', Auth::id())
            ->get(['id', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia', 'documento', 'is_empresa_propria'])
            ->map(fn (Cliente $c) => [
                'id' => $c->id,
                'nome' => $c->nomeExibicao() ?: ($c->documento_formatado ?: 'Cliente #'.$c->id),
                'propria' => (bool) $c->is_empresa_propria,
            ])
            ->sortBy(fn ($c) => [$c['propria'] ? 0 : 1, mb_strtolower($c['nome'])])
            ->values();
    }

    /**
     * A pasta que o USUÁRIO escolheu (cliente, participante ou cadastro novo), já julgada pelo
     * resolver. Devolve a resposta de erro pronta quando a escolha não vale.
     *
     * @param  array<string, mixed>  $validado
     * @return array{participante_id: ?int, cliente_id: ?int}|\Illuminate\Http\JsonResponse
     */
    private function pastaEscolhida(array $validado): array|\Illuminate\Http\JsonResponse
    {
        $clienteId = $validado['cliente_id'] ?? null;
        $participanteId = $validado['participante_id'] ?? null;

        // Cadastro na hora: passa pelo chokepoint do cap do plano, nunca por `Cliente::create`
        // direto — senão o teto do tier viraria sugestão.
        if ($clienteId === null && $participanteId === null && ! empty($validado['criar_documento'])) {
            $documento = preg_replace('/\D/', '', (string) $validado['criar_documento']);

            if (! in_array(strlen((string) $documento), [11, 14], true)) {
                return response()->json([
                    'ok' => false,
                    'erro' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).',
                    'codigo' => 'documento_invalido',
                ], 422);
            }

            $pj = strlen($documento) === 14;
            $novo = app(\App\Services\Entitlements\EntitlementService::class)
                ->firstOrCreateClienteComCap((int) Auth::id(), $documento, [
                    'tipo_pessoa' => $pj ? 'PJ' : 'PF',
                    'nome' => $validado['criar_nome'] ?? null,
                    'razao_social' => $pj ? ($validado['criar_nome'] ?? null) : null,
                    'ativo' => true,
                ]);

            if ($novo === null) {
                return response()->json([
                    'ok' => false,
                    'erro' => 'Seu plano atingiu o limite de clientes. Escolha um cliente existente.',
                    'codigo' => 'cap_clientes',
                ], 422);
            }

            $clienteId = $novo->id;
        }

        // 🔴 Aqui a escolha é HUMANA e tem de continuar sendo. O resolver entra só como juiz de
        // posse: chamá-lo sem id nenhum acionaria a escada (herdar do principal, cair na empresa
        // própria) e arquivaria processo de terceiro na pasta do escritório sem ninguém decidir —
        // que é exatamente o motivo de não existir script de backfill para isto.
        if ($participanteId === null && $clienteId === null) {
            return response()->json([
                'ok' => false,
                'erro' => 'Escolha a pasta do processo.',
                'codigo' => ParteDoProcesso::ERRO_SEM_PARTE,
            ], 422);
        }

        $parte = app(ParteDoProcesso::class)->resolver(Auth::user(), $participanteId, $clienteId);

        if (! $parte['ok']) {
            return response()->json([
                'ok' => false,
                'erro' => $parte['erro'],
                'codigo' => $parte['codigo'],
            ], 422);
        }

        return ['participante_id' => $parte['participante_id'], 'cliente_id' => $parte['cliente_id']];
    }

    /**
     * Pasta do processo ao qual ESTE está apensado — a resposta pronta para o órfão típico.
     *
     * @return array{tipo: string, id: int, nome: string, de_numero: string}|null
     */
    private function sugestaoDePasta(Processo $processo): ?array
    {
        if ($processo->participante_id !== null || $processo->cliente_id !== null) {
            return null;
        }

        $principal = \App\Models\ProcessoVinculo::query()
            ->where('numero_cnj', $processo->numero_cnj)
            ->whereHas('processo', fn ($q) => $q->where('user_id', $processo->user_id))
            ->with('processo')
            ->get()
            ->pluck('processo')
            ->first(fn ($p) => $p?->participante_id !== null || $p?->cliente_id !== null);

        if ($principal === null) {
            return null;
        }

        return [
            'tipo' => $principal->participante_id !== null ? 'participante' : 'cliente',
            'id' => (int) ($principal->participante_id ?? $principal->cliente_id),
            'nome' => (string) $principal->nomeDaParte(),
            'de_numero' => (string) ($principal->numero_formatado ?: $principal->numero_cnj),
        ];
    }

    /**
     * Encaixa o processo recém-vinculado no ritmo do grupo em que ele acabou de entrar.
     *
     * Sem isto o vínculo não se paga: a chave de varredura passa a ser a da parte, mas o processo
     * continua disparando em outro horário e a origem é consultada duas vezes — exatamente o custo
     * que o vínculo existe para eliminar.
     *
     * 🔴 Nunca `now()`. Antecipar a varredura compraria uma verificação que o usuário não pediu,
     * numa ação que é de arrumação de cadastro.
     */
    private function alinharVarreduraAoGrupo(Processo $processo): void
    {
        if (! $processo->monitorado) {
            return;
        }

        $irmao = Processo::comArquivados()
            ->where('user_id', $processo->user_id)
            ->where('id', '!=', $processo->id)
            ->where('monitorado', true)
            ->whereNotNull('proxima_varredura_em')
            ->get(['id', 'user_id', 'participante_id', 'cliente_id', 'tribunal', 'grau', 'proxima_varredura_em'])
            ->filter(fn (Processo $p) => $p->chaveDeVarredura() === $processo->chaveDeVarredura())
            ->min('proxima_varredura_em');

        if ($irmao !== null) {
            $processo->proxima_varredura_em = $irmao;
        }
    }

    public function desmonitorar(Request $request, int $id)
    {
        $processo = Processo::where('user_id', Auth::id())->findOrFail($id);

        $this->monitorar->desativar($processo);

        return response()->json(['ok' => true]);
    }

    /**
     * Exclui um ou mais processos do acervo — lote do acervo e ficha do processo.
     *
     * Dormência, não `delete`: a linha do tempo paga fica, e a busca passiva não o devolve. Ver
     * `ExcluirProcessos`.
     */
    public function excluir(Request $request, \App\Actions\Monitoramento\ExcluirProcessos $excluir)
    {
        $validado = $request->validate([
            // Mesmo teto do `monitorarLote`: guarda contra request forjado, não limite de produto.
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $excluidos = DB::transaction(fn () => $excluir->execute((int) Auth::id(), array_values(array_unique($validado['ids']))));

        abort_if($excluidos === 0, 404);

        return response()->json(['ok' => true, 'excluidos' => $excluidos]);
    }
}
