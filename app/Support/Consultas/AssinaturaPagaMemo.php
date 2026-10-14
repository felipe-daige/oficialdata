<?php

namespace App\Support\Consultas;

/**
 * "O comprador tem assinatura PAGA vigente?" — respondido uma vez por usuário, por request ou job.
 *
 * Registrado como `scoped` no `AppServiceProvider`: o container zera a instância a cada request e
 * a cada job da fila. É isso que torna seguro guardar dado de usuário aqui — o worker é processo
 * longo, e um memo estático cobraria o próximo cliente com o plano de quem veio antes.
 *
 * Existe porque {@see AcordoComercial::piso()} é chamado por fonte, e o catálogo precifica ~150
 * fontes por tela: medido em 2026-10-14, ~1.000 das 1.180 queries da tela de fontes eram esta
 * pergunta repetida (3,6 s de servidor; o "Consultar novamente" do lote 930 levou 8,5 s).
 */
final class AssinaturaPagaMemo
{
    /** @var array<int, bool> */
    private array $porUsuario = [];

    /** @param  \Closure(): bool  $resolver */
    public function de(int $userId, \Closure $resolver): bool
    {
        return $this->porUsuario[$userId] ??= (bool) $resolver();
    }
}
