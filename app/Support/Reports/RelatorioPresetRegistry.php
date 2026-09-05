<?php

namespace App\Support\Reports;

use App\Models\User;

/**
 * Presets de exportação por vertical (contador/advogado/imobiliária, hoje — mais chega junto de
 * `User::VISOES`). Fonte única do que muda entre um modelo e outro; hoje é só o bloco fiscal
 * (movimentação EFD/XML, crédito reforma, top produtos/CFOPs/notas — dado que só existe pra quem
 * importa SPED), mas o preset é o lugar certo pra pendurar a próxima diferença sem reabrir a view.
 *
 * Reusa `User::VISOES`/`VISOES_LABEL`/`VISOES_SEM_FISCAL` em vez de duplicar a lista de verticais —
 * vertical nova em `User` já nasce com preset (enxuto, até entrar num caso que precise de mais).
 */
final class RelatorioPresetRegistry
{
    /** A ordem visual das visões não decide qual modelo um relatório sem preset usa. */
    private const PRESET_PADRAO = 'contador';

    /** @return list<RelatorioPreset> */
    public static function todos(): array
    {
        return array_map(
            fn (string $slug) => self::resolver($slug),
            User::VISOES,
        );
    }

    public static function resolver(?string $slug): RelatorioPreset
    {
        $slug = in_array($slug, User::VISOES, true) ? $slug : self::PRESET_PADRAO;

        return new RelatorioPreset(
            slug: $slug,
            label: User::VISOES_LABEL[$slug] ?? ucfirst($slug),
            comFiscal: ! in_array($slug, User::VISOES_SEM_FISCAL, true),
        );
    }

    /** Vertical do usuário autenticado — mesma regra do menu (`visaoNavegacao()`). */
    public static function padraoParaUsuario(?User $user): string
    {
        $visao = $user?->visaoNavegacao();

        return in_array($visao, User::VISOES, true) ? $visao : self::PRESET_PADRAO;
    }
}
