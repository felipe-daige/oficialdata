<?php

namespace App\Actions\Monitoramento;

use App\Models\Certidao;
use App\Models\CertidaoPedido;
use App\Models\MonitoramentoAssinatura;
use App\Services\Entitlements\EntitlementService;
use App\Services\SaldoService;
use App\Support\Monitoramento\AgendaRenovacao;
use App\Support\Monitoramento\RenovacaoCertidao;

/**
 * Um ciclo de renovação automática de certidão: guardas ANTES de cobrar, depois o disparo de
 * sempre (`DispararConsultaMonitoramento`). A ordem das guardas é a da spec:
 * já renovada → pedido aberto → tentativas → freio → saldo.
 *
 * Depois do disparo, a próxima execução vai para o próximo dia útil — rede de segurança do
 * retry. Quem agenda de verdade é o `CertidaoRegistro`, quando a certidão nova chega.
 */
class ExecutarRenovacao
{
    public const DISPARADA = 'disparada';

    public const JA_RENOVADA = 'ja_renovada';

    public const PEDIDO_ABERTO = 'pedido_aberto';

    public const ADIADA_FREIO = 'adiada_freio';

    public const PAUSADA_SALDO = 'pausada_saldo';

    public const PAUSADA_FALHAS = 'pausada_falhas';

    public const SEM_CERTIDAO = 'sem_certidao';

    public function __construct(
        private RenovacaoCertidao $renovacao,
        private AgendaRenovacao $agenda,
        private DispararConsultaMonitoramento $disparar,
        private SaldoService $saldo,
        private EntitlementService $entitlements,
    ) {}

    public function execute(MonitoramentoAssinatura $a): string
    {
        $c = $this->renovacao->certidaoDa($a);
        // Sem data-alvo = nem validade nem apontamento (a positiva sem validade agenda pela emissão).
        if ($c === null || $this->agenda->dataAlvo($c) === null) {
            $a->pausar('falhas');
            $this->renovacao->avisarPausa($a, null, 'A certidão de referência não está mais no seu acervo.');

            return self::SEM_CERTIDAO;
        }

        // Reemitida à mão (ou pela própria renovação de ontem): a data-alvo andou para o futuro.
        $alvo = $this->agenda->dataAlvo($c);
        if ($alvo !== null && $alvo->isFuture()) {
            $a->update(['proxima_execucao_em' => $this->agenda->proximaExecucao($c)]);

            return self::JA_RENOVADA;
        }

        // Duas etapas ainda em emissão: pedir de novo pagaria a mesma certidão duas vezes.
        if ($this->temPedidoAberto($c)) {
            $a->update(['proxima_execucao_em' => $this->agenda->proximoDiaUtil()]);

            return self::PEDIDO_ABERTO;
        }

        $max = (int) config('certidoes.renovacao.max_tentativas', 3);
        if ($this->tentativasDesde($a, $c) >= $max) {
            $a->pausar('falhas');
            $this->renovacao->avisarPausa($a, $c, "Tentamos renovar {$max} vezes e a origem não emitiu a certidão.");

            return self::PAUSADA_FALHAS;
        }

        $custo = $a->custoCiclo();
        if ($this->entitlements->monitoramentoCapEstourado($a->user, $custo)) {
            return self::ADIADA_FREIO;
        }

        if (! $this->saldo->hasEnough($a->user, $custo)) {
            $a->pausar('saldo');
            $this->renovacao->avisarPausa($a, $c, 'Faltou saldo para a renovação.');

            return self::PAUSADA_SALDO;
        }

        $this->disparar->execute($a);
        $a->update([
            'ultima_execucao_em' => now(),
            'proxima_execucao_em' => $this->agenda->proximoDiaUtil(),
        ]);

        return self::DISPARADA;
    }

    private function temPedidoAberto(Certidao $c): bool
    {
        return CertidaoPedido::where('user_id', $c->user_id)
            ->where('alvo_documento', $c->alvo_documento)
            ->whereIn('tipo', RenovacaoCertidao::chavesDoProduto((string) $c->tipo))
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->exists();
    }

    /**
     * Ciclos desde o marco (`tentativas_desde`: ligar, religar ou validade que avançou). Não usa
     * `certidoes.updated_at`: a 2ª via da MESMA certidão também o move, e zeraria a conta.
     */
    private function tentativasDesde(MonitoramentoAssinatura $a, Certidao $c): int
    {
        return $a->consultas()->where('created_at', '>=', $a->tentativas_desde ?? $c->updated_at)->count();
    }
}
