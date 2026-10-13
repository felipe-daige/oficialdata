<?php

use App\Models\Processo;
use App\Models\ProcessoVinculo;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Monitoramento\VinculosProcesso;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Apensos, numeração alternativa e área — dado que a fonte já entregava e o produto descartava.
 *
 * Specs: docs/verticais/advocacia/feats/apensos-e-processos-ligados.md ·
 *        docs/verticais/advocacia/feats/busca-por-numeracao-antiga.md ·
 *        docs/verticais/advocacia/feats/area-e-controle.md
 */
beforeEach(function () {
    // Motor de cobrança POR VERIFICAÇÃO: o Gratuito virou mensal em 2026-10-08 (ver o helper).
    gratuitoPorVerificacao();
    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->fonte = new TjspPrimeiroGrauFonte;
    $this->persistencia = app(PersistenciaProcessos::class);
    $this->vinculos = app(VinculosProcesso::class);
});

/** Processo com os campos de vínculo/numeração já em `extras`, como a captura grava. */
function processoComExtras(int $userId, string $numero, array $extras, array $atributos = []): Processo
{
    return Processo::create([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'extras' => $extras,
    ] + $atributos);
}

test('apensos do corpo real viram vinculos, com classe, motivo e data', function () {
    // Shape real do acervo de produção (execução da pena com apensos por soma de penas).
    $processo = processoComExtras($this->user->id, '00080400820248260041', [
        'apensos' => [
            ['numero' => '0001748-87.2026.8.26.0509', 'classe' => 'Execução da Pena', 'motivo' => 'Soma de penas.', 'apensamento' => '23/07/2026'],
            ['numero' => '0015242-36.2024.8.26.0041', 'classe' => 'Execução da Pena', 'motivo' => '', 'apensamento' => '30/07/2025'],
        ],
    ]);

    expect($this->vinculos->sincronizar($processo))->toBe(2);

    $primeiro = ProcessoVinculo::where('numero_cnj', '00017488720268260509')->firstOrFail();

    expect($primeiro->tipo)->toBe(ProcessoVinculo::TIPO_APENSO)
        ->and($primeiro->classe)->toBe('Execução da Pena')
        ->and($primeiro->motivo)->toBe('Soma de penas.')
        // `DataBr::parse`, não `Carbon::parse`: 23/07 seria lido como 7 de novembro… ou erro.
        ->and($primeiro->vinculado_em->toDateString())->toBe('2026-07-23')
        ->and($primeiro->numeroFormatado())->toBe('0001748-87.2026.8.26.0509');

    // Motivo vazio não vira string vazia no banco — `-` e '' são o "sem motivo" do e-SAJ.
    expect(ProcessoVinculo::where('numero_cnj', '00152423620248260041')->value('motivo'))->toBeNull();
});

test('apensado (ponta inversa) vira vinculo de tipo proprio', function () {
    $processo = processoComExtras($this->user->id, '10003368520208260357', [
        'apensado' => '1002285-81.2019.8.26.0357',
    ]);

    $this->vinculos->sincronizar($processo);

    $vinculo = ProcessoVinculo::firstOrFail();

    expect($vinculo->tipo)->toBe(ProcessoVinculo::TIPO_APENSADO_A)
        ->and($vinculo->numero_cnj)->toBe('10022858120198260357')
        ->and($vinculo->rotulo())->toBe('Este processo está apensado a');
});

test('as duas pontas se ligam quando os dois processos estao no acervo', function () {
    // O corpus prova a reciprocidade: A lista B em `apensos` e B aponta A em `apensado`.
    $a = processoComExtras($this->user->id, '10011365120248260009', [
        'apensos' => [['numero' => '1016759-92.2023.8.26.0009', 'classe' => 'Procedimento Comum Cível', 'apensamento' => '15/03/2024']],
    ]);
    $this->vinculos->sincronizar($a);

    // Ainda não há a outra ponta no acervo: o vínculo existe, mas sem id.
    expect(ProcessoVinculo::first()->processo_ligado_id)->toBeNull();

    $b = processoComExtras($this->user->id, '10167599220238260009', ['apensado' => '1001136-51.2024.8.26.0009']);
    $this->vinculos->sincronizar($b);

    // O apenso costuma entrar no acervo DEPOIS do principal (relação paginada e instável). Sem
    // religar, o vínculo ficaria "fora do acervo" para sempre, com o processo já lá.
    expect(ProcessoVinculo::where('processo_id', $a->id)->value('processo_ligado_id'))->toBe($b->id)
        ->and(ProcessoVinculo::where('processo_id', $b->id)->value('processo_ligado_id'))->toBe($a->id);
});

test('revarredura nao duplica vinculo', function () {
    $processo = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'classe' => 'Embargos à Execução Fiscal', 'apensamento' => '24/02/2025']],
    ]);

    $this->vinculos->sincronizar($processo);
    $this->vinculos->sincronizar($processo);
    $this->vinculos->sincronizar($processo);

    expect(ProcessoVinculo::count())->toBe(1);
});

test('vinculo que a fonte parou de declarar NAO e apagado', function () {
    $processo = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'apensamento' => '24/02/2025']],
    ]);
    $this->vinculos->sincronizar($processo);

    // A varredura seguinte veio sem `apensos`. Omissão não prova desapensamento — a paginação
    // instável do e-SAJ já provou que ausência ≠ inexistência.
    $processo->update(['extras' => []]);
    $this->vinculos->sincronizar($processo);

    expect(ProcessoVinculo::count())->toBe(1);
});

test('apenso descoberto so aparece quando o processo e monitorado', function () {
    $processo = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'apensamento' => '24/02/2025']],
    ], ['monitorado' => false]);
    $this->vinculos->sincronizar($processo);

    // Sem monitoramento não há cobertura para ser falsa.
    expect($processo->fresh()->load('vinculos.ligado')->apensosDescobertos())->toHaveCount(0);

    $processo->update(['monitorado' => true]);
    expect($processo->fresh()->load('vinculos.ligado')->apensosDescobertos())->toHaveCount(1);
});

test('apenso monitorado sai da lista de descobertos', function () {
    $principal = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'apensamento' => '24/02/2025']],
    ], ['monitorado' => true]);
    $apenso = processoComExtras($this->user->id, '00089235720098260565', [], ['monitorado' => true]);

    $this->vinculos->sincronizar($principal);
    $this->vinculos->religarPendentes($apenso);

    expect($principal->fresh()->load('vinculos.ligado')->apensosDescobertos())->toHaveCount(0);
});

test('outros_numeros vira lista limpa — sem o proprio numero e sem duplicata', function () {
    // Corpus real: a string traz o próprio número CNJ repetido junto das numerações antigas.
    $processo = processoComExtras($this->user->id, '00106934019958260286', [
        'outros_numeros' => '286.01.1995.010693, 8880-1995, 0010693-40.1995.8.26.0286',
    ]);

    $numeros = $this->vinculos->numerosAlternativos($processo);

    expect($numeros['lista'])->toBe(['286.01.1995.010693', '8880-1995'])
        ->and($numeros['busca'])->toBe('286011995010693,88801995');
});

test('processo sem outros_numeros nao quebra e nao inventa lista', function () {
    $processo = processoComExtras($this->user->id, '00419136220068260224', []);

    expect($this->vinculos->numerosAlternativos($processo))->toBe(['lista' => [], 'busca' => null]);
});

test('a persistencia promove area e numeracao alternativa para coluna', function () {
    $raw = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json')), true);

    $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    $processo = Processo::firstOrFail();

    expect($processo->area)->toBe('Cível')
        // O corpus deste processo traz a numeração local antiga ao lado do CNJ.
        ->and($processo->numeros_alternativos)->toBe(['224.01.2006.041913'])
        ->and($processo->numeros_busca)->toBe('224012006041913')
        // `controle` fica em extras: é conferência documental, não dimensão de filtro.
        ->and($processo->extras)->toHaveKey('controle');
});

test('busca do acervo acha o processo pela numeracao FISICA antiga', function () {
    // A dor real: processo de 1995 vive na pasta do escritório pela numeração física, e digitar
    // esse número não achava nada — `286011995010693` tem 15 dígitos e nunca casaria com o CNJ.
    processoComExtras($this->user->id, '00106934019958260286', [], [
        'numeros_alternativos' => ['286.01.1995.010693'],
        'numeros_busca' => '286011995010693',
        'classe' => 'Execução Fiscal',
    ]);
    processoComExtras($this->user->id, '00419136220068260224', [], ['classe' => 'Execução Fiscal']);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=286.01.1995.010693')
        ->assertOk()
        ->assertSee('0010693-40.1995.8.26.0286')
        ->assertDontSee('0041913-62.2006.8.26.0224');
});

test('filtro por area recorta o acervo e nao vaza entre usuarios', function () {
    processoComExtras($this->user->id, '00106934019958260286', [], ['area' => 'Cível']);
    processoComExtras($this->user->id, '00080400820248260041', [], ['area' => 'Criminal']);

    $outro = User::factory()->create();
    processoComExtras($outro->id, '10011365120248260009', [], ['area' => 'Criminal']);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&area=Criminal')
        ->assertOk()
        ->assertSee('0008040-08.2024.8.26.0041')
        ->assertDontSee('0010693-40.1995.8.26.0286')
        ->assertDontSee('1001136-51.2024.8.26.0009');
});

test('o detalhe declara o apenso fora do monitoramento — cobertura falsa e o defeito', function () {
    $processo = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'classe' => 'Embargos à Execução Fiscal', 'apensamento' => '24/02/2025']],
        'controle' => '2025/023962',
    ], ['monitorado' => true, 'primeira_vez_em' => now()]);

    $this->vinculos->sincronizar($processo);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('Processos ligados')
        ->assertSee('0008923-57.2009.8.26.0565')
        ->assertSee('Embargos à Execução Fiscal')
        // O aviso é o ponto: pagar pelo feito e não pelo apenso onde a decisão sai.
        ->assertSee('fora do monitoramento')
        ->assertSee('2025/023962');
});

test('apensamento entra na linha do tempo como fato datado', function () {
    $processo = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [[
            'numero' => '0008923-57.2009.8.26.0565',
            'classe' => 'Embargos à Execução Fiscal',
            'motivo' => 'Dependência.',
            'apensamento' => '24/02/2025',
        ]],
    ]);

    $this->vinculos->sincronizar($processo);

    $linha = app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)->montar($processo->fresh());
    $evento = $linha->firstWhere('tipo', 'apensamento');

    // O bloco "Processos ligados" diz o ESTADO; a trilha diz o FATO, no dia em que aconteceu.
    expect($evento)->not->toBeNull()
        ->and($evento['grupo'])->toBe('alteracao')
        ->and($evento['badge'])->toBe('Apensamento')
        ->and($evento['data']->toDateString())->toBe('2025-02-24')
        ->and($evento['titulo'])->toBe('Outro processo foi apensado a este')
        ->and($evento['texto'])->toContain('0008923-57.2009.8.26.0565')
        ->and($evento['texto'])->toContain('Dependência.');

    // Entra na contagem do chip do grupo — senão o filtro esconderia o evento sem dizer.
    expect(app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)->contagens($linha)['alteracao'])->toBe(1);
});

test('a ponta inversa muda o titulo do evento, nao o grupo', function () {
    $processo = processoComExtras($this->user->id, '10003368520208260357', []);

    // A ponta inversa (`apensado`) chega da fonte SEM data — o vínculo aqui é montado com data
    // para exercitar o mapeamento do título, que é o que este teste cobre.
    ProcessoVinculo::create([
        'processo_id' => $processo->id,
        'numero_cnj' => '10022858120198260357',
        'tipo' => ProcessoVinculo::TIPO_APENSADO_A,
        'vinculado_em' => '2021-01-10',
    ]);

    $evento = app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)
        ->montar($processo->fresh())
        ->firstWhere('tipo', 'apensamento');

    expect($evento['titulo'])->toBe('Este processo foi apensado a outro')
        ->and($evento['grupo'])->toBe('alteracao');
});

test('apensamento sem data NAO entra na trilha', function () {
    // Sem data não há lugar numa trilha ordenada, e usar a data da captura poria o apensamento no
    // dia errado — inventar posição é pior que omitir o evento (o bloco de vínculos segue lá).
    $processo = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'classe' => 'Embargos à Execução Fiscal']],
    ]);

    $this->vinculos->sincronizar($processo);

    expect(ProcessoVinculo::first()->vinculado_em)->toBeNull()
        ->and(app(\App\Services\Monitoramento\LinhaDoTempoProcesso::class)->montar($processo->fresh())
            ->firstWhere('tipo', 'apensamento'))->toBeNull();
});

test('numeracao de OUTRO tribunal e marcada; a numeracao local antiga nao', function () {
    // Processo do TJSP (8.26) cuja numeração alternativa aponta o TJPR (8.16) — o corpus tem o
    // caso. Procurar andamento desse número nesta vara é tempo perdido.
    $processo = processoComExtras($this->user->id, '00106934019958260286', [], [
        'numeros_alternativos' => ['286.01.1995.010693', '0001234-56.2015.8.16.0001'],
    ]);

    $detalhados = $processo->numerosAlternativosDetalhados();

    // Numeração local antiga não tem os 20 dígitos do CNJ: tribunal inobservável, sem marca.
    expect($detalhados[0]['outro_tribunal'])->toBeFalse()
        ->and($detalhados[0]['sigla'])->toBeNull()
        ->and($detalhados[1]['outro_tribunal'])->toBeTrue()
        ->and($detalhados[1]['segmento'])->toBe('8.16')
        ->and($detalhados[1]['sigla'])->toBe('TJPR');
});

test('numeracao alternativa do MESMO tribunal nao vira alerta', function () {
    $processo = processoComExtras($this->user->id, '00106934019958260286', [], [
        'numeros_alternativos' => ['0041913-62.2006.8.26.0224'],
    ]);

    expect($processo->numerosAlternativosDetalhados()[0]['outro_tribunal'])->toBeFalse();
});

test('o detalhe mostra a sigla do outro tribunal ao lado do numero', function () {
    $processo = processoComExtras($this->user->id, '00106934019958260286', [], [
        'numeros_alternativos' => ['0001234-56.2015.8.16.0001'],
        'primeira_vez_em' => now(),
    ]);

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('Também consta como')
        ->assertSee('0001234-56.2015.8.16.0001')
        ->assertSee('TJPR');
});

test('a area aparece na linha QUANDO FILTRADA — o filtro fica conferivel na tela', function () {
    processoComExtras($this->user->id, '00080400820248260041', [], ['area' => 'Criminal']);
    processoComExtras($this->user->id, '00419136220068260224', [], ['area' => 'Cível']);

    // `title=` é do atributo da linha de contexto; a opção do `<select>` do filtro não tem atributo
    // algum, então esta asserção prova que a ÁREA está na linha, não só no filtro.
    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&area=Criminal')
        ->assertOk()
        ->assertSee('title="Criminal', false);
});

test('sem filtro de area ela NAO entra na linha, nem em acervo de duas areas', function () {
    // "Acervo com mais de uma área" foi tentado como regra e não serve: o acervo medido tem 2 áreas
    // distintas mas 98% de um valor só, e a regra reimprimia "Cível" em 24 das 25 linhas — a coluna
    // morta que a reforma de 2026-08-06 removeu, voltando por outra porta.
    processoComExtras($this->user->id, '00080400820248260041', [], ['area' => 'Criminal']);
    processoComExtras($this->user->id, '00419136220068260224', [], ['area' => 'Cível']);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('title="Criminal', false)
        ->assertDontSee('title="Cível', false);
});

// ── Lacunas de cobertura fechadas para o code review ────────────────────────────
//
// `modo=lista` explícito em todo teste de FILTRO: o objeto aqui é o recorte (busca/área), não a
// forma de exibir. O default do acervo é decisão de produto e já mudou uma vez (virou `clientes`
// em 2026-08-03); amarrar o teste de filtro a ele faz a suíte quebrar por uma mudança que não
// tem relação com o que se está afirmando.

test('numeracao alternativa acha COM e SEM mascara — o mesmo resultado', function () {
    processoComExtras($this->user->id, '00106934019958260286', [], [
        'numeros_alternativos' => ['286.01.1995.010693'],
        'numeros_busca' => '286011995010693',
        'classe' => 'Execução Fiscal',
    ]);

    // O usuário digita como está na pasta dele — com ponto, sem ponto, com traço. A busca compara
    // por DÍGITOS justamente porque a forma varia e nenhuma delas é a canônica.
    foreach (['286.01.1995.010693', '286011995010693', '286.01.1995-010693'] as $termo) {
        $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca='.urlencode($termo))
            ->assertOk()
            ->assertSee('0010693-40.1995.8.26.0286');
    }
});

test('busca TEXTUAL nao devolve o acervo inteiro — regressao do LIKE vazio', function () {
    // O bug: termo sem dígito normaliza para string vazia e `LIKE '%%'` casa TODA linha não-nula.
    // O OR virava trivialmente verdadeiro e a tela devolvia o acervo inteiro fingindo ter
    // filtrado — numa fila de trabalho isso leva o advogado ao processo errado.
    processoComExtras($this->user->id, '00106934019958260286', [], [
        'classe' => 'Execução Fiscal',
        'numeros_busca' => '286011995010693',
    ]);
    processoComExtras($this->user->id, '00080400820248260041', [], [
        'classe' => 'Execução da Pena',
        'numeros_busca' => '999888777',
    ]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=fiscal')
        ->assertOk()
        ->assertSee('0010693-40.1995.8.26.0286')
        ->assertDontSee('0008040-08.2024.8.26.0041');
});

test('processo sem numeracao alternativa nao some da busca textual', function () {
    // `numeros_busca` NULL não pode excluir a linha do OR — o processo sem numeração antiga é a
    // maioria do acervo (30 de 50 em produção).
    processoComExtras($this->user->id, '00419136220068260224', [], ['classe' => 'Execução Fiscal']);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&busca=Execução')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224');

    // E o detalhe abre sem o bloco "Também consta como", em vez de quebrar.
    $processo = Processo::firstOrFail();
    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('Também consta como');
});

test('o filtro de area COMBINA com busca e com monitorados, sem se anular', function () {
    processoComExtras($this->user->id, '00106934019958260286', [], [
        'area' => 'Cível', 'classe' => 'Execução Fiscal', 'monitorado' => true,
    ]);
    // Mesma área e mesma classe, mas NÃO monitorado: só o terceiro filtro o separa.
    processoComExtras($this->user->id, '00419136220068260224', [], [
        'area' => 'Cível', 'classe' => 'Execução Fiscal', 'monitorado' => false,
    ]);
    // Monitorado e mesma classe, mas outra área.
    processoComExtras($this->user->id, '00080400820248260041', [], [
        'area' => 'Criminal', 'classe' => 'Execução Fiscal', 'monitorado' => true,
    ]);

    // Os três filtros são AND. Um deles vencendo os outros devolveria uma lista que o usuário
    // leria como "é só isto que existe" — e agiria em cima disso.
    $this->actingAs($this->user)
        ->get('/app/processos/acervo?modo=lista&area=C%C3%ADvel&busca=Execu%C3%A7%C3%A3o&filtro=monitorados')
        ->assertOk()
        ->assertSee('0010693-40.1995.8.26.0286')
        ->assertDontSee('0041913-62.2006.8.26.0224')
        ->assertDontSee('0008040-08.2024.8.26.0041');
});

test('processo SEM area nao some da lista nem quebra a tela', function () {
    // Outra fonte processual pode não mandar `area`. A linha tem que continuar aparecendo, com o
    // buraco marcado — sumir seria esconder processo do acervo por ausência de metadado.
    processoComExtras($this->user->id, '00419136220068260224', [], ['area' => null]);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('0041913-62.2006.8.26.0224');

    $processo = Processo::firstOrFail();
    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")->assertOk();
});

test('o select de area lista só as areas do PROPRIO acervo', function () {
    processoComExtras($this->user->id, '00106934019958260286', [], ['area' => 'Cível']);

    // Área que só existe na conta de outro usuário não pode aparecer no filtro deste: ofereceria
    // uma opção que devolve zero e ainda vazaria a existência do dado alheio.
    $outro = User::factory()->create();
    processoComExtras($outro->id, '00080400820248260041', [], ['area' => 'Previdenciário']);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo')->assertOk()->getContent();

    expect($html)->toContain('value="Cível"')
        ->and($html)->not->toContain('Previdenciário');
});

test('monitorar o APENSO cria assinatura propria e cobra o unitario da faixa', function () {
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'advocacia.fontes_publicas_liberadas' => ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
    ]);
    // A varredura imediata rodaria inline na fila `sync` e faria chamada paga dentro do teste.
    \Illuminate\Support\Facades\Bus::fake([\App\Jobs\VarrerProcessosJob::class]);

    $this->user->forceFill(['credits' => 500])->saveQuietly();

    $pasta = donoTeste($this->user->id);
    $principal = processoComExtras($this->user->id, '00139313020008260565', [
        'apensos' => [['numero' => '0008923-57.2009.8.26.0565', 'apensamento' => '24/02/2025']],
    ], ['monitorado' => true, 'monitorado_desde' => now(), 'cliente_id' => $pasta]);
    $this->vinculos->sincronizar($principal);

    // O apenso é assinatura PRÓPRIA: um processo = uma linha = uma cobrança. Vir "de graça junto"
    // do principal quebraria a unidade de cobrança e faria o produto entregar vigilância que não
    // precifica — que é o oposto do defeito que a feature 1 existe para expor.
    $r = app(\App\Services\Monitoramento\MonitorarProcessoService::class)
        ->ativar($this->user, '0008923-57.2009.8.26.0565');

    expect($r['ok'])->toBeTrue();

    $apenso = Processo::where('numero_cnj', '00089235720098260565')->firstOrFail();

    expect($apenso->monitorado)->toBeTrue()
        ->and($apenso->id)->not->toBe($principal->id)
        // 🔴 Regressão do bug de produção (2026-09-10): o botão "Monitorar também" manda só o
        // número, e os três apensos do user 1 nasceram SEM pasta — cada um virando uma chamada
        // paga própria. O apenso herda a pasta do principal (`ParteDoProcesso`, degrau 3).
        ->and($apenso->cliente_id)->toBe($pasta)
        ->and($apenso->cliente_id)->toBe($principal->cliente_id)
        // Dois monitorados ⇒ dois na conta da carteira, cada um pelo mesmo preço por verificação.
        ->and(Processo::where('user_id', $this->user->id)->where('monitorado', true)->count())->toBe(2);

    $precos = app(\App\Services\Monitoramento\PrecoMonitoramento::class);
    $user = $this->user->fresh();

    // Projeção da carteira = soma das verificações de cada processo, no ritmo de cada um.
    expect($precos->mensalEstimadoDe($user))->toBe(round(
        Processo::where('user_id', $user->id)->where('monitorado', true)
            ->get()
            ->sum(fn ($p) => $precos->varredurasPorMes($p->frequencia_dias)) * $precos->porVarreduraDe($user),
        2,
    ));

    // E o aviso de cobertura falsa some: era exatamente o buraco que o botão fecha.
    expect($principal->fresh()->load('vinculos.ligado')->apensosDescobertos())->toHaveCount(0);
});
