<?php

namespace App\Models;

use App\Support\Documento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um pedido de Pesquisa Prévia no ONR, do nosso lado.
 *
 * 🔴 A linha nasce ANTES de o dinheiro sair. É ela que torna a reconciliação possível: sem
 * `protocolo`/`slug`/`cobranca_uuid` gravados, um erro no pagamento apaga a única pista de que o
 * pedido existe no portal.
 */
class PesquisaPreviaPedido extends Model
{
    use HasFactory;

    /** Aceito por nós e na fila serial da conta. */
    public const ENFILEIRADO = 'enfileirado';

    public const CRIADO = 'criado';

    public const PAGO = 'pago';

    public const ABERTOS = [self::ENFILEIRADO, self::CRIADO, self::PAGO];

    public const RESPONDIDO = 'respondido';

    public const VAZIO = 'vazio';

    public const FALHA = 'falha';

    /** 🔴 Dinheiro fora e a origem não confirma. NUNCA vira retry — vira chamado. */
    public const DIVERGENTE = 'divergente';

    /**
     * `erro.codigo` de um pagamento que pode ter acontecido: a chamada ao robô não voltou (timeout,
     * container inalcançável, pendura da origem). O pedido fica PAGO para nunca ser pago de novo, e a
     * conferência seguinte confirma — ver `PesquisaPreviaService::pagar()`.
     */
    public const ERRO_PAGAMENTO_SEM_CONFIRMACAO = 'PAGAMENTO_SEM_CONFIRMACAO';

    protected $table = 'pesquisa_previa_pedidos';

    protected $guarded = [];

    protected $casts = [
        'resultado' => 'array',
        'erro' => 'array',
        'valor_orcado' => 'decimal:2',
        'valor_pago' => 'decimal:2',
        'saldo_antes' => 'decimal:2',
        'saldo_depois' => 'decimal:2',
        'pago_em' => 'datetime',
        'respondido_em' => 'datetime',
        'conferido_em' => 'datetime',
    ];

    /** A próxima prévia da conta ONR pode ser de outro canal. */
    public function fila(): string
    {
        $id = $this->consulta_lote_id ?? ($this->referencia_tipo === 'consulta_lote' ? $this->referencia_id : null);
        if ($id !== null) {
            return ConsultaLote::find($id, ['id', 'origem', 'resultado_resumo'])?->filaParceiro() ?? 'rpa';
        }

        return 'rpa';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Pedido criado e não pago: recuperável, e é o que a varredura resolve antes de vencer. */
    public function scopePendentes(Builder $q): Builder
    {
        return $q->where('estado', self::CRIADO);
    }

    /** Pago e sem resposta ainda — o poll pode ter estourado, a origem continua trabalhando. */
    public function scopeEmAberto(Builder $q): Builder
    {
        return $q->whereIn('estado', self::ABERTOS);
    }

    /**
     * A chave que impede pagar duas vezes o mesmo pedido.
     *
     * 🔴 Inclui a REFERÊNCIA (o pedido do cliente), não só alvo+UF: dois levantamentos legítimos do
     * mesmo CPF na mesma UF em datas diferentes são pedidos diferentes e devem poder coexistir. O
     * que não pode é o mesmo pedido virar dois — retry de worker, clique duplo, reenfileiramento.
     */
    public static function chaveIdempotencia(
        int $userId,
        string $documento,
        string $uf,
        ?string $referenciaTipo,
        ?int $referenciaId,
    ): string {
        return implode(':', [
            $userId,
            Documento::normalizar($documento),
            strtoupper($uf),
            $referenciaTipo ?? 'avulso',
            $referenciaId ?? 'sem-ref',
        ]);
    }

    /** Já aconteceu alguma coisa no portal? A partir daqui abandonar deixa rastro lá. */
    public function tocouOPortal(): bool
    {
        return $this->protocolo !== null;
    }

    public function pagamentoSemConfirmacao(): bool
    {
        return ($this->erro['codigo'] ?? null) === self::ERRO_PAGAMENTO_SEM_CONFIRMACAO;
    }

    /** O dinheiro saiu? A prova é a queda de saldo, não o status que o portal devolveu. */
    public function debitou(): bool
    {
        return $this->saldo_antes !== null
            && $this->saldo_depois !== null
            && (float) $this->saldo_depois < (float) $this->saldo_antes;
    }
}
