<?php

namespace App\Services\Consultas\Cartorio;

use App\Services\Provedores\SaldoProvedorService;
use App\Services\Rpa\SaldoOnr;
use Illuminate\Support\Facades\Log;

/**
 * O caixa da nossa conta no ONR cobre o emolumento desta venda?
 *
 * Decisão do Felipe (2026-09-25), com o saldo em R$ 51,30 e a matrícula de Campo Grande a R$ 21,92:
 * sem caixa, a venda é recusada ANTES do clique, e o cliente lê só que há um problema com o ONR e
 * que deve falar com o suporte — nada de saldo, depósito ou fila, que são assunto nosso. A fila de
 * crédito (`FilaCreditoService`) continua existindo por baixo para o que escapar deste gate.
 *
 * 🔴 Desde 10/12/2026 (Felipe) a matrícula, o inteiro teor e as certidões por tipo NÃO recusam mais:
 * esperam o crédito ({@see EsperaCaixaOnr}). A recusa vale só para os produtos que ainda não sabem
 * esperar, e avisa o admin ({@see self::recusar()}).
 *
 * Lê primeiro o saldo DERIVADO (último marco conferido − gasto do ledger), que é grátis e
 * instantâneo e libera a imensa maioria das vendas sem tocar no portal.
 *
 * 🔴 **Estimativa nunca recusa venda sozinha** (2026-10-08). O derivado marcava R$ −3,51 com
 * R$ 104,11 de verdade na conta PJ — um depósito de R$ 100 que ninguém registrou como marco, e o
 * emolumento de um pedido da conta pessoal descontado do caixa da PJ — e a tela recusou duas
 * Pesquisas Prévias de um cliente pagante. Quando o derivado diz "não cobre", o `SaldoOnr` lê o
 * portal (≈2 s, R$ 0) e só a LEITURA recusa. A leitura entra na fila por conta do robô e pode estar
 * atrás de um pagamento, por isso o prazo curto: sem resposta, o saldo é desconhecido, e saldo
 * desconhecido não bloqueia — recusar venda por falta de informação seria pior que deixar a fila de
 * crédito cuidar.
 */
class CaixaOnr
{
    public const MENSAGEM = 'Esta consulta está indisponível no momento por um problema com o Operador '
        .'Nacional do Registro Eletrônico de Imóveis (ONR). Entre em contato com o suporte.';

    /** Prazo da leitura de confirmação: a tela espera isto, nunca o prazo padrão do robô. */
    public const PRAZO_LEITURA_S = 10;

    public function __construct(
        private SaldoProvedorService $saldos,
        private SaldoOnr $onr,
    ) {}

    /**
     * A mesma recusa, em partes, para a tela desenhar título, texto e o botão do suporte — em vez
     * de uma frase corrida que manda "entrar em contato" sem dizer onde. A conversa já abre dizendo
     * do que se trata, para o suporte não precisar perguntar.
     *
     * @return array{titulo:string, texto:string, acao_label:string, acao_url:string}
     */
    public static function aviso(): array
    {
        return [
            'titulo' => 'Consulta de cartório indisponível',
            'texto' => 'O Operador Nacional do Registro Eletrônico de Imóveis (ONR) não está atendendo '
                .'este pedido agora. Nada foi cobrado. Fale com o suporte para resolver.',
            'acao_label' => 'Falar com o suporte',
            'acao_url' => app(\App\Support\SystemCriticalError::class)->buildSupportUrl([
                'context' => 'Consulta de cartório indisponível (ONR)',
            ]),
        ];
    }

    /** A mensagem para o cliente quando o caixa não cobre, ou `null` quando a venda pode seguir. */
    public function motivoSemCaixa(?float $emolumento): ?string
    {
        if ($emolumento === null || $emolumento <= 0) {
            return null;
        }

        $situacao = $this->saldos->situacao(SaldoProvedorService::RIDIGITAL);
        $saldo = $situacao['saldo'] ?? null;

        if ($saldo === null || (float) $saldo >= $emolumento) {
            return null;
        }

        $estimado = $situacao['origem'] !== SaldoProvedorService::ORIGEM_LIDO;

        if ($estimado) {
            $lido = $this->onr->noPortal(timeout: self::PRAZO_LEITURA_S);

            if ($lido === null || $lido >= $emolumento) {
                // A estimativa errou (ou não deu para conferir): a venda segue. O log é o aviso de
                // que falta registrar marco — o derivado está longe da conta de verdade.
                Log::warning('Caixa do ONR: estimativa abaixo do emolumento, venda liberada pela leitura do portal', [
                    'saldo_derivado' => (float) $saldo,
                    'saldo_lido' => $lido,
                    'emolumento' => $emolumento,
                    'conta' => $this->onr->conta(),
                ]);

                return null;
            }

            $saldo = $lido;
        }

        // O cliente não vê o motivo; o log é onde o operador descobre que precisa depositar.
        Log::warning('Caixa do ONR não cobre o emolumento', [
            'saldo_lido' => (float) $saldo,
            'emolumento' => $emolumento,
            'conta' => $this->onr->conta(),
        ]);

        return self::MENSAGEM;
    }

    /**
     * O mesmo `motivoSemCaixa` (estático de propósito: quem moca a instância continua mocando só ele), para quem RECUSA a venda (produto que ainda não espera o crédito, ver
     * `EsperaCaixaOnr`): o cliente lê "fale com o suporte", e o admin precisa saber na hora, porque só ele
     * compra crédito (Felipe, 10/12/2026). Quem espera chama `motivoSemCaixa` e avisa pela espera.
     */
    public static function recusar(?float $emolumento, string $produto): ?string
    {
        $motivo = app(self::class)->motivoSemCaixa($emolumento);
        if ($motivo !== null) {
            self::avisarRecusa((float) $emolumento, $produto);
        }

        return $motivo;
    }

    /** Um aviso por produto a cada 30 min: a mesma tela recotada não vira enxurrada de WhatsApp. */
    public static function avisarRecusa(float $emolumento, string $produto): void
    {
        if (! \Illuminate\Support\Facades\Cache::add('onr:caixa:recusa-aviso:'.md5($produto), 1, now()->addMinutes(30))) {
            return;
        }
        $saldo = app(SaldoProvedorService::class)->situacao(SaldoProvedorService::RIDIGITAL)['saldo'] ?? null;
        $texto = 'URGENTE: venda de cartório recusada por falta de crédito no ONR: '.$produto.', emolumento R$ '
            .number_format($emolumento, 2, ',', '.').'; crédito no ONR '.($saldo === null ? 'não lido' : 'R$ '.number_format((float) $saldo, 2, ',', '.'))
            .'. O cliente viu "consulta indisponível, fale com o suporte". Comprar créditos.';
        Log::critical($texto);
        try {
            \App\Jobs\AvisarPortaAdminJob::dispatch($texto);
        } catch (\Throwable) {
            // o log crítico já registrou
        }
    }
}
