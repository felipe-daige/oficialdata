<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJDFT — 2º grau pela consulta pública do PJe 2.x (`pje2i-consultapublica-api.tjdft.jus.br`).
 *
 * ## O host que quase não foi achado
 *
 * 🔴 **`pje2i`** — "2ª instância", e não `pje2g`, que é como as outras famílias nomeiam. A varredura
 * de DNS de 2026-09-19 testou `pje2g-consultapublica`, `pje-consultapublica-2g`, `pje2g`, `pjesg` e
 * `consultaunificada`: **nenhum existe**. O nome certo saiu da página `/pje` do próprio tribunal,
 * que lista as portas. Convenção de host não se adivinha — se lê na origem.
 *
 * ## É acervo DIFERENTE, e isso foi medido (Banco do Brasil, 2026-09-19)
 *
 * | | 1º grau | 2º grau |
 * |---|---|---|
 * | classes | Procedimento Comum (2.033), Execução (1.330), Cumprimento (902) | **Apelação Cível (646), Recurso Especial (460), Agravo em REsp (334), Agravo de Instrumento (318)** |
 * | recursos na relação | **0** de 7.180 | a maioria |
 *
 * ⚠️ **A sobreposição de número é normal e não é duplicata:** 320 dos 2.000 do 2º grau também
 * aparecem no 1º, porque no PJe o recurso MANTÉM o número do processo de origem. Por isso a origem
 * `0000` (ação originária do tribunal) quase não aparece, e procurá-la foi o que fez a primeira
 * medição concluir, errado, que não havia 2º grau.
 *
 * Ficha: `docs/plataforma/rpa/pje-consulta-publica-v2.md`.
 */
class TjdftPjeSegundoGrauFonte extends PjeConsultaPublicaProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjdft_pje_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjdft';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Distrito Federal';
    }

    /** Confirmado na própria origem: `GET /v1/config/codigo-tribunal` → `"8.07"`, igual ao 1º grau. */
    public function tribunaisAtendidos(): array
    {
        return ['8.07'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
