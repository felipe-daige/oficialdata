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
    protected $signature = 'rpa:juntas-vigiar';

    protected $description = 'Avisa os admins se o keep-alive das sessões das juntas parou de relatar';

    public function handle(JuntasSessaoVigia $vigia): int
    {
        if ($vigia->silencioso()) {
            $this->warn('Keep-alive das juntas sem relato há mais de '.JuntasSessaoVigia::SILENCIO_MINUTOS.' min.');

            return self::FAILURE;
        }

        $this->info('Keep-alive das juntas relatando (ou nunca ligado).');

        return self::SUCCESS;
    }
}
