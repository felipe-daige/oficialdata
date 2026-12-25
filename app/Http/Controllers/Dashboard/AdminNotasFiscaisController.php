<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\MercadoPagoPayment;
use App\Services\Nfse\ConferenciaTomador;
use App\Services\Nfse\EmissaoRecusada;
use App\Services\Nfse\EmissorNfse;
use App\Support\Documento;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;

/**
 * Console admin — notas fiscais de serviço emitidas SOB PEDIDO (docs/produtos/admin/notas-fiscais.md).
 *
 * Pagamentos vêm do banco; notas vêm do Asaas, ligadas ao pagamento por `externalReference`. Nada
 * aqui emite sozinho: cada nota é um clique de admin, com o tomador conferido na tela.
 *
 * Gate: EnsureAdmin na rota.
 */
class AdminNotasFiscaisController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondeAdmin;

    public const SITUACOES = [
        'SCHEDULED' => ['Agendada', '#b45309'],
        'SYNCHRONIZED' => ['Enviada à prefeitura', '#1d4ed8'],
        'AUTHORIZED' => ['Emitida', '#047857'],
        'PROCESSING_CANCELLATION' => ['Cancelando', '#b45309'],
        'CANCELED' => ['Cancelada', '#6b7280'],
        'CANCELLATION_DENIED' => ['Cancelamento negado', '#b91c1c'],
        'ERROR' => ['Erro', '#b91c1c'],
    ];

    public function __construct(private EmissorNfse $emissor) {}

    public function index(Request $request)
    {
        return $this->adminView('autenticado.admin.notas-fiscais.index', $this->dados($request));
    }

    public function dados(Request $request): array
    {
        $q = trim((string) $request->query('q', ''));

        // Asaas fora não pode esconder os pagamentos: a lista do banco segue, sem a coluna de nota.
        $notas = [];
        $notasIndisponiveis = false;
        try {
            $notas = $this->emissor->listarNotas();
        } catch (RequestException|ConnectionException) {
            $notasIndisponiveis = true;
        }

        return [
            'q' => $q,
            'pagamentos' => $this->pagamentos($q),
            'notas' => $notas,
            'porPagamento' => $this->emissor->indexarPorPagamento($notas),
            'notasIndisponiveis' => $notasIndisponiveis,
            'situacoes' => self::SITUACOES,
        ];
    }

    public function pagamentos(string $q = '', int $limite = 100): \Illuminate\Database\Eloquent\Collection
    {
        $digitos = Documento::normalizar($q);

        return MercadoPagoPayment::with('user')
            ->where('gateway', MercadoPagoPayment::GATEWAY_ASAAS)
            ->where('status', MercadoPagoPayment::STATUS_APPROVED)
            ->when($q !== '', fn ($query) => $query->whereHas('user', function ($u) use ($q, $digitos) {
                $u->where('name', 'ilike', "%{$q}%")
                    ->orWhere('email', 'ilike', "%{$q}%")
                    ->when(strlen($digitos) >= 5, fn ($d) => $d->orWhere('cnpj', 'like', "%{$digitos}%")->orWhere('cpf', 'like', "%{$digitos}%"));
            }))
            ->orderByDesc('id')
            ->limit($limite)
            ->get();
    }

    public function emitir(int $pagamento)
    {
        return $this->adminView('autenticado.admin.notas-fiscais.emitir', $this->dadosEmissao($pagamento));
    }

    public function dadosEmissao(int $pagamento): array
    {
        $p = $this->pagamentoEmissivel($pagamento);

        $tomador = ['customer_id' => null, 'nome' => null, 'documento' => null, 'email' => null];
        $notaAtiva = null;
        $aviso = null;
        try {
            $tomador = $this->emissor->tomadorDoPagamento($p);
            $notaAtiva = $this->emissor->notaAtiva($p);
        } catch (RequestException|ConnectionException $e) {
            $aviso = EmissaoRecusada::doAsaas($e)->getMessage();
        }

        return [
            'pagamento' => $p,
            'tomador' => $tomador,
            'notaAtiva' => $notaAtiva,
            'aviso' => $aviso,
            'observacaoPadrao' => sprintf(
                'Referente ao pagamento de R$ %s em %s, cobrança Asaas %s.',
                number_format((float) $p->valor, 2, ',', '.'),
                ($p->credited_at ?? $p->created_at)->timezone('America/Sao_Paulo')->format('d/m/Y'),
                $p->mp_payment_id,
            ),
        ];
    }

    public function conferir(Request $request, ConferenciaTomador $conferencia)
    {
        $dados = $request->validate(['documento' => ['required', 'string', 'max:20']]);

        return response()->json($conferencia->conferir($dados['documento']));
    }

    public function confirmar(Request $request, int $pagamento)
    {
        $p = $this->pagamentoEmissivel($pagamento);

        $dados = $request->validate([
            'documento' => ['required', 'string', 'max:20', function ($campo, $valor, $falha) {
                if (! Documento::valido($valor)) {
                    $falha('CPF ou CNPJ inválido.');
                }
            }],
            'nome' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'endereco' => ['nullable', 'array'],
            'endereco.*' => ['nullable', 'string', 'max:150'],
            'valor' => ['required', 'numeric', 'min:0.01', 'max:'.(float) $p->valor],
            'descricao' => ['required', 'string', 'max:2000'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ], [
            'valor.max' => 'O valor da nota não pode passar do valor pago (R$ '.number_format((float) $p->valor, 2, ',', '.').').',
        ]);

        try {
            $nota = $this->emissor->emitir($p, $dados, $request->user());
        } catch (EmissaoRecusada $e) {
            return back()->withInput()->with('erro', $e->getMessage());
        }

        $situacao = self::SITUACOES[$nota['status'] ?? ''][0] ?? ($nota['status'] ?? 'sem situação');

        return redirect()->route($request->input('_gaveta') === 'emitir-nota' ? 'app.admin.dinheiro' : 'app.admin.notas-fiscais.index')->with('sucesso', trim(
            'Nota emitida para o pagamento #'.$p->id.'. Situação: '.mb_strtolower($situacao).'. '
            .'A prefeitura costuma autorizar em até 2 minutos; recarregue para ver o número e o PDF. '
            .($nota['aviso'] ?? '')
        ));
    }

    public function cancelar(Request $request, string $nota)
    {
        $dados = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:200'],
        ], [
            'motivo.required' => 'Diga por que está cancelando: fica no log.',
            'motivo.min' => 'Motivo curto demais para servir de rastro.',
        ]);

        try {
            $this->emissor->cancelar($nota, $dados['motivo'], $request->user());
        } catch (EmissaoRecusada $e) {
            return back()->with('erro', $e->getMessage());
        }

        return back()->with('sucesso', 'Cancelamento pedido à prefeitura. Recarregue em alguns minutos para ver a situação.');
    }

    private function pagamentoEmissivel(int $id): MercadoPagoPayment
    {
        $p = MercadoPagoPayment::with('user')->find($id);
        abort_unless(
            $p !== null
            && $p->gateway === MercadoPagoPayment::GATEWAY_ASAAS
            && $p->status === MercadoPagoPayment::STATUS_APPROVED,
            404
        );

        return $p;
    }
}
