<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AdminActionLog;
use App\Models\ConsultaKit;
use App\Models\ConsultaPauta;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPautas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Painel admin dos kits da consulta avulsa por fontes (consulta_kits) — somente operador
 * OficialData (EnsureAdmin na rota). Kit é preset de seleção com desconto, não plano: editar
 * aqui muda apresentação e precificação da tela /app/consultas na hora.
 *
 * Padrão espelha AdminPlanosController. Spec: docs/verticais/advocacia/certidoes.md (fase 3).
 */
class AdminKitsController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.kits';
        $data = [
            'kits' => ConsultaKit::globais()->orderBy('ordem')->get(),
            'catalogoPrecos' => $this->catalogo,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function edit(Request $request, ?int $id = null)
    {
        $view = 'autenticado.admin.kits-editar';
        // `globais()`: o admin cura a vitrine, nunca o preset PESSOAL de um usuário (user_id
        // preenchido) — sem o escopo, um id qualquer abriria o "meu plano" de um cliente.
        $data = $this->dadosEditor($id !== null ? ConsultaKit::globais()->findOrFail($id) : null);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * O que o formulário do kit precisa: esta tela e a gaveta de Ofertas (admin novo) usam o mesmo.
     *
     * @return array<string, mixed>
     */
    public function dadosEditor(?ConsultaKit $kit): array
    {
        return [
            'kit' => $kit,
            'gruposFontes' => $this->catalogo->grupos(),
            'pautas' => $this->pautasParaTela($kit),
            // Picker de segmentação (publico='selecionados'). Base é pequena — lista completa.
            'usuarios' => \App\Models\User::orderBy('name')->get(['id', 'name', 'email']),
            'usuariosSelecionados' => $kit !== null ? $kit->usuarios()->pluck('users.id')->all() : [],
        ];
    }

    /**
     * Pautas que o select da tela oferece. A pauta ATUAL do kit entra mesmo desativada, nomeada
     * como inativa: sem ela a opção selecionada não existia no HTML, o primeiro "Salvar" mandava
     * `pauta_id` vazio e o kit se soltava da pauta EM SILÊNCIO — com o snapshot congelado e o
     * `pauta:drift` deixando de avisar sobre ele.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, ConsultaPauta>
     */
    private function pautasParaTela(?ConsultaKit $kit)
    {
        $colunas = ['id', 'rotulo', 'tipo_pessoa', 'ativo'];
        $pautas = ConsultaPauta::ativas()->orderBy('ordem')->get($colunas);
        $atualId = $kit?->pauta_id;
        if ($atualId !== null && ! $pautas->contains('id', (int) $atualId)) {
            $atual = ConsultaPauta::find($atualId, $colunas);
            if ($atual !== null) {
                $pautas->prepend($atual);
            }
        }

        return $pautas;
    }

    public function save(Request $request, ?int $id = null)
    {
        $kit = $id !== null ? ConsultaKit::globais()->findOrFail($id) : new ConsultaKit;

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'descricao' => ['nullable', 'string', 'max:255'],
            'pauta_id' => ['nullable', 'integer', 'exists:consulta_pautas,id'],
            // Pauta sem `tipo_pessoa` serve aos dois alvos; o kit, a um só (ver `fontesDoKit`).
            'pauta_tipo_pessoa' => ['nullable', 'in:PF,PJ'],
            'recongelar' => ['nullable', 'boolean'],
            'fontes' => ['required_without:pauta_id', 'nullable', 'array'],
            'fontes.*' => ['string', 'in:'.implode(',', $this->catalogo->chavesDisponiveis())],
            'desconto_percentual' => ['required_without:pauta_id', 'nullable', 'numeric', 'min:0', 'max:100'],
            // Preço fixo do kit inteiro (R$). Vazio = precifica pela soma das fontes com desconto%.
            'preco_fixo' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'publico' => ['required_without:pauta_id', 'nullable', 'in:todos,selecionados'],
            'usuarios' => ['array'],
            'usuarios.*' => ['integer', 'exists:users,id'],
            'ordem' => ['required_without:pauta_id', 'nullable', 'integer', 'min:0'],
            'ativo' => ['nullable', 'boolean'],
        ]);

        $dados['publico'] ??= $kit->publico ?? 'todos';
        $dados['desconto_percentual'] ??= $kit->desconto_percentual ?? 0;
        $dados['ordem'] ??= $kit->ordem ?? 0;

        // Kit de pauta: as fontes são um SNAPSHOT congelado agora (só as que ENTREGAM). Reedição do
        // mesmo kit mantém o snapshot, a menos que o admin peça `recongelar` ou troque a pauta.
        $pautaId = isset($dados['pauta_id']) ? (int) $dados['pauta_id'] : null;
        $congelar = false;
        if ($pautaId !== null) {
            $pauta = app(CatalogoPautas::class)->de(ConsultaPauta::findOrFail($pautaId)->chave);
            if ($pauta === null) {
                return back()->withInput()->withErrors(['pauta_id' => 'Pauta inativa ou inexistente.']);
            }
            $congelar = ! $kit->exists || (int) $kit->pauta_id !== $pautaId || ! empty($dados['recongelar']);
            if ($congelar) {
                // 🔴 Um kit por tipo de alvo. `kitPara()` casa o desconto por igualdade EXATA da
                // seleção: conjunto que soma fonte de PF com fonte de PJ não é selecionável por
                // alvo nenhum, e o card anunciaria um preço que ninguém chega a pagar.
                $tipoAlvo = $pauta->tipoPessoa ?? ($dados['pauta_tipo_pessoa'] ?? null);
                if ($tipoAlvo === null) {
                    return back()->withInput()->withErrors(['pauta_tipo_pessoa' => 'Escolha PF ou PJ: esta pauta serve aos dois alvos e o kit congela o conjunto de um tipo só.']);
                }
                $dados['fontes'] = app(CatalogoPautas::class)->fontesDoKit($pauta, $tipoAlvo);
                // O snapshot da pauta não entra por uma porta mais larga que a da mão: o caminho
                // manual valida `fontes.*` contra `chavesDisponiveis()`, e este tem de passar pela
                // mesma barra (fonte por orçamento entrega, mas não é selecionável na avulsa).
                $foraDaSelecao = array_values(array_diff($dados['fontes'], $this->catalogo->chavesDisponiveis($tipoAlvo)));
                if ($foraDaSelecao !== []) {
                    return back()->withInput()->withErrors(['pauta_id' => 'A pauta traz fonte que a seleção avulsa não aceita ('
                        .implode(', ', $foraDaSelecao).'); ajuste o padrão da pergunta antes de congelar o kit.']);
                }
            } else {
                // Snapshot não se move em silêncio: o formulário não o sobrescreve.
                $dados['fontes'] = (array) $kit->fontes;
            }
            if (empty($dados['fontes'])) {
                return back()->withInput()->withErrors(['pauta_id' => 'Nenhuma pergunta desta pauta entrega fonte agora; o kit ficaria vazio.']);
            }
        }

        // publico='selecionados' sem nenhum usuário esconderia o kit de todos — provável engano.
        if ($dados['publico'] === 'selecionados' && empty($dados['usuarios'])) {
            return back()->withInput()->withErrors([
                'usuarios' => 'Selecione ao menos um usuário ou marque "Todos os usuários".',
            ]);
        }

        $precoFixo = ($dados['preco_fixo'] ?? '') === '' || $dados['preco_fixo'] === null
            ? null
            : round((float) $dados['preco_fixo'], 2);

        $anterior = $kit->exists
            ? $kit->only(['nome', 'descricao', 'fontes', 'desconto_percentual', 'preco_fixo', 'publico', 'ativo', 'ordem'])
            : null;

        $kit->fill([
            'nome' => $dados['nome'],
            'descricao' => $dados['descricao'] ?? null,
            'fontes' => array_values(array_unique($dados['fontes'])),
            'desconto_percentual' => round((float) $dados['desconto_percentual'], 2),
            'preco_fixo' => $precoFixo,
            'publico' => $dados['publico'],
            'ativo' => (bool) ($dados['ativo'] ?? false),
            'ordem' => (int) $dados['ordem'],
            'pauta_id' => $pautaId,
        ]);
        if ($congelar || $pautaId === null) {
            $kit->fontes_em = $pautaId !== null ? now() : null;
        }

        // Piso de preço: o total do kit (fixo OU com desconto%) não pode ficar abaixo do custo do
        // provedor das fontes — mesma regra que o gate por fonte do admin aplica (fontesAbaixoDoCusto).
        // Pega tanto preco_fixo irrisório quanto desconto=100. Fontes de custo zero podem dar kit R$0.
        $resumo = $this->catalogo->resumoKit($kit);
        $custo = $this->catalogo->custoSelecao($resumo['fontes']);
        if ($resumo['total'] < $custo) {
            $campo = $precoFixo !== null ? 'preco_fixo' : 'desconto_percentual';

            return back()->withInput()->withErrors([
                $campo => 'Preço do kit (R$ '.number_format($resumo['total'], 2, ',', '.')
                    .') abaixo do custo do provedor (R$ '.number_format($custo, 2, ',', '.').').',
            ]);
        }

        if (! $kit->exists) {
            $kit->slug = $this->slugDisponivel($dados['nome']);
        }
        $kit->save();

        // Pivot de segmentação: 'todos' zera a lista (kit vale pra todos), 'selecionados' grava a seleção.
        $kit->usuarios()->sync($dados['publico'] === 'selecionados' ? ($dados['usuarios'] ?? []) : []);

        AdminActionLog::create([
            'admin_user_id' => (int) Auth::id(),
            'target_user_id' => null,
            'acao' => $anterior === null ? 'kit_criar' : 'kit_editar',
            'motivo' => ($anterior === null ? 'Criação' : 'Edição')." do kit {$kit->slug}",
            'detalhe' => ['kit_id' => $kit->id, 'antes' => $anterior, 'depois' => $kit->only(['nome', 'descricao', 'fontes', 'desconto_percentual', 'preco_fixo', 'publico', 'ativo', 'ordem']), 'usuarios' => $dados['publico'] === 'selecionados' ? ($dados['usuarios'] ?? []) : 'todos'],
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return $this->voltar($request)->with('status', "Kit \"{$kit->nome}\" salvo.");
    }

    public function destroy(Request $request, int $id)
    {
        $kit = ConsultaKit::globais()->findOrFail($id);

        // Plano DO SISTEMA (vitrine oficial do contador) não se exclui pelo CRUD: some na hora da
        // tela de consulta e o ConsultaKitSeeder usa firstOrCreate por slug, então só voltaria
        // rodando seeder em produção. Para tirar da vitrine, desative (`ativo=false`) na edição.
        if ($kit->sistema) {
            return $this->voltar($request)
                ->with('error', "\"{$kit->nome}\" é um plano do sistema e não pode ser excluído, desative-o na edição para tirá-lo da vitrine.");
        }

        $kit->delete();

        AdminActionLog::create([
            'admin_user_id' => (int) Auth::id(),
            'target_user_id' => null,
            'acao' => 'kit_excluir',
            'motivo' => "Exclusão do kit {$kit->slug}",
            'detalhe' => ['kit_id' => $id, 'antes' => $kit->only(['nome', 'slug', 'fontes', 'desconto_percentual'])],
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        return $this->voltar($request)->with('status', "Kit \"{$kit->nome}\" excluído.");
    }

    /** A gaveta do kit em Ofertas (admin novo) volta para a lista de kits de lá; a tela antiga, para a lista antiga. */
    private function voltar(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $request->input('_gaveta') === 'editar-kit'
            ? redirect()->route('app.admin.ofertas', ['gaveta' => 'kits'])
            : redirect()->route('app.admin.kits.index');
    }

    private function slugDisponivel(string $nome): string
    {
        $base = Str::slug(Str::limit($nome, 50, '')) ?: 'kit';
        $slug = $base;
        for ($i = 2; ConsultaKit::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
