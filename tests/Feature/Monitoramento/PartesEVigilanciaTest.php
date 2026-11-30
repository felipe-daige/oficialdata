<?php

use App\Jobs\VarrerVigilanciasParteJob;
use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\CobrancaMonitoramento;
use App\Services\Monitoramento\PolosProcesso;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Partes acionáveis + vigilância da parte.
 *
 * Specs: docs/verticais/advocacia/feats/partes-do-processo.md · docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
beforeEach(function () {
    Notification::fake();
    // A fila de teste é sync. A assinatura só deve provar o dispatch; os testes específicos do
    // job chamam `handle()` diretamente para não fazer uma consulta paga em todo teste de tela.
    Bus::fake([VarrerVigilanciasParteJob::class]);
    // Estes testes descrevem a tabela MENSAL por cadência (`precosLegados`), que segue valendo
    // para os contratos anteriores a 18/10/2026. A cobrança por verificação, que é o padrão das
    // contratações novas, tem arquivo próprio: VigilanciaPrecoPorVerificacaoTest.
    config(['monitoramento_processos.vigilancia_parte.cobranca_por_verificacao' => false]);
    $this->user = User::factory()->create();
    // A pasta virou obrigatória: processo não nasce sem cliente/participante
    // (`ParteDoProcesso`). O helper dá um dono válido sem inflar a carteira — quem TESTA o
    // vínculo passa o id explícito.
    donoTeste($this->user->id);
    $this->polos = app(PolosProcesso::class);
});

/**
 * Liga o gate das fontes InfoSimples e libera as processuais do TJSP.
 *
 * `pronta()` exige `consultas.infosimples_ativo` + token E a chave estar em
 * `advocacia.fontes_publicas_liberadas`. Sem isso `fontesVendaveis()` volta vazio e a cobertura
 * some — todo teste de assinatura passaria por acidente, recusando por "tribunal não atendido".
 */
function ligarFontesProcessuais(): void
{
    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'token-de-teste',
        'advocacia.fontes_publicas_liberadas' => array_unique(array_merge(
            (array) config('advocacia.fontes_publicas_liberadas', []),
            ['tjsp_primeiro_grau', 'tjsp_segundo_grau'],
        )),
    ]);
}

function processoComPolos(int $userId, array $polos, string $numero = '00419136220068260224'): Processo
{
    return Processo::create([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.26',
        'classe' => 'Execução Fiscal',
        'polos' => $polos,
    ]);
}

// ── Partes: parser ──────────────────────────────────────────────────────────────

test('separa nome e advogados do texto REAL do corpus', function () {
    // Shape real do acervo de produção.
    $processo = processoComPolos($this->user->id, [
        'reqdo' => 'Usina Conquista do Pontal S/A Advogado:  Luiz Felipe Lelis Costa   Advogada:  Maitê Campos de Magalhães Gomes',
        'reqte' => 'Grazielli Aparecida Ruano Perez Advogado:  Luiz Claúdio Ubida de Souza',
    ]);

    $partes = collect($this->polos->legiveis($processo))->keyBy('papel');

    expect($partes['reqdo']['nome'])->toBe('Usina Conquista do Pontal S/A')
        // "Advogada:" (feminino) também é marcador — regex só com "Advogado" perderia metade.
        ->and($partes['reqdo']['advogados'])->toBe(['Luiz Felipe Lelis Costa', 'Maitê Campos de Magalhães Gomes'])
        ->and($partes['reqdo']['polo'])->toBe('passivo')
        ->and($partes['reqte']['advogados'])->toHaveCount(1)
        ->and($partes['reqte']['polo'])->toBe('ativo');
});

test('polo SEM advogado nao e estragado pelo parser', function () {
    // 20 dos 67 polos do acervo não têm advogado no texto.
    $processo = processoComPolos($this->user->id, ['exeqte' => 'Municipalidade de Guarulhos']);

    $parte = $this->polos->legiveis($processo)[0];

    expect($parte['nome'])->toBe('Municipalidade de Guarulhos')
        ->and($parte['advogados'])->toBe([]);
});

test('papel fora do vocabulario fica sem polo em vez de ser chutado', function () {
    $processo = processoComPolos($this->user->id, ['fiadterc' => 'Terceiro Interessado']);

    expect($this->polos->legiveis($processo)[0]['polo'])->toBeNull();
});

test('polo vazio ou nulo e ignorado', function () {
    $processo = processoComPolos($this->user->id, [
        'reqte' => 'Fulano',
        'reqdo' => '',
        'autor' => null,
        'outro' => [],
    ]);

    expect($this->polos->legiveis($processo))->toHaveCount(1);
});

test('polo em LISTA de objetos (PJe/TRT) tambem e lido', function () {
    // O PJe/TRT persiste `polo_ativo`/`polo_passivo` como lista de objetos, não como texto
    // corrido do e-SAJ. Ignorar essa forma deixava o card de Partes VAZIO em todo processo
    // trabalhista — e o prefill do cálculo escrevia parte em branco.
    $processo = processoComPolos($this->user->id, [
        'polo_ativo' => [
            ['nome' => 'Sindicato dos Metalúrgicos', 'tipo' => 'RECLAMANTE', 'representantes' => [
                ['nome' => 'Ana Advogada'],
            ]],
        ],
        'polo_passivo' => [
            ['nome' => 'Indústria Alfa Ltda', 'tipo' => 'RECLAMADA', 'representantes' => []],
            ['nome' => 'Indústria Beta Ltda'],
        ],
    ]);

    $partes = $this->polos->legiveis($processo);

    expect($partes)->toHaveCount(3)
        ->and($partes[0]['nome'])->toBe('Sindicato dos Metalúrgicos')
        // Representante vira a mesma linha de advogados que o texto do e-SAJ produziria.
        ->and($partes[0]['advogados'])->toBe(['Ana Advogada'])
        ->and($partes[1]['nome'])->toBe('Indústria Alfa Ltda')
        ->and($partes[1]['advogados'])->toBe([])
        ->and($partes[2]['nome'])->toBe('Indústria Beta Ltda');

    // E o prefill do cálculo deixa de sair em branco num processo trabalhista.
    expect($this->polos->autora($processo))->toBe('Sindicato dos Metalúrgicos')
        ->and($this->polos->re($processo))->toBe('Indústria Alfa Ltda');
});

// ── Partes: match com o cadastro ────────────────────────────────────────────────

test('nome do polo casa com o cadastro e vira link', function () {
    Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        // Grafia diferente do polo: maiúscula, ponto no sufixo.
        'razao_social' => 'VIA ALLEGRO VEICULOS E PECAS LTDA.', 'nome' => 'Via Allegro', 'ativo' => true,
    ]);

    $processo = processoComPolos($this->user->id, [
        'reqdo' => 'Via Allegro Veiculos e Pecas Ltda Advogado:  Vitor Eduardo Gaio',
    ]);

    $html = $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertSee('No seu cadastro')
        ->getContent();

    expect($html)->toContain('/app/cliente/');
});

test('DUAS correspondencias no cadastro nao oferecem link nenhum', function () {
    foreach (['02558157000162', '19131243000197'] as $doc) {
        Cliente::create([
            'user_id' => $this->user->id, 'documento' => $doc,
            'razao_social' => 'Empresa Homonima Comercio', 'nome' => 'Homonima', 'ativo' => true,
        ]);
    }

    $processo = processoComPolos($this->user->id, ['reqdo' => 'Empresa Homonima Comercio']);

    // Nome não é chave: apontar a ficha errada num processo judicial é pior que não apontar
    // nenhuma — o usuário confiaria no vínculo para decidir o que fazer.
    expect($this->polos->noCadastro($this->user->id, 'Empresa Homonima Comercio'))->toBeNull();

    $html = $this->actingAs($this->user)->get('/app/processos/'.$processo->id)->getContent();
    expect($html)->not->toContain('No seu cadastro</span>');
});

test('cadastro de OUTRO usuario nunca casa', function () {
    $outro = User::factory()->create();
    Cliente::create([
        'user_id' => $outro->id, 'documento' => '02558157000162',
        'razao_social' => 'Alheia Comercio Ltda', 'nome' => 'Alheia', 'ativo' => true,
    ]);

    expect($this->polos->noCadastro($this->user->id, 'Alheia Comercio Ltda'))->toBeNull();
});

test('nome curto demais nao casa — evitaria colar em qualquer coisa', function () {
    Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Silva', 'nome' => 'Silva', 'ativo' => true,
    ]);

    expect($this->polos->noCadastro($this->user->id, 'Silva'))->toBeNull();
});

test('o card "No seu cadastro" leva a ficha do participante', function () {
    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'Acme Comércio',
    ]);

    $processo = processoComPolos($this->user->id, ['reqte' => 'Fulano']);
    $processo->update(['participante_id' => $participante->id]);

    // Era texto morto: mostrava o nome e não levava a lugar nenhum.
    $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertSee('/app/participante/'.$participante->id, false);
});

// ── Partes: consultar a parte contrária (F4) ────────────────────────────────────

test('parte que casa com o cadastro E tem documento ganha o botao de consultar', function () {
    Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162',
        'razao_social' => 'VIA ALLEGRO VEICULOS E PECAS LTDA.', 'nome' => 'Via Allegro', 'ativo' => true,
    ]);

    $processo = processoComPolos($this->user->id, [
        'reqdo' => 'Via Allegro Veiculos e Pecas Ltda Advogado:  Vitor Eduardo Gaio',
    ]);

    $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertSee('Consultar esta parte')
        // Leva ao painel à la carte de sempre, com o alvo resolvido pelo documento — nenhuma
        // fonte pré-marcada, porque quem escolhe o que comprar é o usuário.
        ->assertSee('/app/consultas?documento=02558157000162', false);
});

test('parte SEM documento no cadastro nao ganha botao de consultar', function () {
    // Participante e não Cliente: `clientes.documento` é NOT NULL, e o cadastro sem documento
    // existe do lado do participante.
    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '',
        'razao_social' => 'Sem Documento Comercio',
    ]);

    $processo = processoComPolos($this->user->id, ['reqdo' => 'Sem Documento Comercio']);

    // O polo chega da fonte sem CPF/CNPJ e o cadastro não supre: consultar por nome cobraria
    // por homônimo. Sem botão é a resposta certa.
    $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertDontSee('Consultar esta parte');
});

test('documento truncado nao habilita consulta', function () {
    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '025581570',
        'razao_social' => 'Documento Parcial Comercio',
    ]);

    // 9 dígitos não é CPF nem CNPJ: o botão cobraria e voltaria sem resultado.
    expect($this->polos->noCadastro($this->user->id, 'Documento Parcial Comercio')['documento'])->toBeNull();

    $processo = processoComPolos($this->user->id, ['reqdo' => 'Documento Parcial Comercio']);

    $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertDontSee('Consultar esta parte');
});

test('parte que nao esta no cadastro nao oferece consulta', function () {
    $processo = processoComPolos($this->user->id, ['reqdo' => 'Empresa Desconhecida Comercio Ltda']);

    $this->actingAs($this->user)->get('/app/processos/'.$processo->id)
        ->assertOk()
        ->assertDontSee('Consultar esta parte');
});

// ── Vigilância: gate e assinatura ───────────────────────────────────────────────

test('com a feature DESLIGADA a tela abre mas nao vende', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => false]);
    ligarFontesProcessuais();

    $this->actingAs($this->user)->get('/app/vigilancia')
        ->assertOk()
        ->assertSee('Ainda não disponível para contratação')
        ->assertSee('Em breve');
});

test('assinar com a feature desligada devolve 422 com o motivo', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => false]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', ['alvo' => 'participante:'.$participante->id, 'tribunal' => '8.26'])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'A vigilância de partes ainda não está disponível.');

    expect(VigilanciaParte::count())->toBe(0);
});

test('parte SEM documento nao pode ser vigiada', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '', 'razao_social' => 'Sem Documento',
    ]);

    // Sem CPF/CNPJ não há consulta: a camada endereça documento, e nome não é chave.
    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', ['alvo' => 'participante:'.$participante->id, 'tribunal' => '8.26'])
        ->assertStatus(422);
});

test('tribunal FORA da cobertura nao pode ser assinado', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    // O cenário tem só SP disponível, independentemente das novas integrações do catálogo.
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    app()->instance(\App\Services\Monitoramento\TribunalRouter::class,
        new \App\Services\Monitoramento\TribunalRouter(
            new \App\Services\Consultas\FonteRegistry([
                $registry->get('tjsp_primeiro_grau'),
                $registry->get('tjsp_segundo_grau'),
            ]),
        ));

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    // Vender vigilância onde não se enxerga é o pior defeito possível desta feature: o usuário
    // não percebe a ausência de aviso, porque não sabe que o processo existe.
    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', ['alvo' => 'participante:'.$participante->id, 'tribunal' => '8.24'])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'Ainda não atendemos este tribunal.');
});

test('tribunal que so atende por NUMERO nao pode ser vigiado', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        // TRT2 provado: entra na cobertura do MONITORAMENTO (endereça por número)...
        'advocacia.trt_regioes_provadas' => ['2'],
    ]);
    ligarFontesProcessuais();
    config(['advocacia.fontes_publicas_liberadas' => array_unique(array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['trt_processos'],
    ))]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    // ...e NÃO na da vigilância: `tribunal/trt/processo` só aceita `grau` + `numero_processo`, e
    // mandar CNPJ para lá devolve 607 COBRADO. Assinar seria R$ 49/mês por uma varredura incapaz
    // de encontrar qualquer coisa — num produto que se manifesta pelo silêncio.
    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', ['alvo' => 'participante:'.$participante->id, 'tribunal' => '5.02'])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'Neste tribunal só conseguimos acompanhar processo pelo número, não dá para vigiar a parte.');

    expect(VigilanciaParte::count())->toBe(0);

    // E a tela nem oferece: o roteador separa a cobertura por número da cobertura por documento.
    $router = app(\App\Services\Monitoramento\TribunalRouter::class);

    expect(collect($router->coberturaDetalhada())->pluck('segmento'))->toContain('5.02')
        ->and(collect($router->coberturaPorDocumento())->pluck('segmento'))->not->toContain('5.02');

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    expect($html)->not->toContain('5.02|1');
});

test('vigilancia pausada por indisponibilidade da origem nao renova o ciclo', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    $vigilancia = VigilanciaParte::create([
        'user_id' => $this->user->id, 'participante_id' => $participante->id,
        'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 7,
        'status' => VigilanciaParte::STATUS_ATIVA,
        'pausada_motivo' => 'cobertura',
        'cobrado_ate' => now()->subDay(),
    ]);

    $saldoAntes = app(\App\Services\SaldoService::class)->getBalance($this->user->fresh());

    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();

    // Renovar a mensalidade de uma vigilância que não varre é cobrar pelo silêncio.
    expect((float) app(\App\Services\SaldoService::class)->getBalance($this->user->fresh()))
        ->toBe((float) $saldoAntes)
        ->and($vigilancia->fresh()->cobrado_ate->lessThan(now()))->toBeTrue()
        ->and($vigilancia->fresh()->pausada_motivo)->toBe('cobertura');
});

test('parte de OUTRO usuario nao pode ser vigiada', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $outro = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($outro->id),
        'user_id' => $outro->id, 'documento' => '02558157000162', 'razao_social' => 'Alheia',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', ['alvo' => 'participante:'.$participante->id, 'tribunal' => '8.26'])
        ->assertStatus(422);
});

test('assinar duas vezes a mesma parte nao duplica a cobranca', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    $payload = ['alvo' => 'participante:'.$participante->id, 'tribunal' => '8.26', 'grau' => 1];

    $this->actingAs($this->user)->postJson('/app/vigilancia', $payload)->assertOk();
    $this->actingAs($this->user)->postJson('/app/vigilancia', $payload)->assertOk();

    expect(VigilanciaParte::count())->toBe(1);
});

// ── Vigilância: contratação em LOTE ─────────────────────────────────────────────

test('o lote assina a matriz de partes por tribunal e grau de uma vez', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    $acme = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    $cliente = Cliente::create([
        'user_id' => $this->user->id, 'documento' => '11222333000181', 'razao_social' => 'Cliente SA',
    ]);

    // 2 partes × 2 destinos = 4 assinaturas num submit. Uma-a-uma seriam 4 confirmações.
    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', [
            'alvos' => ['participante:'.$acme->id, 'cliente:'.$cliente->id],
            'destinos' => ['8.26|1', '8.26|2'],
        ])
        ->assertOk()
        ->assertJsonPath('criadas', 4)
        ->assertJsonPath('ja_ativas', 0)
        // A conta volta do SERVIDOR: a tela precisa confrontar o que prometeu com o que aconteceu.
        ->assertJsonPath('mensal_novo', 28);

    expect(VigilanciaParte::count())->toBe(4)
        ->and(VigilanciaParte::where('grau', 2)->count())->toBe(2);
});

test('repetir o lote nao duplica cobranca nem remarca quem ja assinou', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    $parte = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    $nova = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '11222333000181', 'razao_social' => 'Nova',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', ['alvos' => ['participante:'.$parte->id], 'destinos' => ['8.26|1']])
        ->assertOk();

    // Preço sobe DEPOIS da compra e o usuário re-seleciona a parte antiga junto com a nova — o
    // gesto natural de quem adiciona um cliente à seleção. Remarcar aqui seria aumento silencioso.
    config([
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 11.00],
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 11.00],
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', [
            'alvos' => ['participante:'.$parte->id, 'participante:'.$nova->id],
            'destinos' => ['8.26|1'],
        ])
        ->assertOk()
        ->assertJsonPath('criadas', 1)
        ->assertJsonPath('ja_ativas', 1);

    expect(VigilanciaParte::count())->toBe(2)
        ->and((float) VigilanciaParte::where('participante_id', $parte->id)->value('preco_mensal'))->toBe(7.0)
        ->and((float) VigilanciaParte::where('participante_id', $nova->id)->value('preco_mensal'))->toBe(11.0);
});

test('combinacao recusada nao derruba o lote inteiro', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    // O cenário tem só SP disponível, independentemente das novas integrações do catálogo.
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    app()->instance(\App\Services\Monitoramento\TribunalRouter::class,
        new \App\Services\Monitoramento\TribunalRouter(
            new \App\Services\Consultas\FonteRegistry([
                $registry->get('tjsp_primeiro_grau'),
                $registry->get('tjsp_segundo_grau'),
            ]),
        ));

    $boa = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    $alheia = Participante::create([
        'cliente_id' => donoTeste(User::factory()->create()->id),
        'user_id' => User::factory()->create()->id, 'documento' => '11222333000181', 'razao_social' => 'Alheia',
    ]);
    $semDocumento = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '', 'razao_social' => 'Sem Documento',
    ]);

    $resposta = $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', [
            'alvos' => [
                'participante:'.$boa->id,
                'participante:'.$alheia->id,
                'participante:'.$semDocumento->id,
            ],
            // '8.24' não é coberto neste cenário: vender vigilância onde não se enxerga é o pior defeito da feature.
            'destinos' => ['8.26|1', '8.24|1'],
        ])
        ->assertOk()
        ->assertJsonPath('criadas', 1);

    // 5 recusas (2 partes inválidas × 2 destinos + a boa no tribunal descoberto), e o motivo de
    // cada uma volta — lote parcialmente aceito em silêncio deixaria o usuário achando que vigia
    // parte que ninguém vigia.
    expect($resposta->json('falhas'))->toHaveCount(5)
        ->and(collect($resposta->json('falhas'))->pluck('motivo')->unique()->values()->all())
        ->toContain('Ainda não atendemos este tribunal.')
        ->toContain('Parte não encontrada no seu cadastro.')
        ->toContain('Esta parte não tem CPF/CNPJ cadastrado.');

    expect(VigilanciaParte::count())->toBe(1)
        ->and(VigilanciaParte::first()->participante_id)->toBe($boa->id);
});

test('o lote tem teto e recusa antes de criar qualquer assinatura', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    // Freio de DINHEIRO, não de performance: cada combinação é uma assinatura mensal cheia.
    $alvos = collect(range(1, 101))->map(fn ($i) => 'participante:'.$i)->all();

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', ['alvos' => $alvos, 'destinos' => ['8.26|1', '8.26|2']])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'São 202 assinaturas de uma vez: o limite por lote é '
            .VigilanciaPartes::LOTE_MAX.'. Cada combinação de parte e tribunal é uma assinatura mensal; '
            .'faça em levas menores.');

    expect(VigilanciaParte::count())->toBe(0);
});

test('o lote com a feature desligada nao vende', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => false]);
    ligarFontesProcessuais();

    $parte = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', ['alvos' => ['participante:'.$parte->id], 'destinos' => ['8.26|1']])
        ->assertStatus(422)
        ->assertJsonPath('erro', 'A vigilância de partes ainda não está disponível.');

    expect(VigilanciaParte::count())->toBe(0);
});

test('a tela de lote declara a multiplicacao e o que ja e vigiado', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    VigilanciaParte::create([
        'user_id' => $this->user->id, 'participante_id' => $parte->id,
        'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 7,
    ]);

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    // Multiplicação parte × tribunal é o que passa despercebido numa tela de lote.
    expect($html)->toContain('Cada cliente × tribunal × grau é uma combinação')
        ->and($html)->toContain('Marcar os visíveis')
        // O que já se paga não pode entrar na conta como novo.
        ->and($html)->toContain('participante:'.$parte->id.'|8.26|1')
        // Contratação em três etapas NA PÁGINA (2026-10-16): sem o modal de seleção nem a
        // confirmação sobreposta; a revisão é a etapa 3 e nasce escondida.
        ->and($html)->toContain('data-vig-etapa="cliente"')
        ->and($html)->toContain('data-vig-etapa="cobertura"')
        ->and($html)->toContain('data-vig-etapa="revisao"')
        ->and($html)->not->toContain('id="vigilancia-modal"')
        ->and($html)->toMatch('/data-vig-tela="contratar"[^>]*hidden/')
        // O aceite da revisão nunca nasce marcado.
        ->and($html)->toMatch('/<input type="checkbox" data-vig-aceite>/');

    // A cobertura continua visível ANTES do preço por cadência.
    expect(strpos($html, 'Onde vigiamos hoje'))
        ->toBeLessThan(strpos($html, 'Com que frequência?'));
});

test('cancelar encerra a vigilancia e tira da fila', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', ['alvo' => 'participante:'.$participante->id, 'tribunal' => '8.26'])
        ->assertOk();

    $vigilancia = VigilanciaParte::firstOrFail();

    $this->actingAs($this->user)->deleteJson('/app/vigilancia/'.$vigilancia->id)->assertOk();

    expect($vigilancia->fresh()->status)->toBe(VigilanciaParte::STATUS_CANCELADA)
        ->and($vigilancia->fresh()->proxima_varredura_em)->toBeNull();
});

test('vigilancia de outro usuario devolve 404 no cancelamento', function () {
    $outro = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($outro->id),
        'user_id' => $outro->id, 'documento' => '02558157000162', 'razao_social' => 'Alheia',
    ]);

    $vigilancia = VigilanciaParte::create([
        'user_id' => $outro->id, 'participante_id' => $participante->id,
        'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 29,
    ]);

    $this->actingAs($this->user)->deleteJson('/app/vigilancia/'.$vigilancia->id)->assertNotFound();
});

// ── Vigilância: tela e cobertura ────────────────────────────────────────────────

test('a tela declara a cobertura ANTES do preco', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    // Requisito bloqueante: a cobertura é conteúdo, não nota de rodapé.
    expect($html)->toContain('Onde vigiamos hoje')
        ->and($html)->toContain('não será detectada')
        ->and($html)->toContain('de 27 tribunais estaduais')
        // E a limitação de amostragem tem o mesmo peso do benefício.
        ->and(preg_replace('/\s+/u', ' ', $html))->toContain('é amostragem, não garantia de completude');

    // A cobertura aparece antes do bloco de preço na ordem do documento.
    expect(strpos($html, 'Onde vigiamos hoje'))
        ->toBeLessThan(strpos($html, 'Com que frequência?'));

    // E as quatro cadências aparecem com o preço de cada uma: a tabela É o produto.
    // Cartões enxutos desde a revisão de frequência (nome em cima, ritmo e preço embaixo).
    expect($html)->toContain('Com que frequência?')
        ->and($html)->toContain('Todo dia útil')
        ->and($html)->toContain('Semanal')
        ->and($html)->toContain('Mensal');
});

test('parte sem documento nao aparece na lista de contratacao', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '', 'razao_social' => 'Sem Documento SA',
    ]);
    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Com Documento SA',
    ]);

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    // Oferecer o que não funciona é o mesmo erro de oferecer filtro sem resultado.
    expect($html)->toContain('Com Documento SA')
        ->and($html)->not->toContain('Sem Documento SA');
});

test('a tela exige autenticacao', function () {
    $this->get('/app/vigilancia')->assertRedirect('/login');
});

test('a carteira agrupa por PARTE e traz a gestão de cada tribunal', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme Vigiada',
    ]);

    foreach ([1, 2] as $grau) {
        VigilanciaParte::create([
            'user_id' => $this->user->id, 'participante_id' => $participante->id,
            'tribunal' => '8.26', 'grau' => $grau, 'preco_mensal' => 29,
        ]);
    }

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    // Um item na carteira e um detalhe por PARTE, não uma linha por assinatura: duas
    // assinaturas da mesma parte não podem virar dois nomes repetidos na lista.
    expect(substr_count($html, 'data-vig-parte="participante:'.$participante->id.'"'))->toBe(1)
        ->and(substr_count($html, 'data-vig-detalhe="participante:'.$participante->id.'"'))->toBe(1)
        // Duas assinaturas, um bloco: o detalhe soma o que a parte custa por mês.
        ->and($html)->toContain('2 tribunais/graus')
        ->and($html)->toContain('R$ 58,00/mês');

    // Cada tribunal/grau assinado tem frequência e encerramento próprios; ligar um tribunal novo
    // passa pela contratação (com revisão), já com a parte escolhida.
    expect(substr_count($html, 'data-vig-encerrar'))->toBe(2)
        ->and(substr_count($html, 'data-vig-cadencia'))->toBe(2)
        ->and($html)->toContain('data-vig-nova data-alvo="participante:'.$participante->id.'"');
});

test('assinatura em tribunal fora da cobertura continua com interruptor para desligar', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme Órfã',
    ]);

    // Tribunal que não está na cobertura por documento de hoje.
    $vigilancia = VigilanciaParte::create([
        'user_id' => $this->user->id, 'participante_id' => $participante->id,
        'tribunal' => '8.05', 'grau' => 1, 'preco_mensal' => 29, 'pausada_motivo' => 'cobertura',
    ]);

    $html = $this->actingAs($this->user)->get('/app/vigilancia')->assertOk()->getContent();

    // Sem a linha, seria cobrança mensal sem botão de desligar.
    expect($html)->toMatch('/data-vig-encerrar data-id="'.$vigilancia->id.'"/')
        ->and($html)->toContain('Tribunal indisponível no momento');
});

// ── Vigilância: motor ───────────────────────────────────────────────────────────

test('o comando nao varre nem cobra com a feature desligada', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => false]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    VigilanciaParte::create([
        'user_id' => $this->user->id, 'participante_id' => $participante->id,
        'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 29,
        'proxima_varredura_em' => now()->subHour(),
    ]);

    $this->artisan('monitoramento:varrer-vigilancias')
        ->expectsOutputToContain('desabilitada')
        ->assertSuccessful();

    // Nada de assinatura órfã rodando enquanto o preço não está decidido.
    expect(VigilanciaParte::first()->ultima_varredura_em)->toBeNull()
        ->and(Alerta::count())->toBe(0);
});

test('o teto de paginas por varredura nunca ultrapassa o limite duro', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        // Config pedindo muito mais que o teto do código.
        'monitoramento_processos.vigilancia_parte.paginas_por_varredura' => 99,
    ]);
    ligarFontesProcessuais();

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);

    $vigilancia = app(VigilanciaPartes::class)->assinar(
        $this->user,
        ['tipo' => 'participante', 'id' => $participante->id],
        '8.26',
    );

    // Página extra é chamada PAGA e a relação pode ter 40 páginas.
    expect($vigilancia->paginas_por_varredura)->toBe(VigilanciaParte::PAGINAS_MAX);
});

test('o rodizio de paginas da a volta em vez de estourar a relacao', function () {
    $vigilancia = new VigilanciaParte([
        'proxima_pagina' => 3,
        'paginas_por_varredura' => 1,
        'paginas_conhecidas' => 3,
    ]);

    // Chegou ao fim do que se conhece: volta à página 1. Rodízio é amostragem, não enumeração.
    expect($vigilancia->paginaDaVez())->toBe(3)
        ->and($vigilancia->avancarPagina())->toBe(1);

    $meio = new VigilanciaParte([
        'proxima_pagina' => 1, 'paginas_por_varredura' => 1, 'paginas_conhecidas' => 5,
    ]);

    expect($meio->avancarPagina())->toBe(2);
});

test('a chave da parte e a canonica do acervo', function () {
    $porParticipante = new VigilanciaParte(['participante_id' => 12]);
    $porCliente = new VigilanciaParte(['cliente_id' => 5]);

    expect($porParticipante->chaveParte())->toBe('participante:12')
        ->and($porCliente->chaveParte())->toBe('cliente:5');
});

// ── Vigilância: o caminho que DETECTA e o que COBRA ─────────────────────────────

/**
 * Provider falso que devolve a fixture paga e conta as chamadas.
 *
 * Sem ele o motor da vigilância nunca era exercitado ponta a ponta — os testes até aqui cobriam
 * só o gate (feature desligada, cobertura, ownership). Com a venda LIGADA, o caminho não coberto
 * passou a ser o que cobra do usuário.
 */
function fakeProviderVigilancia(?array $raw = null): object
{
    $raw ??= json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_p1.json')),
        true,
    );

    $fake = new class($raw) implements \App\Services\Consultas\Contracts\ConsultaProvider
    {
        public array $chamadas = [];

        public function __construct(private array $raw) {}

        public function nome(): string
        {
            return 'fake';
        }

        public function consultar(string $slug, array $params): \App\Services\Consultas\Dto\RespostaProvider
        {
            $this->chamadas[] = $params;

            return new \App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, $this->raw, null);
        }
    };

    app()->instance(\App\Services\Consultas\Contracts\ConsultaProvider::class, $fake);

    return $fake;
}

/** Participante com documento, pronto para ser vigiado. */
function parteVigiavel(int $userId, string $documento = '02558157000162'): Participante
{
    return Participante::create([
        'cliente_id' => donoTeste($userId),
        'user_id' => $userId, 'documento' => $documento, 'razao_social' => 'Acme Comércio',
    ]);
}

test('processo NOVO na relacao gera alerta ALTO — o evento que a feature existe para entregar', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // Primeira varredura: tudo é novo, porque o acervo estava vazio. É a linha de base.
    $r = app(VigilanciaPartes::class)->executar(collect([$vigilancia->fresh()]));

    expect($r['chamadas'])->toBe(1)
        ->and($r['novos'])->toBeGreaterThan(0);

    $alerta = Alerta::where('tipo', 'processo_novo_contra_parte')->first();

    expect($alerta)->not->toBeNull()
        // ALTA sempre: descobrir tarde é revelia, então nunca degrada para digest.
        ->and($alerta->severidade)->toBe('alta')
        ->and($alerta->participante_id)->toBe($parte->id)
        // A amostragem é declarada no próprio alerta — não se vende ausência de aviso como
        // ausência de processo.
        ->and($alerta->descricao)->toContain('não garante ver todos os processos');
});

test('segunda varredura sem processo novo NAO alerta de novo', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    $motor = app(VigilanciaPartes::class);
    $vigilancia = $motor->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    $motor->executar(collect([$vigilancia->fresh()]));
    $criados = Alerta::where('tipo', 'processo_novo_contra_parte')->count();

    // Mesma relação, mesmos processos: a fronteira por `id` já os cobriu. Repetir o alerta é o
    // que ensina o usuário a ignorar justamente o aviso mais caro do produto.
    $segunda = $motor->executar(collect([$vigilancia->fresh()]));

    expect($segunda['novos'])->toBe(0)
        ->and(Alerta::where('tipo', 'processo_novo_contra_parte')->count())->toBe($criados);
});

test('assinatura pausada por saldo nao varre nem cobra', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // Saldo zero: o ciclo não é cobrado e a vigilância PAUSA — não cancela, senão o usuário
    // teria de recontratar e deixaria de ser avisado sem entender por quê.
    $this->user->forceFill(['credits' => 0])->saveQuietly();

    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();

    $vigilancia = VigilanciaParte::firstOrFail();

    expect($vigilancia->pausada_motivo)->toBe('saldo')
        ->and($vigilancia->status)->toBe(VigilanciaParte::STATUS_ATIVA)
        ->and($vigilancia->proxima_varredura_em)->toBeNull()
        // O ponto: sem saldo não se gasta chamada paga.
        ->and($fake->chamadas)->toBeEmpty();
});

test('job imediato cobra o primeiro ciclo antes de formar a linha de base', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();
    app(SaldoService::class)->add($this->user, 500, 'manual_add');

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    $job = new VarrerVigilanciasParteJob([$vigilancia->id]);
    $job->handle(
        app(CobrancaMonitoramento::class),
        app(VigilanciaPartes::class),
    );
    // Retry do mesmo job não repete nem a cobrança nem a chamada da linha de base já concluída.
    $job->handle(app(CobrancaMonitoramento::class), app(VigilanciaPartes::class));

    expect($vigilancia->fresh()->cobrado_ate?->isFuture())->toBeTrue()
        ->and($vigilancia->fresh()->ultima_varredura_em)->not->toBeNull()
        ->and($fake->chamadas)->toHaveCount(1);
});

test('job imediato nao consulta a vigilancia quando o primeiro ciclo nao e cobrado', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $this->user->forceFill(['credits' => 0])->saveQuietly();

    (new VarrerVigilanciasParteJob([$vigilancia->id]))->handle(
        app(CobrancaMonitoramento::class),
        app(VigilanciaPartes::class),
    );

    expect($vigilancia->fresh()->cobrado_ate)->toBeNull()
        ->and($vigilancia->fresh()->pausada_motivo)->toBe('saldo')
        ->and($fake->chamadas)->toBeEmpty();
});

test('vigilancia fora do ar nao renova nem consulta', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();
    app(SaldoService::class)->add($this->user, 500, 'manual_add');

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());
    config()->set('advocacia.fontes_publicas_liberadas', []);

    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and($vigilancia->fresh()->cobrado_ate)->toBeNull()
        ->and($vigilancia->fresh()->pausada_motivo)->toBe('cobertura')
        ->and($fake->chamadas)->toBeEmpty();
});

test('dia indisponivel volta como um dia a mais no ciclo pago da vigilancia', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    $vence = now()->addDays(10);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $vigilancia->update(['cobrado_ate' => $vence]);
    config()->set('advocacia.fontes_publicas_liberadas', []);

    app(VigilanciaPartes::class)->executar(collect([$vigilancia->fresh()]));

    expect(round(abs($vigilancia->fresh()->cobrado_ate->diffInHours($vence))))->toBe(24.0)
        ->and($vigilancia->fresh()->pausada_motivo)->toBe('cobertura');
});

test('dry run da vigilancia nao cobra e nao consulta', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();
    app(SaldoService::class)->add($this->user, 500, 'manual_add');

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $this->artisan('monitoramento:varrer-vigilancias', ['--dry-run' => true])->assertSuccessful();

    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        ->and($vigilancia->fresh()->cobrado_ate)->toBeNull()
        ->and($fake->chamadas)->toBeEmpty();
});

test('o ciclo mensal cobra o preco da assinatura e libera a varredura', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    $this->user->forceFill(['credits' => 500])->saveQuietly();
    $saldoAntes = (float) $this->user->fresh()->credits;

    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();

    $vigilancia = $vigilancia->fresh();

    // O preço cobrado é o da ASSINATURA, gravado no ato da compra — não o do config de hoje.
    // Sem isso, mexer no preço remarcaria retroativamente quem já assinou.
    expect((float) $this->user->fresh()->credits)
        ->toBe(round($saldoAntes - (float) $vigilancia->preco_mensal, 2))
        ->and($vigilancia->pausada_motivo)->toBeNull()
        ->and($vigilancia->cobrado_ate)->not->toBeNull()
        ->and($vigilancia->ultima_varredura_em)->not->toBeNull();
});

test('o preco vigente entra na assinatura nova, sem remarcar quem ja assinou', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    expect((float) $vigilancia->preco_mensal)->toBe(7.00);
});

// ── Extrato mensal: a prova de trabalho quando nada acontece ────────────────────

test('extrato mensal prova o trabalho com o numero REAL de verificacoes', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $vigilancia->update(['varreduras_total' => 30, 'ultima_varredura_em' => now()->subDay()]);

    $this->artisan('monitoramento:relatorio-vigilancia')->assertSuccessful();

    Notification::assertSentTo($this->user, \App\Notifications\RelatorioVigilanciaNotification::class,
        function (\App\Notifications\RelatorioVigilanciaNotification $n) {
            $mail = $n->toMail($this->user);
            $corpo = collect($mail->introLines)->map(fn ($l) => (string) $l)->implode(' ')
                .collect($mail->outroLines)->map(fn ($l) => (string) $l)->implode(' ');

            // O assunto tem que dizer, sozinho, que NÃO há o que fazer — assunto ambíguo aqui
            // gasta a atenção que o alerta real precisa ter.
            return str_contains($mail->subject, 'Vigilância em dia')
                && str_contains($corpo, '30')
                && str_contains($corpo, 'Acme Comércio')
                && str_contains($corpo, 'TJSP')
                // A ressalva de amostragem é o ponto: um extrato de "nada novo" é justamente onde
                // o usuário poderia concluir que ausência de aviso = ausência de processo.
                && str_contains($corpo, 'não garante ver todos os processos');
        });

    expect($this->user->fresh()->ultimo_relatorio_vigilancia_em)->not->toBeNull();
});

test('mes com processo novo NAO recebe o extrato de nada novo', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // A varredura achou processo novo: o alerta alto já provou o serviço.
    app(VigilanciaPartes::class)->executar(collect([$vigilancia->fresh()]));
    expect(Alerta::where('tipo', 'processo_novo_contra_parte')->count())->toBeGreaterThan(0);

    $this->artisan('monitoramento:relatorio-vigilancia')->assertSuccessful();

    // Dizer "nada novo" no mês em que algo apareceu contradiria o próprio produto.
    Notification::assertNotSentTo($this->user, \App\Notifications\RelatorioVigilanciaNotification::class);
});

test('vigilancia que ainda nao rodou nao gera extrato de zero verificacoes', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // Assinou hoje, nada rodou ainda: não há trabalho para provar, e um extrato de zero faria o
    // OPOSTO do que a feature existe para fazer.
    $this->artisan('monitoramento:relatorio-vigilancia')->assertSuccessful();

    Notification::assertNothingSent();
});

test('o extrato nao repete dentro do mes', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $vigilancia->update(['varreduras_total' => 12]);

    $this->artisan('monitoramento:relatorio-vigilancia')->assertSuccessful();
    $this->artisan('monitoramento:relatorio-vigilancia')->assertSuccessful();

    Notification::assertSentToTimes(
        $this->user, \App\Notifications\RelatorioVigilanciaNotification::class, 1,
    );
});

test('feature desligada nao manda extrato de servico que nao roda', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => false]);

    $this->artisan('monitoramento:relatorio-vigilancia')->assertSuccessful();

    Notification::assertNothingSent();
});

test('a varredura conta a verificacao que REALMENTE consultou a fonte', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // `fresh()`: o default da coluna só existe no banco, e o model recém-criado não o carrega.
    expect($vigilancia->fresh()->varreduras_total)->toBe(0);

    app(VigilanciaPartes::class)->executar(collect([$vigilancia->fresh()]));

    // O número precisa ser MEDIDO, não estimado por dias ÷ frequência: o extrato apresenta isso
    // como fato para justificar a mensalidade.
    expect($vigilancia->fresh()->varreduras_total)->toBe(1);
});

test('o desconto do tier NAO incide na vigilancia da parte', function () {
    // Invertido em 2026-08-18, junto com a reprecificação para R$ 7/3/2/1 por cadência. A margem
    // virou ~R$ 1,00/mês sobre o custo real do provedor (R$ 0,20 por varredura): os 25% do tier de
    // topo levariam a diária a R$ 5,25 contra um custo de R$ 6,00 — desconto pago do próprio caixa.
    // O monitoramento de PROCESSO também não desconta mais desde 2026-08-22 — migrou para preço
    // fixo por plano (PrecoMonitoramentoTest).
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'), // 12%
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $parte = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme',
    ]);
    $vigilancia = VigilanciaParte::create([
        'user_id' => $this->user->id, 'participante_id' => $parte->id,
        'tribunal' => '8.26', 'grau' => 1, 'preco_mensal' => 7,
        'status' => VigilanciaParte::STATUS_ATIVA,
    ]);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');

    expect(app(CobrancaMonitoramento::class)->cobrarVigilancia($vigilancia))
        ->toBe(CobrancaMonitoramento::COBRADO);

    // R$ 7,00 cheios, não 6,16: assinante de tier com desconto paga o mesmo que o Gratuito.
    expect(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe(93.00)
        ->and((float) $vigilancia->fresh()->preco_mensal)->toBe(7.0);
});

// ── Cadência: é ela que define o preço ──────────────────────────────────────────

test('a cadencia escolhida define o preco da assinatura', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);

    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1, 7);

    expect((float) $vigilancia->preco_mensal)->toBe(2.00)
        ->and((int) $vigilancia->frequencia_dias)->toBe(7);
});

test('cadencia sem preco na tabela e recusada em vez de cobrar a vizinha', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 7 => 2.00],
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 7 => 2.00],
    ]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);

    // 60 dias não tem preço: arredondar para a linha de 30 venderia dois meses de serviço pelo
    // preço de um. A validação responde 422 antes de qualquer cobrança.
    //
    // ⚠️ Este teste usava 15 dias até 28/10/2026, quando a quinzenal ganhou preço próprio nas duas
    // tabelas. O guarda não mudou — mudou o exemplo de cadência que ainda não tem linha.
    $this->actingAs($this->user)
        ->postJson('/app/vigilancia', [
            'alvo' => 'participante:'.$parte->id,
            'tribunal' => '8.26',
            'frequencia_dias' => 60,
        ])
        ->assertStatus(422);

    expect(VigilanciaParte::count())->toBe(0);
});

test('o lote inteiro assina na cadencia escolhida', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);

    $this->actingAs($this->user)
        ->postJson('/app/vigilancia/lote', [
            'alvos' => ['participante:'.$parte->id],
            'destinos' => ['8.26|1', '8.26|2'],
            'frequencia_dias' => 30,
        ])
        ->assertOk()
        ->assertJsonPath('criadas', 2)
        // 2 × R$ 1,00: a conta que volta do servidor é a mesma que a tela prometeu.
        ->assertJsonPath('mensal_novo', 2);

    expect(VigilanciaParte::where('frequencia_dias', 30)->count())->toBe(2);
});

test('trocar de cadencia remarca a linha sem cobrar ciclo novo', function () {
    // Quarta-feira seguinte é útil: este caso mede remarcação, sem depender do dia da execução.
    $this->travelTo(\Carbon\Carbon::parse('2026-10-01 12:00:00'));
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
    ]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // Ciclo já pago: trocar o ritmo não pode debitar de novo nem devolver o mês corrente.
    $vigilancia->update(['cobrado_ate' => now()->addDays(20), 'ultima_varredura_em' => now()->subDay()]);
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
    $saldoAntes = app(SaldoService::class)->getBalance($this->user->fresh());

    $this->actingAs($this->user)
        ->patchJson('/app/vigilancia/'.$vigilancia->id.'/cadencia', ['frequencia_dias' => 7])
        ->assertOk()
        ->assertJsonPath('preco_mensal', 2)
        ->assertJsonPath('frequencia_dias', 7);

    $vigilancia = $vigilancia->fresh();

    expect((float) $vigilancia->preco_mensal)->toBe(2.0)
        ->and((int) $vigilancia->frequencia_dias)->toBe(7)
        ->and(app(SaldoService::class)->getBalance($this->user->fresh()))->toBe($saldoAntes)
        // O mês pago continua pago: a troca vale da próxima cobrança.
        ->and($vigilancia->cobrado_ate->isFuture())->toBeTrue()
        // Reagendada a partir da última varredura REAL, não de agora — afrouxar o ritmo não devolve
        // ao cliente uma verificação que ele já teve.
        ->and($vigilancia->proxima_varredura_em->toDateString())
        ->toBe(now()->subDay()->addDays(7)->toDateString());
});

test('vigilancia de outro usuario nao troca de cadencia', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 7 => 2.00],
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 7 => 2.00],
    ]);
    ligarFontesProcessuais();

    $alheio = User::factory()->create();
    $parte = parteVigiavel($alheio->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($alheio, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    $this->actingAs($this->user)
        ->patchJson('/app/vigilancia/'.$vigilancia->id.'/cadencia', ['frequencia_dias' => 7])
        ->assertStatus(404);

    expect((int) $vigilancia->fresh()->frequencia_dias)->toBe(1);
});

// ── Dia útil e degrau por plano ────────────────────────────────────────────────

test('a varredura seguinte nunca cai em fim de semana ou feriado', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    fakeProviderVigilancia();

    // Sexta-feira: a diária cairia no sábado, quando o tribunal não distribui e o Diário não
    // publica — chamada paga para reler a relação de sexta.
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-08-21 09:00', 'America/Sao_Paulo'));

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    $this->user->forceFill(['credits' => 500])->saveQuietly();
    $this->artisan('monitoramento:varrer-vigilancias')->assertSuccessful();

    $proxima = $vigilancia->fresh()->proxima_varredura_em->setTimezone('America/Sao_Paulo');

    expect($proxima->format('Y-m-d'))->toBe('2026-08-24')   // segunda
        ->and($proxima->dayOfWeekIso)->toBeLessThanOrEqual(5);

    $this->travelBack();
});

test('feriado nacional movel tambem empurra a varredura', function () {
    // Sexta-feira Santa de 2026 é 3 de abril (Páscoa em 5). Cai da quinta para a segunda, porque
    // sábado e domingo vêm logo atrás.
    $quinta = \Carbon\CarbonImmutable::parse('2026-04-02 09:00', 'America/Sao_Paulo');

    expect(\App\Support\Monitoramento\CalendarioForense::ehDiaUtil($quinta))->toBeTrue()
        ->and(\App\Support\Monitoramento\CalendarioForense::ehDiaUtil($quinta->addDay()))->toBeFalse()
        ->and(\App\Support\Monitoramento\CalendarioForense::proximoDiaUtil($quinta->addDay())
            ->setTimezone('America/Sao_Paulo')->format('Y-m-d'))->toBe('2026-04-06');
});

test('desligar o calendario devolve o dia corrido', function () {
    config(['monitoramento_processos.calendario.so_dia_util' => false]);

    $sabado = \Carbon\CarbonImmutable::parse('2026-08-22 09:00', 'America/Sao_Paulo');

    expect(\App\Support\Monitoramento\CalendarioForense::ehDiaUtil($sabado))->toBeTrue()
        ->and(\App\Support\Monitoramento\CalendarioForense::proximoDiaUtil($sabado)
            ->setTimezone('America/Sao_Paulo')->format('Y-m-d'))->toBe('2026-08-22');
});

test('a diaria custa menos do plano Equipe para cima, e o degrau e cravado na compra', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        'monitoramento_processos.vigilancia_parte.precos_por_plano' => [
            'profissional' => [1 => 6.00],
            'escritorio' => [1 => 5.00],
        ],
        'monitoramento_processos.vigilancia_parte.precos_por_plano_robo_proprio' => [
            'profissional' => [1 => 6.00],
            'escritorio' => [1 => 5.00],
        ],
    ]);
    ligarFontesProcessuais();

    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        // `escritorio` é o código do plano EQUIPE (R$ 799) — nome e código não se leem um pelo outro.
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    expect((float) $vigilancia->preco_mensal)->toBe(5.00)
        // Só a linha diária tem degrau: nas outras não há folga de margem.
        ->and(app(VigilanciaPartes::class)->precoMensal(7, $this->user))->toBe(2.00);
});

test('sem plano pago a diaria e a de tabela', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        // O destino destes testes é o TJSP, lido por ROBÔ PRÓPRIO — desde 2026-09-02 ele tem
        // tabela separada (`precos_robo_proprio`). Espelhar mantém o assunto de cada teste sendo o
        // que ele testa (cadência, lote, remarcação) em vez da escolha da tabela, que tem teste próprio.
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 7.00, 3 => 3.00, 7 => 2.00, 30 => 1.00],
        'monitoramento_processos.vigilancia_parte.precos_por_plano' => ['escritorio' => [1 => 5.00]],
        'monitoramento_processos.vigilancia_parte.precos_por_plano_robo_proprio' => ['escritorio' => [1 => 5.00]],
    ]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    expect((float) $vigilancia->preco_mensal)->toBe(7.00);
});

// ── Preço por FONTE: robô próprio × InfoSimples ─────────────────────────────────
// A tabela de 7/3/2/1 nasceu de um custo de R$ 0,20 por varredura, que é o da InfoSimples. No
// tribunal lido com robô próprio o custo é R$ 0,00, e cobrar o mesmo dos dois cobrava do cliente
// um custo que não existe. Decisão de 2026-09-02, o mesmo eixo de `advocacia.precos_por_plano`.

test('tribunal de robo proprio tem tabela propria e o pago segue na de sempre', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $vigilancias = app(VigilanciaPartes::class);

    // Desde 2026-09-17 o TJRJ também é lido por nós (`tjrj_eproc_primeiro_grau`), e entra na tabela
    // do robô próprio junto com o TJSP.
    expect($vigilancias->precos(null, '8.19', 1))->toBe([1 => 3.00, 3 => 1.50, 7 => 1.00, 15 => 0.75, 30 => 0.50]);

    // ⚠️ O destino PAGO desta comparação é o TJRJ SÓ COM A REVENDA. Era o TJSP 2º grau até
    // 2026-09-06 e o TJRJ de verdade até 2026-09-17 — os dois passaram a ser lidos por nós, e não
    // sobrou tribunal estadual pago para contrastar. Tirar a fonte própria da liberação reproduz o
    // caso que a regra existe para proteger: tribunal cuja única porta sai pela InfoSimples.
    config(['advocacia.fontes_publicas_liberadas' => array_values(array_unique(array_merge(
        array_diff((array) config('advocacia.fontes_publicas_liberadas', []), ['tjrj_eproc_primeiro_grau']),
        ['tjrj_processos'],
    )))]);

    // No TJSP os dois graus são o e-SAJ que lemos direto (custo R$ 0,00) e dividem a tabela do
    // robô próprio; o TJRJ pela InfoSimples (R$ 0,24 por chamada) fica na tabela paga.
    // A quinzenal (15) entrou em 28/10/2026 nas duas tabelas: R$ 1,50 na paga, R$ 0,75 na própria.
    expect($vigilancias->precos(null, '8.26', 1))->toBe([1 => 3.00, 3 => 1.50, 7 => 1.00, 15 => 0.75, 30 => 0.50])
        ->and($vigilancias->precos(null, '8.26', 2))->toBe([1 => 3.00, 3 => 1.50, 7 => 1.00, 15 => 0.75, 30 => 0.50])
        ->and($vigilancias->precos(null, '8.19', 1))->toBe([1 => 7.00, 3 => 3.00, 7 => 2.00, 15 => 1.50, 30 => 1.00])
        // Sem destino a tabela é a PAGA: default barato precificaria de graça o tribunal caro.
        ->and($vigilancias->precos())->toBe([1 => 7.00, 3 => 3.00, 7 => 2.00, 15 => 1.50, 30 => 1.00]);
});

test('no Corporativo a vigilancia sai AO CUSTO da fonte, nao de graca', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        // `enterprise` é o código do plano CORPORATIVO (R$ 3.000) — nome e código não se leem um
        // pelo outro.
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    // ⚠️ O lado PAGO é o TJRJ SÓ COM A REVENDA. O TJSP 2º grau saiu da InfoSimples em 2026-09-06 e o
    // TJRJ passou a ser lido por nós em 2026-09-17 (`tjrj_eproc_primeiro_grau`); sem a fonte própria
    // na liberação, o Rio volta a ser o tribunal cuja única porta é paga — o caso deste teste.
    config(['advocacia.fontes_publicas_liberadas' => array_values(array_unique(array_merge(
        array_diff((array) config('advocacia.fontes_publicas_liberadas', []), ['tjrj_eproc_primeiro_grau']),
        ['tjrj_processos'],
    )))]);

    $parte = parteVigiavel($this->user->id);

    $roboProprio = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);
    $pago = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.19', 1);

    // Grátis SÓ onde o custo é zero. No TJRJ a consulta sai pela InfoSimples a R$ 0,24 por
    // chamada, e o topo da escada paga esse repasse — vigiar de graça ali custaria R$ 5,04/mês do
    // nosso caixa por parte, e contradiria a tela de processos, que cobra a mesma fonte.
    // As verificações vêm do helper, não de um 21 cravado: dias úteis mudam de mês para mês e o
    // teste tem de acompanhar o mesmo número que a tela promete.
    $mes = app(VigilanciaPartes::class)->verificacoesNoMes(1);

    expect((float) $roboProprio->preco_mensal)->toBe(0.00)
        ->and((float) $pago->preco_mensal)->toBe(round(0.24 * $mes, 2))
        // Converge com a varredura: a mesma fonte, o mesmo plano, o mesmo número por consulta.
        ->and(app(App\Services\Monitoramento\PrecoMonitoramento::class)
            ->porVarreduraDaFonte($this->user->fresh(), 'tjrj_processos'))->toBe(0.24);
});

test('custo nao mapeado nao vira consulta de graca no Corporativo', function () {
    config(['advocacia.custo_provedor' => []]);
    ligarFontesProcessuais();

    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    // Fonte sem custo medido cai no preço FIXO do plano (R$ 0,40), nunca em zero: fonte nova entra
    // no catálogo antes de alguém medir o `header.price` dela.
    expect(app(App\Services\Monitoramento\PrecoMonitoramento::class)
        ->porVarreduraDaFonte($this->user->fresh(), 'tjsp_segundo_grau'))->toBe(0.40);
});

test('zerar a tabela BASE nao vira vigilancia de graca — so o degrau do plano zera', function () {
    config([
        'monitoramento_processos.vigilancia_parte.habilitada' => true,
        'monitoramento_processos.vigilancia_parte.precos' => [1 => 0.0, 3 => 0.0, 7 => 0.0, 30 => 0.0],
        'monitoramento_processos.vigilancia_parte.precos_robo_proprio' => [1 => 0.0],
    ]);
    ligarFontesProcessuais();

    // Config quebrada (ou env apagada) cai no par canônico, nunca em zero: sem tabela o produto não
    // tem preço, e dar o produto é o pior desfecho possível de um defeito de configuração.
    expect(app(VigilanciaPartes::class)->precos())->toBe([1 => 7.00])
        ->and(app(VigilanciaPartes::class)->precos(null, '8.26', 1))->toBe([1 => 7.00]);
});

// ── Catálogo avulso no plano AO CUSTO (2026-09-02) ────────────────────────────

test('no Corporativo a fonte avulsa custa o repasse medido, nao o preco fixo do plano', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);

    // `sintegra` custa R$ 0,24 medidos; o preço fixo do Corporativo era R$ 0,40 para toda fonte.
    // É a MESMA convergência da varredura: quem paga R$ 3.000/mês paga o repasse, não a tabela.
    expect($catalogo->precoDe('sintegra', [], $this->user->id))->toBe(0.24)
        // Fonte de custo mais alto sobe junto — ao custo não é um desconto fixo disfarçado.
        ->and($catalogo->precoDe('cnd_federal', [], $this->user->id))->toBe(0.30);
});

test('fonte de duas etapas NAO entra no ao custo — o preco medido e de uma etapa so', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    // `certidao_tjsp` gasta pedido + N conferências. Se algum dia alguém colar a linha dela em
    // `custo_provedor`, este teste cai — e é para cair: seriam três chamadas vendidas ao preço de
    // uma.
    expect(config('advocacia.custo_provedor.certidao_tjsp'))->toBeNull()
        ->and(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)
            ->precoDe('certidao_tjsp', [], $this->user->id))->toBeGreaterThan(0.30);
});

test('plano fora da lista ao custo continua no preco fixo', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    // Equipe: R$ 0,80 fixo, mesmo tendo custo medido de R$ 0,24 na fonte. O repasse é benefício do
    // topo, não regra geral — sem isto a escada inteira desabaria para o custo.
    expect(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)
        ->precoDe('sintegra', [], $this->user->id))->toBe(0.80);
});

test('nenhuma fonte do catalogo fica ACIMA do preco fixo no plano ao custo', function () {
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create([
        'user_id' => $this->user->id,
        'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    $catalogo = app(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $fixo = app(App\Services\Entitlements\EntitlementService::class)->precoAvulsaInfosimples($this->user->fresh());

    // As de custo ZERO não podem cobrar nada: DataJud não gasta do nosso caixa, e cobrar R$ 0,40
    // por ele era o mesmo furo do e-SAJ antes de ter escada. (As duas PJe que abriam esta lista
    // saíram do projeto em 2026-09-14.)
    foreach (['datajud_historico', 'analise_fiscal'] as $chave) {
        expect($catalogo->precoDe($chave, [], $this->user->id))->toBe(0.0, $chave);
    }

    // 🔴 As de duas etapas custam MAIS que o preço fixo (R$ 0,44 a R$ 0,66 contra R$ 0,40): elas
    // precisam cobrar acima dele, senão cada certidão do tier de topo sai no prejuízo. É a única
    // categoria em que "ao custo" SOBE o preço, e é para subir mesmo.
    foreach (config('advocacia.custo_provedor_ciclo') as $chave => $custo) {
        expect($catalogo->precoDe($chave, [], $this->user->id))->toBe((float) $custo, $chave)
            ->and((float) $custo)->toBeGreaterThan($fixo);
    }
});

// ── Guard de dígito verificador: documento quebrado nunca vira chamada paga ──────

test('parte com DV invalido nao vira chamada paga — a vigilancia pausa', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    $fake = fakeProviderVigilancia();

    // O `$cnpjBoreal` do VideoDemoSeeder, vivo em produção com vigilância ATIVA. O endpoint do
    // TJSP 2º grau valida DV e devolve `607` — BILLABLE, R$ 0,20 por varredura. Foram 13 delas
    // entre 23/08 e 04/09 de 2026, uma por dia, sem nenhum resultado possível.
    $parte = parteVigiavel($this->user->id, '98765432000110');
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    $r = app(VigilanciaPartes::class)->executar(collect([$vigilancia->fresh()]));

    expect($fake->chamadas)->toBe([])
        ->and($r['chamadas'])->toBe(0);

    // PAUSA e não adia: nenhuma espera conserta um dígito verificador, e `pausada_motivo`
    // fora de (null, 'cobertura') tira a vigilância da seleção do comando de varredura.
    expect($vigilancia->fresh()->pausada_motivo)->toBe('documento');
});

test('vigilancia com DV invalido nao cobra o cliente nem se despausa sozinha', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();
    fakeProviderVigilancia();

    $parte = parteVigiavel($this->user->id, '98765432000110');
    $vigilancia = app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 1);

    // Ciclo vencido: é aqui que `cobrarVigilancia` debitaria a mensalidade e, via
    // `liberarVigilancia`, zeraria o `pausada_motivo` — devolvendo a vigilância à varredura.
    $vigilancia->forceFill(['cobrado_ate' => now()->subDay(), 'pausada_motivo' => 'documento'])->saveQuietly();
    $saldoAntes = $this->user->fresh()->credits;

    $estado = app(CobrancaMonitoramento::class)->cobrarVigilancia($vigilancia->fresh());

    expect($estado)->toBe(CobrancaMonitoramento::SEM_DOCUMENTO)
        ->and($this->user->fresh()->credits)->toEqual($saldoAntes)
        ->and($vigilancia->fresh()->pausada_motivo)->toBe('documento');
});

// ── A ponte da vigilância para o acervo que ela vigia ────────────────────────────

/*
 * 🔴 Até 2026-09-06 a tela `/app/vigilancia` não tinha UM link para processo nenhum: o cliente
 * pagava a mensalidade para ser avisado e, para ver o que foi encontrado, precisava sair, ir ao
 * acervo e filtrar na mão.
 *
 * O link recorta pelo que a assinatura É — parte × tribunal × grau —, e não pela parte inteira:
 * no INSS medido são 1.246 processos, 1.106 do 1º grau misturados aos 140 do 2º. Mandar o usuário
 * para tudo seria devolver o problema que o filtro veio resolver. O acervo, por sua vez, continua
 * mostrando tudo para quem entra por ele: o recorte é do link.
 */
test('a vigilancia leva ao acervo daquele tribunal e grau, com o contador', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 2);

    // Dois processos da parte: um no acervo que a vigilância cobre, outro fora dele.
    App\Models\Processo::create([
        'user_id' => $this->user->id, 'participante_id' => $parte->id,
        'numero_cnj' => '20000022220218260000', 'numero_formatado' => '2000002-22.2021.8.26.0000',
        'tribunal' => '8.26', 'grau' => 2, 'classe' => 'Apelação',
    ]);
    App\Models\Processo::create([
        'user_id' => $this->user->id, 'participante_id' => $parte->id,
        'numero_cnj' => '10000011120208260100', 'numero_formatado' => '1000001-11.2020.8.26.0100',
        'tribunal' => '8.26', 'grau' => 1, 'classe' => 'Comum',
    ]);

    $this->actingAs($this->user)->get('/app/vigilancia')
        ->assertOk()
        ->assertSee('alvo=participante%3A'.$parte->id.'&amp;tribunal=8.26&amp;grau=2', false)
        // Conta só o que ESTA assinatura vigia — 1 de 2.
        ->assertSee('1 processo encontrado');
});

test('vigilancia sem nenhum achado nao vira link para tela vazia', function () {
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    ligarFontesProcessuais();

    $parte = parteVigiavel($this->user->id);
    app(VigilanciaPartes::class)
        ->assinar($this->user, ['tipo' => 'participante', 'id' => $parte->id], '8.26', 2);

    // Nada encontrado ainda: clicar levaria a uma tela vazia sem explicação, que lê como defeito.
    // O estado é dito em texto, e ele também responde "a vigilância está produzindo?".
    $this->actingAs($this->user)->get('/app/vigilancia')
        ->assertOk()
        ->assertSee('Nenhum processo encontrado ainda')
        ->assertDontSee('tribunal=8.26&amp;grau=2', false);
});
