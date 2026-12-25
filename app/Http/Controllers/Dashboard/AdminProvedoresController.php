<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ProvedorCusto;
use App\Services\Provedores\MargemFonteService;
use App\Services\Provedores\SaldoProvedorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Console admin — o caixa da OficialData nos provedores externos (`/app/admin/provedores`).
 *
 * Responde três perguntas de dono que, até 2026-08-22, não tinham resposta possível no sistema:
 * quanto ainda temos em cada fornecedor, para onde o dinheiro está indo, e quais fontes dão lucro.
 *
 * 🔴 Não confundir com `/app/admin/fila-credito`: lá é o que ficou represado esperando depósito;
 * aqui é o caixa e o consumo. As duas telas leem o mesmo saldo e conversam entre si.
 *
 * Gate: EnsureAdmin na rota.
 */
class AdminProvedoresController extends Controller
{
    public function __construct(
        private SaldoProvedorService $saldos,
        private MargemFonteService $margens,
        private \App\Services\Provedores\MensalidadeProvedorService $mensalidades,
        private \App\Services\Provedores\PosPagoProvedorService $posPago,
    ) {}

    public function index(Request $request)
    {
        $dados = $this->dados($request, lerOrigem: true);

        // Fragmento para o SPA; página inteira para quem abre o endereço direto (favorito, link
        // de e-mail do fechamento do pós-pago). Antes devolvia sempre o fragmento: aberta direto,
        // a tela saía sem layout nem CSS.
        if ($request->ajax() || $request->wantsJson()) {
            return response(view('autenticado.admin.provedores.index', $dados)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => 'autenticado.admin.provedores.index'], $dados));
    }

    public function dados(Request $request, bool $lerOrigem = false): array
    {
        [$de, $ate] = $this->periodo($request);
        $caixa = $this->caixa($lerOrigem);
        foreach ($caixa['provedores'] as $i => $provedor) {
            $caixa['provedores'][$i]['gasto_periodo'] = $this->gastoNoPeriodo($provedor['provedor'], $de, $ate);
        }

        return $caixa + [
            // Por onde a CEAT de cada TRT sai agora: caminho próprio ou revenda paga.
            'caminhosCeat' => \App\Support\Consultas\CaminhosCeat::tabela(),
            'margens' => $this->margens->porFonte($de, $ate),
            'gastoPorDia' => $this->gastoPorDia($de, $ate),
            'maioresGastos' => $this->maioresGastos($de, $ate),
            'gastosPorProvedor' => $this->gastosPorProvedor($de, $ate),
            'ultimosCustos' => $this->ultimosCustos($de, $ate),
            'de' => $de,
            'ate' => $ate,
            'dias' => max(1, min(365, $request->integer('dias', 30))),
        ];
    }

    public function caixa(bool $lerOrigem = false): array
    {
        $provedores = [];
        foreach ($this->saldos->provedoresComCaixa() as $chave) {
            // Sem `lerOrigem`: abrir a tela não dispara corrida de browser no portal do ONR. O
            // número fresco vem do botão "Ler saldo agora".
            $situacao = $this->saldos->situacao($chave);
            $situacao['rotulo'] = (string) config("provedores.rotulos.{$chave}", $chave);
            $situacao['precisa_conferir'] = $this->precisaConferir($situacao);
            $provedores[] = $situacao;
        }

        return [
            'provedores' => $provedores,
            // Outro eixo de caixa: provedor cobrado por mês não tem saldo a derivar — tem data de
            // corte. Ver `MensalidadeProvedorService`.
            'mensalidades' => $this->mensalidades->situacoes(lerOrigem: $lerOrigem),
            // Terceiro eixo: pós-pago (Sollos). Lê o faturamento da origem com cache de 15 min — é um
            // GET grátis e rápido, e sem ele a tela mostraria só o nosso registro.
            'posPago' => $this->posPago->situacoes(lerOrigem: $lerOrigem),
            'provedoresOpcoes' => $this->provedoresDisponiveis(),
        ];
    }

    private function voltar(Request $request): RedirectResponse
    {
        return redirect()->route($request->boolean('_dinheiro') ? 'app.admin.dinheiro' : 'app.admin.provedores');
    }

    /** Registra um marco: recarreguei, ou fui conferir quanto tem. */
    public function registrarSaldo(Request $request)
    {
        $dados = $request->validate([
            'provedor' => ['required', 'string', 'max:40'],
            'saldo_reais' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'tipo' => ['required', 'in:recarga,conferencia,ajuste'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        $marco = $this->saldos->registrarMarco(
            $dados['provedor'],
            (float) $dados['saldo_reais'],
            $dados['tipo'],
            (int) Auth::id(),
            $dados['observacao'] ?? null,
        );

        // A divergência é o recado que importa: se o conferido não bate com o estimado, existe
        // gasto que não passou pelo ledger — e é melhor saber agora do que no dia em que o saldo
        // acabar antes da conta.
        $aviso = $marco->divergencia_reais !== null && abs((float) $marco->divergencia_reais) >= 0.01
            ? sprintf(
                'Saldo registrado. ⚠️ Divergência de R$ %s contra o estimado, houve gasto fora do ledger ou preço diferente do declarado.',
                number_format((float) $marco->divergencia_reais, 2, ',', '.'),
            )
            : 'Saldo registrado.';

        return $this->voltar($request)->with('status', $aviso);
    }

    /**
     * Registra o pagamento da assinatura do mês — e é o que devolve as fontes à venda.
     *
     * 🔴 O provedor vem de uma lista FECHADA (`config('provedores.mensalidades')`), não do POST:
     * aceitar qualquer string criaria uma linha de mensalidade para um provedor que não é cobrado
     * assim, e ela ficaria pendurada no banco dizendo que algo vence.
     */
    public function registrarMensalidade(Request $request)
    {
        $dados = $request->validate([
            'provedor' => ['required', 'string', 'in:'.implode(',', $this->mensalidades->provedores())],
            'valor_reais' => ['required', 'numeric', 'min:0', 'max:100000'],
            'pago_em' => ['required', 'date', 'before_or_equal:today'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        $linha = $this->mensalidades->registrarPagamento(
            $dados['provedor'],
            (float) $dados['valor_reais'],
            \Illuminate\Support\Carbon::parse($dados['pago_em']),
            (int) Auth::id(),
            $dados['observacao'] ?? null,
        );

        return $this->voltar($request)->with('status', sprintf(
            'Mensalidade registrada. As fontes deste provedor voltaram à venda e o próximo vencimento é %s.',
            $linha->valido_ate?->format('d/m/Y') ?? '-',
        ));
    }

    /** Registra o pagamento de uma competência de provedor pós-pago (Sollos). */
    public function registrarAcertoPosPago(Request $request)
    {
        $dados = $request->validate([
            'provedor' => ['required', 'string', 'in:'.implode(',', $this->posPago->provedores())],
            'competencia' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
            'valor_reais' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'pago_em' => ['required', 'date', 'before_or_equal:today'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        $this->posPago->registrarAcerto(
            $dados['provedor'],
            $dados['competencia'],
            (float) $dados['valor_reais'],
            \Illuminate\Support\Carbon::parse($dados['pago_em']),
            (int) Auth::id(),
            $dados['observacao'] ?? null,
        );

        return $this->voltar($request)->with('status', sprintf(
            'Pagamento de %s registrado: R$ %s.',
            $dados['competencia'],
            number_format((float) $dados['valor_reais'], 2, ',', '.'),
        ));
    }

    /** Lê o saldo real no portal. Só aqui, e só por clique: é uma corrida de browser. */
    public function lerSaldo(Request $request)
    {
        $provedor = (string) $request->input('provedor');

        $situacao = $this->saldos->situacao($provedor, lerOrigem: true);

        $msg = $situacao['saldo'] === null
            ? 'Não foi possível ler o saldo no portal agora. O número da tela continua sendo a estimativa.'
            : 'Saldo lido no portal: R$ '.number_format($situacao['saldo'], 2, ',', '.');

        return $this->voltar($request)->with('status', $msg);
    }

    /** @return array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon} */
    private function periodo(Request $request): array
    {
        $dias = max(1, min(365, (int) $request->integer('dias', 30)));

        return [
            now('America/Sao_Paulo')->subDays($dias)->startOfDay()->utc(),
            now('America/Sao_Paulo')->endOfDay()->utc(),
        ];
    }

    public function totalDespesas(\DateTimeInterface $de, \DateTimeInterface $ate): float
    {
        return (float) $this->despesas()->where('created_at', '>=', $de)
            ->where('created_at', '<', $ate)->sum('custo_reais');
    }

    private function gastoNoPeriodo(string $provedor, \DateTimeInterface $de, \DateTimeInterface $ate): float
    {
        return (float) DB::table('provedor_custos')
            ->where('provedor', $provedor)
            ->whereBetween('created_at', [$de, $ate])
            ->sum('custo_reais');
    }

    /**
     * Estimativa velha demais para se confiar? Vale só para saldo DERIVADO — o lido no portal não
     * envelhece, e cobrar conferência dele seria pedir trabalho por nada.
     */
    private function precisaConferir(array $situacao): bool
    {
        if ($situacao['origem'] !== SaldoProvedorService::ORIGEM_DERIVADO) {
            return false;
        }

        $limite = (int) config('provedores.conferencia_valida_dias', 7);

        return $situacao['conferido_ha_dias'] === null || $situacao['conferido_ha_dias'] >= $limite;
    }

    /** @return list<array{dia: string, total: float}> */
    private function gastoPorDia(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        return $this->despesas()
            ->selectRaw('DATE(created_at) AS dia, SUM(custo_reais) AS total')
            ->whereBetween('created_at', [$de, $ate])
            ->groupBy('dia')
            ->orderBy('dia')
            ->get()
            ->map(fn ($r) => ['dia' => (string) $r->dia, 'total' => (float) $r->total])
            ->all();
    }

    /**
     * As chamadas mais caras do período, por slug.
     *
     * Por SLUG e não por fonte: é o slug que revela a chamada cara escondida dentro de uma fonte
     * que parece barata — e é o nome que se leva para a conversa com o fornecedor.
     *
     * @return list<array{slug: string, provedor: string, chamadas: int, total: float, media: float}>
     */
    private function maioresGastos(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        return $this->despesas()
            ->selectRaw('slug, provedor, COUNT(*) AS chamadas, SUM(custo_reais) AS total, AVG(custo_reais) AS media')
            ->whereBetween('created_at', [$de, $ate])
            ->groupBy('slug', 'provedor')
            ->orderByDesc('total')
            ->limit(15)
            ->get()
            ->map(fn ($r) => [
                'slug' => (string) $r->slug,
                'provedor' => (string) $r->provedor,
                'chamadas' => (int) $r->chamadas,
                'total' => (float) $r->total,
                'media' => (float) $r->media,
            ])
            ->all();
    }

    /** Registra um custo manual/avulso no ledger de provedores. */
    public function registrarCusto(Request $request)
    {
        $dados = $request->validate([
            'provedor' => ['required', \Illuminate\Validation\Rule::in(array_keys($this->provedoresDisponiveis()))],
            'custo_reais' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999.99'],
            'descricao' => ['required', 'string', 'max:112'],
            'data' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('America/Sao_Paulo')->toDateString()],
        ]);

        $data = \Illuminate\Support\Carbon::parse($dados['data'], 'America/Sao_Paulo')
            ->setTimeFrom(now('America/Sao_Paulo'))->utc();

        DB::transaction(function () use ($request, $dados, $data) {
            $custo = ProvedorCusto::create([
                'provedor' => $dados['provedor'],
                'slug' => 'manual: '.$dados['descricao'],
                'custo_reais' => $dados['custo_reais'],
                'billable' => true,
                'origem' => ProvedorCusto::ORIGEM_MANUAL,
                'created_at' => $data,
            ]);

            // Despesa da operação: account_id identifica cliente atendido, não o operador.
            app(\App\Services\Admin\AdminAcaoService::class)->registrar(
                $request->user(), null, 'provedor_custo_manual', $dados['descricao'],
                ['provedor_custo_id' => $custo->id, 'provedor' => $dados['provedor'],
                    'custo_reais' => $dados['custo_reais'], 'data' => $dados['data']],
            );
        });

        if ($dados['provedor'] === SaldoProvedorService::RIDIGITAL) {
            app(\App\Services\Rpa\SaldoOnr::class)->esquecer();
        }

        $rotulo = config("provedores.rotulos.{$dados['provedor']}", $dados['provedor']);

        return $this->voltar($request)->with('status', sprintf(
            'Custo manual de R$ %s registrado para %s.',
            number_format((float) $dados['custo_reais'], 2, ',', '.'),
            $rotulo,
        ));
    }

    /** @return list<array{provedor: string, rotulo: string, chamadas: int, total: float, pct: float, ultimo_gasto_em: ?\Illuminate\Support\Carbon}> */
    private function gastosPorProvedor(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $rotulos = (array) config('provedores.rotulos', []);

        $gastos = $this->despesas()
            ->selectRaw('provedor, COUNT(*) AS chamadas, SUM(custo_reais) AS total, MAX(created_at) AS ultimo_gasto_em')
            ->whereBetween('created_at', [$de, $ate])
            ->groupBy('provedor')
            ->orderByDesc('total')
            ->get();

        $totalGeral = (float) $gastos->sum('total');

        return $gastos->map(function ($r) use ($rotulos, $totalGeral) {
            $total = (float) $r->total;
            $pct = $totalGeral > 0 ? round(($total / $totalGeral) * 100, 1) : 0.0;

            return [
                'provedor' => (string) $r->provedor,
                'rotulo' => (string) ($rotulos[$r->provedor] ?? $r->provedor),
                'chamadas' => (int) $r->chamadas,
                'total' => $total,
                'pct' => $pct,
                'ultimo_gasto_em' => $r->ultimo_gasto_em ? \Illuminate\Support\Carbon::parse($r->ultimo_gasto_em) : null,
            ];
        })->all();
    }

    /** @return list<array{id: int, provedor: string, rotulo: string, slug: string, custo_reais: float, origem: string, created_at: \Illuminate\Support\Carbon}> */
    private function ultimosCustos(\DateTimeInterface $de, \DateTimeInterface $ate): array
    {
        $rotulos = (array) config('provedores.rotulos', []);

        return $this->despesas()
            ->select('id', 'provedor', 'slug', 'custo_reais', 'origem', 'created_at')
            ->whereBetween('created_at', [$de, $ate])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'provedor' => (string) $r->provedor,
                'rotulo' => (string) ($rotulos[$r->provedor] ?? $r->provedor),
                'slug' => (string) $r->slug,
                'custo_reais' => (float) $r->custo_reais,
                'origem' => (string) ($r->origem ?? 'consulta'),
                'created_at' => \Illuminate\Support\Carbon::parse($r->created_at),
            ])
            ->all();
    }

    /** Despesas em reais: consumo + mensalidades, sem somar recargas/acertos novamente. */
    private function despesas(): \Illuminate\Database\Query\Builder
    {
        $custos = DB::table('provedor_custos')
            ->select('id', 'provedor', 'slug', 'custo_reais', 'origem', 'created_at');
        $emReais = array_keys(array_filter(
            (array) config('provedores.mensalidades', []),
            fn (array $config) => empty($config['moeda']) || $config['moeda'] === 'R$',
        ));
        $mensalidades = DB::table('provedor_saldos')
            ->selectRaw("id, provedor, 'Pagamento de mensalidade' AS slug, saldo_reais AS custo_reais, 'mensalidade' AS origem, referencia_em AS created_at")
            ->where('tipo', \App\Models\ProvedorSaldo::TIPO_MENSALIDADE)
            ->whereIn('provedor', $emReais);

        // Vencimentos contratados entram no dia local, mesmo após indisponibilidade do scheduler.
        $recorrentes = DB::query()->fromRaw(<<<'SQL'
            (values ('hostinger', 'VPS', 196.99, date '2026-12-12', interval '1 month'),
                    ('dominio', 'Renovação de domínio', 64.99, date '2027-07-15', interval '1 year'))
                as contrato(provedor, slug, valor, inicio, intervalo)
            cross join lateral generate_series(inicio::timestamp, ?::timestamp, intervalo) as datas(dia)
            SQL, [now('America/Sao_Paulo')->toDateString()])
            ->selectRaw("0 as id, provedor, slug, valor as custo_reais, 'vencimento' as origem,
                dia at time zone 'America/Sao_Paulo' at time zone 'UTC' as created_at");

        // A origem fecha em UTC. O saldo da fatura cobre só o consumo ainda sem linha local.
        $externas = DB::table('sollos_faturamento_diario as f')
            ->selectRaw("0 as id, 'sollos' as provedor, 'Diferença da fatura diária Sollos' as slug,
                f.total_reais - coalesce(sum(c.custo_reais), 0) as custo_reais,
                'faturamento_externo' as origem, f.dia_utc + time '23:59:59' as created_at")
            ->leftJoin('provedor_custos as c', function ($join) {
                $join->where('c.provedor', 'sollos')
                    ->whereRaw("c.created_at >= f.dia_utc and c.created_at < f.dia_utc + interval '1 day'");
            })
            ->groupBy('f.dia_utc', 'f.total_reais')
            ->havingRaw('f.total_reais > coalesce(sum(c.custo_reais), 0)');

        return DB::query()->fromSub($custos->unionAll($mensalidades)->unionAll($recorrentes)->unionAll($externas), 'despesas');
    }

    /** @return array<string, string> */
    private function provedoresDisponiveis(): array
    {
        return (array) config('provedores.custos_manuais', []);
    }
}
