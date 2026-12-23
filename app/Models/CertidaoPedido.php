<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pedido de certidão de 2 ETAPAS (docs/verticais/advocacia/certidoes.md fase 4). Os TJs cadastram
 * o pedido (etapa 1) e emitem o PDF dias úteis depois (etapa 2 = conferência/obter). Esta é a
 * máquina de estados: o follow-up job (VerificarCertidaoPedidoJob) polla a etapa 2 até concluir.
 *
 * `correlacao` (jsonb) guarda as chaves que divergem por tribunal (TJMS numero_pedido+data_pedido;
 * TJRJ numero_requerimento; TRF3 numero_certidao). Ao concluir, grava em `certidoes` (CertidaoRegistro).
 */
class CertidaoPedido extends Model
{
    protected $table = 'certidao_pedidos';

    // Máquina de estados.
    public const SOLICITADA = 'solicitada';    // etapa 1 feita, aguardando o tribunal processar

    public const PROCESSANDO = 'processando';  // etapa 2 tentada, tribunal ainda não emitiu

    public const DISPONIVEL = 'disponivel';    // etapa 2 emitiu — veredito + PDF capturados

    public const BAIXADA = 'baixada';          // PDF arquivado em Meus Arquivos + gravado em certidoes

    public const FALHOU = 'falhou';            // erro definitivo ou tentativas esgotadas

    // Modo de entrega da etapa 2 (docs/verticais/advocacia/certidoes.md).
    public const ENTREGA_PROTOCOLO = 'protocolo'; // re-consulta por nº (TJMS/TJRJ/TRF3)

    public const ENTREGA_EMAIL = 'email';         // tribunal manda o PDF na caixa de sistema (CJF)

    // Estados ainda em andamento (o sweep continua processando). DISPONIVEL entra: a etapa 2 já
    // emitiu (veredito+PDF em resultado_bloco) mas a persistência final ainda não concluiu — o
    // sweep retoma o arquivamento SEM re-consultar (barreira contra re-pagar o obter-certidao).
    public const ABERTOS = [self::SOLICITADA, self::PROCESSANDO, self::DISPONIVEL];

    protected $fillable = [
        'user_id', 'cliente_id', 'participante_id', 'alvo_tipo', 'alvo_documento',
        'tipo', 'entrega', 'slug_obter', 'estado', 'correlacao', 'alvo_contexto', 'tentativas', 'tentativas_tecnicas', 'proxima_verificacao_em',
        'status_certidao', 'certidao_codigo', 'arquivo_path', 'resultado_bloco', 'erro', 'consulta_lote_id',
        'solicitado_em', 'concluido_em', 'entregue_apos_estorno_em',
    ];

    public function entregaPorEmail(): bool
    {
        return $this->entrega === self::ENTREGA_EMAIL;
    }

    protected function casts(): array
    {
        return [
            'correlacao' => 'array',
            // Contexto do alvo congelado na etapa 1 (FonteContextoPedido): o que a etapa 2 não
            // devolve e o card precisa mostrar — matrícula, cartório, quebra do preço pago.
            'alvo_contexto' => 'array',
            'resultado_bloco' => 'array',
            'proxima_verificacao_em' => 'datetime',
            'solicitado_em' => 'datetime',
            'concluido_em' => 'datetime',
            // Marca contábil de prejuízo: o documento chegou depois de o valor ter voltado ao
            // cliente, e por decisão de negócio não é recobrado. Ver a migration que a criou.
            'entregue_apos_estorno_em' => 'datetime',
        ];
    }

    /** Pedidos abertos cuja verificação já venceu — alvo do sweep do scheduler. */
    public function scopeVencidos(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ABERTOS)
            ->where(function (Builder $q) {
                $q->whereNull('proxima_verificacao_em')
                    ->orWhere('proxima_verificacao_em', '<=', now());
            });
    }

    public function estaAberto(): bool
    {
        return in_array($this->estado, self::ABERTOS, true);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(ConsultaLote::class, 'consulta_lote_id');
    }

    public function filaParceiro(): ?string
    {
        // Cotações de cartório já têm correlação antes de ganhar um lote.
        return isset($this->correlacao['parceiro']) ? config('api.relatorios.fila') : $this->lote?->filaParceiro();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    /**
     * Pedidos abertos por e-mail que um documento DESTE tipo pode fechar.
     *
     * O casamento é por FAMÍLIA, não por igualdade: `certidao_trf` e `certidao_trf_criminal` são o
     * mesmo órgão (CJF) e chegam no mesmo e-mail — quem separa os dois é a classe lida no PDF
     * (`CertidaoPdf::classe()`), no ingestor. Aqui a pergunta é outra: "este PDF pertence a este
     * órgão?".
     *
     * `$tipo` nulo (remetente que não mapeia órgão) devolve consulta VAZIA de propósito: sem saber
     * de onde o documento veio, nenhum pedido é seguro de fechar.
     */
    public static function compativeisCom(?string $tipo): \Illuminate\Database\Eloquent\Builder
    {
        $q = static::where('entrega', self::ENTREGA_EMAIL)->whereIn('estado', self::ABERTOS);

        if ($tipo === null) {
            return $q->whereRaw('1 = 0');
        }

        // Família = o tipo e suas variantes de classe (`_criminal`, `_civel`).
        $familia = preg_replace('/_(criminal|civel)$/', '', $tipo);

        return $q->where(fn ($w) => $w->where('tipo', $familia)->orWhere('tipo', 'like', $familia.'\_%'));
    }
}
