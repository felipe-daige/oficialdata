<?php

namespace App\Services\Assistente;

use App\Http\Requests\SalvarCalculoCustoProcessoRequest;
use App\Models\AssistenteConversa;
use App\Models\CalculoCustoProcesso;
use App\Models\Cliente;
use App\Models\ItemCustoProcesso;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPautas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\PedidoAcessoApi;
use App\Services\CustoProcesso\MotorCustoProcesso;
use App\Services\Publico\CatalogoApiService;
use App\Support\Api\FaixaPrecoApi;
use App\Support\BuscaBens;
use App\Support\Consultas\DescobreDocumento;
use App\Support\Consultas\EscopoUfFonte;
use App\Support\Consultas\IdentificadorDeObjeto;
use App\Support\Consultas\Pergunta;
use App\Support\Documento;
use App\Support\Monitoramento\TribunalCnj;
use App\Support\NomeFonte;
use App\Support\Uf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FerramentasAssistente
{
    public const DESTINOS = [
        'processos' => ['/app/processos', 'Abrir processos'],
        'consultas' => ['/app/consultas', 'Abrir consultas'],
        'investigacao' => ['/app/investigacao', 'Abrir investigação'],
        'bens' => ['/app/bens', 'Abrir bens'],
        'calculos' => ['/app/calculos', 'Abrir cálculos'],
        'monitoramento' => ['/app/monitoramento', 'Revisar monitoramento'],
        'clientes' => ['/app/clientes', 'Abrir clientes'],
        'relatorios' => ['/app/relatorios', 'Abrir relatórios'],
        // Canal API (2026-11-12): catálogo logado e emissão de token (só conta liberada). O plano
        // Integrador saiu da venda em 07/12/2026: a Clara não oferece mais assiná-lo.
        'apis' => ['/app/apis', 'Abrir catálogo de APIs'],
        'apis_tokens' => ['/app/apis/tokens', 'Criar token da API'],
    ];

    /**
     * Tela atrás de gate: o botão só sai se ESTA conta alcança a tela. Sem isto o assistente
     * mandaria a pessoa para um 403 — pior que não oferecer, porque parece defeito do produto.
     * O gate real continua na rota; aqui é só para não prometer o que não abre.
     */
    /** Tetos do panorama: o resultado de ferramenta é contexto pago em todo turno seguinte. */
    private const EXEMPLOS_POR_GRUPO = 5;

    private const FONTES_POR_GRUPO = 40;

    private const ESPECIFICIDADES_POR_FONTE = 3;

    /** Tetos do roteiro: o resultado de ferramenta é contexto pago em todo turno seguinte. */
    private const FONTES_POR_PERGUNTA = 5;

    /** Teto do cartão inteiro: resultado de ferramenta é contexto pago em todo turno seguinte. */
    private const FONTES_POR_ROTEIRO = 40;

    /** Perguntas que ENTREGAM cabem mais: cada uma é o título de um bloco de fontes, não uma linha solta. */
    private const PERGUNTAS_QUE_ENTREGAM = 20;

    /**
     * Pauta → relatório de pedido único que cobre a mesma intenção. O texto diz o que o relatório
     * varre DE FATO (`config/relatorios.php`), que não é igual à pauta: prometer "o mesmo de cima num
     * clique" seria falso. Preço é o de TABELA; o da conta sai na tela, com plano e UFs.
     */
    private const RELATORIO_DA_PAUTA = [
        'socio_futuro' => 'pessoa',
        'fornecedor_licitacao' => 'pessoa',
        'processos_do_alvo' => 'pessoa',
        'locatario' => 'inquilino',
    ];

    /**
     * Pauta → kit da vitrine de Consultas (slug de `consulta_kits`) que serve a mesma intenção, por tipo de
     * pessoa. Terceiro caminho do roteiro (conversa 51, 27/11/2026, Felipe: "indica a consulta, kit ou
     * relatório mais adequado"). Mapa à mão de propósito: medido em 27/11, a sobreposição de fontes casava
     * kit de contador com futuro sócio PF. Kit de PF (`cadastro_pf`) não vai a empresa. Sem linha = sem kit.
     */
    private const KIT_DA_PAUTA = [
        'socio_futuro' => ['PJ' => 'due-diligence'],
        'fornecedor_licitacao' => ['PJ' => 'licitacao'],
        'processos_do_alvo' => ['PF' => 'contencioso', 'PJ' => 'contencioso'],
        'locatario' => ['PF' => 'imobiliaria-locacao-inquilino'],
        'vendedor_imovel' => ['PF' => 'imobiliaria-vendedor-pf', 'PJ' => 'imobiliaria-vendedor-pj'],
        'execucao' => ['PF' => 'busca-de-bens', 'PJ' => 'busca-de-bens'],
    ];

    private const PERGUNTAS_POR_LISTA = 12;

    /** Perguntas que DESCOBREM o documento do alvo: as únicas que partem só do nome. */
    private const PERGUNTAS_QUE_ACHAM_O_DOCUMENTO = ['achar_cpf'];

    private const GATES_DESTINO = [
        'investigacao' => [BuscaBens::class, 'liberadaPara'],
        'bens' => [BuscaBens::class, 'acervoLiberadoPara'],
        'relatorios' => [\App\Services\Relatorios\RelatorioPedidoService::class, 'liberadoPara'],
        // Token só com a porta aberta.
        'apis_tokens' => [self::class, 'contaLiberadaParaApi'],
    ];

    public static function contaLiberadaParaApi(User $dono): bool
    {
        return \App\Support\AcessoApi::liberado($dono->ownedAccount()->first());
    }

    /** `Request` é o caminho da tela; `ContextoTurno`, o do job (sem sessão, com a chave de confirmação emprestada). */
    public function executar(string $nome, array $args, Request|ContextoTurno $origem): array
    {
        if ($origem instanceof ContextoTurno) {
            abort_unless(AcessoAssistente::permitidoPara($origem->ator, $origem->dono, false), 403);
        } else {
            abort_unless(AcessoAssistente::permitido($origem), 403);
        }
        $dono = $this->donoDe($origem);

        return match ($nome) {
            'contexto_conta' => $this->contexto($dono->id),
            'buscar_processos' => $this->processos($args, $dono->id),
            'preparar_calculo' => app(CalculadorasAssistente::class)->preparar($origem instanceof ContextoTurno ? $origem->conversa : app(HistoricoConversa::class)->abrirAtiva($dono, $origem->integer('conversa_id') ?: null), $args),
            'calcular_custo' => $this->calcular($args, $origem, $dono),
            'abrir_tela' => $this->destino($args, $dono, $this->textoDaPessoa($origem)),
            'processos_movimentados' => $this->movimentados($args, $dono->id),
            'catalogo_fontes' => $this->catalogo($args, $dono->id, $this->textoDaPessoa($origem)),
            // Canal API: leitura de catálogo + config, R$ 0. Preço e acesso vêm daqui, nunca do prompt.
            'catalogo_apis' => $this->catalogoApis($args, $dono, $this->atorDe($origem)),
            // Só PREPARA: o pedido de liberação é gravado no clique humano (`confirmarPedidoApi`). Liberar segue manual.
            'pedir_acesso_api' => $this->pedirAcessoApi($args, $origem, $dono),
            'roteiro_consulta' => $this->roteiro($args, $dono->id,
                $origem instanceof ContextoTurno ? app(HistoricoConversa::class)->alvoEmFoco($origem->conversa) : null,
                $this->textoDaPessoa($origem)),
            'buscar_alvo' => $this->alvos($args, $dono->id),
            'pastas_processos' => app(PastasProcessos::class)->ler($args, $dono->id),
            // Só PROPÕE: a mudança de pasta acontece no clique humano do cartão.
            'organizar_pastas' => app(PastasProcessos::class)->propor($args, $dono,
                $origem instanceof ContextoTurno ? $origem->conversa : app(HistoricoConversa::class)->abrir($dono)),
            // Só PREPARA (R$ 0): confere alvo, fontes e dado faltando. Quem executa é o clique humano no cartão.
            'preparar_consulta' => app(CestaConsulta::class)->preparar($args, $dono,
                $origem instanceof ContextoTurno ? $origem->conversa : app(HistoricoConversa::class)->abrir($dono)),
            // Só PREPARA (R$ 0): a busca do CPF pelo nome roda no clique humano do cartão.
            'descobrir_cpf' => app(DescobertaCpf::class)->preparar($args, $dono,
                $origem instanceof ContextoTurno ? $origem->conversa : app(HistoricoConversa::class)->abrir($dono),
                (string) $this->textoDaPessoa($origem)),
            default => throw ValidationException::withMessages(['ferramenta' => 'Ferramenta não permitida.']),
        };
    }

    /**
     * O que a pessoa disse nesta conversa, incluindo o pedido do turno (que só vai ao banco no fim).
     * `null` = caminho da tela (`Request`, clique num grupo do panorama): é NAVEGAÇÃO, não recomendação,
     * e o grupo aberto à mão mostra tudo, inclusive o que está parado.
     */
    private function textoDaPessoa(Request|ContextoTurno $origem): ?string
    {
        if (! $origem instanceof ContextoTurno) {
            return null;
        }

        return trim(app(HistoricoConversa::class)->textoDaPessoa($origem->conversa)."\n".$origem->mensagem);
    }

    /**
     * Dois eixos distintos, resolvidos em UM lugar: a CONVERSA é privada ao ATOR
     * (`assistente_conversas.ator_id`, `HistoricoConversa::doAtor`), mas o DADO lido ou gravado
     * pertence à CONTA, isto é, ao DONO (`processos.user_id`, `clientes.user_id` e
     * `calculos_custo_processo.user_id` guardam o dono). Ferramenta nova recebe o dono, nunca o ator.
     */
    public function donoDe(Request|ContextoTurno $origem): User
    {
        return $origem instanceof ContextoTurno
            ? $origem->dono
            : ($origem->attributes->get('account_context')?->owner() ?? $origem->user());
    }

    /** O ATOR (quem digita), para o eixo de responsabilidade da conta; o dado continua sendo do dono. */
    private function atorDe(Request|ContextoTurno $origem): ?User
    {
        if ($origem instanceof ContextoTurno) {
            return $origem->ator;
        }
        $contexto = $origem->attributes->get('account_context');

        return $contexto instanceof \App\Support\AccountContext ? $contexto->actor() : $origem->user();
    }

    /**
     * A descrição do parâmetro na spec é a da documentação (markdown, marcas, parágrafos). No cartão do
     * chat vai a primeira frase, limpa e curta: a doc completa está a um clique, em `doc_url`.
     */
    private static function descricaoCurta(string $texto): string
    {
        $t = preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $texto) ?? $texto;
        $t = str_replace(['**', '`'], '', $t);
        $t = trim(preg_replace('/\s+/u', ' ', $t) ?? $t);
        if (preg_match('/^(.{20,}?[.;:])\s/u', $t, $m)) {
            $t = $m[1];
        }

        $t = rtrim($t, ' :;');

        return mb_strlen($t) > 160 ? rtrim(mb_substr($t, 0, 157)).'…' : $t;
    }

    /** Chaves de fonte cujo preço pela API é emolumento + TAXA da faixa de volume do mês. */
    // A cadeia entrou em 26/11/2026: fora daqui ela caía em `FaixaPrecoApi`, que lança
    // LogicException para o provider do RI Digital (não é faixa, é taxa + emolumento).
    private const CHAVES_CARTORIO = \App\Support\Consultas\PrecoOnr::FONTES_COM_TAXA;

    /**
     * Canal API para o assistente: as APIs ABERTAS (canônicas por chave, para as 27 irmãs da CND
     * estadual não virarem 27 linhas), as três faixas de volume (Padrão, Volume, Atacado) e o preço desta
     * conta, e a situação de acesso com o volume do mês. Nada aqui vem da memória do modelo:
     * `FaixaPrecoApi`, `PrecoOnr`, `VolumeMensal` e `PedidoAcessoApi::situacao` são as fontes. R$ 0,
     * nenhuma origem tocada.
     */
    private function catalogoApis(array $args, User $dono, ?User $ator): array
    {
        $in = Validator::make($args, ['slug' => 'nullable|string|max:80'])->validate();
        $slug = strtolower(trim((string) ($in['slug'] ?? '')));
        $catalogo = app(CatalogoApisProprias::class);
        $publico = app(CatalogoApiService::class);
        $publicas = $catalogo->publicas();
        $situacao = app(PedidoAcessoApi::class)->situacao($dono, $ator);
        $volume = app(\App\Services\Consultas\VolumeMensal::class);
        $noMes = fn (string $eixo): array => ['no_mes' => $n = $volume->noMes($dono, $eixo),
            'faixa' => \App\Services\Consultas\VolumeMensal::faixa($eixo, $n + 1)];
        $comum = ['tipo' => 'catalogo_apis', 'apurado_em' => now()->toIso8601String(),
            'conta' => [...$situacao, 'volume_mensal' => [
                'cartorio' => $noMes(\App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO),
                'consultas' => $noMes(\App\Support\Consultas\EixoFranquia::VOLUME_API),
            ]],
            'doc_url' => '/apis', 'precos_url' => \App\Support\Marca::urlApi('/precos-por-volume'), 'tokens_url' => '/app/apis/tokens'];

        // Abertas = integráveis e publicáveis; uma por chave de fonte (canônica). Spec sem chave entra sozinha.
        $abertas = [];
        $variantes = [];
        foreach ($catalogo->todas() as $spec) {
            if (! $spec->integravel() || ! isset($publicas[$spec->slug()])) {
                continue;
            }
            $chave = $spec->chaveFonte();
            if ($chave !== null) {
                $variantes[$chave] = ($variantes[$chave] ?? 0) + 1;
            }
        }
        foreach ($catalogo->canonicas() as $chave => $spec) {
            if ($spec->integravel() && isset($publicas[$spec->slug()])) {
                $abertas[$spec->slug()] = $spec;
            }
        }
        foreach ($catalogo->todas() as $spec) {
            if ($spec->chaveFonte() === null && $spec->integravel() && isset($publicas[$spec->slug()])) {
                $abertas[$spec->slug()] = $spec;
            }
        }

        $linha = function (\App\Services\Api\Contracts\EspecificacaoApi $spec) use ($publico, $dono, $variantes): array {
            $chave = (string) $spec->chaveFonte();
            $fonte = $chave !== '' ? $publico->fonte($chave) : null;
            $cartorio = in_array($chave, self::CHAVES_CARTORIO, true);
            $out = ['slug' => $spec->slug(), 'nome' => $spec->nome(), 'chave' => $chave,
                'grupo' => (string) ($fonte['grupo'] ?? 'outros'), 'grupo_label' => (string) ($fonte['grupo_label'] ?? 'Outras'),
                'doc_url' => '/apis/'.(string) ($fonte['slug_publico'] ?? ($chave !== '' ? $chave : $spec->slug())),
                'cartorio' => $cartorio];
            if ($cartorio) {
                $out['faixas'] = array_combine(\App\Services\Consultas\VolumeMensal::FAIXAS, array_map(
                    fn (string $f) => round((float) \App\Support\Consultas\PrecoOnr::taxaDaFaixa($chave, $f), 2),
                    \App\Services\Consultas\VolumeMensal::FAIXAS,
                ));
                $out['preco_conta'] = round((float) \App\Support\Consultas\PrecoOnr::condicao($chave, ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API, 'user_id' => $dono->id])['taxa'] ?? $out['faixas']['padrao'], 2);
            } else {
                // O preço próprio da fonte (`api.precos_por_fonte`) só sobe: vale em todas as faixas.
                $proprio = (float) config("api.precos_por_fonte.{$chave}", 0.0);
                $out['faixas'] = array_map(fn (float $v) => round(max($v, $proprio), 2), FaixaPrecoApi::escada($chave));
                $out['preco_conta'] = FaixaPrecoApi::precoDe($chave, false, $dono->id);
            }
            $out['preco_avulso'] = $out['faixas']['padrao'];
            $out['preco_atacado'] = $out['faixas']['atacado'];
            if (($variantes[$chave] ?? 0) > 1) {
                $out['variantes_por_uf'] = $variantes[$chave];
            }

            return $out;
        };

        if ($slug !== '') {
            $spec = $abertas[$slug] ?? null;
            if ($spec === null) {
                return [...$comum, 'erro' => 'API inexistente ou fechada.', 'slugs_validos' => array_keys($abertas)];
            }
            $l = $linha($spec);
            $limites = $spec->limites();
            $api = [...$l, 'resumo' => $spec->resumo(), 'metodo' => $spec->metodo(), 'caminho' => $spec->caminho(),
                'parametros' => array_map(fn (array $p) => ['nome' => (string) $p['nome'], 'obrigatorio' => (bool) ($p['obrigatorio'] ?? false),
                    'descricao' => self::descricaoCurta((string) ($p['descricao'] ?? ''))], $spec->parametros()),
                'latencia_p50_s' => $limites['latencia_p50_s'] ?? null, 'latencia_p95_s' => $limites['latencia_p95_s'] ?? null,
                'orgao' => (string) ($spec->orgao()['nome'] ?? ''),
                'cartorio' => $l['cartorio'] ? ['taxa_avulsa' => $l['preco_avulso'], 'faixas' => $l['faixas'],
                    'nota' => 'mais o emolumento do cartório, que varia por UF e cartório'] : null];

            return [...$comum, 'api' => $api,
                'observacao' => 'Nada foi consultado nem cobrado.',
                'orientacao' => 'A TELA mostra parâmetros e preços. No texto: para que serve, o preço numa frase (de '
                    .'preco_avulso a preco_atacado conforme o volume do mês; cartório: emolumento + taxa), o preço desta conta '
                    .'se for diferente, e o próximo passo por conta.acesso: '
                    .'liberada → criar token (abrir_tela apis_tokens); pendente → ofereça registrar o pedido (pedir_acesso_api); '
                    .'pedido_registrado → está com a operação; nao_responsavel → peça ao responsável pela conta. '
                    .'Documentação pública em doc_url. Não ofereça catalogo_fontes.'];
        }

        $grupos = [];
        foreach ($abertas as $spec) {
            $l = $linha($spec);
            $grupos[$l['grupo']] ??= ['grupo' => $l['grupo'], 'label' => $l['grupo_label'], 'apis' => []];
            $grupos[$l['grupo']]['apis'][] = array_diff_key($l, ['grupo' => 1, 'grupo_label' => 1]);
        }
        uasort($grupos, fn ($a, $b) => [$a['grupo'] !== 'imoveis_registro', $a['label']] <=> [$b['grupo'] !== 'imoveis_registro', $b['label']]);

        return [...$comum, 'grupos' => array_values($grupos), 'total' => count($abertas),
            'observacao' => 'Nada foi consultado nem cobrado.',
            'orientacao' => 'Preços: sem mensalidade, com desconto por volume no mês (faixas Padrão, Volume e Atacado; '
                .'conta.volume_mensal diz onde a conta está) e o desta conta em preco_conta. Cartório: emolumento + a taxa '
                .'mostrada. A regra completa está em precos_url. A TELA mostra a tabela; no texto cite só as APIs que '
                .'respondem ao pedido, com o preço de preco_avulso a preco_atacado numa frase, e diga o próximo passo '
                .'conforme conta.acesso: liberada → criar token (abrir_tela apis_tokens); '
                .'pendente → ofereça registrar o pedido (pedir_acesso_api); pedido_registrado → está com a operação; '
                .'nao_responsavel → peça ao responsável pela conta. Para detalhe de uma API chame de novo com slug. '
                .'Doc pública em doc_url. Não ofereça catalogo_fontes.'];
    }

    private function contexto(int $id): array
    {
        return ['apurado_em' => now()->toIso8601String(),
            'processos' => Processo::where('user_id', $id)->count(),
            'processos_monitorados' => Processo::where('user_id', $id)->where('monitorado', true)->count(),
            'clientes' => Cliente::where('user_id', $id)->count(),
            'calculos_custo_recentes' => CalculoCustoProcesso::doUsuario($id)->whereNull('rascunho')->latest()->limit(5)
                ->get(['id', 'titulo', 'total_cents'])->map(fn ($c) => [
                    'titulo' => $c->titulo, 'total_cents' => $c->total_cents,
                    'url' => '/app/custo-processo/'.$c->id,
                ])->all(),
            'observacao' => 'Dados cadastrados nesta conta; contagem não equivale a consulta atual às fontes.'];
    }

    private function processos(array $args, int $userId): array
    {
        $in = Validator::make($args, ['busca' => 'required|string|min:3|max:100'])->validate();
        // Literal substring: %, _ e barra não podem ampliar a busca do usuário.
        $busca = '%'.addcslashes($in['busca'], '%_\\').'%';
        $rows = Processo::where('user_id', $userId)
            ->where(fn ($q) => $q->where('numero_cnj', 'ilike', $busca)->orWhere('numero_formatado', 'ilike', $busca)->orWhere('classe', 'ilike', $busca))
            ->latest('id')->limit(10)->get(['id', 'numero_formatado', 'numero_cnj', 'classe', 'tribunal', 'monitorado', 'ultima_verificacao_em']);

        return ['limite' => 10, 'processos' => $rows->map(fn ($p) => [
            'numero' => $p->numero_formatado ?: $p->numero_cnj, 'classe' => $p->classe,
            'tribunal' => $p->tribunal, 'monitorado' => $p->monitorado,
            'ultima_verificacao_em' => $p->ultima_verificacao_em?->toIso8601String(),
            'url' => '/app/processos/'.$p->id,
        ])->all()];
    }

    /**
     * Quais processos do acervo tiveram movimentação nos últimos N dias — só do banco local, sem
     * origem externa e sem custo. A janela é de dias do calendário de São Paulo (`data` é coluna
     * `date`): de hoje-N até hoje, inclusive.
     *
     * 🔴 O que vai ao modelo é sinal derivado (contagens, datas, tribunal, classe, flags). O texto da
     * movimentação cita terceiros e não há DPA com o provedor de IA: ele só viaja em `para_tela`,
     * que `ConversaAssistente` remove antes de entregar a saída ao modelo.
     */
    private function movimentados(array $args, int $donoId): array
    {
        $in = Validator::make($args, ['dias' => 'required|integer|min:1|max:30'])->validate();
        $dias = (int) $in['dias'];
        $hoje = now('America/Sao_Paulo')->startOfDay();
        $de = $hoje->copy()->subDays($dias)->toDateString();
        $ate = $hoje->toDateString();

        $grupos = DB::table('processo_movimentacoes as m')
            ->join('processos as p', 'p.id', '=', 'm.processo_id')
            ->where('p.user_id', $donoId)
            ->whereNull('p.arquivado_em')
            ->whereBetween('m.data', [$de, $ate])
            ->groupBy('m.processo_id')
            ->selectRaw('m.processo_id, count(*) as total, max(m.data) as ultima')
            ->get();

        $lista = $grupos->sortBy([['ultima', 'desc'], ['total', 'desc'], ['processo_id', 'asc']])->values();
        $mostrados = $lista->take(10);
        $processos = Processo::where('user_id', $donoId)->whereIn('id', $mostrados->pluck('processo_id'))
            ->get(['id', 'numero_formatado', 'numero_cnj', 'classe', 'tribunal', 'monitorado', 'ultima_verificacao_em'])->keyBy('id');
        $textos = DB::table('processo_movimentacoes')->whereIn('processo_id', $mostrados->pluck('processo_id'))
            ->whereBetween('data', [$de, $ate])->orderByDesc('data')->orderByDesc('id')
            ->get(['processo_id', 'texto'])->unique('processo_id')->keyBy('processo_id');

        $saida = [];
        $paraTela = [];
        foreach ($mostrados as $g) {
            $p = $processos[$g->processo_id] ?? null;
            if ($p === null) {
                continue;
            }
            $url = '/app/processos/'.$p->id;
            // `processos.tribunal` guarda o segmento `J.TR` do CNJ ("8.05"), que não diz nada a
            // advogado nenhum. `TribunalCnj` é o mapa já medido da plataforma e devolve o próprio
            // segmento quando não catalogado — degrada para o que havia antes, nunca para um nome errado.
            $saida[] = ['numero' => $p->numero_formatado ?: $p->numero_cnj, 'tribunal' => TribunalCnj::sigla((string) $p->tribunal), 'classe' => $p->classe,
                'movimentacoes' => (int) $g->total, 'ultima_movimentacao_em' => $g->ultima, 'monitorado' => (bool) $p->monitorado,
                'ultima_verificacao_em' => $p->ultima_verificacao_em?->toIso8601String(), 'url' => $url];
            $paraTela[] = ['url' => $url, 'texto' => Str::limit(trim((string) ($textos[$g->processo_id]->texto ?? '')), 220)];
        }
        $movimentacoes = (int) $lista->sum('total');

        return ['tipo' => 'processos_movimentados', 'apurado_em' => now()->toIso8601String(),
            'janela' => ['dias' => $dias, 'de' => $de, 'ate' => $ate],
            'processos_movimentados' => $lista->count(), 'movimentacoes' => $movimentacoes,
            'limite' => 10, 'limitado' => $lista->count() > 10, 'processos' => $saida,
            'conclusao' => $lista->isEmpty()
                ? "Nenhum processo se movimentou entre {$de} e {$ate} nos registros locais."
                : "{$lista->count()} processo(s) com {$movimentacoes} movimentação(ões) entre {$de} e {$ate} nos registros locais.",
            'observacao' => 'Registros locais datados da última verificação de cada processo; não é consulta atual ao tribunal. Leitura gratuita.',
            'para_tela' => $paraTela];
    }

    /**
     * Panorama do catálogo: o que existe para PF/PJ, o que entrega AGORA, quanto custa NESTA conta
     * e o que a fonte exige do alvo. Leitura de config + registry: R$ 0, nenhuma origem tocada.
     *
     * 🔴 O estado sai de `grupos()`, NUNCA de `pronta()`. Fonte registrada e pronta ainda pode não
     * vender: manutenção comercial (`advocacia.fontes_em_manutencao`), breaker, janela de
     * lançamento, fonte sensível sem liberação da conta, depósito pendente. `pronta()` não prova
     * venda nem homologação, e quem prometer por ela anuncia o que o checkout recusa.
     *
     * Dois modos porque o catálogo passa de 160 fontes: sem `grupo` vem o panorama compacto (chave,
     * nome, preço, estado), sem as `em_breve`, que entram só na contagem; com `grupo` vem o detalhe
     * daquele grupo, com requisitos do alvo, prazo e especificidades.
     *
     * 🔴 `uf` é o terceiro eixo, e é ele que faz a diferença entre orientar e despejar: metade do
     * catálogo vale só para certos estados (`EscopoUfFonte`), então sem recorte o grupo judicial de
     * PF abre 68 fontes disponíveis das quais 42 são de tribunais que não julgam o alvo. Com UF,
     * sobram 26. Sem UF, o resultado DIZ quantas dependem do estado (`depende_da_uf`) e ordena a
     * cobertura nacional na frente, para a resposta recomendar o que serve e PERGUNTAR o estado —
     * em vez de pedir o panorama outra vez (reclamação de 09/11/2026).
     */
    private function catalogo(array $args, int $donoId, ?string $textoDaPessoa = null): array
    {
        $args['tipo_pessoa'] = strtoupper(trim((string) ($args['tipo_pessoa'] ?? '')));
        // `strict` no schema da ferramenta torna todo campo obrigatório, então o modelo manda
        // `uf: ""` quando não sabe o estado: string vazia vira null, senão `Rule::in` a recusaria.
        $args['uf'] = Uf::normalizar((string) ($args['uf'] ?? '')) ?: null;
        $in = Validator::make($args, [
            'tipo_pessoa' => 'required|in:PF,PJ',
            'grupo' => 'nullable|string|max:60',
            'uf' => ['nullable', 'string', Rule::in(Uf::TODAS)],
            'destaque' => 'nullable|array|max:10',
            'destaque.*' => 'string|max:80',
        ])->validate();
        // Minúscula porque toda chave do catálogo é minúscula (488 conferidas em 20/11/2026) e o modelo
        // escreve como a pessoa falou: `CNDT` não casava com `cndt` e o grupo caía no erro.
        $destaque = array_values(array_filter(array_map(fn ($c) => mb_strtolower(trim((string) $c)), (array) ($in['destaque'] ?? []))));
        $grupos = app(CatalogoFontesAvulsas::class)->grupos($in['tipo_pessoa'], $donoId);
        $grupo = strtolower(trim((string) ($in['grupo'] ?? '')));
        $uf = (string) ($in['uf'] ?? '');
        $comum = ['tipo' => 'catalogo_fontes', 'tipo_pessoa' => $in['tipo_pessoa'],
            'apurado_em' => now()->toIso8601String()];
        if ($uf !== '') {
            $comum['uf'] = $uf;
        }

        // 🔴 A fonte PEDIDA decide o grupo (20/11/2026): "consultar a CNDT" saiu com grupo inventado
        // ("trabalhista"), o erro virou cartão de "0 fontes entregam agora" e a conversa acabou ali.
        // O modelo chuta o nome do grupo; a chave da fonte ele acerta. Se nenhuma fonte destacada
        // está no grupo pedido (ou o grupo não existe), abre o grupo onde a primeira delas mora.
        if ($destaque !== []) {
            $grupoDe = static fn (string $g) => array_intersect($destaque,
                array_map(fn ($f) => (string) ($f['chave'] ?? ''), (array) ($grupos[$g]['fontes'] ?? []))) !== [];
            if ($grupo === '' || ! isset($grupos[$grupo]) || ! $grupoDe($grupo)) {
                foreach (array_keys($grupos) as $g) {
                    if ($grupoDe((string) $g)) {
                        $grupo = (string) $g;

                        break;
                    }
                }
            }
        }

        if ($grupo !== '') {
            if (! isset($grupos[$grupo])) {
                // Erro sem orientação é beco: nos turnos #95–#101 (20/11/2026) o modelo recebeu isto e
                // desistiu, dizendo à pessoa que "não identificou a fonte". O enum do schema mistura os
                // grupos de PF e PJ, então grupo de PJ para alvo PF ainda chega aqui.
                return [...$comum, 'erro' => 'Grupo inexistente para este tipo de pessoa.',
                    'grupos_validos' => array_keys($grupos),
                    'orientacao' => 'Chame catalogo_fontes de novo NESTA resposta com um dos grupos_validos e, se a '
                        .'pessoa pediu uma fonte pelo nome, com a chave dela em destaque (o grupo certo abre '
                        .'sozinho). Não peça nada à pessoa nem diga que a fonte não foi encontrada.'];
            }

            // Recorte por estado ANTES de qualquer teto: 68 certidões judiciais de PF viram 26
            // quando o alvo é de São Paulo, e as 42 de outros estados nunca deviam ter ocupado a
            // tela. `uf_escopo` nulo = sem recorte (nacional ou UF como parâmetro).
            [$fontes, $forenses, $foraDeVenda, $porObjeto] = [[], 0, [], []];
            // Conversa 50: alvo PF com o CPF já dito não recebe a busca que acha o CPF pelo nome.
            $cpfConhecido = $in['tipo_pessoa'] === 'PF' && $textoDaPessoa !== null && self::textoTemDocumento($textoDaPessoa);
            foreach ((array) ($grupos[$grupo]['fontes'] ?? []) as $f) {
                if ($cpfConhecido && DescobreDocumento::descobreCpf((string) ($f['chave'] ?? ''))) {
                    continue;
                }
                $escopo = EscopoUfFonte::ufsDe((string) ($f['chave'] ?? ''), $f['uf_escopo'] ?? null);
                if ($uf !== '' && $escopo !== null && ! in_array($uf, $escopo, true)) {
                    $forenses++;

                    continue;
                }
                // 🔴 Quando a CLARA abre o grupo, o cartão RECOMENDA (conversa 37, 20/11/2026): fonte em
                // manutenção e fonte que parte de placa que ninguém citou saíam como opção. A pedida pelo nome
                // fica sempre, para a pessoa ver o estado dela; fora de venda vai ao modelo pelo nome. O clique
                // no panorama (`$textoDaPessoa` nulo) e a tela de Consultas seguem mostrando tudo.
                $pedida = $textoDaPessoa === null || in_array((string) ($f['chave'] ?? ''), $destaque, true);
                if (! $pedida && ($f['estado'] ?? '') !== 'disponivel') {
                    $foraDeVenda[] = ['nome' => (string) ($f['nome'] ?? ''), 'estado' => (string) ($f['estado_label'] ?? $f['estado'] ?? '')];

                    continue;
                }
                $objeto = IdentificadorDeObjeto::faltandoNoTexto((array) ($f['requisitos_alvo'] ?? []), (string) $textoDaPessoa);
                if (! $pedida && $objeto !== []) {
                    $rotulo = IdentificadorDeObjeto::rotulo($objeto[0]);
                    $porObjeto[$rotulo] ??= ['campo' => $objeto[0], 'rotulo' => $rotulo, 'fontes' => 0];
                    $porObjeto[$rotulo]['fontes']++;

                    continue;
                }
                $fontes[] = [...$f, 'uf_escopo' => $escopo];
            }
            $porObjeto = array_values($porObjeto);
            // O que ENTREGA vem primeiro (se o teto cortar, corta o que não vende) e, sem UF dita,
            // cobertura nacional antes de estadual: é o que se consulta sem decidir mais nada.
            usort($fontes, fn ($a, $b) => [($b['estado'] ?? '') === 'disponivel',
                $uf === '' && ($b['uf_escopo'] ?? null) === null]
                <=> [($a['estado'] ?? '') === 'disponivel', $uf === '' && ($a['uf_escopo'] ?? null) === null]);
            // 🔴 Fonte que a pessoa PEDIU pelo nome vem primeiro e já marcada (19/11/2026): "consultar
            // a CNDT" abria o grupo com a CNDT em quinto, desmarcada, no meio de seis outras. Marca só
            // o que entrega agora — caixa marcada em fonte parada seria cobrança impossível.
            if ($destaque !== []) {
                $pedidas = $resto = [];
                foreach ($fontes as $f) {
                    if (in_array((string) ($f['chave'] ?? ''), $destaque, true)) {
                        $pedidas[] = [...$f, 'destaque' => true,
                            ...(($f['estado'] ?? '') === 'disponivel' ? ['marcada' => true] : [])];
                    } else {
                        $resto[] = $f;
                    }
                }
                $fontes = [...$pedidas, ...$resto];
            }
            $contadas = fn (array $lista) => count(array_filter($lista, fn ($fonte) => ($fonte['estado'] ?? null) !== 'restrita'));
            $total = $contadas($fontes);
            $cortadas = $contadas(array_slice($fontes, self::FONTES_POR_GRUPO));
            $dependemDeUf = count(array_filter($fontes, fn ($f) => ($f['uf_escopo'] ?? null) !== null
                && ($f['estado'] ?? '') === 'disponivel'));

            $pagina = array_slice($fontes, 0, self::FONTES_POR_GRUPO);
            $acessos = array_column(array_filter($pagina, fn ($fonte) => ($fonte['estado'] ?? null) === 'restrita'),
                'pedir_acesso_url', 'chave');

            return [...$comum, 'grupo' => $grupo, 'label' => (string) ($grupos[$grupo]['label'] ?? $grupo),
                ...($acessos === [] ? [] : ['para_tela' => ['acessos_restritos' => $acessos]]),
                'fontes_no_grupo' => $total, 'omitidas' => $cortadas,
                ...($forenses > 0 ? ['outros_estados' => $forenses] : []),
                ...($porObjeto !== [] ? ['por_identificador' => $porObjeto] : []),
                ...($foraDeVenda !== [] ? ['fora_de_venda' => $foraDeVenda] : []),
                ...($uf === '' && $dependemDeUf > 0 ? ['depende_da_uf' => $dependemDeUf] : []),
                'fontes' => array_map(fn (array $f) => [...$this->detalharFonte($f, (string) $uf, $donoId),
                    ...array_intersect_key($f, ['destaque' => 1, 'marcada' => 1])], $pagina),
                'observacao' => 'Nada foi consultado nem cobrado.',
                'orientacao' => 'Preço já é o desta conta. Só ofereça fonte com estado disponivel; as demais '
                    .'existem e não entregam agora. A TELA já mostra a tabela com preço, estado e botão de '
                    .'consultar: no texto não repita a lista, diga o porquê da escolha e o que falta do alvo.'
                    .($cortadas > 0 ? ' '.$cortadas.' fonte(s) não couberam; diga isso se pedirem a lista inteira.' : '')
                    .($forenses > 0 ? ' '.$forenses.' fonte(s) deste grupo são de outros estados e ficaram fora do recorte '.$uf.'.' : '')
                    .($porObjeto !== [] ? ' Fontes que partem de '.implode(', ', array_column($porObjeto, 'rotulo')).' ficaram fora '
                        .'porque a pessoa não citou esse dado: não as recomende; a tela avisa que existem.' : '')
                    .($foraDeVenda !== [] ? ' As de fora_de_venda existem e não entregam agora: diga só se perguntarem.' : '')
                    .($uf === '' && $dependemDeUf > 0 ? ' '.$dependemDeUf.' fonte(s) deste grupo valem só para certos '
                        .'estados (campo uf_escopo). Recomende as de cobertura nacional e PERGUNTE, em uma frase, em que '
                        .'estado o alvo mora, trabalha ou tem bens; com a resposta, chame este mesmo grupo com uf '
                        .'preenchida, nunca o panorama de novo.' : '')];
        }

        $saida = [];
        $totais = ['disponivel' => 0, 'sem_entregar_agora' => 0, 'em_breve' => 0];
        [$dependemDeUf, $forenses] = [0, 0];
        foreach ($grupos as $chaveGrupo => $g) {
            $exemplos = ['nacional' => [], 'uf' => []];
            $contagem = ['disponivel' => 0, 'sem_entregar_agora' => 0, 'em_breve' => 0];
            [$porUf, $fora] = [0, 0];
            foreach ((array) ($g['fontes'] ?? []) as $f) {
                $escopo = EscopoUfFonte::ufsDe((string) ($f['chave'] ?? ''), $f['uf_escopo'] ?? null);
                if ($uf !== '' && $escopo !== null && ! in_array($uf, $escopo, true)) {
                    $fora++;

                    continue;
                }
                $estado = (string) ($f['estado'] ?? '');
                if ($estado === 'restrita') {
                    continue;
                }
                $balde = match ($estado) {
                    'disponivel' => 'disponivel',
                    'em_breve' => 'em_breve',
                    default => 'sem_entregar_agora',
                };
                $contagem[$balde]++;
                $totais[$balde]++;
                // Só amostra de NOME, e só do que entrega agora: é o bastante para o modelo
                // escolher o grupo. O catálogo inteiro aqui dava 35 KB por chamada — gastava o
                // turno e cobrava tokens a cada pergunta. Nacional primeiro, porque é o que se
                // recomenda antes de saber o estado do alvo.
                if ($balde === 'disponivel') {
                    if ($escopo !== null) {
                        $porUf++;
                    }
                    $exemplos[$escopo === null ? 'nacional' : 'uf'][] = (string) ($f['nome'] ?? '');
                }
            }
            $dependemDeUf += $porUf;
            $forenses += $fora;
            $saida[] = ['grupo' => (string) $chaveGrupo, 'label' => (string) ($g['label'] ?? $chaveGrupo),
                ...$contagem,
                ...($uf === '' && $porUf > 0 ? ['depende_da_uf' => $porUf] : []),
                ...($uf !== '' && $fora > 0 ? ['outros_estados' => $fora] : []),
                'exemplos' => array_slice([...$exemplos['nacional'], ...$exemplos['uf']], 0, self::EXEMPLOS_POR_GRUPO)];
        }

        return [...$comum, 'grupos' => $saida, 'totais' => $totais,
            ...($dependemDeUf > 0 ? ['depende_da_uf' => $dependemDeUf] : []),
            ...($forenses > 0 ? ['outros_estados' => $forenses] : []),
            'conclusao' => $totais['disponivel'].' fonte(s) entregam agora para '.$in['tipo_pessoa']
                .($uf !== '' ? ' no recorte '.$uf : '').'; '
                .$totais['sem_entregar_agora'].' existem e não entregam agora; '
                .$totais['em_breve'].' ainda sem integração.',
            'observacao' => 'Nada foi consultado nem cobrado.',
            'orientacao' => 'Panorama por grupo com amostra de nomes. Chame de novo com o campo grupo '
                .'para ver chave, preço, prazo e requisitos de cada fonte do grupo.'
                .($uf !== '' ? ' Recorte '.$uf.' aplicado: as fontes de outros estados saíram da contagem.'
                    : ($dependemDeUf > 0 ? ' '.$dependemDeUf.' fonte(s) do catálogo valem só para certos estados '
                        .'(campo depende_da_uf por grupo). Numa primeira resposta sobre avaliar uma pessoa: recomende '
                        .'o que tem cobertura nacional, detalhe UM grupo e PERGUNTE, em uma frase, em que estado o alvo '
                        .'mora, trabalha ou tem bens. Quando a pessoa responder o estado, chame o GRUPO com uf '
                        .'preenchida; não chame o panorama outra vez.' : ''))];
    }

    /**
     * Porta da INTENÇÃO: "avaliar um futuro sócio" vira a lista de perguntas da pauta, cruzando os
     * grupos de procedência do catálogo numa chamada só (a trava de um grupo por turno não vale aqui).
     * Leitura local, R$ 0, nada consultado. Preço e cota não entram: são de `ResumoPergunta` e da tela.
     *
     * 🔴 Quatro listas, quatro frases: `perguntas` (entrega), `sem_entrega` (existe e não entrega agora),
     * `nao_se_aplica` (serve a outro tipo de alvo) e `pendente_de_uf` (depende do estado). Colapsar
     * qualquer uma em "não temos" é o assistente mentir com a verdade na mão.
     */
    private function roteiro(array $args, int $donoId, ?array $foco = null, ?string $textoDaPessoa = null): array
    {
        $args['tipo_pessoa'] = strtoupper(trim((string) ($args['tipo_pessoa'] ?? '')));
        // `strict` torna todo campo obrigatório: "" = ainda não sei o estado, caminho PRINCIPAL da 1ª resposta.
        $args['uf'] = Uf::normalizar((string) ($args['uf'] ?? '')) ?: null;
        $in = Validator::make($args, [
            'tipo_pessoa' => 'required|in:PF,PJ',
            'pauta' => 'nullable|string|max:60',
            'uf' => ['nullable', 'string', Rule::in(Uf::TODAS)],
        ])->validate();
        $catalogo = app(CatalogoPautas::class);
        $uf = (string) ($in['uf'] ?? '');
        $comum = ['tipo' => 'roteiro_consulta', 'tipo_pessoa' => $in['tipo_pessoa'],
            'apurado_em' => now()->toIso8601String(), ...($uf !== '' ? ['uf' => $uf] : [])];
        $pautas = $catalogo->todas($in['tipo_pessoa'], $donoId);
        $chave = strtolower(trim((string) ($in['pauta'] ?? '')));

        if ($chave === '') {
            // 🔴 O que JÁ foi pedido para o alvo em foco sugere o objetivo (conversa 37, 20/11/2026): a CNDT de
            // um CPF costuma ser certidão de vendedor de imóvel, de locatário ou de futuro sócio. Os roteiros
            // que usam essas fontes sobem (ordem estável no resto) e viram a HIPÓTESE da pergunta, em vez de
            // a Clara recomendar um grupo do catálogo sem saber para que é a consulta.
            $jaPedidas = $foco !== null && ($foco['tipo_pessoa'] ?? $in['tipo_pessoa']) === $in['tipo_pessoa']
                ? (array) $foco['fontes'] : [];
            $indexadas = $catalogo->perguntas()->indexadas();
            [$usam, $outras] = [[], []];
            foreach ($pautas as $p) {
                $doRoteiro = [];
                foreach ($p->perguntas as $q) {
                    $doRoteiro = [...$doRoteiro, ...(isset($indexadas[$q]) ? $indexadas[$q]->fontes : [])];
                }
                $usa = $jaPedidas !== [] && array_intersect($jaPedidas, $doRoteiro) !== [];
                $linha = ['chave' => $p->chave, 'rotulo' => $p->rotulo, 'texto' => Str::limit($p->texto, 200),
                    ...($usa ? ['usa_o_ja_consultado' => true] : [])];
                $usa ? $usam[] = $linha : $outras[] = $linha;
            }
            $nomes = array_map(fn (string $c) => NomeFonte::de($c), $jaPedidas);
            $rotulos = array_column($usam, 'rotulo');
            $listaRotulos = count($rotulos) > 1
                ? implode(', ', array_slice($rotulos, 0, -1)).' e '.end($rotulos) : implode('', $rotulos);

            return [...$comum,
                'pautas' => [...$usam, ...$outras],
                ...($usam !== [] ? ['ja_consultado' => $nomes] : []),
                'observacao' => 'Nada foi consultado nem cobrado.',
                'orientacao' => $usam !== []
                    ? 'O objetivo ainda não foi dito. Escreva só duas frases, sem nome de outra fonte, sem preço e sem '
                        .'recomendar nada: (1) como hipótese, diga que '.implode(' e ', $nomes).' costuma entrar em '
                        .$listaRotulos.', e que esses roteiros vêm primeiro no cartão; (2) PERGUNTE qual é o caso, ou se '
                        .'é outro objetivo. Com a resposta, chame roteiro_consulta com a pauta escolhida. A TELA lista as '
                        .'pautas: no texto não repita a lista.'
                    : 'Se o pedido JÁ diz o objetivo, escolha a pauta que casa e chame de novo com o campo pauta; se nenhuma '
                        .'casar, use catalogo_fontes. Se o objetivo não foi dito, PERGUNTE em uma frase qual é o caso, sem '
                        .'recomendar fonte. A TELA lista as pautas: no texto não as repita.'];
        }

        $pauta = null;
        foreach ($pautas as $p) {
            if ($p->chave === $chave) {
                $pauta = $p;
            }
        }
        if ($pauta === null) {
            // Conversa 46 (25/11/2026): `localizar_pessoa` (só PF) para uma empresa devolvia só o erro, e a
            // resposta seguinte pedia "nome completo ou CNPJ" sem caminho nenhum. O erro agora traz a saída.
            // `erro` vai ao cartão quando o turno não traz roteiro nenhum: rótulo, nunca a chave.
            $deOutroTipo = $catalogo->de($chave);
            $validas = array_map(fn ($p) => $p->chave, $pautas);

            return [...$comum,
                'erro' => $deOutroTipo?->tipoPessoa !== null
                    ? 'O roteiro "'.$deOutroTipo->rotulo.'" é só para '.($deOutroTipo->tipoPessoa === 'PF' ? 'pessoa física' : 'pessoa jurídica').'.'
                    : 'Pauta inexistente para este tipo de pessoa.',
                'pautas_validas' => $validas,
                'pautas_sugeridas' => array_map(fn ($p) => ['chave' => $p->chave, 'rotulo' => $p->rotulo], $pautas),
                'orientacao' => 'Escolha entre as pautas de '.$in['tipo_pessoa'].' ('.implode(', ', $validas).') a que casa com o '
                    .'pedido e chame roteiro_consulta de novo neste mesmo turno; se nenhuma casar, use catalogo_fontes. '
                    .'Na resposta, não fale do erro com a pessoa: ela não vê esta chamada.'];
        }

        $r = $catalogo->resolver($pauta, $in['tipo_pessoa'], $uf !== '' ? $uf : null, $donoId);
        $catalogoPerguntas = $catalogo->perguntas();
        $tipo = $in['tipo_pessoa'];
        // 🔴 Conversa 50 (26/11/2026): com o CPF já na conversa, "Localizar pessoa" voltou com "CPF pelo nome"
        // marcado. A pergunta que ACHA o CPF some do cartão quando ele já é conhecido (no texto ou no alvo em foco).
        if ($tipo === 'PF' && $textoDaPessoa !== null
            && (($foco['tipo_pessoa'] ?? null) === 'PF' || self::textoTemDocumento($textoDaPessoa))) {
            foreach (['perguntas', 'sem_entrega', 'nao_se_aplica'] as $lista) {
                $r[$lista] = array_values(array_filter($r[$lista],
                    fn (Pergunta $q) => ! in_array($q->chave, self::PERGUNTAS_QUE_ACHAM_O_DOCUMENTO, true)));
            }
        }
        // Linha da VITRINE de cada fonte (nome, preço desta conta, cota, requisitos): a mesma que o cartão
        // de `catalogo_fontes` desenha. Em 10/11/2026 o roteiro saiu só com rótulo de pergunta e contagem
        // ("5 fontes entregam") — sem nome, sem preço, sem caixa e sem botão — e o dono do produto leu,
        // com razão, um cartão fraco: o que vende é o NOME da fonte ("Contatos, endereços e parentes pelo
        // CPF"), e ele estava escondido atrás de um número.
        $vitrine = [];
        foreach (app(CatalogoFontesAvulsas::class)->grupos($tipo, $donoId) as $g) {
            foreach ((array) ($g['fontes'] ?? []) as $f) {
                $vitrine[(string) ($f['chave'] ?? '')] = $f;
            }
        }
        $omitidas = [];
        $vistas = [];
        // 🔴 Conversa 29 (23/11/2026): "quero encontrar o cpf de uma pessoa" abriu "Localizar pessoa" com sete
        // fontes marcadas (~R$ 83), quatro delas partindo do CPF que a pessoa queria achar ou de telefone e
        // e-mail que ela não tinha. Pelo chat (`$textoDaPessoa` não nulo) a caixa só nasce marcada quando a
        // fonte tem do que partir: sem documento do alvo, só a pergunta que ACHA o documento; e fonte que
        // parte de identificador (telefone, e-mail, placa...) só com ele citado. A fonte continua na lista.
        $semDocumento = $textoDaPessoa !== null && $foco === null && ! self::textoTemDocumento($textoDaPessoa);
        $lista = function (string $nome, bool $comResposta) use ($r, $tipo, $uf, $donoId, $catalogoPerguntas, $vitrine, $textoDaPessoa, $semDocumento, &$omitidas, &$vistas): array {
            $itens = array_slice($r[$nome], 0, $nome === 'perguntas' ? self::PERGUNTAS_QUE_ENTREGAM : self::PERGUNTAS_POR_LISTA);
            if (count($r[$nome]) > count($itens)) {
                $omitidas[$nome] = count($r[$nome]) - count($itens);
            }

            return array_map(function (Pergunta $q) use ($nome, $comResposta, $tipo, $uf, $donoId, $catalogoPerguntas, $vitrine, $textoDaPessoa, $semDocumento, &$omitidas, &$vistas) {
                $linha = [
                    'pergunta' => $q->chave, 'rotulo' => $q->rotulo, 'texto' => Str::limit($q->texto, 160),
                    ...($q->uf !== null ? ['uf' => $q->uf] : []),
                    ...($comResposta ? ['resposta' => (string) $q->resposta] : []),
                ];
                if ($nome !== 'perguntas') {
                    return $linha;
                }
                // 🔴 Só o que ENTREGA para ESTE tipo de alvo. `Pergunta->fontes` é o conjunto CANÔNICO,
                // sem filtro: dele saíam `cadastro` (cadastral de CNPJ) e `certidao_tcu` (não existe
                // para PF) num pedido sobre CPF.
                $entregam = $catalogoPerguntas->estadoDasQueEntregam($q->fontes, $tipo, $donoId);
                // Com a UF dita, fonte de outro estado sai (mesmo recorte de `catalogo_fontes`).
                foreach (array_keys($entregam) as $c) {
                    $escopo = EscopoUfFonte::ufsDe($c, $vitrine[$c]['uf_escopo'] ?? null);
                    if ($uf !== '' && $escopo !== null && ! in_array($uf, $escopo, true)) {
                        unset($entregam[$c]);
                    }
                }
                // As do PADRÃO primeiro: são as que já vêm marcadas, e o teto corta o fim da lista.
                $ordem = array_keys($entregam);
                usort($ordem, fn ($a, $b) => in_array($b, $q->padrao, true) <=> in_array($a, $q->padrao, true));
                $fontes = [];
                $jaAcima = 0;
                foreach ($ordem as $c) {
                    // Fonte que já apareceu numa pergunta anterior não se repete: `cadastro_quod` serve a
                    // "Quem é" e a "Como paga", e duas caixas da mesma fonte confundem a cesta.
                    if (isset($vistas[$c])) {
                        $jaAcima++;

                        continue;
                    }
                    if (count($fontes) >= self::FONTES_POR_PERGUNTA || count($vistas) >= self::FONTES_POR_ROTEIRO) {
                        $omitidas['fontes'] = ($omitidas['fontes'] ?? 0) + 1;

                        continue;
                    }
                    $vistas[$c] = true;
                    $f = $vitrine[$c] ?? ['chave' => $c, 'nome' => $c, 'estado' => $entregam[$c]];
                    $fonte = $this->resumirFonte($f, (string) $uf, $donoId);
                    foreach (['requisitos_pf', 'requisitos_alvo'] as $campo) {
                        if ((array) ($f[$campo] ?? []) !== []) {
                            $fonte[$campo] = (array) $f[$campo];
                        }
                    }
                    $escopo = EscopoUfFonte::ufsDe($c, $f['uf_escopo'] ?? null);
                    if ($escopo !== null) {
                        $fonte['uf_escopo'] = $escopo;
                    }
                    // Fonte de UM estado não vem marcada enquanto o estado do alvo é desconhecido: a
                    // JUCESP pré-marcada para um sócio que pode morar em Minas é cobrança por chute.
                    $semPontoDePartida = $textoDaPessoa !== null
                        && (($semDocumento && ! in_array($q->chave, self::PERGUNTAS_QUE_ACHAM_O_DOCUMENTO, true))
                            || IdentificadorDeObjeto::faltandoNoTexto((array) ($f['requisitos_alvo'] ?? []), $textoDaPessoa) !== []);
                    if (in_array($c, $q->padrao, true) && ! ($uf === '' && $escopo !== null) && ! $semPontoDePartida) {
                        $fonte['marcada'] = true;
                    }
                    $fontes[] = $fonte;
                }
                $linha['fontes'] = $fontes;
                $linha['fontes_entregam'] = count($entregam);
                if ($jaAcima > 0) {
                    $linha['ja_acima'] = $jaAcima;
                }

                return $linha;
            }, $itens);
        };
        $pendentes = array_slice($r['pendente_de_uf'], 0, self::PERGUNTAS_POR_LISTA);
        if (count($r['pendente_de_uf']) > count($pendentes)) {
            $omitidas['pendente_de_uf'] = count($r['pendente_de_uf']) - count($pendentes);
        }
        $perguntas = $lista('perguntas', false);
        $semEntrega = $lista('sem_entrega', true);
        $naoSeAplica = $lista('nao_se_aplica', false);
        $relatorio = $this->relatorioDaPauta($pauta->chave, $donoId);
        $kit = $this->kitDaPauta($pauta->chave, $tipo, $donoId);
        // Estado do alvo desconhecido e a pauta depende dele: o turno é SÓ a pergunta da UF. Medido em
        // 12/11/2026 num turno real (clique em "Futuro sócio", PJ): com a orientação de sempre o texto listava
        // seis fontes, a indisponível, as que não se aplicam e o relatório, e mandava "clique em consultar"
        // na mesma frase em que perguntava o estado. O cartão já mostra tudo isso; nomes, motivos e o pedido
        // de clique vêm na resposta seguinte, com a UF. Gatilho em código porque prompt não é trava.
        $pedeUf = $uf === '' && $pendentes !== [];
        $temTribunal = collect($pendentes)->contains(fn ($c) => preg_match('/^(processos|certidoes)_/', (string) $c) === 1);
        // Sem CPF do alvo e com a pergunta que o acha, o passo é a busca no chat (26/11/2026): o botão de
        // consultar do cartão pediria justamente o CPF que ainda não existe.
        $achaCpf = $semDocumento && collect($perguntas)
            ->contains(fn ($q) => in_array($q['pergunta'] ?? '', self::PERGUNTAS_QUE_ACHAM_O_DOCUMENTO, true));
        if ($achaCpf && $pauta->chave === 'localizar_pessoa') {
            return [...$comum, 'pauta' => $pauta->chave, 'rotulo' => 'Localizar CPF pelo nome',
                'perguntas' => array_values(array_filter($perguntas, fn ($q) => $q['pergunta'] === 'achar_cpf')),
                'orientacao' => 'O cartão pede o nome civil completo para localizar apenas o CPF. Se a pessoa já escreveu '
                    .'o nome completo, chame descobrir_cpf com ele. Caso contrário, peça o nome no campo do cartão.'];
        }
        $passoDoCpf = $achaCpf ? ' O CPF do alvo ainda não é conhecido: para achá-lo, chame descobrir_cpf com o nome civil '
            .'completo que a pessoa escreveu (e a máscara, se ela deu dígitos); sem o nome, peça só o nome. As outras '
            .'perguntas partem desse CPF.' : '';

        return [...$comum, 'pauta' => $pauta->chave, 'rotulo' => $pauta->rotulo, 'texto' => Str::limit($pauta->texto, 240),
            'perguntas' => $perguntas, 'sem_entrega' => $semEntrega, 'nao_se_aplica' => $naoSeAplica,
            'pendente_de_uf' => $pendentes,
            ...($omitidas !== [] ? ['omitidas' => $omitidas] : []),
            ...($relatorio !== null ? ['relatorio' => $relatorio] : []),
            ...($kit !== null ? ['kit' => $kit] : []),
            'observacao' => 'Nada foi consultado nem cobrado.',
            'orientacao' => $passoDoCpf.($pedeUf
                ? 'O estado do alvo ainda não foi dito e parte das perguntas depende dele (pendente_de_uf). Neste turno '
                    .'escreva só duas frases: (1) o roteiro "'.$pauta->rotulo.'" está no cartão, com as fontes que não '
                    .'dependem do estado já marcadas; (2) PERGUNTE em que estado '
                    .($tipo === 'PJ' ? 'a empresa tem sede, atua ou tem bens' : 'a pessoa mora, trabalha ou tem bens').'. Sem '
                    .'nome de fonte, sem preço, sem pedir o clique de consultar e sem falar de sem_entrega, nao_se_aplica '
                    .'ou relatório: o cartão já mostra, e a resposta com o estado trata disso. Com a resposta, chame esta '
                    .'pauta de novo com uf preenchida.'
                    .($temTribunal ? ' Aqui o estado também decide o tribunal onde se buscam PROCESSOS e certidões '
                        .'judiciais: diga isso dentro da pergunta.' : '')
                    .($omitidas !== [] ? ' Algumas perguntas não couberam; diga isso se pedirem a lista inteira.' : '')
                : 'Perguntas na ordem da pauta. A TELA mostra, dentro de cada pergunta, as fontes que entregam para este alvo '
                .'com nome, preço desta conta, caixa de marcar (as do padrão já vêm marcadas) e o botão de consultar: não repita a '
                .'lista inteira nem preço item a item. No texto, cite PELO NOME (campo nome de fontes) as 3 a 5 fontes mais fortes '
                .'para o pedido, diga o que falta do alvo e mande ajustar as caixas e clicar em consultar. Busca de PROCESSOS por '
                .'tribunal é capacidade central desta plataforma: quando o roteiro trouxer processos ou certidões de tribunal, '
                .'destaque-os, o cartão lista por tribunal, sistema e grau, e a pessoa escolhe. Três estados: sem_entrega = '
                .'existe e não entrega agora, diga o motivo que vier em resposta e nunca troque por fonte parecida; '
                // Turno real de 12/11/2026 (resposta "SP"): "empresas do sócio e ficha criminal não se aplicam a
                // este alvo PJ", sem ninguém perguntar. O cartão já lista; no texto é ruído.
                .'nao_se_aplica = NÃO mencione no texto, o cartão já lista; só se perguntarem, diga que não se aplica a '
                .'este alvo (nós temos, só não serve a este tipo de alvo), nunca "não temos"; '
                .'pendente_de_uf = depende do estado.'
                .($omitidas !== [] ? ' Algumas perguntas não couberam; diga isso se pedirem a lista inteira.' : '')
                .self::orientacaoDosPacotes($kit, $relatorio))];
    }

    /**
     * Fontes avulsas, kit ou relatório: a Clara INDICA o mais adequado ao objetivo dito, em vez de só
     * avisar que o pacote existe (conversa 51, 27/11/2026). Sem kit nem relatório, não há o que escolher.
     */
    private static function orientacaoDosPacotes(?array $kit, ?array $relatorio): string
    {
        if ($kit === null && $relatorio === null) {
            return '';
        }
        $pacotes = array_values(array_filter([
            $kit !== null ? 'o KIT (campo kit: as fontes padrão desta intenção num pedido, com o preço do pacote)' : null,
            $relatorio !== null ? 'o PEDIDO ÚNICO (campo relatorio: o relatório, num pedido só)' : null,
        ]));
        $criterios = array_values(array_filter([
            $relatorio !== null ? 'relatório quando ela quer tudo pronto num pedido só' : null,
            $kit !== null ? 'kit quando ela quer a varredura padrão desta intenção' : null,
            'fontes avulsas quando ela quer responder perguntas pontuais ou algo que '
                .($kit !== null && $relatorio !== null ? 'os pacotes não cobrem' : 'o pacote não cobre'),
        ]));

        return ' Além das fontes avulsas do cartão, há '.implode(' e ', $pacotes).'. Indique o caminho mais adequado ao '
            .'objetivo dito: '.implode('; ', $criterios).'. Diga o escolhido na frase de recomendação e cite o outro caminho '
            .'em meia frase, sem descrevê-lo além do campo texto e sem prometer que cobre o mesmo que a lista.';
    }

    /**
     * Terceiro caminho do roteiro: o kit da vitrine de Consultas para a mesma intenção. Só o kit que a
     * conta VÊ (segmentação do admin) e com fonte disponível; o preço é o do pacote, como na vitrine.
     *
     * @return array{rotulo: string, nome: string, texto: string, url: string, preco: float, preco_bruto: float, fontes: int}|null
     */
    private function kitDaPauta(string $pauta, string $tipo, int $donoId): ?array
    {
        $slug = self::KIT_DA_PAUTA[$pauta][$tipo] ?? null;
        if ($slug === null) {
            return null;
        }
        $kit = collect(app(CatalogoFontesAvulsas::class)->kits($donoId))->firstWhere('slug', $slug);
        if ($kit === null || (array) ($kit['fontes'] ?? []) === []) {
            return null;
        }

        return ['rotulo' => 'Kit de consultas', 'nome' => (string) $kit['nome'], 'texto' => (string) ($kit['descricao'] ?? ''),
            'url' => '/app/consultas?kit='.rawurlencode($slug), 'preco' => round((float) $kit['preco_total'], 2),
            'preco_bruto' => round((float) $kit['preco_bruto'], 2), 'fontes' => count((array) $kit['fontes'])];
    }

    /**
     * Segundo caminho do roteiro: o relatório que varre a intenção num pedido só. Só sai para conta que
     * alcança a tela — oferecer o que dá 403 parece defeito do produto.
     *
     * @return array{rotulo: string, texto: string, url: string, precos?: list<array{nome: string, preco: float}>}|null
     */
    private function relatorioDaPauta(string $pauta, int $donoId): ?array
    {
        $tipo = self::RELATORIO_DA_PAUTA[$pauta] ?? null;
        $dono = User::find($donoId);
        if ($tipo === null || $dono === null) {
            return null;
        }
        $servico = \App\Services\Relatorios\RelatorioPedidoService::class;
        if ($tipo === 'inquilino') {
            return $servico::inquilinoLiberado($dono) ? [
                'rotulo' => 'Relatório do inquilino',
                'texto' => 'Identificação, crédito, dívidas e ações de locação num pedido só, com parecer.',
                'url' => '/app/relatorios',
                // Sem preço o cartão da oferta era só um link: quem compara com a lista acima precisa do número.
                'precos' => [
                    ['nome' => 'Pessoa física', 'preco' => (float) config('relatorios.inquilino.precos.PF')],
                    ['nome' => 'Empresa', 'preco' => (float) config('relatorios.inquilino.precos.PJ')],
                ],
            ] : null;
        }

        return $servico::liberadoPara($dono) ? [
            'rotulo' => 'Relatório de pessoa ou empresa',
            'texto' => 'Identificação, certidões federais, protestos, dívida ativa, sanções e a justiça do estado num pedido só. '
                .'O Completo soma bureau de crédito e score.',
            'url' => '/app/relatorios',
            'precos' => [
                ['nome' => 'Essencial', 'preco' => (float) config('relatorios.precos.essencial')],
                ['nome' => 'Completo', 'preco' => (float) config('relatorios.precos.completo')],
            ],
        ] : null;
    }

    /** Linha compacta do panorama: o mínimo para escolher, sem encher o contexto do turno. */
    /**
     * Ato de cartório cujo emolumento é tabelado POR ESTADO: com a UF do alvo o preço já é o da
     * chamada, não o piso nacional. Matrícula e inteiro teor dependem do cartório e seguem "a partir de".
     */
    private const PRECO_FECHA_COM_UF = ['pesquisa_previa_bens'];

    private function resumirFonte(array $f, string $uf = '', ?int $donoId = null): array
    {
        $linha = ['chave' => (string) ($f['chave'] ?? ''), 'nome' => (string) ($f['nome'] ?? ''),
            'estado' => (string) ($f['estado'] ?? ''),
            'preco' => ($f['preco_sob_consulta'] ?? false) === true ? 'sob consulta' : (float) ($f['preco'] ?? 0)];
        if ($linha['estado'] === 'restrita') {
            return array_diff_key($linha, ['preco' => true]);
        }
        // Flag só aparece quando é verdadeira: ausência já diz o contrário e cada chave custa token.
        foreach (['incluso_na_cota', 'incluso_no_plano', 'sensivel'] as $flag) {
            if (($f[$flag] ?? false) === true) {
                $linha[$flag] = true;
            }
        }
        // Contador da cota (16/12/2026): o mesmo do card, para a Clara dizer "12 de 75 hoje" ou, com a
        // cota usada, quanto custa a próxima. Só o que a frase precisa.
        if (is_array($f['cota'] ?? null)) {
            $c = $f['cota'];
            $linha['cota'] = ['usado' => $c['usado'], 'limite' => $c['limite'], 'diaria' => $c['diaria'], 'cheia' => $c['cheia'], 'valor' => $c['valor']]
                + ($c['diaria'] ? [] : ['quando' => $c['quando'], 'volta_em' => $c['volta_em']])
                + (($c['teto_trial'] ?? false) ? ['teto_trial' => true] : [])
                + ($c['por_bloco'] ? ['tribunais_por_consulta' => $c['tamanho_bloco']] : [])
                + ($c['cheia'] && $c['peso'] === 1 && $c['eixo'] === 'consultas' ? []
                    : ['eixo' => $c['eixo'], 'peso' => $c['peso'], 'restante' => $c['restante']]);
        } elseif (isset($f['cota_cartorio'])) {
            $linha['cota_cartorio'] = $f['cota_cartorio'];
        }
        // Preço de tabela só quando o plano de fato baixou o preço: é o que a tela risca ao lado
        // do valor desta conta. Repasse de cartório nunca desconta aqui, e sem diferença a chave
        // não vai (cada chave custa token).
        $cheio = (float) ($f['preco_cheio'] ?? 0);
        if (is_float($linha['preco']) && ! ($f['preco_a_partir_de'] ?? false) && $cheio > $linha['preco'] + 0.004) {
            $linha['preco_cheio'] = $cheio;
        }
        // Repasse de cartório: o número da vitrine é o PISO (emolumento mais barato do país), e
        // mostrado seco parecia o custo da chamada — R$ 10,52 na lista e R$ 125,29 no Rio. Com a UF
        // e emolumento por estado, sai o preço daquela UF; sem isso, a tela escreve "a partir de".
        if (is_float($linha['preco']) && ($f['preco_a_partir_de'] ?? false) === true) {
            if ($uf !== '' && in_array($linha['chave'], self::PRECO_FECHA_COM_UF, true)) {
                $linha['preco'] = app(CatalogoFontesAvulsas::class)->precoDe($linha['chave'], ['uf' => $uf], $donoId);
                $linha['preco_uf'] = $uf;
            } else {
                $linha['a_partir_de'] = true;
            }
        }

        return $linha;
    }

    /** Detalhe de uma fonte: o que exige do alvo, quando entrega e o que limita a cobertura. */
    private function detalharFonte(array $f, string $uf = '', ?int $donoId = null): array
    {
        $linha = $this->resumirFonte($f, $uf, $donoId);
        $linha['estado_label'] = (string) ($f['estado_label'] ?? '');
        $descricao = trim((string) ($f['descricao'] ?? ''));
        if ($descricao !== '') {
            $linha['descricao'] = Str::limit($descricao, 240);
        }
        foreach (['motivo_manutencao', 'esfera_label', 'orgao_nome',
            'documentos_aceitos_label'] as $campo) {
            $valor = trim((string) ($f[$campo] ?? ''));
            if ($valor !== '') {
                $linha[$campo] = $valor;
            }
        }
        if (($f['municipio_obrigatorio'] ?? false) === true) {
            $linha['municipio_obrigatorio'] = true;
        }
        // Requisito é o que decide se a consulta PODE sair: sem ele a fonte fica indisponível para
        // aquele alvo, e o lugar de descobrir isso é aqui, antes de qualquer cobrança.
        // `escopo_territorial` entra aqui porque e LISTA de campos (`EscopoConsulta::campos`),
        // nao rotulo: tratado como string virava "Array to string conversion".
        foreach (['requisitos_pf', 'requisitos_alvo', 'requisitos_pf_alternativos', 'cobertura_uf',
            'escopo_territorial', 'uf_escopo'] as $campo) {
            $valor = (array) ($f[$campo] ?? []);
            if ($valor !== []) {
                $linha[$campo] = $valor;
            }
        }
        // `especificidades` já carrega prazo de entrega, exigência de certificado, aviso de LGPD e
        // limite de cobertura. Ao modelo vai só rótulo + texto: `nivel` e `peso` governam cor e
        // ordem na vitrine e não dizem nada a quem está escrevendo a resposta.
        $espec = [];
        foreach ((array) ($f['especificidades'] ?? []) as $e) {
            $texto = trim((string) ($e['texto'] ?? ''));
            if ($texto !== '') {
                $espec[] = ['rotulo' => (string) ($e['rotulo'] ?? ''), 'texto' => Str::limit($texto, 200)];
            }
        }
        if ($espec !== []) {
            $linha['especificidades'] = array_slice($espec, 0, self::ESPECIFICIDADES_POR_FONTE);
        }

        return $linha;
    }

    /**
     * Achar o alvo NO ACERVO desta conta — cliente ou participante — por nome ou documento, para
     * ele virar alvo de consulta. Leitura local, R$ 0.
     *
     * Só LÊ: cadastro novo nasce no clique de confirmação da cesta (`CestaConsulta`), nunca aqui. O documento é comparado também por
     * dígitos porque o acervo tem gravação com e sem máscara.
     */
    private function alvos(array $args, int $donoId): array
    {
        $in = Validator::make($args, ['busca' => 'required|string|min:3|max:100'])->validate();
        $digitos = (string) preg_replace('/\D+/', '', $in['busca']);
        $doc = strlen($digitos) >= 3 ? '%'.$digitos.'%' : null;
        // 🔴 Nome casa POR PALAVRA, não pela frase inteira (19/11/2026): "Felipe Daige" não achava
        // "FELIPE DEVECCHI DAIGE" porque o nome do meio quebrava a substring, e a Clara pedia o CPF
        // de quem já estava no acervo. Cada palavra precisa aparecer em algum campo de nome, sem
        // acento e sem caixa. Literal: %, _ e barra não ampliam a busca.
        $palavras = array_values(array_filter(preg_split('/\s+/u', trim($in['busca'])) ?: [],
            fn ($p) => mb_strlen($p) >= 2));
        // Busca só de letras soltas ("a b c"): sem palavra nem dígito o filtro sairia vazio e
        // devolveria o acervo inteiro. Vira a frase literal.
        if ($palavras === [] && $doc === null) {
            $palavras = [trim($in['busca'])];
        }
        $porNome = function ($q, array $colunas) use ($palavras) {
            $q->where(function ($todas) use ($palavras, $colunas) {
                foreach ($palavras as $p) {
                    $padrao = '%'.addcslashes(mb_strtolower($p), '%_\\').'%';
                    $todas->where(function ($alguma) use ($colunas, $padrao) {
                        foreach ($colunas as $c) {
                            $alguma->orWhereRaw("unaccent(lower(coalesce({$c}, ''))) like unaccent(?)", [$padrao]);
                        }
                    });
                }
            });
        };

        $clientes = Cliente::where('user_id', $donoId)
            ->where(function ($q) use ($porNome, $palavras, $doc) {
                if ($palavras !== []) {
                    $porNome($q, ['nome', 'razao_social', 'nome_fantasia', 'documento']);
                }
                if ($doc !== null) {
                    $q->orWhere('documento', 'ilike', $doc);
                }
            })
            ->latest('id')->limit(10)->get(['id', 'nome', 'razao_social', 'documento', 'tipo_pessoa']);

        $participantes = Participante::where('user_id', $donoId)
            ->where(function ($q) use ($porNome, $palavras, $doc) {
                if ($palavras !== []) {
                    $porNome($q, ['razao_social', 'nome_fantasia', 'documento']);
                }
                if ($doc !== null) {
                    $q->orWhere('documento', 'ilike', $doc);
                }
            })
            ->latest('id')->limit(10)
            ->get(['id', 'razao_social', 'nome_fantasia', 'documento', 'tipo_documento', 'uf', 'municipio']);

        $alvos = [];
        foreach ($clientes as $c) {
            $alvos[] = ['tipo' => 'cliente', 'id' => $c->id,
                'nome' => (string) ($c->nome ?: $c->razao_social),
                'documento' => (string) $c->documento,
                'tipo_pessoa' => $this->tipoPessoaDe((string) $c->tipo_pessoa, (string) $c->documento)];
        }
        foreach ($participantes as $p) {
            $alvos[] = ['tipo' => 'participante', 'id' => $p->id,
                'nome' => (string) ($p->razao_social ?: $p->nome_fantasia),
                'documento' => (string) $p->documento,
                'tipo_pessoa' => $this->tipoPessoaDe((string) $p->tipo_documento, (string) $p->documento),
                'uf' => $p->uf, 'municipio' => $p->municipio];
        }

        return ['tipo' => 'alvos', 'limite_por_tipo' => 10, 'alvos' => $alvos,
            'conclusao' => $alvos === []
                ? 'Nenhum cliente ou participante desta conta casou com a busca.'
                : count($alvos).' alvo(s) no acervo desta conta.',
            'observacao' => 'Cadastro local desta conta. Leitura gratuita.',
            'orientacao' => $alvos === []
                // Conversa 46 (25/11/2026): "BD juiz de fora" numa conta nova. Fora do acervo, nome de empresa
                // não leva a lugar nenhum, então pedir "razão social ou CNPJ" convida a resposta que trava de novo.
                ? 'Ninguém do acervo casou, e fora dele não existe busca de empresa por nome: peça o CNPJ numa frase só, '
                    .'dizendo o que ele destrava para o pedido (a fonte que entrega e se é grátis), nunca "razão social ou CNPJ". '
                    .'Pessoa física sem CPF: o roteiro localizar_pessoa acha o CPF pelo nome. Com o documento, use '
                    .'preparar_consulta com alvo_tipo documento; o cadastro nasce quando a pessoa confirmar o pedido.'
                : (count($alvos) > 1 ? 'Mais de um cadastro casou: peça para a pessoa escolher o alvo no cartão; não escolha por ela. ' : '')
                    .(count($alvos) === 1 ? 'Um cadastro casou e já vem escolhido no cartão: use-o como alvo, sem pedir documento. ' : '')
                    .'Alvo que não está aqui: peça o CPF ou CNPJ e use preparar_consulta com alvo_tipo documento, '
                    .'o cadastro nasce quando a pessoa confirmar o pedido. A tela já lista os alvos achados; não os repita no texto.'];
    }

    /** PF/PJ pelo rótulo gravado; sem rótulo confiável, pelo tamanho do documento (CNPJ é alfanumérico). */
    private function tipoPessoaDe(string $rotulo, string $documento): ?string
    {
        $rotulo = strtoupper(trim($rotulo));
        if (in_array($rotulo, ['PF', 'PJ'], true)) {
            return $rotulo;
        }
        if (str_contains($rotulo, 'CPF')) {
            return 'PF';
        }
        if (str_contains($rotulo, 'CNPJ')) {
            return 'PJ';
        }

        return match (strlen((string) preg_replace('/[^0-9A-Za-z]/', '', $documento))) {
            11 => 'PF',
            14 => 'PJ',
            default => null,
        };
    }

    private function destino(array $args, User $dono, ?string $textoDaPessoa = null): array
    {
        $in = Validator::make($args, ['tela' => 'required|in:'.implode(',', array_keys(self::DESTINOS)),
            'documento' => 'nullable|string|max:40', 'nome' => 'nullable|string|max:200'])->validate();
        [$url, $rotulo] = self::DESTINOS[$in['tela']];
        $gate = self::GATES_DESTINO[$in['tela']] ?? null;
        if ($gate !== null && ! $gate($dono)) {
            return ['indisponivel' => true, 'tela' => $in['tela'],
                'observacao' => 'Esta tela ainda não está liberada para esta conta.',
                'orientacao' => 'Tela fechada para esta conta: é liberação nossa, não erro do usuário. '
                    .'Diga isso em uma linha e não ofereça botão.'];
        }
        $documento = trim((string) ($in['documento'] ?? ''));
        if ($in['tela'] === 'investigacao' && $documento !== '') {
            return $this->investigacaoComCpfParcial($documento, (string) ($in['nome'] ?? ''), $dono, (string) $textoDaPessoa);
        }

        return ['url' => $url, 'rotulo' => $rotulo,
            'observacao' => 'Nenhuma consulta foi contratada pelo chat.',
            'orientacao' => 'Botão de navegação entregue à tela. Não descreva o botão no texto.'];
    }

    /**
     * Investigação aberta já com a máscara e o nome (conversa 29, 23/11/2026). A máscara tem de estar no
     * que a pessoa escreveu, e o nome também: o modelo não inventa nem completa dado de terceiro. Nada vai
     * na URL além de um token opaco (ver `CpfParcial`).
     */
    private function investigacaoComCpfParcial(string $documento, string $nome, User $dono, string $textoDaPessoa): array
    {
        $mascara = CpfParcial::mascaras($documento)[0] ?? null;
        if ($mascara === null || ! in_array($mascara, CpfParcial::mascaras($textoDaPessoa), true)) {
            return ['erro' => 'Esta máscara não aparece no que a pessoa escreveu; nenhum botão foi criado.',
                'orientacao' => 'Use só a máscara que a pessoa escreveu, ou abrir_tela investigacao com documento "".'];
        }
        $nome = CpfParcial::nomeEscrito($nome, $textoDaPessoa);
        $token = CpfParcial::preparar($dono->id, $mascara, $nome);
        try {
            $preco = round(app(CatalogoFontesAvulsas::class)->precoDe('busca_cpf_por_nome', [], $dono->id), 2);
        } catch (\Throwable) {
            $preco = null;
        }

        return ['url' => '/app/investigacao?preparo='.$token, 'rotulo' => 'Abrir investigação com o CPF parcial',
            'observacao' => 'Nada foi consultado nem cobrado.',
            ...($preco !== null ? ['preco_busca_cpf' => $preco] : []),
            'orientacao' => 'Botão entregue à tela, com a máscara '.CpfParcial::formatada($mascara)
                .($nome !== '' ? ' e o nome' : '').' já preenchidos. Em até duas frases, diga que a Investigação filtra os '
                .'homônimos pelos seis dígitos e confirma o CPF sozinha quando sobra um, e que a busca do CPF só roda no '
                .'clique dela, com o preço na tela'.($preco !== null ? ' (R$ '.number_format($preco, 2, ',', '.').' pela tabela desta conta)' : '').'. '
                .($nome === '' ? 'Falta o nome civil completo: peça-o, a tela também o pede. ' : '')
                .'Não pergunte o estado e não descreva o botão.'];
    }

    /** Há CPF ou CNPJ válido no texto? Telefone e máscara não passam pelo dígito verificador. */
    private static function textoTemDocumento(string $texto): bool
    {
        preg_match_all('/[\d.\/-]{11,18}/', $texto, $achados);
        foreach ($achados[0] as $bruto) {
            if (Documento::valido($bruto)) {
                return true;
            }
        }

        return false;
    }

    private function calcular(array $args, Request|ContextoTurno $origem, User $dono): array
    {
        $in = Validator::make($args, ['dados_json' => 'required|string|max:12000'])->validate();
        $dados = json_decode($in['dados_json'], true);
        if (! is_array($dados)) {
            throw ValidationException::withMessages(['dados_json' => 'Envie um objeto JSON de cálculo.']);
        }
        $form = new SalvarCalculoCustoProcessoRequest;
        // O cálculo salvo é da conta (dono), como na tela `CustoProcessoController` (usuário efetivo) e na
        // confirmação, que deriva a chave de `$request->user()`; a chave com o ator nunca casaria para membro.
        $usuario = $dono;
        $form->setUserResolver(fn () => $usuario);
        $rules = $form->rules();
        // Neste piloto nenhum vínculo é inferido nem aceito do modelo.
        unset($rules['cliente_id']);
        $rules['itens'] = 'required|array|min:1|max:25';
        $rules['itens.*.valor_unit_cents'][] = 'max:100000000';
        $dados = Validator::make($dados, $rules)->validate();
        unset($dados['cliente_id']);
        $memoria = app(MotorCustoProcesso::class)->calcular($dados);
        $token = Str::random(48);
        $conversa = $origem instanceof ContextoTurno ? $origem->conversa : app(HistoricoConversa::class)->abrir($usuario);
        Cache::put($this->chaveDe($usuario->id, $conversa, $token), $dados, now()->addMinutes(10));

        return ['tipo' => 'calculo_custo', 'dados' => $dados, 'memoria' => $memoria,
            'confirmacao' => $token, 'expira_em' => now()->addMinutes(10)->toIso8601String(),
            'observacao' => 'Prévia não salva. Confira premissas e linhas; salvar não cobra saldo.'];
    }

    /**
     * Uma única derivação para quem grava a prévia (tela ou job) e quem a confirma: usuário + conversa + nonce
     * da conversa + token. Conversa antiga sem nonce ganha um na primeira prévia.
     */
    private function chaveDe(int $userId, AssistenteConversa $conversa, string $token): string
    {
        if ($conversa->nonce === null || $conversa->nonce === '') {
            $conversa->forceFill(['nonce' => Str::random(32)])->save();
        }

        return 'assistente:confirmacao:'.$userId.':'.hash('sha256', $conversa->id.':'.$conversa->nonce.':'.$token);
    }

    /**
     * Prévia do pedido de liberação da API. Token de confirmação só quando a conta está `pendente`:
     * liberada, já pedida ou de membro não tem o que confirmar — devolve a situação e a frase.
     */
    private function pedirAcessoApi(array $args, Request|ContextoTurno $origem, User $dono): array
    {
        $in = Validator::make($args, ['motivo' => 'nullable|string|max:300'])->validate();
        $motivo = trim((string) ($in['motivo'] ?? ''));
        $situacao = app(PedidoAcessoApi::class)->situacao($dono, $this->atorDe($origem));
        $saida = ['tipo' => 'pedido_acesso_api', 'conta' => $situacao, 'motivo' => $motivo,
            'mensagem' => PedidoAcessoApi::mensagem($situacao['acesso'])];
        if ($situacao['acesso'] !== PedidoAcessoApi::PENDENTE) {
            return [...$saida, 'observacao' => 'Nada foi enviado.',
                'orientacao' => 'Não há pedido a registrar nesta situação: diga a frase de mensagem em uma linha e o próximo passo (token se liberada; aguardar se já pedida).'];
        }
        $token = Str::random(48);
        $conversa = $origem instanceof ContextoTurno ? $origem->conversa : app(HistoricoConversa::class)->abrir($dono);
        Cache::put($this->chaveDe($dono->id, $conversa, $token), ['acao' => 'pedir_acesso_api', 'motivo' => $motivo], now()->addMinutes(10));

        return [...$saida, 'confirmacao' => $token, 'expira_em' => now()->addMinutes(10)->toIso8601String(),
            'observacao' => 'Nada foi enviado. Confirmar registra o pedido e avisa a operação; a liberação é manual e não cobra.',
            'orientacao' => 'O cartão tem o botão de confirmar. Diga em uma linha que o pedido fica registrado ao confirmar e que a liberação é feita pela operação, manualmente.'];
    }

    /** Clique em "Confirmar pedido": consome o token e registra o pedido pela porta única `PedidoAcessoApi`. */
    public function confirmarPedidoApi(Request $request, string $token, ?int $conversaId = null): array
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $dono = $this->donoDe($request);
        $conversa = app(HistoricoConversa::class)->abrirAtiva($request->user(), $conversaId, $dono);
        $chave = $this->chaveDe($dono->id, $conversa, $token);

        return Cache::lock($chave.':lock', 15)->block(2, function () use ($chave, $dono, $request) {
            $dados = Cache::pull($chave);
            abort_unless(is_array($dados) && ($dados['acao'] ?? null) === 'pedir_acesso_api', 409, 'Confirmação expirada ou já utilizada. Peça de novo.');
            $r = app(PedidoAcessoApi::class)->registrar($dono, $this->atorDe($request), 'chat');

            return ['mensagem' => $r['mensagem'], 'acesso' => $r['acesso'], 'url' => '/app/apis'];
        });
    }

    /** Sem `$conversaId`, a conversa aberta do ator; com ele, só se for dele (senão 403). */
    public function confirmar(Request $request, string $token, ?int $conversaId = null): array
    {
        abort_unless(AcessoAssistente::permitido($request), 403);
        $conversa = app(HistoricoConversa::class)->abrirAtiva($request->user(), $conversaId);
        $chave = $this->chaveDe($request->user()->id, $conversa, $token);

        return Cache::lock($chave.':lock', 15)->block(2, function () use ($chave, $request) {
            // Consumir ANTES da escrita: nem replay concorrente nem reenvio após resposta perdida duplica.
            $dados = Cache::pull($chave);
            abort_unless(is_array($dados), 409, 'Confirmação expirada ou já utilizada. Peça uma nova prévia.');
            $calculo = DB::transaction(function () use ($dados, $request) {
                $memoria = app(MotorCustoProcesso::class)->calcular($dados);
                $modelo = new CalculoCustoProcesso(collect($dados)->except('itens')->all());
                $modelo->user_id = $request->user()->id;
                $modelo->total_cents = $memoria['total_cents'];
                $modelo->total_reembolsavel_cents = $memoria['total_reembolsavel_cents'];
                $modelo->save();
                foreach ($dados['itens'] as $ordem => $item) {
                    $linha = new ItemCustoProcesso([
                        ...$item, 'ordem' => $ordem,
                        'quantidade' => $item['quantidade'] ?? 1,
                        'horas' => $item['horas'] ?? 0,
                        'frequencia' => $item['tipo'] === 'hora' ? $item['frequencia'] : null,
                        'mes_inicio' => $item['mes_inicio'] ?? 1,
                        'alocacao_pct' => $item['alocacao_pct'] ?? 100,
                        'reembolsavel' => $item['reembolsavel'] ?? false,
                    ]);
                    $linha->user_id = $modelo->user_id;
                    $modelo->itens()->save($linha);
                }

                return $modelo;
            });

            return ['mensagem' => 'Cálculo salvo. Nenhum saldo foi cobrado.', 'url' => '/app/custo-processo/'.$calculo->id];
        });
    }
}
