<?php

namespace App\Console\Commands;

use App\Services\Telegram\PonteClient;
use App\Services\Telegram\PonteIndisponivel;
use Illuminate\Console\Command;

/**
 * Porta de linha de comando da ponte MTProto — para provar, inspecionar e destravar sem tela.
 *
 * `saude` é o comando que se roda antes de qualquer outra coisa: ele mostra a conta logada, os
 * peers permitidos e — o que mais importa — o estado da fila (pausa, congelamento, quanto já foi
 * enviado em cada janela).
 */
class TelegramPonteCommand extends Command
{
    protected $signature = 'telegram:ponte
        {acao : saude|enviar|perguntar|historico|descongelar}
        {texto? : mensagem, para enviar/perguntar}
        {--para= : peer de destino (padrão: PONTE_TELEGRAM_PEER_PADRAO)}
        {--timeout=30 : segundos de espera pela resposta}
        {--fila : enfileira em vez de mandar na hora (durável, respeita pausa sozinho)}';

    protected $description = 'Opera a ponte MTProto do Telegram (conta de usuário)';

    public function handle(PonteClient $ponte): int
    {
        try {
            return match ($this->argument('acao')) {
                'saude' => $this->saude($ponte),
                'enviar' => $this->enviar($ponte),
                'perguntar' => $this->perguntar($ponte),
                'historico' => $this->historico($ponte),
                'descongelar' => $this->descongelar($ponte),
                default => $this->invalido(),
            };
        } catch (PonteIndisponivel $e) {
            $this->components->error("[{$e->codigo}] {$e->getMessage()}");

            if ($e->esperarSegundos() > 0) {
                $this->line("Volte em {$e->esperarSegundos()}s. O prazo é do servidor do Telegram — reiniciar o container não o encurta.");
            }

            return self::FAILURE;
        }
    }

    private function saude(PonteClient $ponte): int
    {
        $s = $ponte->saude();
        $fila = $s['fila'] ?? [];

        if (($s['conta'] ?? null) !== null) {
            $this->components->info("Conta: {$s['conta']['nome']} @".($s['conta']['usuario'] ?? '—')." (id {$s['conta']['id']})");
        } else {
            $this->components->warn('Sem conta conectada: '.($s['motivo'] ?? '?').' '.($s['detalhe'] ?? ''));
        }

        $this->line('Peers permitidos: '.(implode(', ', $s['peers_permitidos'] ?? []) ?: '(nenhum)'));
        $this->line(sprintf(
            'Enviadas — minuto %d/%d · hora %d/%d · dia %d/%d',
            $fila['minuto'] ?? 0, $fila['tetos']['minuto'] ?? 0,
            $fila['hora'] ?? 0, $fila['tetos']['hora'] ?? 0,
            $fila['dia'] ?? 0, $fila['tetos']['dia'] ?? 0,
        ));

        if (($fila['pausa_segundos'] ?? 0) > 0) {
            $this->components->warn("Em pausa por {$fila['pausa_segundos']}s (FLOOD_WAIT do servidor).");
        }

        if ($fila['congelada'] ?? false) {
            $this->components->error("CONGELADA: {$fila['congelada_motivo']}. Só sai por `telegram:ponte descongelar`, depois de entender o motivo.");
        }

        return self::SUCCESS;
    }

    private function enviar(PonteClient $ponte): int
    {
        $texto = $this->exigirTexto();

        if ($this->option('fila')) {
            \App\Jobs\EnviarPeloTelegramJob::dispatch($texto, $this->option('para'));
            $this->components->info('Enfileirado. Se a ponte estiver em pausa, o job espera sozinho e não perde a mensagem.');

            return self::SUCCESS;
        }

        $r = $ponte->enviar($texto, $this->option('para'));
        $this->components->info("Enviada (id {$r['id']}).");

        return self::SUCCESS;
    }

    private function perguntar(PonteClient $ponte): int
    {
        $r = $ponte->perguntar($this->exigirTexto(), $this->option('para'), (int) $this->option('timeout'));

        if (! ($r['respondeu'] ?? false)) {
            // Silêncio não é erro: comando ignorado ou bot mudo também é resposta.
            $this->components->warn('Enviada, sem resposta dentro do prazo.');

            return self::SUCCESS;
        }

        foreach ($r['respostas'] as $m) {
            $this->line("← {$m['texto']}");

            if (is_array($m['arquivo'] ?? null)) {
                $this->line(sprintf(
                    '  [arquivo] %s · %s · %d bytes%s',
                    $m['arquivo']['nome'] ?? 'sem nome',
                    $m['arquivo']['mime'] ?? 'tipo desconhecido',
                    (int) ($m['arquivo']['tamanho'] ?? 0),
                    filled($m['arquivo']['conteudo'] ?? null) ? ' · conteúdo lido' : '',
                ));
            }

            if ($m['botoes'] !== []) {
                $this->line('  [botões] '.implode(' | ', $m['botoes']));
            }
        }

        return self::SUCCESS;
    }

    private function historico(PonteClient $ponte): int
    {
        foreach (array_reverse($ponte->historico($this->option('para'), 20)['mensagens'] ?? []) as $m) {
            $this->line(($m['minha'] ? '→ ' : '← ').$m['texto']);
        }

        return self::SUCCESS;
    }

    private function descongelar(PonteClient $ponte): int
    {
        if (! $this->confirm('Descongelar só depois de entender POR QUE congelou. O motivo aparece em `telegram:ponte saude`. Prosseguir?')) {
            return self::FAILURE;
        }

        $ponte->descongelar();
        $this->components->info('Descongelada.');

        return self::SUCCESS;
    }

    private function exigirTexto(): string
    {
        $texto = trim((string) $this->argument('texto'));

        if ($texto === '') {
            $this->components->error('Informe o texto.');
            exit(self::FAILURE);
        }

        return $texto;
    }

    private function invalido(): int
    {
        $this->components->error('Ação inválida. Use: saude|enviar|perguntar|historico|descongelar');

        return self::FAILURE;
    }
}
