<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte que consulta PROCESSOS judiciais e sabe extrair as movimentações de cada um.
 *
 * É a costura entre dois trabalhos independentes: a **expansão de cobertura** (1 classe por
 * tribunal — `docs/produtos/monitoramento-processos/expansao-tribunais.md`) e o **monitoramento de
 * movimentações** (`docs/produtos/monitoramento-processos/README.md`). O monitoramento não conhece
 * tribunal nenhum: pergunta ao `TribunalRouter` qual fonte atende o número CNJ e conversa só
 * por este contrato. Tribunal novo entra registrando a fonte no `AppServiceProvider` — sem uma
 * linha de código do lado do monitoramento.
 *
 * Implementar isto NÃO obriga a fonte a paginar: `FontePaginada` é ortogonal e continua sendo a
 * interface de quem devolve a relação em páginas.
 */
interface FonteProcessual
{
    /**
     * Segmentos `J.TR` do número CNJ que esta fonte atende.
     *
     * Formato CNJ: `NNNNNNN-DD.AAAA.J.TR.OOOO`
     *   J  = segmento (4 = Federal, 5 = Trabalho, 6 = Eleitoral, 8 = Estadual)
     *   TR = tribunal dentro do segmento (26 = SP, 19 = RJ, 13 = MG, 21 = RS…)
     *
     * Ex.: TJSP => `['8.26']` · TRT2 => `['5.02']` · TRF3 => `['4.03']`.
     *
     * @return list<string>
     */
    public function tribunaisAtendidos(): array;

    /**
     * Graus atendidos (1 e/ou 2). Desempata entre fontes do MESMO tribunal — no TJSP, 1º e 2º grau
     * são acervos separados e endpoints distintos.
     *
     * @return list<int>
     */
    public function grausAtendidos(): array;

    /**
     * Endereça UM processo pelo número, SEM cpf/cnpj?
     *
     * Provado no TJSP em 2026-07-31 por smoke pago: `{"processo": "...", "pagina": 1}` devolve
     * `200`, 1 processo, `paginas: 1`, R$ 0,20 — sem documento da parte. É o que viabiliza o
     * monitoramento por número (cobertura exata, sem paginação e portanto sem omissão).
     *
     * Cada tribunal precisa da PRÓPRIA prova por smoke — presumir aqui é vender monitoramento
     * que não consulta.
     */
    public function aceitaNumeroProcesso(): bool;

    /**
     * Endereça a relação de processos pelo CPF/CNPJ da PARTE?
     *
     * É o que viabiliza a economia da varredura: uma consulta por documento devolve até 25
     * processos da mesma parte pelo preço de uma consulta por número, que devolve 1. Por isso a
     * `VarreduraProcessos` agrupa por parte antes de chamar.
     *
     * ⚠️ **Nem todo tribunal indexa por documento.** A consulta unificada da Justiça do Trabalho
     * (`tribunal/trt/processo`) só aceita `grau` + `numero_processo`: mandar o `cnpj` para lá não
     * devolve "nada consta", devolve `607` **cobrado**. Sem esta pergunta, o agrupamento por parte
     * queimaria uma chamada paga por grupo em toda varredura, sem trazer processo nenhum.
     */
    public function aceitaBuscaPorDocumento(): bool;

    /** Grafia do param de número de processo neste endpoint (`processo`, `numero_processo`, …). */
    public function chaveParamProcesso(): string;

    /** Chave do número do processo DENTRO de cada registro da relação. */
    public function chaveNumeroNoRegistro(): string;

    /**
     * Registros CRUS da relação de processos, extraídos do corpo da resposta.
     *
     * Existe para o persistidor não adivinhar onde mora a lista (`processos`, `lista_processos`,
     * `processos_lista`, `lista_processos_encontrados`… cada endpoint nomeia de um jeito) nem
     * depender do resumo normalizado — que filtra as coleções aninhadas de propósito, para não
     * inchar o jsonb da consulta com milhares de petições.
     *
     * @param  array<string,mixed>  $raw  corpo completo da resposta do provedor
     * @return list<array<string,mixed>>
     */
    public function registrosDe(array $raw): array;

    /**
     * Campos do processo, normalizados a partir de UM registro cru.
     *
     * Chaves reconhecidas (todas opcionais): `classe`, `assunto`, `foro`, `vara`, `juiz`,
     * `valor_acao` (float), `distribuicao_em` (ISO), `grau` (int), `polos` (array),
     * `extras` (array — coleções aninhadas que a mesma chamada paga já trouxe).
     *
     * Cada tribunal nomeia os campos do seu jeito; a tradução mora aqui, e não no persistidor.
     *
     * @param  array<string,mixed>  $registro
     * @return array<string,mixed>
     */
    public function dadosProcessoDe(array $registro): array;

    /**
     * Movimentações de UM registro da relação, da mais nova para a mais antiga.
     *
     * `data` sai em ISO (`AAAA-MM-DD`). A origem manda `dd/mm/aaaa` e a conversão é obrigatória
     * via `DataBr::parse` — `Carbon::parse('03/08/2026')` lê 8 de março e vira falso positivo no
     * diff (memory `project-databr-parse-icone-painel`).
     *
     * Registro sem movimentação devolve `[]`, nunca `null`.
     *
     * @param  array<string,mixed>  $registro
     * @return list<array{data: string, texto: string}>
     */
    public function movimentacoesDe(array $registro): array;
}
