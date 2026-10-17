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
        // Sem certidão em mãos = acompanhar até EMITIR (a origem não emitia quando ligou).
        if ($c === null) {
            return $this->tentarEmitir($a);
        }
        // Sem data-alvo = nem validade nem apontamento (a positiva sem validade agenda pela emissão).
        if ($this->agenda->dataAlvo($c) === null) {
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
        $a->refresh();
        $atual = $this->renovacao->certidaoDa($a);
        $dataNova = $atual !== null ? $this->agenda->dataAlvo($atual) : null;
        $a->update([
            'ultima_execucao_em' => now(),
            // O worker pode terminar antes de o disparo retornar. Preserve a agenda nova.
            'proxima_execucao_em' => $dataNova?->isFuture()
                ? $this->agenda->proximaExecucao($atual)
                : $this->agenda->proximoDiaUtil(),
        ]);

        return self::DISPARADA;
    }

    /**
     * Ainda sem certidão: tenta emitir. Mesmas guardas de cobrança, sem as que dependem da
     * certidão. A próxima tentativa vai para daqui a 30 dias, não para amanhã — quem destrava a
     * emissão é o contribuinte, na origem; tentar no dia seguinte pagaria a mesma recusa. Na 3ª
     * sem emitir, pausa e avisa.
     */
    private function tentarEmitir(MonitoramentoAssinatura $a): string
    {
        if ($a->participante_id === null && $a->cliente_id === null) {
            $a->pausar('falhas');
            $this->renovacao->avisarPausa($a, null, 'O cadastro desta pessoa ou empresa foi removido.');

            return self::SEM_CERTIDAO;
        }

        $max = (int) config('certidoes.renovacao.max_tentativas', 3);
        if ($a->consultas()->where('created_at', '>=', $a->tentativas_desde ?? $a->created_at)->count() >= $max) {
            $a->pausar('falhas');
            $this->renovacao->avisarPausa($a, null, "Tentamos {$max} vezes e a origem ainda não emitiu a certidão. O motivo fica com o próprio contribuinte, no portal do órgão.");

            return self::PAUSADA_FALHAS;
        }

        $custo = $a->custoCiclo();
        if ($this->entitlements->monitoramentoCapEstourado($a->user, $custo)) {
            return self::ADIADA_FREIO;
        }

        if (! $this->saldo->hasEnough($a->user, $custo)) {
            $a->pausar('saldo');
            $this->renovacao->avisarPausa($a, null, 'Faltou saldo para tentar emitir a certidão.');

            return self::PAUSADA_SALDO;
        }

        $this->disparar->execute($a);
        $a->refresh();
        $emitida = $this->renovacao->certidaoDa($a);
        $a->update([
            'ultima_execucao_em' => now(),
            'proxima_execucao_em' => ($emitida !== null ? $this->agenda->proximaExecucao($emitida) : null)
                ?? $this->agenda->proximaTentativaEmissao(),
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
