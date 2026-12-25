<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\ComercialParametroService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Painel admin de parâmetros comerciais (CFO §6.1) — somente operador OficialData.
 * Edita os overrides de `comercial_parametros`; sem override, vale o default hardcoded.
 * Gate: middleware EnsureAdmin na rota.
 */
class AdminComercialController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private ComercialParametroService $comercial) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.comercial';
        $data = $this->dados();

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Parâmetros desta tela e da gaveta de Ofertas (admin novo). Os de cartório saem da lista
     * genérica: são três peças da MESMA fórmula e só fazem sentido lidos juntos, com a prévia do
     * preço ao lado. Os de grupo externo (teto do Maps) moram em outra tela.
     *
     * @return array<string, mixed>
     */
    public function dados(): array
    {
        $todos = $this->comercial->efetivos();

        return [
            'parametros' => array_filter($todos, fn ($p) => ($p['grupo'] ?? null) === null),
            'parametrosCartorio' => array_filter(
                $todos,
                fn ($p) => ($p['grupo'] ?? null) === ComercialParametroService::GRUPO_CARTORIO,
            ),
            'previaCartorio' => $this->comercial->previaPrecoCartorio(),
            'orfaos' => $this->comercial->orfaos(),
        ];
    }

    public function update(Request $request, string $chave)
    {
        if (! array_key_exists($chave, ComercialParametroService::DEFAULTS)) {
            abort(404);
        }

        // Parâmetro com `opcoes` é select fechado: aceitar qualquer número aqui reabriria pela API
        // a porta que a tela fechou, e o valor estranho voltaria a virar preço estranho.
        $opcoes = ComercialParametroService::DEFAULTS[$chave]['opcoes'] ?? null;

        $validated = $request->validate([
            'valor' => $opcoes !== null
                ? ['required', 'in:'.implode(',', array_keys($opcoes))]
                : ['required', 'numeric', 'min:0'],
        ]);

        $this->comercial->definir($chave, $validated['valor'], (int) Auth::id());

        Log::info('admin.comercial.override', [
            'admin_id' => Auth::id(),
            'chave' => $chave,
            'valor' => $validated['valor'],
        ]);

        return back()->with('status', "Parâmetro \"{$chave}\" atualizado.");
    }

    public function reset(Request $request, string $chave)
    {
        if (! array_key_exists($chave, ComercialParametroService::DEFAULTS)) {
            abort(404);
        }

        $this->comercial->resetar($chave);

        Log::info('admin.comercial.reset', ['admin_id' => Auth::id(), 'chave' => $chave]);

        return back()->with('status', "Parâmetro \"{$chave}\" voltou ao padrão.");
    }

    /** Remove um override cuja chave não existe mais no sistema (resíduo de migração). */
    public function limparOrfao(Request $request, string $chave)
    {
        abort_if(array_key_exists($chave, ComercialParametroService::DEFAULTS), 404);
        abort_unless(array_key_exists($chave, $this->comercial->orfaos()), 404);

        $this->comercial->removerOrfao($chave);

        Log::info('admin.comercial.orfao_removido', ['admin_id' => Auth::id(), 'chave' => $chave]);

        return back()->with('status', "Override órfão \"{$chave}\" removido.");
    }
}
