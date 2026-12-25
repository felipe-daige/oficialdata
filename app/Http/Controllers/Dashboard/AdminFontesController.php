<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AdminActionLog;
use App\Models\FontePreco;
use App\Models\FonteSaudeEvento;
use App\Models\IntegracaoStatus;
use App\Services\Admin\IntegracaoStatusEditor;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Console ÚNICO da fonte de consulta — comercial e operacional na mesma linha (EnsureAdmin).
 *
 * Antes eram duas telas: `/app/admin/fontes` (preço e publicação, modelo à la carte) e
 * `/app/admin/integracoes` (saúde, breaker, limiares). Mesma entidade, mesmo agrupamento por
 * família, dois lugares — e a pergunta que o operador realmente faz ("esta consulta está vendável
 * agora?") só era respondida cruzando as duas de cabeça. Pior: fonte publicada no catálogo com a
 * origem fora do ar é venda que não entrega, e nada na tela de preços mostrava isso.
 *
 * A tela também expõe os DESENCONTROS entre os dois lados, que antes não apareciam em lugar nenhum:
 *  - fonte no catálogo comercial sem linha em `integracao_statuses` → invisível ao breaker;
 *  - linha de saúde sem entrada no catálogo → monitorada, mas não vendável por aqui.
 *
 * Preço: fonte única em `CatalogoFontesAvulsas::precoDe`. Saúde: `IntegracaoStatusEditor`.
 */
class AdminFontesController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Falhas/transições mostradas por fonte — o bastante para ver o padrão sem virar log. */
    private const EVENTOS_POR_FONTE = 8;

    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private FonteRegistry $registry,
        private IntegracaoStatusEditor $editor,
    ) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.console.fontes';
        $data = $this->dados($request);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public const FILTROS = [
        'no-ar' => 'No ar',
        'instavel' => 'Instáveis',
        'pausada' => 'Pausadas',
        'login' => 'Com login',
        'problema' => 'Com problema',
        'publicada' => 'Publicadas',
        'sem-medicao' => 'Sem medição',
    ];

    public function dados(Request $request): array
    {
        $request->validate(['q' => 'nullable|string|max:120', 'estado' => 'nullable|string', 'fonte' => 'nullable|string|max:120', 'page' => 'nullable|integer|min:1']);

        // Mesmo overlay da tela pública: pausa por env precisa aparecer como indisponível, senão o
        // operador procura defeito numa fonte que ele mesmo desligou no `.env`.
        $statuses = IntegracaoStatus::aplicarPausaPorEnv(
            IntegracaoStatus::atuais()->ordenado()->with('atualizadoPor')->get()
        )->keyBy('chave');

        // Uma query para todas as fontes (não N+1); o agrupamento é em memória.
        $eventos = FonteSaudeEvento::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByDesc('created_at')
            ->limit(800)
            ->get()
            ->groupBy('chave');

        $grupos = $this->grupos($statuses, $eventos);
        $fontes = $grupos->flatMap(fn ($g) => $g['fontes'])->unique('chave')->sortBy('nome')->values();
        $busca = mb_strtolower(trim((string) $request->query('q', '')));
        $filtradas = $fontes->filter(function ($f) use ($request, $busca) {
            return ($busca === '' || str_contains(mb_strtolower($f['nome'].' '.$f['chave'].' '.($f['provider'] ?? '')), $busca))
                && match ($request->query('estado')) {
                    'problema' => $f['tem_problema'],
                    'publicada' => $f['no_catalogo_comercial'] && $f['publicada'],
                    'sem-medicao' => $f['sem_saude'], 'pausada' => $f['pausada'],
                    'login' => $f['requer_autenticacao'],
                    'instavel' => $f['status']?->status === IntegracaoStatus::STATUS_DEGRADADO && ! $f['pausada'],
                    'no-ar' => $f['status']?->status === IntegracaoStatus::STATUS_OPERACIONAL && ! $f['pausada'],
                    default => true,
                };
        })->values();
        $pagina = max(1, $request->integer('page', 1));
        $fontesPagina = new \Illuminate\Pagination\LengthAwarePaginator($filtradas->forPage($pagina, 25)->values(), $filtradas->count(), 25, $pagina, ['path' => $request->url(), 'query' => $request->only(['q', 'estado'])]);

        return array_merge($this->dadosDoForm(), [
            'grupos' => $grupos,
            'comProblema' => $fontes->filter(fn ($fonte) => $fonte['tem_problema']),
            'fontesPagina' => $fontesPagina,
            'fonteSelecionada' => $fontes->firstWhere('chave', $request->query('fonte')),
            'saudeAtiva' => (bool) config('consultas.saude.ativo', true),
            'resumo' => $this->resumo($grupos, $statuses),
        ]);
    }

    /**
     * Painel de edição de UMA fonte, buscado quando a linha abre.
     *
     * O índice só traz o form inline para a fonte com problema (que já nasce aberta): montar form
     * e trilha de ~280 fontes de uma vez fazia a página pesar ~4 MB de HTML. Mesma `linha()` do
     * índice, então o painel buscado e o inline não divergem.
     */
    public function edicao(string $chave)
    {
        $noCatalogo = in_array($chave, $this->chavesCatalogo(), true);
        abort_unless($noCatalogo || IntegracaoStatus::atuais()->where('chave', $chave)->exists(), 404);

        $statuses = IntegracaoStatus::aplicarPausaPorEnv(
            IntegracaoStatus::atuais()->where('chave', $chave)->with('atualizadoPor')->get()
        )->keyBy('chave');

        $eventos = FonteSaudeEvento::query()
            ->where('chave', $chave)
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByDesc('created_at')
            ->limit(self::EVENTOS_POR_FONTE * 4)
            ->get()
            ->groupBy('chave');

        $linha = $this->linha(
            $chave,
            $statuses,
            FontePreco::where('chave', $chave)->get()->keyBy('chave'),
            $eventos,
            (array) config('consultas.fontes_pausadas', []),
            $noCatalogo,
        );

        return response(view('autenticado.admin.partials.fonte-edicao', array_merge($this->dadosDoForm(), ['f' => $linha]))->render())
            ->header('Content-Type', 'text/html');
    }

    /** O que o form de edição precisa além da linha — comum ao índice e ao painel buscado. */
    private function dadosDoForm(): array
    {
        return [
            'statusesValidos' => IntegracaoStatus::statusesValidos(),
            'statusLabels' => IntegracaoStatus::statusLabels(),
            'limiaresGlobais' => $this->limiaresGlobais(),
            'limiaresEditaveis' => IntegracaoStatus::LIMIARES_EDITAVEIS,
            'rotuloLimiar' => AdminIntegracaoController::ROTULO_LIMIAR,
        ];
    }

    /**
     * Salva os DOIS eixos de uma fonte num POST só.
     *
     * Um form por fonte (e não o form em lote de antes) porque agora o mesmo formulário carrega
     * preço, publicação, status, mensagem, pin e limiares: são campos de naturezas diferentes, e
     * salvar tudo de 83 fontes de uma vez transformaria qualquer engano num incidente de catálogo.
     */
    public function salvar(Request $request, string $chave)
    {
        abort_unless(in_array($chave, $this->chavesCatalogo(), true)
            || IntegracaoStatus::atuais()->where('chave', $chave)->exists(), 404);

        $regrasLimiar = [];
        foreach (IntegracaoStatus::LIMIARES_EDITAVEIS as $limiar) {
            $regrasLimiar["limiares.{$limiar}"] = 'nullable|integer|min:0|max:86400';
        }

        $dados = $request->validate(array_merge([
            'acao' => ['nullable', Rule::in(['salvar', 'automatizar'])],
            'preco' => ['nullable', 'numeric', 'min:0', 'max:9999.99'],
            'ativo' => ['nullable'],
            'status' => ['nullable', Rule::in(IntegracaoStatus::statusesValidos())],
            'mensagem' => ['nullable', 'string', 'max:500'],
            // Data vencida é aceita para que um prazo editorial antigo não bloqueie a edição de
            // outros campos. `/app/status` a oculta até o admin revisar ou limpar a estimativa.
            'previsao_disponibilidade_em' => ['nullable', 'date_format:Y-m-d'],
            'fixar_minutos' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'limiares' => ['array'],
        ], $regrasLimiar));

        $integracao = IntegracaoStatus::atuais()->where('chave', $chave)->first();

        // Pausa por env (`CONSULTAS_FONTES_PAUSADAS`) é overlay EM MEMÓRIA: a linha do banco pode
        // estar operacional. Aceitar escrita de saúde aqui converteria a pausa temporária numa
        // decisão MANUAL permanente — e linha fechada à mão nunca é reaberta pelo automático
        // (`aceitaEscritaAutomatica`), então a fonte ficaria morta mesmo depois de sair do `.env`.
        // A tela já renderiza esses campos travados; isto é a defesa do lado do servidor.
        $pausadaPorEnv = in_array($chave, (array) config('consultas.fontes_pausadas', []), true);

        // "Devolver ao automático" é um segundo submit do MESMO form (HTML não aceita form aninhado
        // e a linha já carrega o form de preço). Não mexe no comercial: reabrir no breaker não é
        // decisão de catálogo.
        if (($dados['acao'] ?? 'salvar') === 'automatizar') {
            abort_if($integracao === null, 404);

            if ($pausadaPorEnv) {
                return back()->withErrors(['status' => 'A pausa vem do `.env` (CONSULTAS_FONTES_PAUSADAS) '
                    .'e não se desfaz por aqui, tire a chave de lá e recrie os containers.']);
            }

            $this->editor->automatizar($integracao, (int) Auth::id());

            return $this->redirecionarDepoisDeSalvar($request, $chave)
                ->with('status', "{$integracao->nome} voltou ao controle automático.");
        }

        if (($erro = $this->erroDePreco($chave, $dados['preco'] ?? null)) !== null) {
            return back()->withInput()->withErrors(['preco' => $erro]);
        }

        $this->salvarComercial($chave, $dados, $request);
        $integracao = $this->salvarPrevisao($integracao, $chave, $dados);

        if ($integracao !== null && ! $pausadaPorEnv && ! empty($dados['status'])) {
            $this->editor->definir(
                $integracao,
                (string) $dados['status'],
                $dados['mensagem'] ?? null,
                (int) ($dados['fixar_minutos'] ?? 0),
                (int) Auth::id(),
            );
            $this->editor->limiares($integracao, (array) ($dados['limiares'] ?? []));
        }

        return $this->redirecionarDepoisDeSalvar($request, $chave)
            ->with('status', \App\Support\NomeFonte::de($chave).' atualizada.');
    }

    private function redirecionarDepoisDeSalvar(Request $request, string $chave): \Illuminate\Http\RedirectResponse
    {
        $novaTela = $request->input('_gaveta') === 'editar-fonte';
        $parametros = $this->retornoConsole($request, $chave);

        return $novaTela
            ? redirect()->route('app.admin.fontes', $parametros + ['fonte' => $chave])
            : redirect()->route('app.admin.fontes.index', $parametros);
    }

    private function retornoConsole(Request $request, string $chave): array
    {
        if (! $request->boolean('_console')) {
            return [];
        }

        return ['fonte' => $chave, 'q' => mb_substr((string) $request->input('_retorno_q', ''), 0, 120),
            'estado' => in_array($request->input('_retorno_estado'), array_keys(self::FILTROS), true) ? $request->input('_retorno_estado') : '',
            'page' => max(1, min(100000, $request->integer('_retorno_page', 1)))];
    }

    /**
     * Salva a estimativa sem mudar status, origem do breaker ou liberação comercial.
     *
     * Fonte futura pode existir apenas no catálogo, sem classe nem linha de saúde. Nesse caso o
     * primeiro prazo materializa a linha administrativa mínima; isso não a registra no
     * `FonteRegistry`, não a torna `pronta()` e portanto não permite executar nem cobrar.
     *
     * @param  array<string, mixed>  $dados
     */
    private function salvarPrevisao(?IntegracaoStatus $integracao, string $chave, array $dados): ?IntegracaoStatus
    {
        if (! array_key_exists('previsao_disponibilidade_em', $dados)) {
            return $integracao;
        }

        $previsao = filled($dados['previsao_disponibilidade_em'] ?? null)
            ? (string) $dados['previsao_disponibilidade_em']
            : null;

        if ($integracao === null && $previsao === null) {
            return null;
        }

        if ($integracao === null) {
            $integracao = IntegracaoStatus::create([
                'chave' => $chave,
                'nome' => \App\Support\NomeFonte::de($chave),
                'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
                'familia' => $this->familiaDaChave($chave),
                'ordem' => ((int) IntegracaoStatus::max('ordem')) + 1,
                'status' => IntegracaoStatus::STATUS_OPERACIONAL,
                'origem' => IntegracaoStatus::ORIGEM_AUTO,
            ]);
        }

        $integracao->update(['previsao_disponibilidade_em' => $previsao]);

        return $integracao;
    }

    private function familiaDaChave(string $chave): string
    {
        foreach ((array) config('advocacia.grupos', []) as $familia => $grupo) {
            if (in_array($chave, (array) ($grupo['fontes'] ?? []), true)) {
                return (string) $familia;
            }
        }

        return 'outras';
    }

    /**
     * Preço e publicação. Só materializa linha em `fonte_precos` quando há algo a dizer — assim o
     * "sem override" continua sendo o estado natural, e o default do config segue mandando.
     *
     * @param  array<string, mixed>  $dados
     */
    private function salvarComercial(string $chave, array $dados, Request $request): void
    {
        if (! in_array($chave, $this->chavesCatalogo(), true)) {
            return; // fonte só monitorada (ex.: plataforma): não tem eixo comercial
        }

        $linha = FontePreco::firstWhere('chave', $chave);
        $ativo = $request->boolean('ativo');
        $temPreco = ($dados['preco'] ?? null) !== null && $dados['preco'] !== '';

        if (! $temPreco && $ativo && $linha === null) {
            return; // default puro: nada a persistir
        }

        $antes = $linha !== null
            ? ['preco' => (float) $linha->preco, 'ativo' => (bool) $linha->ativo]
            : null;

        // Preço: custom se informado; senão preserva o override existente; senão o preço efetivo
        // atual (default do config) — para não "zerar" ao só despublicar.
        $preco = $temPreco
            ? round((float) $dados['preco'], 2)
            : ($linha !== null ? (float) $linha->preco : $this->catalogo->precoDe($chave));

        FontePreco::updateOrCreate(['chave' => $chave], ['preco' => $preco, 'ativo' => $ativo]);

        if ($antes === ['preco' => $preco, 'ativo' => $ativo]) {
            return; // nada mudou: não polui a auditoria
        }

        AdminActionLog::create([
            'admin_user_id' => (int) Auth::id(),
            'target_user_id' => null,
            'acao' => 'fonte_precos_editar',
            'motivo' => 'Edição do catálogo de consultas',
            'detalhe' => ['chave' => $chave, 'antes' => $antes, 'depois' => ['preco' => $preco, 'ativo' => $ativo]],
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Mensagem de erro quando o preço informado ficaria ABAIXO do custo do provedor, ou null.
     *
     * Preço < custo é prejuízo por consulta; a R$ 0,00 é pior, porque o gate de saldo some
     * (`hasEnough($user, 0)` é sempre true) e a fonte paga vira ilimitada e gratuita. Fonte de
     * custo zero (cadastro/minhareceita) segue podendo ser R$ 0,00.
     */
    private function erroDePreco(string $chave, mixed $preco): ?string
    {
        if ($preco === null || $preco === '') {
            return null;
        }

        $custo = $this->catalogo->custoDe($chave);
        if ($custo <= 0 || round((float) $preco, 2) >= $custo) {
            return null;
        }

        return 'Preço abaixo do custo do provedor (R$ '.number_format($custo, 2, ',', '.')
            .'). Ajuste o preço ou tire a consulta do catálogo.';
    }

    /** Chaves de fonte do catálogo comercial (todos os grupos de `advocacia.grupos`). */
    private function chavesCatalogo(): array
    {
        $chaves = [];
        foreach ((array) config('advocacia.grupos', []) as $grupo) {
            foreach ((array) ($grupo['fontes'] ?? []) as $chave) {
                $chaves[$chave] = true;
            }
        }

        return array_keys($chaves);
    }

    /**
     * União catálogo × saúde, agrupada por família e com o problema no topo.
     *
     * @param  \Illuminate\Support\Collection<string, IntegracaoStatus>  $statuses
     * @param  \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, FonteSaudeEvento>>  $eventos
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function grupos($statuses, $eventos)
    {
        $overrides = FontePreco::all()->keyBy('chave');
        $pausadas = (array) config('consultas.fontes_pausadas', []);
        $vistos = [];
        $grupos = [];

        foreach ((array) config('advocacia.grupos', []) as $chaveGrupo => $grupo) {
            $fontes = [];
            foreach ((array) ($grupo['fontes'] ?? []) as $chave) {
                $vistos[$chave] = true;
                $fontes[] = $this->linha($chave, $statuses, $overrides, $eventos, $pausadas, true);
            }

            if ($fontes !== []) {
                $grupos[] = $this->fecharGrupo((string) ($grupo['label'] ?? $chaveGrupo), $fontes);
            }
        }

        // O que tem saúde mas não tem catálogo: plataforma (WhatsApp, e-mail, pagamento) e fonte
        // vendida por outro caminho. Some da tela de preços — e some do radar do operador junto.
        $orfas = $statuses->reject(fn ($s, $chave) => isset($vistos[$chave]));
        foreach ($orfas->groupBy('familia') as $familia => $itens) {
            $fontes = $itens->map(
                fn ($s) => $this->linha($s->chave, $statuses, $overrides, $eventos, $pausadas, false)
            )->values()->all();

            $grupos[] = $this->fecharGrupo(
                $familia === 'plataforma' ? 'Plataforma' : (string) config("advocacia.grupos.{$familia}.label", 'Outras'),
                $fontes,
            );
        }

        return collect($grupos)
            ->sortBy(fn ($g) => [$g['problemas'] > 0 ? 0 : 1, $g['titulo']])
            ->values();
    }

    /** @param  list<array<string, mixed>>  $fontes */
    private function fecharGrupo(string $titulo, array $fontes): array
    {
        return [
            'titulo' => $titulo,
            'fontes' => $fontes,
            'total' => count($fontes),
            'problemas' => count(array_filter($fontes, fn ($f) => $f['tem_problema'])),
        ];
    }

    /**
     * Uma fonte com os dois eixos resolvidos.
     *
     * @return array<string, mixed>
     */
    private function linha(
        string $chave,
        $statuses,
        $overrides,
        $eventos,
        array $pausadas,
        bool $noCatalogoComercial,
    ): array {
        $fonte = $this->registry->get($chave);
        $status = $statuses->get($chave);
        $override = $overrides->get($chave);
        $meta = (array) config("advocacia.catalogo_fontes.{$chave}", []);
        $doFonte = $eventos->get($chave) ?? collect();

        $tiposOperacionais = $fonte
            ? array_values(array_unique(array_map('strtoupper', $fonte->aceitaPessoa())))
            : [];
        $tiposPlanejados = array_values(array_unique(array_map(
            'strtoupper',
            (array) ($meta['tipos_pessoa'] ?? $tiposOperacionais),
        )));

        $pausada = in_array($chave, $pausadas, true);
        $pronta = $fonte !== null && $fonte->pronta() && ! $pausada;
        $publicada = $override !== null ? (bool) $override->ativo : true;
        $foraDoAr = $status !== null && $status->status !== IntegracaoStatus::STATUS_OPERACIONAL;
        // Só fonte REGISTRADA fica cega sem linha: card sem classe (ex.: TJMT em manutenção) não
        // roda nem cobra, e o `IntegracaoStatusSeeder` não lhe dá linha de propósito.
        $semSaude = $status === null && $fonte !== null;

        return [
            'chave' => $chave,
            'provider' => $fonte?->provider(),
            // Fonte só conhecida pelo `integracao_statuses` (ainda sem entrada no catálogo) cai
            // no nome gravado lá; sem ele, o helper humaniza — a chave crua não vai à tela.
            'nome' => filled($status->nome ?? null)
                ? (string) config("consultas.fonte_nome.{$chave}", $status->nome)
                : \App\Support\NomeFonte::de($chave),
            'no_catalogo_comercial' => $noCatalogoComercial,
            'preco' => $noCatalogoComercial ? $this->catalogo->precoDe($chave) : null,
            'tem_override' => $override !== null,
            'custo_sigef' => in_array($chave, ['sigef_parcelas', 'sigef_detalhes_parcela'], true)
                && in_array($fonte?->provider(), ['rpa_sigef_parcelas', 'rpa_sigef_detalhes'], true)
                ? [
                    'provedor' => $fonte->provider(),
                    'base_cobranca' => \App\Support\Consultas\CustoFonte::de($chave),
                    'captcha' => config('sigef.custo_captcha'),
                ] : null,
            'publicada' => $publicada,
            'registrada' => $fonte !== null,
            'pronta' => $pronta,
            'pausada' => $pausada,
            'tipos_operacionais_label' => $tiposOperacionais !== []
                ? $this->catalogo->rotuloDocumentosAceitos($tiposOperacionais)
                : null,
            'tipos_planejados_label' => (string) ($meta['documentos_label']
                ?? $this->catalogo->rotuloDocumentosAceitos($tiposPlanejados)),
            'requer_autenticacao' => (bool) ($meta['requer_autenticacao'] ?? false),
            'status' => $status,
            // Sem linha de saúde a fonte é INVISÍVEL ao breaker: nunca sai de venda sozinha quando
            // a origem cai. É o desencontro mais caro dos dois lados, então vira alerta na linha.
            'sem_saude' => $semSaude,
            // "Vendendo às cegas": publicada, mas ninguém está medindo a origem.
            'tem_problema' => $foraDoAr || ($semSaude && $noCatalogoComercial && $publicada),
            'vendendo_fora_do_ar' => $publicada && $noCatalogoComercial && $foraDoAr,
            'falhas' => $doFonte->where('tipo', FonteSaudeEvento::TIPO_FALHA)->take(self::EVENTOS_POR_FONTE)->values(),
            'transicoes' => $doFonte->where('tipo', FonteSaudeEvento::TIPO_TRANSICAO)->take(self::EVENTOS_POR_FONTE)->values(),
        ];
    }

    /** @return array<string, int> */
    private function resumo($grupos, $statuses): array
    {
        $fontes = $grupos->flatMap(fn ($g) => $g['fontes']);

        return [
            'total' => $fontes->count(),
            'no_catalogo' => $fontes->where('no_catalogo_comercial', true)->where('publicada', true)->count(),
            'problemas' => $statuses->where('status', '!=', IntegracaoStatus::STATUS_OPERACIONAL)->count(),
            'vendendo_fora_do_ar' => $fontes->where('vendendo_fora_do_ar', true)->count(),
            'sem_saude' => $fontes->where('sem_saude', true)->where('no_catalogo_comercial', true)->count(),
            'automaticas' => $statuses->where('origem', IntegracaoStatus::ORIGEM_AUTO)->count(),
            'fixadas' => $statuses->filter(fn ($i) => $i->fixado())->count(),
        ];
    }

    /** @return array<string, int> */
    private function limiaresGlobais(): array
    {
        $out = [];
        foreach (IntegracaoStatus::LIMIARES_EDITAVEIS as $chave) {
            $out[$chave] = (int) config("consultas.saude.{$chave}");
        }

        return $out;
    }
}
