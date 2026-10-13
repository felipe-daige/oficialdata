<?php

namespace App\Console\Commands;

use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use Illuminate\Console\Command;

/**
 * Smoke da consulta pública do Projudi (TJGO) SEM cobrar saldo nem persistir — bate no provider
 * real (residencial + Turnstile) e imprime a relação. Custa um token de captcha.
 *
 *   php artisan projudi:smoke-tjgo 00000000000191
 *   php artisan projudi:smoke-tjgo --processo=5119738-92.2012.8.09.0051
 *   php artisan projudi:smoke-tjgo --nome="FULANO DE TAL" --alvo-nome="FULANO DE TAL"
 */
class ProjudiTjgoSmokeCommand extends Command
{
    protected $signature = 'projudi:smoke-tjgo {documento? : CPF/CNPJ da parte} {--processo=} {--nome=} {--oab= : OAB com UF, como GO47081A} {--alvo-nome=}';

    protected $description = 'Smoke da consulta pública do Projudi (TJGO) — sem cobrança nem persistência.';

    public function handle(ProjudiTjgoProvider $provider): int
    {
        // O smoke homologa o fluxo REAL mesmo com o gate de deploy desligado (como projudi:smoke).
        config(['consultas.providers.projudi_tjgo.habilitado' => true]);

        $params = array_filter([
            'documento' => (string) $this->argument('documento'),
            'processo' => (string) $this->option('processo'),
            'nome_parte' => (string) $this->option('nome'),
            'oab' => (string) $this->option('oab'),
            'alvo_nome' => (string) $this->option('alvo-nome'),
        ], fn ($v) => $v !== '');

        if ($params === []) {
            $this->error('Informe um documento, --processo, --nome ou --oab.');

            return self::FAILURE;
        }

        $this->info('Consultando projudi_tjgo/tjgo '.json_encode($params, JSON_UNESCAPED_UNICODE).' ...');
        $t0 = microtime(true);
        $r = $provider->consultar('projudi_tjgo/tjgo', $params);
        $s = round(microtime(true) - $t0, 1);

        $this->line("status={$r->status} http={$r->httpCode} price=".json_encode($r->price)." ({$s}s)");
        if ($r->mensagem) {
            $this->line('mensagem: '.$r->mensagem);
        }

        $processos = $r->raw['data'][0]['processos'] ?? [];
        $mais = $r->raw['data'][0]['tem_mais_paginas'] ?? false;
        $this->line('processos='.count($processos).' tem_mais_paginas='.json_encode($mais));

        foreach (array_slice($processos, 0, 5) as $p) {
            $this->line(sprintf(
                "  • %s | dist=%s\n      ativo: %s\n      passivo: %s%s",
                $p['processo'] ?? '?',
                $p['distribuicao'] ?? '?',
                $p['polo_ativo'] ?? '-',
                $p['polo_passivo'] ?? '-',
                isset($p['parte_consultada']) ? "\n      parte consultada: {$p['parte_consultada']} ({$p['parte_consultada_polo']})" : '',
            ));
        }

        return $r->status === 'sucesso' ? self::SUCCESS : self::FAILURE;
    }
}
