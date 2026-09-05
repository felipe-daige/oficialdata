<?php

namespace App\Console\Commands;

use App\Services\Rpa\EstadoLeitura;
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
        if (($situacao['sessao']['existe'] ?? false) !== true) {
            $this->comment('Sem sessão importada — nada a manter.');

            return self::SUCCESS;
        }

        $r = $rpa->manterSessao();

        if (EstadoLeitura::de($r['estado'] ?? null) === EstadoLeitura::SUCESSO) {
            $this->info('Sessão mantida. Vence em: '.($r['sessao']['expiraEm'] ?? '?'));

            return self::SUCCESS;
        }

        // Sessão morta é operacional, não é falha do robô: alguém precisa logar de novo no navegador.
        Log::warning('Sessão do RI Digital caiu e precisa de novo login humano', [
            'codigo' => $r['codigo'] ?? null,
        ]);
        $this->error('A sessão caiu ('.($r['codigo'] ?? '?').'). É preciso rodar `rpa:sessao-importar` de novo.');

        return self::FAILURE;
    }
}
