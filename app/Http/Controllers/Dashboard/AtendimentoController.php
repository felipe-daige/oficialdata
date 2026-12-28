<?php

namespace App\Http\Controllers\Dashboard;

use App\Mail\SupportTicket;
use App\Models\ConsultaLote;
use App\Models\SuporteAtendimento;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Support\AccountContext;
use App\Support\LogoMiniatura;
use App\Support\Marca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AtendimentoController
{
    public const ANEXO = ['nullable', 'file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,webp', 'extensions:pdf,png,jpg,jpeg,webp'];

    public function index(Request $request, CatalogoFontesAvulsas $catalogo): JsonResponse
    {
        $admin = $request->routeIs('app.admin.atendimentos.*');
        $query = SuporteAtendimento::query();
        if (! $admin) {
            $query->where('user_id', $this->ator($request)->id);
        }
        $resolvidos = $request->boolean('resolvidos');
        $itens = $query->where('status', $resolvidos ? '=' : '<>', SuporteAtendimento::RESOLVIDO)
            ->when($admin && ! $resolvidos, fn ($q) => $q->orderByRaw("status = 'em_andamento' DESC"))
            ->latest('updated_at')->orderByDesc('id')->paginate(15);
        $lotes = ConsultaLote::whereIn('id', $itens->pluck('consulta_lote_id')->filter()->unique())
            ->get(['id', 'fontes_selecionadas'])->keyBy('id');

        return response()->json([
            'itens' => $itens->getCollection()->map(function (SuporteAtendimento $item) use ($catalogo, $lotes) {
                $fontes = $lotes->get($item->consulta_lote_id)?->fontes_selecionadas ?? [];
                $fonte = count($fontes) === 1 ? reset($fontes) : null;
                $marca = is_string($fonte) ? $catalogo->marcaOrgao($fonte) : [];
                $logo = LogoMiniatura::caminho($marca['logo'] ?? null);

                return [...$this->resumo($item), 'logo' => $logo ? '/'.ltrim($logo, '/') : null, 'orgao' => $marca['nome'] ?? null];
            }),
            'pagina' => $itens->currentPage(),
            'ultima' => $itens->lastPage(),
            'email' => Marca::emailSuporte(),
            'whatsapp' => config('support.whatsapp_url'),
            'telefone' => config('support.telefone'),
            'respondemos' => $admin ? 0 : SuporteAtendimento::where('user_id', $this->ator($request)->id)
                ->where('status', SuporteAtendimento::RESPONDEMOS)->count(),
        ])->header('Cache-Control', 'private, no-store');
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
        $atendimento->update(['status' => SuporteAtendimento::RESOLVIDO]);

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
            'id' => $item->id, 'assunto' => $item->assunto, 'status' => $item->status, 'data' => $item->created_at?->format('d/m/Y'),
        ];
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
        $autores = $admin ? User::whereIn('id', $mensagens->pluck('autor_id')->filter()->unique())
            ->get(['id', 'name', 'sobrenome'])->keyBy('id') : collect();
        $nome = fn (?User $u) => $u ? trim($u->name.' '.$u->sobrenome) : null;

        return $this->resumo($item) + [
            'conta' => $nome($titular),
            'plano' => $titular ? app(EntitlementService::class)->planFor($titular)->nome : null,
            'consulta' => $item->consulta_lote_id,
            'ficha' => $admin ? route('app.admin.cliente', $item->titular_id) : null,
            'consulta_url' => $admin && $item->consulta_lote_id ? route('app.admin.consultas', ['lote' => $item->consulta_lote_id]) : null,
            'mensagens' => $mensagens->map(fn ($m) => [
                'autor' => $nome($autores->get($m->autor_id)),
                'equipe' => $m->equipe, 'texto' => $m->texto, 'hora' => $m->created_at?->format('d/m/Y H:i'),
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
