<?php

namespace App\Services\Dashboard;

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\AgendaPrazos;
use App\Services\Monitoramento\ClassificadorMovimentacao;
use App\Services\SaldoService;
use App\Support\Monitoramento\TribunalCnj;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Painel do dashboard na visão ADVOGADO.
 *
 * Irmão do `DashboardDataService::cockpit()` (visão contador), não uma variação dele: as duas
 * visões respondem perguntas diferentes e por isso não compartilham KPI nenhum além do saldo.
 * O contador abre o painel para saber o que a carteira fiscal movimentou; o advogado abre para
 * saber o que vence e o que se mexeu — volume de notas não é resposta para nenhuma das duas.
 *
 * Toda a leitura é do acervo que o usuário já paga (processos monitorados, agenda de prazos,
 * vigilância). Nada aqui dispara consulta nova nem cobra crédito.
 */
class PainelAdvogadoService
{
    /** Janela do card de movimentações. Curta de propósito: o painel é "o que mudou agora". */
    public const DIAS_MOVIMENTACAO = 14;

    /** Teto de linhas por card — o painel é resumo, a tela do produto é a lista completa. */
    private const LIMITE_LISTA = 6;

    public function __construct(
        protected SaldoService $saldoService,
        protected AgendaPrazos $agenda,
        protected ClassificadorMovimentacao $classificador,
    ) {}

    /** @return array<string,mixed> */
    public function montar(int $userId, User $user): array
    {
        // rescue por bloco, mesmo contrato do cockpit: card que falha vira card vazio, não
        // dashboard em branco.
        $bloco = fn (callable $fn, $fallback) => rescue($fn, $fallback, report: false);

        $compromissos = $bloco(fn () => $this->agenda->montar($userId), collect());
        $resumoAgenda = $bloco(fn () => $this->agenda->resumo($compromissos), [
            'proximo' => null, 'em_curso' => 0, 'esta_semana' => 0, 'em_30_dias' => 0, 'audiencias' => 0,
        ]);

        return [
            'kpis' => $bloco(fn () => $this->kpis($userId, $user, $resumoAgenda), [
                'prazos' => ['esta_semana' => 0, 'em_30_dias' => 0, 'proximo' => null],
                'processos' => ['monitorados' => 0, 'acervo' => 0],
                'saldo' => ['disponivel' => 0.0, 'vigilancias' => 0],
            ]),
            'agenda' => $bloco(fn () => $this->agendaResumida($compromissos), []),
            'movimentacoes' => $bloco(fn () => $this->movimentacoes($userId), []),
            'vigilancias' => $bloco(fn () => $this->vigilancias($userId), []),
            'triagem' => $bloco(fn () => $this->triagem($userId, $compromissos), []),
            'meta' => [
                'dias_movimentacao' => self::DIAS_MOVIMENTACAO,
                'em_curso' => (int) ($resumoAgenda['em_curso'] ?? 0),
            ],
        ];
    }

    /**
     * @param  array<string,mixed>  $resumoAgenda
     * @return array<string,mixed>
     */
    private function kpis(int $userId, User $user, array $resumoAgenda): array
    {
        $proximo = $resumoAgenda['proximo'] ?? null;

        return [
            'prazos' => [
                'esta_semana' => (int) ($resumoAgenda['esta_semana'] ?? 0),
                'em_30_dias' => (int) ($resumoAgenda['em_30_dias'] ?? 0),
                'proximo' => $proximo ? [
                    'data' => $proximo['data']->format('d/m'),
                    'parte' => $proximo['parte'],
                ] : null,
            ],
            'processos' => [
                'monitorados' => Processo::where('user_id', $userId)->where('monitorado', true)->count(),
                'acervo' => Processo::where('user_id', $userId)->count(),
            ],
            'saldo' => [
                'disponivel' => (float) $this->saldoService->getBalance($user),
                'vigilancias' => VigilanciaParte::where('user_id', $userId)
                    ->where('status', VigilanciaParte::STATUS_ATIVA)
                    ->count(),
            ],
        ];
    }

    /**
     * Os próximos compromissos, já achatados para a view.
     *
     * Só o que ainda vai acontecer: o que já começou tem card próprio em /app/prazos e ocuparia
     * aqui a linha do compromisso que o usuário abriu o painel para ver.
     *
     * @param  Collection<int,array<string,mixed>>  $compromissos
     * @return array<int,array<string,mixed>>
     */
    private function agendaResumida(Collection $compromissos): array
    {
        $hoje = now()->startOfDay();

        return $compromissos
            ->filter(fn (array $c) => $c['data']->gte($hoje))
            ->take(self::LIMITE_LISTA)
            ->map(fn (array $c) => [
                'data' => $c['data']->format('d/m'),
                'dias' => (int) $hoje->diffInDays($c['data'], false),
                'titulo' => $c['acao'] ?? $c['titulo'],
                'parte' => $c['parte'],
                'processo' => $c['processo'],
                'cor' => $c['cor'],
                'monitorado' => (bool) $c['monitorado'],
                'url' => route('app.processos.show', $c['processo_id']),
            ])
            ->values()
            ->all();
    }

    /**
     * Movimentações que mereceram atenção na janela — CRÍTICO e RELEVANTE, nunca RUÍDO.
     *
     * O tier é a classificação que o produto já aplica no digest; repetir aqui um filtro por
     * texto criaria uma segunda régua de relevância para o mesmo evento.
     *
     * @return array<int,array<string,mixed>>
     */
    private function movimentacoes(int $userId): array
    {
        return ProcessoMovimentacao::query()
            ->join('processos', 'processos.id', '=', 'processo_movimentacoes.processo_id')
            ->where('processos.user_id', $userId)
            // Join cru não passa pelo scope global de `Processo`: processo arquivado/excluído sai.
            ->whereNull('processos.arquivado_em')
            ->whereIn('processo_movimentacoes.tier', [
                ProcessoMovimentacao::TIER_CRITICO,
                ProcessoMovimentacao::TIER_RELEVANTE,
            ])
            ->where('processo_movimentacoes.data', '>=', now()->subDays(self::DIAS_MOVIMENTACAO)->toDateString())
            ->orderByDesc('processo_movimentacoes.data')
            ->orderByDesc('processo_movimentacoes.id')
            ->limit(self::LIMITE_LISTA)
            ->get([
                'processo_movimentacoes.id',
                'processo_movimentacoes.processo_id',
                'processo_movimentacoes.data',
                'processo_movimentacoes.texto',
                'processo_movimentacoes.tier',
                'processo_movimentacoes.rotulo',
                'processos.numero_formatado',
                'processos.numero_cnj',
                'processos.tribunal',
            ])
            ->map(fn ($m) => [
                'data' => $m->data?->format('d/m'),
                // `rotulo` é chave de classificação (minúscula, sem acento) e ficava na tela como
                // português quebrado. `titulo()` faz o MESMO corte preservando caixa e acentuação.
                'texto' => $this->classificador->titulo((string) $m->texto)
                    ?: mb_strimwidth((string) $m->texto, 0, 120, '…'),
                'critica' => $m->tier === ProcessoMovimentacao::TIER_CRITICO,
                'processo' => $m->numero_formatado ?: $m->numero_cnj,
                'tribunal' => $m->tribunal,
                'url' => route('app.processos.show', $m->processo_id),
            ])
            ->all();
    }

    /**
     * Vigilâncias ativas agrupadas POR PARTE, com os tribunais/graus dentro.
     *
     * A assinatura é por tribunal E grau — é a unidade de cobrança (no TJSP, 1º e 2º grau são
     * acervos e chamadas separadas). Listar uma linha por assinatura fazia a MESMA parte ocupar
     * três cards do painel e empurrar as outras para fora do limite; a pergunta do card é "quem
     * está sendo vigiado", não "quantas chamadas eu assinei". Mesmo agrupamento de /app/vigilancia
     * (resources/views/autenticado/processos/vigilancia.blade.php), que já resolvia assim.
     *
     * @return array<int,array<string,mixed>>
     */
    private function vigilancias(int $userId): array
    {
        $ativas = VigilanciaParte::with(['participante:id,razao_social,nome_fantasia,documento', 'cliente:id,razao_social,nome,documento'])
            ->where('user_id', $userId)
            ->where('status', VigilanciaParte::STATUS_ATIVA)
            ->orderBy('proxima_varredura_em')
            ->get();

        return $ativas
            // Chave pelo VÍNCULO (cliente/participante) e não pelo documento: parte sem cadastro
            // não tem documento, e agrupar tudo o que é nulo fundiria partes distintas numa linha.
            ->groupBy(fn (VigilanciaParte $v) => $v->cliente_id
                ? 'c'.$v->cliente_id
                : ($v->participante_id ? 'p'.$v->participante_id : 'v'.$v->id))
            ->map(function ($grupo) {
                /** @var VigilanciaParte $primeira */
                $primeira = $grupo->first();

                $tribunais = $grupo
                    ->map(fn (VigilanciaParte $v) => [
                        'rotulo' => TribunalCnj::sigla($v->tribunal).' - '.$v->grau.'º grau',
                        'proxima' => $v->proxima_varredura_em?->format('d/m'),
                    ])
                    ->sortBy('rotulo')
                    ->values()
                    ->all();

                return [
                    'parte' => $primeira->cliente?->razao_social
                        ?: ($primeira->cliente?->nome
                            ?: ($primeira->participante?->razao_social
                                ?: ($primeira->participante?->nome_fantasia
                                    ?: ($primeira->participante?->documento ?: 'Parte sem cadastro')))),
                    'tribunais' => $tribunais,
                    // A próxima varredura da PARTE é a mais cedo entre as assinaturas dela.
                    'proxima' => $grupo
                        ->filter(fn (VigilanciaParte $v) => $v->proxima_varredura_em !== null)
                        ->min(fn (VigilanciaParte $v) => $v->proxima_varredura_em->timestamp),
                    'varreduras' => (int) $grupo->sum('varreduras_total'),
                ];
            })
            ->map(fn (array $linha) => [
                ...$linha,
                'proxima' => $linha['proxima'] ? Carbon::createFromTimestamp($linha['proxima'])->format('d/m') : null,
            ])
            ->sortBy(fn (array $linha) => $linha['parte'])
            ->take(self::LIMITE_LISTA)
            ->values()
            ->all();
    }

    /**
     * "Precisa de atenção" da visão advogado. Mesmo shape do cockpit (label/count/hex/url) — a
     * view do card é compartilhada, então divergir no shape quebraria as duas visões de uma vez.
     *
     * @param  Collection<int,array<string,mixed>>  $compromissos
     * @return array<int,array<string,mixed>>
     */
    private function triagem(int $userId, Collection $compromissos): array
    {
        $hoje = now()->startOfDay();

        // Processos DISTINTOS com compromisso e sem monitoramento: é lacuna de cobertura, e
        // contar item inflaria o número (mesma regra do PrazosController).
        $descobertos = $compromissos
            ->reject(fn (array $c) => $c['monitorado'])
            ->pluck('processo_id')
            ->unique()
            ->count();

        $vencendo = $compromissos
            ->filter(fn (array $c) => $c['data']->gte($hoje) && $c['data']->lte($hoje->copy()->addDays(7)))
            ->count();

        $pausadas = VigilanciaParte::where('user_id', $userId)
            ->where('status', VigilanciaParte::STATUS_PAUSADA)
            ->count();

        // Monitoramento pausado por falta de saldo ou erro da fonte: o processo continua no
        // acervo e PARECE coberto no menu, mas nenhuma varredura roda.
        $monitoramentoPausado = Processo::where('user_id', $userId)
            ->where('monitorado', true)
            ->whereNotNull('monitoramento_pausado_motivo')
            ->count();

        return [
            ['chave' => 'prazos_7d', 'label' => 'Prazos nos próximos 7 dias', 'count' => $vencendo, 'hex' => '#dc2626', 'url' => '/app/prazos'],
            ['chave' => 'descobertos', 'label' => 'Processos com prazo e sem monitoramento', 'count' => $descobertos, 'hex' => '#b45309', 'url' => '/app/processos'],
            ['chave' => 'monitoramento_pausado', 'label' => 'Monitoramentos pausados', 'count' => $monitoramentoPausado, 'hex' => '#b45309', 'url' => '/app/processos'],
            ['chave' => 'vigilancias_pausadas', 'label' => 'Vigilâncias pausadas', 'count' => $pausadas, 'hex' => '#ca8a04', 'url' => '/app/vigilancia'],
        ];
    }
}
