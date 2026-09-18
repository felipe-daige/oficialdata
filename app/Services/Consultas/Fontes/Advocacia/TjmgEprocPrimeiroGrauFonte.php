<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMG — 1º grau lido direto do **eproc** público (`eproc-consulta-publica-1g.tjmg.jus.br/eproc`).
 *
 * ## Por que o eproc, e não o PJe nem o sistema clássico
 *
 * Minas roda três portas, e só esta entrega o produto (medido em 2026-09-14):
 *
 * | porta | por CPF/CNPJ | teto |
 * |---|---|---|
 * | PJe | sim | 30 processos, os mais ANTIGOS, sem aviso — retirado do projeto em 2026-09-14 |
 * | **eproc** | **sim, e por OAB** | 1.000, declarado pelo portal, majoritariamente recentes |
 * | `www4` clássico | **não** — só comarca + número | — |
 *
 * ## O que ela entrega, medido do IP de produção, sem proxy
 *
 * CNPJ `06981180000116` (CEMIG Distribuição): **1.000 processos** — o teto, que o portal ESCREVE
 * (*"Serão listados apenas os 1000 primeiros registros"*) —, 824 deles distribuídos em 2023-2025.
 * Ficha do `1000088-72.2024.8.13.0024`: **64 eventos, do 1 ao 64**, vara, juiz, assunto com código
 * CNJ, partes com OAB, 7 documentos públicos e o PRAZO escrito no evento
 * (*"Prazo: 10 dias … Data inicial da contagem do prazo: 09/09/2026 … Data final: 22/09/2026"*).
 *
 * 🔴 A linha do prazo é a que mais importa: `lacunas-cobertura.md` §1 registra que a detecção de
 * prazo só funcionava no e-SAJ. Aqui a origem declara início e fim.
 */
class TjmgEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjmg_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjmg';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    /** Segmento `J.TR` do CNJ: `8` = Justiça Estadual, `13` = Minas Gerais. */
    public function tribunaisAtendidos(): array
    {
        return ['8.13'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
