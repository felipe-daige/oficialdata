<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Saldo do 2Captcha como batimento do vigia (20/11/2026). Todo relogin gov.br pelo certificado depende
 * desse saldo; em 19/11 ele zerou e as sessões só voltaram com login humano no VNC. Este comando só
 * LÊ o saldo (`getBalance`, grátis) e grava `rpa/solver/status.json`; quem avisa é o `rpa:juntas-vigiar`
 * (sinal `solver_2captcha`), pelo mesmo e-mail + Telegram dos outros avisos do RPA.
 */
class RpaSaldoSolverCommand extends Command
{
    protected $signature = 'rpa:saldo-solver';

    protected $description = 'Lê o saldo do 2Captcha (grátis) e grava o batimento que o vigia do RPA acusa quando fica baixo';

    /** Abaixo disto o vigia acusa: R$ 5 cobrem ~40 relogins (R$ 0,12 cada). */
    public const SALDO_MINIMO = 5.0;

    public function handle(): int
    {
        $base = rtrim((string) config('services.twocaptcha.base_url', 'https://api.2captcha.com'), '/');
        $status = ['ts' => now()->toIso8601String(), 'ok' => false, 'saldo' => null, 'minimo' => self::SALDO_MINIMO, 'motivo' => null];

        try {
            $r = Http::timeout(15)->post("{$base}/getBalance", ['clientKey' => (string) config('services.twocaptcha.key')])->json();
            if (($r['errorId'] ?? 1) === 0 && is_numeric($r['balance'] ?? null)) {
                $status['saldo'] = (float) $r['balance'];
                $status['ok'] = $status['saldo'] >= self::SALDO_MINIMO;
                $status['motivo'] = $status['ok'] ? null : 'saldo abaixo do mínimo';
            } else {
                $status['motivo'] = (string) ($r['errorCode'] ?? 'resposta inesperada');
            }
        } catch (\Throwable $e) {
            $status['motivo'] = 'falha de rede: '.mb_substr($e->getMessage(), 0, 80);
        }

        Storage::disk('local')->put('rpa/solver/status.json', json_encode($status));
        $this->line(sprintf('2Captcha: %s (saldo %s)', $status['ok'] ? 'ok' : 'ALERTA', $status['saldo'] ?? '?'));

        return self::SUCCESS;
    }
}
