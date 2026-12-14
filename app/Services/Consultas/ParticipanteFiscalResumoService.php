<?php

namespace App\Services\Consultas;

use App\Models\ConsultaResultado;
use App\Models\ParticipanteScore;
use App\Support\CertidaoBadge;
use App\Support\Documento;
use Illuminate\Support\Facades\DB;

/**
 * Regularidade (CND Federal) dos participantes e clientes, lida de `participante_scores`, para
 * listas e filtros. O nome é histórico: a movimentação em notas fiscais que este serviço também
 * resumia saiu com a área fiscal em 10/12/2026.
 */
class ParticipanteFiscalResumoService
{
    /**
     * Classificação de regularidade por participante, pra filtrar a lista. Base = CND Federal
     * via CertidaoBadge (canônico: 611/indeterminado tem precedência). Participante sem CND
     * Federal avaliada fica ausente do retorno (o caller trata como "não consultado").
     *
     * FONTE ÚNICA (2026-07-04): lê de `participante_scores.dados_consultados` — a projeção
     * canônica (mesclada) das consultas, MESMA fonte do Score, Alertas e Cruzamentos. Antes lia
     * o último `consulta_resultados` cru, que perdia a certidão anterior quando a última consulta
     * era só-cadastral (divergência com o score, que preserva). Ver docs/produtos/score-risco/alertas/README.md.
     *
     * @return array<int, string> [participante_id => 'regular'|'irregular'|'indeterminada']
     */
    public function regularidadePorParticipante(int $userId): array
    {
        $scores = ParticipanteScore::where('user_id', $userId)
            ->whereNotNull('participante_id')
            ->get(['participante_id', 'dados_consultados']);

        $out = [];
        foreach ($scores as $score) {
            $cnd = ($score->dados_consultados ?? [])['cnd_federal'] ?? null;
            if ($cnd === null) {
                continue;
            }
            $classe = CertidaoBadge::classificar($cnd, true);
            // Regular/Irregular explícitos; qualquer outro rótulo (Indeterminada,
            // Indisponível, Não encontrada, 611) cai em "indeterminada" — bucket
            // de triagem "precisa olhar".
            $out[(int) $score->participante_id] = match ($classe['label']) {
                'Regular' => 'regular',
                'Irregular' => 'irregular',
                default => 'indeterminada',
            };
        }

        return $out;
    }

    /**
     * Mapa por DOCUMENTO (normalizado) da regularidade e última consulta, para
     * filtrar a lista de CLIENTES (empresas do usuário) pela consulta do
     * participante de mesmo documento.
     *
     * @return array{
     *     consultados: array<string, true>,
     *     porRegularidade: array<string, array<string, true>>,
     *     ultimaPorDoc: array<string, \Illuminate\Support\Carbon>
     * }
     */
    public function mapaRegularidadeCliente(int $userId): array
    {
        $pidToDoc = \App\Models\Participante::where('user_id', $userId)
            ->get(['id', 'documento'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => Documento::normalizar((string) $p->documento)])
            ->filter()
            ->all();

        $consultados = [];
        $porRegularidade = [];
        foreach ($this->regularidadePorParticipante($userId) as $pid => $classe) {
            $doc = $pidToDoc[$pid] ?? null;
            if ($doc) {
                $consultados[$doc] = true;
                $porRegularidade[$classe][$doc] = true;
            }
        }

        $ultimaPorDoc = [];
        ConsultaResultado::query()
            ->whereIn('participante_id', array_keys($pidToDoc))
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->orderBy('consultado_em', 'desc')
            ->get(['participante_id', 'consultado_em'])
            ->each(function ($res) use (&$ultimaPorDoc, $pidToDoc) {
                $doc = $pidToDoc[(int) $res->participante_id] ?? null;
                if ($doc && ! isset($ultimaPorDoc[$doc]) && $res->consultado_em) {
                    $ultimaPorDoc[$doc] = $res->consultado_em;
                }
            });

        return [
            'consultados' => $consultados,
            'porRegularidade' => $porRegularidade,
            'ultimaPorDoc' => $ultimaPorDoc,
        ];
    }

    /**
     * Aplica os filtros de regularidade/status de consulta a uma query de Cliente,
     * comparando pelo documento normalizado. `$mapa` vem de mapaRegularidadeCliente().
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  array{consultados: array, porRegularidade: array, ultimaPorDoc: array}  $mapa
     */
    public function aplicarFiltroRegularidadeCliente($query, ?string $regularidade, ?string $statusConsulta, array $mapa): void
    {
        $docNorm = DB::raw(Documento::sqlChave('documento'));

        if ($regularidade !== null) {
            if ($regularidade === 'nao_consultado') {
                $query->whereNotIn($docNorm, array_keys($mapa['consultados']));
            } else {
                $query->whereIn($docNorm, array_keys($mapa['porRegularidade'][$regularidade] ?? []));
            }
        }

        if ($statusConsulta !== null) {
            if ($statusConsulta === 'nunca') {
                $query->whereNotIn($docNorm, array_keys($mapa['ultimaPorDoc']));
            } else {
                $corte = now()->subDays(30);
                $alvo = [];
                foreach ($mapa['ultimaPorDoc'] as $doc => $consultadoEm) {
                    $recente = \Illuminate\Support\Carbon::parse($consultadoEm)->greaterThanOrEqualTo($corte);
                    if (($statusConsulta === 'recente') === $recente) {
                        $alvo[] = $doc;
                    }
                }
                $query->whereIn($docNorm, $alvo);
            }
        }
    }
}
