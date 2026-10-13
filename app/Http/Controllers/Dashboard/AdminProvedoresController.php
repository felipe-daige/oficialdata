<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Provedores\MargemFonteService;
use App\Services\Provedores\SaldoProvedorService;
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
        [$de, $ate] = $this->periodo($request);

        $provedores = [];
        foreach ($this->saldos->provedoresComCaixa() as $chave) {
            // Sem `lerOrigem`: abrir a tela não dispara corrida de browser no portal do ONR. O
            // número fresco vem do botão "Ler saldo agora".
            $situacao = $this->saldos->situacao($chave);
            $situacao['rotulo'] = (string) config("provedores.rotulos.{$chave}", $chave);
            $situacao['gasto_periodo'] = $this->gastoNoPeriodo($chave, $de, $ate);
            $situacao['precisa_conferir'] = $this->precisaConferir($situacao);
            $provedores[] = $situacao;
        }

        $dados = [
            'provedores' => $provedores,
            // Outro eixo de caixa: provedor cobrado por mês não tem saldo a derivar — tem data de
            // corte. Ver `MensalidadeProvedorService`.
            'mensalidades' => $this->mensalidades->situacoes(),
            // Terceiro eixo: pós-pago (Sollos). Lê o faturamento da origem com cache de 15 min — é um
            // GET grátis e rápido, e sem ele a tela mostraria só o nosso registro.
            'posPago' => $this->posPago->situacoes(lerOrigem: true),
            // Por onde a CEAT de cada TRT sai agora: caminho próprio ou revenda paga.
            'caminhosCeat' => \App\Support\Consultas\CaminhosCeat::tabela(),
            'margens' => $this->margens->porFonte($de, $ate),
            'gastoPorDia' => $this->gastoPorDia($de, $ate),
            'maioresGastos' => $this->maioresGastos($de, $ate),
            'de' => $de,
            'ate' => $ate,
            'dias' => (int) $request->integer('dias', 30),
        ];

        // Fragmento para o SPA; página inteira para quem abre o endereço direto (favorito, link
        // de e-mail do fechamento do pós-pago). Antes devolvia sempre o fragmento: aberta direto,
        // a tela saía sem layout nem CSS.
        if ($request->ajax() || $request->wantsJson()) {
            return response(view('autenticado.admin.provedores.index', $dados)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => 'autenticado.admin.provedores.index'], $dados));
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
                'Saldo registrado. ⚠️ Divergência de R$ %s contra o estimado — houve gasto fora do ledger ou preço diferente do declarado.',
                number_format((float) $marco->divergencia_reais, 2, ',', '.'),
            )
            : 'Saldo registrado.';

        return redirect()->route('app.admin.provedores')->with('status', $aviso);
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

        return redirect()->route('app.admin.provedores')->with('status', sprintf(
            'Mensalidade registrada. As fontes deste provedor voltaram à venda e o próximo vencimento é %s.',
            $linha->valido_ate?->format('d/m/Y') ?? '—',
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

        return redirect()->route('app.admin.provedores')->with('status', sprintf(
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

        return redirect()->route('app.admin.provedores')->with('status', $msg);
    }

    /** @return array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon} */
    private function periodo(Request $request): array
    {
        $dias = max(1, min(365, (int) $request->integer('dias', 30)));

        return [now()->subDays($dias)->startOfDay(), now()->endOfDay()];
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
        return DB::table('provedor_custos')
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
        return DB::table('provedor_custos')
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
}
