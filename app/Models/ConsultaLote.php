<?php

namespace App\Models;

use App\Support\SystemCriticalError;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConsultaLote extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (self $lote): void {
            if (! app()->bound(\App\Support\AccountContext::class)) {
                return;
            }
            $contexto = app(\App\Support\AccountContext::class);
            if ((int) $contexto->account()->owner_user_id !== (int) $lote->user_id) {
                return;
            }
            // Registra autoria também quando a consulta não debita saldo.
            AccountActivityLog::create([
                'account_id' => $contexto->account()->id,
                'actor_user_id' => $contexto->actor()->id,
                'acao' => \App\Support\TrilhaConta::CONSULTA_CRIADA,
                'subject_type' => self::class,
                'subject_id' => $lote->id,
                'detalhes' => ['titulo' => 'Consulta criada', 'lote_id' => $lote->id],
                'created_at' => now(),
            ]);
        });
    }

    protected $table = 'consulta_lotes';

    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_PROCESSANDO = 'processando';

    public const STATUS_FINALIZADO = 'finalizado';

    public const STATUS_CONCLUIDO = 'concluido';

    public const STATUS_ERRO = 'erro';

    /**
     * Lote criado por integração externa (`POST /v1/consultas/{slug}`), não pela tela.
     *
     * 🔴 É o que decide se o webhook de conclusão dispara. A mesma fonte é vendida nos dois lugares,
     * e sem esta marca o ERP do cliente reagiria a um clique que uma pessoa deu no navegador.
     */
    public const ORIGEM_API = 'api';

    /**
     * Lote aberto por um pedido de relatório (`relatorio_pedidos`). Nasce a R$ 0: quem cobra é o
     * pedido, uma vez. Sem esta marca o aviso de "consulta concluída" mandaria um e-mail por etapa.
     */
    public const ORIGEM_RELATORIO = 'relatorio';

    /**
     * Documento do ONR pedido por parceiro isento pela API de documentos (`/v1/documentos`). Nasce a R$ 0:
     * quem cobra é o parceiro, do cliente dele. Sem e-mail de "consulta concluída" para a conta parceira.
     */
    public const ORIGEM_PARCEIRO = 'parceiro';

    /**
     * Um estado da Pesquisa Prévia NACIONAL (`PesquisaNacional`). Nasce a R$ 0: quem cobra é o pedido
     * nacional, e quem avisa também, não um e-mail por estado.
     */
    public const ORIGEM_PREVIA_NACIONAL = 'previa_nacional';

    protected $fillable = [
        'user_id',
        'cliente_id',
        'plano_id',
        'status',
        'total_participantes',
        'creditos_cobrados',
        'tab_id',
        'origem',
        'resultado_resumo',
        'fontes_selecionadas',
        'sensivel_finalidade',
        'sensivel_base_legal',
        'sensivel_declarado_em',
        'error_code',
        'error_message',
        'processado_em',
    ];

    protected $casts = [
        'total_participantes' => 'integer',
        'creditos_cobrados' => 'float',
        'resultado_resumo' => 'array',
        'fontes_selecionadas' => 'array',
        'sensivel_declarado_em' => 'datetime',
        'processado_em' => 'datetime',
    ];

    /**
     * Lote avulso por fontes (à la carte, vertical advocacia). Discriminador entre os três
     * tipos de lote: plano (plano_id set), clearance (plano_id null + fontes null) e
     * avulso (plano_id null + fontes_selecionadas set).
     */
    public function ehAvulsoPorFontes(): bool
    {
        return $this->plano_id === null && $this->fontes_selecionadas !== null;
    }

    /**
     * Lotes do produto Consulta CNPJ/CPF — os dois formatos: plano (escada antiga) e à la carte
     * por fontes. Filtrar só por `plano_id` não basta desde a migração à la carte: o lote novo
     * nasce com `plano_id` null e sumia do histórico.
     */
    public function scopeDeConsulta($query)
    {
        return $query->where(fn ($q) => $q
            ->whereNotNull('consulta_lotes.plano_id')
            ->orWhereNotNull('consulta_lotes.fontes_selecionadas'));
    }

    /**
     * Lotes do produto Clearance DF-e: sem plano E sem fontes selecionadas.
     */
    public function scopeDeClearance($query)
    {
        return $query->whereNull('consulta_lotes.plano_id')
            ->whereNull('consulta_lotes.fontes_selecionadas');
    }

    /**
     * Alvos que um lote de `gratuitos()` soma no dia: todos quando nada foi cobrado, ou só os alvos
     * com fonte grátis que o lote misto guardou (`ExecutarLoteAvulsoService`, 24/12/2026).
     */
    public const ALVOS_GRATIS = "CASE WHEN creditos_cobrados > 0 THEN COALESCE((resultado_resumo->>'gratis_no_dia')::int, 0) ELSE total_participantes END";

    /**
     * Lotes que o usuário consultou SEM PAGAR — o que o cap de consultas gratuitas conta.
     *
     * São três formas, e contar só uma torna o cap contornável trocando de tela:
     *   1. lote do plano `gratuito` (escada antiga);
     *   2. lote à la carte cujo total cobrado foi zero (seleção só de fontes grátis, hoje
     *      `cadastro`) — daí o `ehAvulsoPorFontes` em SQL, que também exclui o clearance
     *      (plano_id null + fontes null) de cair aqui por engano;
     *   3. lote à la carte com fonte paga e fonte grátis juntas, pelos alvos de `ALVOS_GRATIS`.
     * Lote em erro não conta (não houve consulta).
     */
    public function scopeGratuitos($query, ?int $planoGratuitoId)
    {
        return $query->where('status', '!=', self::STATUS_ERRO)
            ->where(fn ($q) => $q
                ->when($planoGratuitoId !== null, fn ($p) => $p->orWhere('plano_id', $planoGratuitoId))
                ->orWhere(fn ($avulso) => $avulso
                    ->whereNull('plano_id')
                    ->whereNotNull('fontes_selecionadas')
                    ->where(fn ($custo) => $custo->where('creditos_cobrados', '<=', 0)
                        ->orWhereNotNull('resultado_resumo->gratis_no_dia'))));
    }

    /** Retomadas seguem a origem do lote, inclusive após o fechamento. */
    public function filaParceiro(): ?string
    {
        if ($this->origem === self::ORIGEM_PARCEIRO) {
            return data_get($this->resultado_resumo, 'documento_parceiro.doc') === \App\Services\Api\DocumentosPessoaApi::NACIONAL
                ? config('api.busca_nacional.fila')
                : config('api.relatorios.fila');
        }

        return $this->origem === self::ORIGEM_RELATORIO && ($this->resultado_resumo['relatorio_parceiro'] ?? false)
            ? config('api.relatorios.fila') : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Cliente associado (opcional).
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * Plano de consulta utilizado.
     */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(MonitoramentoPlano::class, 'plano_id');
    }

    /**
     * Participantes incluídos neste lote.
     */
    public function participantes(): BelongsToMany
    {
        return $this->belongsToMany(Participante::class, 'consulta_lote_participantes', 'consulta_lote_id', 'participante_id')
            ->withPivot('created_at');
    }

    /**
     * Resultados individuais das consultas (um por participante).
     */
    public function resultados(): HasMany
    {
        return $this->hasMany(ConsultaResultado::class, 'consulta_lote_id');
    }

    /**
     * Ciclo de monitoramento contínuo que gerou este lote (se houver).
     * Usado pra marcar a origem "monitoramento" no histórico.
     */
    public function monitoramentoConsulta(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MonitoramentoConsulta::class, 'consulta_lote_id');
    }

    /**
     * Verifica se há resultados disponíveis para gerar relatório.
     */
    public function hasResultados(): bool
    {
        return $this->resultados()->where('status', ConsultaResultado::STATUS_SUCESSO)->exists();
    }

    /**
     * Quanto voltou para o saldo por causa deste lote (R$, sempre ≥ 0).
     *
     * O estorno é lançado no ledger com `source_type`/`source_id` apontando para o lote
     * (`FecharLoteService`, `PendenciaService`, `CertidaoPedidoService`, retry), então o valor é
     * somável sem heurística de texto.
     */
    public function totalEstornado(): float
    {
        return (float) \App\Models\SaldoTransacao::query()
            ->where('source_type', self::class)
            ->where('source_id', $this->getKey())
            ->where('type', 'consulta_refund')
            ->sum('amount');
    }

    /**
     * O que o cliente REALMENTE pagou: cobrado menos estornado.
     *
     * 🔴 `creditos_cobrados` é o débito da abertura do lote e **não sabe de estorno**. No lote #354
     * (2026-08-21) o tile de resumo anunciava "Custo R$ 43,00 · total cobrado" numa consulta que
     * falhou e foi devolvida no mesmo minuto — o número mais visível da tela, sobre dinheiro, e
     * errado por R$ 43,00. O contrário do que o resto da página dizia.
     *
     * `max(0, …)` porque estorno manual pode, na aritmética, passar do débito original; custo
     * negativo não significa nada para quem lê.
     */
    public function custoLiquido(): float
    {
        return max(0.0, (float) ($this->creditos_cobrados ?? 0) - $this->totalEstornado());
    }

    /**
     * Conta resultados por status.
     */
    public function getContadoresResultados(): array
    {
        return [
            'total' => $this->resultados()->count(),
            'sucesso' => $this->resultados()->where('status', ConsultaResultado::STATUS_SUCESSO)->count(),
            'erro' => $this->resultados()->whereIn('status', [ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT])->count(),
            'pendente' => $this->resultados()->where('status', ConsultaResultado::STATUS_PENDENTE)->count(),
        ];
    }

    /**
     * Identifica a entidade consultada pelos vínculos persistidos nos resultados.
     */
    public function tipoAlvosConsultados(): string
    {
        $contagens = $this->resultados()
            ->selectRaw('COUNT(cliente_id) AS clientes, COUNT(participante_id) AS participantes')
            ->first();
        $temClientes = (int) ($contagens?->clientes ?? 0) > 0;
        $temParticipantes = (int) ($contagens?->participantes ?? 0) > 0;

        return match (true) {
            $temClientes && $temParticipantes => 'misto',
            $temClientes => 'cliente',
            default => 'participante',
        };
    }

    /**
     * Verifica se o lote está em processamento.
     */
    public function isProcessando(): bool
    {
        return $this->status === self::STATUS_PROCESSANDO;
    }

    /**
     * Verifica se o lote foi concluído.
     */
    public function isConcluido(): bool
    {
        return $this->isFinalizado();
    }

    /**
     * Verifica se o lote foi finalizado com sucesso.
     */
    public function isFinalizado(): bool
    {
        return self::isSuccessfulStatus($this->status);
    }

    /**
     * Verifica se o lote teve erro.
     */
    public function isErro(): bool
    {
        return $this->status === self::STATUS_ERRO;
    }

    /**
     * Status de sucesso aceitos para compatibilidade.
     */
    public static function successfulStatuses(): array
    {
        return [
            self::STATUS_FINALIZADO,
            self::STATUS_CONCLUIDO,
        ];
    }

    /**
     * Verifica se o valor representa um status terminal de sucesso.
     */
    public static function isSuccessfulStatus(?string $status): bool
    {
        return in_array($status, self::successfulStatuses(), true);
    }

    /**
     * Normaliza o status legado para a semântica atual.
     */
    public static function normalizeStatus(?string $status): string
    {
        if (self::isSuccessfulStatus($status)) {
            return self::STATUS_FINALIZADO;
        }

        return $status ?: self::STATUS_PENDENTE;
    }

    /**
     * Retorna label legível para o status.
     */
    public static function statusLabel(?string $status): string
    {
        return match (self::normalizeStatus($status)) {
            self::STATUS_PROCESSANDO => 'Processando',
            self::STATUS_FINALIZADO => 'Finalizado',
            self::STATUS_ERRO => 'Erro',
            default => 'Pendente',
        };
    }

    /**
     * Retorna a badge de status formatada.
     */
    public function getStatusBadgeAttribute(): array
    {
        return match (self::normalizeStatus($this->status)) {
            self::STATUS_PENDENTE => ['label' => 'Pendente', 'class' => 'bg-gray-100 text-gray-800'],
            self::STATUS_PROCESSANDO => ['label' => 'Processando', 'class' => 'bg-blue-100 text-blue-800'],
            self::STATUS_FINALIZADO => ['label' => 'Finalizado', 'class' => 'bg-green-100 text-green-800'],
            self::STATUS_ERRO => ['label' => 'Erro', 'class' => 'bg-red-100 text-red-800'],
            default => ['label' => $this->status, 'class' => 'bg-gray-100 text-gray-800'],
        };
    }

    /**
     * Retorna o erro pronto para exibição pública.
     *
     * @return array<string, string>
     */
    public function publicErrorUi(array $context = []): array
    {
        $defaultContext = [
            'context' => 'consulta-lote',
            'reference' => $this->id ? 'Lote #'.$this->id : null,
        ];

        return app(SystemCriticalError::class)->forAsyncFailure(
            $this->error_message,
            $this->error_code,
            array_merge($defaultContext, $context)
        );
    }

    public function publicErrorMessage(array $context = []): string
    {
        return $this->publicErrorUi($context)['message'];
    }
}
