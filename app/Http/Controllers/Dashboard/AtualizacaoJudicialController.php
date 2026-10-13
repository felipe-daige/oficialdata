<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarCalculoAtualizacaoRequest;
use App\Models\CalculoAtualizacao;
use App\Models\Cliente;
use App\Models\LancamentoAtualizacao;
use App\Models\Processo;
use App\Services\Calculos\RascunhoCalculo;
use App\Services\Correcao\AssistenteSentenca;
use App\Services\Correcao\Export\AtualizacaoJudicialXlsxBuilder;
use App\Services\Correcao\MemoriaAtualizacao;
use App\Services\Correcao\PresetSentenca;
use App\Services\Monitoramento\PolosProcesso;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Atualização de débito judicial / honorários. Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * A feature não chama provedor pago (IPEADATA e BCB são gratuitos e as séries
 * ficam cacheadas), então não consome saldo nem tem gate de entitlement.
 */
class AtualizacaoJudicialController extends Controller
{
    use RespondeAjax;

    private const AUTH_VIEW_PREFIX = 'autenticado.atualizacao-judicial.';

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private MemoriaAtualizacao $memoria,
    ) {}

    /**
     * Contrato do SPA (resources/js/spa.js): navegação AJAX recebe só a partial;
     * hit direto na URL recebe o layout completo com a partial em `initialView`.
     */
    private function render(Request $request, string $viewName, array $data = [])
    {
        $view = self::AUTH_VIEW_PREFIX.$viewName;

        if ($this->isAjaxRequest($request)) {
            return view($view, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /** Campos do formulário que são persistidos (user_id nunca vem do payload). */
    private const CAMPOS = [
        'titulo', 'cliente_id', 'numero_processo', 'descricao_causa',
        'parte_autora', 'parte_re', 'observacoes',
        'valor_causa_base_cents', 'data_base',
        'regime', 'indice_correcao', 'data_correcao', 'juros_taxa_mensal', 'juros_composto', 'fases',
        'multa_pct', 'multa_sobre_juros', 'honorarios_sobre_multa',
        'tipo_sucumbenciais', 'pct_sucumbenciais', 'sucumbenciais_fixo_cents',
        'tipo_contratados', 'pct_contratados', 'contratados_fixo_cents',
        'pct_cumprimento',
    ];

    // Sem index(): a listagem é compartilhada em /app/calculos (CalculosController).
    // O prefixo nu desta calculadora redireciona para lá já filtrado.

    public function create(Request $request, PolosProcesso $polos)
    {
        // `?fluxo=` abre o assistente em etapas (docs/produtos/calculos/assistente.md). Sem ele, o
        // editor completo de sempre — que é o destino dos links antigos, inclusive o do processo.
        $fluxo = $request->query('fluxo');
        if (in_array($fluxo, ['sentenca', 'atualizacao'], true)) {
            return $this->render($request, 'assistente', $this->dadosAssistente($request, $fluxo, null, $polos));
        }

        // `?processo=` chega do botão "Atualizar este valor" em /app/processos/{id}. O ID é o único
        // dado que vem da URL: valor, data-base, número e partes são lidos do BANCO, com escopo por
        // `user_id`. Aceitar os VALORES por query deixaria qualquer um montar um link que abre a
        // calculadora com números plantados — e o resultado sai num PDF com a cara do escritório.
        $processo = $this->processoDoUsuario($request, $request->integer('processo'));

        $estado = $this->estadoInicial(null, $request->integer('cliente') ?: $processo?->cliente_id);

        if ($processo !== null) {
            $estado = $this->prefillDoProcesso($estado, $processo, $polos);
        }

        return $this->render($request, 'editor', [
            'calculo' => null,
            'estado' => $estado,
            // Com processo prefixado a memória já sai calculada (o estado tem lançamento e data de
            // correção); sem ele, o comportamento é o de antes — tela em branco esperando o usuário.
            'memoria' => $this->tentarMemoria($processo !== null ? $estado : ['regime' => 'taxa_legal']),
            'clientes' => $this->clientesDoUsuario($request),
            'processoVinculado' => $this->resumoDoProcesso($processo),
        ]);
    }

    public function show(Request $request, int $calculo)
    {
        $modelo = $this->acharDoUsuario($request, $calculo);

        if ($modelo->rascunho && in_array($modelo->rascunho['editor'], ['sentenca', 'atualizacao'], true)) {
            return $this->render($request, 'assistente', $this->dadosAssistente(
                $request, $modelo->rascunho['editor'], $modelo, app(PolosProcesso::class),
            ));
        }

        // Nascido no assistente reabre no resultado dele; `?avancado=1` (link "Editar em detalhe")
        // e cálculo sem respostas válidas (antigo, versão desconhecida) abrem o editor completo.
        if (! $modelo->rascunho && (! $request->boolean('avancado') || data_get($modelo->respostas_assistente, 'respostas.pagamento') === 'parcelado') && AssistenteSentenca::versaoValida($modelo->respostas_assistente)) {
            return $this->render($request, 'assistente', $this->dadosAssistente(
                $request, $modelo->respostas_assistente['fluxo'], $modelo, app(PolosProcesso::class),
            ));
        }

        return $this->render($request, 'editor', [
            'calculo' => $modelo,
            'estado' => $modelo->rascunho['dados'] ?? $this->estadoInicial($modelo, $modelo->cliente_id),
            'memoria' => $modelo->rascunho ? null : $this->tentarMemoria($this->doModelo($modelo)),
            'clientes' => $this->clientesDoUsuario($request),
            // Caminho inverso: cálculo salvo cujo número bate com processo do acervo vira link.
            'processoVinculado' => $this->resumoDoProcesso(
                $this->processoPeloNumero($request, $modelo->numero_processo)
            ),
        ]);
    }

    public function store(SalvarCalculoAtualizacaoRequest $request)
    {
        $calculo = DB::transaction(function () use ($request) {
            $calculo = new CalculoAtualizacao($request->only(self::CAMPOS));
            // Dono definido pelo usuário autenticado, jamais pelo corpo da request.
            $calculo->user_id = $request->user()->id;
            $calculo->respostas_assistente = $this->respostasDoRequest($request);
            $calculo->save();
            $this->sincronizarLancamentos($calculo, $request);

            return $calculo;
        });

        return $this->respostaSalvo($request, $calculo, 'Cálculo salvo.');
    }

    public function update(SalvarCalculoAtualizacaoRequest $request, int $calculo)
    {
        $modelo = $this->acharDoUsuario($request, $calculo);

        $modelo = DB::transaction(function () use ($request, $modelo) {
            $modelo = CalculoAtualizacao::doUsuario($request->user()->id)->lockForUpdate()->findOrFail($modelo->id);
            if ($request->boolean('automatico')) {
                RascunhoCalculo::conferirRevisao($modelo, $request);
                $memoria = $this->montarMemoria($request->all());
                if (($erro = $this->recusarExportVazio($memoria)) !== null) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException($erro);
                }
            }
            RascunhoCalculo::concluir($modelo);
            $modelo->fill($request->only(self::CAMPOS));
            $modelo->respostas_assistente = $this->respostasDoRequest($request);
            $modelo->save();
            // Lançamentos são substituídos inteiros: a tela manda sempre a lista
            // completa, e casar linha a linha só criaria caminho para órfão.
            $modelo->lancamentos()->delete();
            $this->sincronizarLancamentos($modelo, $request);

            return $modelo;
        });

        return $this->respostaSalvo($request, $modelo, 'Cálculo atualizado.');
    }

    /**
     * Nasceu (ou foi re-salvo) no assistente → guarda as respostas; salvo pelo modo avançado → null:
     * o cálculo pode ter o que o assistente não representa (fases à mão, créditos, custas), e
     * reabri-lo no assistente mostraria respostas que não batem com o número.
     *
     * @return array<string,mixed>|null
     */
    private function respostasDoRequest(Request $request): ?array
    {
        $respostas = $request->input('respostas_assistente');

        return AssistenteSentenca::versaoValida($respostas) ? $respostas : null;
    }

    /** @return array<string,mixed> */
    private function dadosAssistente(Request $request, string $fluxo, ?CalculoAtualizacao $modelo, PolosProcesso $polos): array
    {
        $processo = $modelo === null
            ? $this->processoDoUsuario($request, $request->integer('processo'))
            : null;

        return [
            'fluxo' => $fluxo,
            'salvo' => $modelo === null ? null : [
                'id' => $modelo->id,
                'rascunho' => $modelo->rascunho,
                'revisao' => $modelo->revisao,
                'titulo' => $modelo->titulo,
                'cliente_id' => $modelo->cliente_id,
                'parte_autora' => $modelo->parte_autora,
                'parte_re' => $modelo->parte_re,
                'numero_processo' => $modelo->numero_processo,
                'respostas_assistente' => $modelo->respostas_assistente,
                // O rascunho local só vale se for MAIS NOVO que o registro — senão um rascunho
                // antigo de outro navegador (ou abandonado) mostraria número que não é o salvo.
                'atualizado_em' => $modelo->updated_at?->getTimestampMs(),
            ],
            // Só SUGESTÕES: o valor da causa não é a condenação, e a tela diz de onde veio.
            'sugestoes' => $processo === null ? null : $this->resumoParaAssistente($processo, $polos),
            'clientes' => $this->clientesDoUsuario($request),
            'descricoes' => [
                'particular' => PresetSentenca::descricao('particular'),
                'fazenda' => PresetSentenca::descricao('fazenda'),
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function resumoParaAssistente(Processo $p, PolosProcesso $polos): array
    {
        return [
            'id' => $p->id,
            'numero' => $p->numero_formatado ?: $p->numero_cnj,
            'classe' => $p->classe,
            'autora' => $polos->autora($p) ?? '',
            're' => $polos->re($p) ?? '',
            'valor_cents' => (int) round(((float) $p->valor_acao) * 100),
            'distribuicao' => $p->distribuicao_em?->toDateString(),
            'cliente_id' => $p->cliente_id,
        ];
    }

    /**
     * A tela salva por fetch, então o AJAX recebe o destino em JSON — devolver o
     * 302 faria o fetch segui-lo e trazer o HTML da página inteira de volta.
     *
     * Salvar leva à LISTAGEM (/app/calculos), não de volta ao editor: é lá que o
     * usuário confirma que o cálculo ficou guardado. O aviso vai por flash nos
     * dois caminhos — o SPA navega por GET logo depois e a listagem o mostra.
     */
    private function respostaSalvo(Request $request, CalculoAtualizacao $calculo, string $mensagem)
    {
        if ($request->boolean('automatico')) {
            return response()->json(['id' => $calculo->id, 'revisao' => $calculo->revisao, 'titulo' => $calculo->titulo]);
        }

        $destino = route('app.calculos.index');
        // A listagem destaca a linha deste cálculo (CalculosController::index).
        $request->session()->flash('calculo_salvo', 'atualizacao-'.$calculo->id);

        if ($this->isAjaxRequest($request)) {
            $request->session()->flash('success', $mensagem);

            return response()->json([
                'success' => true,
                'id' => $calculo->id,
                'redirect' => $destino,
                'message' => $mensagem,
            ]);
        }

        return redirect()->to($destino)->with('success', $mensagem);
    }

    public function destroy(Request $request, int $calculo): RedirectResponse
    {
        $this->acharDoUsuario($request, $calculo)->delete();

        return redirect()
            ->route('app.calculos.index')
            ->with('success', 'Cálculo removido.');
    }

    /** Prévia ao vivo: recalcula sem persistir nada. */
    public function previa(SalvarCalculoAtualizacaoRequest $request): JsonResponse
    {
        try {
            return response()->json(['memoria' => $this->montarMemoria($request->all())]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['erro' => 'Serviço de índices indisponível. Tente novamente.'], 503);
        }
    }

    public function exportarPdf(SalvarCalculoAtualizacaoRequest $request)
    {
        $request->validate(['modelo_pdf' => ['sometimes', 'required', 'in:simples,completo']]);
        $modeloPdf = $request->input('modelo_pdf', 'completo');

        $memoria = $this->montarMemoria($request->all());

        if (($erro = $this->recusarExportVazio($memoria)) !== null) {
            return $erro;
        }

        return Pdf::loadView('autenticado.atualizacao-judicial.pdf.memoria', [
            'modeloPdf' => $modeloPdf,
            'memoria' => $memoria,
            'form' => $request->all(),
            'geradoEm' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download('atualizacao-judicial-'.$modeloPdf.'.pdf');
    }

    public function exportarExcel(SalvarCalculoAtualizacaoRequest $request, AtualizacaoJudicialXlsxBuilder $builder)
    {
        $memoria = $this->montarMemoria($request->all());

        if (($erro = $this->recusarExportVazio($memoria)) !== null) {
            return $erro;
        }

        return $builder->download($memoria, $request->all(), 'atualizacao-judicial.xlsx');
    }

    /**
     * Documento sem nenhum lançamento com valor não é exportável: sairia um PDF
     * ou planilha em branco, com cara de peça oficial. A tela já desabilita os
     * botões; isto fecha o caminho por teclado, replay de request ou script.
     *
     * @param  array<string,mixed>  $memoria
     */
    private function recusarExportVazio(array $memoria): ?JsonResponse
    {
        $temValor = collect($memoria['linhas'] ?? [])
            ->contains(fn ($l) => abs((int) ($l['valor_original_cents'] ?? 0)) > 0);

        if ($temValor) {
            return null;
        }

        return response()->json([
            'message' => 'Informe ao menos um lançamento com valor antes de exportar.',
            'errors' => ['lancamentos' => ['Informe ao menos um lançamento com valor antes de exportar.']],
        ], 422);
    }

    /**
     * Route-model binding NÃO é usado de propósito: sem global scope de tenant,
     * `CalculoAtualizacao $calculo` na assinatura resolveria por ID puro e serviria
     * o cálculo de outra conta. O escopo por user_id tem que ser explícito.
     */
    private function acharDoUsuario(Request $request, int $id): CalculoAtualizacao
    {
        return CalculoAtualizacao::doUsuario($request->user()->id)
            ->with('lancamentos')
            ->findOrFail($id);
    }

    /** @return \Illuminate\Support\Collection<int,array{id:int,nome:string}> */
    private function clientesDoUsuario(Request $request)
    {
        return Cliente::where('user_id', $request->user()->id)
            ->where('ativo', true)
            ->orderBy('nome')
            ->get(['id', 'nome', 'razao_social', 'nome_fantasia'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'nome' => $c->nome ?: ($c->nome_fantasia ?: $c->razao_social),
            ])
            ->values();
    }

    /** Processo do acervo DESTE usuário, ou null. Mesmo racional de escopo do acharDoUsuario(). */
    private function processoDoUsuario(Request $request, ?int $id): ?Processo
    {
        return $id ? Processo::where('user_id', $request->user()->id)->find($id) : null;
    }

    /**
     * Processo do acervo cujo número casa com o do cálculo, comparando só dígitos — que é como o
     * resto do sistema compara número de processo (`Processo::normalizarNumero`).
     *
     * Exige os 20 dígitos do padrão CNJ: número parcial digitado à mão casaria por prefixo com
     * processo alheio ao caso e criaria link errado entre duas peças jurídicas.
     */
    private function processoPeloNumero(Request $request, ?string $numero): ?Processo
    {
        $digitos = Processo::normalizarNumero($numero);

        if (strlen($digitos) !== 20) {
            return null;
        }

        return Processo::where('user_id', $request->user()->id)
            ->where('numero_cnj', $digitos)
            ->first();
    }

    /** @return array{id:int,numero:string}|null */
    private function resumoDoProcesso(?Processo $processo): ?array
    {
        return $processo === null ? null : [
            'id' => $processo->id,
            'numero' => $processo->numero_formatado ?: $processo->numero_cnj,
        ];
    }

    /**
     * Semeia o editor com o que o acervo já sabe do processo.
     *
     * O valor entra como LANÇAMENTO (não como `valor_causa_base_cents`) porque é assim que a tela
     * trabalha desde o porte: a memória é montada sobre a lista de lançamentos, e um valor solto
     * fora dela não apareceria em lugar nenhum do documento.
     *
     * @param  array<string,mixed>  $estado
     * @return array<string,mixed>
     */
    private function prefillDoProcesso(array $estado, Processo $processo, PolosProcesso $polos): array
    {
        $numero = $processo->numero_formatado ?: $processo->numero_cnj;
        $valorCents = (int) round(((float) $processo->valor_acao) * 100);

        return array_merge($estado, [
            'titulo' => trim(implode(' — ', array_filter([$processo->classe, $numero]))),
            'numero_processo' => $numero,
            'cliente_id' => $estado['cliente_id'] ?: $processo->cliente_id,
            // Parte que a fonte não declarou fica VAZIA — ver PolosProcesso: chute em peça
            // jurídica é pior que campo em branco.
            'parte_autora' => $polos->autora($processo) ?? '',
            'parte_re' => $polos->re($processo) ?? '',
            // Sem data de correção a memória sai zerada e a tela abre sem número nenhum, que é o
            // oposto do que o botão promete.
            'data_correcao' => Carbon::now()->toDateString(),
            'lancamentos' => ($valorCents > 0 && $processo->distribuicao_em !== null)
                ? [[
                    'tipo' => 'debito',
                    // "Valor da causa", não "valor devido": é o que o e-SAJ publica na distribuição.
                    'descricao' => 'Valor da causa',
                    'valor_cents' => $valorCents,
                    'data' => $processo->distribuicao_em->toDateString(),
                    'data_inicio_juros' => '',
                ]]
                : $estado['lancamentos'],
        ]);
    }

    private function sincronizarLancamentos(CalculoAtualizacao $calculo, Request $request): void
    {
        foreach (array_values($request->input('lancamentos', [])) as $i => $l) {
            $lancamento = new LancamentoAtualizacao([
                'tipo' => $l['tipo'],
                'descricao' => $l['descricao'] ?? '',
                'valor_cents' => $l['valor_cents'],
                'data' => $l['data'] ?? null,
                'data_inicio_juros' => $l['data_inicio_juros'] ?? null,
                'ordem' => $i,
            ]);
            // `user_id` está fora do $fillable de propósito (mesma defesa do pai),
            // então precisa ser atribuído — via create() o mass-assign o descarta
            // em silêncio e o INSERT viola o NOT NULL.
            $lancamento->user_id = $calculo->user_id;
            $calculo->lancamentos()->save($lancamento);
        }
    }

    /**
     * Estado inicial que a tela hidrata no JS. Vai para a view num
     * <script type="application/json"> e é lido por public/js/atualizacao-judicial.js.
     *
     * @return array<string,mixed>
     */
    private function estadoInicial(?CalculoAtualizacao $c, ?int $clienteId): array
    {
        return [
            'id' => $c?->id,
            'cliente_id' => $clienteId,
            'titulo' => $c?->titulo ?? '',
            'parte_autora' => $c?->parte_autora ?? '',
            'parte_re' => $c?->parte_re ?? '',
            'numero_processo' => $c?->numero_processo ?? '',
            'observacoes' => $c?->observacoes ?? '',
            'regime' => $c?->regime ?? 'taxa_legal',
            'data_correcao' => $c?->data_correcao?->toDateString() ?? '',
            'indice_correcao' => $c?->indice_correcao ?? 'ipca',
            'juros_taxa_mensal' => $c?->juros_taxa_mensal !== null ? (string) $c->juros_taxa_mensal : '1',
            'juros_composto' => (bool) ($c?->juros_composto ?? false),
            'multa_pct' => $c?->multa_pct !== null ? (string) $c->multa_pct : '',
            'multa_sobre_juros' => (bool) ($c?->multa_sobre_juros ?? true),
            'honorarios_sobre_multa' => (bool) ($c?->honorarios_sobre_multa ?? false),
            'tipo_sucumbenciais' => $c?->tipo_sucumbenciais ?? 'percentual',
            'pct_sucumbenciais' => $c?->pct_sucumbenciais !== null ? (string) $c->pct_sucumbenciais : '',
            'sucumbenciais_fixo_cents' => (int) ($c?->sucumbenciais_fixo_cents ?? 0),
            'tipo_contratados' => $c?->tipo_contratados ?? 'percentual',
            'pct_contratados' => $c?->pct_contratados !== null ? (string) $c->pct_contratados : '',
            'contratados_fixo_cents' => (int) ($c?->contratados_fixo_cents ?? 0),
            'pct_cumprimento' => $c?->pct_cumprimento !== null ? (string) $c->pct_cumprimento : '',
            'fases' => $c?->fases ?? [],
            'lancamentos' => $c
                ? $c->lancamentos->map(fn ($l) => [
                    'tipo' => $l->tipo,
                    'descricao' => $l->descricao ?? '',
                    'valor_cents' => (int) $l->valor_cents,
                    'data' => $l->data?->toDateString() ?? '',
                    'data_inicio_juros' => $l->data_inicio_juros?->toDateString() ?? '',
                ])->values()->all()
                : [],
        ];
    }

    /**
     * Estado do cálculo salvo no formato da tela. Delega para o serviço — a mesma estrutura
     * alimenta o Motor, e duas versões dela divergiriam no primeiro campo novo.
     *
     * @return array<string,mixed>
     */
    private function doModelo(CalculoAtualizacao $c): array
    {
        return $this->memoria->entradaDoModelo($c);
    }

    /**
     * @param  array<string,mixed>  $in
     * @return array<string,mixed>|null
     */
    private function tentarMemoria(array $in): ?array
    {
        return $this->memoria->tentar($in);
    }

    /**
     * @param  array<string,mixed>  $in
     * @return array<string,mixed>
     */
    private function montarMemoria(array $in): array
    {
        return $this->memoria->deEntrada($in);
    }
}
