<?php

namespace App\Services\Provedores;

use App\Models\ProvedorCusto;
use App\Models\ProvedorSaldo;
use App\Services\Rpa\SaldoOnr;
use Illuminate\Support\Facades\Cache;

/**
 * Quanto ainda temos em cada provedor — e, o que importa mais, **o quanto essa resposta é confiável**.
 *
 * Os dois provedores que consomem caixa nosso respondem de formas opostas, e a tela precisa dizer
 * qual é qual em vez de mostrar dois números com a mesma cara:
 *
 * | Provedor | Origem do número | Confiança |
 * |---|---|---|
 * | RI Digital (ONR) | LIDO no portal por RPA | é a verdade, custa uma corrida de browser |
 * | InfoSimples | DERIVADO: marco conferido − gasto desde ele | envelhece a cada chamada |
 *
 * 🔴 O derivado é sempre **otimista**: só desconta o que o ledger viu. Chamada faturada sem
 * `header.price`, uso do token por fora da plataforma ou preço real diferente do declarado
 * aparecem como saldo que não existe. Por isso a origem do número viaja junto e a tela nunca
 * apresenta estimativa como leitura.
 */
class SaldoProvedorService
{
    public const INFOSIMPLES = 'infosimples';

    public const RIDIGITAL = 'ridigital';

    /** Créditos pré-pagos da API (leitura da matrícula). Saldo derivado: recarga − ledger. */
    public const OPENAI = 'openai';

    /** Origem do número — é o que a tela usa para não vender estimativa como verdade. */
    public const ORIGEM_LIDO = 'lido';

    public const ORIGEM_DERIVADO = 'derivado';

    public const ORIGEM_DESCONHECIDO = 'desconhecido';

    public function __construct(private SaldoOnr $onr) {}

    /**
     * Situação de um provedor.
     *
     * @return array{
     *   provedor: string, saldo: ?float, origem: string, marco: ?ProvedorSaldo,
     *   gasto_desde_marco: float, conferido_ha_dias: ?int, limiar: float, baixo: bool
     * }
     */
    /**
     * @param  bool  $lerOrigem  dispara a leitura real no portal (ONR). **Padrão `false`** de
     *                           propósito: cada leitura é uma corrida de browser, e recarregar a
     *                           tela por reflexo — o que se faz justamente esperando um depósito
     *                           cair — enfileiraria uma corrida por recarga. O número novo vem do
     *                           botão, como na tela de fila de crédito.
     */
    public function situacao(string $provedor, bool $lerOrigem = false): array
    {
        $marco = ProvedorSaldo::ultimoDe($provedor);
        $gasto = $marco ? ProvedorCusto::totalDesde($provedor, $marco->referencia_em) : 0.0;

        [$saldo, $origem] = $this->resolverSaldo($provedor, $marco, $gasto, $lerOrigem);
        $limiar = $this->limiarDe($provedor);

        return [
            'provedor' => $provedor,
            'saldo' => $saldo,
            'origem' => $origem,
            'marco' => $marco,
            'gasto_desde_marco' => round($gasto, 2),
            'conferido_ha_dias' => $marco ? (int) $marco->referencia_em->diffInDays(now()) : null,
            'limiar' => $limiar,
            // Saldo desconhecido NÃO é saldo baixo: alarmar sem número faria o alerta virar ruído
            // permanente até alguém registrar o primeiro marco, e alerta que toca sempre deixa de
            // ser lido — inclusive no dia em que o caixa acabar de verdade.
            'baixo' => $saldo !== null && $saldo <= $limiar,
        ];
    }

    /** @return array{0: ?float, 1: string} */
    private function resolverSaldo(string $provedor, ?ProvedorSaldo $marco, float $gasto, bool $lerOrigem): array
    {
        // O ONR é lido de verdade no portal. Quando a leitura falha (portal fora, sessão expirada),
        // cai para o derivado em vez de mostrar nada — um número velho e rotulado ainda ajuda a
        // decidir, e o rótulo impede que ele seja confundido com leitura.
        if ($provedor === self::RIDIGITAL) {
            // Sem `lerOrigem`, aproveita só o que já está em cache: se não houver, cai no derivado
            // em vez de pendurar a tela numa corrida de browser.
            // A chave vem do `SaldoOnr` e não de uma string repetida aqui: ela é por CONTA, e
            // uma cópia esquecida nesta linha leria o saldo da conta velha depois da virada.
            $lido = $lerOrigem
                ? $this->onr->noPortal(true)
                : Cache::get($this->onr->chaveCache());

            if ($lido !== null) {
                return [(float) $lido, self::ORIGEM_LIDO];
            }
        }

        if ($marco === null) {
            return [null, self::ORIGEM_DESCONHECIDO];
        }

        return [round((float) $marco->saldo_reais - $gasto, 2), self::ORIGEM_DERIVADO];
    }

    private function limiarDe(string $provedor): float
    {
        $limiares = (array) config('provedores.limiar_alerta', []);

        return (float) ($limiares[$provedor] ?? config('provedores.limiar_alerta_padrao', 30));
    }

    /**
     * Registra um marco e calcula a divergência contra o que estimávamos.
     *
     * A divergência é o termômetro do ledger: bateu, o custo declarado pelo provedor confere com o
     * que ele realmente cobra; não bateu, existe gasto que não passou por aqui — e é melhor
     * descobrir isso numa conferência do que no dia em que o saldo acabar antes da conta.
     */
    public function registrarMarco(
        string $provedor,
        float $saldoConferido,
        string $tipo,
        ?int $userId = null,
        ?string $observacao = null,
        ?\DateTimeInterface $referenciaEm = null,
    ): ProvedorSaldo {
        $antes = $this->situacao($provedor);

        // Só faz sentido comparar contra uma ESTIMATIVA. Contra um valor lido no portal a
        // "divergência" mediria o intervalo entre duas leituras, não a saúde do ledger.
        $divergencia = ($antes['saldo'] !== null && $antes['origem'] === self::ORIGEM_DERIVADO)
            ? round($saldoConferido - $antes['saldo'], 2)
            : null;

        return ProvedorSaldo::create([
            'provedor' => $provedor,
            'saldo_reais' => $saldoConferido,
            'tipo' => $tipo,
            'divergencia_reais' => $divergencia,
            'registrado_por_user_id' => $userId,
            'observacao' => $observacao,
            'referencia_em' => $referenciaEm ?? now(),
        ]);
    }

    /** @return list<string> */
    public function provedoresComCaixa(): array
    {
        return [self::INFOSIMPLES, self::RIDIGITAL, self::OPENAI];
    }
}
