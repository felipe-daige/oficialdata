<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Novidade;
use Illuminate\Http\Request;

/**
 * Console admin — novidades do produto (o que o foguete da topbar anuncia).
 *
 * Gate: middleware EnsureAdmin na rota. Mesmo padrão SPA-partial dos demais painéis admin
 * (initialView + $data no layout; AJAX renderiza só o partial).
 *
 * Publicar é ação separada de salvar: o texto de anúncio nasce rascunho e só vai ao ar quando
 * alguém decide. Despublicar volta ao rascunho e o item some do painel de todo mundo — é o
 * botão de arrependimento para anúncio errado, e por isso não exclui nada.
 */
class AdminNovidadesController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function index(Request $request)
    {
        $view = 'autenticado.admin.novidades.index';
        $data = $this->dados();

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Lista e tipos, também lidos pela gaveta "Novidades" do Sistema novo. */
    public function dados(): array
    {
        return [
            'novidades' => Novidade::with('criadoPor')
                ->withCount('leitores')
                ->orderByRaw('publicado_em IS NULL DESC')
                ->orderByDesc('publicado_em')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get(),
            'tipos' => Novidade::TIPOS,
        ];
    }

    public function store(Request $request)
    {
        $dados = $this->validar($request);
        $dados['criado_por'] = $request->user()->id;
        $dados['publicado_em'] = $request->boolean('publicar_agora') ? now() : null;

        Novidade::create($dados);

        return $this->voltar($request, redirect()->route('app.admin.novidades.index'))
            ->with('ok', $dados['publicado_em'] ? 'Novidade publicada.' : 'Rascunho salvo.');
    }

    public function update(Request $request, Novidade $novidade)
    {
        $novidade->update($this->validar($request));

        return $this->voltar($request, back())->with('ok', 'Novidade atualizada.');
    }

    /** Liga/desliga a publicação. Despublicar tira do painel sem apagar o texto. */
    public function publicar(Request $request, Novidade $novidade)
    {
        $publicando = ! $novidade->publicada;
        $novidade->update(['publicado_em' => $publicando ? now() : null]);

        return $this->voltar($request, back())->with('ok', $publicando ? 'Novidade publicada.' : 'Novidade despublicada.');
    }

    public function destroy(Request $request, Novidade $novidade)
    {
        $novidade->delete();

        return $this->voltar($request, back())->with('ok', 'Novidade excluída.');
    }

    /** Formulário das gavetas do Sistema novo (`_gaveta`) volta para a lista de novidades de lá. */
    private function voltar(Request $request, \Illuminate\Http\RedirectResponse $padrao): \Illuminate\Http\RedirectResponse
    {
        return in_array($request->input('_gaveta'), ['novidade', 'novidades'], true)
            ? redirect()->route('app.admin.sistema', ['gaveta' => 'novidades'])
            : $padrao;
    }

    /** @return array<string, mixed> */
    private function validar(Request $request): array
    {
        return $request->validate([
            'titulo' => 'required|string|max:150',
            'resumo' => 'required|string|max:255',
            'conteudo' => 'nullable|string|max:5000',
            'tipo' => 'required|string|in:'.implode(',', array_keys(Novidade::TIPOS)),
            // Caminho interno ou URL absoluta — o painel abre link externo em aba nova.
            'url' => 'nullable|string|max:255',
        ]);
    }
}
