<?php

namespace App\Services\Consultas\Pdpj;

use App\Models\IntegracaoStatus;

/**
 * Na busca por CNPJ, uma falha do PJe da PB não precisa esperar a queda total do portal.
 * A combinada do PDPJ atende os dois graus em uma única pesquisa do tribunal.
 */
final class ReservaTjpb
{
    public const DIRETA = 'tjpb_pje_primeiro_grau';

    public const RESERVA = 'pdpj_processos_tjpb';

    /**
     * O painel já fornece a leitura de saúde. Na composição lemos só as duas fontes elegíveis.
     *
     * @param  list<string>  $chaves
     * @param  array<string, string>|null  $estados
     */
    public static function cobre(array $chaves, ?array $estados = null): bool
    {
        $par = [self::DIRETA, self::RESERVA];
        if (array_diff($par, $chaves) !== [] || in_array('tjpb', (array) config('advocacia.pdpj_ao_lado_da_propria', []), true)) {
            return false;
        }

        $estados ??= IntegracaoStatus::aplicarPausaPorEnv(
            IntegracaoStatus::query()->whereIn('chave', $par)->get(),
        )->pluck('status', 'chave')->all();

        return ($estados[self::DIRETA] ?? null) === IntegracaoStatus::STATUS_DEGRADADO
            && ($estados[self::RESERVA] ?? null) === IntegracaoStatus::STATUS_OPERACIONAL
            && app(PdpjTransporte::class)->disponivel();
    }
}
