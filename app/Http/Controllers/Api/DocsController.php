<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\GeradorOpenApi;
use App\Services\Consultas\FonteRegistry;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\DataBr;
use App\Support\HoraBr;
use App\Support\Marca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Documentação de integração em `api.oficialdata.com.br/docs`, FORA do login.
 *
 * 🔴 A mesma view da área logada (`autenticado.apis.doc`), de propósito. Duplicar 900 linhas de
 * Blade para ter uma versão pública criaria a segunda verdade que a `EspecificacaoApi` existe para
 * matar — e a cópia começaria a divergir no primeiro parâmetro novo. O que muda entre os dois
 * hosts são dois links e o rótulo do preço, e é só isso que esta classe passa.
 *
 * 💰 **Preço aqui é o de TABELA.** `precos()` sem `user_id` cai no tier "demais", o mais caro
 * ({@see \App\Support\Consultas\MargemOnrResolver}) — e numa página pública não existe usuário
 * para consultar. Publicar esse número como "o preço" seria a doc contradizendo a fatura de quem
 * assina, então ele vai rotulado como teto, com o ponteiro para o `POST /v1/orcamento/{slug}`,
 * que é o único número calculado sobre o alvo real.
 *
 * ⚠️ Sem sessão: a casca `api_docs.layout` não chama `csrf_token()`. Ver `RestringeHostApi`.
 */
class DocsController extends Controller
{
    public function __construct(private readonly CatalogoApisProprias $catalogo) {}

    /** Índice: o transporte (auth, ciclo, envelope) e as fontes, separadas por porta aberta ou não. */
    public function index()
    {
        return view('api_docs.layout', [
            'view' => 'api_docs.index',
            'specs' => $this->catalogo->publicas(),
            'seo' => [
                'title' => 'Documentação da API: '.Marca::nome(),
                'description' => 'Autenticação por Bearer, orçamento antes da cobrança, envelope de resposta '
                    .'e endpoints das consultas em fontes oficiais do '.Marca::nome().'.',
                'canonical' => Marca::urlApi('/docs'),
            ],
        ]);
    }

    /** Doc de UMA fonte. Slug desconhecido é 404 — não existe "quase publicada". */
    public function show(string $slug)
    {
        $spec = $this->catalogo->publicas()[$slug] ?? null;

        if ($spec === null) {
            abort(404);
        }

        return view('api_docs.layout', [
            'view' => 'autenticado.apis.doc',
            'spec' => $spec,
            'precos' => $spec->precos(),
            // `cobertura()` não está na interface — é específico de fonte territorial. A view checa.
            'cobertura' => method_exists($spec, 'cobertura') ? $spec->cobertura() : null,
            // Os dois links que a view compartilhada aponta para a área logada e que aqui cairiam
            // no 404 do `RestringeHostApi`.
            'voltarUrl' => Marca::urlApi('/docs'),
            'voltarRotulo' => 'Documentação',
            'suporteUrl' => 'mailto:'.Marca::emailSuporte(),
            'avisoTopo' => 'Confira o preço antes de iniciar a pesquisa. Envie <code class="font-mono bg-gray-100 rounded px-1">POST /'
                .e(config('api.versao', 'v1')).'/orcamento/'.e($spec->slug())
                .'</code> com os dados que deseja pesquisar. O orçamento informa o valor e a disponibilidade, sem cobrar.',
            'seo' => [
                'title' => $spec->nome().', API de consulta | '.Marca::nome(),
                'description' => $spec->resumo(),
                'canonical' => Marca::urlApi('/docs/'.$spec->slug()),
            ],
        ]);
    }

    /**
     * O guia de integração — a página que se manda para um parceiro que ainda não escreveu
     * uma linha.
     *
     * 🔴 **Complementa `index()`/`show()`, não os substitui.** Aquelas são a referência POR
     * ENDPOINT, gerada da `EspecificacaoApi`, e por isso nunca divergem do código. Esta explica a
     * ORDEM de uso — orçar antes de pedir, não parar de acompanhar em `em_emissao`, guardar
     * `documento_url` e não a URL da origem —, que é prosa que spec nenhuma deveria carregar.
     *
     * 🔴 **Nenhum número é digitado na view.** Preço sai de `precoPara()`, o MESMO método que
     * debita; limites de `limites()`; trial, cobertura e política de token de config. Um valor à
     * mão aqui viraria mentira na primeira mudança de emolumento estadual, e seria a doc
     * contradizendo a fatura — que é exatamente o defeito que o endpoint de orçamento existe
     * para impedir.
     *
     * 💰 Diferente de `show()`, o preço aqui é o do CANAL API (`config('api.margem_onr_pct')`),
     * não o de tabela: quem lê esta página vai comprar por API, e é esse o número que a fatura
     * dele vai trazer.
     */
    public function guia(): View
    {
        $registry = app(FonteRegistry::class);

        $alvoDoImovel = [
            'canal' => MargemOnrResolver::CANAL_API,
            'imovel_matricula' => '21916',
            'imovel_cartorio' => 1,
            'imovel_municipio' => 'Taquaritinga',
            'imovel_uf' => 'SP',
        ];

        $previa = $registry->get('pesquisa_previa_bens');

        // UF sem emolumento medido fica FORA: R$ 0,00 na origem significa desconhecido, nunca
        // grátis, e a UF não se oferece (é o caso do MA). Publicar zero convidaria o parceiro a
        // pedir justamente a que não se vende.
        $ufs = [];
        foreach ((array) config('rpa.onr.ufs_com_cobertura', []) as $uf) {
            $preco = $previa?->precoPara(['uf' => (string) $uf, 'canal' => MargemOnrResolver::CANAL_API]);

            if (is_numeric($preco) && $preco > 0) {
                $ufs[(string) $uf] = (float) $preco;
            }
        }
        asort($ufs);

        $porUf = (array) config('rpa.onr.cobertura_por_uf', []);
        $valores = array_values($ufs);

        return view('api_docs.layout', [
            // Pela casca do host, como o índice e a página de cada fonte: as três páginas
            // compartilham cabeçalho, rodapé e a mesma folha de estilo. Enquanto o guia foi
            // documento solto, ele era a única sem caminho de volta para a referência.
            'view' => 'api_docs.guia',
            'seo' => [
                'title' => 'Cadeia do Registro de Imóveis: '.Marca::nome(),
                'description' => 'Guia de integração das três APIs do registro de imóveis: '
                    .'autenticação, orçamento antes da cobrança, acompanhamento por protocolo, '
                    .'preços por estado e os erros que custam dinheiro.',
                'canonical' => Marca::urlApi('/guia'),
            ],

            'marca' => Marca::nome(),
            'base' => rtrim(Marca::urlApi(), '/'),
            'host' => Marca::dominioApi(),
            'siteHost' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'oficialdata.com.br',

            'taxasOnr' => \App\Support\Consultas\PrecoOnr::taxasAvulsasApi(),
            'escadaCartorio' => app(\App\Services\Api\PrecosCartorioApi::class)->escadaCartorio(),
            'urlPrecos' => Marca::urlApi('/precos-por-volume'),
            'ufs' => $ufs,
            // Os extremos pintam de verde e âmbar. Terços da lista ordenada, não faixa fixa em
            // reais: a tabela de emolumento muda por lei estadual, e um corte cravado envelhece.
            'ufBarato' => $valores === [] ? 0.0 : $valores[(int) floor(count($valores) / 3)],
            'ufCaro' => $valores === [] ? 0.0 : $valores[(int) floor(count($valores) * 2 / 3)],

            'precoMatricula' => (float) ($registry->get('registradores_matricula')?->precoPara($alvoDoImovel) ?? 0),
            'precoCertidao' => (float) ($registry->get('registradores_certidao')?->precoPara($alvoDoImovel) ?? 0),

            'cartorios' => (int) array_sum(array_column($porUf, 'cartorios')),
            'ufsVendaveis' => count($ufs),
            'registroMinimo' => DataBr::formatar((string) config('rpa.onr.registro_minimo')) ?? '01/01/1976',

            'trialDias' => (int) config('trial.validade_dias', 7),

            'tetoHora' => $this->catalogo->porSlug('pesquisa-previa-bens')?->limites()['teto_hora'] ?? 50,
            'rateLimit' => (int) config('api.rate_limit.por_minuto', 60),
            'rateLimitConta' => (int) config('api.rate_limit.por_conta_minuto', 120),
            'emVooConta' => (int) config('api.em_voo.por_conta', 5),
            'emVooGlobal' => (int) config('api.em_voo.global', 15),
            'maxTokens' => (int) config('api.tokens.maximo_por_conta', 20),
            'validadeDias' => (int) config('api.tokens.validade_maxima_dias', 365),
            'janelaIdem' => (int) config('api.idempotencia.janela_horas', 24),

            // `HoraBr` e não `now()`: o Laravel roda em UTC, e depois das 21h o documento sairia datado
            // de amanhã.
            'hoje' => HoraBr::agora('d/m/Y'),
        ]);
    }

    /**
     * Preços e desconto por volume (Felipe, 07/12/2026: "deixar bem claro isso na documentação"). A
     * página que se manda para quem pergunta "quanto custa": as duas escadas, a regra de contagem em
     * linguagem de cliente, exemplos calculados e o que fica fora das faixas.
     *
     * 🔴 Nenhum número digitado: escadas de `PrecosCartorioApi`/`FaixaPrecoApi`, divisas de
     * `VolumeMensal`, exemplos de `VolumeMensal::totalNoMes`, preços fixos de config.
     */
    public function precos(): View
    {
        $cartorio = app(\App\Services\Api\PrecosCartorioApi::class)->escadaCartorio();
        $api = [
            'divisas' => \App\Services\Consultas\VolumeMensal::divisas(\App\Support\Consultas\EixoFranquia::VOLUME_API),
            'base_033' => \App\Support\Api\FaixaPrecoApi::escadaDaBase('base_033'),
            'base_066' => \App\Support\Api\FaixaPrecoApi::escadaDaBase('base_066'),
        ];
        $matricula = collect($cartorio['linhas'])->firstWhere('chave', 'registradores_matricula');
        $escadaMatricula = ['padrao' => $matricula['padrao'], 'volume' => $matricula['volume'], 'atacado' => $matricula['atacado']];

        $exemplosCartorio = [];
        foreach ([10, 30, 100] as $n) {
            $exemplosCartorio[$n] = \App\Services\Consultas\VolumeMensal::totalNoMes(\App\Support\Consultas\EixoFranquia::VOLUME_CARTORIO, $escadaMatricula, $n);
        }
        $exemplosApi = [];
        foreach ([500, 2000, 10000] as $n) {
            $exemplosApi[$n] = \App\Services\Consultas\VolumeMensal::totalNoMes(\App\Support\Consultas\EixoFranquia::VOLUME_API, $api['base_033'], $n);
        }

        return view('api_docs.layout', [
            'view' => 'api_docs.precos',
            'seo' => [
                'title' => 'Preços e desconto por volume: '.Marca::nome(),
                'description' => 'Sem mensalidade: cada pedido tem preço fixo, que cai com o volume do mês. '
                    .'Faixas Padrão, Volume e Atacado para o cartório e para as demais APIs.',
                'canonical' => Marca::urlApi('/precos-por-volume'),
            ],
            'cartorio' => $cartorio,
            'api' => $api,
            'exemplosCartorio' => $exemplosCartorio,
            'exemplosApi' => $exemplosApi,
            'leitura' => (float) config('api.leitura_matricula.preco_avulso', 2.90),
            'buscaNacional' => (float) config('api.busca_nacional.preco_avulso', 3.90),
            'protestos' => (float) config('api.precos_por_fonte.protestos', 0.0),
            'versao' => (string) config('api.versao', 'v1'),
            'urlPdf' => Marca::urlApi('/docs/precos.pdf'),
            'urlDocs' => Marca::urlApi('/docs'),
        ]);
    }

    /** Tabela comercial pública, com valores e faixas derivados do catálogo e da configuração. */
    public function precosPdf()
    {
        return \App\Support\PdfReport::render('api_docs.precos-pdf', $this->dadosPrecosPdf())->download('oficialdata-precos-api.pdf');
    }

    /** @return array<string, mixed> os dados da tabela de preços em PDF (também lidos pelo teste) */
    public function dadosPrecosPdf(): array
    {
        $consultas = [];
        foreach ($this->catalogo->publicas() as $spec) {
            $consultas[] = [
                'nome' => $spec->nome(),
                'slug' => $spec->slug(),
                'onr' => in_array($spec->chaveFonte(), ['pesquisa_previa_bens', 'registradores_matricula', 'registradores_certidao'], true),
                'caminho' => $spec->caminho(),
                'disponivel' => $spec->integravel(),
                'sobOrcamento' => in_array($spec->chaveFonte(), ['registradores_matricula', 'registradores_certidao'], true),
                'precos' => $spec->precos(),
            ];
        }

        $documentosOnr = [];
        foreach (['visualizacao' => 'Visualização de Matrícula', 'certidao' => 'Certidão de Inteiro Teor'] as $servico => $nome) {
            $referencias = [];
            foreach (\App\Services\Consultas\Cartorio\EmolumentosOnr::ufs() as $uf => $dados) {
                $valores = array_filter(array_column($dados['municipios'] ?? [], $servico), fn ($valor) => is_numeric($valor) && $valor > 0);
                $minimo = $valores === [] ? null : (float) min($valores);
                $referencias[$uf] = [
                    'minimo' => $minimo,
                    'maximo' => $valores === [] ? null : (float) max($valores),
                    'precos' => [$minimo === null ? null : \App\Support\Consultas\PrecoOnr::detalhar($servico === 'visualizacao' ? 'registradores_matricula' : 'registradores_certidao', $minimo, (float) app(\App\Services\Admin\ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48), ['canal' => 'api'])['total']],
                ];
            }
            ksort($referencias);
            $datas = array_filter(array_column(\App\Services\Consultas\Cartorio\EmolumentosOnr::ufs(), 'medido_em'));
            $documentosOnr[] = [
                'nome' => $nome,
                'referencias' => $referencias,
                'medidoAte' => $datas === [] ? null : DataBr::formatar(max($datas)),
            ];
        }

        return [
            'consultas' => $consultas,
            'hoje' => HoraBr::agora('d/m/Y'),
            'base' => Marca::urlApi(),
            'taxasOnr' => \App\Support\Consultas\PrecoOnr::taxasAvulsasApi(),
            'tarifaApi' => (float) config('api.faixa_propria_avulsa', 0.33),
            'documentosOnr' => $documentosOnr,
            'custoExecucaoOnr' => (float) app(\App\Services\Admin\ComercialParametroService::class)->valor('custo_api_repasse_cartorio', 0.48),
            // Desconto por volume no mês (07/12/2026): as duas escadas.
            'escadaCartorio' => app(\App\Services\Api\PrecosCartorioApi::class)->escadaCartorio(),
            'escadaApi' => [
                'divisas' => \App\Services\Consultas\VolumeMensal::divisas(\App\Support\Consultas\EixoFranquia::VOLUME_API),
                'base_033' => \App\Support\Api\FaixaPrecoApi::escadaDaBase('base_033'),
                'base_066' => \App\Support\Api\FaixaPrecoApi::escadaDaBase('base_066'),
            ],
            'urlPrecos' => Marca::urlApi('/precos-por-volume'),
        ];
    }

    /** OpenAPI 3.1 derivado do catálogo, não versionado em disco. */
    public function openapi(Request $request, GeradorOpenApi $gerador): JsonResponse
    {
        return response()->json(
            $gerador->documento(),
            200,
            ['Content-Type' => 'application/json; charset=utf-8'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        );
    }
}
