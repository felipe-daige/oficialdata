<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\CadastroOpcao;
use App\Models\SignupFunilDia;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Cadastro\CadastroOpcoesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Painel do cadastro: onde as pessoas desistem, e o que elas veem.
 *
 * Duas metades na mesma tela porque são a mesma pergunta em dois tempos — o funil diz que a
 * etapa 4 perde gente, e a lista de opções é onde se mexe nisso sem esperar deploy.
 *
 * O vocabulário editado aqui SOBREPÕE `config/cadastro.php` (padrão de fábrica). Enquanto o
 * admin não importar nada, a tela pública segue igual e este painel mostra o que o código traz,
 * marcado como padrão.
 */
class AdminCadastroController extends Controller
{
    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private readonly CadastroOpcoesService $opcoes,
        private readonly AdminAcaoService $acoes,
    ) {}

    public function index(Request $request)
    {
        $data = $this->dados($request);
        $view = 'autenticado.admin.cadastro';

        if ($request->ajax()) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Funil e opções, também lidos pela gaveta "Cadastro" do Sistema novo. */
    public function dados(Request $request): array
    {
        $dias = (int) $request->integer('dias', 14) ?: 14;
        $dias = max(1, min($dias, 90));
        $desde = now()->subDays($dias - 1)->startOfDay();

        // Funil agregado. `total` é "alcançou a etapa", então a conversão de uma etapa para a
        // seguinte é a razão entre os dois totais — não dá para somar pessoas, só passagens.
        $porEtapa = SignupFunilDia::query()
            ->where('dia', '>=', $desde->toDateString())
            ->select('etapa', DB::raw('SUM(total) as total'))
            ->groupBy('etapa')
            ->orderBy('etapa')
            ->pluck('total', 'etapa')
            ->all();

        $porPersona = SignupFunilDia::query()
            ->where('dia', '>=', $desde->toDateString())
            ->select('persona', 'etapa', DB::raw('SUM(total) as total'))
            ->groupBy('persona', 'etapa')
            ->get()
            ->groupBy('persona')
            ->map(fn ($linhas) => $linhas->pluck('total', 'etapa')->all())
            ->all();

        // Contas criadas PELO CADASTRO no período. v1 marcava com `objetivo_inicial`; o v2
        // (2026-09-28) não pergunta objetivo e marca com `origem_cadastro`. Membro convidado e
        // usuário criado pelo admin não têm nenhum dos dois.
        $contasCriadas = User::query()
            ->where('created_at', '>=', $desde)
            ->where(fn ($q) => $q->whereNotNull('objetivo_inicial')->orWhereNotNull('origem_cadastro'))
            ->count();

        return [
            'dias' => $dias,
            'desde' => $desde,
            'porEtapa' => $porEtapa,
            'porPersona' => $porPersona,
            'contasCriadas' => $contasCriadas,
            // Desde 2026-09-28 o cadastro tem 2 etapas; as 3-5 são dias antigos do período.
            'etapas' => [
                1 => 'Crie sua conta',
                2 => 'Quem é você',
                3 => 'Senha (formulário antigo)',
                4 => 'Empresa (formulário antigo)',
                5 => 'Objetivo (formulário antigo)',
            ],
            'opcoes' => CadastroOpcao::query()->orderBy('tipo')->orderBy('persona')->orderBy('ordem')->orderBy('id')->get()->groupBy('tipo'),
            'usandoPadrao' => CadastroOpcao::query()->count() === 0,
            'personasDoServico' => $this->opcoes->personas(),
            // Descasamentos que a tela pública esconde e o admin não teria como notar sozinho.
            'personasSemObjetivo' => $this->opcoes->personasSemObjetivo(),
            'faturamentoOrfaos' => $this->opcoes->faturamentoPersonasOrfas(),
            'tipos' => CadastroOpcao::TIPOS,
        ];
    }

    /**
     * Copia `config/cadastro.php` para a tabela, para o admin editar a partir do que já está no ar.
     *
     * Sem este passo o painel só ofereceria "começar do zero", e a primeira opção cadastrada
     * apagaria a lista inteira do código (a precedência é por tipo, não por item).
     */
    public function importarPadrao(Request $request)
    {
        $criados = 0;

        DB::transaction(function () use (&$criados) {
            // Ordem com contador PRÓPRIO: usar o contador de criados dava ordem repetida numa
            // reimportação parcial (linha que já existe não avança o contador), e a etapa 1
            // passava a listar por id.
            $ordemPersona = 0;
            foreach (config('cadastro.personas') as $slug => $persona) {
                $criados += (int) CadastroOpcao::firstOrCreate(
                    ['tipo' => CadastroOpcao::TIPO_PERSONA, 'persona' => null, 'slug' => $slug],
                    ['label' => $persona['label'], 'ajuda' => $persona['ajuda'] ?? null, 'ordem' => $ordemPersona++]
                )->wasRecentlyCreated;
            }

            foreach (config('cadastro.objetivos') as $persona => $opcoes) {
                $ordem = 0;
                foreach ($opcoes as $slug => $opcao) {
                    $criados += (int) CadastroOpcao::firstOrCreate(
                        ['tipo' => CadastroOpcao::TIPO_OBJETIVO, 'persona' => $persona, 'slug' => $slug],
                        ['label' => $opcao['label'], 'ajuda' => $opcao['ajuda'] ?? null, 'destino' => $opcao['destino'], 'intencao' => $opcao['intencao'] ?? null, 'ordem' => $ordem++]
                    )->wasRecentlyCreated;
                }
            }

            foreach ([CadastroOpcao::TIPO_VOLUME => 'cadastro.volumes', CadastroOpcao::TIPO_FATURAMENTO => 'cadastro.faturamento'] as $tipo => $chave) {
                $ordem = 0;
                foreach (config($chave) as $slug => $label) {
                    $criados += (int) CadastroOpcao::firstOrCreate(
                        ['tipo' => $tipo, 'persona' => null, 'slug' => $slug],
                        ['label' => $label, 'ordem' => $ordem++]
                    )->wasRecentlyCreated;
                }
            }
        });

        $this->opcoes->esquecer();
        $this->acoes->registrar($request->user(), null, 'cadastro_opcoes_importar', 'importação do padrão do código', ['criados' => $criados]);

        return $this->voltar($request)->with('success', "{$criados} opções importadas do padrão. A partir de agora vale o que estiver aqui.");
    }

    public function store(Request $request)
    {
        $dados = $this->validar($request);

        $opcao = CadastroOpcao::create($dados);

        $this->opcoes->esquecer();
        $this->acoes->registrar($request->user(), null, 'cadastro_opcao_criar', $request->string('motivo')->toString() ?: 'inclusão de opção do cadastro', $opcao->only(['tipo', 'persona', 'slug']));

        return $this->voltar($request)->with('success', 'Opção criada.');
    }

    public function update(Request $request, CadastroOpcao $opcao)
    {
        $dados = $this->validar($request, $opcao);
        $antes = $opcao->only(['slug', 'label', 'ajuda', 'destino', 'intencao', 'ordem', 'ativo']);

        $opcao->update($dados);

        $this->opcoes->esquecer();
        $this->acoes->registrar($request->user(), null, 'cadastro_opcao_editar', $request->string('motivo')->toString() ?: 'edição de opção do cadastro', [
            'id' => $opcao->id, 'antes' => $antes, 'depois' => $opcao->only(array_keys($antes)),
        ]);

        return $this->voltar($request)->with('success', 'Opção atualizada.');
    }

    /**
     * Desativa em vez de apagar.
     *
     * O slug persiste em `users.persona` / `users.objetivo_inicial`: apagar a linha deixaria o
     * histórico apontando para um rótulo que não existe mais. Desativada, ela some da tela
     * pública e continua traduzindo quem já respondeu.
     */
    public function destroy(Request $request, CadastroOpcao $opcao)
    {
        $opcao->update(['ativo' => false]);

        $this->opcoes->esquecer();
        $this->acoes->registrar($request->user(), null, 'cadastro_opcao_desativar', $request->string('motivo')->toString() ?: 'desativação de opção do cadastro', $opcao->only(['tipo', 'persona', 'slug']));

        return $this->voltar($request)->with('success', 'Opção desativada, quem já respondeu continua com o rótulo.');
    }

    /** A gaveta do Sistema novo manda `_gaveta=cadastro` e volta para ela; a tela antiga, para si. */
    private function voltar(Request $request): \Illuminate\Http\RedirectResponse
    {
        return $request->input('_gaveta') === 'cadastro'
            ? redirect()->route('app.admin.sistema', ['gaveta' => 'cadastro'])
            : redirect()->route('app.admin.cadastro.index');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, ?CadastroOpcao $opcao = null): array
    {
        $tipo = $request->input('tipo');

        $dados = $request->validate([
            'tipo' => ['required', Rule::in(CadastroOpcao::TIPOS)],
            // Persona só existe em objetivo: é a lista a que a opção pertence.
            'persona' => [Rule::requiredIf($tipo === CadastroOpcao::TIPO_OBJETIVO), 'nullable', 'string', 'max:20'],
            // 20 é o teto real: `users.persona`, `users.volume_consultas_mes` e
            // `signup_funil_diario.persona` são varchar(20). Só `users.objetivo_inicial` tem 40.
            // Slug maior que a coluna virava 500 no POST do visitante, não erro para o admin.
            'slug' => ['required', 'string', 'max:'.($tipo === CadastroOpcao::TIPO_OBJETIVO ? 40 : 20), 'regex:/^[a-z0-9-]+$/',
                Rule::unique('cadastro_opcoes', 'slug')
                    ->where(fn ($q) => $q->where('tipo', $tipo)->where('persona', $request->input('persona')))
                    ->ignore($opcao?->id)],
            'label' => ['required', 'string', 'max:120'],
            'ajuda' => ['nullable', 'string', 'max:255'],
            // Destino é caminho do próprio app, nunca URL: é o mesmo contrato do redirect
            // pós-cadastro, checado aqui para o erro aparecer na hora de salvar e não em produção.
            'destino' => [Rule::requiredIf($tipo === CadastroOpcao::TIPO_OBJETIVO), 'nullable', 'string', 'max:120', 'regex:#^/app/[^/]#'],
            // Sob qual cartão da etapa 2 o objetivo aparece. Vocabulário fechado do código
            // (`cadastro.intencoes`): cada cartão tem desenho de ícone próprio no blade, então
            // intenção inventada aqui não teria onde ser renderizada. Vazio é opção legítima —
            // o objetivo vira saída de escape, fora dos cartões.
            'intencao' => ['nullable', 'string', Rule::in(array_keys(config('cadastro.intencoes', [])))],
            'ordem' => ['nullable', 'integer', 'min:0', 'max:999'],
            'ativo' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ], [
            'slug.regex' => 'O slug aceita só letras minúsculas, números e hífen.',
            'slug.max' => 'O slug é gravado no cadastro do titular e não pode passar do tamanho da coluna.',
            'slug.unique' => 'Já existe uma opção com este slug nesta lista.',
            'destino.regex' => 'O destino precisa ser um caminho do app, começando em /app/.',
            'intencao.in' => 'Escolha um dos cartões da etapa 2 (ou deixe em branco).',
        ]);

        $dados['persona'] = $tipo === CadastroOpcao::TIPO_OBJETIVO ? $dados['persona'] : null;
        $dados['destino'] = $tipo === CadastroOpcao::TIPO_OBJETIVO ? $dados['destino'] : null;
        $dados['intencao'] = $tipo === CadastroOpcao::TIPO_OBJETIVO ? ($dados['intencao'] ?? null) : null;
        $dados['ordem'] = $dados['ordem'] ?? 0;
        // Checkbox desmarcado não vem na request: com `?? true` o formulário de edição não
        // conseguia desativar nada e, pior, republicava sozinho uma opção já desativada assim
        // que alguém corrigisse o rótulo. O form manda um hidden `ativo=0` junto.
        $dados['ativo'] = $request->boolean('ativo');
        unset($dados['motivo']);

        return $dados;
    }
}
