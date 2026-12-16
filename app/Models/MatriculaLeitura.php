<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma leitura por IA de uma matrícula já arquivada na conta. Spec: docs/produtos/leitura-matricula.md.
 *
 * A linha é a compra E o resultado. `UNIQUE (account_id, arquivo_sha256)`: o mesmo documento na
 * mesma conta é lido e cobrado uma vez só; o segundo pedido devolve esta linha a R$ 0.
 */
class MatriculaLeitura extends Model
{
    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_PROCESSANDO = 'processando';

    public const STATUS_CONCLUIDA = 'concluida';

    public const STATUS_ILEGIVEL = 'ilegivel';

    public const STATUS_FALHOU = 'falhou';

    /** PDF enviado pelo cliente, apagado no prazo ({@see \App\Support\Onr\PrazoArquivosEnviados}): sem resultado. */
    public const STATUS_APAGADA = 'apagada';

    /** Estados que ainda vão mudar sozinhos: o card faz polling enquanto a linha estiver aqui. */
    public const EM_ANDAMENTO = [self::STATUS_PENDENTE, self::STATUS_PROCESSANDO];

    /** `api`: pedido pela API pública (`POST /v1/consultas/{protocolo}/leitura`), preço próprio. `documento`: inclusa no documento do parceiro, sem débito. */
    public const ORIGENS = ['resultado', 'pedido', 'bens', 'relatorio', 'api', 'documento'];

    protected $table = 'matricula_leituras';

    protected $fillable = [
        'account_id', 'user_id', 'consulta_resultado_id', 'arquivo_path', 'arquivo_sha256', 'status',
        'leitura', 'alertas', 'recusados', 'motivo', 'modelo', 'tokens_entrada', 'tokens_saida',
        'custo_reais', 'segundos', 'valor_cobrado', 'saldo_transacao_id', 'estornado_em', 'origem',
    ];

    protected $casts = [
        'leitura' => 'array',
        'alertas' => 'array',
        'recusados' => 'integer',
        'tokens_entrada' => 'integer',
        'tokens_saida' => 'integer',
        'custo_reais' => 'decimal:4',
        'segundos' => 'decimal:1',
        'valor_cobrado' => 'decimal:2',
        'estornado_em' => 'datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function ator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resultado(): BelongsTo
    {
        return $this->belongsTo(ConsultaResultado::class, 'consulta_resultado_id');
    }

    public function emAndamento(): bool
    {
        return in_array($this->status, self::EM_ANDAMENTO, true);
    }

    public function concluida(): bool
    {
        return $this->status === self::STATUS_CONCLUIDA;
    }

    /** `ilegivel` e `falhou`: nada a entregar, valor estornado. */
    public function apagada(): bool
    {
        return $this->status === self::STATUS_APAGADA;
    }

    public function semLeitura(): bool
    {
        return in_array($this->status, [self::STATUS_ILEGIVEL, self::STATUS_FALHOU], true);
    }

    /** Número da matrícula como o documento traz, para descrição de extrato e título. */
    public function numeroMatricula(): ?string
    {
        $numero = trim((string) data_get($this->leitura, 'imovel.matricula', ''));

        return $numero !== '' ? $numero : null;
    }
}
