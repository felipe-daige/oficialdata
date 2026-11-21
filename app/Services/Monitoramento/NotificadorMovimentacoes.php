<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Services\AlertaCentralService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Converte movimentações recém-detectadas em alerta, aplicando as regras de ruído da spec
 * (docs/produtos/monitoramento-processos/filtro-movimentacoes.md).
 *
 * O gatilho é o DIFF, nunca "as 5 últimas": a mediana do span das 5 é de 72 dias, então notificar
 * a janela inteira faria um processo parado mandar as mesmas 5 movimentações todo dia — 30 e-mails
 * idênticos por mês. Canal silenciado é prazo perdido, então a regra que parece generosa é a que
 * destrói o produto.
 *
 * O CONTEÚDO continua sendo as 5, com as novas destacadas — isso é papel da view, custa zero
 * (já vieram na mesma resposta) e é o que deixa o advogado ler a novidade em contexto.
 *
 * **Granularidade: um alerta por PROCESSO.** É o que torna o card acionável (clicar leva à
 * timeline daquele processo) e o que impede a colisão de dedup entre processos irmãos — ver
 * `dedup_extra` abaixo. A agregação "um e-mail por cliente por dia" é papel do digest, não deste
 * serviço; enquanto o digest não existir, cada processo CRÍTICO gera seu próprio e-mail.
 */
class NotificadorMovimentacoes
{
    public function __construct(
        private AlertaCentralService $alertas,
        private AgendarAvisosProcessuais $avisosPersonalizados,
    ) {}

    /**
     * Notifica o que foi detectado e ainda não avisado, de UM processo.
     *
     * @return int quantas movimentações foram efetivamente notificadas (após agrupamento)
     */
    public function notificarProcesso(Processo $processo): int
    {
        $pendentes = $processo->movimentacoes()
            ->novas()
            ->whereNull('notificada_em')
            // RUÍDO nunca notifica — 47% do corpus. Fica na timeline e sai da fila marcado.
            ->where('tier', '!=', ProcessoMovimentacao::TIER_RUIDO)
            ->get();

        $ruidoPendente = $processo->movimentacoes()
            ->whereNull('notificada_em')
            ->where('tier', ProcessoMovimentacao::TIER_RUIDO)
            ->get();

        // Ruído sai da fila sem gerar aviso: se ficasse pendente, seria reavaliado em toda
        // varredura e a fila cresceria para sempre.
        $this->marcarNotificadas($ruidoPendente);

        if ($pendentes->isEmpty()) {
            return 0;
        }

        $agrupadas = $this->agruparPorAto($pendentes);
        $criticas = $agrupadas->where('tier', ProcessoMovimentacao::TIER_CRITICO);

        $avisosAtivos = $this->avisosPersonalizados->ativoPara($processo->user);
        $registrar = function () use ($processo, $agrupadas, $criticas, $pendentes, $avisosAtivos) {
            $alerta = $this->alertas->registrarAlertaMonitoramento([
                'user_id' => $processo->user_id,
                'tipo' => $criticas->isNotEmpty() ? 'processo_movimentado' : 'processo_movimentado_informativo',
                // Só o CRÍTICO acorda. O RELEVANTE entra como baixa e é consumido pelo digest.
                'severidade' => $criticas->isNotEmpty() ? 'alta' : 'baixa',
                'titulo' => $this->titulo($processo, $agrupadas, $criticas),
                'descricao' => $this->descricao($processo, $agrupadas),
                'participante_id' => $processo->participante_id,
                'cliente_id' => $processo->cliente_id,
                // Endereço do aviso: o e-mail abre a linha do tempo DESTE processo.
                'processo_id' => $processo->id,
                // OBRIGATÓRIO: o alerta é por PROCESSO, não por parte. A carteira concentrada é
                // justamente o caso que a varredura otimiza (25 processos do mesmo CNPJ numa chamada),
                // então processos irmãos movimentando no mesmo dia é o cenário comum — sem esta chave
                // todos colidiriam num alerta só e apenas o primeiro geraria e-mail.
                // Nova rodada de atos é outra ocorrência. Uma chave só por processo reutilizava
                // `notificado_em` do primeiro aviso e silenciava as movimentações seguintes.
                'dedup_extra' => 'processo:'.$processo->id.':mov:'.$pendentes->max('id'),
                'detalhes_extra' => $avisosAtivos ? ['avisos_personalizados' => true] : [],
            ]);
            $this->avisosPersonalizados->registrar($processo, $alerta, $agrupadas);
            $this->marcarNotificadas($pendentes);
        };

        DB::transaction($registrar);

        return $agrupadas->count();
    }

    /**
     * Agrupa as movimentações que são o MESMO ato.
     *
     * `Remetido ao DJE` (dia X) e `Certidão de Publicação Expedida` (dia X+1) compartilham o
     * número da `Relação:` — são um ato só, e avisar duas vezes é ruído auto-infligido. Prevalece
     * a Certidão de Publicação porque é ela que carrega a data que inicia o prazo.
     *
     * @param  Collection<int, ProcessoMovimentacao>  $movs
     * @return Collection<int, ProcessoMovimentacao>
     */
    private function agruparPorAto(Collection $movs): Collection
    {
        $porRelacao = [];
        $soltas = [];

        foreach ($movs as $mov) {
            $relacao = $this->relacaoDe($mov);

            if ($relacao === null) {
                $soltas[] = $mov;

                continue;
            }

            $atual = $porRelacao[$relacao] ?? null;

            // Vence quem tem `prazo_inicio_em`: é a Certidão de Publicação, a que informa quando
            // o prazo começa. Sem ela, fica a mais recente.
            if ($atual === null
                || ($mov->prazo_inicio_em !== null && $atual->prazo_inicio_em === null)
                || ($mov->data > $atual->data && $atual->prazo_inicio_em === null)) {
                $porRelacao[$relacao] = $mov;
            }
        }

        return collect(array_values($porRelacao))->merge($soltas)->sortByDesc('data')->values();
    }

    private function relacaoDe(ProcessoMovimentacao $mov): ?string
    {
        return preg_match('/rela[cç][aã]o\s*:?\s*(\d{3,5}\/\d{4})/ui', $mov->texto, $m) ? $m[1] : null;
    }

    /** @param  Collection<int, ProcessoMovimentacao>  $movs */
    private function titulo(Processo $processo, Collection $movs, Collection $criticas): string
    {
        $numero = $processo->numero_formatado ?: $processo->numero_cnj;

        if ($criticas->isEmpty()) {
            return "Processo {$numero} movimentado";
        }

        // O prazo é a informação mais valiosa e chega ANTES de começar a correr (a Certidão de
        // Publicação anuncia a data futura) — então vai no título, não no corpo.
        $comPrazo = $criticas->firstWhere('prazo_inicio_em', '!=', null);

        return $comPrazo
            ? "Prazo a partir de {$comPrazo->prazo_inicio_em->format('d/m/Y')} — processo {$numero}"
            : "Movimentação relevante no processo {$numero}";
    }

    /** @param  Collection<int, ProcessoMovimentacao>  $movs */
    private function descricao(Processo $processo, Collection $movs): string
    {
        $linhas = $movs->take(5)->map(
            fn (ProcessoMovimentacao $m) => $m->data->format('d/m').' — '.mb_substr($m->texto, 0, 160),
        )->all();

        $texto = implode("\n", $linhas);

        if ($movs->count() > 5) {
            $texto .= "\n(+".($movs->count() - 5).' outras)';
        }

        // Lacuna declarada: buraco conhecido é melhor que série contínua fingida. A fonte devolve
        // só as 5 últimas e não há consulta profunda (medido) — o que se pode fazer é avisar.
        if ($processo->possivel_lacuna && $processo->lacuna_de && $processo->lacuna_ate) {
            $texto .= "\n\n⚠️ Pode ter havido movimentação entre "
                .$processo->lacuna_de->format('d/m/Y').' e '.$processo->lacuna_ate->format('d/m/Y')
                .' que não conseguimos listar — esta fonte devolve apenas as 5 últimas.';
        }

        return $texto;
    }

    /** @param  Collection<int, ProcessoMovimentacao>  $movs */
    private function marcarNotificadas(Collection $movs): void
    {
        if ($movs->isEmpty()) {
            return;
        }

        ProcessoMovimentacao::whereIn('id', $movs->pluck('id'))->update(['notificada_em' => now()]);
    }
}
