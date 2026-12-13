<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\JuntasSessaoVigia;
use App\Services\Rpa\RpaClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Empurra a janela da sessão do RI Digital sem gastar um login.
 *
 * A validade é de 4 h e **rolante** (medido em 2026-08-19 contra `verify_token`): cada requisição
 * autenticada renova o vencimento. Então manter viva custa uma página e evita o que é caro — relogar,
 * que é onde o captcha pode aparecer e parar o produto.
 *
 * Sem sessão, é no-op silencioso: não há o que manter, e alarme diário de feature desligada treina
 * o operador a ignorar o canal.
 */
class RpaSessaoManterCommand extends Command
{
    protected $signature = 'rpa:sessao-manter';

    protected $description = 'Mantém viva a sessão do RI Digital (janela rolante de 4 h), sem novo login';

    public function handle(RpaClient $rpa): int
    {
        if (! $rpa->configurado()) {
            return self::SUCCESS;
        }

        $situacao = $rpa->sessao();
        if (EstadoLeitura::de($situacao['estado'] ?? null) !== EstadoLeitura::SUCESSO) {
            app(JuntasSessaoVigia::class)->registrarManutencao('onr', 'INDEFINIDO');
            $this->error('Não foi possível ler a sessão do ONR; estado e jar preservados.');

            return self::FAILURE;
        }
        if (($situacao['sessao']['existe'] ?? false) !== true) {
            app(JuntasSessaoVigia::class)->registrarManutencao('onr', null);
            app(\App\Services\Rpa\OnrSessaoAviso::class)->caiu();
            $this->comment('Sem sessão importada, nada a manter.');

            return self::SUCCESS;
        }

        $r = $rpa->manterSessao();

        if (EstadoLeitura::de($r['estado'] ?? null) === EstadoLeitura::SUCESSO) {
            $expira = strtotime((string) ($r['sessao']['expiraEm'] ?? '')) ?: 0;
            $viva = ($r['semSessao'] ?? false) !== true && ($r['sessao']['viva'] ?? true) !== false && $expira > now()->timestamp;
            app(JuntasSessaoVigia::class)->registrarManutencao('onr', $viva ? 'VIVO' : 'INDEFINIDO');
            if ($viva) {
                app(\App\Services\Rpa\OnrSessaoAviso::class)->voltou();
            }
            $this->info('Sessão mantida. Vence em: '.($r['sessao']['expiraEm'] ?? '?'));

            return self::SUCCESS;
        }

        $expirada = ($r['codigo'] ?? null) === 'SESSAO_EXPIRADA';
        app(JuntasSessaoVigia::class)->registrarManutencao('onr', $expirada ? 'CAIU' : 'INDEFINIDO');
        if ($expirada) {
            app(\App\Services\Rpa\OnrSessaoAviso::class)->caiu();
        }
        Log::warning('Manutenção do RI Digital não concluiu', [
            'codigo' => $r['codigo'] ?? null,
        ]);
        $this->error($expirada
            ? 'A sessão caiu (SESSAO_EXPIRADA). É preciso rodar `rpa:sessao-importar` de novo.'
            : 'Falha técnica na manutenção ('.($r['codigo'] ?? '?').'); confira o RPA e a origem antes de pedir login.');

        return self::FAILURE;
    }
}
