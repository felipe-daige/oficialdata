<?php

namespace App\Console\Commands;

use App\Services\Rpa\JuntasSessaoVigia;
use Illuminate\Console\Command;

/**
 * Avisa quando o keep-alive das juntas PARA de relatar — o caso que o próprio relato não cobre.
 *
 * Restart do `rpa-1` mata o Chrome do login humano, e com ele o processo de keep-alive: não sobra
 * ninguém para relatar `SEM_CHROME`. O silêncio é o único sinal. Ver {@see JuntasSessaoVigia}.
 * Exit 1 enquanto estiver em silêncio (o aviso sai uma vez por episódio).
 */
class RpaJuntasVigiarCommand extends Command
{
    protected $signature = 'rpa:juntas-vigiar {--sem-aviso : Somente lê os problemas, sem notificar ou alterar marcadores}';

    protected $description = 'Vigia sessões, processos, certificado e canários públicos pelo monitor compartilhado';

    public function handle(JuntasSessaoVigia $vigia): int
    {
        $problemas = $vigia->verificar(! $this->option('sem-aviso'));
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
