<?php

namespace App\Actions\Monitoramento;

use App\Models\Processo;

/**
 * Tira processos do acervo a pedido do usuário — no lote do acervo ou na ficha do processo.
 *
 * Não é `delete`, pelos mesmos motivos de `ArquivarProcessosDoAlvo`: `processo_movimentacoes`
 * cascateia de `processos`, e reencontrar o processo depois recriaria a linha VAZIA e cobraria a
 * varredura de novo. O que o usuário vê é o mesmo de apagar: some do acervo, da agenda e do
 * painel, e o monitoramento para de cobrar.
 *
 * A diferença para o arquivamento do cadastro é `excluido_em`: busca passiva (documento, OAB,
 * vigilância) não devolve ao acervo o que o usuário tirou de lá — senão o homônimo voltaria na
 * próxima varredura da parte. Só monitorar pelo número traz de volta
 * (`MonitorarProcessoService::ativar`).
 *
 * Ver `docs/produtos/monitoramento-processos/exclusao-do-cadastro.md`.
 */
class ExcluirProcessos
{
    /**
     * @param  list<int>  $ids
     * @return int quantos processos saíram do acervo
     */
    public function execute(int $userId, array $ids): int
    {
        $processos = Processo::comArquivados()
            ->where('user_id', $userId)
            ->whereIn('id', $ids)
            ->whereNull('excluido_em')
            ->lockForUpdate()
            ->get();

        foreach ($processos as $processo) {
            $processo->forceFill([
                // Quem já dormia pela exclusão do cadastro guarda a primeira data — é a útil.
                'arquivado_em' => $processo->arquivado_em ?? now(),
                'excluido_em' => now(),
                'monitorado' => false,
                'proxima_varredura_em' => null,
            ]);

            // Mesmo carimbo de `MonitorarProcessoService::desativar`: marca até onde a cobertura
            // foi paga, para que monitorar de novo não trave a trilha que já foi lida.
            if ($processo->getOriginal('monitorado')) {
                $processo->forceFill([
                    'monitoramento_pausado_motivo' => 'manual',
                    'monitorado_ate' => now(),
                ]);
            }

            $processo->save();
        }

        return $processos->count();
    }
}
