<?php

namespace App\Console\Commands;

use App\Models\CertidaoEmailQuarentena;
use App\Services\Consultas\Inbox\CertidaoPdf;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Reavalia as linhas JÁ gravadas na fila de quarentena e arquiva as que a cascata de hoje resolveria
 * sozinha — cópia de certidão já entregue, reconhecida pelo código de validação de dentro do PDF.
 *
 * 🔴 Existe porque corrigir a ingestão conserta o FUTURO e deixa o passado sujo. A fila é lida como
 * "trabalho pendente": enquanto ela tiver 19 linhas que ninguém precisa tratar, o operador aprende a
 * ignorar a tela — e no dia em que cair ali uma certidão de verdade, ela não será vista. Zerar o
 * ruído é parte de consertar o bug, não faxina opcional.
 *
 * **Ensaio por padrão.** Só grava com `--force`; sem ele imprime o que faria. Nada é DELETADO em
 * nenhum modo: a linha fica com `resolvido_em` e o motivo real, então a trilha de "este e-mail
 * chegou" continua auditável.
 *
 * Roda a mão depois de um deploy que mexa na correlação; não entra no scheduler, porque fila cheia
 * é sintoma para investigar, e um faxineiro automático esconderia justamente o sintoma.
 */
class LimparQuarentenaCertidoes extends Command
{
    protected $signature = 'certidoes:limpar-quarentena {--force : grava (sem isto é ensaio seco)}';

    protected $description = 'Arquiva da fila de quarentena as cópias de certidão que já foram entregues';

    public function handle(): int
    {
        $itens = CertidaoEmailQuarentena::acionaveis()->orderBy('recebido_em')->get();
        if ($itens->isEmpty()) {
            $this->info('Fila vazia — nada a reavaliar.');

            return self::SUCCESS;
        }

        $ensaio = ! $this->option('force');
        $this->line($ensaio ? '── ENSAIO (nada será gravado; use --force) ──' : '── GRAVANDO ──');

        $linhas = [];
        $arquivar = [];
        foreach ($itens as $item) {
            $leitura = $this->ler($item);
            $codigo = $leitura?->codigoValidacao() ?? '';
            $entregue = $codigo !== '' && $this->jaEntregue($codigo);

            if ($entregue) {
                $arquivar[] = $item->id;
            }

            $linhas[] = [
                $item->id,
                $item->recebido_em?->format('d/m/Y H:i') ?? '—',
                $codigo ?: '—',
                mb_strimwidth($leitura?->titular() ?: '—', 0, 34, '…'),
                $entregue ? 'arquiva (já entregue)' : 'FICA na fila',
            ];
        }

        $this->table(['#', 'Recebido', 'Código de validação', 'Titular', 'Desfecho'], $linhas);

        if ($arquivar !== [] && ! $ensaio) {
            CertidaoEmailQuarentena::whereIn('id', $arquivar)->update([
                'motivo' => CertidaoEmailQuarentena::MOTIVO_DUPLICATA,
                'resolvido_em' => now(),
            ]);
        }

        $this->info(sprintf(
            '%d de %d %s como cópia já entregue; %d %s na fila.',
            count($arquivar), $itens->count(), $ensaio ? 'seriam arquivadas' : 'arquivadas',
            $itens->count() - count($arquivar), $ensaio ? 'ficariam' : 'ficam',
        ));

        return self::SUCCESS;
    }

    private function ler(CertidaoEmailQuarentena $item): ?CertidaoPdf
    {
        // Ponteiro sem arquivo é possível (comprovante expirado/movido) — não é motivo de estourar.
        if ($item->anexo_path === null || ! Storage::disk('local')->exists($item->anexo_path)) {
            return null;
        }

        return CertidaoPdf::de((string) Storage::disk('local')->get($item->anexo_path));
    }

    /** Mesmo critério do `CertidaoEmailIngestor`: código de validação presente num resultado nosso. */
    private function jaEntregue(string $codigo): bool
    {
        return DB::table('consulta_resultados')
            ->whereRaw('resultado_dados::text LIKE ?', ['%'.$codigo.'%'])
            ->exists();
    }
}
