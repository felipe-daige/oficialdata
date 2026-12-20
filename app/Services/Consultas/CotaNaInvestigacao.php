<?php

namespace App\Services\Consultas;

use App\Models\User;
use App\Services\Consultas\Exceptions\UsoJustoAtingido;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\ContadorCota;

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

    /** A última unidade pode ter sido usada em outra aba desde que a oferta foi exibida. */
    public function reservarConfirmada(User $user, string $fonte, string $alvo, float $valor, ?float $confirmado): ?int
    {
        $reserva = $valor > 0 ? $this->reservar($user, $fonte, $alvo) : null;
        if ($reserva === null && $confirmado !== null && $valor > $confirmado + 0.001) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'preco_confirmado' => 'A cota ou o preço mudou. Confira o valor antes de buscar novamente.',
            ]);
        }

        return $reserva;
    }

    public function estornar(?int $registro): void
    {
        $this->franquia->estornarRegistro($registro);
    }

    /** Oferta de uma busca direta. A reserva só acontece após a confirmação do usuário. */
    public function oferta(User $user, string $fonte, float $valor): array
    {
        $s = $valor > 0 ? $this->franquia->situacao($user, $fonte) : null;
        $cota = isset($s['eixo']) ? ContadorCota::de(
            $user, $s['eixo'], $s['unidades_necessarias'], $valor, restante: $s['restante']
        ) : null;
        // O plano ilimitado tem uso justo, sem contador numérico no cartão.
        $cabe = ($s['status'] ?? null) === 'disponivel';

        return ['preco' => $cabe ? 0.0 : $valor, 'cota' => $cota, 'na_cota' => $cabe];
    }

    /** Para a TELA: a próxima consulta desta fonte sairia pela cota? Só lê. */
    public function cabe(User $user, string $fonte): bool
    {
        $r = $this->franquia->alocar($user, [['alvo' => '_tela', 'fonte' => $fonte]]);

        return $r['_tela|'.$fonte] ?? false;
    }
}
