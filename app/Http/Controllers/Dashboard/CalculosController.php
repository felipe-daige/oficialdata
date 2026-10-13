<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Listagem única dos cálculos salvos. Ver docs/produtos/calculos/README.md.
 *
 * Substitui as listagens separadas de cada calculadora (2026-07-31). Motivo: o
 * usuário procura "o cálculo que fiz semana passada", não "a atualização que fiz
 * semana passada" — e a sidebar não escalava para uma entrada por calculadora
 * (com Honorários seriam três).
 *
 * Só a LISTAGEM é unificada. Cada calculadora mantém motor, tabela, validação e
 * editor próprios, e nenhum total cruza de uma para a outra.
 */
class CalculosController extends Controller
{
    use RespondeAjax;

    /** Slug do tipo → como a linha é apresentada e para onde ela abre. */
    public const TIPOS = [
        'atualizacao' => [
            'label' => 'Atualização',
            'titulo' => 'Atualização de Débito Judicial',
            'url' => '/app/atualizacao-judicial',
            'cor' => '#374151',
        ],
        'custo' => [
            'label' => 'Custo',
            'titulo' => 'Cálculo de Custo de Processo',
            'url' => '/app/custo-processo',
            'cor' => '#1d4ed8',
        ],
    ];

    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $tipo = $request->query('tipo');
        $tipo = isset(self::TIPOS[$tipo]) ? $tipo : null;
        $busca = trim((string) $request->query('q', ''));

        $calculos = $this->listar($userId, $tipo, $busca);
        $this->anexarClientes($calculos);

        return $this->render($request, 'index', [
            'calculos' => $calculos,
            'tipo' => $tipo,
            'busca' => $busca,
            'contagens' => $this->contagens($userId),
            // `{tipo}-{id}` do cálculo que o editor acabou de salvar (flash do respostaSalvo):
            // a linha dele é destacada para o usuário ver onde o cálculo foi parar.
            'recemSalvo' => $request->session()->get('calculo_salvo'),
        ]);
    }

    public function regimesTributarios(Request $request)
    {
        return $this->render($request, 'regimes-tributarios');
    }

    /**
     * Contrato do SPA (resources/js/spa.js): navegação AJAX recebe só a partial;
     * hit direto na URL recebe o layout completo com a partial em `initialView`.
     */
    private function render(Request $request, string $viewName, array $data = [])
    {
        $view = 'autenticado.calculos.'.$viewName;

        if ($this->isAjaxRequest($request)) {
            return view($view, $data);
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => $view], $data));
    }

    /**
     * UNION ALL das duas tabelas, paginado no banco.
     *
     * Juntar as duas listas em PHP quebraria a paginação — a página 2 do merge
     * não corresponde à página 2 de nenhuma das duas consultas. Por isso o UNION
     * vira subquery e o paginate roda em cima dela.
     *
     * Não existe coluna "Valor" comum de propósito: `calculos_custo_processo`
     * guarda snapshot do total, mas `calculos_atualizacao` NÃO — lá o valor
     * depende de série de índice externa e muda todo mês, então um snapshot
     * seria número velho apresentado como atual. Cada tipo devolve o resumo que
     * sabe dar (regime + lançamentos / período + total) e a view monta a
     * segunda linha sob o título.
     */
    private function listar(int $userId, ?string $tipo, string $busca = ''): LengthAwarePaginator
    {
        $consultas = [];

        if ($tipo === null || $tipo === 'atualizacao') {
            $consultas[] = $this->comBusca($this->consultaAtualizacao($userId), $busca);
        }
        if ($tipo === null || $tipo === 'custo') {
            $consultas[] = $this->comBusca($this->consultaCusto($userId), $busca);
        }

        $base = array_shift($consultas);
        foreach ($consultas as $extra) {
            $base->unionAll($extra);
        }

        return DB::query()
            ->fromSub($base, 'calculos')
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString();
    }

    /** Busca por nome ou número do processo, aplicada em CADA lado do UNION (antes do paginate). */
    private function comBusca(Builder $consulta, string $busca): Builder
    {
        if ($busca === '') {
            return $consulta;
        }

        $termo = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $busca).'%';

        return $consulta->where(fn (Builder $q) => $q
            ->where('c.titulo', 'ilike', $termo)
            ->orWhere('c.numero_processo', 'ilike', $termo));
    }

    /**
     * Os casts explícitos não são decoração: o Postgres exige que as colunas dos
     * dois lados do UNION tenham o mesmo tipo, e `null` puro é `unknown`.
     */
    private function consultaAtualizacao(int $userId): Builder
    {
        return DB::table('calculos_atualizacao as c')
            ->where('c.user_id', $userId)
            ->selectRaw(<<<'SQL'
                c.id,
                'atualizacao'::text as tipo,
                c.titulo,
                c.numero_processo,
                c.cliente_id,
                c.updated_at,
                (c.rascunho is not null) as rascunho,
                c.regime::text as regime,
                -- Porta do assistente (sentenca|atualizacao). Nulo = editor completo; aí a linha
                -- mostra o regime. No assistente o regime é `personalizado` por construção, e
                -- exibi-lo seria falso para quem escolheu o padrão legal.
                coalesce(c.rascunho->>'editor', c.respostas_assistente->>'fluxo')::text as fluxo,
                null::integer as duracao_meses,
                null::bigint as total_cents,
                (select count(*) from lancamentos_atualizacao l where l.calculo_atualizacao_id = c.id) as itens_count
            SQL);
    }

    private function consultaCusto(int $userId): Builder
    {
        return DB::table('calculos_custo_processo as c')
            ->where('c.user_id', $userId)
            ->selectRaw(<<<'SQL'
                c.id,
                'custo'::text as tipo,
                c.titulo,
                c.numero_processo,
                c.cliente_id,
                c.updated_at,
                (c.rascunho is not null) as rascunho,
                null::text as regime,
                null::text as fluxo,
                c.duracao_meses,
                c.total_cents,
                (select count(*) from itens_custo_processo i where i.calculo_custo_processo_id = c.id) as itens_count
            SQL);
    }

    /**
     * Nome do cliente em UMA consulta para a página inteira. Sem isto seriam
     * 20 selects por listagem — e o UNION não aceita o eager loading do Eloquent.
     */
    private function anexarClientes(LengthAwarePaginator $calculos): void
    {
        $ids = collect($calculos->items())
            ->pluck('cliente_id')
            ->filter()
            ->unique()
            ->values();

        // O UNION devolve stdClass cru, então `cliente_nome` precisa existir em
        // TODA linha antes da view tocar nela — inclusive quando não há cliente
        // nenhum na página. Sair cedo daqui derrubava a tela com "Undefined
        // property" na primeira linha sem vínculo.
        $nomes = $ids->isEmpty()
            ? collect()
            : Cliente::whereIn('id', $ids)
                ->get(['id', 'nome', 'razao_social', 'nome_fantasia'])
                ->mapWithKeys(fn ($c) => [$c->id => $c->nome ?: ($c->nome_fantasia ?: $c->razao_social)]);

        foreach ($calculos->items() as $linha) {
            $linha->cliente_nome = $linha->cliente_id ? ($nomes[$linha->cliente_id] ?? null) : null;
        }
    }

    /** @return array{total:int,atualizacao:int,custo:int} */
    private function contagens(int $userId): array
    {
        $atualizacao = DB::table('calculos_atualizacao')->where('user_id', $userId)->count();
        $custo = DB::table('calculos_custo_processo')->where('user_id', $userId)->count();

        return [
            'total' => $atualizacao + $custo,
            'atualizacao' => $atualizacao,
            'custo' => $custo,
        ];
    }
}
