<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Investigacao;
use App\Models\MatriculaLeitura;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Cartorio\LeituraMatriculaService;
use App\Services\Investigacao\AcervoInvestigativo;
use App\Support\AccountContext;
use App\Support\PdfReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Leitura da matrícula por IA (docs/produtos/leitura-matricula.md §6).
 *
 * `store` COBRA (uma vez por documento na conta) e despacha o job; `show` devolve o card (AJAX,
 * para o polling) ou a página; `pdf` renderiza a leitura. Gate de produto: só admin enquanto
 * `cartorio.leitura_matricula.liberado_para = admin`.
 */
class MatriculaLeituraController extends Controller
{
    use RespondeAjax;

    public function __construct(private LeituraMatriculaService $servico) {}

    public function store(Request $request, AcervoInvestigativo $acervo): JsonResponse
    {
        abort_unless(LeituraMatriculaService::liberadoPara($this->ator()), 403);
        $dados = $request->validate(['consulta_resultado_id' => ['required', 'integer'], 'caso_id' => ['nullable', 'integer', 'min:1']]);
        $caso = filled($dados['caso_id'] ?? null)
            ? Investigacao::where('user_id', app(AccountContext::class)->owner()->id)->findOrFail($dados['caso_id'])
            : null;

        try {
            $leitura = $this->servico->pedir($this->ator(), (int) $dados['consulta_resultado_id'], 'resultado');
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 402) {
                return response()->json([
                    'success' => false,
                    'message' => 'Saldo insuficiente para a leitura (R$ '.number_format(LeituraMatriculaService::preco(), 2, ',', '.').').',
                    'recarga_url' => route('app.saldo'),
                ], 402);
            }

            throw $e;
        }

        if ($caso !== null) {
            $this->vincularAoCaso($acervo, $caso, (int) $dados['consulta_resultado_id']);
        }

        return response()->json([
            'success' => true,
            'leitura' => $this->paraTela($leitura),
            'html' => view('autenticado.consulta.partials._leitura-matricula', ['leitura' => $leitura])->render(),
        ]);
    }

    private function vincularAoCaso(AcervoInvestigativo $acervo, Investigacao $caso, int $resultado): void
    {
        try {
            // A leitura entra no caso pela pessoa dona da matrícula consultada. Sem ela no caso, nada é
            // atribuído: pôr a origem na raiz faria a matrícula de outra pessoa aparecer como dela.
            $pessoa = DB::table('investigacao_pessoa as ip')->join('pessoas as p', 'p.id', '=', 'ip.pessoa_id')
                ->join('consulta_resultados as r', fn ($j) => $j->where('r.id', $resultado)
                    ->whereRaw("upper(regexp_replace(r.alvo_documento, '[^0-9A-Za-z]', '', 'g')) = upper(regexp_replace(p.documento, '[^0-9A-Za-z]', '', 'g'))"))
                ->where(['ip.user_id' => $caso->user_id, 'ip.investigacao_id' => $caso->id])
                ->value('ip.pessoa_id');
            if ($pessoa !== null) {
                DB::table('pessoa_origens')->insertOrIgnore($acervo->origem($caso->user_id, $pessoa, 'resultado',
                    (string) $resultado, 'registradores_matricula', 'Matrícula Lida', $caso->id, null));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function show(Request $request, MatriculaLeitura $leitura)
    {
        $this->autorizar($leitura);

        // Polling do card pede JSON; a navegação do SPA pede o fragmento HTML.
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'leitura' => $this->paraTela($leitura),
                'html' => view('autenticado.consulta.partials._leitura-matricula', ['leitura' => $leitura])->render(),
            ]);
        }

        if ($this->isAjaxRequest($request)) {
            return response(view('autenticado.matricula.leitura', ['leitura' => $leitura])->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', ['initialView' => 'autenticado.matricula.leitura', 'leitura' => $leitura]);
    }

    public function pdf(MatriculaLeitura $leitura)
    {
        $this->autorizar($leitura);
        abort_unless($leitura->concluida(), 404);

        $dados = self::dadosPdf($leitura);

        return PdfReport::render('reports.matricula.leitura', $dados)
            ->download('leitura-matricula-'.($leitura->numeroMatricula() ? preg_replace('/\D/', '', $leitura->numeroMatricula()) : $leitura->id).'.pdf');
    }

    /** @return array<string,mixed> */
    public static function dadosPdf(MatriculaLeitura $leitura): array
    {
        return [
            'leitura' => $leitura,
            'dados' => (array) $leitura->leitura,
            'alertas' => (array) $leitura->alertas,
            'visualizacao' => self::ehVisualizacao($leitura),
            'hashDoc' => PdfReport::hashDocumento('matricula', $leitura->id, $leitura->arquivo_sha256),
            'emitidoEm' => \App\Support\HoraBr::agora(),
        ];
    }

    public static function ehVisualizacao(MatriculaLeitura $leitura): bool
    {
        // Pela fonte do resultado; sem resultado (acervo), pelo nome que o arquivador deu ao PDF.
        $documento = $leitura->resultado !== null ? LeituraMatriculaService::documentoDoResultado($leitura->resultado) : null;
        if ($documento !== null && $documento['path'] === $leitura->arquivo_path) {
            return in_array($documento['fonte'], ['registradores_matricula', 'registradores_matricula_direta'], true);
        }

        return ! str_contains(mb_strtolower(pathinfo($leitura->arquivo_path, PATHINFO_FILENAME)), 'certidao');
    }

    /** @return array<string,mixed> */
    private function paraTela(MatriculaLeitura $leitura): array
    {
        return [
            'id' => $leitura->id,
            'status' => $leitura->status,
            'em_andamento' => $leitura->emAndamento(),
            'url' => route('app.matricula.leituras.show', $leitura),
        ] + self::espera($leitura);
    }

    /**
     * O que o cartão de espera mostra. Só etapas que existem de verdade: a fila e a leitura pela
     * IA (a conferência dos números leva milissegundos e não teria como aparecer). A IA não diz
     * percentual, então a barra fica indeterminada e o tempo vem da estimativa MEDIDA por página.
     *
     * @return array<string,mixed>
     */
    public static function espera(MatriculaLeitura $leitura): array
    {
        if (! $leitura->emAndamento()) {
            return [];
        }
        $paginas = app(\App\Services\Cartorio\LeituraMatricula::class)->paginasDoArquivo((string) $leitura->arquivo_path);
        $estimado = \App\Services\Cartorio\LeituraMatricula::segundosEstimados($paginas);
        $lendo = $leitura->status === MatriculaLeitura::STATUS_PROCESSANDO;
        $desde = $lendo ? $leitura->updated_at : $leitura->created_at;
        $decorridos = $desde !== null ? max(0, (int) $desde->diffInSeconds(now(), true)) : 0;
        $pags = $paginas !== null ? $paginas.' '.($paginas === 1 ? 'página' : 'páginas') : 'a matrícula';

        return [
            'etapa' => $lendo ? 2 : 1,
            'etapas' => 2,
            'frase' => $lendo ? "Lendo {$pags} com IA…" : 'Na fila para leitura…',
            'detalhe' => $lendo
                ? ($decorridos <= $estimado
                    ? 'Costuma levar cerca de '.$estimado.' s. Depois conferimos cada número e nome no trecho do documento.'
                    : 'Está levando mais que o normal. Pode sair desta página: a leitura continua e aparece aqui quando terminar.')
                : 'Começa em instantes.',
            'estimado_s' => $estimado,
            'decorridos_s' => $decorridos,
        ];
    }

    private function autorizar(MatriculaLeitura $leitura): void
    {
        abort_unless(LeituraMatriculaService::liberadoPara($this->ator()), 403);
        $conta = (int) app(AccountService::class)->ensureForOwner($this->owner())->account_id;
        abort_unless((int) $leitura->account_id === $conta, 404);
    }

    private function owner(): User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->owner()
            : Auth::user()->accountOwner();
    }

    private function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
