<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\EprocDistribuicao;
use App\Models\RadarDistribuicao;
use App\Models\RadarDistribuicaoAchado;
use App\Services\Monitoramento\RadarDistribuicaoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Radar de distribuição: processo novo do eproc do TJSP por tema e região. Só admin na fase de
 * teste — para quem não é, a tela não existe (404), igual ao card "em breve" da API.
 *
 * Uma tela só, em duas colunas: a lista "Meus radares" e o painel do radar escolhido. Índice,
 * ficha, cadastro e edição devolvem a MESMA view; o que muda é o modo do painel e a etapa (no
 * celular, lista OU painel). O JS da tela troca só o painel pela navegação local do SPA.
 * Doc: docs/produtos/radar-distribuicao/README.md
 */
class RadarDistribuicaoController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    private const POR_PAGINA = 50;

    public function __construct(private RadarDistribuicaoService $radar) {}

    /** Lista; no desktop o painel já mostra o radar mais recente. */
    public function index(Request $request)
    {
        $this->exigirAcesso($request);
        $radares = $this->radaresDo($request);
        $atual = $radares->first();

        return $this->tela($request, $radares, $atual ? $this->painelRadar($request, $atual) : ['modo' => 'vazio'], 'lista');
    }

    public function create(Request $request)
    {
        $this->exigirAcesso($request);

        return $this->tela($request, $this->radaresDo($request), $this->painelFormulario(null), 'detalhe');
    }

    public function store(Request $request)
    {
        $this->exigirAcesso($request);
        $dados = $this->validar($request);

        $radar = RadarDistribuicao::create($dados + [
            'user_id' => $request->user()->id,
            'ativo' => true,
            'desde' => now(),
        ]);

        return redirect()->route('app.processos.radar.show', $radar->id)
            ->with('ok', 'Radar criado. A partir de agora, todo processo novo que bater com ele chega por e-mail.');
    }

    public function show(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);

        return $this->tela($request, $this->radaresDo($request), $this->painelRadar($request, $radar), 'detalhe');
    }

    public function edit(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);

        return $this->tela($request, $this->radaresDo($request), $this->painelFormulario($radar), 'detalhe');
    }

    /**
     * Editar vale para as PRÓXIMAS varreduras: filtro alterado move `desde` para agora, então só o
     * distribuído depois da alteração vira achado. Os achados antigos ficam como estão e o aviso já
     * enviado não se repete (o `notificado_em` deles continua preenchido). Trocar só o nome não
     * mexe na vigência.
     */
    public function update(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);
        $dados = $this->validar($request);

        $filtrosMudaram = collect(['tribunal', 'classes', 'assuntos', 'localidades', 'orgao_contem', 'graus'])
            ->contains(fn (string $campo) => $this->comparavel($radar->{$campo}) !== $this->comparavel($dados[$campo]));

        $radar->fill($dados);

        if ($filtrosMudaram) {
            $radar->desde = now();
        }

        $radar->save();

        return redirect()->route('app.processos.radar.show', $radar->id)->with('ok', $filtrosMudaram
            ? 'Filtros salvos. Valem para os processos distribuídos a partir de agora; os achados anteriores continuam no histórico e nenhum aviso já enviado se repete.'
            : 'Radar salvo.');
    }

    /** Cobertura aplicada pelo modal do painel. Só UF com índice coletado passa. */
    public function cobertura(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);
        $uf = $this->validarCobertura($request);
        $tribunal = RadarDistribuicaoService::COBERTURAS[$uf]['tribunal'];

        if ($tribunal === $radar->tribunal) {
            return redirect()->route('app.processos.radar.show', $radar->id)
                ->with('ok', 'Cobertura mantida: '.RadarDistribuicaoService::ROTULO_COBERTURA.'.');
        }

        $radar->update(['tribunal' => $tribunal, 'desde' => now()]);

        return redirect()->route('app.processos.radar.show', $radar->id)
            ->with('ok', 'Cobertura aplicada: '.RadarDistribuicaoService::ROTULO_COBERTURA.'. Vale para as próximas leituras.');
    }

    /**
     * Quantidades do formulário (total da UF, total com os filtros e uma por opção), no recorte da
     * prévia. Leitura no nosso banco, sem cobrança; POST porque a lista marcada não cabe em URL.
     */
    public function contagens(Request $request)
    {
        $this->exigirAcesso($request);
        $request->merge(['uf' => strtoupper(trim((string) $request->input('uf')))]);

        $dados = $request->validate([
            ...self::regrasCobertura(),
            'classes' => ['nullable', 'array', 'max:300'],
            'classes.*' => ['string', 'max:255'],
            'assuntos' => ['nullable', 'array', 'max:1000'],
            'assuntos.*' => ['string', 'max:255'],
            'localidades' => ['nullable', 'array', 'max:500'],
            'localidades.*' => ['string', 'max:255'],
            'orgao_contem' => ['nullable', 'string', 'max:120'],
            'graus' => ['nullable', 'array'],
            'graus.*' => ['integer', Rule::in([1, 2])],
        ], self::MENSAGENS_COBERTURA);

        return response()->json($this->radar->contagens($dados, RadarDistribuicaoService::COBERTURAS[$dados['uf']]['tribunal']))
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * SVG do mapa do modal de cobertura, carregado sob demanda (~70 KB fora de cada página). A
     * URL só devolve este fragmento, então pode ficar no cache do navegador.
     */
    public function mapa(Request $request)
    {
        $this->exigirAcesso($request);

        return response()->view('autenticado.processos._radar-mapa')
            ->header('Cache-Control', 'private, max-age=86400')
            ->header('Vary', 'Cookie');
    }

    /** CSV do que a aba mostra — com a busca aplicada, em todas as páginas. */
    public function csv(Request $request, int $id)
    {
        $radar = $this->doUsuario($request, $id);
        $aba = $request->query('aba') === 'previa' ? 'previa' : 'novos';
        $busca = $this->termoBusca($request);

        $nome = 'radar-'.$radar->id.($aba === 'previa' ? '-previa-30-dias' : '').'-'.now('America/Sao_Paulo')->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($radar, $aba, $busca) {
            $out = fopen('php://output', 'w');
            // BOM: o Excel em pt-BR só lê acento em CSV UTF-8 com ele.
            fwrite($out, "\xEF\xBB\xBF");
            $cabecalho = ['Número', 'Grau', 'Distribuído em', 'Classe', 'Assunto', 'Localidade', 'Órgão', 'Polo ativo', 'Polo passivo'];

            if ($aba === 'previa') {
                fputcsv($out, $cabecalho, ';');
                RadarDistribuicaoService::aplicarBusca($this->radar->consultaPrevia($radar->filtros(), 30, $radar->tribunal), $busca)
                    ->with('partes')->chunkById(500, function ($linhas) use ($out) {
                        foreach ($linhas as $d) {
                            $l = RadarDistribuicaoService::linha($d);
                            fputcsv($out, [$l['numero'], $l['grau'], $l['distribuido_em'], $l['classe'], $l['assunto'], $l['localidade'], $l['orgao'], $l['ativo'], $l['passivo']], ';');
                        }
                    });
            } else {
                fputcsv($out, [...$cabecalho, 'Achado em'], ';');
                $this->achados($radar, $busca)->with('distribuicao.partes')->orderBy('id')->chunk(500, function ($achados) use ($out) {
                    foreach ($achados as $a) {
                        $l = RadarDistribuicaoService::linha($a->distribuicao);
                        fputcsv($out, [$l['numero'], $l['grau'], $l['distribuido_em'], $l['classe'], $l['assunto'], $l['localidade'], $l['orgao'], $l['ativo'], $l['passivo'],
                            $a->achado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i')], ';');
                    }
                });
            }

            fclose($out);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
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

    /** @return Collection<int, RadarDistribuicao> */
    private function radaresDo(Request $request): Collection
    {
        return RadarDistribuicao::query()->where('user_id', $request->user()->id)
            ->withCount('achados')->orderByDesc('id')->get();
    }

    /**
     * Mesma validação para criar e editar. A cobertura vem do modal como UF e só passa a que tem
     * índice; valor de filtro fora do índice nunca casaria, então é recusado em vez de criar um
     * radar que fica mudo.
     *
     * @return array<string, mixed> atributos prontos para o model
     */
    private function validar(Request $request): array
    {
        $opcoes = $this->radar->opcoes();
        $request->merge(['uf' => strtoupper(trim((string) $request->input('uf')))]);

        $dados = $request->validate([
            ...self::regrasCobertura(),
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
            ...self::MENSAGENS_COBERTURA,
            'classes.required' => 'Escolha ao menos uma classe: é ela que define o tema do radar.',
        ]);

        $desconhecidos = array_merge(
            array_diff($dados['classes'], $opcoes['classes']),
            array_diff($dados['assuntos'] ?? [], $opcoes['assuntos']),
            array_diff($dados['localidades'] ?? [], $opcoes['localidades']),
        );

        if ($opcoes['classes'] !== [] && $desconhecidos !== []) {
            throw ValidationException::withMessages(['classes' => 'Valor fora do índice: '.implode(', ', array_slice($desconhecidos, 0, 3)).'.']);
        }

        return [
            'nome' => trim($dados['nome']),
            'tribunal' => RadarDistribuicaoService::COBERTURAS[$dados['uf']]['tribunal'],
            'classes' => array_values($dados['classes']),
            'assuntos' => array_values($dados['assuntos'] ?? []) ?: null,
            'localidades' => array_values($dados['localidades'] ?? []) ?: null,
            'orgao_contem' => filled($dados['orgao_contem'] ?? null) ? trim($dados['orgao_contem']) : null,
            'graus' => array_values(array_unique(array_map('intval', $dados['graus'] ?? [1]))) ?: [1],
        ];
    }

    private const MENSAGENS_COBERTURA = [
        'uf.required' => 'Selecione a cobertura do radar.',
        'uf.in' => 'Cobertura indisponível: hoje o radar lê só a lista de distribuição do eproc do TJSP (SP).',
    ];

    /** UF fora da lista é recusada mesmo vinda de requisição montada à mão. */
    private static function regrasCobertura(): array
    {
        return ['uf' => ['required', 'string', Rule::in(array_keys(RadarDistribuicaoService::COBERTURAS))]];
    }

    private function validarCobertura(Request $request): string
    {
        $request->merge(['uf' => strtoupper(trim((string) $request->input('uf')))]);
        $request->validate(self::regrasCobertura(), self::MENSAGENS_COBERTURA);

        return (string) $request->input('uf');
    }

    private function comparavel(mixed $valor): string
    {
        if (is_array($valor)) {
            $valor = array_map('strval', $valor);
            sort($valor);
        }

        return json_encode($valor === [] ? null : $valor);
    }

    private function termoBusca(Request $request): string
    {
        return mb_substr(trim((string) $request->query('q', '')), 0, 120);
    }

    private function achados(RadarDistribuicao $radar, string $busca): Builder
    {
        $q = RadarDistribuicaoAchado::query()->where('radar_id', $radar->id);

        if ($busca !== '') {
            $q->whereHas('distribuicao', fn (Builder $d) => RadarDistribuicaoService::aplicarBusca($d, $busca));
        }

        return $q;
    }

    /** @return array<string, mixed> */
    private function painelRadar(Request $request, RadarDistribuicao $radar): array
    {
        $aba = $request->query('aba') === 'previa' ? 'previa' : 'novos';
        $busca = $this->termoBusca($request);
        $rota = fn (array $q = []) => route('app.processos.radar.show', array_filter(['id' => $radar->id] + $q));

        if ($aba === 'novos') {
            // Ordem de DISTRIBUIÇÃO, mais recente primeiro: `achado_em` é o carimbo da leitura em
            // lote, igual para centenas de linhas.
            $pagina = $this->achados($radar, $busca)
                ->join('eproc_distribuicoes as d', 'd.id', '=', 'radar_distribuicao_achados.eproc_distribuicao_id')
                ->select('radar_distribuicao_achados.*')
                ->orderByRaw('d.distribuido_em desc nulls last')->orderByDesc('d.dia_lista')->orderByDesc('radar_distribuicao_achados.id')
                ->with('distribuicao.partes')
                ->paginate(self::POR_PAGINA)->withPath($rota())->appends(array_filter(['q' => $busca]));

            $linhas = $pagina->getCollection()->map(fn (RadarDistribuicaoAchado $a) => RadarDistribuicaoService::linha($a->distribuicao) + [
                'achado_em' => $a->achado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
                'notificado_em' => $a->notificado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y H:i'),
            ])->all();
        } else {
            $pagina = RadarDistribuicaoService::aplicarBusca($this->radar->consultaPrevia($radar->filtros(), 30, $radar->tribunal), $busca)
                ->with('partes')->orderByRaw('distribuido_em desc nulls last')->orderByDesc('dia_lista')->orderByDesc('id')
                ->paginate(self::POR_PAGINA)->withPath($rota())->appends(array_filter(['aba' => 'previa', 'q' => $busca]));

            // A prévia mostra também o que é anterior ao radar; marca o que virou achado (e aviso).
            $noRadar = $radar->achados()->whereIn('eproc_distribuicao_id', $pagina->getCollection()->pluck('id'))
                ->pluck('eproc_distribuicao_id')->flip();

            $linhas = $pagina->getCollection()->map(fn (EprocDistribuicao $d) => RadarDistribuicaoService::linha($d) + [
                'no_radar' => $noRadar->has($d->id),
            ])->all();
        }

        return [
            'modo' => 'radar',
            'radar' => $radar,
            'aba' => $aba,
            'busca' => $busca,
            'pagina' => $pagina,
            'linhas' => $linhas,
            'totalNovos' => $aba === 'novos' && $busca === '' ? $pagina->total() : $radar->achados()->count(),
            'inicioPrevia' => RadarDistribuicaoService::inicioPrevia(30),
            'url' => $rota,
        ];
    }

    /** @return array<string, mixed> */
    private function painelFormulario(?RadarDistribuicao $radar): array
    {
        return [
            'modo' => 'formulario',
            'radar' => $radar,
            'opcoes' => $this->radar->opcoes(),
        ];
    }

    /**
     * @param  Collection<int, RadarDistribuicao>  $radares
     * @param  array<string, mixed>  $painel
     */
    private function tela(Request $request, Collection $radares, array $painel, string $etapa)
    {
        return $this->pagina($request, 'autenticado.processos.radar', [
            'radares' => $radares,
            'painel' => $painel,
            'etapa' => $etapa,
            'selecionado' => ($painel['radar'] ?? null)?->id,
        ]);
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
