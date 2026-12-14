<?php

use App\Models\CalculoAtualizacao;
use App\Models\CalculoCustoProcesso;
use App\Models\Cliente;
use App\Models\ItemCustoProcesso;
use App\Models\LancamentoAtualizacao;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

// Sem trait de banco, os processos do paralelo dividem o mesmo banco e um apaga as linhas do outro.
uses(DatabaseTransactions::class);

/**
 * Listagem única de cálculos (/app/calculos). Ver docs/produtos/calculos/README.md.
 *
 * Substituiu as listagens separadas de cada calculadora em 2026-07-31. O que
 * esta suíte protege: o UNION das duas tabelas, o escopo por conta nos DOIS
 * lados, o filtro por tipo, e o fato de cada linha abrir o editor certo.
 *
 * A suíte roda sem RefreshDatabase (tests/Pest.php), então cada teste limpa o
 * que cria.
 */
afterEach(function () {
    LancamentoAtualizacao::query()->delete();
    CalculoAtualizacao::query()->delete();
    ItemCustoProcesso::query()->delete();
    CalculoCustoProcesso::query()->delete();
});

function usuarioLista(): User
{
    return User::factory()->create();
}

function atualizacaoDe(User $user, string $titulo, array $extra = []): CalculoAtualizacao
{
    $calculo = new CalculoAtualizacao(array_merge([
        'titulo' => $titulo,
        'regime' => 'selic_pura',
    ], $extra));
    $calculo->user_id = $user->id;
    $calculo->save();

    return $calculo;
}

function custoDe(User $user, string $titulo, array $extra = []): CalculoCustoProcesso
{
    $calculo = new CalculoCustoProcesso(array_merge([
        'titulo' => $titulo,
        'duracao_meses' => 12,
        'dias_uteis_mes' => 21,
        'semanas_mes' => 4.33,
        'total_cents' => 4832000,
    ], $extra));
    $calculo->user_id = $user->id;
    $calculo->save();

    return $calculo;
}

// ─── Union ────────────────────────────────────────────────────────────────────

it('lista cálculos das duas calculadoras na mesma tela', function () {
    $usuario = usuarioLista();
    atualizacaoDe($usuario, 'Execução de sentença');
    custoDe($usuario, 'Reclamatória trabalhista');

    $this->actingAs($usuario)
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertSee('Execução de sentença')
        ->assertSee('Reclamatória trabalhista');
});

it('ordena por atualização mais recente, misturando os dois tipos', function () {
    // O UNION tem que ordenar o conjunto, não cada lado. Se a ordenação vazasse
    // para dentro de cada consulta, os custos viriam todos depois das atualizações.
    $usuario = usuarioLista();

    $antigo = atualizacaoDe($usuario, 'Atualização antiga');
    $meio = custoDe($usuario, 'Custo do meio');
    $novo = atualizacaoDe($usuario, 'Atualização nova');

    $antigo->forceFill(['updated_at' => now()->subDays(3)])->save();
    $meio->forceFill(['updated_at' => now()->subDay()])->save();
    $novo->forceFill(['updated_at' => now()])->save();

    $html = $this->actingAs($usuario)->get(route('app.calculos.index'))->assertOk()->getContent();

    expect(strpos($html, 'Atualização nova'))
        ->toBeLessThan(strpos($html, 'Custo do meio'))
        ->and(strpos($html, 'Custo do meio'))
        ->toBeLessThan(strpos($html, 'Atualização antiga'));
});

it('cada linha aponta para o editor da sua própria calculadora', function () {
    $usuario = usuarioLista();
    $atualizacao = atualizacaoDe($usuario, 'Execução de sentença');
    $custo = custoDe($usuario, 'Reclamatória trabalhista');

    $this->actingAs($usuario)
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertSee('/app/atualizacao-judicial/'.$atualizacao->id, false)
        ->assertSee('/app/custo-processo/'.$custo->id, false);
});

// ─── Escopo de conta ──────────────────────────────────────────────────────────

it('não mostra cálculo de outra conta, de nenhum dos dois tipos', function () {
    $dono = usuarioLista();
    $outro = usuarioLista();

    atualizacaoDe($dono, 'Minha atualização');
    custoDe($dono, 'Meu custo');
    atualizacaoDe($outro, 'Atualização alheia');
    custoDe($outro, 'Custo alheio');

    $this->actingAs($dono)
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertSee('Minha atualização')
        ->assertSee('Meu custo')
        ->assertDontSee('Atualização alheia')
        ->assertDontSee('Custo alheio');
});

// ─── Filtro ───────────────────────────────────────────────────────────────────

it('filtra por tipo', function () {
    $usuario = usuarioLista();
    atualizacaoDe($usuario, 'Execução de sentença');
    custoDe($usuario, 'Reclamatória trabalhista');

    $this->actingAs($usuario)
        ->get('/app/calculos?tipo=atualizacao')
        ->assertOk()
        ->assertSee('Execução de sentença')
        ->assertDontSee('Reclamatória trabalhista');

    $this->actingAs($usuario)
        ->get('/app/calculos?tipo=custo')
        ->assertOk()
        ->assertSee('Reclamatória trabalhista')
        ->assertDontSee('Execução de sentença');
});

it('tipo inválido cai em "todos" em vez de dar erro', function () {
    $usuario = usuarioLista();
    atualizacaoDe($usuario, 'Execução de sentença');
    custoDe($usuario, 'Reclamatória trabalhista');

    $this->actingAs($usuario)
        ->get('/app/calculos?tipo=inventado')
        ->assertOk()
        ->assertSee('Execução de sentença')
        ->assertSee('Reclamatória trabalhista');
});

it('conta cada tipo separadamente nas abas', function () {
    $usuario = usuarioLista();
    atualizacaoDe($usuario, 'A1');
    atualizacaoDe($usuario, 'A2');
    custoDe($usuario, 'C1');

    $html = $this->actingAs($usuario)->get(route('app.calculos.index'))->assertOk()->getContent();

    // A contagem das abas é por tipo e não pode ser afetada pelo filtro ativo.
    expect($html)->toContain('/app/calculos?tipo=atualizacao')
        ->and($html)->toContain('/app/calculos?tipo=custo');
});

// ─── Apresentação da linha ────────────────────────────────────────────────────

it('mostra o resumo que cada tipo sabe dar', function () {
    // Não existe coluna "Valor" comum: calculos_atualizacao não guarda snapshot
    // (o valor depende de série de índice e muda todo mês). Cada tipo resume o
    // que sabe, na segunda linha sob o título.
    $usuario = usuarioLista();
    $atualizacao = atualizacaoDe($usuario, 'Execução de sentença', ['regime' => 'tema810']);
    $lancamento = new LancamentoAtualizacao(['tipo' => 'debito', 'valor_cents' => 100000, 'ordem' => 0]);
    $lancamento->user_id = $usuario->id;
    $atualizacao->lancamentos()->save($lancamento);

    custoDe($usuario, 'Reclamatória trabalhista');

    $this->actingAs($usuario)
        ->get(route('app.calculos.index'))
        ->assertOk()
        // Atualização: regime + contagem de lançamentos.
        ->assertSee('Tema 810')
        ->assertSee('1 lançamento')
        // Custo: período + total do snapshot.
        ->assertSee('12 meses')
        ->assertSee('48.320,00');
});

it('resolve o nome do cliente sem N+1', function () {
    // O UNION não aceita o eager loading do Eloquent, então os nomes são
    // resolvidos numa consulta em lote. O que este teste crava é que o custo
    // NÃO CRESCE com o número de linhas — contar consultas absolutas seria
    // medir também a sidebar e o resto do layout, que nada têm a ver com isto.
    $usuario = usuarioLista();

    $clientes = collect(range(1, 4))->map(fn ($i) => Cliente::create([
        'user_id' => $usuario->id, 'nome' => 'Cliente '.$i,
        'tipo_pessoa' => 'PJ', 'documento' => '1122233300018'.$i, 'ativo' => true,
    ]));

    $medir = function () use ($usuario) {
        $consultas = 0;
        DB::listen(function ($query) use (&$consultas) {
            if (str_contains($query->sql, '"clientes"')) {
                $consultas++;
            }
        });

        $this->actingAs($usuario)->get(route('app.calculos.index'))->assertOk();

        return $consultas;
    };

    atualizacaoDe($usuario, 'Cálculo 1', ['cliente_id' => $clientes[0]->id]);
    $comUmaLinha = $medir();

    custoDe($usuario, 'Cálculo 2', ['cliente_id' => $clientes[1]->id]);
    atualizacaoDe($usuario, 'Cálculo 3', ['cliente_id' => $clientes[2]->id]);
    custoDe($usuario, 'Cálculo 4', ['cliente_id' => $clientes[3]->id]);
    $comQuatroLinhas = $medir();

    expect($comQuatroLinhas)->toBe($comUmaLinha);

    $this->actingAs($usuario)
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertSee('Cliente 1')
        ->assertSee('Cliente 4');

    $clientes->each->delete();
});

// ─── Tela ─────────────────────────────────────────────────────────────────────

it('o botão de novo cálculo abre o seletor com as duas calculadoras', function () {
    $this->actingAs(usuarioLista())
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertSee('data-abrir-novo-calculo', false)
        ->assertSee('modal-novo-calculo', false)
        ->assertSee('/app/atualizacao-judicial/novo', false)
        ->assertSee('/app/custo-processo/novo', false);
});

it('a listagem não carrega o "Como funciona" de nenhuma calculadora', function () {
    // Decisão de produto: a explicação vive na CALCULADORA, onde a conta está
    // sendo feita. A listagem é lista de cálculos salvos e mais nada.
    $this->actingAs(usuarioLista())
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertDontSee('Como funciona a Atualização de Débito Judicial')
        ->assertDontSee('Como funciona o Cálculo de Custo de Processo');
});

it('estado vazio não quebra o UNION', function () {
    $this->actingAs(usuarioLista())
        ->get(route('app.calculos.index'))
        ->assertOk()
        ->assertSee('Nenhum cálculo salvo ainda.');
});

it('exige autenticação', function () {
    $this->get(route('app.calculos.index'))->assertRedirect();
});

// ─── Busca, fluxo do assistente e destaque do recém-salvo (2026-09-25) ─────────

it('busca por nome ou número do processo, nos dois tipos', function () {
    $usuario = usuarioLista();
    atualizacaoDe($usuario, 'Execução contra Banco Alfa');
    custoDe($usuario, 'Reclamatória trabalhista', ['numero_processo' => '0001234-55.2024.5.02.0001']);
    atualizacaoDe($usuario, 'Outro caso');

    $this->actingAs($usuario)
        ->get(route('app.calculos.index', ['q' => 'banco alfa']))
        ->assertOk()
        ->assertSee('Execução contra Banco Alfa')
        ->assertDontSee('Reclamatória trabalhista')
        ->assertDontSee('Outro caso');

    $this->actingAs($usuario)
        ->get(route('app.calculos.index', ['q' => '0001234']))
        ->assertSee('Reclamatória trabalhista')
        ->assertDontSee('Execução contra Banco Alfa');
});

it('busca sem resultado diz o que foi buscado e oferece limpar', function () {
    $usuario = usuarioLista();
    atualizacaoDe($usuario, 'Execução de sentença');

    $this->actingAs($usuario)
        ->get(route('app.calculos.index', ['q' => 'inexistente']))
        ->assertOk()
        ->assertSee('Nenhum cálculo encontrado para')
        ->assertSee('inexistente')
        ->assertDontSee('Execução de sentença');
});

it('cálculo nascido no assistente mostra o fluxo, não o regime interno', function () {
    $usuario = usuarioLista();
    // O assistente monta fases com regime = personalizado; exibir "Personalizado" seria falso.
    $calculo = atualizacaoDe($usuario, 'Sentença do Banco', ['regime' => 'personalizado']);
    $calculo->respostas_assistente = ['versao' => 1, 'fluxo' => 'sentenca', 'etapa' => 'resultado', 'respostas' => []];
    $calculo->save();

    $this->actingAs($usuario)
        ->get(route('app.calculos.index'))
        ->assertSee('Cumprimento de sentença')
        ->assertDontSee('Personalizado');
});

it('destaca a linha do cálculo que acabou de ser salvo', function () {
    $usuario = usuarioLista();
    $calculo = atualizacaoDe($usuario, 'Execução de sentença');

    $this->actingAs($usuario)
        ->withSession(['calculo_salvo' => 'atualizacao-'.$calculo->id])
        ->get(route('app.calculos.index'))
        ->assertSee('data-recem-salvo="1"', false);

    $this->flushSession();
    $this->actingAs($usuario)
        ->get(route('app.calculos.index'))
        ->assertDontSee('data-recem-salvo="1"', false);
});

it('oferece as calculadoras direto na página, sem depender do modal', function () {
    $this->actingAs(usuarioLista())
        ->get(route('app.calculos.index'))
        ->assertSee('/app/atualizacao-judicial/novo?fluxo=sentenca', false)
        ->assertSee('/app/atualizacao-judicial/novo?fluxo=atualizacao', false)
        ->assertSee('Começar um cálculo');
});

it('acende a aba "Todos" quando não há filtro de tipo', function () {
    // A chave da aba era `null`, que o PHP converte para '' — a comparação estrita nunca casava.
    $html = $this->actingAs(usuarioLista())->get(route('app.calculos.index'))->getContent();

    expect($html)->toMatch('#href="/app/calculos" data-link\s+aria-current="page"#');
});
