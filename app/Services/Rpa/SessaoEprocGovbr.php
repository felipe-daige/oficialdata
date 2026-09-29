<?php

namespace App\Services\Rpa;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Estado conhecido da sessão gov.br do eproc (TJSP/TJSC), para o Laravel decidir SEM chamar o RPA.
 *
 * A sessão mora no jar do `rpa-1` e só um login humano a cria. Quem a conhece é a manutenção
 * (`tjsp-eproc:sessao-manter`, a cada 20 min), que grava aqui a janela que o portal declarou. O
 * protocolo direto (`EprocCertidaoDiretaFonteBase::protocoloPronto()`) lê este estado: sessão caída
 * devolve o pedido à revenda em vez de levar o cliente a um `SESSAO_EXPIRADA` certo.
 *
 * 🔴 A janela declarada vale SOZINHA. Se a manutenção parar de rodar (restart do scheduler, RPA fora
 * do ar), ninguém marca a sessão caída — mas o `expiraEm` passa, e com ele `viva()`. Falha técnica
 * da manutenção não apaga o estado: o jar pode estar íntegro, e é a própria janela que desempata.
 */
final class SessaoEprocGovbr
{
    /** Folga antes do fim da janela — o pedido abre o formulário e envia, e não pode cair no meio. */
    private const FOLGA_MINUTOS = 5;

    public static function registrarViva(string $tribunal, ?string $expiraEm): void
    {
        $fim = self::data($expiraEm);

        if ($fim === null) {
            self::registrarCaida($tribunal);

            return;
        }

        Cache::forever(self::chave($tribunal), ['viva' => true, 'expira_em' => $fim->toIso8601String()]);
    }

    public static function registrarCaida(string $tribunal): void
    {
        Cache::forever(self::chave($tribunal), ['viva' => false, 'expira_em' => null]);
    }

    public static function viva(string $tribunal): bool
    {
        $estado = (array) Cache::get(self::chave($tribunal), []);
        $fim = self::data($estado['expira_em'] ?? null);

        return ($estado['viva'] ?? false) === true
            && $fim !== null
            && $fim->greaterThan(now()->addMinutes(self::FOLGA_MINUTOS));
    }

    private static function chave(string $tribunal): string
    {
        return 'eproc:sessao-govbr:'.strtolower($tribunal);
    }

    private static function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::parse($valor);
        } catch (\Throwable) {
            return null;
        }
    }
}
