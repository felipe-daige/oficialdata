<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\IntegracaoStatus;
use App\Services\Admin\IntegracaoStatusEditor;
use App\Support\Consultas\FontesRetiradas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API administrativa da saúde das integrações (docs/plataforma/camada-consultas/saude-fontes.md). Gate: EnsureAdmin.
 *
 * A TELA foi absorvida por `/app/admin/fontes` em 2026-08-10: fonte é uma coisa só, e ter o eixo
 * comercial (preço, publicação) numa aba e o operacional (saúde, breaker, limiares) em outra
 * obrigava o operador a abrir duas telas para responder "posso vender isto agora?". O `index` aqui
 * só redireciona; as escritas continuam neste endereço e delegam ao editor compartilhado.
 */
class AdminIntegracaoController extends Controller
{
    /** Rótulo humano de cada limiar — o nome da chave de config não é auto-explicativo na tela. */
    public const ROTULO_LIMIAR = [
        'alvos_para_fora' => 'Alvos distintos para indisponibilizar',
        'janela_fora_segundos' => 'Janela de indisponibilidade (s)',
        'falhas_para_degradado' => 'Falhas seguidas para instável',
        'janela_degradado_segundos' => 'Janela de instabilidade (s)',
        'cooldown_alvo_segundos' => 'Cooldown por alvo (s)',
    ];

    public function __construct(private IntegracaoStatusEditor $editor) {}

    public function index()
    {
        return redirect()->route('app.admin.fontes.index', [], 301);
    }

    public function update(Request $request, IntegracaoStatus $integracao)
    {
        abort_if(FontesRetiradas::contem($integracao->chave), 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(IntegracaoStatus::statusesValidos())],
            'mensagem' => 'nullable|string|max:500',
            // Minutos de "pin": trava o breaker automático nas DUAS direções nesta linha.
            'fixar_minutos' => 'nullable|integer|min:0|max:10080',
        ]);

        if (IntegracaoStatus::pausadaPorEnv($integracao->chave)) {
            return $this->recusarPausada();
        }

        $this->editor->definir(
            $integracao,
            $data['status'],
            $data['mensagem'] ?? null,
            (int) ($data['fixar_minutos'] ?? 0),
            (int) $request->user()->id,
        );

        return $this->voltar($request)->with('ok', 'Status atualizado.');
    }

    public function automatizar(Request $request, IntegracaoStatus $integracao)
    {
        abort_if(FontesRetiradas::contem($integracao->chave), 404);
        if (IntegracaoStatus::pausadaPorEnv($integracao->chave)) {
            return $this->recusarPausada();
        }
        $this->editor->automatizar($integracao, (int) $request->user()->id);

        return $this->voltar($request)
            ->with('ok', "{$integracao->nome} voltou ao controle automático.");
    }

    public function limiares(Request $request, IntegracaoStatus $integracao)
    {
        abort_if(FontesRetiradas::contem($integracao->chave), 404);
        $regras = [];
        foreach (IntegracaoStatus::LIMIARES_EDITAVEIS as $chave) {
            $regras[$chave] = 'nullable|integer|min:0|max:86400';
        }

        $validado = $request->validate($regras);
        $this->editor->limiares($integracao, $validado);

        return $this->voltar($request)
            ->with('ok', $integracao->limiares === null
                ? "{$integracao->nome} voltou aos limiares globais."
                : "Limiares de {$integracao->nome} atualizados.");
    }

    /**
     * Mesma defesa de AdminFontesController::salvar: a pausa por env é overlay em memória, e status
     * gravado aqui viraria decisão manual permanente, que o automático não reabre quando a chave
     * sai do `.env`.
     */
    private function recusarPausada(): \Illuminate\Http\RedirectResponse
    {
        return back()->withInput()->withErrors(['status' => 'A pausa vem da configuração do servidor (CONSULTAS_FONTES_PAUSADAS) '
            .'e não se desfaz por aqui. Status e controle automático voltam a valer quando a fonte reabrir lá.']);
    }

    /** A gaveta "Saúde das fontes" do Sistema novo manda `_gaveta` e volta para ela. */
    private function voltar(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $request->input('_gaveta') === 'saude-fontes'
            ? redirect()->route('app.admin.sistema', ['gaveta' => 'saude-fontes'])
            : redirect()->route('app.admin.fontes.index');
    }
}
