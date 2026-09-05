<?php

namespace App\Services\Api\Contracts;

/**
 * Especificação de UMA API nossa, no formato em que ela é documentada e vendida.
 *
 * 🔴 **É a fonte única.** A página do marketplace, a página de documentação e — quando existir — o
 * OpenAPI saem daqui. Doc escrita à mão num Blade diverge do código na semana seguinte; essa foi a
 * razão de descartar anotação PHPDoc na prospecção da API (ver `padrao-de-implementacao.md`).
 *
 * Uma API nova = uma classe nova implementando isto + uma linha no `CatalogoApisProprias`. Nada
 * mais muda: nem view, nem controller, nem rota.
 *
 * Contrato do que precisa estar preenchido para uma fonte ser vendável:
 * `docs/plataforma/rpa/contrato-fonte-comercial.md`.
 */
interface EspecificacaoApi
{
    /** Estado de PUBLICAÇÃO da API. É diferente do estado de venda da fonte na tela. */
    public const EM_CONSTRUCAO = 'em-construcao';

    public const BETA = 'beta';

    public const DISPONIVEL = 'disponivel';

    /** Slug da URL da doc: `pesquisa-previa-bens`. Kebab-case, estável para sempre. */
    public function slug(): string;

    /** Chave da fonte no motor (`FonteRegistry`), quando existe uma. Null para API sem fonte. */
    public function chaveFonte(): ?string;

    public function nome(): string;

    /** Versão DESTE contrato de resposta. Nunca implícita — ver §Versionamento da spec. */
    public function versao(): string;

    /** Uma frase: o que esta API responde. */
    public function resumo(): string;

    /** Parágrafos de abertura da doc. @return list<string> */
    public function descricao(): array;

    /** @return array{nome: string, site: string|null, logo: string|null} */
    public function orgao(): array;

    /** Um dos três estados acima. */
    public function estado(): string;

    /**
     * Existe endpoint atendendo este slug HOJE?
     *
     * 🔴 Eixo diferente de `estado()`, e os dois precisam existir. `estado()` é PUBLICAÇÃO — o que
     * o card promete ao comprador. Isto é ROTEAMENTO: as rotas de consulta são genéricas
     * (`/v1/consultas/{slug}`), então o catálogo é o roteador, e registrar uma spec para publicar
     * um card ligava, junto, um endpoint que COBRA. Card em prospecção devolve `false` e a rota
     * responde 404 — a porta não abre por efeito colateral de uma linha de catálogo.
     */
    public function integravel(): bool;

    /** Verbo e caminho previstos: `POST`, `/v1/consultas/pesquisa-previa-bens`. */
    public function metodo(): string;

    public function caminho(): string;

    /** @return list<array{nome: string, tipo: string, obrigatorio: bool, descricao: string, exemplo?: mixed}> */
    public function parametros(): array;

    /**
     * Campos da resposta, em árvore. `caminho` usa notação de ponto (`cobertura.indisponiveis`)
     * para que a tabela seja plana e ainda assim mostre o aninhamento.
     *
     * @return list<array{caminho: string, tipo: string, descricao: string, nulo?: bool}>
     */
    public function camposResposta(): array;

    /** @return array<string, mixed> */
    public function exemploRequisicao(): array;

    /** @return array<string, mixed> */
    public function exemploResposta(): array;

    /**
     * Seções longas de documentação — o que não cabe numa tabela e é justamente onde mora o
     * conhecimento que evita erro caro.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    public function notas(): array;

    /**
     * Preço por variante do alvo (aqui: por UF).
     *
     * 🔴 `$contexto` carrega QUEM está pagando (`['user_id' => …]`). Desde 2026-08-21 a margem do
     * ONR é por tier de assinatura ({@see \App\Support\Consultas\MargemOnrResolver}), então
     * preço sem contexto cai no tier "demais" — o mais caro. Numa página da ÁREA LOGADA isso é
     * mostrar ao cliente Corporativo um valor acima do que ele paga de fato.
     *
     * @param  array<string, mixed>  $contexto
     * @return array<string, float|null>
     */
    public function precos(array $contexto = []): array;

    /**
     * Limites medidos, não estimados. Null em qualquer campo significa NÃO MEDIDO — e a página
     * mostra "não medido" em vez de inventar um número.
     *
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, teto_hora: int|null, timeout_maximo_s: int|null}
     */
    public function limites(): array;
}
