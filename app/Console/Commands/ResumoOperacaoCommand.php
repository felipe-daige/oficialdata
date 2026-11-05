<?php

namespace App\Console\Commands;

use App\Services\Comercial\ResumoOperacao;
use App\Services\Whatsapp\EvolutionWhatsappService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Resumo da operação no WhatsApp do admin: diário (ontem) às 8h e semanal (semana passada) na segunda.
 * Sem `--enviar` só imprime — é como conferir o texto antes de agendar ou depois de mexer no serviço.
 */
class ResumoOperacaoCommand extends Command
{
    protected $signature = 'resumo:operacao
        {tipo=diario : diario ou semanal}
        {--data= : dia a resumir (diário) ou um dia da semana a resumir (semanal), AAAA-MM-DD em São Paulo}
        {--analista : inclui o bloco de recomendações do analista mesmo com o aviso automático desligado}
        {--enviar : envia para o WhatsApp do admin (config resumo.whatsapp)}';

    protected $description = 'Resumo diário/semanal das consultas, do dinheiro e do que pede ação, para o WhatsApp do admin';

    public function handle(ResumoOperacao $resumo, EvolutionWhatsappService $whatsapp): int
    {
        $tipo = (string) $this->argument('tipo');
        if (! in_array($tipo, [ResumoOperacao::DIARIO, ResumoOperacao::SEMANAL], true)) {
            $this->error('Tipo deve ser diario ou semanal.');

            return self::INVALID;
        }

        if ($this->option('analista')) {
            config(['analista.aviso_ativo' => true]);
        }

        $data = $this->option('data') ? CarbonImmutable::parse((string) $this->option('data'), 'America/Sao_Paulo') : null;
        $texto = $resumo->texto($tipo, $data);

        if ($texto === null) {
            $this->info('Sem movimento no período: nada a enviar.');

            return self::SUCCESS;
        }

        $this->line($texto);

        if (! $this->option('enviar')) {
            return self::SUCCESS;
        }

        $destino = (string) config('resumo.whatsapp', '');
        if ($destino === '') {
            $this->error('Destino do resumo não configurado (resumo.whatsapp).');

            return self::FAILURE;
        }

        try {
            $whatsapp->enviarTexto($destino, $texto);
        } catch (\Throwable $e) {
            Log::warning('Resumo da operação não enviado', ['tipo' => $tipo, 'erro' => $e->getMessage()]);
            $this->error('Falha ao enviar: '.$e->getMessage());

            return self::FAILURE;
        }

        // Só agora as recomendações do analista contam como avisadas: imprimir ou falhar não gasta o teto.
        $resumo->confirmarAvisos();
        $this->info('Enviado.');

        return self::SUCCESS;
    }
}
