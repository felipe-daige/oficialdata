<?php

namespace App\Support\Monitoramento;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Dia útil forense: quando faz sentido perguntar ao tribunal.
 *
 * 🔴 Existe porque varredura em dia sem expediente é **chamada paga com resposta idêntica à de
 * ontem**. Distribuição e autuação acontecem em dia útil, e o DJE também só publica em dia útil —
 * consultar no sábado devolve a mesma relação de sexta e queima R$ 0,20. Na cadência diária isso
 * eram ~9 das 30 varreduras do mês (fins de semana + 1 feriado): 30% do custo do produto pago para
 * reler o que já se sabia.
 *
 * Mesma classe de defeito que o `ExpedienteCartorio` corrigiu em 2026-08-12 do outro lado (backoff
 * agendando sete conferências com o cartório fechado). Aqui a unidade é o DIA, não a hora: o
 * tribunal não tem "meia varredura" e o horário do sweep já é escolhido pelo agendamento.
 *
 * ⚠️ **Empurra, não pula.** Cair no sábado significa varrer na segunda, nunca deixar de varrer —
 * o produto se manifesta pelo silêncio, e uma varredura descartada seria silêncio sem serviço.
 *
 * ⚠️ **Recesso forense (20/12–20/01, art. 220 CPC) NÃO entra.** Ali prazo não corre, mas
 * distribuição continua acontecendo — parar a vigilância um mês inteiro seria justamente perder a
 * ação nova que ela existe para achar.
 *
 * O dia é avaliado em **America/Sao_Paulo** e devolvido em UTC: os containers rodam no fuso
 * operacional, o banco guarda UTC, e "é sábado?" respondido em UTC erra as noites de sexta.
 */
class CalendarioForense
{
    public const TZ = 'America/Sao_Paulo';

    /** Feriados nacionais de data fixa (Lei 662/1949, 10.607/2002 e 14.759/2023 — 20/11). */
    private const FIXOS = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'];

    public static function ativo(): bool
    {
        return (bool) config('monitoramento_processos.calendario.so_dia_util', true);
    }

    public static function ehDiaUtil(CarbonInterface $momento): bool
    {
        if (! self::ativo()) {
            return true;
        }

        $local = CarbonImmutable::parse($momento)->setTimezone(self::TZ);

        return $local->dayOfWeekIso <= 5 && ! in_array($local->format('Y-m-d'), self::feriados((int) $local->year), true);
    }

    /**
     * O próprio momento, se for dia útil; senão o mesmo horário do próximo dia útil.
     *
     * Teto de 30 saltos: `feriados_extra` mal preenchido (o ano inteiro, por exemplo) faria laço
     * infinito dentro do sweep. Estourando, devolve o momento cru — varrer num feriado custa
     * R$ 0,20; travar o worker custa a fila.
     */
    public static function proximoDiaUtil(CarbonInterface $momento): CarbonImmutable
    {
        $atual = CarbonImmutable::parse($momento);

        for ($i = 0; $i < 30 && ! self::ehDiaUtil($atual); $i++) {
            $atual = $atual->addDay();
        }

        return $atual->utc();
    }

    /**
     * Feriados nacionais do ano, em `Y-m-d`, já incluindo os móveis e os do config.
     *
     * Os móveis saem da Páscoa (algoritmo gregoriano anônimo, não `easter_date()`: a extensão
     * `calendar` não está compilada na imagem e a função não existe lá).
     *
     * @return list<string>
     */
    public static function feriados(int $ano): array
    {
        static $cache = [];

        if (isset($cache[$ano])) {
            return $cache[$ano];
        }

        $pascoa = self::pascoa($ano);

        $datas = array_map(fn (string $md) => $ano.'-'.$md, self::FIXOS);

        foreach ([-48, -47, -2, 60] as $delta) {   // carnaval (seg/ter), sexta-feira santa, corpus christi
            $datas[] = $pascoa->addDays($delta)->format('Y-m-d');
        }

        foreach ((array) config('monitoramento_processos.calendario.feriados_extra', []) as $extra) {
            $extra = trim((string) $extra);

            if ($extra !== '') {
                $datas[] = $extra;
            }
        }

        return $cache[$ano] = array_values(array_unique($datas));
    }

    /**
     * Quantos dias ÚTEIS tem o mês de referência.
     *
     * É o câmbio entre "cadência" e "quantas verificações o mês entrega" — o número que a tela de
     * preço mostra ao lado de cada linha. Contar 30 ali prometeria nove varreduras que não
     * acontecem.
     */
    public static function diasUteisNoMes(?CarbonInterface $referencia = null): int
    {
        $inicio = CarbonImmutable::parse($referencia ?? now())->setTimezone(self::TZ)->startOfMonth();

        if (! self::ativo()) {
            return $inicio->daysInMonth;
        }

        $uteis = 0;

        for ($dia = $inicio; $dia->month === $inicio->month; $dia = $dia->addDay()) {
            if (self::ehDiaUtil($dia)) {
                $uteis++;
            }
        }

        return max(1, $uteis);
    }

    private static function pascoa(int $ano): CarbonImmutable
    {
        $a = $ano % 19;
        $b = intdiv($ano, 100);
        $c = $ano % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($ano, $mes, $dia, 0, 0, 0, self::TZ);
    }
}
