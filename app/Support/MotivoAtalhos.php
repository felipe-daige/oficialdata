<?php

namespace App\Support;

use App\Models\ConsultaLote;
use App\Models\User;
use Throwable;

/**
 * Dados dos atalhos do campo "Motivo da consulta" (Felipe, 15/12/2026).
 *
 * O campo de motivo (finalidade LGPD) é uma peça só em toda tela: o script global
 * `public/js/finalidade-contador.js` acha cada campo, põe o contador do mínimo e, embaixo, os
 * mesmos botões de atalho. Os layouts entregam a lista num `<script type="application/json"
 * id="motivo-atalhos-dados">` (partial `partials.motivo-atalhos`), e o script lê dali.
 *
 * - `atalhos`: `advocacia.sensivel.atalhos` (área logada) ou `atalhos_ficha` (marca de imóveis).
 * - `ultimo`: o último motivo que esta pessoa gravou numa consulta, quando não é um dos atalhos
 *   e passa do mínimo. Só na área logada: a Ficha tem banco próprio e cliente de outro público.
 * - `usado`: o mesmo último motivo, mesmo quando é o texto de um atalho. A gaveta de Adicionar do
 *   Estúdio já abre com ele preenchido (23/12/2026).
 */
class MotivoAtalhos
{
    public const PUBLICO_APP = 'app';

    public const PUBLICO_FICHA = 'ficha';

    /** @return array{atalhos: list<array{rotulo: string, texto: string}>, ultimo: ?string, usado: ?string, min: int} */
    public static function dados(?User $user, string $publico = self::PUBLICO_APP): array
    {
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $atalhos = self::atalhos($publico);
        $usado = $publico === self::PUBLICO_APP ? self::usado($user, $min) : null;

        return [
            'atalhos' => $atalhos,
            'ultimo' => self::foraDosAtalhos($usado, $atalhos),
            'usado' => $usado,
            'min' => $min,
        ];
    }

    /** @return list<array{rotulo: string, texto: string}> */
    public static function atalhos(string $publico = self::PUBLICO_APP): array
    {
        $lista = config($publico === self::PUBLICO_FICHA ? 'advocacia.sensivel.atalhos_ficha' : 'advocacia.sensivel.atalhos', []);

        return array_values(array_filter(array_map(
            fn ($a) => is_array($a) ? ['rotulo' => trim((string) ($a['rotulo'] ?? '')), 'texto' => (string) ($a['texto'] ?? '')] : null,
            is_array($lista) ? $lista : [],
        ), fn ($a) => $a && $a['rotulo'] !== '' && trim($a['texto']) !== ''));
    }

    private static function usado(?User $user, int $min): ?string
    {
        if (! $user) {
            return null;
        }

        try {
            $texto = ConsultaLote::query()
                ->where('user_id', $user->id)
                ->whereNotNull('sensivel_finalidade')
                ->latest('id')
                ->value('sensivel_finalidade');
        } catch (Throwable) {
            // Atalho é conforto: banco fora não pode derrubar o layout de todas as telas.
            return null;
        }

        $texto = trim((string) $texto);

        return mb_strlen($texto) < $min ? null : mb_substr($texto, 0, 2000);
    }

    /** @param list<array{rotulo: string, texto: string}> $atalhos */
    private static function foraDosAtalhos(?string $texto, array $atalhos): ?string
    {
        if ($texto === null) {
            return null;
        }

        $normalizar = fn (string $t) => mb_strtolower(trim($t));
        foreach ($atalhos as $a) {
            if ($normalizar($a['texto']) === $normalizar($texto)) {
                return null;
            }
        }

        return $texto;
    }
}
