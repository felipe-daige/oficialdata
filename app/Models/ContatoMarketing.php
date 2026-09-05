<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um contato feito por marketing com um cliente. Registro manual: o envio acontece fora do
 * sistema (wa.me, cliente de e-mail), aqui fica só o que foi feito e o que deu.
 */
class ContatoMarketing extends Model
{
    protected $table = 'contatos_marketing';

    public const CANAIS = [
        'whatsapp' => 'WhatsApp',
        'email' => 'E-mail',
        'telefone' => 'Telefone',
        'outro' => 'Outro',
    ];

    /**
     * `pendente` é o contato ABERTO: já falou, ainda não sabe o desfecho. Ele mantém o cliente
     * fora da fila de "nunca contatados" sem mentir que houve resposta.
     */
    public const RESULTADOS = [
        'pendente' => 'Aguardando resposta',
        'respondeu' => 'Respondeu',
        'sem_resposta' => 'Sem resposta',
        'agendado' => 'Reunião agendada',
        'convertido' => 'Virou cliente ativo',
        'descartado' => 'Não tem interesse',
    ];

    /**
     * Resultados que ENCERRAM o lead: virou cliente ou disse que não quer. Quem está em qualquer
     * outro estado continua na fila de trabalho, mesmo já tendo sido contatado.
     */
    public const RESULTADOS_ENCERRADOS = ['convertido', 'descartado'];

    protected $fillable = [
        'user_id', 'autor_id', 'canal', 'resultado', 'anotacao', 'contatado_em', 'proximo_contato_em',
    ];

    protected function casts(): array
    {
        return [
            'contatado_em' => 'datetime',
            'proximo_contato_em' => 'datetime',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function scopeDoCliente(Builder $q, int $userId): Builder
    {
        return $q->where('user_id', $userId);
    }

    public function canalLabel(): string
    {
        return self::CANAIS[$this->canal] ?? $this->canal;
    }

    public function resultadoLabel(): string
    {
        return self::RESULTADOS[$this->resultado] ?? $this->resultado;
    }

    /** O contato marcou um retorno que já venceu? */
    public function retornoAtrasado(): bool
    {
        return $this->proximo_contato_em !== null
            && ! in_array($this->resultado, self::RESULTADOS_ENCERRADOS, true)
            && $this->proximo_contato_em->isPast();
    }
}
