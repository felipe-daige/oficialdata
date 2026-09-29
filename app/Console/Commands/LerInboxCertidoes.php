<?php

namespace App\Console\Commands;

use App\Services\Consultas\Inbox\CertidaoEmailIngestor;
use App\Services\Consultas\Inbox\InboxReader;
use Illuminate\Console\Command;

/**
 * Lê a caixa de sistema (IMAP) e ingere os PDFs de certidão que chegam da trilha e-mail
 * (docs/verticais/advocacia/certidoes.md). No-op quando o reader não está disponível
 * (sem ext-imap ou sem creds) — feature gated. Roda no scheduler (everyNMinutes).
 */
class LerInboxCertidoes extends Command
{
    protected $signature = 'certidoes:ler-inbox {--limite=50}';

    protected $description = 'Lê a caixa de certidões (IMAP) e ingere os PDFs recebidos dos tribunais';

    public function handle(InboxReader $reader, CertidaoEmailIngestor $ingestor): int
    {
        if (! $reader->disponivel()) {
            $this->warn('Inbox de certidões indisponível (lib webklex/php-imap ausente ou sem creds IMAP) — nada a fazer.');

            return self::SUCCESS;
        }

        $limite = (int) $this->option('limite');
        $contagem = ['finalizado' => 0, 'antecipado' => 0, 'quarentena' => 0, 'arquivado' => 0, 'ignorado' => 0];

        foreach ($reader->naoLidos($limite) as $email) {
            try {
                $desfecho = $ingestor->processar($email);
                $contagem[$desfecho] = ($contagem[$desfecho] ?? 0) + 1;
                $reader->marcarProcessado($email->messageId);
            } catch (\Throwable $e) {
                // Um e-mail problemático não pode travar a fila inteira — loga e segue.
                report($e);
            }
        }

        $this->info(sprintf(
            'Inbox certidões: %d finalizadas, %d conferências antecipadas, %d em quarentena, %d arquivadas sem anexo, %d ignoradas.',
            $contagem['finalizado'], $contagem['antecipado'], $contagem['quarentena'], $contagem['arquivado'], $contagem['ignorado'],
        ));

        return self::SUCCESS;
    }
}
