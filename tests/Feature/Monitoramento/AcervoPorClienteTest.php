<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Acervo em tela própria + leitura por cliente.
 *
 * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
 */
beforeEach(function () {
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
});

function acervoProcesso(User $user, string $numero, array $attrs = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ], $attrs));
}

/**
 * `$detectadaEm` é o que decide se a movimentação conta como novidade — comparada com o
 * `visto_em` do processo (a última vez que o USUÁRIO abriu a tela), não com `notificada_em`
 * (a última vez que o robô avisou, que já aconteceu quando o e-mail chega).
 */
function acervoMovimentacao(Processo $p, string $texto, ?string $detectadaEm = null, string $tier = ProcessoMovimentacao::TIER_RELEVANTE): ProcessoMovimentacao
{
    return ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => '2026-07-31',
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe('2026-07-31', $texto.$p->id),
        'tier' => $tier,
        'detectada_em' => $detectadaEm ?? now(),
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────────────────────
// A separação painel × acervo
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('o painel mostra a carteira MONITORADA, nao o acervo', function () {
    // A separação mudou de eixo em 2026-08-10. Antes o painel não listava processo nenhum, e o
    // resultado era uma tela de quatro números que só sabia mandar para outra. Agora ele mostra o
    // que está sob cobertura — que é o assunto dele — e continua sem mostrar o resto do acervo:
    // "onde está o processo do cliente X" é pergunta de `/app/processos/acervo`, com busca,
    // filtro e paginação.
    acervoProcesso($this->user, '00419136220068260224', ['classe' => 'Execução Fiscal']);
    acervoProcesso($this->user, '15058994220208260344', ['classe' => 'Reclamação Trabalhista', 'monitorado' => true]);

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Em monitoramento')
        ->assertSee('1505899-42.2020.8.26.0344')
        ->assertDontSee('0041913-62.2006.8.26.0224')
        ->assertSee('Abrir o acervo');
});

test('o acervo exige login', function () {
    $this->get('/app/processos/acervo')->assertRedirect('/login');
});

test('o acervo lista numero, classe, foro e parte na linha', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', [
        'classe' => 'Execução Fiscal',
        'foro' => 'Foro de Santos',
        'cliente_id' => $cliente->id,
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertSee('Execução Fiscal')
        ->assertSee('Foro de Santos')
        ->assertSee('Acme Comércio')
        // Os RÓTULOS da faixa saíram em 2026-08-06: rótulo só se paga quando o valor varia, e
        // `Tribunal` tinha UM valor distinto em 82 processos, `Movimentações` era número sem função
        // decisória. O que importa é o VALOR estar na linha — é isso que as asserções acima cobrem.
        ->assertDontSee('Movimentações')
        ->assertDontSee('Foro / vara');
});

test('coluna que nao varia nao vira dado na linha', function () {
    // A regra que matou a faixa rotulada, medida no acervo real: `tribunal` 100% igual em 82
    // processos, `área` 98%. Repetir o mesmo valor em 25 linhas custa altura e não distingue nada.
    acervoProcesso($this->user, '00419136220068260224', ['area' => 'Cível']);
    acervoProcesso($this->user, '00012718872010826032', ['area' => 'Cível']);

    $resp = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')->assertOk();

    // Área com um valor só no acervo não entra na linha…
    $resp->assertDontSee('title="Cível"', false)
        // …e o tribunal nunca entra: já está dentro do número CNJ exibido ao lado.
        ->assertDontSee('title="8.26"', false);
});

test('o acervo usa nome do cliente PF mesmo sem razao social', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PF',
        'documento' => '12345678901',
        'nome' => 'Maria da Silva',
        'razao_social' => null,
        'ativo' => true,
    ]);

    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('Maria da Silva')
        ->assertSee('data-abrir-grupo="cliente:'.$cliente->id.'"', false);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('Maria da Silva')
        ->assertSee('0041913-62.2006.8.26.0224');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Agrupamento por parte
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('modo=clientes agrupa por parte e conta total, monitorados e nao vistas', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    // O usuário abriu este processo dia 31 às 9h — o badge conta o que chegou DEPOIS disso.
    $a = acervoProcesso($this->user, '00419136220068260224', [
        'cliente_id' => $cliente->id, 'monitorado' => true, 'visto_em' => '2026-07-31 09:00:00',
    ]);
    acervoProcesso($this->user, '10036434720248260344', ['cliente_id' => $cliente->id]);
    acervoProcesso($this->user, '10052145320248260344', ['cliente_id' => $cliente->id]);

    acervoMovimentacao($a, 'Juntada de petição', '2026-07-31 10:00:00');
    acervoMovimentacao($a, 'Conclusos para despacho', '2026-07-31 10:00:00');
    // Ruído não conta como novidade: 47% do corpus é administrativo interno, e somá-lo faria todo
    // cliente parecer ter trabalho pendente.
    acervoMovimentacao($a, 'Remetidos os Autos para o Distribuidor', '2026-07-31 10:00:00', ProcessoMovimentacao::TIER_RUIDO);
    // Já vista também não conta — a pergunta do badge é "o que sobrou para eu ler".
    acervoMovimentacao($a, 'Ato ordinatório', '2026-07-31 08:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('Acme Comércio')
        ->assertSee('3 processos')
        ->assertSee('1 monitorado')
        ->assertSee('2 novas')
        ->assertSee('2 processos ainda não monitorados')
        // O grupo é uma linha fechada: os processos só chegam quando ele é aberto.
        ->assertDontSee('0041913-62.2006.8.26.0224');
});

test('o acervo abre POR CLIENTE por padrao, e ?modo=lista volta a lista plana', function () {
    // Uma lista plana de números CNJ não diz de quem é nada: o acervo de um escritório mistura
    // dezenas de clientes, e o usuário que chega sem número na mão pensa em nome, não em processo.
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    // Sem parâmetro nenhum: agrupado, com o processo fechado dentro do grupo.
    $this->actingAs($this->user)->get('/app/processos/acervo')
        ->assertOk()
        ->assertSee('Acme Comércio')
        ->assertDontSee('0041913-62.2006.8.26.0224');

    // O NÃO-default é que viaja na URL — e precisa continuar funcionando.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224');
});

test('participante vence cliente na identidade do grupo — a mesma chave do recorte ?alvo=', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Dono do Cliente', 'ativo' => true,
    ]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '11222333000181',
        'razao_social' => 'Parte Litigante', 'tipo_documento' => 'PJ',
    ]);

    acervoProcesso($this->user, '00419136220068260224', [
        'cliente_id' => $cliente->id,
        'participante_id' => $participante->id,
    ]);

    // Divergir aqui faria o link do grupo devolver um conjunto diferente do que o grupo contou.
    // (O nome do cliente ainda aparece na página — ele povoa o `select` do modal de monitorar —,
    // então o que se afirma é a CHAVE do grupo, não a ausência da palavra.)
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('Parte Litigante')
        ->assertSee('data-abrir-grupo="participante:'.$participante->id.'"', false)
        ->assertDontSee('data-abrir-grupo="cliente:'.$cliente->id.'"', false);
});

test('processo sem vinculo vira o grupo Sem vinculo, com sentinela propria', function () {
    acervoProcesso($this->user, '00419136220068260224');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('Sem vínculo')
        // Sentinela explícito: alvo em branco no endpoint devolveria o acervo INTEIRO achando que
        // o recorte não se aplicava.
        ->assertSee('data-abrir-grupo="sem-vinculo"', false);
});

test('o painel conta partes com a MESMA chave do acervo — participante 5 nao e cliente 5', function () {
    // `participantes` e `clientes` têm sequências independentes — participante nasce de importação
    // EFD, cliente do CRUD —, então os intervalos se cruzam sozinhos em produção. Um `coalesce`
    // cru dos dois inteiros colapsaria as duas partes numa chave só, e o painel diria "em 1 parte"
    // enquanto o acervo abre 2 grupos.
    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Parte Litigante', 'tipo_documento' => 'PJ',
    ]);
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '11222333000181',
        'razao_social' => 'Cliente Homônimo', 'ativo' => true,
    ]);

    // Aqui o encontro é FORÇADO: no banco de teste a factory do usuário e o middleware de empresa
    // própria já consumiram as duas sequências em ritmos diferentes.
    expect(Participante::whereKey($cliente->id)->exists())->toBeFalse();
    DB::table('participantes')->where('id', $participante->id)->update(['id' => $cliente->id]);
    $participante = Participante::findOrFail($cliente->id);
    expect($participante->id)->toBe($cliente->id);

    $a = acervoProcesso($this->user, '00419136220068260224', ['participante_id' => $participante->id]);
    $b = acervoProcesso($this->user, '10036434720248260344', ['cliente_id' => $cliente->id]);
    // Processo avulso é parte PRÓPRIA: somar todos como um só faria 30 avulsos com novidade
    // aparecerem como um cliente único.
    $c = acervoProcesso($this->user, '10052145320248260344');

    acervoMovimentacao($a, 'Juntada de petição');
    acervoMovimentacao($b, 'Conclusos para despacho');
    acervoMovimentacao($c, 'Decisão proferida');

    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('em 3 partes');

    // E o acervo abre os mesmos 3 grupos — é essa igualdade que faz o contador valer alguma coisa.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('data-abrir-grupo="participante:'.$participante->id.'"', false)
        ->assertSee('data-abrir-grupo="cliente:'.$cliente->id.'"', false)
        ->assertSee('data-abrir-grupo="sem-vinculo"', false);
});

test('o agrupamento nao alcanca outra conta', function () {
    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'documento' => '11222333000181',
        'razao_social' => 'Segredo Alheio', 'ativo' => true,
    ]);
    acervoProcesso($outro, '00419136220068260224', ['cliente_id' => $clienteAlheio->id]);
    acervoProcesso($this->user, '10036434720248260344');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertDontSee('Segredo Alheio');
});

test('o filtro de situacao vale para o agrupamento — contador e conteudo do grupo batem', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id, 'monitorado' => true]);
    acervoProcesso($this->user, '10036434720248260344', ['cliente_id' => $cliente->id]);

    // O badge conta 1, e o grupo aberto com o MESMO filtro entrega 1 — é essa igualdade que faz
    // o agrupamento ser confiável. Sem ela o usuário veria "1 processo" numa linha que abre 2.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes&filtro=monitorados')
        ->assertOk()
        ->assertSee('1 processo')
        ->assertDontSee('2 processos');

    $this->actingAs($this->user)
        ->get('/app/processos/grupo?alvo=cliente:'.$cliente->id.'&filtro=monitorados')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertDontSee('1003643-47.2024.8.26.0344');
});

test('o recorte por parte desliga o agrupamento — arvore de um galho so nao e arvore', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes&alvo=cliente:'.$cliente->id)
        ->assertOk()
        // Caiu na lista plana: o número do processo aparece direto, sem precisar abrir grupo.
        ->assertSee('0041913-62.2006.8.26.0224');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Expansão do grupo (leitura de banco, nunca consulta paga)
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('o endpoint do grupo devolve os processos daquela parte', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);
    acervoProcesso($this->user, '10036434720248260344');

    $this->actingAs($this->user)->get('/app/processos/grupo?alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertDontSee('1003643-47.2024.8.26.0344');
});

test('o endpoint do grupo recusa alvo ausente ou de outra conta', function () {
    acervoProcesso($this->user, '00419136220068260224');

    // Filtro silenciosamente ignorado devolveria o acervo inteiro com cara de grupo.
    $this->actingAs($this->user)->get('/app/processos/grupo')->assertNotFound();

    $outro = User::factory()->create();
    $alheio = Cliente::create([
        'user_id' => $outro->id, 'documento' => '11222333000181',
        'razao_social' => 'Segredo Alheio', 'ativo' => true,
    ]);
    $this->actingAs($this->user)->get('/app/processos/grupo?alvo=cliente:'.$alheio->id)->assertNotFound();
});

test('o grupo sem vinculo devolve so os processos sem parte', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);
    acervoProcesso($this->user, '10036434720248260344');

    $this->actingAs($this->user)->get('/app/processos/grupo?grupo=sem-vinculo')
        ->assertOk()
        ->assertSee('1003643-47.2024.8.26.0344')
        ->assertDontSee('0041913-62.2006.8.26.0224');
});

test('o filtro de busca viaja para dentro do grupo', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id, 'classe' => 'Execução Fiscal']);
    acervoProcesso($this->user, '10036434720248260344', ['cliente_id' => $cliente->id, 'classe' => 'Reclamação Trabalhista']);

    // Sem isto o grupo abriria 2 processos numa linha cujo badge diz 1.
    $this->actingAs($this->user)->get('/app/processos/grupo?alvo=cliente:'.$cliente->id.'&busca=Trabalhista')
        ->assertOk()
        ->assertSee('1003643-47.2024.8.26.0344')
        ->assertDontSee('0041913-62.2006.8.26.0224');
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// Páginas restantes da relação daquela parte
// ─────────────────────────────────────────────────────────────────────────────────────────────

test('o grupo oferece as paginas restantes quando a origem avisou que ha mais', function () {
    config()->set('advocacia.paginacao.max_paginas', 40);
    config()->set('advocacia.paginacao.preco_pagina_adicional', 0.50);

    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => null,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'resultado_dados' => [
            'tjsp_primeiro_grau' => [
                'tem_mais_paginas' => true,
                'total_paginas' => 4,
                'pagina_atual' => 1,
                'paginas_coletadas' => [1],
            ],
        ],
    ]);

    // A pergunta "veio tudo?" é lida do resultado já persistido — nunca reconsultando, que
    // custaria dinheiro para responder.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertSee('3</strong> página(s) de processos desta parte', false)
        // Preço exato, e o aceite continua sendo o do fluxo pago de sempre.
        //
        // ⚠️ R$ 3,00 e não R$ 1,50 desde 2026-09-06: a página adicional deixou de ter tabela
        // própria (`paginacao.preco_pagina_adicional`, que este teste ainda seta acima e que hoje
        // só vale como fallback) e passou a custar o MESMO que a página 1 no plano do usuário —
        // é a mesma chamada. 3 páginas × R$ 1,00 do plano padrão.
        ->assertSee('R$ 3,00')
        ->assertSee('/resultado/'.$lote->resultados()->first()->id.'/paginas/tjsp_primeiro_grau', false);
});

test('relacao completa nao oferece pagina nenhuma', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => null,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'resultado_dados' => [
            'tjsp_primeiro_grau' => [
                'tem_mais_paginas' => false,
                'total_paginas' => 2,
                'pagina_atual' => 1,
                'paginas_coletadas' => [1, 2],
            ],
        ],
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertDontSee('página(s) de processos desta parte');
});

test('a oferta de paginas nao vaza entre contas', function () {
    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'documento' => '11222333000181',
        'razao_social' => 'Alheio', 'ativo' => true,
    ]);

    // Mesmo id de cliente do outro dono não pode ser lido: o vínculo do resultado é escopado pelo
    // user_id do LOTE, não pelo id solto que veio na linha.
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    acervoProcesso($this->user, '00419136220068260224', ['cliente_id' => $cliente->id]);

    $loteAlheio = ConsultaLote::create([
        'user_id' => $outro->id,
        'plano_id' => null,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $loteAlheio->id,
        'cliente_id' => $cliente->id,
        'resultado_dados' => [
            'tjsp_primeiro_grau' => [
                'tem_mais_paginas' => true,
                'total_paginas' => 9,
                'pagina_atual' => 1,
                'paginas_coletadas' => [1],
            ],
        ],
    ]);

    expect($clienteAlheio->id)->not->toBe($cliente->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        ->assertDontSee('página(s) de processos desta parte');
});

// ── Trava comercial na listagem ─────────────────────────────────────────────────
//
// O produto é UM processo. A consulta é por parte e devolve até 25 pelo mesmo preço, então o dado
// de carona precisa PARAR de competir com a assinatura.

test('o rodape da linha nao imprime o teor da movimentacao travada', function () {
    // O vazamento mais grave: o cadeado no cabeçalho e o texto do ato dois centímetros abaixo, na
    // faixa "Última movimentação" — que é o lugar mais visível da linha.
    $p = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00',
        'monitorado' => false,
    ]);
    acervoMovimentacao($p, 'Sentença de procedência publicada', '2026-06-20 06:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('procedência', false)
        ->assertSee('Este processo movimentou depois que o encontramos.', false)
        // O contador vive num badge com cadeado em SVG (emoji saía como tofu no render), então a
        // asserção casa o TEXTO do badge — o ícone é verificado por olho, no screenshot.
        ->assertSee('1 nova', false);
});

test('processo monitorado segue mostrando o teor — ele comprou a varredura', function () {
    $p = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00',
        'monitorado' => true,
        'monitorado_desde' => '2026-05-03 14:00:00',
    ]);
    acervoMovimentacao($p, 'Sentença de procedência publicada', '2026-06-20 06:00:00');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('procedência', false)
        ->assertDontSee('Este processo movimentou depois que o encontramos.', false);
});

test('o que veio na descoberta continua visivel no rodape', function () {
    $p = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00',
        'monitorado' => false,
    ]);
    // Detectada junto com a descoberta ⇒ entregue pela busca que ele já pagou.
    acervoMovimentacao($p, 'Petição inicial protocolada', '2026-01-10 09:00:30');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('Petição inicial protocolada', false)
        ->assertDontSee('Este processo movimentou depois que o encontramos.', false);
});

test('a oferta do topo conta os processos que movimentaram sem acompanhamento', function () {
    $comNovidade = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00', 'monitorado' => false,
    ]);
    acervoMovimentacao($comNovidade, 'Decisão proferida', '2026-06-20 06:00:00');

    // Este só tem o da descoberta: não entra na conta, senão a oferta prometeria novidade que
    // não existe e o atalho marcaria processo sem motivo.
    $semNovidade = acervoProcesso($this->user, '00012718872010826032', [
        'primeira_vez_em' => '2026-01-10 09:00:00', 'monitorado' => false,
    ]);
    acervoMovimentacao($semNovidade, 'Petição juntada', '2026-01-10 09:00:30');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('1 processo movimentou', false)
        ->assertSee('e você não está acompanhando', false);
});

test('o recorte filtro=travados devolve so quem movimentou sem assinatura', function () {
    $travado = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00', 'monitorado' => false,
    ]);
    acervoMovimentacao($travado, 'Decisão proferida', '2026-06-20 06:00:00');

    $pago = acervoProcesso($this->user, '00012718872010826032', [
        'primeira_vez_em' => '2026-01-10 09:00:00',
        'monitorado' => true, 'monitorado_desde' => '2026-05-03 14:00:00',
    ]);
    acervoMovimentacao($pago, 'Outra decisão', '2026-06-20 06:00:00');

    $resp = $this->actingAs($this->user)
        ->get('/app/processos/acervo?modo=lista&filtro=travados')
        ->assertOk();

    $resp->assertSee($travado->numero_formatado, false)
        ->assertDontSee($pago->numero_formatado, false);
});

test('o filtro Com novidade sobrevive ao dreno do gate de cobertura', function () {
    // Regressão: o filtro usava `notificada_em IS NULL`, e o gate de cobertura passou a DRENAR essa
    // coluna em todo processo sem assinatura — o recorte que alimenta a oferta ficava vazio.
    $p = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00', 'monitorado' => false,
    ]);
    $mov = acervoMovimentacao($p, 'Decisão proferida', '2026-06-20 06:00:00');
    $mov->update(['notificada_em' => now()]);

    $this->actingAs($this->user)
        ->get('/app/processos/acervo?modo=lista&filtro=movimentados')
        ->assertOk()
        ->assertSee($p->numero_formatado, false);
});

test('o grupo do cliente conta quantos processos dele estao sem acompanhamento', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);

    foreach (['00419136220068260224', '00012718872010826032'] as $numero) {
        $p = acervoProcesso($this->user, $numero, [
            'cliente_id' => $cliente->id,
            'primeira_vez_em' => '2026-01-10 09:00:00',
            'monitorado' => false,
        ]);
        acervoMovimentacao($p, 'Decisão proferida', '2026-06-20 06:00:00');
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=clientes')
        ->assertOk()
        // PROCESSOS, não movimentações: a assinatura é por processo, e contar movimentação faria o
        // usuário esperar um número de cobranças que não é o que vai acontecer.
        ->assertSee('2 sem acompanhar', false);
});

// ── Reforma da linha: prazo no cabeçalho, ordenação, densidade ──────────────────

test('prazo JA INICIADO aparece como correndo no cabecalho da linha', function () {
    // O prazo era a informação mais cara do produto morando no rodapé cinza, a zona de menor
    // atenção. Um processo do acervo real anunciava "Prazo a partir de 05/08" no dia 06 — prazo
    // correndo sussurrando.
    $p = acervoProcesso($this->user, '00419136220068260224', ['monitorado' => true]);
    $mov = acervoMovimentacao($p, 'Certidão de Publicação Expedida', now()->subDay()->toDateTimeString());
    $mov->update(['prazo_inicio_em' => now()->subDays(2)->toDateString()]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        // Vocabulário unificado com o painel (`App\Support\PrazoRelativo`): a DISTÂNCIA, que
        // varia por linha, e a data ao lado — "PRAZO DESDE 03/08/2026" era constante em toda linha
        // com prazo e ainda divergia do bloco "Prazos em aberto", que dizia "há 2 dias".
        ->assertSee('Prazo há 2 dias', false)
        ->assertSee(now()->subDays(2)->format('d/m/Y'), false);
});

test('prazo FUTURO aparece como a comecar, nao como correndo', function () {
    $p = acervoProcesso($this->user, '00419136220068260224', ['monitorado' => true]);
    $mov = acervoMovimentacao($p, 'Certidão de Publicação Expedida', now()->subDay()->toDateTimeString());
    $mov->update(['prazo_inicio_em' => now()->addDays(5)->toDateString()]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('Prazo em 5 dias', false)
        ->assertDontSee('Prazo há', false);
});

test('processo TRAVADO nao mostra a data do prazo — e o que a trava esconde', function () {
    // A data do prazo é a informação que o cartão de oferta guarda de propósito. Imprimi-la no
    // cabeçalho da linha entregaria de graça exatamente o que se está vendendo.
    $p = acervoProcesso($this->user, '00419136220068260224', [
        'primeira_vez_em' => '2026-01-10 09:00:00', 'monitorado' => false,
    ]);
    $mov = acervoMovimentacao($p, 'Sentença publicada', '2026-06-20 06:00:00');
    $mov->update(['prazo_inicio_em' => now()->addDays(5)->toDateString()]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('Prazo em 5 dias', false)
        ->assertDontSee('Prazo há', false);
});

test('a varredura de referencia e dita UMA vez, e a linha so repete quando diverge', function () {
    $recente = acervoProcesso($this->user, '00419136220068260224', [
        'ultima_verificacao_em' => '2026-08-06 06:00:00',
    ]);
    acervoProcesso($this->user, '00012718872010826032', [
        // Ficou de fora do último lote: pode ser pausa ou tribunal fora do ar. É notícia.
        'ultima_verificacao_em' => '2026-07-20 06:00:00',
    ]);

    $resp = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')->assertOk();

    $resp->assertSee('Última varredura deste acervo', false)
        // A data do que ficou atrasado aparece na linha…
        ->assertSee('Verificado em 20/07/2026 06:00', false)
        // …e a do que está em dia, não: seriam 25 repetições do mesmo timestamp.
        ->assertDontSee('Verificado em 06/08/2026 06:00', false);

    expect($recente->fresh()->ultima_verificacao_em->format('d/m'))->toBe('06/08');
});

test('ordenacao por prazo poe o prazo mais recente primeiro, e sem prazo por ultimo', function () {
    $semPrazo = acervoProcesso($this->user, '00419136220068260224');
    acervoMovimentacao($semPrazo, 'Documento juntado');

    $comPrazo = acervoProcesso($this->user, '00012718872010826032');
    $mov = acervoMovimentacao($comPrazo, 'Certidão de Publicação');
    $mov->update(['prazo_inicio_em' => now()->subDay()->toDateString()]);

    $html = $this->actingAs($this->user)
        ->get('/app/processos/acervo?modo=lista&ordem=prazo')
        ->assertOk()
        ->getContent();

    // `NULLS LAST` explícito: no PostgreSQL o default de DESC é NULLS FIRST, e sem isso a primeira
    // página encheria de processo sem prazo justamente na ordenação por prazo.
    expect(strpos($html, $comPrazo->numero_formatado))
        ->toBeLessThan(strpos($html, $semPrazo->numero_formatado));
});

test('ordem forjada degrada para o padrao em vez de estourar', function () {
    acervoProcesso($this->user, '00419136220068260224');

    $this->actingAs($this->user)
        ->get('/app/processos/acervo?modo=lista&ordem=;drop%20table')
        ->assertOk()
        // O `<select>` volta marcando o padrão — prova que o valor forjado não passou.
        ->assertSee('value="utilidade" selected', false);
});

test('a densidade escolhida e LEMBRADA sem sujar as URLs seguintes', function () {
    $p = acervoProcesso($this->user, '00419136220068260224', ['foro' => 'Foro de Santos']);
    acervoMovimentacao($p, 'Documento juntado pela parte');

    // O marcador é a linha de CONTEXTO com `title=`: em detalhado ela é um parágrafo próprio (e o
    // atributo existe para o nome truncado poder ser lido inteiro); em compacto o contexto é
    // fundido na linha da classe, sem `title`. O rótulo "Última movimentação" não serve mais de
    // marcador — a faixa cinza saiu dos DOIS modos, porque fazia cada processo parecer dois itens.
    $marcador = 'title="Foro de Santos"';

    // Escolhe compacto uma vez…
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&densidade=compacto')
        ->assertOk()
        ->assertDontSee($marcador, false);

    // …e a próxima visita, SEM o parâmetro, continua compacta. Sessão e não query string: carregar
    // `densidade=` em todo link sujaria paginação e histórico do SPA, e bastaria um link sem o
    // parâmetro para a lista voltar sozinha ao outro modo.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee($marcador, false);

    // E volta quando ele pede.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&densidade=detalhado')
        ->assertOk()
        ->assertSee($marcador, false);
});

test('prazo antigo NAO vira badge vermelho — alarme sobre prazo morto queima o canal', function () {
    // Defeito pego no render de verificação: o acervo real mostrava "PRAZO DESDE 08/06/2026" em
    // vermelho no dia 06/08. `max(prazo_inicio_em)` traz o mais recente CONHECIDO, que pode ser de
    // meses atrás — e prazo processual dura 5 a 15 dias. Badge vermelho em prazo encerrado treina o
    // usuário a ignorar os que importam.
    $p = acervoProcesso($this->user, '00419136220068260224', ['monitorado' => true]);
    $mov = acervoMovimentacao($p, 'Certidão de Publicação Expedida');
    $mov->update([
        'prazo_inicio_em' => now()
            ->subDays(\App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS + 1)
            ->toDateString(),
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('Prazo há', false);
});

test('prazo dentro da janela da agenda continua aparecendo', function () {
    // A janela é `AgendaPrazos::DIAS_ATRAS` — a MESMA que a agenda usa para decidir o que ainda pode
    // estar em curso. Duas definições faziam as telas discordarem sobre o que está correndo.
    $p = acervoProcesso($this->user, '00419136220068260224', ['monitorado' => true]);
    $mov = acervoMovimentacao($p, 'Certidão de Publicação Expedida');
    $mov->update([
        'prazo_inicio_em' => now()
            ->subDays(\App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS - 1)
            ->toDateString(),
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('Prazo há', false);
});
