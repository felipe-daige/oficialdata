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
