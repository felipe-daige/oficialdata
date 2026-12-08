<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminActionLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'admin_user_id', 'target_user_id', 'acao', 'motivo', 'detalhe', 'ip', 'created_at',
    ];

    protected $casts = [
        'detalhe' => 'array',
        'created_at' => 'datetime',
    ];

    public function getAcaoLabelAttribute(): string
    {
        return match ($this->acao) {
            'creditar' => 'Saldo adicionado',
            'nfse_emitida' => 'Nota fiscal emitida',
            'nfse_cancelada' => 'Nota fiscal cancelada',
            'debitar' => 'Saldo debitado',
            'dispensar_primeiro_deposito_fontes' => 'Primeiro depósito dispensado para consultas',
            'exigir_primeiro_deposito_fontes' => 'Primeiro depósito exigido para consultas',
            'liberar_api' => 'Acesso à API liberado',
            'revogar_acesso_api' => 'Acesso à API revogado',
            'liberar_assistente' => 'Clara liberada para a conta',
            'revogar_assistente' => 'Clara retirada da conta',
            'assinatura_editar' => 'Assinatura atualizada',
            'assinatura_remover' => 'Assinatura removida',
            'trial_editar' => 'Período de teste atualizado',
            'trial_aprovar' => 'Período de teste aprovado',
            'bloquear' => 'Usuário bloqueado',
            'desbloquear' => 'Usuário desbloqueado',
            'usuario_criar' => 'Usuário criado',
            'usuario_editar' => 'Cadastro do usuário atualizado',
            'usuario_anonimizar' => 'Dados do usuário anonimizados',
            'promover_admin' => 'Permissão de administrador concedida',
            'rebaixar_admin' => 'Permissão de administrador removida',
            'promover_marketing' => 'Permissão de marketing concedida',
            'rebaixar_marketing' => 'Permissão de marketing removida',
            'fontes_sensiveis_definir' => 'Acesso a fontes sensíveis atualizado',
            'impersonar' => 'Acesso como usuário iniciado',
            'impersonar_sair' => 'Acesso como usuário encerrado',
            'fonte_precos_editar' => 'Preços da fonte atualizados',
            'movimentacao_rotulo_classificar' => 'Rótulo de movimentação classificado',
            'plano_editar' => 'Plano atualizado',
            'kit_criar' => 'Kit criado',
            'kit_editar' => 'Kit atualizado',
            'kit_excluir' => 'Kit excluído',
            'cadastro_opcoes_importar' => 'Opções de cadastro importadas',
            'cadastro_opcao_criar' => 'Opção de cadastro criada',
            'cadastro_opcao_editar' => 'Opção de cadastro atualizada',
            'cadastro_opcao_desativar' => 'Opção de cadastro desativada',
            'ver_conversa_assistente' => 'Conversa do assistente lida',
            default => \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', (string) $this->acao)),
        };
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function alvo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
