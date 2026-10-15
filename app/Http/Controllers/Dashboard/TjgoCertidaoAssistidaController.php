<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Models\Cliente;
use App\Models\Participante;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Tjgo\CertidoesAssistidas;
use App\Services\Consultas\Tjgo\OrcamentoCertidao;
use App\Support\Documento;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TjgoCertidaoAssistidaController extends Controller
{
    use RespondeAjax;

    public function __construct(private OrcamentoCertidao $orcamentos) {}

    public function index(Request $request)
    {
        $dono = $request->user()->accountOwner();
        $data = [
            'modalidades' => CertidoesAssistidas::MODALIDADES,
            'fonteEscolhida' => $request->query('fonte'),
            'alvos' => collect(['cliente' => Cliente::class, 'participante' => Participante::class])
                ->flatMap(fn ($classe, $tipo) => $classe::where('user_id', $dono->id)
                    ->orderBy('razao_social')->get(['id', 'documento', 'razao_social'])
                    ->map(fn ($a) => ['id' => $tipo.':'.$a->id, 'nome' => $a->razao_social,
                        'documento' => $a->documento, 'pessoa' => strlen(Documento::normalizar((string) $a->documento)) === 11 ? 'PF' : 'PJ'])),
            'pedidos' => CertidaoPedido::where('user_id', $dono->id)
                ->whereIn('tipo', array_keys(CertidoesAssistidas::MODALIDADES))->latest('id')->paginate(30),
        ];
        $view = 'autenticado.consulta.tjgo-assistidas';

        return $this->isAjaxRequest($request) ? view($view, $data)
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function solicitar(Request $request)
    {
        $dados = $request->validate([
            'fonte' => ['required', Rule::in(array_keys(CertidoesAssistidas::MODALIDADES))],
            'alvo' => ['required', 'regex:/^(cliente|participante):[0-9]+$/'],
            'comarca' => ['required', 'string', 'max:160'],
            'finalidade' => ['required', 'string', 'max:1000'],
            'area' => ['nullable', Rule::in(['Cível', 'Criminal'])],
            'nome_mae' => ['nullable', 'string', 'max:200'],
            'nascimento' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'processo' => ['nullable', 'string', 'max:120'],
            'oab_periodo' => ['nullable', 'string', 'max:500'],
        ]);
        $this->disponivel($dados['fonte']);
        $dono = $request->user()->accountOwner();
        [$tipo, $id] = explode(':', $dados['alvo']);
        $classe = $tipo === 'cliente' ? Cliente::class : Participante::class;
        $alvo = $classe::where('user_id', $dono->id)->findOrFail($id);
        $documento = Documento::normalizar((string) $alvo->documento);
        $m = CertidoesAssistidas::de($dados['fonte']);
        $request->validate([
            'alvo' => [function ($a, $v, $fail) use ($m, $documento, $alvo) {
                $pessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
                if (! Documento::valido($documento) || ! in_array($pessoa, $m['pessoas'], true) || blank($alvo->razao_social)) {
                    $fail('Escolha um cadastro com nome e documento válidos para esta modalidade.');
                }
            }],
            'area' => [Rule::requiredIf($m['escolhe_area'] ?? false)],
            'nome_mae' => [Rule::requiredIf($m['pessoas'] === ['PF'])],
            'nascimento' => [Rule::requiredIf($m['pessoas'] === ['PF'])],
            'processo' => [Rule::requiredIf($m['processo'] ?? false)],
            'oab_periodo' => [Rule::requiredIf($m['pratica'] ?? false)],
        ]);
        $ctx = array_filter(array_intersect_key($dados, array_flip([
            'comarca', 'finalidade', 'area', 'nome_mae', 'nascimento', 'processo', 'oab_periodo',
        ])), fn ($v) => $v !== null && $v !== '');
        $ctx['nome'] = $alvo->razao_social;
        $ctx['area'] = $m['area'] ?? ($ctx['area'] ?? 'Conforme modalidade');
        $this->orcamentos->solicitar($dono, $dados['fonte'], $tipo, (int) $id, $documento, $ctx);

        return to_route('app.consulta.tjgo-assistidas')->with('status', 'Solicitação recebida. Nenhum valor cobrado; aguarde o orçamento da equipe.');
    }

    public function aprovar(Request $request, CertidaoPedido $pedido)
    {
        $this->proprio($request, $pedido);
        $this->disponivel($pedido->tipo);
        $dados = $request->validate(['versao' => ['required', 'uuid'], 'aceite' => ['accepted']]);
        $this->orcamentos->aprovar($pedido, $request->user()->accountOwner(), $dados['versao']);

        return to_route('app.consulta.tjgo-assistidas')->with('status', 'Orçamento aprovado e saldo debitado uma única vez. Acompanhe a emissão nesta página.');
    }

    public function cancelar(Request $request, CertidaoPedido $pedido)
    {
        $this->proprio($request, $pedido);
        $this->orcamentos->cancelar($pedido, $request->user()->accountOwner());

        return to_route('app.consulta.tjgo-assistidas')->with('status', 'Solicitação cancelada, sem cobrança.');
    }

    public function cotar(Request $request, CertidaoPedido $pedido)
    {
        abort_unless(array_key_exists($pedido->tipo, CertidoesAssistidas::MODALIDADES), 404);
        $dados = $request->validate([
            'custas' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:100000'],
            'servico' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
            'escopo' => ['required', 'string', 'max:2000'],
            'distribuidor' => ['required', 'string', 'max:250'],
            'referencia_custas' => ['required', 'string', 'max:1000'],
            'prazo_dias' => ['required', 'integer', 'min:1', 'max:90'],
            'validade_dias' => ['required', 'integer', 'min:1', 'max:30'],
        ]);
        $this->orcamentos->cotar($pedido, $request->user(), $dados);

        return back()->with('status', 'Orçamento enviado para aprovação. A emissão aguarda o aceite do cliente.');
    }

    public function comprovante(CertidaoPedido $pedido)
    {
        abort_unless(array_key_exists($pedido->tipo, CertidoesAssistidas::MODALIDADES), 404);
        $path = $pedido->correlacao['pagamento']['comprovante_path'] ?? null;
        abort_unless(is_string($path) && str_starts_with($path, 'atendimento-tjgo/pagamentos/'.$pedido->id.'/')
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->download($path, 'pagamento-tjgo-'.$pedido->id.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    private function proprio(Request $request, CertidaoPedido $pedido): void
    {
        abort_unless($pedido->user_id === $request->user()->accountOwner()->id
            && array_key_exists($pedido->tipo, CertidoesAssistidas::MODALIDADES), 404);
    }

    private function disponivel(string $chave): void
    {
        $fontes = collect(app(CatalogoFontesAvulsas::class)->grupos())->pluck('fontes')->flatten(1)->keyBy('chave');
        abort_unless($fontes[$chave]['orcamento_disponivel'] ?? false, 422, 'Atendimento temporariamente indisponível. Nada foi cobrado.');
    }
}
