<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Publico\CatalogoApiService;
use App\Support\Marca;
use Illuminate\Http\Request;

/**
 * Catálogo público de integração (`/apis`) — o que existe, de que órgão vem, o que se manda, o que
 * volta e o que cada código de retorno significa.
 *
 * Como a consulta pública de CNPJ e ao contrário das páginas de venda, **não redireciona quem está
 * logado para o dashboard**: é material de referência técnica. Quem já é cliente é justamente quem
 * mais vai reler esta página enquanto escreve a integração.
 *
 * A disponibilidade de integração deriva de EspecificacaoApi::integravel(). O catálogo
 * também apresenta fontes ainda disponíveis somente pela interface; o portal documenta as APIs.
 */
class CatalogoApiController extends Controller
{
    private const THEME = 'theme-default';

    public function __construct(
        private readonly CatalogoApiService $servico,
        // 🔴 Fonte da verdade sobre o que RESPONDE hoje. O `api_estado` do catálogo público diz se a
        // fonte está pronta para virar API; `integravel()` diz se a rota existe. Só o segundo pode
        // sustentar uma frase sobre disponibilidade — foi confundir os dois que deixou esta página
        // anunciando "a API está em construção" enquanto três endpoints já cobravam.
        private readonly CatalogoApisProprias $apisProprias,
    ) {}

    /** Slugs com endpoint ABERTO, indexados pela chave de fonte do motor. @return array<string, string> */
    private function endpointsAbertos(): array
    {
        $abertos = [];
        $publicas = $this->apisProprias->publicas();

        // 🔴 A spec CANÔNICA da chave (ver `CatalogoApisProprias::canonicas()`): a `cnd_estadual`
        // tem dezessete endpoints por UF desde 10/11/2026, e esta página precisa mandar o visitante
        // à unificada — a que aceita qualquer UF por parâmetro —, não à última UF do laço.
        foreach ($this->apisProprias->canonicas() as $chave => $spec) {
            if ($spec->integravel() && isset($publicas[$spec->slug()])) {
                $abertos[$chave] = $spec->slug();
            }
        }

        return $abertos;
    }

    /** Índice: todas as fontes, agrupadas, com busca e filtro por esfera no cliente. */
    public function index(Request $request)
    {
        $tipoPessoa = $this->tipoPessoa($request);

        return $this->pagina('paginas.apis', [
            'title' => 'Catálogo de APIs de consulta — órgãos, parâmetros e códigos | '.Marca::nome(),
            'description' => 'Todas as consultas do OficialData no formato de integração: órgão de origem, '
                .'parâmetros de entrada, comportamento, preço e códigos de retorno de cada fonte.',
            'canonical' => Marca::url('/apis'),
            'og_image' => Marca::url('/images/og/oficialdata-api-20261018-hq.png'),
            'og_image_alt' => 'OficialData API — Dados oficiais. Na sua aplicação.',
        ], [
            'grupos' => $this->servico->grupos($tipoPessoa),
            'resumo' => $this->servico->resumo($tipoPessoa),
            'codigos' => $this->servico->codigos(),
            'codigosPermanentes' => $this->servico->codigosPermanentes(),
            'tipoPessoa' => $tipoPessoa,
            'apisAbertas' => count($this->endpointsAbertos()),
            'urlDocs' => \App\Support\Marca::urlApi('/docs'),
        ]);
    }

    /** Página de uma fonte. Chave desconhecida ou não publicada é 404 — não existe "quase existe". */
    public function show(Request $request, string $chave)
    {
        $fonte = $this->servico->fonte($chave);
        if ($fonte === null) {
            abort(404);
        }

        $slugPublico = $fonte['slug_publico'] ?? $fonte['chave'];
        if ($chave !== $slugPublico) {
            return redirect()->to(Marca::url('/apis/'.$slugPublico), 301);
        }

        return $this->pagina('paginas.api-fonte', [
            'title' => $fonte['nome'].' — API de consulta | '.Marca::nome(),
            'description' => (string) ($fonte['descricao']
                ?? 'Parâmetros, comportamento, preço e códigos de retorno da consulta '.$fonte['nome'].'.'),
            'canonical' => Marca::url('/apis/'.$chave),
            'og_image' => Marca::url('/images/og/oficialdata-api-20261018-hq.png'),
            'og_image_alt' => 'OficialData API — Dados oficiais. Na sua aplicação.',
        ], [
            'fonte' => $fonte,
            'codigos' => $this->servico->codigos(),
            'codigosPermanentes' => $this->servico->codigosPermanentes(),
            // Slug da API desta fonte, quando ela JÁ responde. Null = porta fechada, e a página
            // continua dizendo "em construção" — para esta fonte isso segue verdade.
            'slugApiAberta' => $this->endpointsAbertos()[(string) ($fonte['chave'] ?? '')] ?? null,
            'urlDocs' => \App\Support\Marca::urlApi('/docs'),
        ]);
    }

    /**
     * `?pessoa=pf|pj` filtra o catálogo. Valor inválido vira null (catálogo inteiro) em vez de
     * lista vazia — query mal digitada não pode dar a impressão de que não há fonte nenhuma.
     */
    private function tipoPessoa(Request $request): ?string
    {
        $valor = strtoupper((string) $request->query('pessoa', ''));

        return in_array($valor, ['PF', 'PJ'], true) ? $valor : null;
    }

    /**
     * Renderiza inteiro ou só o miolo. 🔴 No AJAX o `spa.js` troca só o conteúdo — devolver o
     * layout completo duplicaria header e rodapé na página.
     */
    private function pagina(string $view, array $seo, array $dados = [], int $status = 200)
    {
        if (request()->ajax()) {
            // `$seo` vai junto porque no swap parcial não existe `<head>` novo: sem isso o título
            // da aba e o canonical continuam os da página anterior depois de um Voltar.
            return response()->view("landing_page.$view", array_merge($dados, ['seo' => $seo]), $status);
        }

        return response()->view('landing_page.layouts.public', array_merge([
            'initialView' => $view,
            'themeClass' => self::THEME,
            'seo' => $seo,
        ], $dados), $status);
    }
}
