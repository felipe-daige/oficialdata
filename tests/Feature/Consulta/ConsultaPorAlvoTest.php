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

    $this->actingAs($admin)->get('/app/consultas/alvos')
        ->assertOk()
        ->assertSee('Quem você vai consultar?', false)
        ->assertSee('data-limite-relacao="50"', false);
});

it('quem nao e admin volta para a consulta atual', function () {
    config(['consulta_alvo.publico' => false]);
    $user = User::factory()->create(['is_admin' => false]);

    $this->actingAs($user)->get('/app/consultas/alvos')->assertRedirect('/app/consultas');
});

it('colaborador de conta com dono admin nao herda o piloto', function () {
    config(['consulta_alvo.publico' => false]);
    // Helper global de tests/Pest.php: dono + colaborador operador na mesma conta.
    [$dono, $colaborador] = contaComColaborador();
    $dono->forceFill(['is_admin' => true])->save();

    $this->actingAs($colaborador)->get('/app/consultas/alvos')->assertRedirect('/app/consultas');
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

it('a tela traz as tres entradas, o segmento pedem atencao e a relacao', function () {
    config(['consulta_alvo.publico' => false]);
    // Fragmento AJAX: só a view entra na checagem de `text-xs` — o layout não é escopo da tela.
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/consultas/alvos', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('id="ca-campo"', false)
        ->assertSee('role="combobox"', false)
        ->assertSee('aria-controls="ca-sug"', false)
        ->assertSee('data-modo="colar"', false)
        ->assertSee('data-seg="atencao"', false)
        ->assertSee('href="/app/consulta/historico"', false)
        ->assertSee('href="/app/monitoramento"', false)
        ->assertDontSee('id="ca-atalhos"', false)
        ->assertSee('id="ca-relacao"', false)
        ->assertSee('Nada é cobrado nesta etapa', false)
        ->assertSee('/js/consulta-alvos.js', false)
        ->assertDontSee('text-xs', false);
});

it('a tela entrega ao js os enderecos, o vinculo padrao e o religamento do spa', function () {
    config(['consulta_alvo.publico' => false]);
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/consultas/alvos', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('data-url-resolver-lote="'.route('app.consulta.nova.alvo.resolver-lote').'"', false)
        ->assertSee('data-url-previa="'.route('app.consulta.alvos.previa').'"', false)
        ->assertSee('data-vinculo-padrao="'.\App\Support\VinculoParticipante::padrao().'"', false)
        ->assertSee('data-spa-init="initConsultaAlvos"', false)
        ->assertSee('/css/consulta-alvos.css', false);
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
        ->get("/app/consultas?alvo=cliente:{$cli->id},participante:{$par->id},cliente:{$alheio->id}")
        ->assertOk()
        ->getContent();

    expect(preg_match("/data-prefill='([^']*)'/", $html, $m))->toBe(1);
    $alvos = collect(json_decode(html_entity_decode($m[1], ENT_QUOTES), true)['alvos'] ?? [])
        ->map(fn (array $a) => $a['tipo'].':'.$a['id'])
        ->sort()->values()->all();

    expect($alvos)->toBe(collect(["cliente:{$cli->id}", "participante:{$par->id}"])->sort()->values()->all());
});

it('nunca consultados deixa de fora cliente inativo, como a lista de clientes da consulta', function () {
    $u = User::factory()->create();
    $ativo = Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Ativo', 'documento' => '11222333000181']);
    Cliente::forceCreate(['user_id' => $u->id, 'nome' => 'Inativo', 'documento' => '22333444000181', 'ativo' => false]);

    $r = app(AtalhosCarteira::class)->montar($u->id, CarbonImmutable::parse('2026-09-25'));

    expect($r['nunca_consultados']['refs'])->toBe(["cliente:{$ativo->id}"]);
});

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

    $html = $this->actingAs($u)->get('/app/consultas/alvos', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->getContent();

    // Lê o JSON do atributo como o JS lê (decodificado), não pela forma escapada no HTML.
    preg_match("/data-grupos='([^']*)'/", $html, $m);
    expect(json_decode(html_entity_decode($m[1]), true))->toBe([['id' => $g->id, 'nome' => 'Fornecedores', 'total' => 1]]);
});
