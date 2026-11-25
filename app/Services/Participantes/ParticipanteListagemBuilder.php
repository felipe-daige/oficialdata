<?php

namespace App\Services\Participantes;

use App\Models\Participante;
use App\Services\Consultas\ParticipanteFiscalResumoService;
use App\Support\HoraBr;
use Illuminate\Support\Carbon;

/**
 * Monta o panorama tabular ("de uma folha") dos participantes para o PDF de listagem.
 * Espelha o `ClienteListagemBuilder`, mas o volume vem de `resumoMovimentacao` — a fonte
 * única do papel/valor/qtd por participante (dedup P1 escopado via `dedupParticipanteSql`,
 * o mesmo número da ficha/dossiê/Score de Risco). Escopo sempre por `user_id`.
 */
final class ParticipanteListagemBuilder
{
    private const REGULARIDADE_LABEL = [
        'regular' => 'Regular',
        'irregular' => 'Irregular',
        'indeterminada' => 'Indeterminada',
    ];

    private const RELACAO_LABEL = [
        'fornecedor' => 'Fornecedor',
        'cliente' => 'Cliente',
        'ambos' => 'Ambos',
    ];

    public function __construct(private ParticipanteFiscalResumoService $resumo) {}

    /**
     * @param  array<int,int|string>  $ids  participantes selecionados (filtrados por user_id)
     * @return array{participantes:array<int,array<string,mixed>>,total:int,total_movimentado:float,gerado_em:string}|null
     */
    public function montar(int $userId, array $ids): ?array
    {
        $idsLimpos = collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($idsLimpos->isEmpty()) {
            return null;
        }

        $participantes = Participante::where('user_id', $userId)
            ->excludingEmpresaPropria()
            ->whereIn('id', $idsLimpos)
            ->orderByRaw("COALESCE(razao_social, '') asc")
            ->get();

        if ($participantes->isEmpty()) {
            return null;
        }

        // Fonte única: papel + valor + qtd por participante (dedup P1 escopado).
        $resumoMov = $this->resumo->resumoMovimentacao($userId);
        // Fonte única de regularidade (CertidaoBadge por trás).
        $regularidadeMap = $this->resumo->regularidadePorParticipante($userId);

        $linhas = $participantes->map(function (Participante $p) use ($resumoMov, $regularidadeMap) {
            $mov = $resumoMov[$p->id] ?? null;
            $classe = $regularidadeMap[$p->id] ?? null;
            // Chave `papel` do resumo é a RELAÇÃO fiscal derivada das notas (fornecedor/cliente/
            // ambos) — nada a ver com a coluna `papel` do Model (papel DECLARADO na carteira,
            // F2). Renomeado pra `relacao`/`relacao_classe` aqui para não recriar em export a
            // mesma colisão de nome que `relacao_badge_*` já corrigiu na tela.
            $relacao = $mov['papel'] ?? null;

            return [
                'nome' => $p->razao_social ?: '-',
                'documento' => $p->documento_formatado,
                'uf' => $p->uf ?: '-',
                'situacao' => $p->situacao_cadastral ?: '-',
                'regime' => $p->regime_tributario ?: '-',
                'relacao' => $relacao ? (self::RELACAO_LABEL[$relacao] ?? ucfirst($relacao)) : 'Sem movimentação',
                'relacao_classe' => $relacao ?? 'sem_movimentacao',
                'movimentado' => (float) ($mov['valor'] ?? 0),
                'notas' => (int) ($mov['qtd'] ?? 0),
                // CPF não é consultável como PJ → não é "não consultado", é pessoa física.
                'regularidade' => $classe
                    ? (self::REGULARIDADE_LABEL[$classe] ?? ucfirst($classe))
                    : \App\Support\Documento::rotuloSemConsulta($p->documento, 'Não consultado'),
                'regularidade_classe' => $classe ?? ($p->is_cpf ? \App\Support\Documento::CLASSE_CPF : 'nao_consultado'),
                'ultima_consulta' => $p->ultima_consulta_em ? Carbon::parse($p->ultima_consulta_em)->format('d/m/Y') : null,
            ];
        })->all();

        return [
            'participantes' => $linhas,
            'total' => count($linhas),
            'total_movimentado' => (float) collect($linhas)->sum('movimentado'),
            'gerado_em' => HoraBr::agora(),
        ];
    }
}
