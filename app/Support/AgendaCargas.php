<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use InvalidArgumentException;

/**
 * Quando cada carga de base local roda — FONTE ÚNICA para o scheduler (`routes/console.php`) e
 * para o painel `/app/admin/bases-locais`.
 *
 * Existe porque numa requisição web o `routes/console.php` não é carregado: o painel não tem como
 * perguntar ao scheduler "quando é a próxima?". Uma segunda cópia dos horários na tela mentiria na
 * primeira mudança de agenda.
 *
 * Os horários são no fuso do SCHEDULER (`app.schedule_timezone`, senão `app.timezone` = UTC) — é
 * assim que o `->cron()` os interpreta. A tela converte para São Paulo na exibição.
 */
final class AgendaCargas
{
    private const CRON = [
        // RFB publica entre os dias 9 e 12; dia 15 dá folga sem gastar uma carga no mês velho.
        'rfb_socios' => '0 3 15 * *',
        // Depois dos sócios, para não disputar rede, disco e CPU.
        'rfb_contatos' => '0 4 15 * *',
        // Lista curada do sitemap de empresas: baixa Empresas* + Estabelecimentos* de novo (~7 GB),
        // então vai para o dia seguinte, sem somar pico de disco com as duas cargas do dia 15.
        'rfb_cnpj_indexavel' => '0 3 16 * *',
        // PGFN é trimestral e sem data fixa (06/2026 saiu em 23/07): todo mês, no-op se já publicado.
        'pgfn' => '0 5 28 * *',
        // Listas públicas: download pequeno e no-op quando o arquivo não mudou (hash no ledger). OFAC
        // muda quase todo dia útil; ONU e MTE, menos. O ICIJ (73 MB, muda raramente) vai uma vez
        // por semana. Fora das cargas da RFB/PGFN (3h a 5h).
        'lista_ofac' => '10 6 * * *',
        'lista_onu' => '20 6 * * *',
        'lista_mte_escravo' => '30 6 * * *',
        'lista_icij' => '40 6 * * 0',
        // UE e Reino Unido mudam sem data fixa; a PEP é mensal e sai com meses de atraso.
        'lista_ue' => '50 6 * * *',
        'lista_uk' => '0 7 * * *',
        'lista_pep' => '10 7 * * 1',
        // Vendas do ITBI: as prefeituras publicam por mês, em dias diferentes. Semanal, no-op com arquivo igual.
        'lista_itbi_sao_paulo' => '0 8 * * 2',
        'lista_itbi_belo_horizonte' => '20 8 * * 2',
        'lista_itbi_porto_alegre' => '40 8 * * 2',
        // Após o ITBI, com uma trava compartilhada no comando para coletas longas.
        'lista_leiloes_mega' => '45 8 * * *',
        'lista_leiloes_zuk' => '55 8 * * *',
        'lista_leiloes_biasi' => '5 9 * * *',
        'lista_leiloes_frazao' => '15 9 * * *',
        'lista_leiloes_globo' => '25 9 * * *',
        'lista_leiloes_grupolance' => '30 9 * * *',
        'lista_leiloes_web' => '33 9 * * *',
        'lista_leiloes_judiciais' => '38 9 * * *',
        'lista_leiloes_dlance' => '35 9 * * *',
    ];

    public static function cron(string $base): string
    {
        return self::CRON[$base] ?? throw new InvalidArgumentException("Base sem agenda: {$base}");
    }

    public static function proxima(string $base, ?CarbonImmutable $agora = null): CarbonImmutable
    {
        $fuso = (string) (config('app.schedule_timezone') ?: config('app.timezone', 'UTC'));
        $agora = ($agora ?? CarbonImmutable::now())->setTimezone($fuso);

        return CarbonImmutable::instance(
            (new CronExpression(self::cron($base)))->getNextRunDate($agora, 0, false, $fuso),
        );
    }
}
