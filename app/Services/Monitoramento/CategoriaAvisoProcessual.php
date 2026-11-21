<?php

namespace App\Services\Monitoramento;

use App\Models\ProcessoMovimentacao;

/** Categoria de interesse, independente do tier de risco. */
class CategoriaAvisoProcessual
{
    public const ROTULOS = [
        'intimacoes_prazos' => 'Intimações e prazos',
        'decisoes_sentencas' => 'Decisões e sentenças',
        'audiencias_pericias' => 'Audiências e perícias',
        'constricoes_pagamentos' => 'Constrições e pagamentos',
        'encerramentos' => 'Encerramentos',
        'demais_novidades' => 'Demais novidades',
    ];

    public function __construct(private ClassificadorMovimentacao $classificador) {}

    public function daMovimentacao(ProcessoMovimentacao $movimentacao): string
    {
        $rotulo = mb_strtolower((string) ($movimentacao->rotulo ?: $this->classificador->rotulo($movimentacao->texto)));

        // Data declarada pela origem prevalece; nunca calcular vencimento a partir dela.
        if ($movimentacao->prazo_inicio_em !== null || $this->comeca($rotulo, [
            'intimac', 'citac', 'decurso de prazo', 'mandado de citac', 'ato ordinatorio - intimac',
        ])) {
            return 'intimacoes_prazos';
        }
        if ($this->comeca($rotulo, ['penhora', 'bloqueio', 'desbloqueio', 'pagamento', 'deposito', 'levantamento', 'alvara', 'expedicao de alvara'])) {
            return 'constricoes_pagamentos';
        }
        if ($this->comeca($rotulo, ['decisao', 'sentenca', 'proferida sentenca', 'julgada', 'julgado', 'indeferido', 'proferidas outras decisoes'])) {
            return 'decisoes_sentencas';
        }
        if ($this->comeca($rotulo, ['audiencia', 'designada audiencia', 'pericia', 'perito'])) {
            return 'audiencias_pericias';
        }
        if ($this->comeca($rotulo, ['extinto', 'arquivado definitivamente', 'baixa definitiva', 'transito em julgado'])) {
            return 'encerramentos';
        }

        return 'demais_novidades';
    }

    private function comeca(string $texto, array $prefixos): bool
    {
        foreach ($prefixos as $prefixo) {
            if (str_starts_with($texto, $prefixo)) {
                return true;
            }
        }

        return false;
    }
}
