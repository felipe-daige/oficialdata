<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\EProtocolo as E;
use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Support\AccountContext;
use App\Support\Onr\AnexosOnr;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Tela do e-Protocolo: dados do título, partes, tabelionato e o PDF; cotação no ONR (R$ 0), confirmação com débito
 * único. 404 com o portão fechado. Contrato: docs/provedores/onr/produtos-novos.md.
 */
class EProtocoloController extends Controller
{
    use RespondeAjax;

    public function __construct(private E $pedidos) {}

    public function index(Request $request)
    {
        $this->portao($request);
        $data = [
            'pedidos' => CertidaoPedido::where('user_id', $request->user()->accountOwner()->id)->where('tipo', E::TIPO)->latest('id')->paginate(20),
            'ufs' => E::UFS,
            'podeAgir' => $this->podeAgir(),
        ];
        $view = 'autenticado.consulta.eprotocolo';

        return $this->isAjaxRequest($request) ? view($view, $data)
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function cartorios(Request $request, string $uf): JsonResponse
    {
        $this->portao($request);
        $uf = Uf::normalizar($uf);
        abort_unless(in_array($uf, E::UFS, true), 422, 'UF sem protocolo eletrônico.');
        $municipios = [];
        foreach (array_keys(CoberturaOnr::cartoriosDaUf($uf)) as $municipio) {
            $cartorios = [];
            foreach (PesquisaQualificada::cartoriosDaCidade($uf, (string) $municipio) as $numero => $rotulo) {
                $cartorios[] = ['numero' => $numero, 'rotulo' => $rotulo];
            }
            if ($cartorios !== []) {
                $municipios[] = ['municipio' => (string) $municipio, 'cartorios' => $cartorios];
            }
        }

        return response()->json(['uf' => $uf, 'municipios' => $municipios]);
    }

    /** O título em PDF; devolve só o token que a cotação usa. */
    public function titulo(Request $request): JsonResponse
    {
        $this->portao($request);
        abort_unless($this->podeAgir(), 403, 'Seu acesso não permite pedir nesta conta.');
        $request->validate(['arquivo' => ['required', 'file', 'max:'.(AnexosOnr::LIMITE_ARQUIVO_MB * 1024)]]);
        if (strtolower($request->file('arquivo')->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['arquivo' => 'Envie o título em PDF.']);
        }

        return response()->json(AnexosOnr::guardar($request->user(), $request->file('arquivo')));
    }

    public function cotar(Request $request): JsonResponse
    {
        $this->portao($request);
        abort_unless($this->podeAgir(), 403, 'Seu acesso não permite pedir nesta conta.');
        $dados = $request->validate([
            'uf' => ['required', 'string', 'size:2'], 'municipio' => ['required', 'string', 'max:120'], 'cartorio' => ['required', 'integer', 'min:1', 'max:99'],
            'servico' => ['required', 'string', 'max:2'], 'tipo_documento' => ['required', 'string', 'max:3'], 'data_titulo' => ['required', 'string', 'max:10'],
            'livro' => ['nullable', 'string', 'max:20'], 'folhas' => ['nullable', 'string', 'max:20'], 'titulo' => ['required', 'uuid'],
            'outorgantes' => ['nullable', 'array', 'max:20'], 'outorgantes.*.documento' => ['required', 'string', 'max:20'], 'outorgantes.*.nome' => ['required', 'string', 'max:150'],
            'outorgados' => ['nullable', 'array', 'max:20'], 'outorgados.*.documento' => ['required', 'string', 'max:20'], 'outorgados.*.nome' => ['required', 'string', 'max:150'],
            'tabeliao' => ['nullable', 'array'], 'tabeliao.*' => ['nullable', 'string', 'max:100'],
        ]);
        $p = $this->pedidos->pedirCotacao($request->user(), $dados);

        return response()->json(['pedido_id' => $p->id, 'estado_url' => route('app.consulta.eprotocolo.estado', $p)]);
    }

    public function estado(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        $ctx = (array) $pedido->alvo_contexto;
        $cotada = $pedido->estado === E::COTADA;

        return response()->json(array_filter([
            'estado' => $pedido->estado,
            'rotulo' => E::rotulo($pedido),
            'erro' => $pedido->estado === CertidaoPedido::FALHOU ? $pedido->erro : null,
            'versao' => $cotada ? ($pedido->correlacao['versao'] ?? null) : null,
            'vencida' => $cotada ? $this->pedidos->vencida($pedido) : null,
            'preco' => isset($ctx['preco']) ? array_intersect_key($ctx['preco'], array_flip(['emolumento', 'taxa_servico', 'total'])) : null,
            'confirmar_url' => $cotada ? route('app.consulta.eprotocolo.confirmar', $pedido) : null,
            'cancelar_url' => $cotada ? route('app.consulta.eprotocolo.cancelar', $pedido) : null,
        ], fn ($v) => $v !== null));
    }

    public function confirmar(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        abort_unless($this->podeAgir(), 403);
        $dados = $request->validate(['versao' => ['required', 'uuid'], 'aceite' => ['accepted']]);
        $this->pedidos->confirmar($pedido, $request->user(), $dados['versao']);
        $request->session()->flash('status', 'Pedido confirmado e saldo debitado uma única vez. Enviando o título ao cartório agora.');

        return response()->json(['redirect_url' => route('app.consulta.eprotocolo')]);
    }

    public function cancelar(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        abort_unless($this->podeAgir(), 403);
        $this->pedidos->cancelar($pedido);

        return response()->json(['redirect_url' => route('app.consulta.eprotocolo')]);
    }

    private function portao(Request $request): void
    {
        abort_unless(E::habilitadaPara($request->user()), 404);
    }

    private function proprio(Request $request, CertidaoPedido $pedido): void
    {
        $this->portao($request);
        abort_unless($pedido->tipo === E::TIPO && $pedido->user_id === $request->user()->accountOwner()->id, 404);
    }

    private function podeAgir(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }
        $c = app(AccountContext::class);

        return $c->isOwner() || ($c->permits('consultas') && ! $c->isReadOnly());
    }
}
