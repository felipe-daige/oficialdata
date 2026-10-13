<?php

namespace App\Services\Participantes;

use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Services\Consultas\Fiscal\TopMovimentacaoQuery;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Risk\RiscoCreditoCpfService;
use App\Services\RiskScoreService;
use App\Support\HoraBr;

/**
 * Monta o payload único do dossiê do participante: consulta (certidões) + score
 * + movimentações EFD. Sem efeitos colaterais — tudo derivado.
 */
final class DossieParticipanteBuilder
{
    public function __construct(
        private ParticipanteMovimentacaoService $movimentacao,
        private ResultadoDetalhePresenter $presenter,
        private TopMovimentacaoQuery $top,
        private RiskScoreService $risk,
        private RiscoCreditoCpfService $riscoCpf,
    ) {}

    public function montar(Participante $p): array
    {
        $ultima = ConsultaResultado::where('participante_id', $p->id)
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->with('lote.plano')
            ->orderByDesc('consultado_em')
            ->first();

        // Consolida com o histórico acumulado (participante_scores.dados_consultados): a
        // última consulta pode ser parcial (só cadastro / fonte com falha na integração) e
        // não pode esconder certidão válida de consulta anterior nem rebaixar o score a
        // 'inconclusivo' — mesma semântica do merge de RiskScoreService::persistirScore.
        // Mutação só em memória ($ultima não é salvo; o builder segue sem efeitos colaterais).
        $historico = ParticipanteScore::where('participante_id', $p->id)->first()?->dados_consultados;
        if ($ultima && is_array($historico) && $historico !== []) {
            $ultima->resultado_dados = array_merge($historico, (array) $ultima->resultado_dados);
        }

        $consulta = [
            'tem' => (bool) $ultima,
            'qsa' => $ultima?->resultado_dados['qsa'] ?? null,
            'aplicavel' => ! $p->is_cpf,
            'resumo' => $ultima ? $this->presenter->resumoTextual($ultima) : null,
            // Passa as certidões que o PLANO desta consulta realmente incluiu → fonte pedida mas
            // sem retorno vira card de erro; fonte fora do plano não aparece como erro falso.
            'blocos' => $ultima ? $this->presenter->blocos($ultima, $this->presenter->esperadasDoResultado($ultima)) : [],
            'consultado_em' => $ultima?->consultado_em?->format('d/m/Y H:i'),
        ];

        if ($p->is_cpf) {
            $consulta = [
                'tem' => false,
                'aplicavel' => false,
                'resumo' => null,
                'blocos' => [],
                'consultado_em' => null,
            ];
        }

        $movimentacao = [
            'kpis' => $this->movimentacao->kpis($p),
            'por_competencia' => $this->movimentacao->porCompetencia($p),
            'por_cfop' => $this->movimentacao->porCfop($p),
            'por_cst' => $this->movimentacao->porCst($p),
            'impostos' => $this->movimentacao->impostos($p),
        ];

        $score = $p->is_cpf
            ? $this->riscoCpf->avaliar($p, $movimentacao['kpis'])
            : ($ultima
                ? $ultima->calcularScore()
                : ['tipo' => 'fiscal_cnpj', 'scores' => [], 'score_total' => null, 'classificacao' => 'nao_avaliado']);

        if (! $p->is_cpf) {
            $score['detalhamento'] = $this->risk->detalhar($score['scores'] ?? []);
        }

        return [
            'participante' => $p,
            'gerado_em' => HoraBr::agora(),
            'consulta' => $consulta,
            'score' => $score,
            'movimentacao' => $movimentacao,
            'top_produtos' => $this->top->produtos($p->user_id, 'participante_id', [$p->id], 10)[$p->id] ?? [],
            'top_cfops' => $this->top->cfops($p->user_id, 'participante_id', [$p->id], 10)[$p->id] ?? [],
        ];
    }
}
