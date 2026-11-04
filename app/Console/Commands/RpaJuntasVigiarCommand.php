<?php

namespace App\Console\Commands;

use App\Services\Consultas\Saude\PortaDeVendaSessoes;
use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Console\Command;

/**
 * Avisa quando o keep-alive das juntas PARA de relatar — o caso que o próprio relato não cobre.
 *
 * Restart do `rpa-1` mata o Chrome do login humano, e com ele o processo de keep-alive: não sobra
 * ninguém para relatar `SEM_CHROME`. O silêncio é o único sinal. Ver {@see JuntasSessaoVigia}.
 * Exit 1 enquanto estiver em silêncio (o aviso sai uma vez por episódio).
 *
 * 🔴 Desde 03/11/2026 este comando também FECHA A PORTA DE VENDA da fonte cuja sessão caiu
 * ({@see PortaDeVendaSessoes}). Antes disso ele só avisava o admin, e três fontes ficaram à venda
 * na tela e na API com a sessão morta — a falha só aparecia depois da cobrança.
 */
class RpaJuntasVigiarCommand extends Command
{
    protected $signature = 'rpa:juntas-vigiar {--sem-aviso : Somente lê os problemas, sem notificar ou alterar marcadores}';

    protected $description = 'Vigia sessões, processos, certificado e canários públicos pelo monitor compartilhado';

    public function handle(JuntasSessaoVigia $vigia, PortaDeVendaSessoes $porta): int
    {
        $problemas = $vigia->verificar(! $this->option('sem-aviso'));

        // A porta roda SEMPRE que o comando roda, inclusive com `--sem-aviso`, que só silencia a
        // notificação. Fonte à venda com sessão morta é dano ao cliente, não ruído de operação.
        foreach ($porta->avaliar(! $this->option('sem-aviso')) as $fonte => $d) {
            if ($d['estado'] !== 'VIVO') {
                $this->warn("porta de venda · {$fonte}: {$d['estado']}".($d['culpado'] ? " ({$d['culpado']})" : ''));
            }
        }
        if ($problemas !== []) {
            foreach ($problemas as $alvo => $motivo) {
                $this->warn(JuntasSessaoVigia::catalogo()[$alvo].': '.$motivo);
            }

            return self::FAILURE;
        }

        $this->info('Sessões inscritas sem problemas detectados; alvos nunca inscritos não são comprovados.');

        return self::SUCCESS;
    }
}
