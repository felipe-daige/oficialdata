<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\RadarDistribuicao;
use App\Services\Monitoramento\RadarDistribuicaoService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Radar de distribuição: processo novo do eproc do TJSP por tema e região. Só admin na fase de
 * teste — para quem não é, a tela não existe (404), igual ao card "em breve" da API.
 * Doc: docs/produtos/monitoramento-processos/radar-distribuicao.md
 */
class RadarDistribuicaoController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private RadarDistribuicaoService $radar) {}

    public function index(Request $request)
    {
        $this->exigirAcesso($request);

        $radares = RadarDistribuicao::query()->where('user_id', $request->user()->id)
            ->withCount('achados')->withMax('achados', 'achado_em')->orderByDesc('id')->get();

        return $this->pagina($request, 'autenticado.processos.radar', [
            'radares' => $radares,
            'opcoes' => $this->radar->opcoes(),
        ]);
    }

    public function store(Request $request)
    {
        $this->exigirAcesso($request);
        $opcoes = $this->radar->opcoes();

        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'classes' => ['required', 'array', 'min:1', 'max:30'],
            'classes.*' => ['string', 'max:255'],
            'assuntos' => ['nullable', 'array', 'max:50'],
            'assuntos.*' => ['string', 'max:255'],
            'localidades' => ['nullable', 'array', 'max:100'],
            'localidades.*' => ['string', 'max:255'],
            'orgao_contem' => ['nullable', 'string', 'max:120'],
            'graus' => ['nullable', 'array'],
            'graus.*' => ['integer', Rule::in([1, 2])],
        ], [
            'classes.required' => 'Escolha ao menos uma classe: é ela que define o tema do radar.',
        ]);

        // Valor fora do índice nunca casaria: avisa em vez de criar um radar que fica mudo.
        $desconhecidos = array_merge(
            array_diff($dados['classes'], $opcoes['classes']),
            array_diff($dados['assuntos'] ?? [], $opcoes['assuntos']),
            array_diff($dados['localidades'] ?? [], $opcoes['localidades']),
        );

        if ($opcoes['classes'] !== [] && $desconhecidos !== []) {
            return back()->withInput()->withErrors(['classes' => 'Valor fora do índice: '.implode(', ', array_slice($desconhecidos, 0, 3)).'.']);
        }

        $radar = RadarDistribuicao::create([
            'user_id' => $request->user()->id,
            'nome' => $dados['nome'],
            'tribunal' => '8.26',
            'classes' => array_values($dados['classes']),
            'assuntos' => array_values($dados['assuntos'] ?? []) ?: null,
            'localidades' => array_values($dados['localidades'] ?? []) ?: null,
            'orgao_contem' => filled($dados['orgao_contem'] ?? null) ? trim($dados['orgao_contem']) : null,
            'graus' => array_values(array_map('intval', $dados['graus'] ?? [1])) ?: [1],
            'ativo' => true,
            'desde' => now(),
        ]);

        return redirect()->route('app.processos.radar.show', $radar->id)
            ->with('ok', 'Radar criado. A partir de agora, todo processo novo que bater com ele chega por e-mail.');
    }

    public function show(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);

        $achados = $radar->achados()->with('distribuicao.partes')->orderByDesc('achado_em')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return $this->pagina($request, 'autenticado.processos.radar-show', [
            'radar' => $radar,
            'achados' => $achados,
            'previa' => $this->radar->previa($radar->filtros(), 30, 100, $radar->tribunal),
        ]);
    }

    public function csv(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);

        return response()->streamDownload(function () use ($radar) {
            $out = fopen('php://output', 'w');
            // BOM: o Excel em pt-BR só lê acento em CSV UTF-8 com ele.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Número', 'Grau', 'Distribuído em', 'Classe', 'Assunto', 'Localidade', 'Órgão', 'Polo ativo', 'Polo passivo', 'Achado em'], ';');

            $radar->achados()->with('distribuicao.partes')->orderBy('id')->chunk(500, function ($achados) use ($out) {
                foreach ($achados as $a) {
                    $l = RadarDistribuicaoService::linha($a->distribuicao);
                    fputcsv($out, [$l['numero'], $l['grau'], $l['distribuido_em'], $l['classe'], $l['assunto'], $l['localidade'], $l['orgao'], $l['ativo'], $l['passivo'],
                        $a->achado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i')], ';');
                }
            });

            fclose($out);
        }, 'radar-'.$radar->id.'-'.now('America/Sao_Paulo')->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function alternar(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);
        $radar->update(['ativo' => ! $radar->ativo]);

        return back()->with('ok', $radar->ativo ? 'Radar reativado.' : 'Radar pausado: nada novo chega até reativar.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->doUsuario($request, $id)->delete();

        return redirect()->route('app.processos.radar.index')->with('ok', 'Radar excluído.');
    }

    private function exigirAcesso(Request $request): void
    {
        abort_unless(RadarDistribuicaoService::liberadoPara($request->user()), 404);
    }

    private function doUsuario(Request $request, int $id): RadarDistribuicao
    {
        $this->exigirAcesso($request);

        return RadarDistribuicao::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function pagina(Request $request, string $view, array $data)
    {
        if (! $this->isAjaxRequest($request)) {
            $data['initialView'] = $view;
            $view = self::AUTH_LAYOUT_VIEW;
        }

        return response()->view($view, $data)->header('Cache-Control', 'private, no-store');
    }
}
