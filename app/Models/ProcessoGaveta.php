<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Gaveta de processos: nome dado pelo usuário a um grupo do acervo (ex.: o lote colado).
 *
 * É organização, não posse: `user_id` é o dono da conta e excluir a gaveta não toca o processo
 * nem o monitoramento (o pivô cai por cascade, o processo não).
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
class ProcessoGaveta extends Model
{
    protected $table = 'processo_gavetas';

    protected $fillable = ['user_id', 'nome', 'criado_por'];

    public function processos(): BelongsToMany
    {
        return $this->belongsToMany(Processo::class, 'processo_gaveta_itens', 'gaveta_id', 'processo_id');
    }

    /**
     * Acha ou cria a gaveta pelo nome aparado. `criado_por` só vale na criação: quem reusa a
     * gaveta de outro não a "herda".
     */
    public static function paraNome(int $userId, string $nome, ?int $criadoPor): self
    {
        return static::firstOrCreate(
            ['user_id' => $userId, 'nome' => trim($nome)],
            ['criado_por' => $criadoPor],
        );
    }
}
