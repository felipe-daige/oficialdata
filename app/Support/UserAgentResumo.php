<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Forma curta e legível de um User-Agent, para exibição em coluna estreita.
 *
 * A trilha de consentimento (`consent_logs.user_agent`) guarda o UA cru — é ele que vale como
 * prova e continua íntegro no CSV/JSON. Este resumo existe só para a APRESENTAÇÃO: o UA cru numa
 * coluna de PDF rende cinco linhas por registro e afoga a tabela.
 *
 * Detecção deliberadamente rasa (sem biblioteca): a ordem dos testes importa porque quase todo
 * navegador mente no UA — Edge e Opera se declaram Chrome, e o Chrome se declara Safari.
 */
final class UserAgentResumo
{
    /** @var list<array{0: string, 1: string}> par [agulha, rótulo], do mais específico ao genérico */
    private const NAVEGADORES = [
        ['Edg/', 'Edge'],
        ['OPR/', 'Opera'],
        ['SamsungBrowser', 'Samsung Internet'],
        ['Firefox/', 'Firefox'],
        ['Chrome/', 'Chrome'],
        ['Safari/', 'Safari'],
    ];

    /** @var list<array{0: string, 1: string}> */
    private const SISTEMAS = [
        ['Windows NT', 'Windows'],
        ['iPhone', 'iPhone'],
        ['iPad', 'iPad'],
        ['Android', 'Android'],
        ['Mac OS X', 'macOS'],
        ['Linux', 'Linux'],
    ];

    public static function curto(?string $userAgent): string
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return '-';
        }

        $navegador = self::primeiro($ua, self::NAVEGADORES);
        $sistema = self::primeiro($ua, self::SISTEMAS);

        // UA de robô/script/cliente HTTP não casa com nada acima; devolver o começo do valor cru é
        // mais honesto que rotular como "desconhecido" e esconder o que de fato foi gravado.
        if ($navegador === null && $sistema === null) {
            return Str::limit($ua, 40);
        }

        return trim(implode(' · ', array_filter([$navegador, $sistema])));
    }

    /**
     * @param  list<array{0: string, 1: string}>  $mapa
     */
    private static function primeiro(string $ua, array $mapa): ?string
    {
        foreach ($mapa as [$agulha, $rotulo]) {
            if (str_contains($ua, $agulha)) {
                return $rotulo;
            }
        }

        return null;
    }
}
