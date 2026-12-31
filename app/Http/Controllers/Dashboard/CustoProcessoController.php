<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Http\Requests\SalvarCalculoCustoProcessoRequest;
use App\Models\CalculoCustoProcesso;
use App\Models\Cliente;
use App\Models\ItemCustoProcesso;
use App\Models\Processo;
use App\Services\Calculos\RascunhoCalculo;
use App\Services\CustoProcesso\CatalogoCustoProcesso;
use App\Services\CustoProcesso\Export\CustoProcessoXlsxBuilder;
use App\Services\CustoProcesso\MotorCustoProcesso;
use App\Support\Pdf\Calculo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cálculo de Custo de Processo. Ver docs/produtos/calculos/custo-processo.md.
 *
 * Calculadora IRMÃ e INDEPENDENTE da Atualização de Débito Judicial: aqui o
 * resultado é quanto o escritório GASTA para tocar o processo. Nenhum número
 * desta tela entra no total da outra, e vice-versa.
 *
 * Não chama provedor pago e não faz I/O externo (a conta é aritmética pura),
 * então não consome saldo nem tem gate de entitlement.
 */
class CustoProcessoController extends Controller
{
    use RespondeAjax;

    private const AUTH_VIEW_PREFIX = 'autenticado.custo-processo.';

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Campos do formulário persistidos no pai (user_id nunca vem do payload). */
    private const CAMPOS = [
        'titulo', 'cliente_id', 'numero_processo', 'descricao', 'observacoes',
        'duracao_meses', 'dias_uteis_mes', 'semanas_mes',
    ];

    public function __construct(private MotorCustoProcesso $motor) {}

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

    // Sem index(): a listagem é compartilhada em /app/calculos (CalculosController).
    // O prefixo nu desta calculadora redireciona para lá já filtrado.

    public function create(Request $request)
    {
        // `?processo=` chega do acervo. Só o ID vem da URL; título e número são lidos do BANCO,
        // com escopo por `user_id` — mesmo racional da atualização judicial.
        // Aqui NÃO há valor a semear: esta calculadora responde quanto o escritório GASTA, e o
        // valor da causa não é insumo dela. Semear itens de custo a partir do processo seria
        // inventar despesa que ninguém declarou.
        $processo = $request->integer('processo')
            ? Processo::where('user_id', $request->user()->id)->find($request->integer('processo'))
            : null;

        $estado = $this->estadoInicial(null, $request->integer('cliente') ?: $processo?->cliente_id);

        if ($processo !== null) {
            $numero = $processo->numero_formatado ?: $processo->numero_cnj;
            $estado['numero_processo'] = $numero;
            $estado['titulo'] = trim(implode(' - ', array_filter([$processo->classe, $numero])));
        }

        return $this->render($request, 'editor', [
            'processoVinculado' => $processo,
            'calculo' => null,
            'estado' => $estado,
            'memoria' => $this->motor->calcular($estado),
            'catalogo' => CatalogoCustoProcesso::todos(),
            'clientes' => $this->clientesDoUsuario($request),
        ]);
    }

    public function show(Request $request, int $calculo)
    {
        $modelo = $this->acharDoUsuario($request, $calculo);
        $estado = $modelo->rascunho['dados'] ?? $this->estadoInicial($modelo, $modelo->cliente_id);

        return $this->render($request, 'editor', [
            'processoVinculado' => strlen($numero = Processo::normalizarNumero($estado['numero_processo'] ?? '')) === 20
                ? Processo::where('user_id', $request->user()->id)->where('numero_cnj', $numero)->first()
                : null,
            'calculo' => $modelo,
            'estado' => $estado,
            'memoria' => $modelo->rascunho ? null : $this->motor->calcular($estado),
            'catalogo' => CatalogoCustoProcesso::todos(),
            'clientes' => $this->clientesDoUsuario($request),
        ]);
    }

    public function store(SalvarCalculoCustoProcessoRequest $request)
    {
        $calculo = DB::transaction(function () use ($request) {
            $calculo = new CalculoCustoProcesso($request->only(self::CAMPOS));
            // Dono definido pelo usuário autenticado, jamais pelo corpo da request.
            $calculo->user_id = $request->user()->id;
            $calculo->save();
            $this->sincronizarItens($calculo, $request);
            $this->gravarTotais($calculo, $request);

            return $calculo;
        });

        return $this->respostaSalvo($request, $calculo, 'Cálculo de custo salvo.');
    }

    public function update(SalvarCalculoCustoProcessoRequest $request, int $calculo)
    {
        $modelo = $this->acharDoUsuario($request, $calculo);

        $modelo = DB::transaction(function () use ($request, $modelo) {
            $modelo = CalculoCustoProcesso::doUsuario($request->user()->id)->lockForUpdate()->findOrFail($modelo->id);
            // Mesma regra da memória de cálculo: conta concluída que mudou, uma versão por sessão de edição.
            $antes = $modelo->rascunho === null && $modelo->updated_at?->lt(now()->subMinutes(10)) ? $this->impressao($modelo) : null;
            if ($request->boolean('automatico')) {
                RascunhoCalculo::conferirRevisao($modelo, $request);
                $memoria = $this->motor->calcular($request->all());
                if (($erro = $this->recusarExportVazio($memoria)) !== null) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException($erro);
                }
            }
            RascunhoCalculo::concluir($modelo);
            $modelo->update($request->only(self::CAMPOS));
            // Itens são substituídos inteiros: a tela manda sempre a lista
            // completa, e casar linha a linha só criaria caminho para órfão.
            $modelo->itens()->delete();
            $this->sincronizarItens($modelo, $request);
            $this->gravarTotais($modelo, $request);
            if ($antes !== null && $antes !== $this->impressao($modelo->fresh())) {
                $modelo->increment('versao');
            }

            return $modelo;
        });

        return $this->respostaSalvo($request, $modelo, 'Cálculo de custo atualizado.');
    }

    public function destroy(Request $request, int $calculo): RedirectResponse
    {
        $this->acharDoUsuario($request, $calculo)->delete();

        return redirect()
            ->route('app.calculos.index')
            ->with('success', 'Cálculo de custo removido.');
    }

    /** Prévia ao vivo: recalcula sem persistir nada. */
    public function previa(SalvarCalculoCustoProcessoRequest $request): JsonResponse
    {
        return response()->json(['memoria' => $this->motor->calcular($request->all())]);
    }

    public function exportarPdf(SalvarCalculoCustoProcessoRequest $request)
    {
        $request->validate(['calculo_id' => ['nullable', 'integer']]);
        $memoria = $this->motor->calcular($request->all());

        if (($erro = $this->recusarExportVazio($memoria)) !== null) {
            return $erro;
        }

        $salvo = $request->filled('calculo_id') ? CalculoCustoProcesso::doUsuario($request->user()->id)->find($request->integer('calculo_id')) : null;

        return response(Calculo::custo($request->all(), $memoria, $request->user(), $salvo), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="custo-processo.pdf"',
        ]);
    }

    /** O que muda a conta: período, premissas e os números de cada linha. */
    private function impressao(CalculoCustoProcesso $c): string
    {
        return md5(json_encode([$c->duracao_meses, $c->dias_uteis_mes, (float) $c->semanas_mes, $c->itens()->orderBy('ordem')->get([
            'categoria', 'tipo', 'quantidade', 'horas', 'frequencia', 'valor_unit_cents', 'mes_inicio', 'meses', 'alocacao_pct', 'reembolsavel',
        ])->toArray()]));
    }

    public function exportarExcel(SalvarCalculoCustoProcessoRequest $request, CustoProcessoXlsxBuilder $builder)
    {
        $memoria = $this->motor->calcular($request->all());

        if (($erro = $this->recusarExportVazio($memoria)) !== null) {
            return $erro;
        }

        return $builder->download($memoria, $request->all(), 'custo-processo.xlsx');
    }

    /**
     * Cálculo sem nenhuma linha com valor não é exportável: sairia um PDF em
     * branco com cara de orçamento oficial. A tela já desabilita os botões;
     * isto fecha o caminho por teclado, replay de request ou script.
     *
     * @param  array<string,mixed>  $memoria
     */
    private function recusarExportVazio(array $memoria): ?JsonResponse
    {
        $temValor = collect($memoria['linhas'] ?? [])
            ->contains(fn ($l) => (int) ($l['total_cents'] ?? 0) > 0);

        if ($temValor) {
            return null;
        }

        return response()->json([
            'message' => 'Informe ao menos uma linha de custo com valor antes de exportar.',
            'errors' => ['itens' => ['Informe ao menos uma linha de custo com valor antes de exportar.']],
        ], 422);
    }

    /**
     * A tela salva por fetch, então o AJAX recebe o destino em JSON — devolver o
     * 302 faria o fetch segui-lo e trazer o HTML da página inteira de volta.
     *
     * Salvar leva à LISTAGEM (/app/calculos), não de volta ao editor: é lá que o
     * usuário confirma que o cálculo ficou guardado. O aviso vai por flash nos
     * dois caminhos — o SPA navega por GET logo depois e a listagem o mostra.
     */
    private function respostaSalvo(Request $request, CalculoCustoProcesso $calculo, string $mensagem)
    {
        if ($request->boolean('automatico')) {
            return response()->json(['id' => $calculo->id, 'revisao' => $calculo->revisao, 'titulo' => $calculo->titulo]);
        }

        $destino = route('app.calculos.index');
        // A listagem destaca a linha deste cálculo (CalculosController::index).
        $request->session()->flash('calculo_salvo', 'custo-'.$calculo->id);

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

    /**
     * Route-model binding NÃO é usado de propósito: sem global scope de tenant,
     * `CalculoCustoProcesso $calculo` na assinatura resolveria por ID puro e
     * serviria o cálculo de outra conta. O escopo por user_id tem que ser explícito.
     */
    private function acharDoUsuario(Request $request, int $id): CalculoCustoProcesso
    {
        return CalculoCustoProcesso::doUsuario($request->user()->id)
            ->with('itens')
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

    private function sincronizarItens(CalculoCustoProcesso $calculo, Request $request): void
    {
        foreach (array_values($request->input('itens', [])) as $i => $linha) {
            $item = new ItemCustoProcesso([
                'categoria' => $linha['categoria'],
                'descricao' => $linha['descricao'],
                'tipo' => $linha['tipo'],
                'quantidade' => $linha['quantidade'] ?? 1,
                'horas' => $linha['horas'] ?? 0,
                // Frequência só faz sentido em linha por hora; guardá-la nas
                // outras deixaria lixo que a tela leria de volta como intenção.
                'frequencia' => $linha['tipo'] === 'hora' ? ($linha['frequencia'] ?? 'mes') : null,
                'valor_unit_cents' => $linha['valor_unit_cents'],
                'mes_inicio' => $linha['mes_inicio'] ?? 1,
                'meses' => $linha['meses'] ?? null,
                'alocacao_pct' => $linha['alocacao_pct'] ?? 100,
                'reembolsavel' => (bool) ($linha['reembolsavel'] ?? false),
                'ordem' => $i,
            ]);
            // `user_id` está fora do $fillable de propósito (mesma defesa do pai),
            // então precisa ser atribuído — via create() o mass-assign o descarta
            // em silêncio e o INSERT viola o NOT NULL.
            $item->user_id = $calculo->user_id;
            $calculo->itens()->save($item);
        }
    }

    /**
     * Snapshot dos totais no pai, para a listagem não rodar o motor por linha.
     * Recalcula a partir do payload validado — nunca aceita um total vindo da
     * tela, que é campo derivado e um cliente adulterado poderia forjar.
     */
    private function gravarTotais(CalculoCustoProcesso $calculo, Request $request): void
    {
        $memoria = $this->motor->calcular($request->all());

        $calculo->forceFill([
            'total_cents' => $memoria['total_cents'],
            'total_reembolsavel_cents' => $memoria['total_reembolsavel_cents'],
        ])->save();
    }

    /**
     * Estado inicial que a tela hidrata no JS. Vai para a view num
     * <script type="application/json"> e é lido por public/js/custo-processo.js.
     *
     * @return array<string,mixed>
     */
    private function estadoInicial(?CalculoCustoProcesso $c, ?int $clienteId): array
    {
        return [
            'id' => $c?->id,
            'cliente_id' => $clienteId,
            'titulo' => $c?->titulo ?? '',
            'numero_processo' => $c?->numero_processo ?? '',
            'descricao' => $c?->descricao ?? '',
            'observacoes' => $c?->observacoes ?? '',
            'duracao_meses' => (int) ($c?->duracao_meses ?? 12),
            'dias_uteis_mes' => (int) ($c?->dias_uteis_mes ?? MotorCustoProcesso::DIAS_UTEIS_MES_PADRAO),
            'semanas_mes' => (float) ($c?->semanas_mes ?? MotorCustoProcesso::SEMANAS_MES_PADRAO),
            'itens' => $c
                ? $c->itens->map(fn ($i) => [
                    'categoria' => $i->categoria,
                    'descricao' => $i->descricao,
                    'tipo' => $i->tipo,
                    'quantidade' => (float) $i->quantidade,
                    'horas' => (float) $i->horas,
                    'frequencia' => $i->frequencia,
                    'valor_unit_cents' => (int) $i->valor_unit_cents,
                    'mes_inicio' => (int) $i->mes_inicio,
                    'meses' => $i->meses,
                    'alocacao_pct' => (float) $i->alocacao_pct,
                    'reembolsavel' => (bool) $i->reembolsavel,
                ])->values()->all()
                : [],
        ];
    }
}
