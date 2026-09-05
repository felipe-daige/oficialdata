<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Fontes que o plano do comprador INCLUI — preço R$ 0, sem entrar em desconto, kit ou rateio.
 *
 * Existe porque a escada `preco_avulsa_infosimples` é um número único para a categoria inteira:
 * zerá-la para dar UMA fonte de brinde no tier de cima daria TODAS de graça. A inclusão é por
 * CHAVE, declarada em `SubscriptionPlan.capabilities.fontes_inclusas`, e some junto com o plano.
 *
 * Decisões comerciais: `participacao_societaria` entrou no Corporativo (`enterprise`) em
 * 2026-08-23; desde 2026-09-01, todas as fontes da ponte Telegram/Skynet também são inclusas.
 * A lista explícita continua na capability para a inclusão ser auditável e para uma fonte nova
 * não virar gratuita por acidente.
 *
 * 🔴 **Fonte de repasse (`FontePrecoDinamico`) nunca pode ser inclusa.** Matrícula e certidão de
 * inteiro teor são emolumento cotado no cartório: incluir no plano seria pagar o cartório do nosso
 * bolso a cada pedido. O guard não vive aqui — vive em `CatalogoFontesAvulsas::inclusaNoPlano()`,
 * que é quem conhece o registry —, mas a regra é desta categoria e está escrita nos dois lados.
 */
final class FontesInclusasResolver
{
    /**
     * Plano sem a capability não inclui nada. Ausência nunca vira brinde por acidente — mesma
     * lógica defensiva do `PrecoAvulsaInfosimplesResolver::PADRAO`.
     *
     * @return array<int, string>
     */
    public static function paraUsuario(?int $userId): array
    {
        if ($userId === null) {
            return [];
        }

        $user = User::find($userId);

        if ($user === null) {
            return [];
        }

        return app(EntitlementService::class)->fontesInclusas($user);
    }
}
