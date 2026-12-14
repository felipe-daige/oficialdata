<?php

namespace App\Services\Api;

use App\Models\User;
use App\Services\Consultas\FranquiaCota;

/** Apresenta a decisão do motor de preço, sem recalcular a cobrança. */
class JustificativaOrcamento
{
    public const MOTIVOS = [
        'coberto_pela_cota', 'fonte_gratuita', 'cortesia', 'cobranca_avulsa',
        'preco_negociado', 'preco_ao_custo', 'somente_emolumentos', 'taxa_na_cota', 'emolumentos_e_servico',
        // Desconto por volume no mês (07/12/2026): a taxa de cartório da faixa da conta.
        'faixa_volume',
    ];

    public const STATUS_COTA = [
        'disponivel', 'esgotada', 'insuficiente', 'fonte_fora_da_cota', 'plano_sem_cota',
    ];

    public function __construct(private readonly FranquiaCota $franquia) {}

    public function apresentar(string $fonte, ?User $dono, ?array $preco, bool $coberta): array
    {
        if ($preco === null || $dono === null) {
            return [
                'motivo' => null, 'justificativa' => null,
                'piso_minimo_aplicado' => false, 'cota' => null,
            ];
        }

        $condicao = $preco['condicoes'][$fonte];
        $motivo = $condicao['motivo'];
        $piso = $condicao['piso_minimo_aplicado'];
        $cota = $this->franquia->situacao($dono, $fonte);
        $cota['unidades_previstas'] = $coberta ? $cota['unidades_necessarias'] : 0;
        $cota['reservada'] = false;

        $texto = match ($motivo) {
            'coberto_pela_cota' => 'Consulta incluída na cota do seu plano, sem débito de saldo.',
            'fonte_gratuita' => $piso ? 'A fonte tem preço gratuito na tabela.' : 'Esta consulta é gratuita neste canal.',
            'cortesia' => $piso ? 'Sua condição comercial concede cortesia sobre a consulta.' : 'Esta consulta está coberta por cortesia comercial.',
            'preco_negociado' => 'Aplica-se o preço negociado para sua conta.',
            'preco_ao_custo' => 'Aplica-se a condição de preço ao custo da sua conta.',
            'somente_emolumentos' => 'A cota cobre o serviço; o valor corresponde somente aos emolumentos do cartório.',
            'taxa_na_cota' => 'A cota cobre o pedido com a taxa reduzida do seu plano; somam-se os emolumentos do cartório.',
            // Sem estes ramos os dois motivos caem no `default` ("preço avulso na API"), que é o
            // oposto do que o cliente está pagando. O do integrador faltava desde que a categoria
            // nasceu, em 30/10/2026.
            'taxa_do_plano' => 'Aplica-se a taxa de cartório do seu plano, com a execução por nossa conta; somam-se os emolumentos do cartório. O pedido não consome a cota.',
            'taxa_integrador' => 'Aplica-se a taxa de cartório do plano Integrador; somam-se os emolumentos do cartório.',
            'emolumentos_e_servico' => 'O valor inclui os emolumentos do cartório e a cobrança pelo serviço.',
            'faixa_volume' => 'Aplica-se a taxa de cartório da sua faixa de volume no mês; somam-se os emolumentos do cartório. Quanto mais atos no mês, menor a taxa do que passa de cada faixa.',
            default => 'Aplica-se o preço avulso desta consulta na API.',
        };

        if ($piso) {
            $texto .= ' O piso mínimo da API permanece cobrado.';
        }
        if ($coberta) {
            $n = $cota['unidades_previstas'];
            $texto .= " A execução consumirá {$n} ".($n === 1 ? 'unidade' : 'unidades').' da cota.';
            if ($cota['origem'] === 'trial') {
                $texto .= ' A cota é do período de avaliação vigente.';
            }
        } else {
            $texto .= match ($cota['status']) {
                'esgotada' => ' A cota está esgotada.',
                'insuficiente' => ' As unidades restantes da cota são insuficientes para esta consulta.',
                'fonte_fora_da_cota' => ' Esta fonte não está incluída na cota do plano.',
                'plano_sem_cota' => ' O plano não possui cota para esta consulta.',
                default => ' Esta consulta não consumirá unidades da cota.',
            };
        }
        $texto .= ' O orçamento não reserva cota; preço e disponibilidade serão revalidados na execução.';

        return ['motivo' => $motivo, 'justificativa' => $texto, 'piso_minimo_aplicado' => $piso, 'cota' => $cota];
    }
}
