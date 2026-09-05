<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJAM — 2º grau, lido direto do e-SAJ público (`consultasaj.tjam.jus.br/cposgcr`), R$ 0,00.
 *
 * 🔴 **O caminho é `cposgcr`, não `cposg5`.** O TJAM é o único dos seis e-SAJ que NÃO tem portal
 * SAJ6 — `/esaj/api/menus` não responde nele, e por isso o truque que revelou os outros quatro
 * não serviu aqui. O caminho saiu de varredura de caminhos conhecidos da família.
 *
 * ⚠️ Apesar do sufixo `cr` (Colégio Recursal, como no TJSP), o que este acervo devolve é
 * **Apelação Cível**. Não presuma pelo nome do caminho: no TJSP o `cposgcr` é mesmo o Colégio
 * Recursal e convive com um `cposg` separado; aqui ele é a porta do 2º grau.
 *
 * ## Medido em 2026-09-02, via proxy BR, sem captcha
 *
 * `DOCPARTE` com o CNPJ do Bradesco: **1.857 processos** — o maior 2º grau dos cinco abertos.
 *
 * 🔴 **E é 232× o 1º grau do mesmo tribunal, que devolve 8.** A desproporção não é do acervo
 * recursal: é o 1º grau daqui que virou remanescente. O censo de permalinks do DJEN (2026-09-02)
 * mostra `projudi.tjam.jus.br` em **124 de 250** publicações — o sistema vivo do Amazonas é o
 * PROJUDI. Nossa cobertura de 1º grau no AM é fina, e isso não é consertável por esta classe.
 */
class TjamEsajSegundoGrauFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjam_esaj_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjam';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Amazonas';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual. */
    public function tribunaisAtendidos(): array
    {
        return ['8.04'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
