<?php

namespace App\Services\Ficha\Motor;

use App\Models\FichaPedido;
use App\Models\User;
use RuntimeException;

/**
 * Quem faz o relatório que a Ficha vende. Os robôs, as fontes e os preços são os da OficialData nos
 * dois casos (Felipe, 03/12/2026: "as mesmíssimas coisas"):
 *
 * - {@see MotorInterno}: neste mesmo processo e banco (papel `oficialdata`, a Ficha de antes da virada);
 * - {@see MotorApi}: pela API `/v1` da OficialData (papel `ficha`, banco próprio).
 */
interface MotorRelatorios
{
    /**
     * Preço com o desconto do plano do dono.
     *
     * @param  array<string, mixed>  $pedido  o formato de `FichaPedido::dados`
     * @return array{nosso: float, emolumento: float, total: float, liberado?: bool}
     *
     * @throws RuntimeException mensagem pronta para a tela
     */
    public function orcar(User $dono, array $pedido): array;

    /**
     * Certidão por tipo: o preço de uma cotação aberta por `orcar()` (que devolveu `cotando`), com o desconto
     * do plano, ou `['cotando' => true, 'cotacao' => id]` enquanto o robô cota.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException cotação vencida, que falhou ou que não existe: mensagem pronta para a tela
     */
    public function cotacao(User $dono, int $id): array;

    /** Dá para vender agora? Conferido antes do Pix: depois de pago, o cartório não devolve. */
    public function vende(array $pedido, array $preco): bool;

    /** Debita a conta e abre, dentro da transação de quem chama. Lança se não fecha. */
    public function abrir(FichaPedido $pedido): void;

    /**
     * O que só pode acontecer depois do commit (na API, mandar o pedido). Repetir não abre outro.
     *
     * @throws RecusaMotor recusa definitiva; qualquer outra exceção é temporária e se tenta de novo
     */
    public function enviar(FichaPedido $pedido): void;

    /**
     * `devolvido` nulo = a devolução já caiu direto no saldo do cliente. `etapa` e `resultado` (cor do
     * semáforo, motivos, termômetro da busca, páginas) só vêm de fora: com o relatório no mesmo banco a
     * área lê dele. `devolvido_cartorio`: a parte do devolvido que é cartório, que volta inteira.
     *
     * @return array{status: ?string, motivo: ?string, em_conferencia: bool, devolvido: ?float, devolvido_cartorio?: ?float, preco: float, etapa?: ?string, resultado?: ?array<string, mixed>}
     */
    public function situacao(FichaPedido $pedido): array;

    /** Traz o PDF pronto, se ele não estiver aqui. */
    public function receber(FichaPedido $pedido): void;

    /** @return array{cidades_iptu: list<array<string, mixed>>, precos_por_uf: array<string, float>} */
    public function opcoes(): array;
}
