<?php

namespace App\Services\Ficha;

use App\Models\AdminActionLog;
use App\Models\FichaPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Support\Ficha\AreaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\ProdutosFicha;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminPedidosFicha
{
    public const FUSO = 'America/Sao_Paulo';

    public const SITUACOES = [
        FichaPedido::ATENCAO => 'Atenção',
        FichaPedido::EM_PRODUCAO => 'Em produção',
        FichaPedido::PRONTO => 'Pronto',
        FichaPedido::AGUARDANDO_PAGAMENTO => 'Aguardando o Pix',
        FichaPedido::AGUARDANDO_ORCAMENTO => 'Esperando o cartório',
        FichaPedido::ORCADO => 'Orçamento enviado',
        FichaPedido::EXPIRADO => 'Expirado',
    ];

    public const PERIODOS = ['hoje' => 'Hoje', '7' => '7 dias', '30' => '30 dias', 'mes' => 'Este mês', 'todos' => 'Todo o período'];

    public const ACOES = [
        'reenviar' => 'Reenviar à OficialData',
        'conferir' => 'Conferir agora',
        'devolver' => 'Devolver ao saldo',
        'aviso' => 'Reenviar aviso de pronto',
        'resolver' => 'Resolver',
        'nota' => 'Nota',
    ];

    public function __construct(private PedidoFichaService $motor, private AdminAcaoService $auditoria) {}

    public function hoje(): array
    {
        $agora = CarbonImmutable::now(self::FUSO);
        $inicio = $agora->startOfDay()->utc();
        $fim = $agora->startOfDay()->addDay()->utc();
        $vendidos = FichaPedido::vendas()->where('pago_em', '>=', $inicio)->where('pago_em', '<', $fim);
        $pix = FichaPedido::where('created_at', '>=', $inicio)->where('created_at', '<', $fim)->whereNotNull('pagamento_id');

        return [
            'agora' => $agora,
            'vendas' => (float) (clone $vendidos)->sum('valor'),
            'vendidos' => $vendidos->count(),
            'pixGerados' => (clone $pix)->count(),
            'pixPagos' => $pix->whereHas('pagamento', fn (Builder $q) => $q->whereNotNull('credited_at'))->count(),
            'emProducao' => FichaPedido::where('status', FichaPedido::EM_PRODUCAO)->count(),
            'contasNovas' => User::where('origem_cadastro', CompradorFicha::ORIGEM)
                ->where('created_at', '>=', $inicio)->where('created_at', '<', $fim)->count(),
            'fila' => $this->fila($agora)->with(['user:id,email', 'pagamento'])
                ->orderByRaw('case
                    when status in (?, ?) then updated_at
                    when status = ? then (select credited_at from mercado_pago_payments where id = ficha_pedidos.pagamento_id)
                    else coalesce(pago_em, created_at)
                    end', [FichaPedido::ATENCAO, FichaPedido::PRONTO, FichaPedido::EXPIRADO])
                ->orderBy('id')->paginate(25, pageName: 'fila')->appends(request()->only('cliente')),
            'esperando' => FichaPedido::with(['user:id,email', 'pagamento'])
                ->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('status', FichaPedido::ORCADO)
                    ->where('updated_at', '<', $agora->subHours(24)->utc()))
                    ->orWhere(fn (Builder $q) => $q->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
                        ->whereHas('pagamento', fn (Builder $q) => $q->whereNull('credited_at'))))
                ->orderByRaw('case when status = ? then updated_at else coalesce(
                    (select created_at from mercado_pago_payments where id = ficha_pedidos.pagamento_id), created_at)
                    end', [FichaPedido::ORCADO])
                ->orderBy('id')->paginate(25, pageName: 'cliente')->appends(request()->only('fila')),
        ];
    }

    public function fila(?CarbonImmutable $agora = null): Builder
    {
        $agora = ($agora ?? CarbonImmutable::now())->utc();

        return FichaPedido::query()
            ->whereRaw("(dados->'admin'->>'resolvido_status') is distinct from status")
            ->where(function (Builder $q) use ($agora) {
                $q->where('status', FichaPedido::ATENCAO)
                    ->orWhere(fn (Builder $q) => $q->where('status', FichaPedido::EM_PRODUCAO)
                        ->where(fn (Builder $q) => $q->where('pago_em', '<', $agora->subHours(PedidoFichaService::HORAS_PARADO))
                            ->orWhere(fn (Builder $q) => $q->whereNull('protocolo_oficialdata')->whereNull('relatorio_pedido_id')
                                ->where('pago_em', '<', $agora->subMinutes(15)))))
                    ->orWhere(fn (Builder $q) => $q->where('status', FichaPedido::AGUARDANDO_ORCAMENTO)
                        ->where('created_at', '<', $agora->subHours(48)))
                    ->orWhere(fn (Builder $q) => $q->where('status', FichaPedido::PRONTO)->whereNotNull('dados->motor->fiador_conferencia'))
                    ->orWhere(fn (Builder $q) => $q->where('status', FichaPedido::EXPIRADO)
                        ->whereHas('pagamento', fn (Builder $q) => $q->whereNotNull('credited_at')));
            });
    }

    public function pendencia(FichaPedido $pedido, CarbonImmutable $agora): string
    {
        return match ($pedido->status) {
            FichaPedido::ATENCAO => 'Exige atenção',
            FichaPedido::EM_PRODUCAO => $pedido->pago_em->lt($agora->subHours(PedidoFichaService::HORAS_PARADO))
                ? 'Parado há '.(int) $pedido->pago_em->diffInHours($agora).' h' : 'Não entrou na OficialData',
            FichaPedido::AGUARDANDO_ORCAMENTO => 'Cartório sem orçamento há '.(int) ($pedido->created_at->diffInHours($agora) / 24).' d',
            FichaPedido::PRONTO => 'Matrícula do fiador em conferência',
            FichaPedido::EXPIRADO => 'Pagou depois de vencer: valor no saldo, sem pedido',
        };
    }

    public function listar(array $filtros): array
    {
        $produtos = collect([...array_keys(PedidoFichaService::PRODUTOS), ...DocumentosFicha::produtos()])
            ->mapWithKeys(fn (string $produto) => [$produto => self::produto($produto)])->all();
        $busca = is_string($filtros['busca'] ?? null) ? mb_substr(trim($filtros['busca']), 0, 120) : '';
        $situacao = $this->filtro($filtros['situacao'] ?? null, self::SITUACOES);
        $produto = $this->filtro($filtros['produto'] ?? null, $produtos);
        $periodo = $this->filtro($filtros['periodo'] ?? null, self::PERIODOS) ?: '30';
        $consulta = FichaPedido::query()->when($produto !== '', fn (Builder $q) => $q->where('produto', $produto));

        $hoje = CarbonImmutable::now(self::FUSO)->startOfDay();
        if ($periodo !== 'todos') {
            $inicio = match ($periodo) {
                'mes' => $hoje->startOfMonth(),
                'hoje' => $hoje,
                default => $hoje->subDays((int) $periodo - 1),
            };
            $consulta->where('created_at', '>=', $inicio->utc())->where('created_at', '<', $hoje->addDay()->utc());
        }

        if ($busca !== '') {
            $consulta->where(function (Builder $q) use ($busca) {
                $q->where('dados->imovel->matricula', $busca)
                    ->orWhere('dados->certidao->campos->matricula', $busca)
                    ->orWhere('dados->fiador->imovel->matricula', $busca);
                if (filter_var(ltrim($busca, '#'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                    $q->orWhere('id', (int) ltrim($busca, '#'));
                }
                $protocolo = preg_replace('/^REL-/i', '', $busca);
                if (filter_var($protocolo, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                    $q->orWhere('protocolo_oficialdata', (int) $protocolo);
                }
                if (preg_match('/^[a-z0-9]{40}$/iD', $busca)) {
                    $q->orWhere('token', $busca);
                }
                if (str_contains($busca, '@')) {
                    $email = fn (Builder $q) => $q->whereRaw('lower(email) = ?', [mb_strtolower($busca)]);
                    $q->orWhereHas('user', $email)->orWhereHas('autor', $email);
                }
            });
        }

        $contagens = (clone $consulta)->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status');
        $pedidos = $consulta->when($situacao !== '', fn (Builder $q) => $q->where('status', $situacao))
            ->with(['user:id,email', 'autor:id,email'])->latest('id')->paginate(25)->appends(array_filter(compact('busca', 'situacao', 'produto', 'periodo'), fn ($valor) => $valor !== ''));

        return compact('busca', 'situacao', 'produto', 'periodo', 'contagens', 'pedidos', 'produtos');
    }

    private function filtro(mixed $valor, array $opcoes): string
    {
        return is_string($valor) && isset($opcoes[$valor]) ? $valor : '';
    }

    public static function produto(string $produto): string
    {
        return ProdutosFicha::nomeDe($produto) ?? 'Ficha';
    }

    public function acoes(FichaPedido $pedido, float $devolucao): array
    {
        $temProtocolo = $pedido->protocolo_oficialdata !== null;

        return array_intersect_key(self::ACOES, array_filter([
            'reenviar' => $pedido->status === FichaPedido::EM_PRODUCAO && ! $temProtocolo && $pedido->relatorio_pedido_id === null,
            'conferir' => in_array($pedido->status, [FichaPedido::EM_PRODUCAO, FichaPedido::ATENCAO], true)
                || ($temProtocolo && in_array($pedido->status, [FichaPedido::AGUARDANDO_ORCAMENTO, FichaPedido::ORCADO], true)),
            'devolver' => $devolucao > 0,
            'aviso' => $pedido->status === FichaPedido::PRONTO,
            'resolver' => $this->fila()->whereKey($pedido->id)->exists(),
            'nota' => true,
        ]));
    }

    public function detalhe(FichaPedido $pedido): array
    {
        $pedido->load(['user', 'autor', 'pagamento', 'relatorio']);
        $devolucao = $this->motor->disponivelParaDevolucao($pedido);

        return [
            'pedido' => $pedido,
            'acoes' => $this->acoes($pedido, $devolucao),
            'devolucao' => $devolucao,
            'eventos' => $this->linhaDoTempo($pedido),
            'pessoas' => $this->pessoas($pedido),
        ];
    }

    public function agir(User $admin, FichaPedido $pedido, string $acao, array $dados): string
    {
        $motivo = self::mascarar($dados['motivo'] ?? '');
        $detalhe = ['ficha_pedido_id' => $pedido->id];

        if (in_array($acao, ['resolver', 'devolver'], true)) {
            DB::transaction(function () use ($admin, $pedido, $acao, $dados, $motivo, $detalhe) {
                $pedido = FichaPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
                if ($acao === 'resolver') {
                    $this->exigirAcao($pedido, $acao);
                    $adminDados = ['resolvido_em' => now()->toIso8601String(), 'resolvido_por' => $admin->id,
                        'resolvido_status' => $pedido->status, 'nota' => $motivo];
                    $pedido->update(['dados' => array_replace((array) $pedido->dados, ['admin' => $adminDados])]);
                    $detalhe['status'] = $pedido->status;
                } else {
                    $valor = (float) $dados['valor'];
                    $esperado = isset($dados['devolvido_esperado']) ? (float) $dados['devolvido_esperado'] : null;
                    $this->motor->devolverPeloAdmin($pedido, $valor, $motivo, $esperado);
                    $detalhe['valor'] = $valor;
                }
                $this->auditoria->registrar($admin, $pedido->user, 'ficha_pedido_'.$acao, $motivo, $detalhe);
            });

            return $acao === 'resolver' ? 'Pendência marcada como resolvida.' : 'Valor devolvido ao saldo.';
        }

        $pedido->refresh();
        $this->exigirAcao($pedido, $acao);
        $this->auditoria->registrar($admin, $pedido->user, 'ficha_pedido_'.$acao, $motivo, $detalhe);

        return match ($acao) {
            'reenviar' => $this->reenviar($pedido),
            'conferir' => $this->motor->conferirUm($pedido)
                ? 'Conferência concluída.' : 'A conferência não foi concluída. Confira o protocolo e tente novamente.',
            'aviso' => $this->avisar($pedido),
            'nota' => 'Nota registrada.',
        };
    }

    private function exigirAcao(FichaPedido $pedido, string $acao): void
    {
        if (! isset($this->acoes($pedido, 0)[$acao])) {
            throw ValidationException::withMessages(['acao' => 'Esta ação não está disponível na situação atual do pedido.']);
        }
    }

    private function reenviar(FichaPedido $pedido): string
    {
        $this->motor->reenviar($pedido);
        $pedido->refresh();

        return $pedido->protocolo_oficialdata !== null || $pedido->relatorio_pedido_id !== null
            ? 'Pedido enviado à OficialData.' : 'Tentativa de envio registrada. Confira a situação do pedido.';
    }

    private function avisar(FichaPedido $pedido): string
    {
        try {
            $this->motor->reenviarAvisoPronto($pedido);

            return 'Aviso de pronto reenviado.';
        } catch (\Throwable $e) {
            report($e);

            return 'O aviso não pôde ser enviado. Tente novamente.';
        }
    }

    private function linhaDoTempo(FichaPedido $pedido): array
    {
        $eventos = [];
        $incluir = function ($em, string $texto, ?string $detalhe = null, ?int $protocolo = null) use (&$eventos) {
            $eventos[] = compact('em', 'texto', 'detalhe', 'protocolo');
        };

        $incluir($pedido->created_at, 'Pedido criado');
        if ($pedido->pagamento_id !== null) {
            $incluir($pedido->pagamento?->created_at, 'Pix gerado');
        }
        if ($pedido->pago_em !== null) {
            $incluir($pedido->pago_em, 'Pagamento registrado');
        } elseif ($pedido->pagamento?->credited_at !== null) {
            $incluir($pedido->pagamento->credited_at, 'Pix creditado no saldo');
        }
        if ($pedido->protocolo_oficialdata !== null || $pedido->relatorio_pedido_id !== null) {
            $incluir(null, 'Enviado à OficialData', protocolo: $pedido->protocolo_oficialdata ?? $pedido->relatorio_pedido_id);
        }
        if (is_string($etapa = data_get($pedido->dados, 'motor.etapa'))) {
            $incluir(null, 'Etapa atual', Str::headline(self::mascarar($etapa)));
        }
        if ($pedido->alertado_em !== null) {
            $incluir($pedido->alertado_em, 'Alerta enviado à equipe');
        }
        if ($pedido->avisado_pronto_em !== null) {
            $incluir($pedido->avisado_pronto_em, 'Aviso de pronto enviado');
        }
        if ($pedido->motivo_atencao) {
            $incluir(null, 'Motivo de atenção', self::mascarar($pedido->motivo_atencao));
        }

        foreach (SaldoTransacao::whereMorphedTo('source', $pedido)->orderBy('id')->get() as $transacao) {
            $incluir($transacao->created_at, $transacao->amount < 0 ? 'Débito no saldo' : 'Crédito no saldo',
                AreaFicha::sinal($transacao->amount).($transacao->description ? ' · '.self::mascarar($transacao->description) : ''));
        }
        if ($pedido->devolvido > 0) {
            $incluir(null, 'Total devolvido', AreaFicha::brl($pedido->devolvido));
        }
        foreach (AdminActionLog::where('detalhe->ficha_pedido_id', (string) $pedido->id)->with('admin:id,name')->orderBy('id')->get() as $log) {
            $chave = Str::after($log->acao, 'ficha_pedido_');
            $motivo = self::mascarar($log->motivo ?? '');
            if ($chave === 'devolver' && isset($log->detalhe['valor'])) {
                $motivo = AreaFicha::brl((float) $log->detalhe['valor']).($motivo !== '' ? ' · '.$motivo : '');
            }
            $incluir($log->created_at, ($log->admin?->name ?? 'Admin').' · '.(self::ACOES[$chave] ?? $log->acao_label), $motivo);
        }

        return collect($eventos)->sortBy(fn (array $e) => $e['em']?->getTimestamp() ?? PHP_INT_MAX)->values()->all();
    }

    private function pessoas(FichaPedido $pedido): array
    {
        $dados = (array) $pedido->dados;
        $pessoas = [];
        foreach ([1, 2] as $numero) {
            $campos = (array) data_get($dados, 'certidao.campos', []);
            $nome = $campos["conjuge{$numero}_nome"] ?? null;
            $doc = $campos["conjuge{$numero}_cpf"] ?? null;
            if (filled($nome) || filled($doc)) {
                $pessoas[] = ['papel' => 'Cônjuge', 'nome' => self::mascarar((string) $nome),
                    'documento' => filled($doc) ? self::documento((string) $doc) : null];
            }
        }

        foreach (['vendedores' => 'Vendedor', 'pessoa' => ($dados['tipo'] ?? null) === 'locacao' ? 'Inquilino' : 'Pessoa consultada',
            'fiador' => 'Fiador', 'proprietario' => 'Proprietário', 'certidao.campos' => 'Pessoa na certidão',
            'eprotocolo.outorgantes' => 'Outorgante', 'eprotocolo.outorgados' => 'Outorgado'] as $chave => $papel) {
            $registro = data_get($dados, $chave);
            $lista = is_array($registro) && array_is_list($registro) ? $registro : [$registro];
            foreach ($lista as $pessoa) {
                if (! is_array($pessoa)) {
                    continue;
                }
                $nome = $pessoa['nome'] ?? null;
                $documento = $pessoa['documento'] ?? $pessoa['cpf'] ?? $pessoa['cnpj'] ?? null;
                if (is_string($nome) || is_string($documento)) {
                    $pessoas[] = ['papel' => $papel, 'nome' => self::mascarar((string) $nome),
                        'documento' => filled($documento) ? self::documento((string) $documento) : null];
                }
            }
        }

        return $pessoas;
    }

    public static function mascarar(string $texto): string
    {
        $texto = preg_replace_callback('/\b(?:\d{3}\.?\d{3}\.?\d{3}-?\d{2}|[A-Z\d]{2}\.?[A-Z\d]{3}\.?[A-Z\d]{3}\/?[A-Z\d]{4}-?\d{2})\b/i', function (array $match) {
            $doc = $match[0];

            // Sem pontuação, um texto alfanumérico precisa ter DV válido para ser CNPJ.
            return ctype_alnum($doc) && ! ctype_digit($doc) && ! \App\Support\Cnpj::valido($doc) ? $doc : self::documento($doc);
        }, $texto);

        return str_replace('—', ', ', $texto);
    }

    private static function documento(string $documento): string
    {
        $doc = preg_replace('/[^A-Z0-9]/i', '', $documento);

        return match (strlen($doc)) {
            11 => '***.'.substr($doc, 3, 3).'.'.substr($doc, 6, 3).'-**',
            14 => '**.***.'.substr($doc, 5, 3).'/****-**',
            default => 'Documento protegido',
        };
    }
}
