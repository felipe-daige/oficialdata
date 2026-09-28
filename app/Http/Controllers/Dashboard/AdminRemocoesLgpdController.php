<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaPublicaRemocao;
use App\Services\Publico\RemocaoSocioPublico;
use Illuminate\Http\Request;

/**
 * Console admin — pedidos LGPD de quem aparece como sócio na página pública de um CNPJ.
 *
 * O formulário público é anônimo, então aceitar é decisão humana: conferir que o nome pedido é
 * pessoa física daquele CNPJ e que o pedido faz sentido, e responder ao e-mail informado em até 15
 * dias. ⚠️ Responder é fora daqui — e hoje `@oficialdata.com.br` NÃO recebe e-mail (sem MX em
 * 2026-09-28): a resposta tem de sair de uma caixa que funcione.
 * Gate: EnsureAdmin na rota. docs/produtos/consulta-publica/README.md.
 */
class AdminRemocoesLgpdController extends Controller
{
    public function __construct(private readonly RemocaoSocioPublico $remocoes) {}

    public function index()
    {
        return view('autenticado.admin.remocoes-lgpd.index', [
            'pendentes' => ConsultaPublicaRemocao::where('status', ConsultaPublicaRemocao::PENDENTE)
                ->orderBy('created_at')->limit(200)->get(),
            'decididos' => ConsultaPublicaRemocao::with('decisor')
                ->where('status', '<>', ConsultaPublicaRemocao::PENDENTE)
                ->orderByDesc('decidido_em')->limit(50)->get(),
        ]);
    }

    public function aceitar(Request $request, int $id)
    {
        return $this->decidir($request, $id, true);
    }

    public function recusar(Request $request, int $id)
    {
        return $this->decidir($request, $id, false);
    }

    private function decidir(Request $request, int $id, bool $aceitar)
    {
        $pedido = ConsultaPublicaRemocao::find($id);

        if (! $pedido) {
            return back()->with('erro', 'Pedido não encontrado.');
        }

        $dados = $request->validate(['resposta' => ['nullable', 'string', 'max:2000']]);
        $this->remocoes->decidir($pedido, $aceitar, $request->user(), $dados['resposta'] ?? null);

        return back()->with('sucesso', $aceitar
            ? "Aceito: {$pedido->nome_socio} saiu da página do CNPJ {$pedido->cnpj}. Responda a {$pedido->solicitante_email}."
            : "Recusado. Responda a {$pedido->solicitante_email} explicando o motivo.");
    }
}
