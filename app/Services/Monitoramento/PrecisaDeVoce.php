<?php

namespace App\Services\Monitoramento;

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A fila de trabalho do painel `/app/monitoramento`: o que exige ação do usuário AGORA.
 *
 * Por que existe (2026-08-17): o motor de monitoramento já sabia detectar tudo isto — o
 * `DiffPorFonte` compara ciclo a ciclo fonte a fonte, o `AvaliarMudancaSituacao` avisa quando a
 * certidão está para vencer, o `ExecutarMonitoramentoPendentesCommand` pausa por saldo e por
 * falhas seguidas. Só que os três desaguavam apenas em notificação: a TELA do produto continuava
 * sendo uma tabela de assinaturas com data da próxima execução, calada sobre o que mudou. O
 * cliente pagava o ciclo, o protesto aparecia, o alerta ia para o sininho e o painel mostrava
 * "ativo · próxima 15/09".
 *
 * **Nada é recalculado aqui** (memory `feedback-fonte-unica-entre-features`): a piora vem do
 * `DiffPorFonte` — o mesmo que alimenta o alerta — e a janela de validade é a constante do
 * `AvaliarMudancaSituacao`. Se a tela discordar do e-mail, o produto perde as duas superfícies.
 *
 * A ordem dos blocos é a ordem em que a informação apodrece, igual à do painel de processos
 * (`docs/produtos/monitoramento-processos/painel-precisa-de-voce.md`): piora primeiro (é fato novo
 * sobre o alvo e custa dinheiro), depois certidão vencendo (tem data), depois pausa (o produto
 * parou de olhar) e por último o que está quieto — que não é bloco, é a lista.
 */
class PrecisaDeVoce
{
    /**
     * Teto por bloco. O painel não é o histórico: quem quer a lista inteira tem
     * `/app/monitoramento/historico`, com filtro. Trinta linhas de piora aqui empurrariam a
     * certidão vencendo para fora da tela — e a que vence é a que tem data marcada.
     */
    private const TETO_POR_BLOCO = 6;

    /**
     * Só ciclos recentes entram no bloco de piora. Uma piora detectada há cinco meses não é "o que
     * precisa de você hoje": é o ESTADO do alvo, e estado vive na lista de monitorados abaixo. A
     * janela cobre a frequência mensal (30d) com folga para o atraso de um ciclo.
     */
    private const JANELA_PIORA_DIAS = 45;

    private const MOTIVO_PAUSA_LABEL = [
        'saldo' => 'sem saldo',
        'falhas' => 'falhas seguidas',
        'manual' => 'pausa manual',
        MonitoramentoAssinatura::MOTIVO_DOWNGRADE => 'pausada no downgrade de plano',
    ];

    public function __construct(private DiffPorFonte $diffPorFonte) {}

    /**
     * @param  Collection<int, MonitoramentoAssinatura>  $assinaturas  ativas + pausadas do usuário
     * @return array{
     *     pioras: list<array{assinatura_id: int, alvo_nome: string, fontes: list<string>, quando: ?string, lote_id: ?int}>,
     *     vencendo: list<array{assinatura_id: int, alvo_nome: string, data: string, rotulo: string, cor: string, vencida: bool}>,
     *     pausadas: list<array{assinatura_id: int, alvo_nome: string, motivo: ?string, motivo_label: string, sem_saldo: bool}>,
     *     totais: array{pioras: int, vencendo: int, pausadas: int},
     *     urgencia: array<int, int>,
     *     tem_acao: bool
     * }
     */
    public function montar(Collection $assinaturas, ?Carbon $agora = null): array
    {
        $agora = $agora ? $agora->copy() : Carbon::now();
        $limiteValidade = $agora->copy()->addDays(AvaliarMudancaSituacao::JANELA_VALIDADE_DIAS);
        $limitePiora = $agora->copy()->subDays(self::JANELA_PIORA_DIAS);

        $ciclos = $this->ultimosCiclosSucesso($assinaturas->pluck('id')->all());

        $pares = $ciclos->filter(fn ($par) => $par->count() === 2
            && $par->first()->consulta_lote_id && $par->last()->consulta_lote_id
            && (! $par->first()->executado_em || $par->first()->executado_em->greaterThanOrEqualTo($limitePiora)));
        $mudancas = $this->diffPorFonte->entrePares($pares);

        $pioras = [];
        $vencendo = [];
        $pausadas = [];

        foreach ($assinaturas as $assinatura) {
            $nome = $assinatura->nomeDoAlvo();

            if ($assinatura->status === 'pausado') {
                $pausadas[] = [
                    'assinatura_id' => (int) $assinatura->id,
                    'alvo_nome' => $nome,
                    'motivo' => $assinatura->pausada_motivo,
                    'motivo_label' => self::MOTIVO_PAUSA_LABEL[$assinatura->pausada_motivo] ?? 'pausada',
                    'sem_saldo' => $assinatura->pausada_motivo === 'saldo',
                ];
            }

            $doAlvo = $ciclos->get($assinatura->id) ?? collect();
            $atual = $doAlvo->first();

            if (! $atual instanceof MonitoramentoConsulta) {
                continue;
            }

            if (isset($mudancas[$assinatura->id])) {
                $fontes = array_values(array_filter(
                    $mudancas[$assinatura->id],
                    fn (array $mudanca) => $mudanca['piorou'] === true,
                ));

                if ($fontes !== []) {
                    $pioras[] = [
                        'assinatura_id' => (int) $assinatura->id,
                        'alvo_nome' => $nome,
                        'fontes' => array_map(fn (array $m) => (string) $m['titulo'], $fontes),
                        'quando' => $atual->executado_em?->format('d/m/Y'),
                        'lote_id' => $atual->consulta_lote_id ? (int) $atual->consulta_lote_id : null,
                    ];
                }
            }

            if ($atual->proxima_validade && $atual->proxima_validade->lte($limiteValidade)) {
                $vencendo[] = [
                    'assinatura_id' => (int) $assinatura->id,
                    'alvo_nome' => $nome,
                    'data' => $atual->proxima_validade->format('d/m/Y'),
                    'ordem' => $atual->proxima_validade->getTimestamp(),
                ] + $this->validade($atual->proxima_validade, $agora);
            }
        }

        // Mais fontes pioradas primeiro: entre "protesto e CADIN mudaram" e "só o CADIN mudou", a
        // primeira linha tem que ser a que mudou mais.
        usort($pioras, fn (array $a, array $b) => (count($b['fontes']) <=> count($a['fontes']))
            ?: strcmp($a['alvo_nome'], $b['alvo_nome']));

        // O que vence antes (e o que já venceu) primeiro — aqui a ordem é literalmente a data.
        usort($vencendo, fn (array $a, array $b) => ($a['ordem'] <=> $b['ordem'])
            ?: strcmp($a['alvo_nome'], $b['alvo_nome']));
        $vencendo = array_map(function (array $item) {
            unset($item['ordem']); // chave de ordenação, não dado da linha

            return $item;
        }, $vencendo);

        // Sem saldo na frente: é a única pausa que o usuário resolve sozinho em um clique, e a
        // única que vai voltar a acontecer amanhã se ele não resolver.
        usort($pausadas, fn (array $a, array $b) => (((int) $b['sem_saldo']) <=> ((int) $a['sem_saldo']))
            ?: strcmp($a['alvo_nome'], $b['alvo_nome']));

        return [
            'pioras' => array_slice($pioras, 0, self::TETO_POR_BLOCO),
            'vencendo' => array_slice($vencendo, 0, self::TETO_POR_BLOCO),
            'pausadas' => array_slice($pausadas, 0, self::TETO_POR_BLOCO),
            'totais' => [
                'pioras' => count($pioras),
                'vencendo' => count($vencendo),
                'pausadas' => count($pausadas),
            ],
            'urgencia' => $this->urgencia($pioras, $vencendo, $pausadas),
            'tem_acao' => $pioras !== [] || $vencendo !== [] || $pausadas !== [],
        ];
    }

    /**
     * Rank de urgência por assinatura, para a lista de monitorados abaixo abrir na MESMA ordem dos
     * blocos. Sem isto o painel diria "a Alfa piorou" no topo e mostraria a Alfa na 14ª linha da
     * tabela, ordenada por data de criação — o usuário teria de procurar o que a tela acabou de
     * apontar. 3 = quieto, que é o resto.
     *
     * @return array<int, int>
     */
    private function urgencia(array $pioras, array $vencendo, array $pausadas): array
    {
        $rank = [];
        foreach ([$pausadas, $vencendo, $pioras] as $peso => $bloco) {
            foreach ($bloco as $item) {
                $rank[$item['assinatura_id']] = 2 - $peso;
            }
        }

        return $rank;
    }

    /**
     * Os dois últimos ciclos de SUCESSO de cada assinatura, em uma consulta só.
     *
     * Uma query por assinatura era o caminho óbvio e é o que a tela já fazia para a "última
     * execução"; com o diff seriam mais duas por assinatura, e uma carteira de 300 monitorados
     * abriria o painel com ~900 consultas. `row_number()` resolve no banco.
     *
     * Só `sucesso` porque é o que o `AvaliarMudancaSituacao` compara: ciclo com erro foi estornado
     * e não diz nada sobre o alvo.
     *
     * @param  list<int>  $assinaturaIds
     * @return Collection<int, Collection<int, MonitoramentoConsulta>>
     */
    private function ultimosCiclosSucesso(array $assinaturaIds): Collection
    {
        if ($assinaturaIds === []) {
            return collect();
        }

        $sub = MonitoramentoConsulta::query()
            ->select(['id', 'assinatura_id', 'consulta_lote_id', 'executado_em', 'proxima_validade'])
            ->selectRaw('row_number() over (partition by assinatura_id order by id desc) as rn')
            ->whereIn('assinatura_id', $assinaturaIds)
            ->where('status', 'sucesso');

        return MonitoramentoConsulta::query()
            ->fromSub($sub, 'ciclos')
            ->where('rn', '<=', 2)
            ->orderByDesc('id')
            ->get()
            ->groupBy('assinatura_id');
    }

    /**
     * Vocabulário da validade da certidão.
     *
     * ⚠️ NÃO usa `App\Support\PrazoRelativo`: aquele mede a distância até o INÍCIO de um prazo
     * processual e o próprio docblock dele proíbe que suas palavras sugiram vencimento. Aqui o
     * fato é vencimento mesmo — certidão vence, e dizer "há 3 dias" no lugar de "venceu há 3 dias"
     * seria omitir a única informação da linha.
     *
     * @return array{rotulo: string, cor: string, vencida: bool, dias: int}
     */
    private function validade(Carbon $data, Carbon $agora): array
    {
        $dia = $data->copy()->startOfDay();
        $hoje = $agora->copy()->startOfDay();

        // `abs` explícito: `diffInDays` do Carbon 3 devolve float COM SINAL.
        $dias = (int) abs($dia->diffInDays($hoje));
        $vencida = $dia->lessThan($hoje);

        return [
            'vencida' => $vencida,
            'dias' => $dias,
            'rotulo' => match (true) {
                $vencida && $dias === 1 => 'venceu ontem',
                $vencida => 'venceu há '.$dias.' dias',
                $dias === 0 => 'vence hoje',
                $dias === 1 => 'vence amanhã',
                default => 'vence em '.$dias.' dias',
            },
            'cor' => $vencida ? '#b91c1c' : ($dias <= 7 ? '#b45309' : '#6b7280'),
        ];
    }
}
