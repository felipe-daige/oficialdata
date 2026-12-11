<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaPublicaRemocao;
use App\Services\Publico\RemocaoSocioPublico;
use Illuminate\Http\Request;

/**
 * Console admin: pedidos LGPD de quem aparece como sócio na página pública de um CNPJ.
 *
 * Desde 11/12/2026 o formulário público esconde o nome na hora (política do Felipe: ocultar quem
 * pede, só nas páginas públicas). Aqui o operador vê o que saiu, desfaz se for abuso e oculta em
 * lote o pedido que chega por e-mail para várias empresas.
 * Gate: EnsureAdmin na rota. docs/produtos/consulta-publica/README.md.
 */
class AdminRemocoesLgpdController extends Controller
{
    use \App\Http\Controllers\Concerns\RespondeAdmin;

    public function __construct(private readonly RemocaoSocioPublico $remocoes) {}

    public function index()
    {
        return $this->adminView('autenticado.admin.remocoes-lgpd.index', [
            'pendentes' => ConsultaPublicaRemocao::where('status', ConsultaPublicaRemocao::PENDENTE)
                ->orderBy('created_at')->limit(200)->get(),
            'decididos' => ConsultaPublicaRemocao::with('decisor')
                ->where('status', '<>', ConsultaPublicaRemocao::PENDENTE)
                ->orderByDesc('decidido_em')->orderByDesc('id')->limit(200)->get(),
        ]);
    }

    /** Pedido por e-mail para várias empresas: um nome, vários CNPJs (matriz basta, filiais saem junto). */
    public function ocultarLote(Request $request)
    {
        $dados = $request->validate([
            'nome_socio' => ['required', 'string', 'min:3', 'max:200'],
            'cnpjs' => ['required', 'string', 'max:20000'],
            'solicitante_nome' => ['required', 'string', 'min:3', 'max:200'],
            'solicitante_email' => ['required', 'email', 'max:200'],
            'relacao' => ['required', 'in:titular,representante'],
            'resposta' => ['nullable', 'string', 'max:2000'],
        ]);

        preg_match_all('/\b[0-9A-Za-z]{2}\.?[0-9A-Za-z]{3}\.?[0-9A-Za-z]{3}\/?[0-9A-Za-z]{4}-?[0-9]{2}\b/', $dados['cnpjs'], $achados);
        $cnpjs = array_values(array_unique(array_map(
            fn (string $c) => mb_strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $c)),
            $achados[0],
        )));

        if ($cnpjs === []) {
            return back()->withInput()->with('erro', 'Nenhum CNPJ reconhecido na lista.');
        }

        $r = $this->remocoes->ocultarEmLote(
            $dados['nome_socio'], $cnpjs, $dados['solicitante_nome'], $dados['solicitante_email'],
            $dados['relacao'], $dados['resposta'] ?? null, $request->user(),
        );

        return back()->with('sucesso', "{$dados['nome_socio']}: oculto em {$r['criados']} CNPJ(s) e nas filiais"
            .($r['ja_ocultos'] > 0 ? "; {$r['ja_ocultos']} já estavam ocultos." : '.'));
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
            ? "Oculto: {$pedido->nome_socio} saiu da página do CNPJ {$pedido->cnpj} e das filiais."
            : "{$pedido->nome_socio} volta a aparecer na página do CNPJ {$pedido->cnpj}.");
    }
}
