<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\HistoricoPorIdentificador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function historicoLoteComResultado(User $user, array $contexto, array $blocos, array $extra = []): ConsultaResultado
{
    $lote = ConsultaLote::forceCreate(array_merge([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => array_keys($blocos),
    ], $extra['lote'] ?? []));

    return ConsultaResultado::forceCreate(array_merge([
        'consulta_lote_id' => $lote->id,
        'status' => 'concluido',
        'resultado_dados' => array_merge(['_alvo_contexto' => $contexto], $blocos),
    ], $extra['resultado'] ?? []));
}

it('classifica email, placa, telefone e matricula', function () {
    expect(HistoricoPorIdentificador::classificar('Fulano@Exemplo.com'))->toBe(['tipo' => 'email', 'valor' => 'fulano@exemplo.com'])
        ->and(HistoricoPorIdentificador::classificar('rwd-8j94'))->toBe(['tipo' => 'placa', 'valor' => 'RWD8J94'])
        ->and(HistoricoPorIdentificador::classificar('ABC1234'))->toBe(['tipo' => 'placa', 'valor' => 'ABC1234'])
        ->and(HistoricoPorIdentificador::classificar('(67) 99971-0175'))->toBe(['tipo' => 'telefone', 'valor' => '67999710175'])
        ->and(HistoricoPorIdentificador::classificar('+55 67 99971-0175'))->toBe(['tipo' => 'telefone', 'valor' => '67999710175'])
        ->and(HistoricoPorIdentificador::classificar('899.0'))->toBe(['tipo' => 'matricula', 'valor' => '8990'])
        ->and(HistoricoPorIdentificador::classificar('Lucia'))->toBeNull()
        ->and(HistoricoPorIdentificador::classificar(''))->toBeNull();
});

it('acha a matricula exata, agrupa por cartorio e nao traz a 89901', function () {
    $user = User::factory()->create();
    $imovel = fn (string $m, string $mun) => ['imovel_matricula' => $m, 'imovel_cartorio' => '1', 'imovel_municipio' => $mun, 'imovel_uf' => 'SP', 'birthdate' => '1959-04-10'];
    historicoLoteComResultado($user, $imovel('8990', 'FARTURA'), ['registradores_matricula' => ['ok' => true]]);
    historicoLoteComResultado($user, $imovel('8990', 'PIRAJU'), ['registradores_matricula' => ['ok' => true]]);
    historicoLoteComResultado($user, $imovel('8990', 'PIRAJU'), ['registradores_matricula' => ['ok' => true]]);
    historicoLoteComResultado($user, $imovel('89901', 'PIRAJU'), ['registradores_matricula' => ['ok' => true]]);

    $grupos = app(HistoricoPorIdentificador::class)->buscar($user, '8990');

    expect($grupos)->toHaveCount(2)
        ->and(collect($grupos)->pluck('rotulo')->all())->toEqualCanonicalizing([
            'Matrícula 8990 · 1º RI · Fartura/SP', 'Matrícula 8990 · 1º RI · Piraju/SP',
        ])
        ->and($grupos[0]['dados'])->toEqual(['imovel_matricula' => '8990', 'imovel_cartorio' => '1', 'imovel_municipio' => $grupos[0]['dados']['imovel_municipio'], 'imovel_uf' => 'SP'])
        ->and($grupos[0]['dados'])->not->toHaveKey('birthdate');
});

it('telefone so conta quando a fonte de titular rodou, com ou sem DDI', function () {
    $user = User::factory()->create();
    // Telefone DA PESSOA numa certidão comum: não é "consultado".
    historicoLoteComResultado($user, ['telefone' => '67999710175'], ['certidao_tjms' => ['ok' => true]]);
    $pesquisado = historicoLoteComResultado($user, ['telefone' => '5567999710175'], ['titular_telefone' => ['titular_documento' => '52998224725']]);

    $grupos = app(HistoricoPorIdentificador::class)->buscar($user, '(67) 99971-0175');

    expect($grupos)->toHaveCount(1)
        ->and($grupos[0]['lote_id'])->toBe($pesquisado->consulta_lote_id)
        ->and($grupos[0]['fonte'])->toBe('titular_telefone')
        ->and($grupos[0]['rotulo'])->toBe('Telefone (67) 99971-0175');
});

it('nao mostra lote de outra conta nem fora da retencao', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    historicoLoteComResultado($outro, ['placa' => 'RWD8J94'], ['confirmacao_veicular' => ['ok' => true]]);
    $velho = historicoLoteComResultado($user, ['placa' => 'RWD8J94'], ['confirmacao_veicular' => ['ok' => true]]);
    ConsultaLote::whereKey($velho->consulta_lote_id)->update(['created_at' => now()->subYears(3)]);

    $entitlements = Mockery::mock(\App\Services\Entitlements\EntitlementService::class);
    $entitlements->shouldReceive('retencaoMeses')->andReturn(3);
    app()->instance(\App\Services\Entitlements\EntitlementService::class, $entitlements);

    expect(app(HistoricoPorIdentificador::class)->buscar($user, 'RWD8J94'))->toBe([]);
});

it('alvo excluido devolve ref nula e alvo existente devolve ref e nome', function () {
    $user = User::factory()->create();
    $cli = Cliente::forceCreate(['user_id' => $user->id, 'nome' => 'Horizonte', 'razao_social' => 'Horizonte Ltda', 'documento' => '11222333000181']);
    historicoLoteComResultado($user, ['email' => 'a@b.com'], ['titular_email' => ['ok' => true]], ['resultado' => ['cliente_id' => $cli->id]]);
    historicoLoteComResultado($user, ['email' => 'c@d.com'], ['titular_email' => ['ok' => true]]);

    $com = app(HistoricoPorIdentificador::class)->buscar($user, 'A@B.com');
    $sem = app(HistoricoPorIdentificador::class)->buscar($user, 'c@d.com');

    expect($com[0]['alvo_ref'])->toBe('cliente:'.$cli->id)
        ->and($com[0]['alvo_nome'])->toBe('Horizonte Ltda')
        ->and($sem[0]['alvo_ref'])->toBeNull();
});

it('rota responde os grupos para quem tem o piloto e fecha para quem nao tem', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);
    historicoLoteComResultado($admin, ['placa' => 'RWD8J94'], ['confirmacao_veicular' => ['ok' => true]]);

    $this->actingAs($admin)->getJson('/app/consultas/alvos/ja-consultados?termo=rwd8j94')
        ->assertOk()
        ->assertJsonPath('grupos.0.rotulo', 'Placa RWD8J94');

    $this->actingAs($admin)->getJson('/app/consultas/alvos/ja-consultados?termo=Lucia')
        ->assertOk()->assertJsonPath('grupos', []);

    $comum = User::factory()->create();
    $this->actingAs($comum)->getJson('/app/consultas/alvos/ja-consultados?termo=rwd8j94')->assertForbidden();
});

it('busca o e-mail completo da gaveta e nunca devolve o histórico de um prefixo', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $email = str_repeat('x', 64).'@'.str_repeat('a', 60).'.'.str_repeat('b', 60).'.'.str_repeat('c', 55).'.example.org';
    expect(strlen($email))->toBe(254);
    $resultado = historicoLoteComResultado($admin, ['email' => $email], ['titular_email' => ['ok' => true]]);
    $url = '/app/consultas/alvos/ja-consultados?termo='.rawurlencode(strtoupper($email));
    $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonCount(1, 'grupos')
        ->assertJsonPath('grupos.0.identificador', $email)->assertJsonPath('grupos.0.lote_id', $resultado->consulta_lote_id);
    $this->getJson($url.'x')->assertOk()->assertJsonPath('grupos', [])->assertJsonPath('encontrados', []);
});

it('a etapa alvos entrega a url da busca ao js', function () {
    config(['consulta_alvo.publico' => false]);
    $admin = User::factory()->create(['is_admin' => true]);

    expect($this->actingAs($admin)->get('/app/consultas')->assertOk()->getContent())
        ->toContain('data-url-ja-consultados="'.route('app.consulta.alvos.ja-consultados').'"');
});

// Pendência menor (2026-10-08): "8 990" gravado com espaço e telefone com o 0 de tronco ("067…")
// não eram achados — PHP e SQL normalizavam diferente.
it('acha matricula gravada com espaco e telefone com zero de tronco', function () {
    $user = User::factory()->create();
    historicoLoteComResultado($user, ['imovel_matricula' => '8 990', 'imovel_cartorio' => '1', 'imovel_municipio' => 'PIRAJU', 'imovel_uf' => 'SP'], ['registradores_matricula' => ['ok' => true]]);
    historicoLoteComResultado($user, ['telefone' => '067999710175'], ['titular_telefone' => ['ok' => true]]);

    expect(HistoricoPorIdentificador::classificar('067 99971-0175'))->toBe(['tipo' => 'telefone', 'valor' => '67999710175'])
        ->and(app(HistoricoPorIdentificador::class)->buscar($user, '8990'))->toHaveCount(1)
        ->and(app(HistoricoPorIdentificador::class)->buscar($user, '(67) 99971-0175'))->toHaveCount(1)
        ->and(app(HistoricoPorIdentificador::class)->buscar($user, '067999710175'))->toHaveCount(1);
});
