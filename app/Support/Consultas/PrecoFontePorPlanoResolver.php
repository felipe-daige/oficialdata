<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Escada de preço POR FONTE e por tier de assinatura (`config('advocacia.precos_por_plano')`).
 *
 * Eixo diferente do `PrecoAvulsaInfosimplesResolver`, e os dois convivem de propósito:
 *
 * - `preco_avulsa_infosimples` é **UM número por plano** que vale para a categoria inteira das
 *   fontes InfoSimples (R$ 0,40 a R$ 1,00). Funciona porque lá o custo é homogêneo — ~R$ 0,24 em
 *   qualquer slug, então um piso único não vende nenhuma abaixo do custo.
 * - Esta escada existe para a fonte que **não cabe naquele número**: custo de tabela alto e
 *   próprio, como as da Direct Data (`protestos`, R$ 3,50). Elas ficam em `preco_plano_excecoes`
 *   justamente para escapar do piso de R$ 0,40 — mas escapar do piso não pode significar perder o
 *   benefício de plano, que é o incentivo de subida de tier.
 *
 * 🔴 **A chave do mapa é o `codigo` do plano, não o nome exibido**, e os dois DIVERGEM no catálogo
 * atual: `enterprise` é o "Corporativo", `corporativo` é o "Escritório" e `escritorio` é o
 * "Equipe". Escrever a escada pelo nome da tela inverte dois tiers em silêncio — o cliente do plano
 * mais caro pagaria o preço do intermediário.
 *
 * Plano sem entrada no mapa (ou usuário sem plano resolvível) devolve `null`, e o chamador cai no
 * preço de tabela. **Ausência nunca vira desconto por acidente** — mesma lógica defensiva do
 * `PrecoAvulsaInfosimplesResolver::PADRAO` e do `MargemOnrResolver`.
 */
final class PrecoFontePorPlanoResolver
{
    public static function paraUsuario(string $chave, ?int $userId): ?float
    {
        $escada = (array) config("advocacia.precos_por_plano.{$chave}", []);

        if ($escada === [] || $userId === null) {
            return null;
        }

        $user = User::find($userId);

        if ($user === null) {
            return null;
        }

        $codigo = app(EntitlementService::class)->planoContratado($user)->codigo;

        return array_key_exists($codigo, $escada) ? (float) $escada[$codigo] : null;
    }
}
