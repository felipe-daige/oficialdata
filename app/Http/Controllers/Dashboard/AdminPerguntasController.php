<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\AdminActionLog;
use App\Models\ConsultaPauta;
use App\Models\ConsultaPautaPergunta;
use App\Models\ConsultaPergunta;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPerguntas;
use App\Support\Uf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Painel admin das perguntas de negócio e das pautas por intenção (consulta_perguntas,
 * consulta_pautas) — somente operador OficialData (EnsureAdmin na rota). Molde: AdminKitsController.
 *
 * O banco VENCE a pergunta derivada do catálogo em colisão de chave (CatalogoPerguntas::universo):
 * gravar aqui uma chave derivada (ex.: certidoes_tjgo_outras) corrige rótulo e texto sem deploy.
 * A validação RECUSA em vez de consertar: fonte inexistente, padrão que não entrega, pergunta de
 * pauta desconhecida. Spec: docs/plataforma/camada-consultas/perguntas-fase-2-curadoria.md.
 */
class AdminPerguntasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const COBERTURAS = ['nacional', 'por_uf', 'sem_entrega', 'fora_do_catalogo'];

    /** Taxonomia, não conteúdo: eixo novo se acrescenta aqui, no código. */
    public const EIXOS = ['dinheiro', 'patrimonio', 'identidade', 'imovel', 'reputacao', 'ambiental', 'justica'];

    /** `«prefixo»_{uf}` ou `«prefixo»_{uf}_«sufixo»`. */
    private const TOKEN_UF = '/^[a-z0-9]+(?:_[a-z0-9]+)*_\{uf\}(?:_[a-z0-9]+)*$/';

    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private CatalogoPerguntas $perguntas,
    ) {}

    public function index(Request $request)
    {
        return $this->render($request, 'autenticado.admin.perguntas', $this->dadosLista());
    }

    /**
     * Pautas, perguntas do banco e derivadas do catálogo: esta tela e a gaveta de Ofertas (admin novo).
     *
     * @return array<string, mixed>
     */
    public function dadosLista(): array
    {
        $doBanco = ConsultaPergunta::pluck('chave')->flip();
        $derivadas = array_values(array_filter(
            $this->perguntas->indexadas(),
            fn ($p) => ! isset($doBanco[$p->chave]),
        ));

        return [
            'derivadas' => $derivadas,
            'perguntas' => ConsultaPergunta::orderBy('ordem')->orderBy('chave')->get(),
            'pautas' => ConsultaPauta::withCount('perguntas')->orderBy('ordem')->get(),
            'totalUniverso' => count($this->perguntas->indexadas()),
        ];
    }

    public function edit(Request $request, ?int $id = null)
    {
        return $this->render($request, 'autenticado.admin.perguntas-editar', $this->dadosEditor($request, $id));
    }

    /**
     * O formulário da pergunta (nova, `?corrigir=` de uma derivada ou existente), igual nas duas telas.
     *
     * @return array<string, mixed>
     */
    public function dadosEditor(Request $request, ?int $id = null): array
    {
        $pergunta = $id !== null ? ConsultaPergunta::findOrFail($id) : $this->prefillDerivada($request);
        $catalogo = $this->fontesCatalogo();
        $fontesPergunta = (array) ($pergunta?->fontes ?? []);

        return [
            'pergunta' => $pergunta,
            // Na derivada pré-enchida o `padrao` já vem filtrado; o que caiu é recomputado da original.
            'padraoCaiu' => $this->padraoQueCaiu($pergunta, $request, $catalogo),
            'fontesOrfas' => array_values(array_filter($fontesPergunta, fn ($f) => ! isset($catalogo[$f]))),
            'eixos' => self::EIXOS,
            'fontesCatalogo' => $this->fontesCatalogo(),
            'chavesDerivadas' => array_keys($this->perguntas->indexadas()),
            'coberturas' => self::COBERTURAS,
        ];
    }

    public function save(Request $request, ?int $id = null)
    {
        $pergunta = $id !== null ? ConsultaPergunta::findOrFail($id) : new ConsultaPergunta;
        // Chave é identidade: pautas referenciam por texto, então renomear as deixaria órfãs.
        if ($pergunta->exists) {
            $request->merge(['chave' => $pergunta->chave]);
        }
        $fontesCatalogo = $this->fontesCatalogo();
        $existentes = array_keys($fontesCatalogo);
        $entregam = array_keys(array_filter($fontesCatalogo, fn ($f) => $f['entrega']));

        $dados = $request->validate([
            'chave' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('consulta_perguntas', 'chave')->ignore($pergunta->id)],
            'rotulo' => ['required', 'string', 'max:120'],
            'texto' => ['required', 'string', 'max:255'],
            'eixo' => ['required', Rule::in(self::EIXOS)],
            'tipo_pessoa' => ['nullable', Rule::in(['PF', 'PJ'])],
            'uf' => ['nullable', Rule::in(Uf::TODAS)],
            'cobertura' => ['required', Rule::in(self::COBERTURAS)],
            // Cobertura que PROMETE entrega sem fonte nenhuma grava pergunta invisível: ela não
            // entra em `todas()` (sem fonte visível), nem em `semEntrega()` (não declara que não
            // entrega) — não aparece em lista alguma, e ninguém descobre por que.
            'fontes' => ['nullable', 'array', 'required_if:cobertura,nacional', 'required_if:cobertura,por_uf'],
            'fontes.*' => ['string', Rule::in($existentes)],
            'padrao' => ['nullable', 'array'],
            // Subconjunto de `fontes` e só o que entrega: marcar por padrão o que não entrega é
            // promessa falsa na tela.
            'padrao.*' => ['string', Rule::in((array) $request->input('fontes', [])), Rule::in($entregam)],
            // Cobertura que declara não entregar É a resposta ao cliente: sem texto, o assistente
            // repassaria silêncio no lugar da frase que a camada existe para dizer.
            'resposta' => ['nullable', 'string', 'max:2000',
                'required_if:cobertura,sem_entrega', 'required_if:cobertura,fora_do_catalogo',
                function ($atributo, $valor, $falhar) {
                    if (is_string($valor) && preg_match('/[\x{1F000}-\x{1FFFF}\x{2190}-\x{21FF}\x{2300}-\x{23FF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{200D}\x{FE0F}]/u', $valor)) {
                        $falhar('A resposta é dita ao cliente: sem emoji.');
                    }
                }],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'ativo' => ['nullable', 'boolean'],
        ], [
            'fontes.*.in' => 'Essa chave de fonte não existe no catálogo.',
            'fontes.required_if' => 'Cobertura nacional ou por UF exige ao menos uma fonte: sem fonte a pergunta não aparece em lista nenhuma.',
            'padrao.*.in' => 'O padrão só pode conter fonte marcada em "Fontes" e que entregue hoje (disponível ou sob orçamento disponível).',
            'resposta.required_if' => 'Diga ao cliente o que temos de mais perto: é esta frase que o assistente repassa quando a pergunta não entrega.',
        ]);

        $anterior = $pergunta->exists ? $pergunta->only(array_keys($dados)) : null;

        // Fonte que a pergunta já tem e o catálogo não lista (desativada no admin etc.) não tem
        // checkbox na tela: preservar aqui, senão o override gravado perde capacidade em silêncio.
        $originais = $pergunta->exists
            ? (array) $pergunta->fontes
            : (array) ($this->perguntas->de($dados['chave'])?->fontes ?? []);
        $orfas = array_values(array_filter($originais, fn ($f) => ! isset($fontesCatalogo[$f])));
        $fontes = array_values(array_unique(array_merge($dados['fontes'] ?? [], $orfas)));
        $pergunta->fill([
            'chave' => $dados['chave'],
            'rotulo' => $dados['rotulo'],
            'texto' => $dados['texto'],
            'eixo' => $dados['eixo'],
            'tipo_pessoa' => ($dados['tipo_pessoa'] ?? '') !== '' ? $dados['tipo_pessoa'] : null,
            'uf' => ($dados['uf'] ?? '') !== '' ? $dados['uf'] : null,
            'cobertura' => $dados['cobertura'],
            'fontes' => $fontes,
            'padrao' => array_values(array_unique($dados['padrao'] ?? [])),
            'resposta' => ($dados['resposta'] ?? '') !== '' ? $dados['resposta'] : null,
            'ordem' => (int) ($dados['ordem'] ?? 0),
            'ativo' => (bool) ($dados['ativo'] ?? false),
        ]);
        $pergunta->save();

        $this->logar($request, $anterior === null ? 'pergunta_criar' : 'pergunta_editar',
            "Pergunta {$pergunta->chave}", ['antes' => $anterior, 'depois' => $pergunta->only(array_keys($dados))]);

        return $this->voltar($request)->with('status', "Pergunta \"{$pergunta->rotulo}\" salva.");
    }

    public function destroy(Request $request, int $id)
    {
        $pergunta = ConsultaPergunta::findOrFail($id);
        $pergunta->delete();

        $this->logar($request, 'pergunta_excluir', "Exclusão da pergunta {$pergunta->chave}", ['antes' => $pergunta->toArray()]);

        return $this->voltar($request)->with('status', "Pergunta \"{$pergunta->rotulo}\" excluída.");
    }

    public function editPauta(Request $request, ?int $id = null)
    {
        return $this->render($request, 'autenticado.admin.perguntas-pauta-editar', $this->dadosEditorPauta($id));
    }

    /** @return array<string, mixed> o formulário da pauta, igual nas duas telas */
    public function dadosEditorPauta(?int $id = null): array
    {
        $pauta = $id !== null ? ConsultaPauta::with('perguntas')->findOrFail($id) : null;

        return [
            'pauta' => $pauta,
            'perguntasPauta' => $pauta?->perguntas->pluck('pergunta_chave')->all() ?? [],
            'chavesUniverso' => array_keys($this->perguntas->indexadas()),
        ];
    }

    public function savePauta(Request $request, ?int $id = null)
    {
        $pauta = $id !== null ? ConsultaPauta::findOrFail($id) : new ConsultaPauta;
        // Linhas em branco do formulário não são pergunta.
        $request->merge(['perguntas' => array_values(array_filter(
            array_map(fn ($v) => is_string($v) ? trim($v) : $v, (array) $request->input('perguntas', [])),
            fn ($v) => $v !== '' && $v !== null,
        ))]);

        $universo = array_keys($this->perguntas->indexadas());

        $dados = $request->validate([
            'chave' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/',
                Rule::unique('consulta_pautas', 'chave')->ignore($pauta->id)],
            'rotulo' => ['required', 'string', 'max:120'],
            'texto' => ['nullable', 'string', 'max:255'],
            'tipo_pessoa' => ['nullable', Rule::in(['PF', 'PJ'])],
            'ordem' => ['nullable', 'integer', 'min:0'],
            'ativo' => ['nullable', 'boolean'],
            'perguntas' => ['required', 'array', 'min:1'],
            'perguntas.*' => ['string', 'max:80', function ($atributo, $valor, $falhar) use ($universo) {
                if (! in_array($valor, $universo, true) && ! preg_match(self::TOKEN_UF, $valor)) {
                    $falhar("\"{$valor}\" não é uma pergunta do catálogo nem um token com {uf}.");
                }
            }],
        ]);

        $anterior = $pauta->exists ? $pauta->only(['chave', 'rotulo', 'texto', 'tipo_pessoa', 'ordem', 'ativo']) + ['perguntas' => $pauta->perguntas()->pluck('pergunta_chave')->all()] : null;

        DB::transaction(function () use ($pauta, $dados) {
            $pauta->fill([
                'chave' => $dados['chave'],
                'rotulo' => $dados['rotulo'],
                'texto' => ($dados['texto'] ?? '') !== '' ? $dados['texto'] : null,
                'tipo_pessoa' => ($dados['tipo_pessoa'] ?? '') !== '' ? $dados['tipo_pessoa'] : null,
                'ordem' => (int) ($dados['ordem'] ?? 0),
                'ativo' => (bool) ($dados['ativo'] ?? false),
            ])->save();

            // Pivot sem `id`: reescrita completa na ordem informada.
            ConsultaPautaPergunta::where('pauta_id', $pauta->id)->delete();
            foreach (array_values($dados['perguntas']) as $i => $chave) {
                ConsultaPautaPergunta::create(['pauta_id' => $pauta->id, 'pergunta_chave' => $chave, 'ordem' => $i]);
            }
        });

        $this->logar($request, $anterior === null ? 'pauta_criar' : 'pauta_editar', "Pauta {$pauta->chave}",
            ['antes' => $anterior, 'depois' => $dados]);

        return $this->voltar($request)->with('status', "Pauta \"{$pauta->rotulo}\" salva.");
    }

    public function destroyPauta(Request $request, int $id)
    {
        $pauta = ConsultaPauta::findOrFail($id);
        $pauta->delete(); // pivot cai por cascade

        $this->logar($request, 'pauta_excluir', "Exclusão da pauta {$pauta->chave}", ['antes' => $pauta->toArray()]);

        return $this->voltar($request)->with('status', "Pauta \"{$pauta->rotulo}\" excluída.");
    }

    /** As gavetas de Ofertas (admin novo) voltam para a lista de perguntas de lá; a tela antiga, para a dela. */
    private function voltar(Request $request): \Illuminate\Http\RedirectResponse
    {
        return in_array($request->input('_gaveta'), ['editar-pergunta', 'editar-pauta'], true)
            ? redirect()->route('app.admin.ofertas', ['gaveta' => 'perguntas'])
            : redirect()->route('app.admin.perguntas.index');
    }

    /**
     * Fontes do padrão original que o formulário não consegue reenviar (desabilitadas por não
     * entregarem, ou fora do catálogo): sem este aviso saem do padrão em silêncio.
     *
     * @param  array<string, array<string, mixed>>  $catalogo
     * @return list<array{chave: string, nome: string, motivo: string}>
     */
    private function padraoQueCaiu(?ConsultaPergunta $pergunta, Request $request, array $catalogo): array
    {
        if ($pergunta === null) {
            return [];
        }
        $original = (array) $pergunta->padrao;
        if (! $pergunta->exists) {
            $d = $this->perguntas->de((string) $pergunta->chave);
            $original = $d !== null ? $d->padrao : [];
        }
        $caiu = [];
        foreach ($original as $chave) {
            $f = $catalogo[$chave] ?? null;
            if ($f !== null && $f['entrega']) {
                continue;
            }
            $caiu[] = [
                'chave' => $chave,
                'nome' => $f['nome'] ?? $chave,
                'motivo' => $f === null
                    ? 'não está mais no catálogo'
                    : 'hoje está "'.(CatalogoFontesAvulsas::ESTADO_LABEL[$f['estado']] ?? $f['estado']).'" e não entrega',
            ];
        }

        return $caiu;
    }

    /**
     * "Corrigir esta": modelo NÃO salvo com os dados da derivada, para pré-encher o formulário de
     * criação. null se não há `corrigir` ou se a chave já tem linha no banco (aí se edita a linha).
     */
    private function prefillDerivada(Request $request): ?ConsultaPergunta
    {
        $chave = (string) $request->query('corrigir', '');
        if ($chave === '' || ConsultaPergunta::where('chave', $chave)->exists()) {
            return null;
        }
        $d = $this->perguntas->de($chave);
        if ($d === null) {
            return null;
        }
        $entregam = array_keys(array_filter($this->fontesCatalogo(), fn ($f) => $f['entrega']));

        return new ConsultaPergunta([
            'chave' => $d->chave,
            'rotulo' => $d->rotulo,
            'texto' => $d->texto,
            'fontes' => $d->fontes,
            'padrao' => array_values(array_intersect($d->padrao, $entregam)),
            'uf' => $d->uf,
            'cobertura' => $d->uf !== null ? 'por_uf' : 'nacional',
            'tipo_pessoa' => $d->tipoPessoa,
            'eixo' => str_starts_with($d->chave, 'processos_') || str_starts_with($d->chave, 'certidoes_') ? 'justica' : '',
            'ativo' => true,
            'ordem' => 0,
        ]);
    }

    /**
     * Toda fonte do catálogo, em qualquer estado, agrupada para o formulário.
     * `entrega` = pode ir no padrão: disponível, ou sob orçamento com orçamento disponível.
     *
     * @return array<string, array{chave: string, nome: string, grupo: string, estado: string, entrega: bool}>
     */
    private function fontesCatalogo(): array
    {
        $out = [];
        foreach ($this->catalogo->grupos() as $grupo) {
            foreach ($grupo['fontes'] as $f) {
                $estado = (string) ($f['estado'] ?? 'manutencao');
                $out[$f['chave']] = [
                    'chave' => $f['chave'],
                    'nome' => (string) ($f['nome'] ?? $f['chave']),
                    'grupo' => (string) $grupo['label'],
                    'estado' => $estado,
                    'entrega' => $estado === 'disponivel' || ($estado === 'orcamento' && ($f['orcamento_disponivel'] ?? false)),
                ];
            }
        }

        return $out;
    }

    private function render(Request $request, string $view, array $data)
    {
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    private function logar(Request $request, string $acao, string $motivo, array $detalhe): void
    {
        AdminActionLog::create([
            'admin_user_id' => (int) Auth::id(),
            'target_user_id' => null,
            'acao' => $acao,
            'motivo' => $motivo,
            'detalhe' => $detalhe,
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
