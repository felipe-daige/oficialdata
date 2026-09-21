<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJDFT — 1º grau lido direto da **consulta pública do PJe 2.x** (`pje-consultapublica.tjdft.jus.br`).
 *
 * ## Por que esta porta, e por que ela é a mais barata do vertical
 *
 * Medido em 2026-09-19, do egresso de produção: a API responde a `curl` puro. **Sem navegador, sem
 * captcha e sem proxy** — R$ 0,00 por consulta, como o e-SAJ e ao contrário do eproc, que paga um
 * token de captcha por chamada.
 *
 * ```
 * GET /v1/processos?page=0&size=2000&documento=00000000000191
 * ```
 *
 * ## O que ela entrega, medido em 2026-09-19
 *
 * | alvo | resultado |
 * |---|---|
 * | Brasil Salomão `44230464000160` | **2** processos, 0,1 s — total exato, sem corte |
 * | CEMIG `06981180000116` | **12** processos, 0,1 s |
 * | Banco do Brasil `00000000000191` | **7.180** processos, 3,0 s, de **1991 a 2026** (2.816 deles de 2026) |
 *
 * 🔴 **O teto é 2.000 POR BUSCA, e o corte é sempre no RECENTE** — a origem ordena do mais antigo
 * para o mais novo e **não aceita inversão** (`sort`, `orderBy`, `ordenacao`, `direction`: todos
 * ignorados em silêncio). Sem tratamento, o Banco do Brasil sairia com 1991–2019 e nenhum processo
 * recém-distribuído, que é justamente o que o advogado compra.
 *
 * O `PjeConsultaPublicaProvider` resolve isso estreitando a janela de autuação até ela caber no
 * teto — e a diferença é o produto inteiro: **30 processos de 1991–2003 viraram 7.180 de 1991–2026**.
 *
 * ⚠️ Quando nem a janela mais estreita cabe, a relação declara `acervo_excede` e a frase do card
 * diz que há recente que a origem não entrega. Nunca "nada consta", nunca contagem inventada.
 *
 * ⚠️ **1º grau só, e é decisão, não esquecimento.** Não existe host `pje2g-` no TJDFT e, nas 90
 * linhas lidas, nenhuma origem `0000` (= tribunal) apareceu — só circunscrições de 1º grau
 * (`0001`, `0003`, `0004`, `0006`, `0007`, `0009`). Prometer 2ª instância sem isso seria vender
 * cobertura que ninguém viu.
 *
 * Ficha completa: `docs/plataforma/rpa/pje-consulta-publica-v2.md`.
 */
class TjdftPjePrimeiroGrauFonte extends PjeConsultaPublicaProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjdft_pje_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjdft';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Distrito Federal';
    }

    /**
     * Segmento `J.TR` do CNJ: `8` = Justiça Estadual, `07` = TJDFT.
     *
     * Confirmado na própria origem, não deduzido: `GET /v1/config/codigo-tribunal` → `"8.07"`.
     */
    public function tribunaisAtendidos(): array
    {
        return ['8.07'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
