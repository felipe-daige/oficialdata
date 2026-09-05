<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte de 2 etapas que sabe distinguir, na etapa 2, o erro TRANSITÓRIO (nosso lado / origem
 * indisponível) do erro DETERMINÍSTICO (parâmetro errado, documento que não existe).
 *
 * 🔴 Existe por causa do pedido #8 (lote 303, 2026-08-12): às 22h37 o `certid/download` devolveu
 * `608 erro_participante` — **"Não foi possível realizar o login"**. Instabilidade pontual, não
 * horário: o mesmo portal logou, protocolou e entregou PDF às 21h06, 21h09, 19h48 e 05h16 nos dias
 * anteriores. O motor classificou como falha determinística ("re-tentar dá o mesmo erro e fatura"),
 * matou o pedido e estornou R$ 98,00 ao cliente. Só que o protocolo `P26080508027D` continua vivo
 * no cartório, a certidão vai ser emitida e o **emolumento de R$ 76,98 já foi gasto e não volta**:
 * prejuízo nosso, e o documento fica sem ninguém para buscar.
 *
 * A regra que o `608` de login viola: um erro sobre a NOSSA SESSÃO não diz nada sobre o documento.
 * Tentar de novo daqui a pouco funciona. Só é determinístico o erro que fala do PEDIDO — parâmetro
 * ausente, protocolo inexistente, tipo de certidão inválido.
 *
 * Quem implementa isto ganha uma terceira saída entre "ainda processando" e "desiste": volta para o
 * backoff sem consumir o pedido.
 */
interface FonteEtapa2FalhaTransitoria
{
    /**
     * O erro da etapa 2 é do nosso lado / da disponibilidade da origem (e não do documento)?
     *
     * @param  array<string, mixed>  $raw  resposta crua do provedor
     */
    public function etapa2FalhaTransitoria(array $raw): bool;
}
