<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Entitlements\EntitlementService;
use App\Support\Documento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArquivoController extends Controller
{
    use RespondeAjax;

    private const VIEW = 'autenticado.arquivos.index';

    private const LAYOUT = 'autenticado.layouts.app';

    public function __construct(
        private ArquivoUsuarioService $arquivos,
        private EntitlementService $entitlements,
        private \App\Services\Subscription\AddonService $addons = new \App\Services\Subscription\AddonService,
    ) {}

    /** Números do add-on de espaço pra tela/modal (preço, pacotes atuais, pró-rata, saldo). */
    private function espacoAddonInfo(\App\Models\User $user): array
    {
        // Só o dono contrata add-on — membro não vê o card; evita queries de assinatura/saldo à toa.
        if (! app(\App\Support\AccountContext::class)->isOwner()) {
            return ['is_owner' => false, 'tem_assinatura' => false, 'pacotes' => 0, 'pacote_mb' => $this->addons->pacoteEspacoMb(), 'preco_mensal' => 0.0, 'fracao' => 1.0, 'saldo' => 0.0];
        }

        $owner = $user->accountOwner();
        $sub = $owner->subscription()
            ->where('status', \App\Models\AccountSubscription::STATUS_ATIVA)
            ->first();

        return [
            'is_owner' => true,
            'tem_assinatura' => (bool) $sub,
            'pacotes' => $sub ? (int) $sub->espaco_extra_pacotes : 0,
            'pacote_mb' => $this->addons->pacoteEspacoMb(),
            'preco_mensal' => $this->addons->precoPacoteEspacoReais(),
            'fracao' => $sub ? $this->addons->fracaoRestante($sub) : 1.0,
            'saldo' => app(\App\Services\SaldoService::class)->getBalance($owner),
        ];
    }

    /**
     * Contratar/reduzir pacotes de espaço adicional (add-on recorrente via saldo). Owner-only.
     * Sucesso → redireciona pra billing (/app/saldo, débito visível no histórico).
     */
    public function espaco(Request $request): RedirectResponse
    {
        $context = app(\App\Support\AccountContext::class);
        abort_unless($context->isOwner(), 403);

        $data = $request->validate([
            'espaco_extra_pacotes' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        try {
            $this->addons->definirEspacoExtraPacotes($request->user(), (int) $data['espaco_extra_pacotes']);
        } catch (\RuntimeException $e) {
            return redirect()->route('app.arquivos.index')->withErrors(['espaco_extra_pacotes' => $e->getMessage()]);
        }

        return redirect()->route('app.saldo')->with('success', 'Espaço adicional atualizado. O ajuste aparece no histórico de saldo.');
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $estudio = $request->boolean('estudio');
        if ($estudio) {
            $painel = app(EstudioController::class);
            $painel->conta();
        }
        $todos = $this->arquivos->listar($user);
        $resumo = $this->arquivos->resumo($user, $todos);
        $busca = trim((string) $request->query('q', ''));
        $origem = (string) $request->query('origem', 'todos');
        if (! in_array($origem, ['todos', 'upload', 'comprovante', 'relatorio'], true)) {
            $origem = 'todos';
        }

        // Relatório = um item (o PDF + comprovantes no retrátil). O resumo acima lê a lista plana:
        // a cota conta cada arquivo físico. Filtro e busca olham o item E o que está dentro dele.
        $agrupados = app(\App\Services\Arquivos\AgrupadorRelatorios::class)->agrupar((int) $user->id, $todos);
        if ($estudio) {
            $agrupados = app(\App\Services\Arquivos\AgrupadorConsultas::class)->agrupar($agrupados);
        }
        $casa = function (array $arquivo, callable $teste): bool {
            if (isset($arquivo['comprovantes'])) {
                return collect($arquivo['comprovantes'])->contains(fn (array $item) => $teste($item));
            }

            return $teste($arquivo)
                || collect($arquivo['relatorio']['filhos'] ?? [])->contains(fn (array $filho) => $teste($filho));
        };

        $filtrados = $agrupados
            ->when($origem !== 'todos', fn ($itens) => $itens->filter(fn (array $arquivo) => $casa(
                $arquivo,
                fn (array $a) => $a['origem'] === $origem,
            )))
            ->when($busca !== '', function ($itens) use ($busca, $casa, $estudio) {
                $termo = Str::ascii(Str::lower($busca));

                return $itens->filter(fn (array $arquivo) => $casa($arquivo, fn (array $a) => Str::contains(
                    Str::ascii(Str::lower(implode(' ', array_filter([
                        $a['nome'],
                        $a['extensao'],
                        $a['origem_label'],
                        $estudio ? ($a['origem_ref'] ?? null) : null,
                        $a['dono_documento'],
                        $a['dono_documento'] !== null ? Documento::normalizar($a['dono_documento']) : null,
                        $a['dono_nome'],
                    ])))),
                    $termo,
                )));
            })
            ->values();

        $porPagina = 20;
        $pagina = max(1, (int) $request->query('page', 1));
        if ($estudio) {
            $pagina = min($pagina, max(1, (int) ceil($filtrados->count() / $porPagina)));
        }
        $paginados = new LengthAwarePaginator(
            $filtrados->forPage($pagina, $porPagina)->values(),
            $filtrados->count(),
            $porPagina,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()],
        );
        $data = [
            'arquivos' => $paginados,
            'resumoArquivos' => $resumo,
            'buscaArquivos' => $busca,
            'origemArquivos' => $origem,
            'uploadMaximoMb' => (int) config('arquivos.upload_maximo_mb', 50),
            'uploadMaximoPorLote' => (int) config('arquivos.upload_maximo_por_lote', 10),
            'extensoesArquivos' => (array) config('arquivos.extensoes_permitidas', []),
        ];

        if ($estudio) {
            $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
            $marcas = [];
            foreach ($paginados as $arquivo) {
                $itens = $arquivo['comprovantes'] ?? [$arquivo, ...($arquivo['relatorio']['filhos'] ?? [])];
                foreach ($itens as $item) {
                    $fonte = $item['fonte'] ?? null;
                    if ($fonte && $item['origem'] === 'comprovante' && ! isset($marcas[$fonte])) {
                        $marca = $painel->marcaFonte($catalogo, $fonte);
                        if (! $marca['nome'] && in_array(config("advocacia.esferas.$fonte"), ['privada', 'bureau'], true)) {
                            $marca['nome'] = config("advocacia.esferas.$fonte") === 'bureau' ? 'Bureau de Crédito' : 'Fonte privada';
                        }
                        $marca['sigla'] = config("orgaos.siglas.$fonte");
                        $marcas[$fonte] = $marca;
                    }
                }
            }
            $data['marcas'] = $marcas;
            $data['totalAgrupados'] = $agrupados->count();
            $data['contagens'] = $agrupados->countBy('origem');
            // Um relatório pode conter comprovantes e aparecer nos dois filtros.
            foreach ($agrupados as $arquivo) {
                if (empty($arquivo['relatorio']['filhos'])) {
                    continue;
                }
                foreach (array_unique(array_column($arquivo['relatorio']['filhos'], 'origem')) as $tipo) {
                    if ($tipo !== $arquivo['origem']) {
                        $data['contagens']->put($tipo, $data['contagens']->get($tipo, 0) + 1);
                    }
                }
            }

            return response()->view('autenticado.investigacao.documentos', $data)
                ->header('Cache-Control', 'private, no-store');
        }

        $paginados->through($this->arquivos->comTipoMime(...));
        $data['planoArquivos'] = $this->entitlements->planFor($user);
        $data['espacoAddon'] = $this->espacoAddonInfo($user);

        if ($this->isAjaxRequest($request)) {
            return response(view(self::VIEW, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::LAYOUT, array_merge(['initialView' => self::VIEW], $data));
    }

    public function store(Request $request): RedirectResponse
    {
        $maximoMb = max(1, (int) config('arquivos.upload_maximo_mb', 50));
        $maximoLote = max(1, (int) config('arquivos.upload_maximo_por_lote', 10));
        $extensoes = implode(',', (array) config('arquivos.extensoes_permitidas', []));

        $validated = $request->validate([
            'arquivos' => ['required', 'array', 'min:1', "max:{$maximoLote}"],
            'arquivos.*' => ['required', 'file', 'max:'.($maximoMb * 1024), "mimes:{$extensoes}"],
        ], [
            'arquivos.required' => 'Selecione ao menos um arquivo.',
            'arquivos.max' => "Envie no máximo {$maximoLote} arquivos por vez.",
            'arquivos.*.max' => "Cada arquivo pode ter no máximo {$maximoMb} MB.",
            'arquivos.*.mimes' => 'Formato não permitido. Use PDF, XML, TXT, CSV, XLS, XLSX, ZIP, JPG ou PNG.',
        ]);

        $uploads = array_values(array_filter($validated['arquivos']));
        if ($uploads === []) {
            throw ValidationException::withMessages(['arquivos' => 'Selecione ao menos um arquivo válido.']);
        }

        $this->arquivos->armazenar($request->user(), $uploads);

        return redirect()->route('app.arquivos.index', $request->boolean('estudio') ? ['estudio' => 1] : [])->with(
            'success',
            count($uploads) === 1 ? 'Arquivo enviado com sucesso.' : count($uploads).' arquivos enviados com sucesso.',
        );
    }

    /**
     * Documento de cartório: a cópia sem os dados do requerente, como na tela da consulta e na API
     * (Felipe, 30/11/2026). O original segue guardado e nunca sai.
     */
    private function semRequerente(array $item, bool $preview): BinaryFileResponse
    {
        return app(\App\Services\Consultas\Cartorio\DocumentoSemRequerente::class)
            ->resposta(\Illuminate\Support\Facades\Storage::disk('local')->path($item['path']), false, $preview);
    }

    public function download(Request $request, string $arquivo): StreamedResponse|BinaryFileResponse
    {
        $item = $this->arquivos->localizar($request->user(), $arquivo);
        abort_if($item === null, 404, 'Arquivo não encontrado.');
        abort_unless($item['baixavel'], 404, 'O arquivo original desta importação não é retido pelo OficialData.');

        if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte((string) ($item['fonte'] ?? ''))) {
            return $this->semRequerente($item, false);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->download(
            $item['path'],
            $item['nome_download'],
        );
    }

    public function preview(Request $request, string $arquivo): BinaryFileResponse
    {
        $item = $this->arquivos->localizar($request->user(), $arquivo);
        abort_if($item === null, 404, 'Arquivo não encontrado.');
        abort_unless($item['previewavel'], 404, 'Este arquivo não possui visualização.');
        if (\App\Services\Consultas\Cartorio\DocumentoSemRequerente::aceitaFonte((string) ($item['fonte'] ?? ''))) {
            return $this->semRequerente($item, true);
        }

        // Fonte única com o preview do comprovante de consulta — inclusive o `Range` que o
        // visualizador de PDF do iOS exige (sem ele o preview abre em branco no iPhone).
        $preview = $this->arquivos->previewResponse($item['path'], $item['nome_download'], $item['extensao']);
        abort_if($preview === null, 404, 'Este formato não possui visualização.');

        return $preview;
    }

    public function destroy(Request $request, string $arquivo): RedirectResponse
    {
        $item = $this->arquivos->localizar($request->user(), $arquivo);
        abort_if($item === null, 404, 'Arquivo não encontrado.');
        abort_unless($item['pode_excluir'], 403, 'Este item não pode ser excluído por esta tela.');

        // O ator é quem clicou, não o dono da conta — é o que a lápide grava. Em conta com equipe,
        // `$request->user()` já é o colaborador; o fallback cobre o contexto sem AccountContext.
        if (! $this->arquivos->excluir($request->user(), $arquivo, $request->user())) {
            return redirect()->route('app.arquivos.index', $request->boolean('estudio') ? ['estudio' => 1] : [])->with('error', 'Não foi possível excluir o arquivo.');
        }

        return redirect()->route('app.arquivos.index', $request->boolean('estudio') ? ['estudio' => 1] : [])->with('success', 'Arquivo excluído com sucesso.');
    }
}
