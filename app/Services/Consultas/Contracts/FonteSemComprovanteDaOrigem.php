<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte cuja ORIGEM não emite documento nenhum — nem certidão, nem `site_receipt`, nem protocolo.
 *
 * É o caso das origens públicas raspadas por HTTP direto (CETESB, SIAM/MG): o portal responde uma
 * TELA e nada mais. Sem isto o cliente paga a consulta, recebe 54 linhas na tela e fica sem nada
 * para arquivar, anexar a um parecer ou mostrar a quem contratou a diligência — enquanto uma fonte
 * que respondeu "nada consta" sai com PDF, pela evidência sintética. O sinal ficava invertido: quanto
 * mais a consulta entregava, menos papel sobrava (relato do lote 372).
 *
 * Quem implementa isto ganha comprovante NOSSO nos dois desfechos, gerado a partir do bloco já
 * normalizado. Não é certidão e o próprio documento diz isso — é evidência reproduzível de que a
 * consulta aconteceu, com o que a origem devolveu na data.
 *
 * 🔴 É contrato, não lista: a alternativa era mais um array de chaves no job, que envelheceria calado
 * na próxima origem gratuita (a mesma razão de `FonteDocumentoEntrega` e `FonteNaoIdempotente`).
 */
interface FonteSemComprovanteDaOrigem
{
    /**
     * Colunas da tabela impressa no comprovante: chave do registro => rótulo.
     *
     * Mora na Fonte porque é ela quem decide o shape de `registros[]`. Chave que não aparecer em
     * nenhum registro simplesmente não vira coluna — a tabela sai do tamanho do que a origem
     * respondeu, não do tamanho do mapa.
     *
     * @return array<string, string>
     */
    public function colunasComprovante(): array;
}
