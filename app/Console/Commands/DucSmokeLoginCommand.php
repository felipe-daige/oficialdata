<?php

namespace App\Console\Commands;

use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;

/**
 * 🔴 O PORTÃO do bloco imobiliário do DUC.
 *
 * Fecha duas incógnitas de uma vez (spec §13):
 *  1. o DUC aceita certificado no gov.br? (o recon diz "gov.br/SenhaWeb", e SenhaWeb é da Prefeitura)
 *  2. sessão de PJ enxerga SQL de TERCEIRO? (o recon provou com o CPF do Felipe, não com o e-CNPJ)
 *
 * NÃO emite nada e não gasta taxa: entra e confere que a sessão nasceu — nada além disso.
 *
 * ⚠️ A leitura do `frm014` (a 2ª metade da incógnita 2, via `RpaClient::ducDebitosImovel()`) fica
 * fora daqui até a Tarefa 3. Este comando é o portão da SESSÃO: enquanto ela não abre, nada mais do plano se
 * constrói, e por isso ele para aqui de propósito — não é corte por preguiça.
 */
class DucSmokeLoginCommand extends Command
{
    protected $signature = 'duc:smoke-login {--sql= : SQL de 11 dígitos a consultar (reservado para a Tarefa 3)}';

    protected $description = 'Abre sessão no DUC com o e-CNPJ e confere que a Home responde logada. Não emite nada.';

    public function handle(RpaClient $rpa): int
    {
        // 🔴 DIAGNÓSTICO, não produção: `config('rpa.base_url')` vem de `bootstrap/cache/config.php`
        // (o container roda com config cacheada) — uma `RPA_BASE_URL` passada por `docker exec -e`
        // não é vista, porque o cache já resolveu `env()` uma vez, no build do cache. Este é o único
        // jeito de apontar a sonda para um RPA lateral (ex.: `rpa-duc-probe`) sem tocar `.env` nem
        // rodar `config:clear`/`config:cache` no app compartilhado com 5 sessões. Vazio = produção.
        if ($alvo = trim((string) env('RPA_DUC_SMOKE_BASE_URL', ''))) {
            config(['rpa.base_url' => $alvo]);
            $this->warn("🔬 apontando para RPA lateral: {$alvo}");
        }

        $situacao = $rpa->ducSessao();
        $this->line('situação: '.json_encode($situacao, JSON_UNESCAPED_UNICODE));

        if (! ($situacao['certificadoPronto'] ?? false)) {
            $this->error('o A1 não está no container. Confira RPA_A1_PFX e o banco NSS.');

            return self::FAILURE;
        }

        $sessao = $rpa->ducAbrirSessao();
        $this->line('sessão: '.json_encode($sessao, JSON_UNESCAPED_UNICODE));

        if (! ($sessao['logado'] ?? false)) {
            $this->error('🔴 PORTÃO FECHADO: o e-CNPJ não abriu sessão no DUC. A decisão D2 volta para a mesa.');

            return self::FAILURE;
        }

        $this->info('🟢 PORTÃO ABERTO: sessão de PJ abriu no DUC (URL: '.($sessao['url'] ?? '?').').');

        return self::SUCCESS;
    }
}
