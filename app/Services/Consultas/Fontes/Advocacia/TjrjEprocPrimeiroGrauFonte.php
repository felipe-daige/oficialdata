<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRJ — 1º grau lido direto do **eproc** público (`eproc1g.tjrj.jus.br/eproc`).
 *
 * ## Por que esta, e não as duas que já estavam registradas
 *
 * | fonte | origem | estado |
 * |---|---|---|
 * | `tjrj_processos` | InfoSimples, sistema legado | `600` em toda parte que litiga — nunca liberada |
 * | `tjrj_eproc_processos` | InfoSimples, eproc | relação SEM movimentação nenhuma, teto silencioso de 1.000 — fora de venda desde 2026-09-12 |
 * | **esta** | eproc direto | relação + ficha + trilha inteira + prazo declarado |
 *
 * ## O que ela entrega, medido do IP de produção em 2026-09-17, sem proxy
 *
 * CNPJ `60444437000146` (Light): **1.000 processos** — o teto, que o portal ESCREVE (*"Serão
 * listados apenas os 1000 primeiros registros"*) —, 989 deles de 2025. Ficha do
 * `3029472-36.2024.8.19.0038`: 10 eventos na primeira tela, **14 no `eventos=true`, do 1 ao 14**,
 * vara, juiz, classe, assunto, valor, comarca, partes, e o prazo escrito no evento (*"Prazo: 30 dias
 * Status:ABERTO Data inicial da contagem do prazo: 18/08/2026"*). Busca por número: a mesma ficha.
 *
 * ## As três diferenças da instalação (todas na config do portal, não aqui)
 *
 * Turnstile no lugar da imagem, um só nó do balanceador atendendo a consulta pública, e a ficha
 * que só abre numa sessão que passou pelo captcha. Detalhe no cabeçalho do `EprocProvider`.
 *
 * ⚠️ **O 2º grau é a {@see TjrjEprocSegundoGrauFonte}, e sai por outro host.** A primeira medição
 * do dia disse que ele não existia — era `eproc2g.tjrj.jus.br`, o host de LOGIN. A consulta pública
 * mora no `-cp`, e de lá responde, só pela saída residencial.
 */
class TjrjEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjrj_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjrj';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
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
        return [1];
    }
}
