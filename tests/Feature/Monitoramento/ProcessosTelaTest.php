<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    // Só ESTE job é falsificado: a fila de teste é `sync`, então a varredura imediata que `ativar()`
    // despacha rodaria inline e faria a chamada paga dentro de um teste de ativação. O resto do
    // barramento (o `Bus::batch` da consulta) continua real.
    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
});

test('a listagem exige login', function () {
    $this->get('/app/processos')->assertRedirect('/login');
});

test('a listagem renderiza com acervo vazio sem quebrar', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('Nenhum processo ainda');
});

test('o painel cola lista na propria caixa: o drawer e o script do lote estao na tela', function () {
    // Mesma caixa do acervo (27/10/2026): colar 2+ números abre o drawer do lote, sem link próprio.
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('ou cole vários números', false)
        ->assertSee('id="modal-lote-cnj"', false)
        ->assertSee('/js/processos-lote-cnj.js', false);
});

test('o acervo cola lista na propria caixa: o drawer e o script do lote estao na tela', function () {
    // Caixa única (27/10/2026): colar 2+ números na caixa abre o drawer do lote, sem botão próprio.
    $this->actingAs($this->user)->get('/app/processos/acervo')
        ->assertOk()
        ->assertSee('ou cole vários números', false)
        ->assertSee('id="modal-lote-cnj"', false)
        ->assertSee('/js/processos-lote-cnj.js', false);
});

test('a listagem mostra o processo, a ultima movimentacao e o custo mensal', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
        'monitorado' => true,
    ]);
    // 🔴 Datas RELATIVAS, nunca literais. `_linha-processo` só desenha o selo de prazo dentro da
    // janela `AgendaPrazos::DIAS_ATRAS` (14 dias) — prazo mais velho que isso sumiu de propósito,
    // porque qualquer rito comum já fechou. Com `2026-08-03` cravado no teste, ele passou por 15
    // dias e virou vermelho sozinho em 2026-08-18, sem ninguém ter tocado no código: falha de
    // calendário lida como regressão custa mais que o teste vale.
    $inicioPrazo = now()->subDays(3)->startOfDay();
    $dataMovimentacao = now()->subDays(5)->toDateString();

    ProcessoMovimentacao::create([
        'processo_id' => $p->id, 'data' => $dataMovimentacao,
        'texto' => 'Certidão de Publicação Expedida',
        'hash' => ProcessoMovimentacao::hashDe($dataMovimentacao, 'Certidão de Publicação Expedida'),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'prazo_inicio_em' => $inicioPrazo->toDateString(),
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertSee('Execução Fiscal')
        ->assertSee('Certidão de Publicação Expedida')
        // Prazo em destaque: o valor está em avisar ANTES de ele começar a correr.
        //
        // Subiu para o CABEÇALHO da linha em 2026-08-06 (era um badge no rodapé cinza, a zona de
        // menor atenção) e em 2026-08-11 o texto passou a ser a DISTÂNCIA (`App\Support\
        // PrazoRelativo`), com a data ao lado: "PRAZO DESDE 03/08/2026" repetia igual em toda linha
        // com prazo — rótulo só se paga quando o valor varia — e divergia do painel, que já dizia
        // "há N dias" para o mesmo prazo.
        ->assertSee('Prazo há 3 dias')
        ->assertSee($inicioPrazo->format('d/m/Y'))
        // O preço vem do modal de monitorar (`_modais`), que formata com espaço comum — e não
        // pelo `Dinheiro::brl`, cujo NBSP faria a comparação falhar por um caractere invisível.
        ->assertSee('R$ 1,00</strong>', false)
        ->assertSee('por verificação');
});

test('badge de PAUSADO aparece — pausa silenciosa em produto de prazo e risco juridico', function () {
    Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'monitoramento_pausado_motivo' => 'saldo',
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('Pausado — sem saldo');
});

test('lacuna e declarada na tela, com as datas do buraco', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'monitorado' => true,
        'possivel_lacuna' => true,
        'lacuna_de' => '2026-07-12',
        'lacuna_ate' => '2026-07-29',
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")
        ->assertOk()
        ->assertSee('12/07/2026')
        ->assertSee('29/07/2026')
        ->assertSee('apenas as 5 últimas');
});

test('o detalhe mostra as peticoes — historico profundo que veio de graca na chamada paga', function () {
    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'extras' => ['peticoes_diversas' => [
            ['data' => '14/12/2015', 'tipo' => 'Pedido de Suspensão do Processo'],
            ['data' => '11/03/2015', 'tipo' => 'Pedido de Substituição de CDA'],
        ]],
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")
        ->assertOk()
        ->assertSee('Pedido de Substituição de CDA');
});

test('busca TEXTUAL filtra de verdade — nao devolve o acervo inteiro', function () {
    // Achado do code review: `normalizarNumero('trabalhista')` = '' e `LIKE '%%'` casa TODA linha
    // não-nula, então o OR virava trivialmente verdadeiro e a tela devolvia tudo fingindo ter
    // filtrado. Numa fila de trabalho isso leva o advogado a abrir o processo errado.
    foreach ([
        ['00419136220068260224', 'Execução Fiscal', 'Multas e demais Sanções'],
        ['15058994220208260344', 'Reclamação Trabalhista', 'Verbas Rescisórias'],
    ] as [$numero, $classe, $assunto]) {
        Processo::create([
            'user_id' => $this->user->id,
            'numero_cnj' => $numero,
            'numero_formatado' => Processo::formatarNumero($numero),
            'tribunal' => '8.26',
            'classe' => $classe,
            'assunto' => $assunto,
        ]);
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=Trabalhista')
        ->assertOk()
        ->assertSee('1505899-42.2020.8.26.0344')
        ->assertDontSee('0041913-62.2006.8.26.0224');

    // Busca por número continua funcionando pelo ramo de dígitos.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=0041913')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224')
        ->assertDontSee('1505899-42.2020.8.26.0344');
});

test('processo de outro usuario da 404 — acervo e por conta', function () {
    $outro = User::factory()->create();
    $p = Processo::create([
        'user_id' => $outro->id,
        'numero_cnj' => '00419136220068260224',
        'tribunal' => '8.26',
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$p->id}")->assertNotFound();
});

test('verificar-cobertura responde antes de cobrar', function () {
    $this->actingAs($this->user)
        ->postJson('/app/processos/verificar-cobertura', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk()
        ->assertJson(['coberto' => true, 'tribunal' => '8.26']);

    // Tribunal sem fonte: responde com motivo legível, não com um "não" seco.
    $this->actingAs($this->user)
        ->postJson('/app/processos/verificar-cobertura', ['numero' => '0000001-11.2024.8.06.0001'])
        ->assertOk()
        ->assertJson(['coberto' => false]);
});

test('monitorar recusa tribunal descoberto com 422', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0000001-11.2024.8.06.0001'])
        ->assertStatus(422)
        ->assertJsonPath('ok', false);

    expect(Processo::count())->toBe(0);
});

test('monitorar ativa e desmonitorar desliga sem apagar o historico', function () {
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk()
        ->json();

    expect(Processo::find($r['processo_id'])->monitorado)->toBeTrue();

    $this->actingAs($this->user)
        ->deleteJson("/app/processos/{$r['processo_id']}/monitorar")
        ->assertOk();

    // Acervo e timeline ficam: o usuário pagou por eles.
    expect(Processo::find($r['processo_id']))->not->toBeNull()
        ->and(Processo::find($r['processo_id'])->monitorado)->toBeFalse();
});

test('cliente_id de outra conta e recusado, nao descartado em silencio', function () {
    // Até 2026-09-16 o controller ZERAVA o id alheio e seguia: o processo nascia órfão e ninguém
    // ficava sabendo. Órfão custa uma chamada paga por processo (`Processo::chaveDeVarredura`) e
    // some das pastas do acervo — recusar é a resposta honesta.
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $outro = User::factory()->create();
    $clienteAlheio = \App\Models\Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Alheio',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', [
            'numero' => '0041913-62.2006.8.26.0224',
            'cliente_id' => $clienteAlheio->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'parte_de_outra_conta');

    expect(Processo::count())->toBe(0);
});

test('o modal de cobertura lista os tribunais atendidos e nao promete o que nao cobre', function () {
    $this->actingAs($this->user)->get('/app/processos')
        ->assertOk()
        ->assertSee('TJSP')
        // O texto do limite mudou quando a página `/app/processos/cobertura` virou o modal
        // `x-modal-cobertura` (2026-09-01) — a asserção ficou apontando para a frase da página
        // apagada. O que o teste guarda é a PROMESSA: a tela diz o que não cobre.
        ->assertSee('Cobertura em expansão');
});

// ── Grau na linha: só aparece quando o acervo tem as DUAS instâncias ─────────────

/** Processo do acervo, com o grau explícito. */
function processoNoGrau(User $user, int $grau, string $cnj, string $formatado, string $classe): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $cnj,
        'numero_formatado' => $formatado,
        'tribunal' => '8.26',
        'grau' => $grau,
        'classe' => $classe,
    ]);
}

/*
 * 🔴 Regra desta view, escrita no cabeçalho dela: "rótulo só se paga quando o valor varia".
 * Foi por isso que a faixa de 6 colunas caiu em 2026-08-06 — `tribunal` tinha UM valor distinto
 * em 82 processos.
 *
 * O grau era um desses: enquanto o acervo do TJSP vinha só do 1º grau, imprimir "1º grau" em toda
 * linha seria a mesma coluna morta de volta. Desde 2026-09-06 o 2º grau entrou (25 recursos ao
 * lado de 30 processos de origem, no MESMO cliente) e o usuário não tinha como saber qual era
 * qual — os dois são "8.26" e a classe nem sempre denuncia.
 */
test('o grau aparece na linha quando o acervo tem as duas instancias', function () {
    processoNoGrau($this->user, 1, '10000011120208260100', '1000001-11.2020.8.26.0100', 'Procedimento Comum');
    processoNoGrau($this->user, 2, '20000022220218260000', '2000002-22.2021.8.26.0000', 'Apelação Cível');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('1º grau')
        ->assertSee('2º grau');
});

test('previa identifica a instancia mesmo quando a pagina tem apenas um grau', function () {
    processoNoGrau($this->user, 1, '10000011120208260100', '1000001-11.2020.8.26.0100', 'Procedimento Comum');
    processoNoGrau($this->user, 1, '10000033320208260100', '1000003-33.2020.8.26.0100', 'Execução Fiscal');

    // A identificação permanece estável ao paginar e ao filtrar a carteira.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('1º grau');
});

/*
 * Dentro do GRUPO de um cliente as instâncias ganham subtítulo. Só ali, e a distinção importa:
 *
 *  - a lista plana é FILA DE TRABALHO, ordenada por urgência (`ORDEM_PADRAO = utilidade`).
 *    Agrupar por grau nela enterraria um prazo de amanhã do 2º grau embaixo de trinta processos
 *    sem prazo do 1º — quebraria a promessa central do produto para ganhar arrumação;
 *  - o grupo do cliente é CARTEIRA. Ali "o que ele tem em cada instância" é a leitura natural,
 *    e a ordenação por urgência continua valendo DENTRO de cada bloco.
 */
test('o grupo do cliente separa as instancias em blocos', function () {
    $cliente = App\Models\Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '29979036000140',
        'nome' => 'INSS',
    ]);

    foreach ([[1, '10000011120208260100', '1000001-11.2020.8.26.0100'], [2, '20000022220218260000', '2000002-22.2021.8.26.0000']] as [$grau, $cnj, $fmt]) {
        processoNoGrau($this->user, $grau, $cnj, $fmt, 'Classe '.$grau)
            ->update(['cliente_id' => $cliente->id]);
    }

    $this->actingAs($this->user)
        ->get('/app/processos/grupo?alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->assertSee('1º grau')
        ->assertSee('2º grau')
        // O subtítulo diz QUANTOS, senão o bloco não informa nada que o selo já não dissesse.
        ->assertSee('1 processo');
});

// ── Filtro por tribunal e grau: o recorte de que a vigilância precisa ────────────

/*
 * A vigilância é uma assinatura de **parte × tribunal × grau** — é isso que o cliente paga. Sem
 * estes dois filtros, um link vindo de lá cairia no acervo inteiro da parte (1.246 processos
 * medidos no INSS, com 1.106 do 1º grau misturados aos 140 do 2º) e não mostraria o que aquela
 * assinatura de fato vigia.
 *
 * ⚠️ O recorte é do LINK, não do acervo: quem entra por `/app/processos/acervo` continua vendo
 * tudo. Filtro ausente não filtra.
 */
test('o acervo recorta por grau quando pedido', function () {
    processoNoGrau($this->user, 1, '10000011120208260100', '1000001-11.2020.8.26.0100', 'Procedimento Comum');
    processoNoGrau($this->user, 2, '20000022220218260000', '2000002-22.2021.8.26.0000', 'Apelação Cível');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&grau=2')
        ->assertOk()
        ->assertSee('2000002-22.2021.8.26.0000')
        ->assertDontSee('1000001-11.2020.8.26.0100');
});

test('o acervo recorta por tribunal quando pedido', function () {
    processoNoGrau($this->user, 1, '10000011120208260100', '1000001-11.2020.8.26.0100', 'Procedimento Comum');
    $outro = processoNoGrau($this->user, 1, '10000044420208130024', '1000004-44.2020.8.13.0024', 'Execução');
    $outro->update(['tribunal' => '8.13']);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&tribunal=8.13')
        ->assertOk()
        ->assertSee('1000004-44.2020.8.13.0024')
        ->assertDontSee('1000001-11.2020.8.26.0100');
});

test('sem filtro o acervo continua mostrando TUDO', function () {
    processoNoGrau($this->user, 1, '10000011120208260100', '1000001-11.2020.8.26.0100', 'Procedimento Comum');
    processoNoGrau($this->user, 2, '20000022220218260000', '2000002-22.2021.8.26.0000', 'Apelação Cível');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('1000001-11.2020.8.26.0100')
        ->assertSee('2000002-22.2021.8.26.0000');
});

test('grau invalido e ignorado, nao zera a lista', function () {
    processoNoGrau($this->user, 1, '10000011120208260100', '1000001-11.2020.8.26.0100', 'Procedimento Comum');

    // Só 1 e 2 existem. Valor fora disso não pode virar `where grau = 9` e devolver vazio — o
    // usuário leria "não tenho processos" sobre um acervo cheio.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&grau=9')
        ->assertOk()
        ->assertSee('1000001-11.2020.8.26.0100');
});

test('seletores de clientes mostram PF, PJ e cadastros incompletos sem expor outra conta', function (string $rota) {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);

    $casos = [
        ['tipo_pessoa' => 'PF', 'documento' => '12345678901', 'nome' => 'Ana <Silva>', 'razao_social' => null, 'rotulo' => 'Ana <Silva>'],
        ['tipo_pessoa' => 'PJ', 'documento' => '02558157000162', 'razao_social' => 'Empresa Exemplo', 'rotulo' => 'Empresa Exemplo'],
        ['tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'nome_fantasia' => 'Fantasia Exemplo', 'rotulo' => 'Fantasia Exemplo'],
        ['tipo_pessoa' => 'PF', 'documento' => '98765432100', 'nome' => '   ', 'rotulo' => '987.654.321-00'],
    ];
    $esperados = [];
    foreach ($casos as $caso) {
        $rotulo = $caso['rotulo'];
        unset($caso['rotulo']);
        $cliente = Cliente::create(['user_id' => $this->user->id, 'ativo' => true] + $caso);
        $esperados[$cliente->id] = $rotulo ?? 'Cliente #'.$cliente->id;
    }
    $outro = Cliente::create([
        'user_id' => User::factory()->create()->id,
        'tipo_pessoa' => 'PF', 'documento' => '11122233344', 'nome' => 'Cliente de outra conta',
    ]);

    $resposta = $this->actingAs($this->user)->get($rota)->assertOk();
    foreach (['select-cliente-processo', 'select-cliente-busca'] as $seletor) {
        preg_match('/<select\b[^>]*id="'.preg_quote($seletor, '/').'"[^>]*>.*?<\/select>/s', $resposta->getContent(), $trecho);
        expect($trecho)->not->toBeEmpty();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$trecho[0]);
        $xpath = new DOMXPath($dom);
        $opcoes = [];
        // `//option`, não `/option`: desde 2026-09-16 o seletor de pasta agrupa as opções em
        // `<optgroup>` (Minha empresa / Clientes), e o filho direto do `<select>` é o grupo.
        foreach ($xpath->query('//select[@id="'.$seletor.'"]//option[@value!=""]') as $opcao) {
            $opcoes[$opcao->getAttribute('value')] = trim($opcao->textContent);
        }
        foreach ($esperados as $id => $rotulo) {
            expect($opcoes[$id] ?? null)->toBe($rotulo);
        }
        expect($opcoes)->not->toHaveKey($outro->id);
        expect(array_filter($opcoes, fn ($rotulo) => $rotulo === ''))->toBeEmpty();
    }
})->with(['/app/processos', '/app/processos/acervo']);
