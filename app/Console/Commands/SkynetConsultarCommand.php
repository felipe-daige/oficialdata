<?php

namespace App\Console\Commands;

use App\Services\Telegram\PonteIndisponivel;
use App\Services\Telegram\SkynetService;
use App\Support\Telegram\ComandoSkynet;
use Illuminate\Console\Command;

/**
 * Consulta o bot de terceiro pela linha de comando — para medir o formato das respostas antes de
 * existir tela, e para depurar sem passar pela interface.
 *
 * 🔴 Cada execução gasta uma consulta do plano do bot. Não é smoke grátis.
 */
class SkynetConsultarCommand extends Command
{
    protected $signature = 'skynet:consultar
        {comando : cpf|cnpj|email|placa|nome|telefone}
        {argumento : o valor a buscar}
        {--finalidade= : por que a busca está sendo feita (exigido nos comandos de dado pessoal)}
        {--timeout=45}
        {--json : imprime o retorno cru, para medir o formato}';

    protected $description = 'Consulta o @Skynet07Robot por CPF, nome, telefone, e-mail ou placa';

    public function handle(SkynetService $skynet): int
    {
        $comando = ComandoSkynet::tryFrom((string) $this->argument('comando'));

        if ($comando === null) {
            $this->components->error('Comando inválido. Use: '.implode('|', array_column(ComandoSkynet::cases(), 'value')));

            return self::FAILURE;
        }

        try {
            $r = $skynet->consultar(
                $comando,
                (string) $this->argument('argumento'),
                $this->option('finalidade'),
                (int) $this->option('timeout'),
            );
        } catch (PonteIndisponivel $e) {
            $this->components->error("[{$e->codigo}] {$e->getMessage()}");

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        if (! $r['respondeu']) {
            // Silêncio não é erro: comando ignorado ou bot mudo também é resposta — e a consulta
            // já foi gasta de qualquer jeito.
            $this->components->warn('Enviado, sem resposta dentro do prazo.');

            return self::SUCCESS;
        }

        $this->line($r['texto']);

        return self::SUCCESS;
    }
}
