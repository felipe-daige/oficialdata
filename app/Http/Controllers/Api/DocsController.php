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
            'specs' => $this->catalogo->todas(),
            'seo' => [
                'title' => 'Documentação da API — '.Marca::nome(),
                'description' => 'Autenticação por Bearer, orçamento antes da cobrança, envelope de resposta '
                    .'e endpoints das consultas em fontes oficiais do '.Marca::nome().'.',
                'canonical' => Marca::urlApi('/docs'),
            ],
        ]);
    }

    /** Doc de UMA fonte. Slug desconhecido é 404 — não existe "quase publicada". */
    public function show(string $slug)
    {
        $spec = $this->catalogo->porSlug($slug);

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
            'avisoTopo' => 'Os preços desta página são de <strong>tabela, sem assinatura</strong> — plano '
                .'reduz o valor por consulta, e fonte de repasse cobra o emolumento da UF do alvo. O número '
                .'que vale é o do <code class="font-mono bg-gray-100 rounded px-1">POST /'
                .e(config('api.versao', 'v1')).'/orcamento/'.e($spec->slug())
                .'</code>, calculado sobre o alvo real e sem cobrar.',
            'seo' => [
                'title' => $spec->nome().' — API de consulta | '.Marca::nome(),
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
        $margemPct = (float) config('api.margem_onr_pct', 10.0);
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
                'title' => 'Cadeia do Registro de Imóveis — '.Marca::nome(),
                'description' => 'Guia de integração das três APIs do registro de imóveis: '
                    .'autenticação, orçamento antes da cobrança, acompanhamento por protocolo, '
                    .'preços por estado e os erros que custam dinheiro.',
                'canonical' => Marca::urlApi('/guia'),
            ],

            'marca' => Marca::nome(),
            'base' => rtrim(Marca::urlApi(), '/'),
            'host' => Marca::dominioApi(),
            'siteHost' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'oficialdata.com.br',

            'margemPct' => rtrim(rtrim(number_format($margemPct, 1, ',', '.'), '0'), ','),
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

            'trial' => (float) config('trial.saldo_reais', 20),
            'trialDias' => (int) config('trial.validade_dias', 30),

            'tetoHora' => $this->catalogo->porSlug('pesquisa-previa-bens')?->limites()['teto_hora'] ?? 50,
            'rateLimit' => (int) config('api.rate_limit.por_minuto', 60),
            'maxTokens' => (int) config('api.tokens.maximo_por_conta', 20),
            'validadeDias' => (int) config('api.tokens.validade_maxima_dias', 365),
            'janelaIdem' => (int) config('api.idempotencia.janela_horas', 24),

            // `HoraBr` e não `now()`: o Laravel roda em UTC, e depois das 21h o documento sairia datado
            // de amanhã.
            'hoje' => HoraBr::agora('d/m/Y'),
        ]);
    }

    /**
     * OpenAPI 3.1 derivado do catálogo, não versionado em disco.
     *
     * `JSON_UNESCAPED_*` porque a doc é em português e um `ç` a cada palavra deixa o arquivo
     * ilegível para quem abre no navegador — que é metade do uso de um OpenAPI.
     */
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
