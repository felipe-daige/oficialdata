<?php

namespace App\Services\Monitoramento;

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\ProcessoAvisoEntrega;
use App\Models\ProcessoAvisoPreferencia;
use App\Models\User;
use App\Support\TelefoneBr;

/** Revalida o destinatário e o contato no instante da entrega, por evento. */
class ValidarEntregaProcessual
{
    /** @return array{usuario:?User, telefone:?string, estado:?string, motivo:?string} */
    public function verificar(ProcessoAvisoEntrega $entrega): array
    {
        $entrega->loadMissing('evento.processo');
        $processo = $entrega->evento?->processo;
        $usuario = User::find($entrega->user_id);
        $preferencia = ProcessoAvisoPreferencia::whereKey($entrega->user_id)->first();
        $conta = $processo ? Account::where('owner_user_id', $processo->user_id)->first() : null;
        $membro = $conta ? AccountMember::where('account_id', $conta->id)
            ->where('user_id', $entrega->user_id)->first() : null;
        if (! $processo || $processo->arquivado_em || ! $usuario || ! $preferencia?->ativo
            || ! $membro?->permits('processos') || $usuario->bloqueado_em || $usuario->anonimizado_em) {
            return ['usuario' => null, 'telefone' => null, 'estado' => 'suprimido',
                'motivo' => 'Acesso, processo ou preferência revogados'];
        }
        if ($entrega->canal === 'email') {
            if (! $usuario->alertas_monitoramento || ! $usuario->email) {
                return ['usuario' => null, 'telefone' => null, 'estado' => 'indisponivel', 'motivo' => 'E-mail indisponível'];
            }

            return ['usuario' => $usuario, 'telefone' => null, 'estado' => null, 'motivo' => null];
        }
        if ($entrega->canal === 'whatsapp') {
            if (! $preferencia->whatsapp_optin || ! $usuario->whatsapp_avisos
                || ! config('services.evolution.avisos_ativo')) {
                return ['usuario' => null, 'telefone' => null, 'estado' => 'suprimido', 'motivo' => 'Canal desligado'];
            }
            $telefone = TelefoneBr::canonico($usuario->telefone);
            if (! TelefoneBr::ehCelular($telefone)) {
                return ['usuario' => null, 'telefone' => null, 'estado' => 'indisponivel', 'motivo' => 'Celular inválido'];
            }

            return ['usuario' => $usuario, 'telefone' => $telefone, 'estado' => null, 'motivo' => null];
        }

        return ['usuario' => null, 'telefone' => null, 'estado' => 'indisponivel', 'motivo' => 'Canal inválido'];
    }
}
