<?php

namespace App\Console\Commands;

use App\Services\Telegram\PonteIndisponivel;
use App\Services\Telegram\VerificacaoSkynet;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Captcha do bot do Skynet: ver a trava, vigiar o chat (agendado a cada minuto) ou liberar à mão.
 *
 * `vigiar` só lê o histórico do chat, o que não envia mensagem nem gasta consulta do plano. Sem
 * trava, sai sem tocar na ponte. Desenho: {@see VerificacaoSkynet}.
 */
class SkynetVerificacaoCommand extends Command
{
    protected $signature = 'skynet:verificacao
        {acao=status : status|vigiar|liberar}';

    protected $description = 'Captcha do bot do Skynet: situação da trava, vigia do chat e liberação manual';

    public function handle(VerificacaoSkynet $verificacao): int
    {
        return match ($this->argument('acao')) {
            'status' => $this->status($verificacao),
            'vigiar' => $this->vigiar($verificacao),
            'liberar' => $this->liberar($verificacao),
            default => $this->invalida(),
        };
    }

    private function status(VerificacaoSkynet $verificacao): int
    {
        $s = $verificacao->situacao();

        if ($s === null) {
            $this->info('Sem captcha pendente: o Skynet está liberado.');

            return self::SUCCESS;
        }

        $this->warn('Captcha PENDENTE desde '.$s['em'].'. Nenhuma pergunta sai para o bot.');
        $this->line('O bot disse: '.$s['evidencia']);
        $this->line('Desafios vigiados: '.($s['captchas'] === [] ? 'nenhum (o desafio expirou; peça outro pelo app)' : implode(', ', $s['captchas'])));

        return self::SUCCESS;
    }

    private function vigiar(VerificacaoSkynet $verificacao): int
    {
        if (! $verificacao->pendente()) {
            return self::SUCCESS;
        }

        try {
            $motivo = $verificacao->vigiar();
        } catch (PonteIndisponivel $e) {
            // Ponte em pausa ou fora: a trava segue, e a próxima volta tenta de novo.
            Log::info('skynet: vigia do captcha sem leitura do chat', ['codigo' => $e->codigo]);

            return self::SUCCESS;
        }

        $this->line($motivo === null ? 'Captcha segue pendente.' : "Liberado: {$motivo}");

        return self::SUCCESS;
    }

    private function liberar(VerificacaoSkynet $verificacao): int
    {
        $liberou = $verificacao->liberar('liberação manual pelo comando.');

        $this->info($liberou ? 'Liberado: as fontes que o captcha derrubou voltaram à venda.' : 'Não havia captcha pendente.');

        return self::SUCCESS;
    }

    private function invalida(): int
    {
        $this->error('Ação inválida. Use status, vigiar ou liberar.');

        return self::INVALID;
    }
}
