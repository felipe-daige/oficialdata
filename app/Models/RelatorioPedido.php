<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um pedido de relatório de pessoa ou empresa (R1). Spec: docs/produtos/relatorios/r1-pessoa-empresa.md.
 *
 * O pedido é a COMPRA: cobra uma vez, e os lotes de consulta que ele abre nascem a R$ 0. O job
 * (`GerarRelatorioJob`) anda pelas `ETAPAS` e a linha guarda o resultado — semáforo, achados,
 * arquivo e hash — para a tela reoferecer o download sem regerar.
 */
class RelatorioPedido extends Model
{
    public const STATUS_FILA = 'fila';

    public const STATUS_PROCESSANDO = 'processando';

    public const STATUS_AGUARDANDO_DADOS = 'aguardando_dados';

    public const STATUS_PRONTO = 'pronto';

    public const STATUS_FALHOU = 'falhou';

    /** Vigia até a escritura: base feita, acompanhando o vendedor até a véspera (semanas, não minutos). */
    public const STATUS_VIGIANDO = 'vigiando';

    /** Estados em que um novo pedido para o mesmo documento seria compra repetida. */
    public const ABERTOS = [self::STATUS_FILA, self::STATUS_PROCESSANDO, self::STATUS_AGUARDANDO_DADOS, self::STATUS_VIGIANDO];

    public const ETAPA_IDENTIFICACAO = 'identificacao';

    public const ETAPA_PRINCIPAL = 'principal';

    public const ETAPA_PROCESSOS = 'processos';

    public const ETAPA_MONTAGEM = 'montagem';

    /** Vigia: rodadas semanais, véspera e relatório final ({@see \App\Services\Relatorios\VigiaImovel}). */
    public const ETAPA_VIGIA = 'vigia';

    public const ETAPAS = [
        self::ETAPA_IDENTIFICACAO => 'Identificação',
        self::ETAPA_PRINCIPAL => 'Certidões',
        self::ETAPA_PROCESSOS => 'Processos',
        self::ETAPA_MONTAGEM => 'Montagem',
    ];

    /** Tipos vendidos e o nome de cada um na tela, no extrato e no histórico. */
    public const TIPOS = [
        'completo' => 'Completo',
        'essencial' => 'Essencial',
        'bens' => 'Busca de bens',
        'inquilino' => 'Inquilino',
        'imovel' => 'Compra de imóvel',
    ];

    /** Para que o cliente quer conhecer o alvo (modelo Conhecer): a pergunta que o relatório responde. */
    public const RELACOES = [
        'cliente' => 'Posso Aceitar Este Cliente?',
        'fornecedor' => 'Posso Contratar Este Fornecedor?',
        'parceiro' => 'Posso Fechar com Este Parceiro?',
        'devedor' => 'Vale a Pena Cobrar?',
    ];

    /** Nome das etapas por tipo: a máquina é a mesma, o que cada etapa faz muda. */
    private const ETAPAS_POR_TIPO = [
        'bens' => [self::ETAPA_IDENTIFICACAO => 'Identificação', self::ETAPA_PRINCIPAL => 'Patrimônio', self::ETAPA_PROCESSOS => 'Aprofundamento', self::ETAPA_MONTAGEM => 'Montagem'],
        'inquilino' => [self::ETAPA_IDENTIFICACAO => 'Identificação', self::ETAPA_PRINCIPAL => 'Crédito e certidões', self::ETAPA_PROCESSOS => 'Processos', self::ETAPA_MONTAGEM => 'Montagem'],
        'imovel' => [self::ETAPA_IDENTIFICACAO => 'Matrícula', self::ETAPA_PRINCIPAL => 'Leitura', self::ETAPA_PROCESSOS => 'Vendedores e prefeitura', self::ETAPA_MONTAGEM => 'Montagem'],
    ];

    /** Kit da escritura (imovel, modo escritura): o inteiro teor no cartório, a conferência e as certidões. */
    /** Vigia até a escritura (imovel, modo vigia): até a base; depois a área lê a agenda do vigia. */
    public const ETAPAS_VIGIA = [self::ETAPA_IDENTIFICACAO => 'Matrícula', self::ETAPA_PRINCIPAL => 'Leitura', self::ETAPA_PROCESSOS => 'Primeira consulta', self::ETAPA_MONTAGEM => 'Começo da vigia'];

    public const ETAPAS_ESCRITURA = [self::ETAPA_IDENTIFICACAO => 'Cartório', self::ETAPA_PRINCIPAL => 'Conferência', self::ETAPA_PROCESSOS => 'Certidões do vendedor', self::ETAPA_MONTAGEM => 'Montagem'];

    public const SEMAFORO_VERDE = 'verde';

    public const SEMAFORO_AMARELO = 'amarelo';

    public const SEMAFORO_VERMELHO = 'vermelho';

    protected $table = 'relatorio_pedidos';

    protected $fillable = [
        'user_id', 'account_id', 'ator_user_id', 'tipo', 'documento', 'tipo_pessoa', 'nome_informado',
        'ufs', 'finalidade', 'alvo_tipo', 'alvo_id', 'status', 'etapa', 'etapa_iniciada_em',
        'dados_identificacao', 'lotes', 'composicao', 'semaforo', 'achados', 'leitura_ia',
        'preco_cobrado', 'saldo_transacao_id', 'estornado_em', 'arquivo_path', 'hash_doc', 'paginas',
        'erro', 'concluido_em',
    ];

    protected $casts = [
        'ufs' => 'array',
        'dados_identificacao' => 'array',
        'lotes' => 'array',
        'composicao' => 'array',
        'achados' => 'array',
        'preco_cobrado' => 'decimal:2',
        'etapa_iniciada_em' => 'datetime',
        'estornado_em' => 'datetime',
        'concluido_em' => 'datetime',
    ];

    protected $attributes = [
        'ufs' => '[]',
        'lotes' => '{}',
        'status' => self::STATUS_FILA,
        'etapa' => self::ETAPA_IDENTIFICACAO,
        'tipo' => 'essencial',
    ];

    /** Projeção de leitura usada por Relatórios e Documentos. Só os ramos usados pelos rótulos. */
    public function scopeParaListagem(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->select(['id', 'tipo', 'documento', 'tipo_pessoa', 'nome_informado', 'status', 'etapa', 'arquivo_path'])
            ->selectRaw("jsonb_build_object('nome', dados_identificacao->'nome') as dados_identificacao,
                jsonb_build_object(
                    'opcoes', jsonb_build_object('modo', composicao #> '{opcoes,modo}',
                        'modelo', composicao #> '{opcoes,modelo}', 'relacao', composicao #> '{opcoes,relacao}'),
                    'socio_anexo', jsonb_build_object('pedido_origem_id', composicao #> '{socio_anexo,pedido_origem_id}'),
                    'cobertura_entregue', jsonb_build_object('parcial', composicao #> '{cobertura_entregue,parcial}'),
                    'retencao', jsonb_build_object('excluido_em', composicao #> '{retencao,excluido_em}')
                ) as composicao");
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A mesma conta pode pedir pela tela. Só a API grava a referência idempotente. */
    public function filaParceiro(): ?string
    {
        return isset($this->composicao['referencia_parceiro']) ? config('api.relatorios.fila') : null;
    }

    public function aberto(): bool
    {
        return in_array($this->status, self::ABERTOS, true);
    }

    public function pronto(): bool
    {
        return $this->status === self::STATUS_PRONTO && filled($this->arquivo_path);
    }

    /** Lotes abertos por esta etapa (ids). */
    public function lotesDa(string $etapa): array
    {
        return array_values(array_map('intval', (array) (($this->lotes ?? [])[$etapa] ?? [])));
    }

    /** Todos os lotes de consulta do pedido, na ordem das etapas (expansões de página fora). */
    public function todosLotes(): array
    {
        $ids = [];
        foreach (array_keys(self::ETAPAS) as $etapa) {
            $ids = array_merge($ids, $this->lotesDa($etapa));
        }
        // Vigia: as rodadas, a final e a matrícula da véspera (`vigia-*`) também são lotes do pedido.
        foreach (array_keys((array) ($this->lotes ?? [])) as $etapa) {
            if (str_starts_with((string) $etapa, 'vigia-')) {
                $ids = array_merge($ids, $this->lotesDa((string) $etapa));
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<string, string> */
    public function rotulosEtapas(): array
    {
        if ($this->tipo === 'imovel' && data_get($this->composicao, 'opcoes.modo') === 'escritura') {
            return self::ETAPAS_ESCRITURA;
        }
        if ($this->tipo === 'imovel' && data_get($this->composicao, 'opcoes.modo') === 'vigia') {
            return self::ETAPAS_VIGIA;
        }

        return self::ETAPAS_POR_TIPO[$this->tipo] ?? self::ETAPAS;
    }

    public function rotuloTipo(): string
    {
        if (data_get($this->composicao, 'socio_anexo.pedido_origem_id') !== null) {
            return 'Anexo de sócio · Busca de bens';
        }
        if ($this->conhecer()) {
            return $this->tipo_pessoa === 'PJ' ? 'Conhecer Empresa' : 'Conhecer Pessoa';
        }

        return self::TIPOS[$this->tipo] ?? 'Essencial';
    }

    /** Modelo Conhecer: a linha guarda `tipo = essencial`, quem distingue é a composição. */
    public function conhecer(): bool
    {
        return data_get($this->composicao, 'opcoes.modelo') === 'conhecer';
    }

    public function relacao(): string
    {
        return (string) data_get($this->composicao, 'opcoes.relacao', '');
    }

    public function pergunta(): string
    {
        return self::RELACOES[$this->relacao()] ?? '';
    }

    public function rotuloStatus(): string
    {
        return match ($this->status) {
            self::STATUS_FILA => 'Na fila',
            self::STATUS_PROCESSANDO => 'Em andamento · '.($this->rotulosEtapas()[$this->etapa] ?? $this->etapa),
            self::STATUS_AGUARDANDO_DADOS => 'Aguardando a data de nascimento',
            self::STATUS_PRONTO => 'Pronto',
            default => 'Não concluído',
        };
    }

    public function documentoFormatado(): string
    {
        return (string) (\App\Support\Documento::formatar((string) $this->documento) ?? $this->documento);
    }

    /**
     * Aberto por conta isenta (a parceira da Ficha do Imóvel, decisão do Felipe em 03/12/2026): não
     * debitou nada, então nenhum estorno credita a conta (`RelatorioPedidoService::devolver`).
     * `preco_cobrado` guarda o preço que seria cobrado: é a base do que a parceira devolve ao
     * cliente dela e do volume que a isenção custa.
     */
    public function isento(): bool
    {
        return (bool) data_get($this->composicao, 'isento', false);
    }

    /** Quanto do preço já voltou (na conta isenta, quanto voltaria). */
    public function devolvido(): float
    {
        return $this->estornado_em !== null
            ? round((float) $this->preco_cobrado, 2)
            : round(array_sum((array) data_get($this->composicao, 'estornos_ufs', []))
                + array_sum((array) data_get($this->composicao, 'estornos_parciais', [])), 2);
    }

    /**
     * Quanto do devolvido é emolumento de cartório (repasse sem margem). O parceiro devolve essa parte
     * inteira ao cliente dele; só o resto leva a proporção do desconto que ele deu (`PedidoFichaService`).
     * Reembolso comprovado do cartório (R2) e a matrícula do fiador não entregue (R4, até o emolumento
     * dela) são cartório; leitura, cobertura e demais estornos são serviço.
     */
    public function devolvidoCartorio(): float
    {
        $emolumento = (float) data_get($this->composicao, 'preco.emolumento', data_get($this->composicao, 'preco.emolumentos', 0));
        if ($this->estornado_em !== null) {
            return round(min($emolumento, (float) $this->preco_cobrado), 2);
        }
        $cartorio = 0.0;
        foreach ((array) data_get($this->composicao, 'estornos_ufs', []) as $motivo => $valor) {
            if (str_starts_with((string) $motivo, 'cartorio_reembolso_')) {
                $cartorio += (float) $valor;
            } elseif ($motivo === \App\Services\Relatorios\ExecutarFiadorLocacao::MOTIVO_MATRICULA) {
                $cartorio += min((float) $valor, (float) data_get($this->composicao, 'opcoes.fiador.emolumento', 0));
            }
        }

        return round(min($cartorio, $this->devolvido()), 2);
    }
}
