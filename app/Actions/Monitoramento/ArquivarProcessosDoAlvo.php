<?php

namespace App\Actions\Monitoramento;

use App\Models\Processo;

/**
 * Adormece o acervo processual de um cadastro que está sendo excluído.
 *
 * 🔴 Rodar SEMPRE antes do `delete()`, dentro da mesma transação. As FKs de `processos` são
 * `nullOnDelete`: depois do delete o vínculo já virou NULL e não há mais como saber quais
 * processos eram daquele cadastro.
 *
 * Por que arquivar em vez de apagar (medido em 2026-09-07):
 *  - `processo_movimentacoes` cascateia de `processos` — eram 7.287 movimentações acumuladas
 *    varredura a varredura, cada uma cobrada. `PersistenciaProcessos` recriaria o processo VAZIO
 *    no próximo encontro (`firstOrNew`) e a linha do tempo paga não voltaria.
 *  - O vínculo com a parte é `??=` ("quem achou primeiro" — ver `PersistenciaProcessos::gravarUm`),
 *    não posse: o mesmo CNJ pode interessar a DOIS cadastros do usuário, e apagar pelo dono
 *    nominal levaria junto o processo do outro.
 *
 * O que o usuário vê é o mesmo de apagar — o processo some do acervo. O que ele não perde é o
 * histórico, e a cobrança para junto (`monitorado = false`).
 *
 * Ver `Processo::booted()` (scope global) e `docs/produtos/monitoramento-processos/exclusao-do-cadastro.md`.
 */
class ArquivarProcessosDoAlvo
{
    /**
     * @param  string  $alvoTipo  'cliente' | 'participante'
     * @return int quantos processos adormeceram
     */
    public function execute(string $alvoTipo, int $alvoId): int
    {
        $coluna = $alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id';

        // `comArquivados()` + `whereNull`: o scope global esconderia justamente as linhas que
        // este update procura, e o `whereNull` evita reescrever a data de quem já dormia — a
        // primeira vez que adormeceu é a informação útil.
        return Processo::comArquivados()
            ->where($coluna, $alvoId)
            ->whereNull('arquivado_em')
            ->update([
                'arquivado_em' => now(),
                'monitorado' => false,
                'proxima_varredura_em' => null,
                'updated_at' => now(),
            ]);
    }
}
