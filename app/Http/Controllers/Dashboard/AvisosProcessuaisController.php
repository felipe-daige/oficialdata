<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoAlteracao;
use App\Models\ProcessoAvisoEntrega;
use App\Models\ProcessoAvisoPreferencia;
use App\Models\ProcessoAvisoRegra;
use App\Models\ProcessoMovimentacao;
use App\Models\ProcessoPasta;
use App\Services\Monitoramento\CategoriaAvisoProcessual;
use App\Services\Monitoramento\ConfiancaProcessual;
use App\Services\Monitoramento\ResolverRegraAvisoProcessual;
use App\Support\AccountContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AvisosProcessuaisController extends Controller
{
    public function index(Request $request, CategoriaAvisoProcessual $categorias, ResolverRegraAvisoProcessual $resolver, ConfiancaProcessual $confiancaService)
    {
        $contexto = app(AccountContext::class);
        abort_unless($contexto->permits('processos'), 403);
        if (! Schema::hasTable('processo_aviso_preferencias')) {
            return redirect()->route('app.configuracoes')->with('warning', 'Avisos personalizados em preparação.');
        }
        $usuario = $contexto->actor();
        $dono = $contexto->owner()->id;
        $preferencia = ProcessoAvisoPreferencia::firstOrNew(['user_id' => $usuario->id]);
        $busca = trim((string) $request->input('busca_alvo', ''));
        $processos = Processo::where('user_id', $dono)
            ->when($busca, fn ($q) => $q->where('numero_cnj', 'like', '%'.preg_replace('/\D/', '', $busca).'%'))
            ->orderByDesc('ultima_verificacao_em')->limit(100)->get();
        $clientes = Cliente::where('user_id', $dono)
            ->when($busca, fn ($q) => $q->where(fn ($q) => $q->where('nome', 'ilike', '%'.$busca.'%')
                ->orWhere('razao_social', 'ilike', '%'.$busca.'%')))
            ->orderBy('nome')->limit(100)->get();
        $pastas = ProcessoPasta::where('user_id', $dono)
            ->when($busca, fn ($q) => $q->where('nome', 'ilike', '%'.$busca.'%'))
            ->orderBy('nome')->limit(100)->get();
        $podeCriarTarefa = $contexto->permits('tarefas') && ! $contexto->isReadOnly();
        $escopo = $request->string('escopo', 'padrao')->toString();
        $escopoId = (int) $request->input('escopo_id', 0);
        if (! in_array($escopo, ['padrao', 'processo', 'cliente', 'pasta'], true)) {
            abort(422);
        }
        if ($escopo !== 'padrao') {
            if ($busca !== '' && $escopoId) {
                $naLista = match ($escopo) {
                    'processo' => $processos->contains('id', $escopoId),
                    'cliente' => $clientes->contains('id', $escopoId),
                    'pasta' => $pastas->contains('id', $escopoId),
                };
                if (! $naLista) {
                    $escopoId = 0;
                }
            }
            if ($escopoId === 0) {
                $escopoId = match ($escopo) {
                    'processo' => (int) ($processos->first()?->id ?? 0),
                    'cliente' => (int) ($clientes->first()?->id ?? 0),
                    'pasta' => (int) ($pastas->first()?->id ?? 0),
                };
            }
            if ($escopoId) {
                $this->validarEscopo($escopo, $escopoId, $dono);
            }
        } else {
            $escopoId = 0;
        }
        $regras = ProcessoAvisoRegra::where('user_id', $usuario->id)
            ->where('escopo', $escopo)->where('escopo_id', $escopoId)->get()
            ->keyBy(fn ($r) => $r->categoria.':'.$r->canal);
        $previa = collect();
        $conflitos = 0;
        $confianca = null;
        if ($escopo === 'processo' && $escopoId) {
            $processo = $processos->firstWhere('id', $escopoId) ?: Processo::where('user_id', $dono)->findOrFail($escopoId);
            $processo->load('pastas');
            $confianca = $confiancaService->de($processo);
        }
        $escopoQuery = fn ($q) => $q->where('user_id', $dono)
            ->when($escopo === 'processo', fn ($q) => $q->whereKey($escopoId))
            ->when($escopo === 'cliente', fn ($q) => $q->where('cliente_id', $escopoId))
            ->when($escopo === 'pasta', fn ($q) => $q->whereHas('pastas', fn ($p) => $p->whereKey($escopoId)));
        if ($escopo === 'padrao' || $escopoId) {
            $movs = ProcessoMovimentacao::whereHas('processo', $escopoQuery)
                ->where('historica', false)->where('tier', '!=', ProcessoMovimentacao::TIER_RUIDO)
                ->with('processo.pastas')->orderByDesc('detectada_em')->limit(30)->get();
            $alteracoes = ProcessoAlteracao::whereHas('processo', $escopoQuery)
                ->with('processo.pastas')->orderByDesc('detectada_em')->limit(15)->get();
            $regrasUsuario = ProcessoAvisoRegra::where('user_id', $usuario->id)->get();
            $previa = $movs->concat($alteracoes)->sortByDesc('detectada_em')->take(30)->values()
                ->map(function ($evento) use ($categorias, $resolver, $usuario, $preferencia, $regrasUsuario, &$conflitos) {
                    $mov = $evento instanceof ProcessoMovimentacao;
                    $categoria = $mov ? $categorias->daMovimentacao($evento) : 'demais_novidades';
                    $canais = ['sistema' => 'na Central'];
                    foreach (['email', 'whatsapp'] as $canal) {
                        $resolvida = $resolver->resolver($usuario, $evento->processo, $categoria, $canal, $regrasUsuario,
                            $mov ? $evento->tier : ($evento->severidade() === 'alta' ? 'CRITICO' : 'RELEVANTE'));
                        $frequencia = $resolvida['frequencia'];
                        if (! $preferencia->ativo || ($canal === 'email' && ! $usuario->alertas_monitoramento)
                            || ($canal === 'whatsapp' && (! $preferencia->whatsapp_optin || ! $usuario->whatsapp_avisos
                                || ! config('services.evolution.avisos_ativo')
                                || ! \App\Support\TelefoneBr::ehCelular(\App\Support\TelefoneBr::canonico($usuario->telefone))))) {
                            $frequencia = 'indisponível até ativar canal';
                        }
                        $canais[$canal] = $frequencia;
                        $conflitos += (int) $resolvida['conflito_pastas'];
                    }

                    return ['texto' => $mov ? $evento->texto : $evento->resumo(),
                        'data' => $mov ? $evento->data?->format('d/m/Y') : null,
                        'processo_id' => $evento->processo_id, 'categoria' => $categoria, 'canais' => $canais];
                });
        }
        $entregas = ProcessoAvisoEntrega::where('user_id', $usuario->id)
            ->selectRaw('canal, estado, count(*) as total')->groupBy('canal', 'estado')->get();
        $data = compact('preferencia', 'processos', 'clientes', 'pastas', 'escopo', 'escopoId', 'regras', 'previa', 'conflitos', 'entregas', 'busca', 'confianca', 'podeCriarTarefa');
        if ($request->ajax() || $request->wantsJson()) {
            return view('autenticado.processos.avisos', $data);
        }

        return view('autenticado.layouts.app', ['initialView' => 'autenticado.processos.avisos'] + $data);
    }

    public function preferencias(Request $request)
    {
        $contexto = app(AccountContext::class);
        abort_unless($contexto->permits('processos') && ! $contexto->isReadOnly(), 403);
        $dados = $request->validate([
            'ativo' => ['required', 'boolean'], 'whatsapp_optin' => ['required', 'boolean'],
            'diario_hora' => ['required', 'date_format:H:i'],
            'silencio_inicio' => ['nullable', 'date_format:H:i'],
            'silencio_fim' => ['nullable', 'date_format:H:i'],
        ]);
        abort_if((bool) ($dados['silencio_inicio'] ?? null) !== (bool) ($dados['silencio_fim'] ?? null), 422);
        ProcessoAvisoPreferencia::updateOrCreate(['user_id' => $contexto->actor()->id], $dados);

        return redirect()->route('app.processos.avisos')->with('success', 'Preferências salvas.');
    }

    public function regra(Request $request)
    {
        $contexto = app(AccountContext::class);
        abort_unless($contexto->permits('processos') && ! $contexto->isReadOnly(), 403);
        $dados = $request->validate([
            'escopo' => ['required', Rule::in(['padrao', 'processo', 'cliente', 'pasta'])],
            'escopo_id' => ['required', 'integer', 'min:0'],
            'regras' => ['required', 'array'],
            'regras.*' => ['required', 'array'],
            'regras.*.*' => ['required', Rule::in(array_merge(ResolverRegraAvisoProcessual::FREQUENCIAS, ['herdar']))],
        ]);
        $id = $dados['escopo'] === 'padrao' ? 0 : (int) $dados['escopo_id'];
        if ($dados['escopo'] !== 'padrao') {
            $this->validarEscopo($dados['escopo'], $id, $contexto->owner()->id);
        }
        DB::transaction(function () use ($dados, $id, $contexto) {
            foreach ($dados['regras'] as $categoria => $canais) {
                abort_unless(array_key_exists($categoria, CategoriaAvisoProcessual::ROTULOS), 422);
                foreach ($canais as $canal => $frequencia) {
                    abort_unless(in_array($canal, ResolverRegraAvisoProcessual::CANAIS, true), 422);
                    $chave = ['user_id' => $contexto->actor()->id, 'escopo' => $dados['escopo'],
                        'escopo_id' => $id, 'categoria' => $categoria, 'canal' => $canal];
                    if ($frequencia === 'herdar') {
                        ProcessoAvisoRegra::where($chave)->delete();
                    } else {
                        ProcessoAvisoRegra::updateOrCreate($chave, ['frequencia' => $frequencia]);
                    }
                }
            }
        });

        return redirect()->route('app.processos.avisos', ['escopo' => $dados['escopo'], 'escopo_id' => $id])
            ->with('success', 'Regra salva.');
    }

    private function validarEscopo(string $escopo, int $id, int $dono): void
    {
        abort_if($id < 1, 404);
        $classe = match ($escopo) {
            'processo' => Processo::class,
            'cliente' => Cliente::class,
            'pasta' => ProcessoPasta::class,
        };
        abort_unless($classe::where('user_id', $dono)->whereKey($id)->exists(), 404);
    }
}
