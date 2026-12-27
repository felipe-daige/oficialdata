<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bônus de qualificação de uma conta: respostas do formulário + triagem do atendimento.
 * Escritor único: App\Services\Comercial\BonusQualificacaoService. Spec:
 * docs/produtos/bonus-qualificacao.md.
 */
class TrialQualificacao extends Model
{
    protected $table = 'trial_qualificacoes';

    public const RESPONDIDO = 'respondido';

    public const REUNIAO = 'reuniao';

    public const WHATSAPP = 'whatsapp';

    public const NEGADO = 'negado';

    public const CONCLUIDO = 'concluido';

    /** Caminhos em que o atendimento ainda pode ser concluído (e pagar o 2º degrau). */
    public const EM_ATENDIMENTO = [self::REUNIAO, self::WHATSAPP];

    protected $fillable = [
        'account_id', 'user_id', 'respostas', 'status', 'valor_formulario', 'valor_atendimento',
        'triado_por', 'triado_em', 'reuniao_em', 'concluido_por', 'concluido_em', 'observacao_admin',
    ];

    protected function casts(): array
    {
        return [
            'respostas' => 'array',
            'valor_formulario' => 'float',
            'valor_atendimento' => 'float',
            'triado_em' => 'datetime',
            'reuniao_em' => 'datetime',
            'concluido_em' => 'datetime',
        ];
    }

    /** Pedidos que ainda esperam o admin: respondidos e os que estão em atendimento. */
    public function scopeAguardando(Builder $q): Builder
    {
        return $q->whereIn('status', [self::RESPONDIDO, ...self::EM_ATENDIMENTO]);
    }

    public function rotuloStatus(): string
    {
        return match ($this->status) {
            self::RESPONDIDO => 'Em análise',
            self::REUNIAO => 'Reunião',
            self::WHATSAPP => 'WhatsApp',
            self::CONCLUIDO => \App\Support\TrialOferta::ehManual($this->user?->trial_source) ? 'Trial aprovado' : 'Atendimento concluído',
            default => 'Negado',
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
