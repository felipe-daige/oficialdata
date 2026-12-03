<?php

namespace App\Services\Ficha;

use App\Actions\Asaas\CriarDepositoAsaas;
use App\Models\FichaPedido;
use App\Models\MercadoPagoPayment;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Notifications\Ficha\PedidoFichaAtencaoAdmin;
use App\Notifications\Ficha\PedidoFichaCriadoNotification;
use App\Notifications\Ficha\RelatorioFichaProntoNotification;
use App\Services\Asaas\AsaasClient;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte;
use App\Services\PricingCatalogService;
use App\Services\Relatorios\PedidoRelatorioImovel;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\SaldoService;
use App\Support\Documento;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\ProdutosFicha;
use App\Support\Reports\MarcaPdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Compra avulsa do "Posso comprar?" na Ficha: cota, cobra no Pix e, pago, abre o R2.
 *
 * O dinheiro anda pelo depósito Asaas que já existe e pelo débito do `PedidoRelatorioImovel`. Aqui
 * só se garante: preço do servidor, trava de venda conferida ANTES do Pix, um relatório por
 * pagamento, e nunca debitar mais do que o Pix pagou. O que não fecha vira `atencao` e espera uma
 * pessoa, inclusive a devolução (decisão do Felipe, 01/12/2026).
 */
class PedidoFichaService
{
    /** Produtos vendidos pela Ficha => modo do relatório. */
    public const PRODUTOS = ['posso-comprar' => 'compra', 'pronto-para-anunciar' => 'anunciar', 'imoveis-da-pessoa' => 'bens'];

    /** Horas até o Pix não pago expirar e até o pedido pago parado gerar aviso. */
    public const HORAS_EXPIRA = 24;

    public const HORAS_PARADO = 12;

    /** Meses que o pedido guarda CPF, nome e nascimento do vendedor (Felipe, 01/12/2026). */
    public const MESES_DADOS = 6;

    private const RECUSA = 'Não conseguimos vender o relatório deste imóvel agora. Fale com a gente pelo e-mail do rodapé.';

    private const JA_ABERTO = 'Já havia um relatório aberto deste imóvel e vendedor; o segundo pagamento ficou no saldo.';

    public function __construct(
        private PedidoRelatorioImovel $relatorios,
        private CompradorFicha $compradores,
        private CriarDepositoAsaas $deposito,
        private FonteRegistry $fontes,
        private RelatorioPedidoService $relatoriosR1,
        private AssinaturaFicha $assinaturas,
    ) {}

    /**
     * `$conta` é quem pede logado: o preço sai com o desconto do plano da conta dele (a do dono, se
     * for colega de equipe), e `pix` é só o que o crédito e o saldo do dono não cobrem. Sem conta,
     * preço de tabela e Pix do total.
     *
     * @return array{nosso: float, emolumento: float, total: float, pix: float}
     */
    public function cotar(array $dados, string $produto = 'posso-comprar', ?User $conta = null): array
    {
        $preco = $this->orcar($conta?->accountOwner() ?? new User, $dados, $this->modo($produto));

        return $preco + ['pix' => $conta === null ? $preco['total'] : $this->pix($conta, $preco)];
    }

    /** @throws RuntimeException mensagem pronta para a tela */
    public function criar(array $dados, ?string $ip, ?string $userAgent, string $produto = 'posso-comprar', ?User $conta = null): FichaPedido
    {
        $modo = $this->modo($produto);
        // Sem o R2 liberado para todos, todo pedido pago bateria no 403 do `abrir`.
        if (config('relatorios.imovel.liberado_para') !== 'todos') {
            throw new RuntimeException(self::RECUSA);
        }
        if (FichaPedido::where('created_at', '>', now()->subDay())->count() >= (int) config('app.ficha_teto_pedidos_dia', 50)) {
            throw new RuntimeException('Muitos pedidos hoje. Tente de novo amanhã ou fale com a gente pelo e-mail do rodapé.');
        }

        $preco = $this->orcar($conta?->accountOwner() ?? new User, $dados, $modo);
        $pedidoR2 = $modo === 'bens' ? $this->dadosBens($dados) : $this->dadosR2($dados, $modo);

        // Antes da conta e do Pix: depois de pago, o cartório não devolve. O texto da trava fala da
        // conta OficialData e não vai para o público.
        if ($modo === 'bens') {
            if (config('relatorios.bens.liberado_para') !== 'todos' || config('relatorios.liberado_para') !== 'todos'
                || ! in_array('pesquisa_previa_bens', app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis(), true)
                || ! app(\App\Services\Rpa\SaldoOnr::class)->comporta($preco['emolumento'])) {
                throw new RuntimeException(self::RECUSA);
            }
        } else {
            $fonte = $this->fontes->get('registradores_matricula');
            if (! $fonte instanceof RegistradoresMatriculaFonte
                || $fonte->motivoVendaBloqueada($this->relatorios->alvoImovel($pedidoR2['imovel'])) !== null) {
                throw new RuntimeException(self::RECUSA);
            }
        }

        // O pedido é da CONTA (o dono paga e toda a equipe vê); `autor` é quem pediu e recebe os e-mails.
        $autor = $conta ?? $this->compradores->garantir($dados['comprador'], $ip, $userAgent);
        $user = $autor->accountOwner();

        return DB::transaction(function () use ($user, $autor, $dados, $pedidoR2, $preco, $produto, $conta) {
            // Duplo clique: serializa por comprador e devolve o pedido que já existe (o Pix, ou o
            // pago com crédito e saldo).
            User::whereKey($user->id)->lockForUpdate()->first();
            $aberto = FichaPedido::where('user_id', $user->id)
                ->where(fn ($q) => $q->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)
                    ->orWhere(fn ($q) => $q->where('status', FichaPedido::EM_PRODUCAO)->whereNull('pagamento_id')))
                ->where('created_at', '>', now()->subMinutes(30))->latest('id')->get()
                ->first(fn (FichaPedido $p) => $p->dados == $pedidoR2 && $p->valor === $preco['total']);
            if ($aberto !== null) {
                return $aberto;
            }

            // Logado: crédito e saldo primeiro. O que cobrem tudo abre já, sem Pix.
            $pix = $conta === null ? $preco['total'] : $this->pix($user, $preco);
            if ($pix <= 0) {
                $pedido = FichaPedido::create(['token' => Str::random(40), 'produto' => $produto, 'user_id' => $user->id,
                    'autor_user_id' => $autor->id, 'dados' => $pedidoR2, 'valor' => $preco['total'], 'emolumento' => $preco['emolumento']]);
                $this->abrirPeloSaldo($pedido);

                return $pedido->refresh();
            }

            // O Asaas não cobra Pix abaixo do mínimo; a diferença fica no saldo do assinante.
            $pagamento = $this->deposito->execute($user, max($pix, PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA),
                $conta === null ? $dados['comprador']['documento'] : ($user->cnpj ?: $user->cpf), 'pix',
                descricao: MarcaFicha::NOME.': '.(ProdutosFicha::buscar($produto)['nome'] ?? $produto), pedidoExato: true);

            $pedido = FichaPedido::create([
                'token' => Str::random(40),
                'produto' => $produto,
                'user_id' => $user->id,
                'autor_user_id' => $autor->id,
                'dados' => $pedidoR2,
                'valor' => $preco['total'],
                'emolumento' => $preco['emolumento'],
                'pagamento_id' => $pagamento->id,
            ]);
            $autor->notify(new PedidoFichaCriadoNotification($pedido));

            return $pedido->refresh();
        });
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
            $this->atencao($id, 'Pago depois de expirar (Pix de mais de '.self::HORAS_EXPIRA.' h). O valor está no saldo da conta; devolva pelo Asaas ou abra o relatório.', FichaPedido::EXPIRADO);

            return;
        }

        try {
            DB::transaction(function () use ($id) {
                $pedido = FichaPedido::whereKey($id)->lockForUpdate()->first();
                if ($pedido->status !== FichaPedido::AGUARDANDO_PAGAMENTO) {
                    return;
                }

                $this->abrirRelatorio($pedido);
            });
        } catch (\Throwable $e) {
            $this->atencao($id, $e->getMessage(), FichaPedido::AGUARDANDO_PAGAMENTO);
        }
    }

    /** Abre o relatório do pedido pago, dentro da transação de quem chama. Lança se não fecha. */
    private function abrirRelatorio(FichaPedido $pedido): void
    {
        $relatorio = ($pedido->dados['tipo'] ?? null) === 'bens'
            ? $this->relatoriosR1->abrir($pedido->user, $pedido->autor ?? $pedido->user, $this->paraRelatorioBens($pedido->dados))
            : $this->relatorios->abrir($pedido->user, $pedido->autor ?? $pedido->user, $pedido->dados);
        if (! $relatorio->wasRecentlyCreated) {
            throw new RuntimeException(self::JA_ABERTO);
        }
        // Desfaz tudo (débito e job, na mesma conexão) se o preço subiu depois da cotação.
        if (round((float) $relatorio->preco_cobrado, 2) > round($pedido->valor, 2)) {
            throw new RuntimeException('O preço subiu depois do Pix: pago '.$pedido->valor.', agora '.$relatorio->preco_cobrado.'.');
        }

        // O worker monta o PDF: a marca viaja no relatório, não no host.
        $relatorio->update(['composicao' => ['marca' => MarcaPdf::FICHA, 'ficha_pedido' => $pedido->id] + (array) $relatorio->composicao]);
        $pedido->update(['status' => FichaPedido::EM_PRODUCAO, 'pago_em' => now(), 'relatorio_pedido_id' => $relatorio->id]);
    }

    /** Pedido pago com crédito e saldo: qualquer falha desfaz o pedido inteiro e volta à tela. */
    private function abrirPeloSaldo(FichaPedido $pedido): void
    {
        try {
            $this->abrirRelatorio($pedido);
        } catch (\Throwable $e) {
            $motivo = $e->getMessage();
            if (! in_array($motivo, [self::JA_ABERTO, 'saldo_insuficiente', 'falha_debito'], true)) {
                report($e);
            }

            throw new RuntimeException(match ($motivo) {
                self::JA_ABERTO => 'Você já tem um relatório aberto deste imóvel e vendedor. Ele está em Meus pedidos.',
                'saldo_insuficiente', 'falha_debito' => 'O seu crédito ou saldo mudou enquanto você pedia. Confira o preço e peça de novo.',
                default => self::RECUSA,
            });
        }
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

        FichaPedido::with(['relatorio', 'user'])->whereIn('status', [FichaPedido::EM_PRODUCAO, FichaPedido::ATENCAO])
            ->whereNotNull('relatorio_pedido_id')->get()->each(fn (FichaPedido $p) => $this->acompanhar($p));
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

        $apagados = 0;
        FichaPedido::whereIn('status', [FichaPedido::PRONTO, FichaPedido::ATENCAO, FichaPedido::EXPIRADO])
            ->where('created_at', '<', now()->subMonthsNoOverflow(self::MESES_DADOS))
            ->where(fn ($q) => $q->whereNotNull('dados->vendedores')->orWhereNotNull('dados->pessoa'))
            ->chunkById(200, function ($pedidos) use (&$apagados) {
                foreach ($pedidos as $p) {
                    $dados = (array) $p->dados;
                    unset($dados['vendedores'], $dados['pessoa']);
                    $p->update(['dados' => $dados]);
                    $apagados++;
                }
            });

        return $apagados;
    }

    private function acompanhar(FichaPedido $p): void
    {
        $status = $p->relatorio?->status;

        if ($status === RelatorioPedido::STATUS_PRONTO) {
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
            $cartorio = data_get($p->relatorio?->composicao, 'estorno_reconciliacao') !== null
                ? 'O emolumento do cartório está em conferência e ainda não voltou.'
                : 'O emolumento não está em conferência.';
            $this->atencao($p->id, 'O relatório falhou: '.($p->relatorio?->erro ?? 'sem registro').' Já voltou ao saldo da conta: '.$this->brl($this->saldo($p)).'. '
                .$cartorio.($this->assinaturas->assinante($p->user)
                    ? ' É assinante: o valor volta ao crédito e ao saldo dele, que o usa em outro pedido, sem devolução pelo Asaas.'
                    : ' Devolva pelo Asaas, por estorno parcial, só o que está no saldo; o resto depende do cartório.'), FichaPedido::EM_PRODUCAO);

            return;
        }

        $parado = $status === RelatorioPedido::STATUS_AGUARDANDO_DADOS
            ? 'O relatório pede um dado: '.($p->relatorio->erro ?: 'sem detalhe').' O comprador não tem tela para responder; entre como a conta e complete.'
            : ($p->pago_em?->lt(now()->subHours(self::HORAS_PARADO)) ? 'O relatório está em produção há mais de '.self::HORAS_PARADO.' horas.' : null);
        if ($parado !== null && FichaPedido::whereKey($p->id)->whereNull('alertado_em')->update(['alertado_em' => now()]) === 1) {
            $this->avisar($p->id, $parado);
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

    /** @return array{nosso: float, emolumento: float, total: float} */
    private function modo(string $produto): string
    {
        return self::PRODUTOS[$produto] ?? throw new RuntimeException('Este produto ainda não está à venda.');
    }

    private function orcar(User $owner, array $dados, string $modo): array
    {
        if ($modo === 'bens') {
            $bens = $this->paraRelatorioBens($this->dadosBens($dados));
            $preco = $this->relatoriosR1->precificar($owner, $bens['tipo_pessoa'], $bens['ufs'], null, 'bens');
            $emolumento = round((float) ($preco['emolumentos'] ?? 0), 2);

            return ['nosso' => round((float) $preco['total'] - $emolumento, 2), 'emolumento' => $emolumento, 'total' => (float) $preco['total']];
        }

        $preco = $this->relatorios->orcar($owner, $this->dadosR2($dados, $modo))['preco'];

        return ['nosso' => (float) $preco['nosso'], 'emolumento' => (float) $preco['emolumento'], 'total' => (float) $preco['total']];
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

    /** @return array<string, mixed> o formato do `RelatorioPedidoService::abrir` */
    private function paraRelatorioBens(array $dados): array
    {
        $documento = (string) data_get($dados, 'pessoa.documento');
        if (! Documento::valido($documento)) {
            throw new RuntimeException('Confira o CPF ou CNPJ da pessoa pesquisada.');
        }

        return ['tipo' => 'bens', 'documento' => $documento, 'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
            'nome' => (string) data_get($dados, 'pessoa.nome'), 'ufs' => (array) $dados['ufs'], 'finalidade' => (string) data_get($dados, 'pessoa.finalidade')];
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
