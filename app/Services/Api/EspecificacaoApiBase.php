<?php

namespace App\Services\Api;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\EscopoConsulta;

/**
 * Base das especificações de API — só o que é IGUAL em todas.
 *
 * Existe porque a `EspecificacaoPesquisaPreviaBens` foi escrita sozinha e repetiu, à mão, seis
 * métodos que não têm decisão nenhuma dentro (`versao`, `metodo`, `caminho`, `orgao`, `precos`,
 * `limites`). Com treze specs no catálogo, essa repetição vira treze lugares para o preço divergir
 * da fatura. Aqui a spec concreta declara só o que é DELA: o texto do contrato e a jurisdição.
 *
 * 🔴 **`integravel()` é `false` por padrão, e é assim de propósito.** Card publicado ≠ endpoint no
 * ar: as rotas são genéricas (`/v1/consultas/{slug}`), então o catálogo É o roteador — registrar
 * uma spec, antes desta classe existir, ligava a cobrança junto. Quem tem endpoint sobrescreve.
 *
 * 🔴 **`limites()` devolve tudo `null` por padrão.** Null é "NÃO MEDIDO", e a página escreve isso.
 * Latência estimada é SLA que ninguém verificou — herdar zero seria pior que herdar null.
 */
abstract class EspecificacaoApiBase implements EspecificacaoApi
{
    public function __construct(protected readonly CatalogoFontesAvulsas $fontes) {}

    /**
     * UFs em que esta consulta é vendável — as chaves do mapa de `precos()`.
     *
     * `['BR']` para fonte sem recorte territorial. Não é enfeite: a vitrine e o card leem daqui
     * para dizer "onde atende", e uma lista chutada é a Fase 7 do playbook de novo (3.567 cartórios
     * anunciados, 212 impesquisáveis).
     *
     * @return list<string>
     */
    abstract protected function jurisdicao(): array;

    public function versao(): string
    {
        return 'v1';
    }

    public function estado(): string
    {
        return self::EM_CONSTRUCAO;
    }

    public function integravel(): bool
    {
        return false;
    }

    /**
     * API em teste interno (2026-10-16): a rota existe, mas só conta de admin chama. Para todo o
     * resto ela é "em breve" — `integravel()` fica `false`, então tela, catálogo, documentação,
     * OpenAPI e preço a tratam como fechada sem saber desta flag. Fora da interface de propósito
     * (playbook §5.5). Ver `CatalogoApisProprias::abertaPara()`.
     */
    public function somenteAdmin(): bool
    {
        return false;
    }

    /**
     * Campos do alvo que a SPEC decide, e que o payload não pode mudar.
     *
     * 🔴 **Vazio por padrão, e quem usa isto é endpoint de recorte fixo** — hoje a família por UF da
     * CND estadual ({@see EspecificacaoCndEstadualPorUfBase}), onde `/v1/consultas/cnd-estadual-sp`
     * tem de executar SP mesmo que o corpo mande `uf=MG`. Lido por
     * {@see \App\Support\Api\CamposDeAlvo::daRequisicao()} DEPOIS dos campos do payload, pela mesma
     * razão que `canal` e `user_id` entram depois no `montarAlvo()`: campo que decide o que se
     * executa (e por consequência quanto custa) não vem do corpo da requisição.
     *
     * ⚠️ A spec que fixa um campo **não o publica** em `parametros()`. Publicar prometeria uma
     * escolha que o servidor desfaz em silêncio.
     *
     * @return array<string, string>
     */
    public function alvoFixo(): array
    {
        return [];
    }

    /**
     * Esta spec REPRESENTA a sua `chaveFonte()` quando várias dividem a mesma?
     *
     * 🔴 Existe desde 10/11/2026, quando a CND estadual passou a ter dezessete endpoints por UF
     * sobre a MESMA chave `cnd_estadual`. Sete lugares vão de chave de fonte para UMA spec — peça
     * comercial, PDF do catálogo, vitrine pública, portal de chamadas, consumo, webhook e
     * acompanhamento de protocolo — e todos eram `$mapa[$chave] = $slug` dentro de um laço: com
     * dezessete specs na mesma chave, vencia a última, e o material comercial passaria a mandar o
     * cliente para a UF que por acaso ficasse no fim da lista.
     *
     * `true` por padrão porque o caso comum é uma spec por chave. Quem divide a chave com irmãs
     * devolve `false`, e a spec que aceita o recorte por parâmetro (a unificada) fica como a
     * canônica. Ver {@see CatalogoApisProprias::canonicaDe()}.
     */
    public function canonicaDaFonte(): bool
    {
        return true;
    }

    public function metodo(): string
    {
        return 'POST';
    }

    public function caminho(): string
    {
        return '/v1/consultas/'.$this->slug();
    }

    /**
     * Marca do órgão pelo mapa que as outras três telas já usam (`orgaos.por_fonte`).
     *
     * Fonte sem marca mapeada cai no par declarado pela spec — nunca num monograma inventado aqui.
     *
     * @return array{nome: string, site: string|null, logo: string|null}
     */
    public function orgao(): array
    {
        $chave = (string) $this->chaveFonte();
        $marcaChave = config('orgaos.por_fonte.'.$chave);
        $marca = is_string($marcaChave) ? (array) config('orgaos.marcas.'.$marcaChave, []) : [];

        return [
            'nome' => is_string($marca['nome'] ?? null) ? $marca['nome'] : $this->nomeOrgao(),
            'site' => is_string($marca['site'] ?? null) ? $marca['site'] : $this->siteOrgao(),
            'logo' => is_string($marca['logo'] ?? null) ? $marca['logo'] : null,
        ];
    }

    /**
     * Preço por jurisdição, pelo MESMO caminho que a venda usa.
     *
     * 🔴 `$contexto['user_id']` precisa chegar até aqui: o preço da avulsa desce com o tier do
     * assinante (R$ 1,00 → R$ 0,40) e o repasse do ONR tem margem por tier. Sem `user_id` a página
     * publicaria o valor do tier mais caro para quem paga menos — a doc contradizendo a fatura.
     *
     * @param  array<string, mixed>  $contexto
     * @return array<string, float|null>
     */
    public function precos(array $contexto = []): array
    {
        $chave = (string) $this->chaveFonte();
        // Só API com endpoint aberto publica preço; a em preparação segue "Preço a definir"
        // (2026-10-14). Desde o preço padrão de R$ 0,30 (Felipe, 2026-10-16) o número de tabela
        // do canal É oferta comercial. Pesquisa Prévia implementa sua tabela por UF na própria spec.
        // `previsto` (02/12/2026): o card da API fechada mostra o preço que valeria se abrisse hoje.
        // Só {@see \App\Support\Api\PrecoVitrineApi::previsto()} pede, e ela confere o custo antes.
        if (! $this->integravel() && empty($contexto['previsto'])) {
            return array_fill_keys($this->jurisdicao(), null);
        }

        $userId = (int) ($contexto['user_id'] ?? 0);

        $out = [];
        foreach ($this->jurisdicao() as $uf) {
            $alvo = $uf === 'BR' ? [] : [EscopoConsulta::CAMPO_UF => $uf];

            // 🔴 O CANAL entra aqui (2026-09-02). Esta página vende a API, e desde o preço único
            // de canal (hoje as faixas de `FaixaPrecoApi`) o valor da tela e o da API deixaram de ser o mesmo
            // número: sem esta chave a doc publicaria o preço de quem clica — inclusive R$ 0,00
            // para as fontes que o Corporativo tem inclusas — e a fatura viria diferente.
            $alvo['canal'] = \App\Support\Consultas\MargemOnrResolver::CANAL_API;

            $preco = $this->fontes->precificar([$chave], $userId, $alvo);
            $out[$uf] = isset($preco['total']) ? (float) $preco['total'] : null;
        }

        return $out;
    }

    /**
     * O `data[0]` de uma consulta CONCLUÍDA — o exemplo do `200` do acompanhamento no OpenAPI.
     *
     * Nas APIs de fluxo assíncrono `exemploResposta()` é o envelope `202` do aceite, e embrulhá-lo
     * como `data[0]` de um `200` publicava um envelope dentro do outro (relatório de integração,
     * 2026-10-16). Sem exemplo concluído próprio, a spec não publica exemplo — melhor que um falso.
     *
     * @return array<string, mixed>|null
     */
    public function exemploConcluido(): ?array
    {
        $exemplo = $this->exemploResposta();

        return isset($exemplo['code'], $exemplo['data']) ? null : $exemplo;
    }

    /**
     * O `data[0]` entregue a partir do bloco que o motor gravou — identidade por padrão.
     *
     * Fora da interface de propósito (playbook §5.5): `EspecificacaoPesquisaPreviaBens` não herda
     * esta base, e método novo na interface derrubaria o `/openapi.json`. Spec cujo contrato
     * publicado difere do bloco da tela sobrescreve (CNDT: v1 do DTO).
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    public function projetarResposta(array $dados): array
    {
        return $dados;
    }

    /**
     * Limites da API. **Medidos, nunca estimados** — a invariante 7.
     *
     * A latência sai do que as consultas por API desta fonte realmente levaram, do `POST` aceito ao
     * lote fechar ({@see LatenciaFonteService}). Abaixo de 20 amostras em 30 dias volta `null`, e a
     * página escreve "não medido": um p95 tirado de três execuções é SLA inventado com cara de
     * medição, que é pior do que admitir que ainda não se mediu.
     *
     * A spec concreta sobrescreve `timeout_maximo_s` (que é decisão nossa, não observação) e pode
     * sobrescrever tudo quando tiver número melhor de outro lugar.
     *
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, teto_hora: int|null, timeout_maximo_s: int|null}
     */
    public function limites(): array
    {
        $medido = app(LatenciaFonteService::class)->medir((string) $this->chaveFonte());

        return [
            'latencia_p50_s' => $medido['latencia_p50_s'],
            'latencia_p95_s' => $medido['latencia_p95_s'],
            'teto_hora' => null,
            'timeout_maximo_s' => null,
        ];
    }

    /**
     * A fonte desta API entrega documento DA ORIGEM, que pela API só é arquivado com
     * `documento_oficial` ({@see \App\Support\Api\FaixaPrecoApi::arquivaDocumento})?
     *
     * Pela fonte, nunca por lista de slugs: é o mesmo critério da taxa e do arquivamento, então a
     * doc não tem como prometer PDF onde o servidor não arquiva, nem esconder o parâmetro onde ele
     * decide.
     */
    protected function entregaDocumentoDaOrigem(): bool
    {
        $chave = $this->chaveFonte();

        return $chave !== null
            && app(\App\Services\Consultas\FonteRegistry::class)->get($chave)
                instanceof \App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
    }

    /**
     * Acrescenta `documento_oficial` aos parâmetros quando ele decide o PDF (07/12/2026).
     *
     * 🔴 Sem ele na página o cliente recebe o veredito e nunca o arquivo: um integrador de IPTU fez
     * sete consultas, as sete emitidas, e nenhum PDF, porque só a CND estadual por UF citava o
     * parâmetro. Guardado por `DocumentoOficialTest`, que varre o catálogo.
     *
     * @param  list<array<string, mixed>>  $parametros
     * @return list<array<string, mixed>>
     */
    protected function comDocumentoOficial(array $parametros, string $documento = 'o PDF oficial emitido pela origem'): array
    {
        if (! $this->entregaDocumentoDaOrigem() || in_array('documento_oficial', array_column($parametros, 'nome'), true)) {
            return $parametros;
        }

        $taxa = number_format(\App\Support\Api\FaixaPrecoApi::taxaDoDocumento((string) $this->chaveFonte()), 2, ',', '.');
        $parametros[] = [
            'nome' => 'documento_oficial',
            'tipo' => 'boolean',
            'obrigatorio' => false,
            'descricao' => "Mande `true` para receber {$documento}: arquivamos o arquivo e a resposta traz "
                ."`documento_url`. Soma R$ {$taxa} à consulta. Sem ele você recebe só o veredito lido, "
                .'nenhum arquivo é guardado e, para ter o PDF depois, é preciso consultar de novo.',
            'exemplo' => true,
        ];

        return $parametros;
    }

    /**
     * Acrescenta `documento_url` aos campos de resposta quando a fonte entrega documento da origem.
     *
     * @param  list<array<string, mixed>>  $campos
     * @return list<array<string, mixed>>
     */
    protected function comDocumentoUrl(array $campos): array
    {
        if (! $this->entregaDocumentoDaOrigem() || in_array('documento_url', array_column($campos, 'caminho'), true)) {
            return $campos;
        }

        $campos[] = [
            'caminho' => 'documento_url',
            'tipo' => 'string (URL)',
            'descricao' => 'O PDF oficial, no nosso arquivo: autentica com o mesmo Bearer e não expira. Só vem quando '
                .'a consulta foi feita com `documento_oficial: true` e a origem emitiu o documento.',
            'nulo' => true,
        ];

        return $campos;
    }

    /** Nome do órgão quando `orgaos.por_fonte` não mapeia a fonte. */
    protected function nomeOrgao(): string
    {
        return 'OficialData';
    }

    /** Site oficial quando a marca não traz um. */
    protected function siteOrgao(): ?string
    {
        return null;
    }

    /**
     * Nota padrão das fontes sensíveis (LGPD art. 11).
     *
     * 🔴 **O controle desta nota mudou em 2026-11-09, e o texto mudou com ele.** De 2026-08-28 até
     * ali, o escopo sensível era emissível e o contrato cobrava `finalidade` a cada chamada: o
     * integrador declarava o propósito e ele ia para a trilha junto do token. O campo foi retirado
     * da API inteira por decisão do Felipe, então prometer a trilha aqui seria doc mentindo sobre
     * código. O que sobra, e é o que a nota diz agora, é a liberação POR CONTA
     * ({@see \App\Support\FonteSensivel::liberadaPara}) — controle de QUEM, não de por quê.
     *
     * @return array{titulo: string, nivel: string, paragrafos: list<string>}
     */
    protected function notaSensivel(): array
    {
        return [
            'titulo' => 'Fonte sensível: habilitada conta a conta',
            'nivel' => 'critico',
            'paragrafos' => [
                'Esta consulta devolve dado pessoal de terceiro (LGPD art. 11). O escopo no token não '
                    .'basta: a fonte é habilitada conta a conta pela nossa operação, e a chamada de uma '
                    .'conta sem habilitação morre em `403`, antes de qualquer efeito e sem cobrança.',
                'Você é o controlador do tratamento que faz com o resultado. A base legal da consulta é '
                    .'do sistema; o uso que você dá ao dado, e a finalidade dele, são seus e você responde '
                    .'por eles, inclusive perante o titular.',
                'Guarde do seu lado o motivo de cada diligência. Nós registramos a chamada e o token que '
                    .'a pediu; o propósito não é mais declarado na requisição, então ele existe apenas nos '
                    .'seus registros.',
            ],
        ];
    }
}
