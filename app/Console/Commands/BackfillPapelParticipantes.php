<?php

namespace App\Console\Commands;

use App\Support\PapelParticipante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Preenche o `papel` dos participantes criados antes de F2 declarar o campo.
 *
 * Idempotente por construção: só toca linha com `papel IS NULL`. Papel já gravado é declaração —
 * do usuário ou de uma porta — e o backfill nunca discorda de uma declaração, mesmo quando o
 * movimento observado sugere outra coisa. Divergência é assunto do `participantes:auditar-papel`.
 *
 * A precedência vive em `PapelParticipante::derivar()`, e não aqui, para que o backfill e a
 * auditoria não possam divergir.
 */
class BackfillPapelParticipantes extends Command
{
    protected $signature = 'participantes:backfill-papel
        {--dry-run : Apenas relata, não altera}
        {--user= : Restringe a um user_id}';

    protected $description = 'Classifica o papel dos participantes que ainda não têm um declarado';

    public function handle(): int
    {
        $userOpt = $this->option('user');

        // `(int) 'abc'` vira 0 em silêncio: casaria com NENHUM participante e imprimiria a
        // mesma mensagem de sucesso de um run corretamente escopado sem pendência — typo de
        // operador passaria despercebido.
        if ($userOpt !== null && ! is_numeric($userOpt)) {
            $this->error("--user precisa ser um id numérico, recebido: \"{$userOpt}\".");

            return self::FAILURE;
        }

        $userId = $userOpt !== null ? (int) $userOpt : null;

        $linhas = DB::select('
            SELECT p.id,
                   EXISTS (SELECT 1 FROM processos pr WHERE pr.participante_id = p.id) AS tem_processo,
                   (
                       EXISTS (SELECT 1 FROM efd_notas n WHERE n.participante_id = p.id)
                       OR EXISTS (
                           SELECT 1 FROM xml_notas x
                            WHERE x.emit_participante_id = p.id
                               OR x.dest_participante_id = p.id
                       )
                   ) AS tem_nota
              FROM participantes p
             WHERE p.papel IS NULL
               AND (?::bigint IS NULL OR p.user_id = ?)
        ', [$userId, $userId]);

        if ($linhas === []) {
            $this->info('Nenhum participante sem papel declarado.');

            return self::SUCCESS;
        }

        $porPapel = [];
        foreach ($linhas as $linha) {
            $papel = PapelParticipante::derivar((bool) $linha->tem_processo, (bool) $linha->tem_nota);
            $porPapel[$papel][] = (int) $linha->id;
        }

        $seco = (bool) $this->option('dry-run');

        foreach ($porPapel as $papel => $ids) {
            if (! $seco) {
                // Em blocos: a base de produção tem centenas de linhas hoje, mas o volume que a
                // advocacia projeta é de dezenas de milhares — um IN gigante não escala.
                foreach (array_chunk($ids, 500) as $bloco) {
                    DB::table('participantes')->whereIn('id', $bloco)->update(['papel' => $papel]);
                }
            }

            $this->line(sprintf(
                '%s%s: %d',
                $seco ? '[dry-run] ' : '',
                PapelParticipante::rotulo($papel),
                count($ids)
            ));
        }

        $this->info(($seco ? '[dry-run] ' : '').'Total: '.count($linhas));

        return self::SUCCESS;
    }
}
