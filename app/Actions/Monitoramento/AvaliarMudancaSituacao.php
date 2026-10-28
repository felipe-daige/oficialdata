<?php

namespace App\Actions\Monitoramento;

use App\Models\MonitoramentoConsulta;
use App\Services\Monitoramento\DiffPorFonte;
use App\Support\Monitoramento\MonitoramentoNotifier;

/**
 * Compara uma consulta de monitoramento (sucesso) com a última consulta
 * sucesso anterior da mesma assinatura e registra alertas in-app de
 * piora/melhora/pendências. "Certidão vencendo" é avaliada de forma
 * independente, sem depender de consulta anterior.
 */
class AvaliarMudancaSituacao
{
    private const ORDEM_SITUACAO = ['regular' => 0, 'atencao' => 1, 'irregular' => 2];

    /**
     * Pública porque o painel `/app/monitoramento` mostra o MESMO recorte de "certidão vencendo"
     * que este alerta dispara. Duas cópias do 30 divergiriam no primeiro ajuste, e a tela passaria
     * a contradizer o aviso que o usuário recebeu — ver `Services\Monitoramento\PrecisaDeVoce`.
     *
     * ⚠️ **Não trocar por `users.alertas_certidao_antecedencia`.** A escada do perfil governa os
     * dois detectores DIÁRIOS do `AlertaCentralService` (3c e 3d) — é preferência de e-mail. Esta
     * janela é do PAINEL, que lista estado: o que "precisa de você" não pode encolher porque a
     * pessoa pediu menos e-mail. Este alerta também não recebe as faixas de pós-vencimento, e por
     * construção: ele é event-driven (só roda quando a consulta de monitoramento roda), então
     * faixa aqui não avançaria sozinha com o calendário. O vencimento das mesmas certidões fiscais
     * já é coberto DIARIAMENTE, com faixas, pelo detector 3c.
     */
    public const JANELA_VALIDADE_DIAS = 30;

    /**
     * Teto de alertas por fonte num único ciclo. Um lote de 40 fontes que muda inteiro (origem
     * instável, alvo que virou irregular de vez) geraria 40 alertas e enterraria o painel —
     * o usuário para de ler a lista e o produto perde o canal. As mudanças chegam ordenadas com
     * as pioras primeiro, então o corte descarta o que menos importa.
     */
    private const MAX_ALERTAS_POR_CICLO = 10;

    public function __construct(
        private MonitoramentoNotifier $notifier,
        private DiffPorFonte $diffPorFonte,
    ) {}

    public function execute(MonitoramentoConsulta $consulta): void
    {
        if ($consulta->status !== 'sucesso' || ! $consulta->assinatura_id) {
            return;
        }

        if ($consulta->proxima_validade
            && $consulta->proxima_validade->lte(now()->addDays(self::JANELA_VALIDADE_DIAS))) {
            $this->notifier->certidaoVencendo($consulta);
        }

        $anterior = MonitoramentoConsulta::query()
            ->where('assinatura_id', $consulta->assinatura_id)
            ->where('status', 'sucesso')
            ->where('id', '<', $consulta->id)
            ->orderByDesc('id')
            ->first();

        if (! $anterior) {
            return; // baseline
        }

        $antes = self::ORDEM_SITUACAO[$anterior->situacao_geral] ?? null;
        $agora = self::ORDEM_SITUACAO[$consulta->situacao_geral] ?? null;

        if ($antes !== null && $agora !== null) {
            if ($agora > $antes) {
                $this->notifier->situacaoPiorou($consulta, $anterior);
            } elseif ($agora < $antes) {
                $this->notifier->situacaoMelhorou($consulta, $anterior);
            }
        }

        if (! $anterior->tem_pendencias && $consulta->tem_pendencias) {
            $this->notifier->pendenciasSurgiram($consulta);
        }

        // Diff FONTE A FONTE. Os avisos acima leem `situacao_geral`, que resume o ciclo inteiro
        // olhando só as cinco certidões de regularidade + a situação cadastral. Protesto, CADIN,
        // sanção, dívida ativa e processo — tudo que o catálogo à la carte abriu para
        // monitoramento — não move aquele escalar: sem isto o ciclo detectava o protesto, cobrava
        // por ele e não avisava ninguém.
        $mudancas = $this->diffPorFonte->entre($anterior, $consulta);
        $mudancas = array_slice($mudancas, 0, self::MAX_ALERTAS_POR_CICLO);
        foreach ($mudancas as $mudanca) {
            $this->notifier->fonteMudou($consulta, $mudanca);
        }

        // Fonte sem veredito de regularidade só tem contagem a dizer ("3 → 5 participações").
        // 🔴 O teto é do CICLO, não de cada tipo: cortar um e outro em 10 faria a constante valer
        // 20 em silêncio. Vagas = o que sobrou depois dos avisos de bucket, que têm prioridade.
        $vagas = self::MAX_ALERTAS_POR_CICLO - count($mudancas);
        if ($vagas > 0) {
            foreach (array_slice($this->diffPorFonte->contagens($anterior, $consulta), 0, $vagas) as $contagem) {
                $this->notifier->contagemMudou($consulta, $contagem);
            }
        }
    }
}
