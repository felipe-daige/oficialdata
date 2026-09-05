<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Detector compartilhado de falha TRANSITÓRIA na etapa 2 de um pedido já pago.
 *
 * 🔴 Nasceu do pedido #8 (lote 303, 2026-08-12): o `certid/download` voltou `608 erro_participante`
 * — "Não foi possível realizar o login" —, o motor leu como falha determinística, encerrou o pedido
 * e estornou R$ 98,00. O protocolo seguia vivo no cartório e o emolumento de R$ 76,98 já estava
 * gasto: prejuízo nosso e documento órfão, sem rota de listagem para reencontrá-lo.
 *
 * A regra vive num só lugar porque a lição não é da certidão, é do desenho: **um erro que fala da
 * nossa SESSÃO ou da disponibilidade da origem não diz nada sobre o documento**. Tentar de novo
 * daqui a pouco funciona. Só é terminal o erro que fala do PEDIDO — protocolo inexistente,
 * parâmetro recusado, tipo inválido —, porque aí repetir dá o mesmo erro e fatura de novo.
 *
 * Não se apoia no código numérico: o mesmo `608` serve para "login falhou" (transitório) e para
 * "tipo de certidão inválido" (terminal). O que separa é a MENSAGEM.
 *
 * ⚠️ Casa com "não foi possível realizar o login", sessão expirada, site instável/fora do ar/em
 * manutenção. NÃO casa com credencial inválida — senha errada não melhora com o tempo e insistir
 * só queima conferência paga.
 */
trait FalhaTransitoriaEtapa2
{
    public function etapa2FalhaTransitoria(array $raw): bool
    {
        $texto = implode(' ', array_map('strval', (array) ($raw['errors'] ?? [])))
            .' '.(string) ($raw['code_message'] ?? '');

        if ($texto === ' ') {
            return false;
        }

        // Credencial errada é terminal: sai antes de qualquer casamento de "login".
        if (preg_match('/senha\s+(inv[áa]lida|incorreta)|credenciais?\s+inv[áa]lid|usu[áa]rio\s+ou\s+senha/iu', $texto) === 1) {
            return false;
        }

        return preg_match(
            '/n[ãa]o\s+foi\s+poss[íi]vel\s+realizar\s+o\s+login'
            .'|falha\s+(no|de|ao)\s+login'
            .'|sess[ãa]o\s+(expirad|inv[áa]lid)'
            .'|inst[áa]vel|instabilidade'
            .'|fora\s+do\s+ar'
            .'|indispon[íi]vel'
            .'|em\s+manuten[çc][ãa]o'
            .'|tempo\s+(limite|de\s+espera)\s+excedido/iu',
            $texto,
        ) === 1;
    }
}
