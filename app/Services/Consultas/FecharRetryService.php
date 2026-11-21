<?php

namespace App\Services\Consultas;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\SaldoService;
use Illuminate\Support\Facades\Cache;

/**
 * Settlement da reconsulta (retry). A cobrança vive no envelope
 * `consulta_retry_charge:{lote}:{tipo}:{id}`, em DUAS formas — e a forma define a granularidade
 * do estorno, porque tem que ser a mesma da cobrança:
 *  - **escalar** (lote de PLANO): preço do plano com desconto, por CNPJ → estorna o valor cheio
 *    do CNPJ só quando NENHUMA fonte reconsultada dele foi entregue;
 *  - **mapa `{fontes: {chave: valor}}`** (lote À LA CARTE): preço por fonte com desconto →
 *    estorna exatamente as fontes que não foram entregues.
 *
 * Entregue = sucesso (gravar() limpou a fonte de `_fontes_erro`) OU re-falha `erro_participante`:
 * a fonte oficial respondeu recusando os dados do CNPJ (ex. 620 FGTS) e a InfoSimples FATURA essa
 * resposta (`billable: true`) — provedor cobrou, a cobrança fica com o usuário (mesma regra do
 * lote original, onde `erro_participante` nunca foi estornável — ver
 * ResultadoFonte::ehFalhaEstornavel).
 */
class FecharRetryService
{
    public function __construct(
        private SaldoService $saldoService,
        private FecharLoteService $fecharLote,
        private PersistenciaCnpj $persistencia,
    ) {}

    /**
     * @param  array<int, array{alvo_tipo:string, alvo_id:int, fonte:string}>  $alvosFontes
     */
    public function fechar(int $loteId, array $alvosFontes): void
    {
        $lote = ConsultaLote::findOrFail($loteId);

        // Agrupa as fontes reconsultadas por alvo.
        $porAlvo = [];
        foreach ($alvosFontes as $af) {
            $porAlvo[$af['alvo_tipo'].':'.$af['alvo_id']][] = $af['fonte'];
        }

        $estorno = 0.0;
        foreach ($porAlvo as $alvoKey => $fontes) {
            [$tipo, $id] = explode(':', $alvoKey);
            $id = (int) $id;
            $chaveEscopo = $tipo === 'cliente' ? 'cliente_id' : 'participante_id';

            $row = ConsultaResultado::where('consulta_lote_id', $loteId)->where($chaveEscopo, $id)->first();
            $erros = $this->persistencia->normalizarFontesErro(($row?->resultado_dados ?? [])['_fontes_erro'] ?? []);
            // Escalar = lote de plano (tudo-ou-nada por CNPJ); array {fontes:{chave:valor}} =
            // lote à la carte (estorno por fonte). Ver RetryConsultaService::executar.
            $cobrado = Cache::get("consulta_retry_charge:{$loteId}:{$tipo}:{$id}", 0.0);

            // "Entregue" = sucesso (gravar() tirou a fonte de _fontes_erro) OU re-falha
            // `erro_participante`: nesta classe a fonte oficial respondeu (recusando os dados) e o
            // provedor fatura a chamada, então o custo repassa ao usuário em vez de virar estorno.
            $entregue = fn (string $chave) => ! isset($erros[$chave])
                || ($erros[$chave]['status'] ?? null) === 'erro_participante';

            if (is_array($cobrado)) {
                // Fontes que a PRÓPRIA reconsulta pendurou: a origem não entregou, o provedor não
                // faturou, e o job JÁ reteve o valor de venda numa ConsultaPendencia que retesta
                // sozinha e estorna no fim da escada (o `precosVenda` que `montarJob` passa é o que
                // garante que o retido é o preço pago, não o custo interno). Estornar aqui também
                // sairia crédito dobrado: o usuário receberia a cobrança da reconsulta E o valor
                // retido, tendo pago uma vez. Toda pendência aberta aqui nasceu nesta rodada —
                // `pendentesRetry` já torna inelegível a fonte com pendência aberta de antes.
                $penduradasAgora = \App\Models\ConsultaPendencia::where('referencia_id', $loteId)
                    ->where('alvo_tipo', $tipo)->where('alvo_id', $id)
                    ->aguardando()->pluck('fonte')->flip()->all();

                // À la carte: cobrou fonte a fonte, estorna fonte a fonte. Uma fonte que voltou
                // não pode blindar a cobrança das que re-falharam (era o efeito do tudo-ou-nada).
                foreach ((array) ($cobrado['fontes'] ?? []) as $chave => $valor) {
                    if (! $entregue((string) $chave) && ! isset($penduradasAgora[$chave])) {
                        $estorno += (float) $valor;
                    }
                }
            } else {
                // Lote de plano: cobrança única por CNPJ → só estorna quando NENHUMA fonte
                // reconsultada daquele CNPJ foi entregue (não há como ratear o preço do plano).
                // A regra da pendura NÃO se aplica aqui: o job de plano não recebe `precosVenda`,
                // então a pendência retém o custo interno (~R$ 0,26) e não o plano×50% cobrado —
                // pular o estorno deixaria o usuário pagando a diferença por algo não entregue.
                $algumaEntregue = false;
                foreach ($fontes as $chave) {
                    if ($entregue($chave)) {
                        $algumaEntregue = true;
                        break;
                    }
                }
                if (! $algumaEntregue) {
                    $estorno += (float) $cobrado;
                }
            }

            // Limpa o estorno cheio que o job do retry possa ter re-gravado p/ este alvo
            // (evita double-refund se um fechar() normal rodar depois) + o envelope já consumido.
            // Idem a lista de fontes da cota: a reconsulta é cobrada em R$, nunca em cota, e a cota
            // destas fontes já voltou (ou não) no fechamento original. Deixá-la aqui faria um
            // `fechar()` posterior marcar de novo o que a reconsulta entregou.
            // Busca nacional: também as chaves por fatia (`ChavesEstornoLote`).
            foreach (\App\Support\Consultas\ChavesEstornoLote::fatiasDoResumo(\App\Models\ConsultaLote::find($loteId)?->resultado_resumo) as $fatia) {
                Cache::forget(\App\Support\Consultas\ChavesEstornoLote::valor((int) $loteId, (string) $tipo, (int) $id, $fatia));
                Cache::forget(\App\Support\Consultas\ChavesEstornoLote::fontes((int) $loteId, (string) $tipo, (int) $id, $fatia));
            }
            Cache::forget("consulta_retry_charge:{$loteId}:{$tipo}:{$id}");
        }

        if ($estorno > 0) {
            $this->saldoService->add(
                $lote->user,
                $estorno,
                type: 'consulta_retry_refund',
                description: 'Estorno de R$ '.number_format($estorno, 2, ',', '.')." — reconsulta sem sucesso no lote #{$lote->id}",
                source: $lote,
            );
        }

        // Encerra a tela de processamento: restaura o lote p/ terminal (executar virou p/
        // processando ao disparar a reconsulta). `concluido` = mesmo terminal do FecharLoteService
        // (e o valor real dos lotes finalizados). Roda no `finally` do batch → sucesso ou falha.
        $lote->status = ConsultaLote::STATUS_CONCLUIDO;
        $lote->save();

        $this->fecharLote->persistirScores($loteId);
    }
}
