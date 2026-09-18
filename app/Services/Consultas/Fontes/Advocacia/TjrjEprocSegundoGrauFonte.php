<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRJ — 2º grau lido direto do **eproc** público (`eproc2g-cp.tjrj.jus.br/eproc`).
 *
 * 🔴 **Nasceu de uma medição ERRADA corrigida no mesmo dia.** Em 2026-09-17 o 2º grau foi declarado
 * inexistente porque `eproc2g.tjrj.jus.br` — o host de LOGIN — devolve `403` à consulta pública em
 * todos os nós. Quem serve a consulta pública é o **`-cp`**, o host que a própria InfoSimples usa
 * (`eproc2g-cp.tjrj.jus.br`). Medir o host errado produziu a mesma frase que uma origem fechada
 * produz, e a lição é a do TJSC e do TRF6: veto de família se confirma no caminho certo.
 *
 * ## O que ela entrega, medido em 2026-09-17
 *
 * CNPJ `60444437000146` (Light): **1.000 processos** — o teto, que o portal declara — e fichas de
 * verdade (`3000533-29.2025.8.19.0000`, Agravo de Instrumento, com relatora). Formulário idêntico
 * ao do 1º grau, mesmo sitekey de Turnstile e mesmo prefixo de cookie.
 *
 * ## A trava é o INVERSO da do 1º grau
 *
 * | | 1º grau (`eproc1g`) | 2º grau (`eproc2g-cp`) |
 * |---|---|---|
 * | do nosso datacenter | `200` no nó que atende (2 de 3 dão `403`) | **`403` do balanceador** (`awselb/2.0`, 520 b) |
 * | pela saída residencial | — | **`200`, formulário completo** |
 *
 * Por isso `via_proxy_residencial` é obrigatório aqui, e {@see self::pronta()} o exige: sem saída
 * residencial esta fonte só saberia dar `retry`, e tribunal "coberto" que nunca responde é pior que
 * tribunal descoberto.
 */
class TjrjEprocSegundoGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjrj_eproc_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjrj';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Rio de Janeiro';
    }

    /** Segmento `J.TR` do CNJ: `8` = Justiça Estadual, `19` = Rio de Janeiro. */
    public function tribunaisAtendidos(): array
    {
        return ['8.19'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
