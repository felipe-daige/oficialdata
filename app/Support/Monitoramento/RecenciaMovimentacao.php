<?php

namespace App\Support\Monitoramento;

use App\Models\ProcessoMovimentacao;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Há quanto tempo o processo mexeu — as faixas clicáveis do acervo e o "há 4 dias" da linha.
 *
 * A data é a da movimentação que a linha MOSTRA: a mais recente fora do ruído, ou a mais recente
 * de todas quando só há ruído (mesma regra de `ProcessosController::ultimasMovimentacoes`). Faixa
 * e linha usando datas diferentes fariam o processo "de 30 dias" mostrar "há 8 meses".
 *
 * Os cortes são calculados no PHP, no dia de São Paulo, e só então comparados com a coluna
 * `data` (sem fuso): nunca contra `CURRENT_DATE` do banco, que roda em outro fuso.
 */
final class RecenciaMovimentacao
{
    public const FAIXAS = [
        'recente' => 'Mexeram em 30 dias',
        'meses' => '1 a 6 meses',
        'parado' => 'Parados há mais de 6 meses',
        'sem' => 'Sem movimentação',
    ];

    public const DIAS_RECENTE = 30;

    public const DIAS_PARADO = 182;

    /** Até aqui a data sai em negrito na linha: é a semana de trabalho. */
    public const DIAS_DESTAQUE = 7;

    public static function sqlUltimaData(): string
    {
        $ruido = ProcessoMovimentacao::TIER_RUIDO;

        return '(select coalesce(max(pm.data) filter (where pm.tier is distinct from \''.$ruido.'\'), max(pm.data))'
            .' from processo_movimentacoes pm where pm.processo_id = processos.id)';
    }

    /** @return array{recente: string, parado: string} datas `Y-m-d` */
    public static function cortes(?CarbonInterface $hoje = null): array
    {
        $dia = self::dia($hoje);

        return [
            'recente' => $dia->subDays(self::DIAS_RECENTE)->toDateString(),
            'parado' => $dia->subDays(self::DIAS_PARADO)->toDateString(),
        ];
    }

    public static function dias(CarbonInterface $data, ?CarbonInterface $hoje = null): int
    {
        $dataDia = CarbonImmutable::parse($data->toDateString());

        return max(0, (int) round($dataDia->diffInDays(self::dia($hoje))));
    }

    public static function relativo(CarbonInterface $data, ?CarbonInterface $hoje = null): string
    {
        $dias = self::dias($data, $hoje);

        return match (true) {
            $dias === 0 => 'hoje',
            $dias === 1 => 'ontem',
            $dias <= self::DIAS_RECENTE => "há {$dias} dias",
            // De 360 dias em diante é "1 ano": "há 12 meses" lê pior e diz o mesmo.
            $dias < 360 => ($m = max(1, intdiv($dias, 30))) === 1 ? 'há 1 mês' : "há {$m} meses",
            default => ($a = max(1, intdiv($dias, 365))) === 1 ? 'há 1 ano' : "há {$a} anos",
        };
    }

    private static function dia(?CarbonInterface $hoje): CarbonImmutable
    {
        $hoje ??= now('America/Sao_Paulo');

        return CarbonImmutable::parse($hoje->copy()->setTimezone('America/Sao_Paulo')->toDateString());
    }
}
