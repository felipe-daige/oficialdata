<?php

namespace App\Console\Commands;

use App\Support\PapelParticipante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Confere o papel DECLARADO contra o movimento OBSERVADO. Reporta, nunca corrige.
 *
 * O declarado é o modelo escolhido em F2 justamente porque derivar custa `EXISTS` em três tabelas
 * por linha em toda listagem. O preço do declarado é o drift, e o remédio do drift é torná-lo
 * VISÍVEL — não corrigi-lo em silêncio, que reintroduziria o derivado pela porta dos fundos e
 * apagaria declarações legítimas do usuário. Mesmo padrão de `efd:auditar-itens-catalogo`.
 *
 * Dois achados, de gravidades diferentes:
 *  - `divergente`: a precedência aponta outro papel. A declaração contradiz o observado.
 *  - `multiplo`:   a declaração está certa pela precedência, mas o participante carrega mais de um
 *                  fato (nota E processo). Não é erro — é o caso que a precedência resolve, e o
 *                  usuário merece saber que existe.
 */
class AuditarPapelParticipantes extends Command
{
    protected $signature = 'participantes:auditar-papel {--user= : Restringe a um user_id}';

    protected $description = 'Reporta divergência entre o papel declarado e o movimento observado (não corrige)';

    public function handle(): int
    {
        $userOpt = $this->option('user');

        // Mesmo guard do BackfillPapelParticipantes: `(int) 'abc'` vira 0 em silêncio e imprime
        // a mesma mensagem tranquilizadora de "sem divergência" de um run corretamente escopado.
        if ($userOpt !== null && ! is_numeric($userOpt)) {
            $this->error("--user precisa ser um id numérico, recebido: \"{$userOpt}\".");

            return self::FAILURE;
        }

        $userId = $userOpt !== null ? (int) $userOpt : null;
        $achados = $this->auditar($userId);

        if ($achados === []) {
            $this->info('✅ Nenhuma divergência entre papel declarado e movimento observado.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Documento', 'Declarado', 'Observado', 'Nota', 'Processo', 'Achado'],
            array_map(fn (array $a) => [
                $a['id'],
                $a['documento'],
                PapelParticipante::rotulo($a['declarado']),
                PapelParticipante::rotulo($a['observado']),
                $a['tem_nota'] ? 'sim' : '—',
                $a['tem_processo'] ? 'sim' : '—',
                $a['tipo'] === 'divergente' ? '🔴 divergente' : 'ℹ️  múltiplo',
            ], $achados)
        );

        $divergentes = count(array_filter($achados, fn (array $a) => $a['tipo'] === 'divergente'));

        if ($divergentes > 0) {
            $this->warn("⚠️  {$divergentes} participante(s) com papel que contraria o movimento observado.");
            $this->line('Nada foi alterado: papel é DECLARADO. Corrigir é decisão de quem cadastrou.');
        } else {
            $this->info('Nenhuma divergência dura — só participantes que carregam mais de um fato.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{id:int, documento:string, declarado:string, observado:string, tem_nota:bool, tem_processo:bool, tipo:string}>
     */
    public function auditar(?int $userId = null): array
    {
        $linhas = DB::select('
            SELECT p.id,
                   p.documento,
                   p.papel AS declarado,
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
             WHERE p.papel IS NOT NULL
               AND (?::bigint IS NULL OR p.user_id = ?)
             ORDER BY p.id
        ', [$userId, $userId]);

        $achados = [];

        foreach ($linhas as $linha) {
            $temNota = (bool) $linha->tem_nota;
            $temProcesso = (bool) $linha->tem_processo;
            $observado = PapelParticipante::derivar($temProcesso, $temNota);

            $tipo = match (true) {
                $observado !== $linha->declarado => 'divergente',
                $temNota && $temProcesso => 'multiplo',
                default => null,
            };

            if ($tipo === null) {
                continue;
            }

            $achados[] = [
                'id' => (int) $linha->id,
                'documento' => (string) $linha->documento,
                'declarado' => (string) $linha->declarado,
                'observado' => $observado,
                'tem_nota' => $temNota,
                'tem_processo' => $temProcesso,
                'tipo' => $tipo,
            ];
        }

        return $achados;
    }
}
