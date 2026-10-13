<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountMember extends Model
{
    public const PAPEL_OWNER = 'owner';

    public const PAPEL_ADMIN = 'admin';

    public const PAPEL_OPERADOR = 'operador';

    public const PAPEL_LEITURA = 'leitura';

    public const PAPEIS = [
        self::PAPEL_OWNER,
        self::PAPEL_ADMIN,
        self::PAPEL_OPERADOR,
        self::PAPEL_LEITURA,
    ];

    public const MODULOS = ['painel', 'clientes', 'documentos', 'consultas', 'processos', 'relatorios', 'tarefas'];

    protected $fillable = [
        'account_id', 'user_id', 'papel', 'permissoes', 'convidado_por', 'entrou_em',
        'cota_reais', 'cota_definida_em',
    ];

    protected function casts(): array
    {
        return [
            'permissoes' => 'array',
            'entrou_em' => 'datetime',
            // `cota_reais` fica SEM cast numérico de propósito: `decimal:2` devolveria string
            // e `float` transformaria o null de "sem teto" em 0,00 — que é o teto mais
            // apertado que existe. Quem lê converte; quem grava usa o CotaMembroService.
            'cota_definida_em' => 'datetime',
        ];
    }

    /** Tem teto de gasto? Dono nunca tem: o caixa é dele. */
    public function temCota(): bool
    {
        return ! $this->isOwner() && $this->cota_reais !== null;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'convidado_por');
    }

    /** Trilha desta pessoa dentro desta conta. */
    public function atividades()
    {
        return AccountActivityLog::query()
            ->where('account_id', $this->account_id)
            ->where('actor_user_id', $this->user_id);
    }

    public function isOwner(): bool
    {
        return $this->papel === self::PAPEL_OWNER;
    }

    public function isAdmin(): bool
    {
        return in_array($this->papel, [self::PAPEL_OWNER, self::PAPEL_ADMIN], true);
    }

    public function isReadOnly(): bool
    {
        return $this->papel === self::PAPEL_LEITURA;
    }

    public function permits(string $modulo): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $permissoes = is_array($this->permissoes) ? $this->permissoes : [];

        // Módulo criado DEPOIS deste membership não existe no array gravado. Ausente não é
        // negado: cai no preset do papel, senão publicar um módulo novo revogaria acesso em
        // silêncio para todo mundo que já estava na conta.
        if (! array_key_exists($modulo, $permissoes)) {
            return (bool) (self::permissoesPadrao($this->papel)[$modulo] ?? false);
        }

        return (bool) $permissoes[$modulo];
    }

    /** @return array<string, bool> */
    public static function permissoesPadrao(string $papel): array
    {
        return match ($papel) {
            self::PAPEL_OWNER, self::PAPEL_ADMIN => array_fill_keys(self::MODULOS, true),
            self::PAPEL_OPERADOR => [
                'painel' => true,
                'clientes' => true,
                'documentos' => true,
                'consultas' => true,
                'processos' => true,
                'relatorios' => false,
                'tarefas' => true,
            ],
            default => [
                'painel' => true,
                'clientes' => true,
                'documentos' => true,
                'consultas' => false,
                'processos' => true,
                'relatorios' => true,
                'tarefas' => true,
            ],
        };
    }
}
