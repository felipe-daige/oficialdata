<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vínculo entre dois processos — apenso declarado pela fonte.
 *
 * Monitorar o principal e não o apenso é cobertura falsa: o usuário paga achando que está coberto,
 * a decisão sai no apenso e o alerta nunca chega. A fonte conta o vínculo de graça na mesma
 * chamada; a tabela existe para que ele deixe de ser descartado.
 *
 * Spec: docs/verticais/advocacia/feats/apensos-e-processos-ligados.md
 */
class ProcessoVinculo extends Model
{
    use HasFactory;

    protected $table = 'processo_vinculos';

    /** O processo ligado está apensado A ESTE (veio em `apensos`). */
    public const TIPO_APENSO = 'apenso';

    /** ESTE processo está apensado ao ligado (veio em `apensado`). */
    public const TIPO_APENSADO_A = 'apensado_a';

    protected $fillable = [
        'processo_id', 'numero_cnj', 'tipo', 'classe', 'motivo',
        'vinculado_em', 'processo_ligado_id',
    ];

    protected $casts = [
        'vinculado_em' => 'date',
    ];

    public function processo(): BelongsTo
    {
        return $this->belongsTo(Processo::class);
    }

    public function ligado(): BelongsTo
    {
        return $this->belongsTo(Processo::class, 'processo_ligado_id');
    }

    public function numeroFormatado(): string
    {
        return Processo::formatarNumero($this->numero_cnj) ?? $this->numero_cnj;
    }

    public function rotulo(): string
    {
        return $this->tipo === self::TIPO_APENSADO_A
            ? 'Este processo está apensado a'
            : 'Apensado a este processo';
    }

    /**
     * Tribunal do ligado difere do processo? Vínculo com tribunal que não atendemos não pode ser
     * oferecido como monitorável — a tela precisa saber disso para explicar em vez de frustrar.
     */
    public function tribunal(): ?string
    {
        return Processo::tribunalDoNumero($this->numero_cnj);
    }
}
