<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\PesquisaQualificada;
use App\Support\AccountContext;
use App\Support\Onr\CertidoesRiTipo;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tela das certidões por tipo do RI Digital (F2a): cotação ao vivo no cartório (R$ 0), confirmação com débito
 * único e a lista dos pedidos. Responde 404 com o portão fechado. Contrato: docs/provedores/onr/produtos-novos.md.
 */
class CertidoesImovelController extends Controller
{
    use RespondeAjax;

    public function __construct(private T $pedidos) {}

    public function index(Request $request)
    {
        $this->portao($request);
        $catalogo = [];
        foreach (CertidoesRiTipo::PRODUTOS as $chave => $produto) {
            if (! CertidoesRiTipo::aberta($chave)) {
                continue;
            }
            $pedidos = [];
            foreach (CertidoesRiTipo::pedidosDe($chave) as $pp => $rotulo) {
                $pedidos[(string) $pp] = ['rotulo' => $rotulo, 'campos' => CertidoesRiTipo::campos($chave, (string) $pp)];
            }
            $catalogo[$chave] = ['nome' => $produto['nome'], 'pedidos' => $pedidos];
        }
        $data = [
            'pedidos' => CertidaoPedido::where('user_id', $request->user()->accountOwner()->id)->whereIn('tipo', T::tipos())
                ->latest('id')->paginate(20),
            'ufs' => collect(array_keys(CoberturaOnr::cartoriosDados()['ufs']))->sort()->values()->all(),
            'catalogo' => $catalogo,
            'podeAgir' => $this->podeAgir(),
        ];
        $view = 'autenticado.consulta.certidoes-imovel';

        return $this->isAjaxRequest($request) ? view($view, $data)
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function cartorios(Request $request, string $uf): JsonResponse
    {
        $this->portao($request);
        $uf = Uf::normalizar($uf);
        abort_unless(Uf::valida($uf), 422, 'UF inválida.');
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

    /** Um documento do cliente (PDF ou JPG); devolve só o token que a cotação usa. */
    public function anexo(Request $request): JsonResponse
    {
        $this->portao($request);
        abort_unless($this->podeAgir(), 403, 'Seu acesso não permite pedir certidões nesta conta.');
        $request->validate(['arquivo' => ['required', 'file', 'max:'.(\App\Support\Onr\AnexosOnr::LIMITE_ARQUIVO_MB * 1024)]]);

        return response()->json(\App\Support\Onr\AnexosOnr::guardar($request->user(), $request->file('arquivo')));
    }

    public function cotar(Request $request): JsonResponse
    {
        $this->portao($request);
        abort_unless($this->podeAgir(), 403, 'Seu acesso não permite pedir certidões nesta conta.');
        $dados = $request->validate([
            'produto' => ['required', 'string', 'max:60'],
            'uf' => ['required', 'string', 'size:2'],
            'municipio' => ['required', 'string', 'max:120'],
            'cartorio' => ['required', 'integer', 'min:1', 'max:99'],
            'pedido_por' => ['required', 'string', 'max:3'],
            'campos' => ['required', 'array', 'max:8'],
            // Cada campo é validado pelo catálogo do par (quesitos vão a 1500 caracteres); anexos são tokens.
            // 🔴 `campos.*` fica: com regra só para `campos.anexos`, o `validate()` devolveria SÓ os anexos.
            'campos.*' => ['nullable'],
            'campos.anexos' => ['sometimes', 'array', 'max:10'],
            'campos.anexos.*' => ['string', 'uuid'],
            'finalidade' => ['nullable', 'string', 'in:1,2,3,4,5'],
        ]);
        $p = $this->pedidos->pedirCotacao($request->user(), $dados);

        return response()->json(['pedido_id' => $p->id, 'estado_url' => route('app.consulta.certidoes-imovel.estado', $p)]);
    }

    public function estado(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        $ctx = (array) $pedido->alvo_contexto;
        $cotada = $pedido->estado === T::COTADA;

        return response()->json(array_filter([
            'estado' => $pedido->estado,
            'rotulo' => T::rotulo($pedido),
            'nome' => T::nome($pedido),
            'erro' => $pedido->estado === CertidaoPedido::FALHOU ? $pedido->erro : null,
            'versao' => $cotada ? ($pedido->correlacao['versao'] ?? null) : null,
            'vencida' => $cotada ? $this->pedidos->vencida($pedido) : null,
            'prazo' => isset($ctx['cotacao']) ? T::prazoTexto((string) ($ctx['cotacao']['prazo'] ?? '')) : null,
            'preco' => isset($ctx['preco']) ? array_intersect_key($ctx['preco'], array_flip(['emolumento', 'taxa_servico', 'total'])) : null,
            'confirmar_url' => $cotada ? route('app.consulta.certidoes-imovel.confirmar', $pedido) : null,
            'cancelar_url' => $cotada ? route('app.consulta.certidoes-imovel.cancelar', $pedido) : null,
        ], fn ($v) => $v !== null));
    }

    public function confirmar(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        abort_unless($this->podeAgir(), 403);
        $dados = $request->validate(['versao' => ['required', 'uuid'], 'aceite' => ['accepted']]);
        $this->pedidos->confirmar($pedido, $request->user(), $dados['versao']);
        $request->session()->flash('status', 'Pedido confirmado e saldo debitado uma única vez. Enviando ao cartório agora.');

        return response()->json(['redirect_url' => route('app.consulta.certidoes-imovel')]);
    }

    public function cancelar(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        abort_unless($this->podeAgir(), 403);
        $this->pedidos->cancelar($pedido);

        return response()->json(['redirect_url' => route('app.consulta.certidoes-imovel')]);
    }

    /** "Matrícula 19097" · "Transcrição 1000" · "FULANO DE TAL": o que identifica o pedido na lista. */
    public static function resumo(CertidaoPedido $p): string
    {
        $campos = (array) (((array) $p->alvo_contexto)['campos'] ?? []);
        $partes = [];
        foreach (['matricula' => 'Matrícula', 'transcricao' => 'Transcrição', 'registro' => 'Registro', 'protocolo' => 'Protocolo',
            'ato' => 'Ato', 'condominio' => '', 'nome' => '', 'conjuge1_nome' => ''] as $campo => $rotulo) {
            if (isset($campos[$campo])) {
                $partes[] = trim($rotulo.' '.$campos[$campo]);
            }
        }

        return implode(' · ', $partes);
    }

    private function portao(Request $request): void
    {
        abort_unless(T::habilitadaPara($request->user()), 404);
    }

    private function proprio(Request $request, CertidaoPedido $pedido): void
    {
        $this->portao($request);
        abort_unless(in_array($pedido->tipo, T::tipos(), true) && $pedido->user_id === $request->user()->accountOwner()->id, 404);
    }

    /** Membro só de leitura, ou sem o módulo de consultas, vê mas não pede nem confirma. */
    private function podeAgir(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }
        $c = app(AccountContext::class);

        return $c->isOwner() || ($c->permits('consultas') && ! $c->isReadOnly());
    }
}
