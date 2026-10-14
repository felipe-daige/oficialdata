<?php

namespace App\Services\Consultas;

use App\Models\User;
use App\Services\Consultas\Exceptions\UsoJustoAtingido;
use App\Services\Entitlements\EntitlementService;

/**
 * Cota do plano nas portas da tela de investigação que debitam direto (sem lote): busca de CPF por
 * nome, descoberta de identidade por CPF e semente (telefone, e-mail, placa).
 *
 * Mesma regra do lote (`FranquiaCota`): dentro da cota sai a R$ 0 e grava uma linha no ledger; a
 * falha da origem devolve a unidade. Vale para QUALQUER plano com cota que cubra a fonte — no
 * jurídico, a localização é ordinária e já era gratuita no lote; aqui ela cobrava o excedente
 * mesmo com cota livre (corrigido em 2026-10-14).
 */
class CotaNaInvestigacao
{
    public function __construct(
        private readonly FranquiaCota $franquia,
        private readonly EntitlementService $ent,
    ) {}

    /** Id da reserva, ou `null` quando não coube (paga o preço normal). */
    public function reservar(User $user, string $fonte, string $alvo): ?int
    {
        $id = $this->franquia->reservarUma($user, $fonte, $alvo);
        if ($id === null && $this->ent->localizacaoIlimitada($user)
            && in_array($fonte, (array) config('planos.fontes_localizacao', []), true)) {
            throw new UsoJustoAtingido((int) $this->ent->localizacaoTetoDia($user));
        }

        return $id;
    }

    public function estornar(?int $registro): void
    {
        $this->franquia->estornarRegistro($registro);
    }

    /** Para a TELA: a próxima consulta desta fonte sairia pela cota? Só lê. */
    public function cabe(User $user, string $fonte): bool
    {
        $r = $this->franquia->alocar($user, [['alvo' => '_tela', 'fonte' => $fonte]]);

        return $r['_tela|'.$fonte] ?? false;
    }
}
