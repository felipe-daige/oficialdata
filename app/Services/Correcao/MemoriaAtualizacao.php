<?php

namespace App\Services\Correcao;

use App\Models\CalculoAtualizacao;
use App\Services\Correcao\Regime\RegimeFactory;
use Carbon\Carbon;

/**
 * Memória de cálculo de uma atualização judicial — a saída do Motor a partir de um cálculo
 * SALVO ou de um payload da tela.
 *
 * Nasceu dentro do `AtualizacaoJudicialController` e saiu de lá quando o relatório PDF do processo
 * passou a precisar do mesmo número: dois lugares recalculando juros/multa/honorários por conta
 * própria divergiriam, e o que divergiria é justamente o valor que o escritório manda ao cliente
 * final.
 *
 * Não persiste nada. O cálculo salvo guarda os PARÂMETROS (regime, índice, datas, percentuais);
 * o total é sempre derivado, porque a série de índices continua sendo publicada depois que o
 * usuário salvou — congelar o total faria o documento envelhecer em silêncio.
 *
 * Specs: docs/produtos/calculos/atualizacao-judicial.md · docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md
 */
class MemoriaAtualizacao
{
    public function __construct(
        private RegimeFactory $regimes,
        private MotorAtualizacaoJudicial $motor,
    ) {}

    /**
     * Memória de um cálculo salvo.
     *
     * @return array<string,mixed>
     */
    public function deModelo(CalculoAtualizacao $calculo): array
    {
        return $this->deEntrada($this->entradaDoModelo($calculo));
    }

    /**
     * Resolve o regime e roda o Motor sobre os lançamentos. Valor único (sem lançamentos) vira
     * 1 lançamento débito — compatibilidade com a tela simples.
     *
     * @param  array<string,mixed>  $in
     * @return array<string,mixed>
     */
    public function deEntrada(array $in): array
    {
        // Vencimentos individuais só vêm das respostas do assistente, nunca do payload livre.
        $parcelado = AssistenteSentenca::versaoValida($in['respostas_assistente'] ?? null)
            && $in['respostas_assistente']['fluxo'] === 'atualizacao'
            && ($in['respostas_assistente']['respostas']['pagamento'] ?? null) === 'parcelado';
        if ($parcelado) {
            $in = array_merge($in, AssistenteSentenca::payload($in['respostas_assistente']));
        } else {
            foreach ($in['lancamentos'] ?? [] as $i => $lancamento) {
                unset($in['lancamentos'][$i]['data_fim']);
            }
        }

        $regime = $this->regimes->criar($in['regime'] ?? 'taxa_legal', [
            'indice' => $in['indice_correcao'] ?? 'ipca',
            'juros_taxa_mensal' => $in['juros_taxa_mensal'] ?? 1.0,
            'juros_composto' => $in['juros_composto'] ?? false,
            'fases' => $in['fases'] ?? null,
        ]);

        $ate = ! empty($in['data_correcao']) ? Carbon::parse($in['data_correcao']) : null;

        $lancamentos = $in['lancamentos'] ?? [];
        if ($lancamentos === [] && (int) ($in['valor_causa_base_cents'] ?? 0) > 0) {
            $lancamentos = [[
                'tipo' => 'debito',
                'descricao' => $in['titulo'] ?? 'Valor principal',
                'valor_cents' => (int) $in['valor_causa_base_cents'],
                'data' => $in['data_base'] ?? null,
            ]];
        }

        return $this->motor->calcular($regime, $lancamentos, $ate, [
            'multa_pct' => (float) ($in['multa_pct'] ?? 0),
            'multa_sobre_juros' => (bool) ($in['multa_sobre_juros'] ?? true),
            'honorarios_sobre_multa' => (bool) ($in['honorarios_sobre_multa'] ?? false),
            'tipo_sucumbenciais' => $in['tipo_sucumbenciais'] ?? 'percentual',
            'pct_sucumbenciais' => (float) ($in['pct_sucumbenciais'] ?? 0),
            'sucumbenciais_fixo_cents' => (int) ($in['sucumbenciais_fixo_cents'] ?? 0),
            'tipo_contratados' => $in['tipo_contratados'] ?? 'percentual',
            'pct_contratados' => (float) ($in['pct_contratados'] ?? 0),
            'contratados_fixo_cents' => (int) ($in['contratados_fixo_cents'] ?? 0),
            'pct_cumprimento' => (float) ($in['pct_cumprimento'] ?? 0),
            'custas_na_base_523' => (bool) ($in['custas_na_base_523'] ?? false),
        ]);
    }

    /**
     * Estado do cálculo salvo no formato que a tela e o Motor consomem.
     *
     * @return array<string,mixed>
     */
    public function entradaDoModelo(CalculoAtualizacao $c): array
    {
        $entrada = [
            'respostas_assistente' => $c->respostas_assistente,
            'regime' => $c->regime,
            'titulo' => $c->titulo,
            'valor_causa_base_cents' => (int) $c->valor_causa_base_cents,
            'data_base' => $c->data_base?->toDateString(),
            'data_correcao' => $c->data_correcao?->toDateString(),
            'indice_correcao' => $c->indice_correcao,
            'juros_taxa_mensal' => $c->juros_taxa_mensal,
            'juros_composto' => $c->juros_composto,
            'fases' => $c->fases,
            'multa_pct' => $c->multa_pct,
            'multa_sobre_juros' => $c->multa_sobre_juros,
            'honorarios_sobre_multa' => $c->honorarios_sobre_multa,
            'tipo_sucumbenciais' => $c->tipo_sucumbenciais,
            'pct_sucumbenciais' => $c->pct_sucumbenciais,
            'sucumbenciais_fixo_cents' => $c->sucumbenciais_fixo_cents,
            'tipo_contratados' => $c->tipo_contratados,
            'pct_contratados' => $c->pct_contratados,
            'contratados_fixo_cents' => $c->contratados_fixo_cents,
            'pct_cumprimento' => $c->pct_cumprimento,
            'lancamentos' => $c->lancamentos->map(fn ($l) => [
                'tipo' => $l->tipo,
                'descricao' => $l->descricao,
                'valor_cents' => (int) $l->valor_cents,
                'data' => $l->data?->toDateString(),
                'data_inicio_juros' => $l->data_inicio_juros?->toDateString(),
            ])->all(),
        ];

        // Nascido no assistente: a conta é DERIVADA das respostas, como na tela. As colunas e os
        // lançamentos salvos não guardam tudo (juros das custas, custas na base do 523), e
        // reabrir pelo banco daria outro número. Salvo pelo avançado zera as respostas.
        if (AssistenteSentenca::versaoValida($c->respostas_assistente)) {
            $entrada = array_merge($entrada, AssistenteSentenca::payload($c->respostas_assistente));
        }

        return $entrada;
    }

    /**
     * Memória tolerante: devolve null se a fonte de índices estiver indisponível.
     *
     * A tela abre mesmo assim (o JS recalcula) e o PDF sai sem o bloco — um relatório que falha
     * inteiro porque o IPEADATA saiu do ar é pior que um relatório sem uma seção.
     *
     * @param  array<string,mixed>  $in
     * @return array<string,mixed>|null
     */
    public function tentar(array $in): ?array
    {
        try {
            return $this->deEntrada($in);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
