<?php

namespace App\Services\Ficha;

use App\Actions\Asaas\CriarDepositoAsaas;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\Ficha\OrcamentoFichaNotification;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Notifications\Ficha\PedidoFichaCriadoNotification;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Notifications\Ficha\VigiaAlertaFichaNotification;
use App\Services\Asaas\AsaasClient;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Ficha\Motor\RecusaMotor;
use App\Services\PricingCatalogService;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use App\Support\Documento;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\ProdutosFicha;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Compra avulsa do "Posso comprar?" na Ficha: cota, cobra no Pix e, pago, abre o R2.
 *
 * O dinheiro anda pelo depósito Asaas que já existe; quem debita e faz o relatório é o `MotorRelatorios`. Aqui
 * só se garante: preço do servidor, trava de venda conferida ANTES do Pix, um relatório por
 * pagamento, e nunca debitar mais do que o Pix pagou. O que não fecha vira `atencao` e espera uma
 * pessoa, inclusive a devolução (decisão do Felipe, 01/12/2026).
 */
class PedidoFichaService
{
    /** Produtos vendidos pela Ficha => modo do relatório. */
    public const PRODUTOS = ['posso-comprar' => 'compra', 'pronto-para-anunciar' => 'anunciar', 'imoveis-da-pessoa' => 'bens', 'posso-alugar' => 'locacao',
        'kit-da-escritura' => 'escritura', 'vigia-ate-a-escritura' => 'vigia'];

    /** Horas até o Pix não pago expirar e até o pedido pago parado gerar aviso. */
    public const HORAS_EXPIRA = 24;

    public const HORAS_PARADO = 12;

    /** Vigia: fica semanas em produção; lido de tantos em tantos minutos, para não gastar a cota da conta parceira na API. */
    public const MINUTOS_VIGIA = 15;

    /** Meses que o pedido guarda CPF, nome e nascimento do vendedor (Felipe, 01/12/2026). */
    public const MESES_DADOS = 6;

    /** Quanto o pedido pronto espera a leitura inclusa; depois disso a tela diz que ela não saiu. */
    public const MINUTOS_LEITURA = 30;

    /** Por quanto tempo a tela de processamento reaproveita o andamento já lido. */
    private const SEGUNDOS_ANDAMENTO = 4;

    private const RECUSA = 'Não conseguimos vender o relatório deste imóvel agora. Fale com a gente pelo e-mail do rodapé.';

    public const JA_ABERTO = 'Já havia um relatório aberto deste imóvel e vendedor; o segundo pagamento ficou no saldo.';

    public function __construct(
        private MotorRelatorios $motor,
        private CompradorFicha $compradores,
        private CriarDepositoAsaas $deposito,
        private AssinaturaFicha $assinaturas,
    ) {}

    /**
     * `$conta` é quem pede logado: o preço sai com o desconto do plano da conta dele (a do dono, se
     * for colega de equipe), e `pix` é só o que o crédito e o saldo do dono não cobrem. Sem conta,
     * preço de tabela e Pix do total.
     *
     * @return array{nosso: float, emolumento: float, total: float, pix: float}
     */
    public function cotar(array $dados, string $produto = 'posso-comprar', ?User $conta = null, ?FichaPedido $original = null): array
    {
        $preco = $this->motor->orcar($conta?->accountOwner() ?? new User, $this->pedido($dados, $produto)
            + ($original ? ['reconsultar' => 'ficha-'.$original->id] : []));
        $this->recusaDaPessoa($produto, $preco);
        // Certidão por tipo: o cartório é cotado pelo robô e o preço chega por `cotacao()`.
        if ($preco['cotando'] ?? false) {
            return $preco;
        }

        return $preco + ['pix' => $conta === null ? $preco['total'] : $this->pix($conta, $preco)];
    }

    /**
     * O preço de uma cotação de certidão por tipo, com o desconto do plano e o Pix, ou `['cotando' => true]`.
     *
     * @return array<string, mixed>
     */
    public function cotacao(string $produto, int $id, ?User $conta = null): array
    {
        $this->modo($produto);
        $preco = $this->motor->cotacao($conta?->accountOwner() ?? new User, $id);
        if ($preco['cotando'] ?? false) {
            return $preco;
        }

        return $preco + ['pix' => $conta === null ? $preco['total'] : $this->pix($conta, $preco)];
    }

    /** @throws RuntimeException mensagem pronta para a tela */
    public function criar(array $dados, ?string $ip, ?string $userAgent, string $produto = 'posso-comprar', ?User $conta = null, ?array $origem = null, ?FichaPedido $original = null, ?string $confirmacao = null): FichaPedido
    {
        if (FichaPedido::where('created_at', '>', now()->subDay())->count() >= (int) config('app.ficha_teto_pedidos_dia', 50)) {
            throw new RuntimeException('Muitos pedidos hoje. Tente de novo amanhã ou fale com a gente pelo e-mail do rodapé.');
        }

        $pedidoR2 = $this->pedido($dados, $produto, $conta, true);
        if ($original) {
            $pedidoR2['reconsultar'] = 'ficha-'.$original->id;
        }
        // Certidão por tipo e pesquisa qualificada: o preço é o da cotação que o cliente viu (o robô não cota de novo aqui).
        $preco = isset($pedidoR2['certidao']) || isset($pedidoR2['qualificada']) || isset($pedidoR2['monitor']) || isset($pedidoR2['eprotocolo'])
            ? $this->motor->cotacao($conta?->accountOwner() ?? new User, (int) ($pedidoR2['cotacao'] ?? 0))
            : $this->motor->orcar($conta?->accountOwner() ?? new User, $pedidoR2);
        if ($preco['cotando'] ?? false) {
            throw new RuntimeException('O cartório ainda está calculando o valor. Espere o preço aparecer e tente de novo.');
        }
        // Antes da conta e do Pix: depois de pago, o cartório não devolve. O texto da trava fala da
        // conta OficialData e não vai para o público.
        $this->recusaDaPessoa($produto, $preco);
        // Consulta de pessoa: o total que a API cotou vai no pedido; fonte que sair do ar até lá volta no `devolvido`.
        if ((DocumentosFicha::doProduto($produto)['campos'] ?? null) === 'consulta-pessoa' && isset($preco['cotado'])) {
            $pedidoR2['cotado'] = $preco['cotado'];
        }
        if (! $this->motor->vende($pedidoR2, $preco)) {
            throw new RuntimeException(self::RECUSA);
        }

        if ($original) {
            $pedidoR2['fontes'] = $preco['fontes'] ?? throw new RuntimeException(self::RECUSA);
        }

        // O pedido é da CONTA (o dono paga e toda a equipe vê); `autor` é quem pediu e recebe os e-mails.
        $autor = $conta ?? $this->compradores->garantir($dados['comprador'], $ip, $userAgent, $origem);
        $user = $autor->accountOwner();

        $pedido = DB::transaction(function () use ($user, $autor, $dados, $pedidoR2, $preco, $produto, $conta, $origem, $original, $confirmacao) {
            // Duplo clique: serializa por comprador e devolve o pedido que já existe (o Pix, ou o
            // pago com crédito e saldo).
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($original) {
                if ($novo = $original->reconsulta()) {
                    return $novo;
                }
                $atual = $preco + ['pix' => $this->pix($user, $preco)];
                if ($confirmacao !== self::confirmacao($original, $atual)) {
                    throw new RuntimeException('As fontes ou o pagamento mudaram. Confira o preço novamente.');
                }
            }
            $aberto = FichaPedido::where('user_id', $user->id)
                ->where(fn ($q) => $q->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
                    ->orWhere(fn ($q) => $q->where('status', FichaPedido::EM_PRODUCAO)->whereNull('pagamento_id')))
                ->where('created_at', '>', now()->subMinutes(30))->latest('id')->get()
                // Andamento, lista marcada e atribuição não mudam a identidade da compra.
                ->first(fn (FichaPedido $p) => array_diff_key((array) $p->dados, ['motor' => 1, 'feitos' => 1, 'origem' => 1, 'pessoas_recolhidas' => 1]) == $pedidoR2 && $p->valor === $preco['total']);
            if ($aberto !== null) {
                return $aberto;
            }

            $dadosPedido = $pedidoR2 + ($origem === null ? [] : ['origem' => $origem]);

            // Logado: crédito e saldo primeiro. O que cobrem tudo abre já, sem Pix.
            $pix = $conta === null ? $preco['total'] : $this->pix($user, $preco);
            if ($pix <= 0) {
                $pedido = FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $user->id,
                    'autor_user_id' => $autor->id, 'dados' => $dadosPedido, 'valor' => $preco['total'], 'emolumento' => $preco['emolumento']]);
                $this->abrirPeloSaldo($pedido);

                return $pedido->refresh();
            }

            // O Asaas não cobra Pix abaixo do mínimo; a diferença fica no saldo do assinante.
            $pagamento = $this->deposito->execute($user, max($pix, PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA),
                // Conta sem documento: o de quem pede o documento avulso (o relatório segue pedindo o da conta).
                $conta === null ? $dados['comprador']['documento'] : ($user->cnpj ?: $user->cpf ?: data_get($pedidoR2, 'solicitante.documento')), 'pix',
                descricao: MarcaFicha::NOME.': '.(ProdutosFicha::nomeDe($produto) ?? $produto), pedidoExato: true);

            $pedido = FichaPedido::create([
                'token' => Str::random(40),
                'produto' => $produto,
                'user_id' => $user->id,
                'autor_user_id' => $autor->id,
                'dados' => $dadosPedido,
                'valor' => $preco['total'],
                'emolumento' => $preco['emolumento'],
                'pagamento_id' => $pagamento->id,
            ]);
            $autor->notify(new PedidoFichaCriadoNotification($pedido));

            return $pedido->refresh();
        });

        // Pago com crédito e saldo: manda já. Recusa definitiva desfaz o pedido e volta à tela.
        if ($pedido->wasRecentlyCreated && $pedido->status === FichaPedido::EM_PRODUCAO) {
            try {
                $this->motor->enviar($pedido);
            } catch (RecusaMotor $e) {
                report($e);
                DB::transaction(function () use ($pedido) {
                    $this->devolver($pedido, $pedido->valor, 'Pedido recusado na hora');
                    $pedido->delete();
                });
                throw new RuntimeException(self::RECUSA);
            } catch (\Throwable $e) {
                report($e); // Temporário: o `conferir` reenvia.
            }
        }

        return $pedido;
    }

    /**
     * Cadeia dominial (F3): pede o orçamento ao cartório, sem Pix e sem valor. O cartório informa o valor em até 3
     * dias úteis; o `conferir` traz o orçamento, e o cliente aprova e paga por `aprovar()`.
     *
     * @throws RuntimeException mensagem pronta para a tela
     */
    public function pedirOrcamento(array $dados, ?string $ip, ?string $userAgent, ?User $conta = null, ?array $origem = null): FichaPedido
    {
        $produto = DocumentosFicha::PREFIXO.'quem-foi-dono';
        if (FichaPedido::where('created_at', '>', now()->subDay())->count() >= (int) config('app.ficha_teto_pedidos_dia', 50)) {
            throw new RuntimeException('Muitos pedidos hoje. Tente de novo amanhã ou fale com a gente pelo e-mail do rodapé.');
        }
        $pedido = $this->pedido($dados, $produto, $conta, true);
        if (! $this->motor->vende($pedido, ['liberado' => true])) {
            throw new RuntimeException('Este documento ainda não está à venda.');
        }
        $autor = $conta ?? $this->compradores->garantir($dados['comprador'], $ip, $userAgent, $origem);
        $user = $autor->accountOwner();

        $p = DB::transaction(function () use ($user, $autor, $pedido, $produto, $origem) {
            User::whereKey($user->id)->lockForUpdate()->first();
            // Duplo clique: o mesmo pedido de orçamento, ainda esperando o cartório.
            $aberto = FichaPedido::where('user_id', $user->id)->where('status', FichaPedido::AGUARDANDO_ORCAMENTO)
                ->where('created_at', '>', now()->subMinutes(30))->latest('id')->get()
                ->first(fn (FichaPedido $x) => array_diff_key((array) $x->dados, ['motor' => 1, 'origem' => 1, 'pessoas_recolhidas' => 1]) == $pedido);

            return $aberto ?? FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $user->id,
                'autor_user_id' => $autor->id, 'status' => FichaPedido::AGUARDANDO_ORCAMENTO, 'dados' => $pedido + ($origem === null ? [] : ['origem' => $origem]),
                'valor' => 0, 'emolumento' => 0]);
        });
        if (! $p->wasRecentlyCreated) {
            return $p;
        }
        try {
            $this->motor->enviar($p);
        } catch (RecusaMotor $e) {
            // Nada foi cobrado: o pedido some e a tela diz o motivo (imóvel ou cartório que não serve).
            $p->delete();
            throw new RuntimeException($e->getMessage());
        } catch (\Throwable $e) {
            report($e); // Temporário: o `conferir` reenvia.
        }
        $autor->notify(new OrcamentoFichaNotification($p, 'pedido'));

        return $p->refresh();
    }

    /**
     * O "sim" do cliente ao orçamento da cadeia, com o valor na frente dele: logado e da conta, crédito e saldo
     * primeiro; o resto (ou tudo, sem conta) em Pix. Pago, o `confirmarPagamento` debita e aprova na OficialData.
     *
     * @throws RuntimeException mensagem pronta para a tela
     */
    public function aprovar(FichaPedido $pedido, ?User $conta = null): FichaPedido
    {
        $p = DB::transaction(function () use ($pedido, $conta) {
            $p = FichaPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (in_array($p->status, [FichaPedido::AGUARDANDO_PAGAMENTO, FichaPedido::EM_PRODUCAO], true)) {
                return $p; // duplo clique: o Pix (ou o pedido pago) que já existe
            }
            if ($p->status === FichaPedido::AGUARDANDO_ORCAMENTO) {
                throw new RuntimeException('O cartório ainda não informou o valor.');
            }
            if ($p->status !== FichaPedido::ORCADO) {
                throw new RuntimeException('Este pedido não tem orçamento para aprovar.');
            }
            $vence = data_get($p->dados, 'orcamento.vence_em');
            if (! $vence || now()->gte(\Carbon\Carbon::parse($vence))) {
                throw new RuntimeException('O orçamento venceu. Peça um novo orçamento.');
            }
            $dono = $p->user;
            $daConta = $conta !== null && $conta->accountOwner()->id === $p->user_id;
            $pix = $daConta ? $this->pix($dono, ['total' => $p->valor, 'emolumento' => $p->emolumento]) : $p->valor;
            if ($pix <= 0) {
                $this->abrirPeloSaldo($p);

                return $p->refresh();
            }
            $pagamento = $this->deposito->execute($dono, max($pix, PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA),
                (string) ($dono->cnpj ?: $dono->cpf ?: data_get($p->dados, 'solicitante.documento')), 'pix',
                descricao: MarcaFicha::NOME.': '.(ProdutosFicha::nomeDe($p->produto) ?? $p->produto), pedidoExato: true);
            $p->update(['status' => FichaPedido::AGUARDANDO_PAGAMENTO, 'pagamento_id' => $pagamento->id]);

            return $p;
        });
        if ($p->status === FichaPedido::EM_PRODUCAO && $p->pagamento_id === null) {
            $this->enviar($p); // pago com crédito e saldo: aprova já
        }

        return $p->refresh();
    }

    /** Cadeia: o orçamento chegou (preço com o desconto do plano, aviso único), ou o pedido acabou sem ele. */
    private function acompanharOrcamento(FichaPedido $p): void
    {
        $vence = data_get($p->dados, 'orcamento.vence_em');
        if ($p->status === FichaPedido::ORCADO && $vence && now()->gte(\Carbon\Carbon::parse($vence))) {
            FichaPedido::whereKey($p->id)->where('status', FichaPedido::ORCADO)->update(['status' => FichaPedido::EXPIRADO]);

            return;
        }
        $s = $this->motor->situacao($p);
        if (in_array($s['status'], ['cancelado', RelatorioPedido::STATUS_FALHOU], true)) {
            FichaPedido::whereKey($p->id)->whereIn('status', [FichaPedido::AGUARDANDO_ORCAMENTO, FichaPedido::ORCADO])->update(['status' => FichaPedido::EXPIRADO]);

            return;
        }
        $o = $s['orcamento'] ?? null;
        if ($s['status'] !== 'orcado' || ! is_array($o) || $p->status !== FichaPedido::AGUARDANDO_ORCAMENTO) {
            return;
        }
        $mudou = DB::transaction(function () use ($p, $o) {
            $x = FichaPedido::whereKey($p->id)->lockForUpdate()->first();
            if ($x->status !== FichaPedido::AGUARDANDO_ORCAMENTO) {
                return false;
            }
            $x->update(['status' => FichaPedido::ORCADO, 'valor' => $o['total'], 'emolumento' => $o['emolumento'],
                'dados' => array_merge((array) $x->dados, ['orcamento' => ['versao' => $o['versao'], 'vence_em' => $o['vence_em'], 'emolumento' => $o['emolumento']]])]);

            return true;
        });
        if ($mudou) {
            $p->refresh();
            $this->destinatario($p)->notify(new OrcamentoFichaNotification($p, 'orcado'));
        }
    }

    /** Pagamento confirmado: abre o relatório uma vez. Nunca lança (roda dentro do webhook). */
    public function confirmarPagamento(MercadoPagoPayment $pagamento): void
    {
        $id = FichaPedido::where('pagamento_id', $pagamento->id)->value('id');
        // Creditado e depois devolvido não abre: pagaria com o saldo de outra compra.
        if ($id === null || ! $pagamento->jaCreditado() || $pagamento->status !== MercadoPagoPayment::STATUS_APPROVED) {
            return;
        }
        if (FichaPedido::whereKey($id)->value('status') === FichaPedido::EXPIRADO) {
            $this->atencao($id, FichaPedido::MOTIVO_PIX_TARDIO.' (Pix de mais de '.self::HORAS_EXPIRA.' h). O valor está no saldo da conta; devolva pelo Asaas ou abra o relatório.', FichaPedido::EXPIRADO);

            return;
        }

        try {
            DB::transaction(function () use ($id) {
                $pedido = FichaPedido::whereKey($id)->lockForUpdate()->first();
                if ($pedido->status !== FichaPedido::AGUARDANDO_PAGAMENTO) {
                    return;
                }

                $this->motor->abrir($pedido);
            });
        } catch (\Throwable $e) {
            $this->atencao($id, $e->getMessage(), FichaPedido::AGUARDANDO_PAGAMENTO);

            return;
        }
        $this->enviar(FichaPedido::find($id));
    }

    public function reenviar(FichaPedido $pedido): void
    {
        $this->enviar($pedido);
    }

    public function conferirUm(FichaPedido $pedido): bool
    {
        $orcamento = in_array($pedido->status, [FichaPedido::AGUARDANDO_ORCAMENTO, FichaPedido::ORCADO], true);
        if ($pedido->protocolo_oficialdata === null && $pedido->relatorio_pedido_id === null) {
            $this->avisarParado($pedido, null);

            return false;
        }

        try {
            if ($orcamento) {
                $this->acompanharOrcamento($pedido);
            } else {
                $this->acompanhar($pedido);
            }

            return true;
        } catch (\Throwable $e) {
            report($e);
            if (! $orcamento) {
                $this->avisarParado($pedido, null);
            }

            return false;
        }
    }

    public function devolverPeloAdmin(FichaPedido $pedido, float $valor, string $motivo, ?float $devolvidoEsperado): void
    {
        DB::transaction(function () use ($pedido, $valor, $motivo, $devolvidoEsperado) {
            $linha = FichaPedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if ($devolvidoEsperado !== null && $devolvidoEsperado !== $linha->devolvido) {
                throw ValidationException::withMessages(['valor' => 'O valor devolvido mudou. Confira o saldo e tente novamente.']);
            }
            if ($valor <= 0 || $valor > $this->disponivelParaDevolucao($linha)) {
                throw ValidationException::withMessages(['valor' => 'Informe um valor positivo até o restante disponível para devolução.']);
            }

            $this->devolver($linha, round($linha->devolvido + $valor, 2), 'Devolução pelo admin: '.$motivo);
        });
    }

    public function disponivelParaDevolucao(FichaPedido $pedido): float
    {
        if ($pedido->pago_em === null || $pedido->devolvido >= $pedido->valor) {
            return 0.0;
        }

        // O webhook também marca pago_em quando o Pix tardio fica no saldo ou a abertura falha.
        // Somente o lançamento do próprio pedido comprova quanto saiu da conta.
        $liquido = SaldoTransacao::whereMorphedTo('source', $pedido)->where('user_id', $pedido->user_id)
            ->whereIn('type', [RelatorioPedidoService::TIPO_LANCAMENTO, RelatorioPedidoService::TIPO_ESTORNO])->sum('amount');

        return round(max(0, min($pedido->valor - $pedido->devolvido, -$liquido)), 2);
    }

    public function reenviarAvisoPronto(FichaPedido $pedido): void
    {
        $this->destinatario($pedido)->notify(new RelatorioFichaProntoNotification($pedido));
    }

    /** Manda o pedido já debitado. Queda da API espera o `conferir`; recusa definitiva devolve e avisa. */
    private function enviar(?FichaPedido $p): void
    {
        if ($p === null || $p->status !== FichaPedido::EM_PRODUCAO) {
            return;
        }
        try {
            $this->motor->enviar($p);
        } catch (RecusaMotor $e) {
            $this->devolver($p, $p->valor, 'Relatório recusado');
            $this->atencao($p->id, 'O relatório não foi aceito: '.$e->getMessage().' O valor voltou ao saldo da conta: '.$this->brl($this->saldo($p)).'.', FichaPedido::EM_PRODUCAO);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Devolve ao saldo do cliente até este total, uma vez por real (repetir não credita de novo). */
    private function devolver(FichaPedido $p, float $ate, string $motivo): void
    {
        DB::transaction(function () use ($p, $ate, $motivo) {
            $linha = FichaPedido::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $ate = round(min($ate, $linha->valor), 2);
            $falta = round($ate - $linha->devolvido, 2);
            if ($falta <= 0) {
                return;
            }
            app(SaldoService::class)->add($linha->user, $falta, type: RelatorioPedidoService::TIPO_ESTORNO, description: $motivo.': pedido '.$linha->id, source: $linha);
            $linha->update(['devolvido' => $ate]);
        });
        $p->refresh();
    }

    /** Pedido pago com crédito e saldo: qualquer falha desfaz o pedido inteiro e volta à tela. */
    private function abrirPeloSaldo(FichaPedido $pedido): void
    {
        try {
            $this->motor->abrir($pedido);
        } catch (\Throwable $e) {
            $motivo = $e->getMessage();
            if (! in_array($motivo, [self::JA_ABERTO, 'saldo_insuficiente', 'falha_debito'], true)) {
                report($e);
            }

            throw new RuntimeException(match ($motivo) {
                self::JA_ABERTO => 'Você já tem um relatório aberto deste imóvel e vendedor. Ele está em Meus relatórios.',
                'saldo_insuficiente', 'falha_debito' => 'O seu crédito ou saldo mudou enquanto você pedia. Confira o preço e peça de novo.',
                default => self::RECUSA,
            });
        }
    }

    public static function confirmacao(FichaPedido $original, array $preco): string
    {
        return hash_hmac('sha256', json_encode([$original->id, $preco['fontes'] ?? [], $preco['total'], $preco['pix']], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /**
     * O que o crédito do plano e o saldo da conta não cobrem. O crédito paga só a parte nossa (a
     * mesma regra do débito, `SaldoService::proprioCobre`); o cartório sai do saldo ou do Pix.
     *
     * @param  array{emolumento: float, total: float}  $preco
     */
    private function pix(User $conta, array $preco): float
    {
        $conta = $conta->accountOwner()->fresh();
        $credito = round((float) $conta->credito_campanha_restante, 2);
        $saldo = round(max(0.0, (float) $conta->credits - $credito), 2);
        $doCredito = min($credito, max(0.0, round($preco['total'] - $preco['emolumento'], 2)));

        return round(max(0.0, $preco['total'] - $doCredito - $saldo), 2);
    }

    /** Scheduler: retoma o pago que não abriu, expira o Pix esquecido e acompanha o relatório. */
    public function conferir(): void
    {
        if (! MarcaFicha::ativo() || ! Schema::hasTable('ficha_pedidos')) {
            return;
        }

        FichaPedido::with('pagamento')->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
            ->whereHas('pagamento', fn ($q) => $q->whereNotNull('credited_at'))->get()
            ->each(fn (FichaPedido $p) => $this->confirmarPagamento($p->pagamento));

        FichaPedido::with('pagamento')->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
            ->where('created_at', '<', now()->subHours(self::HORAS_EXPIRA))
            ->whereHas('pagamento', fn ($q) => $q->whereNull('credited_at'))->get()
            ->each(fn (FichaPedido $p) => $this->expirar($p));

        // Debitado que a API ainda não recebeu.
        FichaPedido::where('status', FichaPedido::EM_PRODUCAO)->whereNull('relatorio_pedido_id')->whereNull('protocolo_oficialdata')
            ->get()->each(fn (FichaPedido $p) => $this->enviar($p));

        // Cadeia dominial: pedido de orçamento que a API ainda não recebeu, orçamento que chegou ou venceu, e pago
        // que ainda não foi aprovado do lado de lá.
        FichaPedido::where('status', FichaPedido::AGUARDANDO_ORCAMENTO)->whereNull('protocolo_oficialdata')->get()->each(function (FichaPedido $p) {
            try {
                $this->motor->enviar($p);
            } catch (RecusaMotor $e) {
                FichaPedido::whereKey($p->id)->where('status', FichaPedido::AGUARDANDO_ORCAMENTO)->update(['status' => FichaPedido::EXPIRADO]);
                report($e);
            } catch (\Throwable $e) {
                report($e);
            }
        });
        FichaPedido::whereIn('status', [FichaPedido::AGUARDANDO_ORCAMENTO, FichaPedido::ORCADO])->whereNotNull('protocolo_oficialdata')->get()
            ->each(function (FichaPedido $p) {
                try {
                    $this->acompanharOrcamento($p);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        FichaPedido::where('status', FichaPedido::EM_PRODUCAO)->where('produto', DocumentosFicha::PREFIXO.'quem-foi-dono')
            ->whereNotNull('protocolo_oficialdata')->whereNull('dados->aprovado')->get()->each(fn (FichaPedido $p) => $this->enviar($p));
        FichaPedido::with(['relatorio', 'user'])->where(fn ($q) => $q->whereIn('status', [FichaPedido::EM_PRODUCAO, FichaPedido::ATENCAO])
            // Devolução que sai depois do PDF (bloco que não veio): de hora em hora, por uma semana.
            // Matrícula do fiador em conferência: até a OficialData conciliar, sem prazo.
            // Leitura inclusa: o PDF já foi entregue e ela chega em um ou dois minutos.
            ->orWhere(fn ($q) => $q->where('status', FichaPedido::PRONTO)->where('dados->motor->leitura->estado', 'lendo')
                ->where('avisado_pronto_em', '>', now()->subMinutes(self::MINUTOS_LEITURA)))
            ->when(Cache::add('ficha-devolucao-tardia', 1, now()->addMinutes(60)), fn ($q) => $q->orWhere(fn ($q) => $q->where('status', FichaPedido::PRONTO)
                ->whereNotNull('protocolo_oficialdata')->where(fn ($q) => $q->where('pago_em', '>', now()->subWeek())
                ->orWhereNotNull('dados->motor->fiador_conferencia')))))
            ->where(fn ($q) => $q->whereNotNull('relatorio_pedido_id')->orWhereNotNull('protocolo_oficialdata'))
            ->get()->each(function (FichaPedido $p) {
                try {
                    $this->acompanharSozinho($p);
                } catch (\Throwable $e) {
                    report($e); // Um pedido (ou a API) com problema não para os outros; volta no minuto seguinte.
                    $this->avisarParado($p, null);
                }
            });
    }

    /** A tela aberta e a tarefa de cada minuto leem o mesmo pedido: um de cada vez. */
    private function acompanharSozinho(FichaPedido $p): void
    {
        $vez = Cache::lock('ficha-acompanhar:'.$p->id, 120);
        if (! $vez->get()) {
            return;
        }
        try {
            $this->acompanhar($p->fresh(['user', 'relatorio']) ?? $p);
        } finally {
            $vez->release();
        }
    }

    /**
     * O andamento ao vivo, para a tela de processamento. Guardado por poucos segundos: várias abas do mesmo pedido viram
     * uma chamada só. Se a resposta já chegou do lado de lá, o pedido é acompanhado na hora, sem esperar o minuto da
     * tarefa. Problema aqui não derruba a tela: ela segue com o que já mostrava.
     *
     * @return array<string, mixed>|null
     */
    public function andamento(FichaPedido $p): ?array
    {
        if ($p->status !== FichaPedido::EM_PRODUCAO || ($p->relatorio_pedido_id === null && $p->protocolo_oficialdata === null)) {
            return null;
        }
        $s = rescue(fn () => Cache::remember('ficha-andamento:'.$p->id, self::SEGUNDOS_ANDAMENTO, function () use ($p) {
            $s = $this->motor->situacao($p);

            return ['status' => $s['status'] ?? null, 'andamento' => $s['andamento'] ?? null];
        }), null, report: true);
        if (in_array($s['status'] ?? null, [RelatorioPedido::STATUS_PRONTO, RelatorioPedido::STATUS_FALHOU], true)) {
            rescue(fn () => $this->acompanharSozinho($p), report: true);
        }

        return is_array($s['andamento'] ?? null) ? $s['andamento'] : null;
    }

    /**
     * Relatório em outro banco (papel ficha): a etapa e o resultado ficam no pedido, para a área logada
     * mostrar o andamento, o carimbo e os motivos sem perguntar à API a cada tela.
     *
     * @param  array<string, mixed>  $s
     */
    private function guardarAndamento(FichaPedido $p, array $s): void
    {
        if ($p->relatorio_pedido_id !== null) {
            return;
        }
        // `fiador_conferencia` só enquanto vale: mantém o pedido pronto no acompanhamento até a conciliação.
        // Vigia: a agenda, as rodadas e os avisos, para a área mostrar sem chamar a API.
        $motor = array_filter(['etapa' => $s['etapa'] ?? null, 'resultado' => $s['resultado'] ?? null,
            'fiador_conferencia' => ($s['fiador_conferencia'] ?? false) ?: null, 'vigia' => $s['vigia'] ?? null,
            'leitura' => $s['leitura'] ?? null,
            // Monitor registral: o protocolo, o período e, no fim, o motivo.
            'monitor' => $s['monitor'] ?? null,
            // e-Protocolo: o protocolo no cartório e a situação.
            'protocolo' => $s['protocolo'] ?? null], fn ($v) => $v !== null);
        $dados = (array) $p->dados;
        if (($motor !== [] || isset($dados['motor']['fiador_conferencia'])) && ($dados['motor'] ?? null) != $motor) {
            $p->alterarDados(fn (array $atual) => array_replace($atual, ['motor' => $motor]));
        }
    }

    /**
     * LGPD: tira do pedido encerrado os dados do vendedor, que não é cliente. Roda mesmo com a Ficha
     * desligada. Imóvel, valor e pagamento ficam. Não alcança o relatório e as consultas, que seguem
     * a retenção da OficialData (docs/produtos/ficha-do-imovel.md).
     */
    public function apagarDadosVencidos(): int
    {
        if (! Schema::hasTable('ficha_pedidos')) {
            return 0;
        }

        // A cópia do PDF que a Ficha baixou da OficialData vence no mesmo prazo dela.
        FichaPedido::whereNotNull('arquivo_path')->where('pdf_expira_em', '<', now())->get()->each(function (FichaPedido $p) {
            Storage::disk('local')->delete($p->arquivo_path);
            // Com ele vão as imagens das páginas e o PDF com a marca da imobiliária.
            \App\Support\Ficha\PaginasPdf::apagar($p);
            if (is_string($marca = data_get($p->dados, 'marca_pdf.arquivo'))) {
                Storage::disk('local')->delete($marca);
            }
            $p->update(['arquivo_path' => null]);
        });
        $apagados = 0;
        FichaPedido::whereIn('status', [FichaPedido::PRONTO, FichaPedido::ATENCAO, FichaPedido::EXPIRADO])
            ->where('created_at', '<', now()->subMonthsNoOverflow(self::MESES_DADOS))
            ->where(fn ($q) => $q->whereNotNull('dados->vendedores')->orWhereNotNull('dados->pessoa')->orWhereNotNull('dados->fiador')->orWhereNotNull('dados->proprietario')->orWhereNotNull('dados->motor->resultado->gatilhos')
                ->orWhereNotNull('dados->certidao->campos')->orWhereNotNull('dados->motor->resultado->documentos')
                // Quem a API devolveu (co-dono, cônjuge, inquilino, fiador) e as partes dos processos dos ônus (15/12/2026).
                ->orWhereNotNull('dados->motor->resultado->pessoas')->orWhereNotNull('dados->motor->resultado->processos_onus')
                ->orWhereNotNull('dados->motor->leitura')->orWhereNotNull('dados->motor->resultado->laudo')->orWhereNotNull('dados->motor->resultado->conta')
                ->orWhereNotNull('dados->motor->resultado->bens')->orWhereNotNull('dados->motor->resultado->tribunais')->orWhereNotNull('dados->motor->resultado->endereco')->orWhereNotNull('dados->motor->resultado->candidatos')->orWhereNotNull('dados->motor->resultado->empresas')
                ->orWhereNotNull('dados->motor->resultado->fiador->pessoas')->orWhereNotNull('dados->motor->resultado->fiador->processos_onus'))
            ->chunkById(200, function ($pedidos) use (&$apagados) {
                foreach ($pedidos as $p) {
                    $p->alterarDados(function (array $dados) {
                        // Os motivos e os campos da certidão também podem citar o vendedor.
                        unset($dados['vendedores'], $dados['pessoa'], $dados['fiador'], $dados['proprietario'], $dados['motor']['resultado']['gatilhos'],
                            $dados['motor']['resultado']['fiador']['gatilhos'], $dados['certidao']['campos'], $dados['motor']['resultado']['documentos'],
                            $dados['motor']['leitura'], $dados['motor']['resultado']['pessoas'], $dados['motor']['resultado']['processos_onus'],
                            $dados['motor']['resultado']['fiador']['pessoas'], $dados['motor']['resultado']['fiador']['processos_onus'],
                            // Os campos das telas de resultado (16/12/2026) também citam as pessoas.
                            $dados['motor']['resultado']['laudo'], $dados['motor']['resultado']['conta'], $dados['motor']['resultado']['bens'], $dados['motor']['resultado']['tribunais'],
                            $dados['motor']['resultado']['endereco'], $dados['motor']['resultado']['candidatos'], $dados['motor']['resultado']['empresas']);

                        return $dados;
                    });
                    $apagados++;
                }
            });

        return $apagados;
    }

    private function acompanhar(FichaPedido $p): void
    {
        $vigia = (self::PRODUTOS[$p->produto] ?? null) === 'vigia';
        if ($vigia && $p->status === FichaPedido::EM_PRODUCAO && filled($lido = data_get($p->dados, 'vigia_lido_em'))
            && \Carbon\CarbonImmutable::parse((string) $lido)->gt(now()->subMinutes(self::MINUTOS_VIGIA))) {
            return;
        }
        $s = $this->motor->situacao($p);
        $jaEmConferencia = data_get($p->dados, 'motor.fiador_conferencia') !== null;
        $this->guardarAndamento($p, $s);
        // Página Pessoas: quem entrou no pedido e, pronto, o que foi consultado. Nunca derruba o acompanhamento.
        rescue(fn () => app(PessoasFicha::class)->recolherSeMudou($p->fresh()), report: true);
        $status = $s['status'];
        $antes = (float) $p->devolvido;
        if ($s['devolvido'] !== null && $s['devolvido'] > 0) {
            $this->devolver($p, $this->naProporcao($p, $s['devolvido'], $s['preco'], $s['devolvido_cartorio'] ?? null), 'Devolução do relatório');
        }
        // Posso alugar?: o PDF promete resposta pelo e-mail do pedido; quem responde é o admin.
        if (($s['fiador_conferencia'] ?? false) && ! $jaEmConferencia) {
            $this->avisar($p->id, 'A matrícula do imóvel do fiador ficou em conferência no cartório (pedido '.$p->protocolo_oficialdata.' da OficialData). '
                .'O PDF promete resposta pelo e-mail do pedido. A OficialData concilia sozinha: este pedido avisa de novo se o valor voltar ou se a matrícula chegar.');
        }
        if (($s['fiador_tardio'] ?? false) && ! data_get($p->dados, 'fiador_tardio_avisado')) {
            $p->alterarDados(fn (array $atual) => array_replace($atual, ['fiador_tardio_avisado' => true]));
            $this->avisar($p->id, 'A matrícula do imóvel do fiador chegou depois do PDF. Baixe no pedido '.$p->protocolo_oficialdata
                .' da OficialData (conta parceira) e mande ao comprador pelo e-mail do pedido.');
        }
        // Vigia acompanhando: um e-mail por aviso novo; semanas em produção não são pedido parado.
        if ($vigia && $status === RelatorioPedido::STATUS_VIGIANDO && $p->status === FichaPedido::EM_PRODUCAO) {
            $this->avisosDoVigia($p->fresh(), (array) ($s['vigia']['alertas'] ?? []));

            return;
        }
        // e-Protocolo: no cartório não é pedido parado. Exigência, custas e devolução avisam o cliente e a equipe uma vez
        // por situação (a equipe resolve com o cliente); o registro e o cancelamento fecham sem PDF, com um e-mail.
        if (is_array($s['protocolo'] ?? null) && $p->status === FichaPedido::EM_PRODUCAO && in_array($status, ['protocolado', 'concluido'], true)) {
            $sit = (string) ($s['protocolo']['situacao'] ?? 'andamento');
            if ($status === 'concluido') {
                if (FichaPedido::whereKey($p->id)->where('status', FichaPedido::EM_PRODUCAO)
                    ->update(['status' => FichaPedido::PRONTO, 'avisado_pronto_em' => now()]) === 1) {
                    $this->destinatario($p)->notify(new \App\Notifications\Ficha\EProtocoloFichaNotification($p->fresh(), $sit));
                    if ($sit !== 'registrado') {
                        $this->avisar($p->id, 'O cartório encerrou o protocolo eletrônico '.($s['protocolo']['protocolo_onr'] ?? '').' sem registrar ('.($s['protocolo']['status_cartorio'] ?? $sit).'). Fale com o cliente pelo e-mail do pedido.');
                    }
                }

                return;
            }
            if (in_array($sit, ['exigencia', 'pagamento', 'devolvido'], true) && data_get($p->fresh()->dados, 'ep_avisada') !== $sit) {
                $p->alterarDados(fn (array $atual) => array_replace($atual, ['ep_avisada' => $sit]));
                $this->destinatario($p)->notify(new \App\Notifications\Ficha\EProtocoloFichaNotification($p->fresh(), $sit));
                $this->avisar($p->id, 'Protocolo eletrônico '.($s['protocolo']['protocolo_onr'] ?? '').': '.($s['protocolo']['status_cartorio'] ?? $sit)
                    .'. O cliente foi avisado de que a nossa equipe fala com ele pelo e-mail do pedido.');
            }

            return;
        }
        // Monitor da matrícula: semanas acompanhando não são pedido parado; o fim não tem PDF, tem um e-mail com o motivo.
        if ($status === 'monitorando' && $p->status === FichaPedido::EM_PRODUCAO) {
            return;
        }
        if ($status === 'concluido' && is_array($s['monitor'] ?? null) && $p->status === FichaPedido::EM_PRODUCAO) {
            if (FichaPedido::whereKey($p->id)->where('status', FichaPedido::EM_PRODUCAO)
                ->update(['status' => FichaPedido::PRONTO, 'avisado_pronto_em' => now()]) === 1) {
                $this->destinatario($p)->notify(new \App\Notifications\Ficha\MonitorFichaEncerradoNotification($p->fresh()));
            }

            return;
        }
        if ($p->status === FichaPedido::PRONTO) {
            // Devolução que sai depois do PDF: o visitante não acessa saldo.
            if (round((float) $p->devolvido - $antes, 2) > 0 && ! $this->assinaturas->assinante($p->user)) {
                $this->avisar($p->id, 'Depois do PDF pronto voltaram '.$this->brl(round((float) $p->devolvido - $antes, 2)).' ao saldo da conta. '
                    .'O comprador não acessa saldo: devolva pelo Asaas, por estorno parcial.');
            }

            return;
        }

        if ($status === RelatorioPedido::STATUS_PRONTO) {
            $this->motor->receber($p);
            // A troca de status é a trava do e-mail único.
            if (FichaPedido::whereKey($p->id)->where('status', $p->status)
                ->update(['status' => FichaPedido::PRONTO, 'avisado_pronto_em' => now()]) === 1) {
                $this->destinatario($p)->notify(new RelatorioFichaProntoNotification($p));
                $sobra = $this->saldo($p);
                // O assinante vê e usa o saldo em "Meu plano": a sobra é dele, não devolução.
                if ($sobra > 0 && ! $this->assinaturas->assinante($p->user)) {
                    $this->avisar($p->id, 'O relatório ficou pronto e sobrou '.$this->brl($sobra).' no saldo da conta (devolução parcial do relatório ou preço menor). O comprador não acessa saldo: devolva esse valor por estorno parcial no Asaas.');
                }
            }

            return;
        }
        if ($p->status !== FichaPedido::EM_PRODUCAO) {
            return;
        }

        if ($status === null || $status === RelatorioPedido::STATUS_FALHOU) {
            $cartorio = $s['em_conferencia']
                ? 'O emolumento do cartório está em conferência e ainda não voltou.'
                : 'O emolumento não está em conferência.';
            $this->atencao($p->id, 'O relatório falhou: '.($s['motivo'] ?? 'sem registro').' Já voltou ao saldo da conta: '.$this->brl($this->saldo($p)).'. '
                .$cartorio.($this->assinaturas->assinante($p->user)
                    ? ' É assinante: o valor volta ao crédito e ao saldo dele, que o usa em outro pedido, sem devolução pelo Asaas.'
                    : ' Devolva pelo Asaas, por estorno parcial, só o que está no saldo; o resto depende do cartório.'), FichaPedido::EM_PRODUCAO);

            return;
        }

        $this->avisarParado($p, $status === RelatorioPedido::STATUS_AGUARDANDO_DADOS
            ? 'O relatório pede um dado: '.($s['motivo'] ?: 'sem detalhe').' O comprador não tem tela para responder; complete na OficialData, com a conta do relatório.' : null);
    }

    /**
     * O que volta ao cliente quando a OficialData devolveria `$devolvido` de `$preco`. O cartório é o mesmo
     * dos dois lados; o relatório, o cliente pode ter pago com desconto do plano. Então a parte do
     * relatório volta na proporção do que ele pagou, e o cartório volta inteiro.
     *
     * `$cartorio`: quanto do devolvido a OficialData diz ser cartório. Sem ele (API antiga), supõe que
     * o serviço volta primeiro, o que encolhia o cartório devolvido antes do serviço inteiro (o
     * reembolso do cartório e a matrícula do fiador), na proporção do desconto.
     */
    private function naProporcao(FichaPedido $p, float $devolvido, float $preco, ?float $cartorio = null): float
    {
        $relatorioLa = round($preco - $p->emolumento, 2);
        if ($relatorioLa <= 0 || $devolvido >= $preco) {
            return $devolvido >= $preco ? $p->valor : min($devolvido, $p->valor);
        }
        $relatorioAqui = round($p->valor - $p->emolumento, 2);
        $cartorio = $cartorio === null ? max(0.0, $devolvido - $relatorioLa) : min(max(0.0, $cartorio), $devolvido);
        $servico = min(round($devolvido - $cartorio, 2), $relatorioLa);

        return round(min($p->valor, $cartorio + $servico * $relatorioAqui / $relatorioLa), 2);
    }

    /**
     * Vigia: manda o e-mail de cada aviso que o comprador ainda não recebeu (pelo `id` do aviso, gravado antes
     * do envio) e marca a leitura, que só volta depois de `MINUTOS_VIGIA`.
     *
     * @param  list<array<string, mixed>>  $alertas
     */
    private function avisosDoVigia(FichaPedido $p, array $alertas): void
    {
        $dados = (array) $p->dados;
        $avisados = array_values((array) ($dados['vigia_avisados'] ?? []));
        $novos = array_values(array_filter($alertas, fn ($a) => filled($a['id'] ?? null) && ! in_array($a['id'], $avisados, true)));
        $p->alterarDados(fn (array $atual) => array_replace($atual, ['vigia_avisados' => array_values(array_unique(array_merge(
            (array) ($atual['vigia_avisados'] ?? []), array_column($novos, 'id')))), 'vigia_lido_em' => now()->toIso8601String()]));
        foreach ($novos as $alerta) {
            $this->destinatario($p)->notify(new VigiaAlertaFichaNotification($p, (array) $alerta));
        }
    }

    /** Aviso único ao admin de pedido parado, sem mudar o que o comprador vê. */
    private function avisarParado(FichaPedido $p, ?string $motivo): void
    {
        $motivo ??= $p->status === FichaPedido::EM_PRODUCAO && $p->pago_em?->lt(now()->subHours(self::HORAS_PARADO))
            ? 'O relatório está em produção há mais de '.self::HORAS_PARADO.' horas.' : null;
        if ($motivo !== null && FichaPedido::whereKey($p->id)->whereNull('alertado_em')->update(['alertado_em' => now()]) === 1) {
            $this->avisar($p->id, $motivo);
        }
    }

    /**
     * Quem recebe o aviso: quem pediu, enquanto for da conta; quem saiu da equipe não leva o link do
     * relatório, e o dono recebe (a mesma regra de `DestinatarioConsulta` na OficialData).
     */
    private function destinatario(FichaPedido $p): User
    {
        $autor = $p->autor;

        return $autor !== null && $autor->bloqueado_em === null && $autor->accountOwner()->id === $p->user_id ? $autor : $p->user;
    }

    private function expirar(FichaPedido $p): void
    {
        try {
            if (($cobranca = (string) $p->pagamento?->mp_payment_id) !== '') {
                AsaasClient::recebimento()->removerCobranca($cobranca);
            }
        } catch (\Throwable $e) {
            // Sem o cancelamento, um Pix pago depois cai no caminho "pago depois de expirar".
            report($e);
        }
        FichaPedido::whereKey($p->id)->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)->update(['status' => FichaPedido::EXPIRADO]);
    }

    private function saldo(FichaPedido $p): float
    {
        return round(app(SaldoService::class)->getBalance($p->user()->firstOrFail()), 2);
    }

    private function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    private function avisar(int $id, string $motivo): void
    {
        try {
            Notification::send(User::where('is_admin', true)->whereNotNull('email')->get(), new PedidoFichaAtencaoAdmin(FichaPedido::findOrFail($id), $motivo));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function atencao(int $id, string $motivo, string $de): void
    {
        try {
            $mudou = FichaPedido::whereKey($id)->where('status', $de)->update([
                'status' => FichaPedido::ATENCAO,
                'motivo_atencao' => mb_substr($motivo, 0, 1000),
                'pago_em' => DB::raw("coalesce(pago_em, '".now()->toDateTimeString()."')"),
            ]);
            Log::error('ficha: pedido pago exige atenção', ['ficha_pedido' => $id, 'motivo' => $motivo]);
            if ($mudou === 1) {
                $this->avisar($id, $motivo);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Modo do produto: o do relatório (`PRODUTOS`) ou `documento`, para o documento avulso à venda. */
    public static function modoDe(string $produto): ?string
    {
        return self::PRODUTOS[$produto] ?? (DocumentosFicha::doProduto($produto) !== null ? 'documento' : null);
    }

    private function modo(string $produto): string
    {
        return self::modoDe($produto) ?? throw new RuntimeException('Este produto ainda não está à venda.');
    }

    /**
     * Só os campos que o relatório usa: é o que fica em `FichaPedido::dados` e o que chega ao motor.
     * `$comSolicitante`: o pedido (não a cotação) leva quem pede a matrícula ou a certidão.
     */
    private function pedido(array $dados, string $produto, ?User $conta = null, bool $comSolicitante = false): array
    {
        return match ($modo = $this->modo($produto)) {
            'bens' => $this->dadosBens($dados),
            'locacao' => $this->dadosLocacao($dados),
            'documento' => $this->dadosDocumento($dados, $produto, $conta, $comSolicitante),
            'escritura' => $this->dadosKit($dados),
            'vigia' => $this->dadosVigia($dados),
            default => $this->dadosR2($dados, $modo),
        };
    }

    /**
     * Documento avulso. Pesquisa prévia: a pessoa e o estado (os dados pessoais ficam em `pessoa`, que a
     * retenção apaga). Matrícula e inteiro teor: o imóvel e quem pede, que é o cliente da Ficha.
     */
    private function dadosDocumento(array $dados, string $produto, ?User $conta, bool $comSolicitante): array
    {
        $doc = DocumentosFicha::doProduto($produto);
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));
        if ($doc['campos'] === 'certidao') {
            $chave = count($doc['tipos']) === 1 ? $doc['tipos'][0] : $texto('certidao.chave');
            if (! in_array($chave, $doc['tipos'], true)) {
                throw new RuntimeException('Escolha a certidão.');
            }
            $campos = array_map(fn ($v) => trim((string) $v), array_filter((array) data_get($dados, 'certidao.campos', []), fn ($v) => is_scalar($v) && trim((string) $v) !== ''));
            ksort($campos);
            $pedido = ['tipo' => 'documento', 'documento' => $doc['slug'], 'certidao' => ['chave' => $chave, 'uf' => strtoupper($texto('certidao.uf')),
                'municipio' => $texto('certidao.municipio'), 'cartorio' => (int) $texto('certidao.cartorio'), 'pedido_por' => $texto('certidao.pedido_por'),
                'campos' => $campos, 'finalidade' => $texto('certidao.finalidade') ?: '2']];
            if (($cotacao = (int) data_get($dados, 'cotacao', 0)) > 0) {
                $pedido['cotacao'] = $cotacao;
            }

            return $comSolicitante ? $pedido + ['solicitante' => $this->solicitante($dados, $conta)] : $pedido;
        }
        if ($doc['campos'] === 'qualificada') {
            // A pessoa fica em `pessoa`, que a retenção apaga; a cidade e os cartórios, em `qualificada`.
            $cartorios = array_values(array_unique(array_map('intval', array_filter((array) data_get($dados, 'qualificada.cartorios', []), 'is_scalar'))));
            sort($cartorios);
            $pedido = ['tipo' => 'documento', 'documento' => $doc['slug'], 'uf' => strtoupper($texto('uf')),
                'pessoa' => ['documento' => Documento::normalizar($texto('pessoa.documento')), 'nome' => $texto('pessoa.nome'),
                    'finalidade' => $texto('pessoa.finalidade')],
                'qualificada' => ['municipio' => $texto('qualificada.municipio'), 'cartorios' => $cartorios]];
            if (($cotacao = (int) data_get($dados, 'cotacao', 0)) > 0) {
                $pedido['cotacao'] = $cotacao;
            }

            return $pedido;
        }
        if ($doc['campos'] === 'eprotocolo') {
            // Data do campo de data (aaaa-mm-dd) ou já como o ONR escreve (dd/mm/aaaa).
            $data = fn (string $v) => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1 ? "{$m[3]}/{$m[2]}/{$m[1]}" : $v;
            // Linha de parte em branco (o formulário começa com uma de cada) não vai.
            $partes = fn (string $chave) => array_values(array_filter(array_map(fn ($x) => ['documento' => Documento::normalizar(trim((string) ($x['documento'] ?? ''))),
                'nome' => trim((string) ($x['nome'] ?? ''))], array_filter((array) data_get($dados, "eprotocolo.{$chave}", []), 'is_array')),
                fn ($x) => $x['documento'] !== '' || $x['nome'] !== ''));
            $tipo = $texto('eprotocolo.tipo_documento');
            $t = (array) data_get($dados, 'eprotocolo.tabeliao', []);
            $pedido = ['tipo' => 'documento', 'documento' => $doc['slug'], 'eprotocolo' => [
                'uf' => strtoupper($texto('eprotocolo.uf')), 'municipio' => $texto('eprotocolo.municipio'), 'cartorio' => (int) $texto('eprotocolo.cartorio'),
                'servico' => $texto('eprotocolo.servico'), 'tipo_documento' => $tipo, 'data_titulo' => $data($texto('eprotocolo.data_titulo')),
                'livro' => $texto('eprotocolo.livro'), 'folhas' => $texto('eprotocolo.folhas'), 'titulo' => $texto('eprotocolo.titulo'),
                'outorgantes' => $partes('outorgantes'), 'outorgados' => $partes('outorgados'),
                // O tabelionato só vai na escritura pública.
                'tabeliao' => $tipo === '1' ? array_map(fn ($v) => trim((string) $v), [
                    'data_lavratura' => $data(trim((string) ($t['data_lavratura'] ?? ''))), 'uf' => strtoupper(trim((string) ($t['uf'] ?? ''))),
                    'nome' => $t['nome'] ?? '', 'cidade' => $t['cidade'] ?? '', 'comarca' => $t['comarca'] ?? '', 'cns' => $t['cns'] ?? '',
                    'livro' => $t['livro'] ?? '', 'folha' => $t['folha'] ?? '']) : null,
            ]];
            if (($cotacao = (int) data_get($dados, 'cotacao', 0)) > 0) {
                $pedido['cotacao'] = $cotacao;
            }

            return $comSolicitante ? $pedido + ['solicitante' => $this->solicitante($dados, $conta)] : $pedido;
        }
        if ($doc['campos'] === 'monitor') {
            $pedido = ['tipo' => 'documento', 'documento' => $doc['slug'], 'monitor' => ['uf' => strtoupper($texto('monitor.uf')),
                'municipio' => $texto('monitor.municipio'), 'cartorio' => (int) $texto('monitor.cartorio'), 'matricula' => $texto('monitor.matricula')]];
            if (($cotacao = (int) data_get($dados, 'cotacao', 0)) > 0) {
                $pedido['cotacao'] = $cotacao;
            }
            // Pedido a partir do Vigia: liga ao vigia pelo código dele, para o Vigia mostrar a situação do monitor.
            if (($token = $texto('vigia')) !== '' && ($vigia = FichaPedido::where('token', $token)
                ->where('produto', 'vigia-ate-a-escritura')->value('id')) !== null) {
                $pedido['vigia'] = (int) $vigia;
            }

            return $comSolicitante ? $pedido + ['solicitante' => $this->solicitante($dados, $conta)] : $pedido;
        }
        if ($doc['campos'] === 'leitura') {
            // O código do PDF na API de anexos da OficialData e o nome do arquivo, para a tela.
            return ['tipo' => 'documento', 'documento' => $doc['slug'],
                'leitura' => ['anexo' => $texto('leitura.anexo'), 'nome' => mb_substr($texto('leitura.nome'), 0, 150) ?: 'matricula.pdf']];
        }
        if ($doc['campos'] === 'iptu') {
            // A cidade vem da lista da API (`es:vila-velha`, rótulo "Vila Velha/ES"); o dono fica em `proprietario`,
            // que a retenção apaga.
            $prefeitura = strtolower($texto('iptu.prefeitura'));
            $cidade = collect($this->motor->opcoes()['cidades_iptu'])->firstWhere('valor', $prefeitura) ?? [];
            [$municipio, $uf] = array_pad(explode('/', (string) preg_replace('/\s*\(.*\)$/', '', (string) ($cidade['rotulo'] ?? $cidade['label'] ?? '')), 2), 2, '');
            $dono = Documento::normalizar($texto('proprietario.documento'));
            if (! Documento::valido($dono)) {
                throw new RuntimeException('Confira o CPF ou CNPJ do dono do imóvel.');
            }

            return ['tipo' => 'documento', 'documento' => $doc['slug'],
                'iptu' => ['prefeitura' => $prefeitura, 'inscricao' => $texto('iptu.inscricao'), 'municipio' => trim($municipio), 'uf' => strtoupper(trim($uf))],
                'proprietario' => ['documento' => $dono, 'nome' => $texto('proprietario.nome')]];
        }
        if ($doc['campos'] === 'nacional') {
            // A pessoa fica em `pessoa`, que a retenção apaga; os estados marcados, em ordem e sem repetir.
            $ufs = array_values(array_unique(array_map(fn ($u) => strtoupper(trim((string) $u)), array_filter((array) data_get($dados, 'ufs', []), 'is_scalar'))));
            sort($ufs);

            return ['tipo' => 'documento', 'documento' => $doc['slug'], 'ufs' => $ufs,
                'pessoa' => ['documento' => Documento::normalizar($texto('pessoa.documento')), 'nome' => $texto('pessoa.nome'),
                    'finalidade' => $texto('pessoa.finalidade')]];
        }
        if ($doc['campos'] === 'consulta-pessoa') {
            // Consulta avulsa de pessoa: a fonte do CPF pode pedir o nascimento; ele fica em `pessoa`, que a retenção apaga.
            if ($doc['slug'] === \App\Services\Api\DocumentosPessoaApi::NOME) {
                return ['tipo' => 'documento', 'documento' => $doc['slug'], 'uf' => '',
                    'pessoa' => ['nome' => $texto('pessoa.nome'), 'finalidade' => $texto('pessoa.finalidade')]];
            }
            $documento = Documento::normalizar($texto('pessoa.documento'));
            if (! Documento::valido($documento)) {
                throw new RuntimeException('Confira o CPF ou CNPJ da pessoa.');
            }
            if ($doc['slug'] === \App\Services\Api\DocumentosPessoaApi::EMPRESAS) {
                return ['tipo' => 'documento', 'documento' => $doc['slug'], 'uf' => '',
                    'pessoa' => ['documento' => $documento, 'nome' => $texto('pessoa.nome')]];
            }
            // Localizar pessoa: a base não usa o nascimento; o motivo vai com o pedido e fica gravado na OficialData.
            if (DocumentosFicha::exigeLogin($doc['produto'])) {
                return ['tipo' => 'documento', 'documento' => $doc['slug'], 'uf' => '',
                    'pessoa' => ['documento' => $documento, 'nome' => $texto('pessoa.nome'), 'finalidade' => $texto('pessoa.finalidade')]];
            }
            $cpf = strlen($documento) === 11;
            if ($cpf && $texto('pessoa.nascimento') === '') {
                throw new RuntimeException('Informe a data de nascimento.');
            }

            return ['tipo' => 'documento', 'documento' => $doc['slug'], 'uf' => \App\Services\Api\DocumentosPessoaApi::semEstado($doc['slug']) ? '' : strtoupper($texto('uf')),
                'pessoa' => ['documento' => $documento, 'nome' => $texto('pessoa.nome')] + ($cpf ? ['nascimento' => $texto('pessoa.nascimento')] : [])];
        }
        if ($doc['campos'] === 'pessoa') {
            return ['tipo' => 'documento', 'documento' => $doc['slug'], 'uf' => strtoupper($texto('uf')),
                'pessoa' => ['documento' => Documento::normalizar($texto('pessoa.documento')), 'nome' => $texto('pessoa.nome'),
                    'finalidade' => $texto('pessoa.finalidade')]];
        }
        $pedido = ['tipo' => 'documento', 'documento' => $doc['slug'],
            'imovel' => ['matricula' => $texto('imovel.matricula'), 'cartorio' => $texto('imovel.cartorio'),
                'municipio' => $texto('imovel.municipio'), 'uf' => strtoupper($texto('imovel.uf'))]];

        return $comSolicitante ? $pedido + ['solicitante' => $this->solicitante($dados, $conta)] : $pedido;
    }

    /**
     * Consulta de pessoa recusada pela API: o motivo é escrito para o cliente (estado sem fonte para o tipo, nascimento
     * que falta), ao contrário da trava do cartório, que fala da conta OficialData.
     *
     * @throws RuntimeException
     */
    private function recusaDaPessoa(string $produto, array $preco): void
    {
        if ((DocumentosFicha::doProduto($produto)['campos'] ?? null) === 'consulta-pessoa' && ! ($preco['liberado'] ?? false)) {
            throw new RuntimeException(filled($preco['motivo'] ?? null) ? (string) $preco['motivo'] : self::RECUSA);
        }
    }

    /** Quem pede: o dono da conta, se ela tem documento; senão o que veio no formulário (logado ou comprador). */
    private function solicitante(array $dados, ?User $conta): array
    {
        $dono = $conta?->accountOwner();
        $daConta = Documento::normalizar((string) ($dono?->cnpj ?: $dono?->cpf));
        [$documento, $nome] = $daConta !== ''
            ? [$daConta, trim($dono->name.' '.$dono->sobrenome)]
            : [Documento::normalizar((string) (data_get($dados, 'solicitante.documento') ?? data_get($dados, 'comprador.documento') ?? '')),
                trim((string) (data_get($dados, 'solicitante.nome') ?? data_get($dados, 'comprador.nome') ?? ''))];
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Informe o seu CPF ou CNPJ para pedir o documento.');
        }

        return ['documento' => $documento, 'nome' => $nome !== '' ? $nome : (string) $dono?->email];
    }

    /** Busca de bens (R3): pessoa pesquisada, finalidade e estados. Os dados pessoais ficam em `pessoa`. */
    private function dadosBens(array $dados): array
    {
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));
        $ufs = array_values(array_unique(array_map(fn ($uf) => strtoupper(trim((string) $uf)), (array) ($dados['ufs'] ?? []))));
        if ($ufs === []) {
            throw new RuntimeException('Escolha pelo menos um estado.');
        }

        return [
            'tipo' => 'bens',
            'ufs' => $ufs,
            'pessoa' => ['documento' => Documento::normalizar($texto('pessoa.documento')), 'nome' => $texto('pessoa.nome'),
                'finalidade' => $texto('pessoa.finalidade')],
        ];
    }

    /**
     * Posso alugar? (R4): o inquilino em `pessoa` e o fiador opcional em `fiador`, que a retenção apaga.
     * O aceite é a declaração do formulário; a finalidade é a padrão do R4.
     */
    private function dadosLocacao(array $dados): array
    {
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));
        $fiador = null;
        if ($texto('fiador.documento') !== '') {
            $fiador = ['documento' => Documento::normalizar($texto('fiador.documento')), 'nome' => $texto('fiador.nome'),
                'nascimento' => $texto('fiador.nascimento') ?: null,
                'imovel' => ['matricula' => $texto('fiador.imovel.matricula'), 'cartorio' => $texto('fiador.imovel.cartorio'),
                    'municipio' => $texto('fiador.imovel.municipio'), 'uf' => strtoupper($texto('fiador.imovel.uf'))]];
        }

        return array_filter([
            'tipo' => 'locacao',
            'uf' => strtoupper($texto('uf')),
            'aluguel' => round((float) $texto('aluguel'), 2),
            'aceite' => true,
            'pessoa' => ['documento' => Documento::normalizar($texto('pessoa.documento')), 'nome' => $texto('pessoa.nome'),
                'finalidade' => (string) config('relatorios.inquilino.finalidade_padrao')],
            'fiador' => $fiador,
        ], fn ($v) => $v !== null);
    }

    /**
     * Kit da escritura: o imóvel e até 4 vendedores (o cônjuge entra como vendedor), cada um com a UF
     * do domicílio quando ela difere da do imóvel.
     */
    private function dadosKit(array $dados): array
    {
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));
        $vendedores = [];
        foreach (array_values((array) ($dados['vendedores'] ?? [])) as $i => $v) {
            $vendedores[] = ['documento' => Documento::normalizar($texto("vendedores.{$i}.documento")), 'nome' => $texto("vendedores.{$i}.nome"),
                'nascimento' => $texto("vendedores.{$i}.nascimento") ?: null, 'uf' => strtoupper($texto("vendedores.{$i}.uf")) ?: null];
        }

        return [
            'modo' => 'escritura',
            'imovel' => ['matricula' => $texto('imovel.matricula'), 'cartorio' => $texto('imovel.cartorio'),
                'municipio' => $texto('imovel.municipio'), 'uf' => strtoupper($texto('imovel.uf'))],
            'vendedores' => $vendedores,
            'iptu_prefeitura' => $texto('iptu_prefeitura') ?: null,
            'iptu_inscricao' => $texto('iptu_inscricao') ?: null,
        ];
    }

    /**
     * Vigia até a escritura: o imóvel, até 4 vendedores (nome e CPF ou CNPJ), a data da escritura e o celular
     * do aviso (opcional; o WhatsApp sai do número da OficialData).
     */
    private function dadosVigia(array $dados): array
    {
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));
        $vendedores = [];
        foreach (array_values((array) ($dados['vendedores'] ?? [])) as $i => $v) {
            $vendedores[] = ['documento' => Documento::normalizar($texto("vendedores.{$i}.documento")), 'nome' => $texto("vendedores.{$i}.nome")];
        }
        $telefone = preg_replace('/\D/', '', $texto('aviso.telefone'));

        return [
            'modo' => 'vigia',
            'imovel' => ['matricula' => $texto('imovel.matricula'), 'cartorio' => $texto('imovel.cartorio'),
                'municipio' => $texto('imovel.municipio'), 'uf' => strtoupper($texto('imovel.uf'))],
            'vendedores' => $vendedores,
            'escritura_em' => $texto('escritura_em'),
            'aviso' => ['telefone' => $telefone !== '' ? $telefone : null],
        ];
    }

    /** Só os campos do R2: nada mais do pedido público chega ao motor. */
    private function dadosR2(array $dados, string $modo): array
    {
        $texto = fn (string $chave) => trim((string) data_get($dados, $chave, ''));

        return [
            'modo' => $modo,
            'imovel' => ['matricula' => $texto('imovel.matricula'), 'cartorio' => $texto('imovel.cartorio'),
                'municipio' => $texto('imovel.municipio'), 'uf' => strtoupper($texto('imovel.uf'))],
            'vendedores' => [['documento' => Documento::normalizar($texto('vendedor.documento')), 'nome' => $texto('vendedor.nome'),
                'nascimento' => $texto('vendedor.nascimento') ?: null]],
            'iptu_prefeitura' => $texto('iptu_prefeitura') ?: null,
            'iptu_inscricao' => $texto('iptu_inscricao') ?: null,
        ];
    }
}
