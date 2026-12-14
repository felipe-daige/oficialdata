<?php

use App\Models\Certidao;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\AtalhosCarteira;
use App\Support\ConsultaPorAlvo;
use Carbon\CarbonImmutable;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// Seed só é necessário para os testes de rota que usam contaComColaborador() (exige o plano
// `profissional`); inofensivo para os 4 testes de gate puro acima, que não tocam SubscriptionPlan.
beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
});

it('fecha para quem nao e admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => false])))->toBeFalse();
});

it('abre para admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => true])))->toBeTrue();
});

it('abre para todos com a flag ligada', function () {
    config(['consulta_alvo.publico' => true]);
    expect(ConsultaPorAlvo::liberadaPara(User::factory()->create(['is_admin' => false])))->toBeTrue();
});

it('fecha para visitante sem usuario', function () {
    config(['consulta_alvo.publico' => true]);
    expect(ConsultaPorAlvo::liberadaPara(null))->toBeFalse();
});

it('admin abre a etapa de alvos', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/app/consultas')
        ->assertOk()
        ->assertSee('Quem você vai consultar?', false)
        ->assertSee('data-limite-relacao="50"', false);
});

it('quem nao e admin volta para a consulta atual', function () {
    config(['consulta_alvo.publico' => false]);
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/consultas')->assertRedirect('/app/consultas');
});

it('colaborador de conta com dono admin nao herda o piloto', function () {
    config(['consulta_alvo.publico' => false]);
    // Helper global de tests/Pest.php: dono + colaborador operador na mesma conta.
    [$dono, $colaborador] = contaComColaborador();
    $dono->forceFill(['is_admin' => true])->save();

    $this->actingAs($colaborador)->get('/consultas')->assertRedirect('/app/consultas');
});

// A tabela `certidoes` tem unique (user_id, alvo_tipo, alvo_documento, tipo) — a certidão
// "canônica mais recente" de um alvo é sempre a MESMA linha, sobrescrita na renovação (é o que o
// docblock do model promete: "certidão EMITIDA mais recente"). Por isso o helper faz upsert pela
// própria chave, e o alvo_documento vem do cadastro real (nunca fixo) — do contrário o segundo
// `certidaoPara` de um alvo diferente colidiria com a chave do primeiro.
function certidaoPara(User $u, string $tipoAlvo, int $id, string $tipo, string $status, ?string $validaAte): void
{
    $documento = $tipoAlvo === 'cliente'
        ? Cliente::findOrFail($id)->documento
        : Participante::findOrFail($id)->documento;

    Certidao::updateOrCreate(
        ['user_id' => $u->id, 'alvo_tipo' => $tipoAlvo, 'alvo_documento' => $documento, 'tipo' => $tipo],
        [
            $tipoAlvo === 'cliente' ? 'cliente_id' : 'participante_id' => $id,
            'orgao' => 'teste',
            'status' => $status,
            'valida_ate' => $validaAte,
            'emitida_em' => '2026-09-01',
        ]
    );
}

it('vencendo pega so certidao dentro da janela e ignora a renovada', function () {
    $u = User::factory()->create();
    $hoje = CarbonImmutable::parse('2026-09-25');
    $a = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'A', 'documento' => '11222333000181']);
    $b = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'B', 'documento' => '22333444000181']);
    $c = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'C', 'documento' => '33444555000181']);

    certidaoPara($u, 'cliente', $a->id, 'cnd_federal', 'Negativa', '2026-09-28');   // entra (3 dias)
    certidaoPara($u, 'cliente', $b->id, 'cnd_federal', 'Negativa', '2026-09-24');   // venceu ontem: fora
    certidaoPara($u, 'cliente', $c->id, 'cnd_federal', 'Negativa', '2026-09-30');   // renovada abaixo
    certidaoPara($u, 'cliente', $c->id, 'cnd_federal', 'Negativa', '2027-03-30');
    certidaoPara($u, 'cliente', $c->id, 'cndt', 'Negativa', null);                   // sem validade: fora

    $r = app(AtalhosCarteira::class)->montar($u->id, $hoje);

    expect($r['vencendo']['refs'])->toBe(["cliente:{$a->id}"])
        ->and($r['vencendo']['total'])->toBe(1)
        ->and($r['vencendo']['dias_mais_proximo'])->toBe(3);
});

it('com apontamento usa so Positiva sem efeitos de negativa, na mais recente do tipo', function () {
    $u = User::factory()->create();
    $p = Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '44555666000181', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    $q = Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '55666777000181', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    certidaoPara($u, 'participante', $p->id, 'cndt', 'Positiva', '2026-12-01');
    certidaoPara($u, 'participante', $q->id, 'cndt', 'Positiva com efeitos de negativa', '2026-12-01');

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['com_apontamento']['refs'])->toBe(["participante:{$p->id}"]);
});

it('atalhos nunca devolvem alvo de outra conta nem a empresa propria', function () {
    $u = User::factory()->create();
    $outro = User::factory()->create();
    $propria = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Eu', 'documento' => '66777888000181', 'is_empresa_propria' => true]);
    $meu = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Meu', 'documento' => '77888999000181']);
    $alheio = Cliente::forceCreate(['user_id' => $outro->id, 'nome' => 'Alheio', 'documento' => '88999000000181']);
    certidaoPara($outro, 'cliente', $alheio->id, 'cndt', 'Positiva', '2026-09-27');

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['nunca_consultados']['refs'])->toBe(["cliente:{$meu->id}"])
        ->and($r['vencendo']['total'])->toBe(0)
        ->and($r['com_apontamento']['total'])->toBe(0);
});

it('pedem atencao lista alvo a alvo com o motivo escrito, do mais urgente ao nunca consultado', function () {
    $u = User::factory()->create();
    $hoje = CarbonImmutable::parse('2026-09-25');
    $nunca = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Nunca', 'documento' => '11222333000181']);
    $par = fn (string $doc) => Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => $doc, 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    $positiva = $par('22333444000181');
    $vence10 = $par('33444555000181');
    $vence3 = $par('44555666000181');
    certidaoPara($u, 'participante', $positiva->id, 'cndt', 'Positiva', '2026-12-01');
    certidaoPara($u, 'participante', $vence10->id, 'cnd_federal', 'Negativa', '2026-10-05');
    certidaoPara($u, 'participante', $vence3->id, 'cnd_federal', 'Negativa', '2026-09-28');
    certidaoPara($u, 'participante', $vence3->id, 'cndt', 'Positiva', '2026-12-01');

    $r = app(AtalhosCarteira::class)->montar($u->id, $hoje)['atencao'];

    expect(array_column($r['itens'], 'ref'))->toBe([
        "participante:{$vence3->id}", "participante:{$vence10->id}", "participante:{$positiva->id}", "cliente:{$nunca->id}",
    ])
        ->and($r['total'])->toBe(4)
        ->and($r['itens'][0]['motivos'])->toBe([
            ['tipo' => 'vencendo', 'fonte' => \App\Support\NomeFonte::de('cnd_federal'), 'data' => '2026-09-28', 'dias' => 3],
            [
                'tipo' => 'apontamento', 'fonte' => \App\Support\NomeFonte::de('cndt'), 'data' => '2026-09-01',
                'explica' => 'Consta débito trabalhista em execução na Justiça do Trabalho.', 'lote_id' => null,
            ],
        ])
        ->and($r['itens'][3]['motivos'])->toBe([['tipo' => 'nunca']]);
});

it('apontamento explica o que a certidao positiva quer dizer, sem cair na chave crua', function () {
    expect(AtalhosCarteira::significadoPositiva('cnd_estadual_direta_mg'))->toBe('Consta débito com a Fazenda estadual.')
        ->and(AtalhosCarteira::significadoPositiva('certidao_tjsp_falencias'))->toBe('Consta processo em nome dele neste tribunal.')
        ->and(AtalhosCarteira::significadoPositiva('certidao_mpt'))->toBe('Consta procedimento no Ministério Público.')
        ->and(AtalhosCarteira::significadoPositiva('fonte_nova_qualquer'))->toBe('O órgão encontrou registro em nome dele.');
});

it('achado de fonte sem veredito nao vira apontamento', function () {
    $u = User::factory()->create();
    $p = Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '44555666000181', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    certidaoPara($u, 'participante', $p->id, 'sigef_parcelas', 'Positiva', '2026-09-28');

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['com_apontamento']['refs'])->toBe([])
        ->and($r['vencendo']['refs'])->toBe([])
        ->and($r['atencao']['itens'])->toBe([]);
});

it('endpoint de atalhos fecha para quem nao e admin', function () {
    config(['consulta_alvo.publico' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->getJson('/app/consultas/alvos/atalhos')->assertForbidden();
});

it('previa de cnpj com ficha indisponivel responde sem quebrar', function () {
    config(['consulta_alvo.publico' => false]);
    $this->mock(\App\Services\Investigacao\FichaCadastralPublica::class, function ($m) {
        $m->shouldReceive('consultar')->andReturn(['status' => 'indisponivel']);
    });

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->postJson('/app/consultas/alvos/previa', ['documento' => '11.222.333/0001-81'])
        ->assertOk()
        ->assertJson(['success' => true, 'status' => 'indisponivel', 'ficha' => null]);
});

it('previa recusa cpf e diz que ja esta na carteira quando esta', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    $cli = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);
    $this->mock(\App\Services\Investigacao\FichaCadastralPublica::class, function ($m) {
        $m->shouldReceive('consultar')->andReturn(['status' => 'sucesso', 'dados' => ['razao_social' => 'HORIZONTE LTDA']]);
        $m->shouldReceive('paraGrafo')->andReturn(['razao_social' => 'HORIZONTE LTDA', 'uf' => 'AL', 'municipio' => 'MACEIO']);
    });

    $this->actingAs($admin)->postJson('/app/consultas/alvos/previa', ['documento' => '12345678909'])->assertStatus(422);
    $this->actingAs($admin)->postJson('/app/consultas/alvos/previa', ['documento' => '11222333000181'])
        ->assertOk()
        ->assertJsonPath('ficha.razao_social', 'HORIZONTE LTDA')
        ->assertJsonPath('na_carteira', "cliente:{$cli->id}");
});

it('previa fecha para quem nao e admin com a flag desligada', function () {
    config(['consulta_alvo.publico' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->postJson('/app/consultas/alvos/previa', ['documento' => '11222333000181'])
        ->assertForbidden();
});

// `clientes.documento` é editável (ClienteController::update renormaliza), então o MESMO cliente
// pode ter duas linhas em `certidoes` para o mesmo tipo com `alvo_documento` diferente (CNPJ
// antigo × CNPJ corrigido) — a unique constraint é por alvo_documento, não por cliente_id. Usa
// forceCreate direto (não o helper `certidaoPara`, que faz upsert pela chave) para simular as
// duas linhas de propósito e exercitar o self-join de dedup de `ultimasPorAlvoETipo`, que escolhe
// a linha com maior `(valida_ate, id)` — não a de maior id sozinho.
it('vencendo usa so a linha mais recente quando o mesmo cliente tem duas certidoes do mesmo tipo com alvo_documento diferente', function () {
    $hoje = CarbonImmutable::parse('2026-09-25');

    // Caso 1: a linha do CNPJ antigo está dentro da janela, mas a do CNPJ corrigido (mais
    // recente, valida_ate maior) vence bem depois — o cliente NÃO pode aparecer em vencendo,
    // mesmo a linha antiga sozinha caindo dentro da janela.
    $u1 = User::factory()->create();
    $x = Cliente::forceCreate(['user_id' => $u1->id, 'nome' => 'X', 'documento' => '11222333000181']);
    Certidao::forceCreate([
        'user_id' => $u1->id, 'cliente_id' => $x->id, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '11222333000181', 'tipo' => 'cnd_federal', 'orgao' => 'teste',
        'status' => 'Negativa', 'valida_ate' => '2026-09-28', 'emitida_em' => '2026-09-01',
    ]);
    Certidao::forceCreate([
        'user_id' => $u1->id, 'cliente_id' => $x->id, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '11222333000199', 'tipo' => 'cnd_federal', 'orgao' => 'teste',
        'status' => 'Negativa', 'valida_ate' => '2027-03-30', 'emitida_em' => '2026-09-10',
    ]);

    // Caso 2 (inverso): a linha do CNPJ antigo já tinha vencido; a do CNPJ corrigido (mais
    // recente, valida_ate maior) está dentro da janela — o cliente DEVE aparecer em vencendo.
    $u2 = User::factory()->create();
    $y = Cliente::forceCreate(['user_id' => $u2->id, 'nome' => 'Y', 'documento' => '22333444000181']);
    Certidao::forceCreate([
        'user_id' => $u2->id, 'cliente_id' => $y->id, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '22333444000181', 'tipo' => 'cnd_federal', 'orgao' => 'teste',
        'status' => 'Negativa', 'valida_ate' => '2026-08-01', 'emitida_em' => '2026-07-01',
    ]);
    Certidao::forceCreate([
        'user_id' => $u2->id, 'cliente_id' => $y->id, 'alvo_tipo' => 'cliente',
        'alvo_documento' => '22333444000199', 'tipo' => 'cnd_federal', 'orgao' => 'teste',
        'status' => 'Negativa', 'valida_ate' => '2026-09-30', 'emitida_em' => '2026-09-12',
    ]);

    $r1 = app(AtalhosCarteira::class)->montar($u1->id, $hoje);
    $r2 = app(AtalhosCarteira::class)->montar($u2->id, $hoje);

    expect($r1['vencendo']['refs'])->toBe([])
        ->and($r1['vencendo']['total'])->toBe(0)
        ->and($r2['vencendo']['refs'])->toBe(["cliente:{$y->id}"])
        ->and($r2['vencendo']['total'])->toBe(1)
        ->and($r2['vencendo']['dias_mais_proximo'])->toBe(5);
});

it('atalhos da empresa propria nao aparecem em vencendo nem em com apontamento mesmo com certidao positiva dentro da janela', function () {
    $u = User::factory()->create();
    $propria = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Eu', 'documento' => '11222333000181', 'is_empresa_propria' => true]);
    certidaoPara($u, 'cliente', $propria->id, 'cnd_federal', 'Positiva', '2026-09-28');

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['vencendo']['refs'])->toBe([])
        ->and($r['com_apontamento']['refs'])->toBe([]);
});

it('a tela traz busca e lista, filtros de atencao e selecionados', function () {
    config(['consulta_alvo.publico' => false]);
    // Fragmento AJAX: só a view entra na checagem de `text-xs` — o layout não é escopo da tela.
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/consultas', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('id="ca-campo"', false)
        ->assertSee('role="combobox"', false)
        ->assertSee('aria-controls="ca-sug"', false)
        ->assertSee('data-modo="colar"', false)
        ->assertDontSee('data-modo="planilha"', false)
        ->assertSee('id="ca-desfazer-btn"', false)
        ->assertSee('data-seg="atencao"', false)
        // Histórico e Monitoramento saíram da faixa de abas para o grupo Consultas da sidebar
        // (26/11/2026); o fragmento AJAX não traz mais esses links.
        ->assertDontSee('data-abas-produto', false)
        ->assertDontSee('id="ca-atalhos"', false)
        ->assertSee('id="ca-relacao"', false)
        ->assertSee('Cadastro sem custo. A busca por nome confirma o preço no modal.', false)
        ->assertSee('/js/consulta-alvos.js', false)
        ->assertDontSee('text-xs', false);
});

it('a tela entrega ao js os enderecos, o vinculo padrao e o religamento do spa', function () {
    config(['consulta_alvo.publico' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/consultas', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('data-url-resolver-lote="'.route('app.consulta.nova.alvo.resolver-lote').'"', false)
        ->assertSee('data-url-previa="'.route('app.consulta.alvos.previa').'"', false)
        // CPF novo sem nome: prefill grátis + botão pago de buscar o nome pelo CPF.
        ->assertSee('data-url-prefill="'.route('app.consulta.nova.alvo.prefill').'"', false)
        ->assertSee('data-url-descobrir-cpf="'.route('app.consulta.nova.alvo.descobrir-cpf').'"', false)
        ->assertSee('data-vinculo-padrao="'.\App\Support\VinculoParticipante::padrao().'"', false)
        ->assertSee('data-spa-init="initConsultaAlvos"', false)
        ->assertSee('/css/consulta-alvos.css', false);
});

// Matrícula, telefone ou placa sem ninguém selecionado vão direto: o JS associa a busca à empresa
// própria da conta, e é o servidor que diz qual é ela (nunca a de outra conta).
it('a tela entrega ao js a empresa propria para a entrada direta por matricula telefone ou placa', function () {
    config(['consulta_alvo.publico' => false]);
    $outro = User::factory()->create();
    $alheia = Cliente::forceCreate(['user_id' => $outro->id, 'nome' => 'Alheia', 'documento' => '11222333000181', 'is_empresa_propria' => true]);
    $user = User::factory()->create(['is_admin' => true]);
    $propria = Cliente::forceCreate(['user_id' => $user->id, 'nome' => 'Própria', 'documento' => '22333444000181', 'is_empresa_propria' => true]);

    $this->actingAs($user)
        ->get('/app/consultas', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('data-empresa-propria="cliente:'.$propria->id.'"', false)
        ->assertDontSee('data-empresa-propria="cliente:'.$alheia->id.'"', false)
        ->assertSee('sem ninguém selecionado, a consulta fica associada à sua própria empresa', false);
});

// Handoff da etapa 1: "Escolher consultas" leva a `/app/consultas?alvo=…`, e a tela atual tem de
// abrir com esses alvos já marcados. O contrato é o `data-prefill` que a view entrega ao JS — a
// asserção lê o JSON renderizado, não o array do controller, para pegar quebra na view também.
it('o handoff para /app/consultas abre com os alvos da relacao e descarta alvo alheio', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    $outro = User::factory()->create();
    $cli = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);
    $par = Participante::forceCreate([
        'user_id' => $admin->id, 'cliente_id' => donoTeste($admin->id), 'documento' => '44555666000181',
        'razao_social' => 'Fornecedor Norte', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL',
    ]);
    $alheio = Cliente::forceCreate(['user_id' => $outro->id, 'nome' => 'Alheio', 'documento' => '88999000000181']);

    $html = $this->actingAs($admin)
        ->get("/app/consultas?fluxo=alvos&alvo=cliente:{$cli->id},participante:{$par->id},cliente:{$alheio->id}")
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-fluxo-alvos="1"');
    expect(preg_match("/data-prefill='([^']*)'/", $html, $m))->toBe(1);
    $alvos = collect(json_decode(html_entity_decode($m[1], ENT_QUOTES), true)['alvos'] ?? [])
        ->map(fn (array $a) => $a['tipo'].':'.$a['id'])
        ->sort()->values()->all();

    expect($alvos)->toBe(collect(["cliente:{$cli->id}", "participante:{$par->id}"])->sort()->values()->all());
});

it('monta o catalogo uma vez no handoff e adia os paineis de cobertura', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cli = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);
    $catalogo = Mockery::mock(\App\Services\Advocacia\CatalogoFontesAvulsas::class, [app(\App\Services\Consultas\FonteRegistry::class)])->makePartial();
    $catalogo->shouldReceive('grupos')->passthru()->byDefault();
    $catalogo->shouldReceive('grupos')->with(null, $admin->id)->once()->passthru();
    app()->instance(\App\Services\Advocacia\CatalogoFontesAvulsas::class, $catalogo);

    $this->actingAs($admin)->get("/app/consultas?fluxo=alvos&alvo=cliente:{$cli->id}&fonte=cadastro,inexistente")
        ->assertOk()
        ->assertSee('consulta-coberturas.js', false)
        ->assertDontSee('id="cobertura-trf-modal"', false)
        ->assertDontSee('id="cobertura-registro-imoveis-modal"', false)
        ->assertSee('"fontes":["cadastro"]', false);
});

it('entrega somente o painel de cobertura solicitado e recusa chave desconhecida', function (string $painel, string $id) {
    $this->actingAs(User::factory()->create())
        ->get('/app/consultas/cobertura/'.$painel)
        ->assertOk()->assertSee('id="'.$id.'"', false)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/app/consultas/cobertura/inexistente')->assertNotFound();
    if ($painel === 'trf') {
        $this->get('/app/consultas/cobertura/trf')->assertDontSee('id="cobertura-ceat-modal"', false);
    }
})->with([
    ['municipal', 'cobertura-cnd-municipal-modal'], ['trf', 'cobertura-trf-modal'],
    ['ceat', 'cobertura-ceat-modal'], ['onr', 'cobertura-registro-imoveis-modal'],
    ['previa', 'cobertura-previa-modal'], ['obito', 'cobertura-obito-modal'],
]);

it('exige autenticacao para carregar cobertura de consultas', function () {
    $this->get('/app/consultas/cobertura/trf')->assertRedirect('/login');
});

it('nunca consultados deixa de fora cliente inativo, como a lista de clientes da consulta', function () {
    $u = User::factory()->create();
    $ativo = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Ativo', 'documento' => '11222333000181']);
    Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Inativo', 'documento' => '22333444000181', 'ativo' => false]);

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['nunca_consultados']['refs'])->toBe(["cliente:{$ativo->id}"]);
});

it('leva a identidade PF salva para fontes por referencia ou documento sem pedir nascimento novamente', function (string $entrada) {
    $admin = User::factory()->create(['is_admin' => true]);
    $cpf = '52998224725';
    $cliente = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Pessoa Teste', 'documento' => $cpf, 'tipo_pessoa' => 'PF']);
    app(\App\Services\PrivCpfDataService::class)->lembrarIdentidade($cpf, [
        'nome' => 'Pessoa Teste', 'birthdate' => '1980-05-10', 'sexo' => 'F', 'nome_mae' => 'Mãe Teste',
    ]);
    $query = $entrada === 'referencia' ? 'alvo=cliente:'.$cliente->id : 'documento='.$cpf;
    $html = $this->actingAs($admin)->get('/app/consultas?fluxo=alvos&fonte=cadastro_pf&'.$query)
        ->assertOk()->getContent();

    expect(preg_match("/data-prefill='([^']*)'/", $html, $m))->toBe(1);
    $prefill = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    $alvo = $entrada === 'referencia' ? $prefill['alvos'][0] : $prefill['alvo'];
    expect($alvo['dadosPf'])->toMatchArray([
        'nome' => 'Pessoa Teste', 'birthdate' => '1980-05-10', 'sexo' => 'F', 'nome_mae' => 'Mãe Teste',
    ]);
})->with(['referencia', 'documento']);

it('atalhos trazem o nome de cada ref, inclusive participante, e nada de outra conta', function () {
    $u = User::factory()->create();
    $outro = User::factory()->create();
    $p = Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '44555666000181', 'razao_social' => 'Fornecedor Distante Ltda', 'uf' => 'GO', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    certidaoPara($u, 'participante', $p->id, 'cndt', 'Positiva', '2026-12-01');
    $c = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Cliente Novo', 'razao_social' => 'Cliente Novo SA', 'documento' => '77888999000181']);
    $alheioP = Participante::forceCreate(['user_id' => $outro->id, 'cliente_id' => donoTeste($outro->id), 'documento' => '55666777000181', 'razao_social' => 'Segredo Alheio Ltda', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    certidaoPara($outro, 'participante', $alheioP->id, 'cndt', 'Positiva', '2026-12-01');

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['nomes']["participante:{$p->id}"])->toMatchArray(['nome' => 'Fornecedor Distante Ltda', 'doc' => '44555666000181', 'tipo_pessoa' => 'PJ', 'uf' => 'GO'])
        ->and($r['nomes']["cliente:{$c->id}"]['nome'])->toBe('Cliente Novo SA')
        ->and($r['nomes'])->not->toHaveKey("participante:{$alheioP->id}")
        ->and(json_encode($r['nomes']))->not->toContain('Segredo Alheio');
});

it('a carteira conta no grupo so as empresas, como a expansao do grupo', function () {
    config(['consulta_alvo.publico' => false]);
    $u = User::factory()->create(['is_admin' => true]);
    $g = \App\Models\ParticipanteGrupo::forceCreate(['user_id' => $u->id, 'nome' => 'Fornecedores']);
    $pj = Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '44555666000181', 'tipo_documento' => 'PJ', 'origem_tipo' => 'MANUAL']);
    $pf = Participante::forceCreate(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id), 'documento' => '52998224725', 'tipo_documento' => 'PF', 'origem_tipo' => 'MANUAL']);
    $g->participantes()->attach([$pj->id, $pf->id]);

    $html = $this->actingAs($u)->get('/app/consultas', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->getContent();

    // Lê o JSON do atributo como o JS lê (decodificado), não pela forma escapada no HTML.
    preg_match("/data-grupos='([^']*)'/", $html, $m);
    expect(json_decode(html_entity_decode($m[1]), true))->toBe([['id' => $g->id, 'nome' => 'Fornecedores', 'total' => 1]]);
});

it('parametro de fluxo nao abre piloto para ator sem acesso', function () {
    config(['consulta_alvo.publico' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/consultas?fluxo=alvos')
        ->assertOk()
        ->assertSee('data-fluxo-alvos="0"', false);
});

it('o piloto reúne fontes dados e execução em duas etapas sem frequência', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);

    $this->actingAs($admin)->get('/app/consultas')
        ->assertOk()->assertDontSee('<span class="ca-trilha-n">3</span>', false);
    $this->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id.'&frequencia=mensal')
        ->assertOk()
        ->assertSee('data-fluxo-alvos="1"', false)
        ->assertSee('Consultar agora')
        ->assertSee('id="cfa-finalidade-modal"', false)
        ->assertDontSee('id="cfa-preencher-dados"', false)
        ->assertDontSee('name="consulta-frequencia"', false)
        ->assertDontSee('data-ir-etapa="3"', false)
        ->assertDontSee('id="etapa-continuar"', false);
});

it('o piloto recusa periodicidade antes de cobrar ou despachar consulta', function () {
    \Illuminate\Support\Facades\Bus::fake();
    $admin = User::factory()->create(['is_admin' => true, 'credits' => 10]);

    $this->actingAs($admin)->postJson('/app/consulta/nova/fontes/executar', [
        'fluxo' => 'alvos', 'frequencia' => 'mensal', 'fontes' => ['cndt'], 'tab_id' => 'piloto-sem-recorrencia',
    ])->assertUnprocessable()->assertJsonValidationErrors('frequencia');

    expect((float) $admin->fresh()->credits)->toBe(10.0);
    $this->assertDatabaseMissing('consulta_lotes', ['user_id' => $admin->id]);
    $this->assertDatabaseMissing('monitoramento_assinaturas', ['user_id' => $admin->id]);
    \Illuminate\Support\Facades\Bus::assertNothingDispatched();
});

it('o piloto traz a confirmação condicional com os limites do config', function () {
    config(['consulta_alvo.confirmacao' => ['valor_minimo' => 80.0, 'fracao_saldo' => 0.4, 'execucoes_minimas' => 15]]);
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);

    $this->actingAs($admin)->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->assertSee('id="cfa-confirmar-modal"', false)
        ->assertSee('data-confirmar-valor="80"', false)
        ->assertSee('data-confirmar-fracao-saldo="0.4"', false)
        ->assertSee('data-confirmar-execucoes="15"', false);
});

it('fora do piloto não existe a confirmação antes de consultar', function () {
    config(['consulta_alvo.publico' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/consultas?fluxo=alvos')
        ->assertOk()
        ->assertDontSee('id="cfa-confirmar-modal"', false);
});

// Caso de 2026-10-02: a empresa própria (cadastrada com o nome do escritório e o CPF da dona)
// entrou como alvo e, na etapa Consultas, aparecia só pelo nome — a dona não se reconhecia e não
// havia como tirá-la sem voltar à etapa 1. O prefill marca a própria e a tela desenha um chip por
// alvo com o documento e o botão de tirar, ligado ao mesmo `removerAlvo` do × do card.
it('o handoff marca a empresa propria e a etapa consultas deixa tirar cada alvo', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    $propria = Cliente::forceCreate([
        'user_id' => $admin->id, 'nome' => 'Escritorio Exemplo', 'documento' => '52998224725',
        'tipo_pessoa' => 'PF', 'is_empresa_propria' => true,
    ]);
    $cli = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);

    $html = $this->actingAs($admin)
        ->get("/app/consultas?fluxo=alvos&alvo=cliente:{$propria->id},cliente:{$cli->id}")
        ->assertOk()
        ->getContent();

    expect(preg_match("/data-prefill='([^']*)'/", $html, $m))->toBe(1);
    $alvos = collect(json_decode(html_entity_decode($m[1], ENT_QUOTES), true)['alvos'] ?? [])
        ->keyBy(fn (array $a) => $a['tipo'].':'.$a['id']);

    expect($alvos["cliente:{$propria->id}"]['propria'])->toBeTrue()
        ->and($alvos["cliente:{$cli->id}"]['propria'])->toBeFalse()
        ->and($html)->toContain('id="cfa-alvos-chips"');

    $js = file_get_contents(public_path('js/consulta-fontes.js'));
    expect($js)
        ->toContain("x.addEventListener('click', function () { removerAlvo(ref); });")
        ->toContain("x.addEventListener('click', function () { removerAlvo(chave); });")
        ->toContain("selo.textContent = 'Sua empresa';")
        // Antes de tirar, o estado anterior é guardado: é o que o "Desfazer" do modal-sem-alvo
        // restaura quando a consulta fica sem nenhum alvo compatível.
        ->toMatch('/function removerAlvo\(chave\) \{\s+if \(!alvos\[chave\]\) return;\s+guardarAlvosAntesDaMudanca\(\);/');
});

// Pacote A (2026-10-02): a UF da prévia é pergunta de leigo ("Em qual estado procurar imóveis?")
// com o preço de cada estado na própria lista, e o botão mostra spinner enquanto o valor é
// conferido — parado em cinza com "Consultar agora", parecia quebrado.
it('a tela entrega o preco da previa por estado e o js pergunta o estado com preco e spinner', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    $cliente = Cliente::forceCreate(['user_id' => $admin->id, 'nome' => 'Horizonte', 'documento' => '11222333000181']);

    $html = $this->actingAs($admin)
        ->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id)
        ->assertOk()
        ->getContent();

    expect(preg_match("/data-precos-previa-uf='([^']*)'/", $html, $m))->toBe(1);
    $precos = json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    $esperado = app(\App\Services\Consultas\FonteRegistry::class)->get('pesquisa_previa_bens')
        ->precosPorUf(['user_id' => $admin->id]);
    expect($precos)->toEqual($esperado)->and($precos)->not->toBeEmpty();

    $js = file_get_contents(public_path('js/consulta-fontes.js'));
    expect($js)
        ->toContain("'Em qual estado procurar imóveis?'")
        ->toContain("sigla + (preco != null ? ' - ' + brl(preco) : ', prévia indisponível')")
        ->toContain("var rotuloBotao = calculando ? 'Calculando o valor…'")
        ->toContain('definirBotaoProcessando(btnExecutar, calculando, rotuloBotao);');
});

// Pacote B (2026-10-02): quem chega pelo atalho da etapa 1 (matrícula, telefone, placa) não passa
// pela tela de fontes. Falta dado → janela de dados; completo e cotado → confirmação com preço.
// Nunca envia sem o clique no Confirmar, e qualquer desvio devolve à tela normal.
it('o atalho vai aos dados que faltam e depois a confirmacao, sem enviar sozinho', function () {
    $js = file_get_contents(public_path('js/consulta-fontes.js'));

    // Só nasce do atalho válido, no fluxo por alvo, com a fonte vendável.
    expect($js)->toContain("if (fluxoPorAlvo && fonteEntrada && !fonteEntrada.disabled) {\n                        atalhoPendente = {");

    preg_match('/function seguirAtalho\(pendencias, bloqueio\) \{(.*?)\n        \}\n/s', $js, $m);
    $corpo = $m[1] ?? '';
    expect($corpo)->not->toBe('')
        ->toContain('abrirPendenciasPiloto();')
        ->toContain("if (cotacaoPiloto.estado !== 'confirmada' || bloqueio || btnExecutar.disabled) {")
        ->toContain('abrirConfirmacao(motivos, function () {');

    // O envio só existe DENTRO do callback da confirmação — nunca direto no corpo.
    $semCallback = preg_replace('/abrirConfirmacao\(motivos, function \(\) \{.*?\}\);/s', '', $corpo);
    expect($semCallback)->not->toContain('enviarConsulta(');

    // Reavaliado a cada mudança do botão (cotação nova, janela fechada).
    // O Pix da primeira consulta (20/11/2026) entrou entre as duas linhas; o atalho segue no fim.
    expect($js)->toMatch("/if \\(recotar\\) recotar\\.hidden = cotacaoPiloto\\.estado !== 'erro';\\n(?:(?!\\n        \\}\\n).)*?\\n            seguirAtalho\\(pendencias, bloqueio\\);\\n        \\}/s");
});

it('redireciona o endereço antigo preservando os parâmetros', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/consultas/alvos?fonte=cndt&modo=monitoramento')
        ->assertStatus(301)
        ->assertRedirect('/app/consultas?fonte=cndt&modo=monitoramento');
});

it('o endereço /consultas, de antes de 26/11/2026, leva a /app/consultas com os parâmetros', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/consultas?filiais=33000167000101&fonte=cndt')
        ->assertStatus(301)
        ->assertRedirect('/app/consultas?filiais=33000167000101&fonte=cndt');
    $this->actingAs($admin)->get('/app/consultas?filiais=33000167000101&fonte=cndt')
        ->assertOk()
        ->assertSee('data-filiais-inicial="33000167000101"', false);
});

it('query a limpar redireciona uma vez para a etapa de alvos, sem laço', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get('/app/consultas?clientes=999999999&fonte=cndt')
        ->assertRedirect('/app/consultas?fonte=cndt');
    $this->actingAs($admin)->get('/app/consultas?fonte=cndt')
        ->assertOk()
        ->assertSee('Quem você vai consultar?', false);
});

it('sem alvo válido sempre retorna para a etapa de alvos', function (string $query) {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/consultas?fluxo=alvos'.$query)
        ->assertRedirect('/app/consultas');
})->with(['sem seleção' => '', 'referência inexistente' => '&alvo=cliente:999999999']);

it('sem saldo, a barra do fluxo por alvo mostra o total e quanto falta, não "valor ainda não confirmado"', function () {
    // Luan, 08/12/2026: sem saldo a tela não mostrava o preço. Conferir não cobra; o total precisa aparecer.
    $js = file_get_contents(public_path('js/consulta-fontes.js'));

    expect($js)
        ->toContain('semSaldo: valorValido && !data.saldo_suficiente && !data.preco_estimado')
        ->toContain("(confirmado || viaPix || cotacaoPiloto.semSaldo) ? 'Total ' + brl(cotacaoPiloto.total)")
        ->toContain("'Faltam ' + brl(")
        ->not->toContain("'Saldo insuficiente. Adicione saldo antes de consultar.'");
});
