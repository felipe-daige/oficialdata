<?php

namespace App\Http\Controllers\Dashboard;

use App\Mail\SupportTicket;
use App\Models\ConsultaLote;
use App\Models\SuporteAtendimento;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Support\AccountContext;
use App\Support\HoraBr;
use App\Support\LogoMiniatura;
use App\Support\Marca;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AtendimentoController
{
    private const TIPOS = [
        'duvida' => 'Dúvida', 'problema_tecnico' => 'Problema', 'cobranca' => 'Cobrança', 'sugestao' => 'Sugestão',
    ];

    public const ANEXO = ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,webp', 'extensions:pdf,png,jpg,jpeg,webp'];

    public function index(Request $request, CatalogoFontesAvulsas $catalogo): JsonResponse|View|Response
    {
        $admin = $request->routeIs('app.admin.atendimentos.*');
        if ($admin && ! $request->wantsJson()) {
            // Página inteira do admin novo, fora do SPA.
            return $request->ajax() ? response()->noContent(409) : $this->tela($request);
        }
        $query = SuporteAtendimento::query();
        if (! $admin) {
            $query->where('user_id', $this->ator($request)->id);
        }
        $resolvidos = $request->boolean('resolvidos');
        // A fila de Hoje: só quem espera a equipe, com o mais antigo em cima.
        $esperando = $admin && $request->boolean('esperando');
        if ($esperando) {
            $this->comEspera($query)->where('status', SuporteAtendimento::EM_ANDAMENTO)->orderBy('espera_desde')->orderBy('id');
        } else {
            $query->where('status', $resolvidos ? '=' : '<>', SuporteAtendimento::RESOLVIDO)
                ->when($admin && ! $resolvidos, fn ($q) => $q->orderByRaw("status = 'em_andamento' DESC"))
                ->latest('updated_at')->orderByDesc('id');
        }
        $itens = $query->paginate(15);
        $contas = $admin ? User::whereIn('id', $itens->pluck('titular_id')->unique())
            ->get(['id', 'name', 'sobrenome'])->keyBy('id') : collect();
        $lotes = ConsultaLote::whereIn('id', $itens->pluck('consulta_lote_id')->filter()->unique())
            ->get(['id', 'fontes_selecionadas'])->keyBy('id');

        return response()->json([
            'itens' => $itens->getCollection()->map(function (SuporteAtendimento $item) use ($catalogo, $lotes, $contas) {
                $fontes = $lotes->get($item->consulta_lote_id)?->fontes_selecionadas ?? [];
                $fonte = count($fontes) === 1 ? reset($fontes) : null;
                $marca = is_string($fonte) ? $catalogo->marcaOrgao($fonte) : [];
                $logo = LogoMiniatura::caminho($marca['logo'] ?? null);

                return [
                    ...$this->resumo($item), 'logo' => $logo ? '/'.ltrim($logo, '/') : null, 'orgao' => $marca['nome'] ?? null,
                    'conta' => $this->nome($contas->get($item->titular_id)),
                    'espera' => $this->espera($item->espera_desde),
                ];
            }),
            'total' => $itens->total(),
            'pagina' => $itens->currentPage(),
            'ultima' => $itens->lastPage(),
            'email' => Marca::emailSuporte(),
            'whatsapp' => config('support.whatsapp_url'),
            'telefone' => config('support.telefone'),
            'respondemos' => $admin ? 0 : SuporteAtendimento::where('user_id', $this->ator($request)->id)
                ->where('status', SuporteAtendimento::RESPONDEMOS)->count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Lista completa do admin: quem espera a equipe fica em cima, o mais antigo primeiro. */
    private function tela(Request $request): View
    {
        $situacoes = [
            SuporteAtendimento::EM_ANDAMENTO => 'Em Andamento', SuporteAtendimento::RESPONDEMOS => 'Respondemos',
            SuporteAtendimento::RESOLVIDO => 'Resolvido', 'todos' => 'Todos',
        ];
        $situacao = $request->query('situacao');
        $situacao = is_string($situacao) && isset($situacoes[$situacao]) ? $situacao : SuporteAtendimento::EM_ANDAMENTO;
        $busca = is_string($request->query('q')) ? trim(mb_substr(trim($request->query('q')), 0, 120)) : '';

        $base = SuporteAtendimento::query();
        if ($busca !== '') {
            $termo = '%'.addcslashes($busca, '%_\\').'%';
            $numero = preg_match('/^(?:n[º°o.]*\s*|#\s*)?(\d{1,18})$/iu', $busca, $achado) ? (int) $achado[1] : null;
            $pessoas = User::query()->select('id')->where(fn ($q) => $q->where('email', 'ilike', $termo)
                ->orWhereRaw("concat_ws(' ', name, sobrenome) ilike ?", [$termo]));
            $base->where(fn ($q) => $q->where('assunto', 'ilike', $termo)
                ->orWhereIn('user_id', $pessoas)->orWhereIn('titular_id', clone $pessoas)
                ->when($numero !== null, fn ($n) => $n->orWhere('id', $numero)));
        }
        $contagens = (clone $base)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $lista = $this->comEspera($base)
            ->when($situacao !== 'todos', fn ($q) => $q->where('status', $situacao))
            // Só quem está Em Andamento tem espera: eles sobem, o mais antigo primeiro.
            ->orderByRaw('espera_desde asc nulls last')
            ->latest('updated_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();
        $contas = User::whereIn('id', $lista->pluck('titular_id')->unique())->get(['id', 'name', 'sobrenome'])->keyBy('id');

        return view('admin.atendimentos', [
            'aba' => 'hoje',
            'busca' => $busca,
            'situacao' => $situacao,
            'lista' => $lista,
            'linhas' => $lista->getCollection()->map(fn (SuporteAtendimento $item) => [
                'id' => $item->id,
                'assunto' => $item->assunto,
                'conta' => $this->nome($contas->get($item->titular_id)),
                'data' => HoraBr::de($item->created_at, 'd/m/Y'),
                'status' => $item->status,
                'espera' => $item->status === SuporteAtendimento::EM_ANDAMENTO ? $this->espera($item->espera_desde) : null,
            ]),
            'filtros' => collect($situacoes)->map(fn (string $rotulo, string $chave) => [
                'rotulo' => $rotulo,
                'contagem' => (int) ($chave === 'todos' ? $contagens->sum() : $contagens->get($chave, 0)),
                'atual' => $chave === $situacao,
                'href' => route('app.admin.atendimentos.index', array_filter(['situacao' => $chave, 'q' => $busca], fn ($v) => $v !== '')),
            ])->values(),
        ]);
    }

    /** `espera_desde`: a primeira mensagem do cliente depois da última resposta da equipe. */
    private function comEspera(Builder $query): Builder
    {
        return $query->select('suporte_atendimentos.*')->selectRaw('(select min(m.created_at) from suporte_mensagens m
            where suporte_atendimentos.status = \'em_andamento\' and m.atendimento_id = suporte_atendimentos.id
            and m.id > coalesce((select max(e.id) from suporte_mensagens e where e.atendimento_id = suporte_atendimentos.id and e.equipe), 0)) as espera_desde');
    }

    public function abrir(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'categoria' => ['required', 'in:duvida,problema_tecnico,cobranca,sugestao'],
            'assunto' => ['required', 'string', 'max:150'],
            'mensagem' => ['required', 'string', 'max:2000'],
            'consulta_lote_id' => ['nullable', 'integer'],
            'contexto' => ['nullable', 'string', 'max:120'],
            'anexo' => self::ANEXO,
        ]);

        return response()->json($this->detalhe($request, $this->criar($request, $dados)), 201)
            ->header('Cache-Control', 'private, no-store');
    }

    /** Também recebe o formulário legado, que mantém a confirmação e o destino próprios. */
    public function criar(Request $request, array $dados): SuporteAtendimento
    {
        $ator = $this->ator($request);
        $titular = app(AccountContext::class)->owner();
        $consulta = $dados['consulta_lote_id'] ?? null;
        if ($consulta !== null && ! ConsultaLote::where('user_id', $titular->id)->whereKey($consulta)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['consulta_lote_id' => 'Consulta não encontrada na sua conta.']);
        }
        $atendimento = $this->comAnexo($request->file('anexo'), function (array $anexo) use ($ator, $titular, $consulta, $dados) {
            $item = SuporteAtendimento::create([
                'user_id' => $ator->id, 'titular_id' => $titular->id, 'consulta_lote_id' => $consulta,
                'categoria' => $dados['categoria'], 'assunto' => $dados['assunto'], 'status' => SuporteAtendimento::EM_ANDAMENTO,
            ]);
            $item->mensagens()->create(['autor_id' => $ator->id, 'texto' => $dados['mensagem']] + $anexo);

            return $item;
        });
        $this->avisar($atendimento, $ator, false, $dados + [
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
        ]);

        return $atendimento;
    }

    public function show(Request $request, SuporteAtendimento $atendimento): JsonResponse
    {
        $this->autorizar($request, $atendimento);

        return response()->json($this->detalhe($request, $atendimento))->header('Cache-Control', 'private, no-store');
    }

    public function responder(Request $request, SuporteAtendimento $atendimento): JsonResponse
    {
        $this->autorizar($request, $atendimento);
        $dados = $request->validate(['mensagem' => ['required', 'string', 'max:2000'], 'anexo' => self::ANEXO]);
        $admin = $request->routeIs('app.admin.atendimentos.*');
        $autor = $this->ator($request);
        $item = $this->comAnexo($request->file('anexo'), function (array $anexo) use ($atendimento, $admin, $autor, $dados) {
            $item = SuporteAtendimento::lockForUpdate()->findOrFail($atendimento->id);
            abort_if($item->status === SuporteAtendimento::RESOLVIDO, 409, 'Este atendimento já foi resolvido.');
            $item->mensagens()->create([
                'autor_id' => $autor->id, 'equipe' => $admin, 'texto' => $dados['mensagem'],
            ] + $anexo);
            $item->status = $admin ? SuporteAtendimento::RESPONDEMOS : SuporteAtendimento::EM_ANDAMENTO;
            $item->updated_at = now();
            $item->save();

            return $item;
        });

        $this->avisar($item, $autor, $admin, $dados);

        return response()->json($this->detalhe($request, $item))->header('Cache-Control', 'private, no-store');
    }

    public function resolver(Request $request, SuporteAtendimento $atendimento): JsonResponse
    {
        $this->autorizar($request, $atendimento);
        if ($atendimento->status !== SuporteAtendimento::RESOLVIDO) {
            $atendimento->update([
                'status' => SuporteAtendimento::RESOLVIDO,
                'resolvido_por' => $this->ator($request)->id,
                'resolvido_em' => now(),
            ]);
        }

        return response()->json($this->detalhe($request, $atendimento))->header('Cache-Control', 'private, no-store');
    }

    public function anexo(Request $request, SuporteAtendimento $atendimento, int $mensagem): StreamedResponse
    {
        $this->autorizar($request, $atendimento);
        $item = $atendimento->mensagens()->findOrFail($mensagem);
        $disco = Storage::disk('local');
        abort_unless($item->anexo && $disco->exists($item->anexo), 404);

        return $disco->download($item->anexo, $item->anexo_nome, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ator(Request $request): User
    {
        return app(AccountContext::class)->actor();
    }

    private function autorizar(Request $request, SuporteAtendimento $item): void
    {
        abort_unless($request->routeIs('app.admin.atendimentos.*') || $item->user_id === $this->ator($request)->id, 404);
    }

    private function resumo(SuporteAtendimento $item): array
    {
        return [
            'id' => $item->id, 'assunto' => $item->assunto, 'status' => $item->status,
            'data' => HoraBr::de($item->created_at, 'd/m/Y'),
            'tipo' => self::TIPOS[$item->categoria] ?? $item->categoria,
        ];
    }

    private function nome(?User $pessoa): ?string
    {
        return $pessoa ? trim($pessoa->name.' '.$pessoa->sobrenome) : null;
    }

    /** "hoje às 10:12", no relógio de São Paulo. */
    private function quando(?DateTimeInterface $data): ?string
    {
        if (! $data) {
            return null;
        }
        $local = CarbonImmutable::instance($data)->setTimezone(HoraBr::FUSO);
        $hoje = CarbonImmutable::now(HoraBr::FUSO);
        $dia = match (true) {
            $local->isSameDay($hoje) => 'hoje',
            $local->isSameDay($hoje->subDay()) => 'ontem',
            default => $local->format($local->year === $hoje->year ? 'd/m' : 'd/m/Y'),
        };

        return $dia.' às '.$local->format('H:i');
    }

    private function espera(?string $desde): ?string
    {
        if (! $desde) {
            return null;
        }
        $minutos = max(1, (int) CarbonImmutable::parse($desde, 'UTC')->diffInMinutes(now()));
        $dias = intdiv($minutos, 1440);

        return 'Esperando há '.match (true) {
            $minutos < 60 => $minutos.' min',
            $dias < 1 => intdiv($minutos, 60).' h',
            default => $dias.($dias === 1 ? ' dia' : ' dias'),
        };
    }

    private function detalhe(Request $request, SuporteAtendimento $item): array
    {
        $admin = $request->routeIs('app.admin.atendimentos.*');
        $prefixo = match (true) {
            $admin => 'app.admin.atendimentos.',
            $request->routeIs('portal.api.*') => 'portal.api.atendimentos.',
            default => 'app.atendimentos.',
        };

        $titular = $admin ? User::find($item->titular_id) : null;
        $mensagens = $item->mensagens()->orderBy('id')->get();
        // Nomes só para a equipe: ela precisa saber quem fala sem sair da conversa.
        $autores = $admin ? User::whereIn('id', $mensagens->pluck('autor_id')->push($item->resolvido_por)->filter()->unique())
            ->get(['id', 'name', 'sobrenome'])->keyBy('id') : collect();

        return $this->resumo($item) + [
            'aberto' => $this->quando($item->created_at),
            'conta' => $this->nome($titular),
            'plano' => $titular ? app(EntitlementService::class)->planFor($titular)->nome : null,
            'consulta' => $item->consulta_lote_id,
            'ficha' => $admin ? route('app.admin.cliente', $item->titular_id) : null,
            'consulta_url' => $admin && $item->consulta_lote_id ? route('app.admin.consultas', ['lote' => $item->consulta_lote_id]) : null,
            'resolvido_em' => $this->quando($item->resolvido_em),
            // O cliente só resolve o próprio atendimento; o resto foi a equipe.
            'resolvido_por' => match (true) {
                $item->resolvido_por === null => null,
                $admin => $autores->get($item->resolvido_por)?->name,
                $item->resolvido_por === $item->user_id => 'Você',
                default => 'Suporte OficialData',
            },
            'mensagens' => $mensagens->map(fn ($m) => [
                'autor' => $m->equipe ? $autores->get($m->autor_id)?->name : $this->nome($autores->get($m->autor_id)),
                'equipe' => $m->equipe, 'texto' => $m->texto, 'hora' => $this->quando($m->created_at),
                'anexo_nome' => $m->anexo_nome,
                'anexo_url' => $m->anexo ? route($prefixo.'anexo', [$item->id, $m->id], false) : null,
            ]),
        ];
    }

    private function comAnexo(?UploadedFile $arquivo, callable $salvar): SuporteAtendimento
    {
        $caminho = $arquivo?->store('suporte', 'local');
        abort_if($arquivo && ! $caminho, 503, 'Não foi possível guardar o anexo.');
        $nome = $arquivo ? Str::limit(basename(str_replace('\\', '/', $arquivo->getClientOriginalName())), 200, '') : null;
        try {
            return DB::transaction(fn () => $salvar(['anexo' => $caminho, 'anexo_nome' => $nome]));
        } catch (Throwable $e) {
            if ($caminho) {
                Storage::disk('local')->delete($caminho);
            }
            throw $e;
        }
    }

    private function avisar(SuporteAtendimento $item, User $autor, bool $admin, array $dados): void
    {
        $destino = $admin ? User::find($item->user_id)?->email : Marca::emailSuporte();
        if ($destino) {
            try {
                Mail::to($destino)->queue((new SupportTicket($autor, [
                    'assunto' => '#'.$item->id.' '.$item->assunto,
                    'categoria' => $item->categoria,
                    'mensagem' => $admin ? 'O suporte respondeu ao seu atendimento. Abra o Suporte da sua conta para ler e responder.' : $dados['mensagem'],
                    'enviado_em' => now(),
                    'ip' => $dados['ip'] ?? null,
                    'user_agent' => $dados['user_agent'] ?? null,
                    'resposta' => $admin,
                    'url_atendimento' => $admin ? route('app.suporte.index', ['atendimento' => $item->id]) : route('app.admin.index', ['fila' => 'atendimentos']),
                    'url_origem' => $dados['url_origem'] ?? null,
                    'contexto' => $dados['contexto'] ?? null,
                    'mensagem_erro' => $dados['mensagem_erro'] ?? null,
                ]))->afterCommit());
            } catch (Throwable $erro) {
                // A conversa já foi salva. Falha na fila não deve repetir a mensagem.
                report($erro);
            }
        }
    }
}
