<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\AtualizarFichaCadastralService;
use App\Services\Consultas\NomeOficialNaFicha;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function blocoCadastroPf(string $cpf, string $nomeCivil, array $over = []): array
{
    return ['cadastro_pf' => array_merge([
        'status' => 'REGULAR',
        'situacao_cadastral' => 'REGULAR',
        'cpf' => $cpf,
        'nome' => $nomeCivil,
        'nome_civil' => $nomeCivil,
    ], $over)];
}

it('CNPJ: a razão social da Receita sobrescreve a digitada na ficha', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '11222333000181',
        'razao_social' => 'Acme',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($p, ['razao_social' => 'ACME COMERCIO DE PECAS LTDA', 'situacao_cadastral' => 'ATIVA']);

    expect($p->fresh()->razao_social)->toBe('ACME COMERCIO DE PECAS LTDA');
});

it('CNPJ: aspas que a Receita põe em volta da razão social não entram na ficha', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '01785999000194',
        'razao_social' => null, 'nome' => null,
    ]);

    // Grafia medida na base pública da Receita em 2026-10-19 para este CNPJ.
    app(AtualizarFichaCadastralService::class)->aplicar($cliente, [
        'razao_social' => "'' SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.''",
        'situacao_cadastral' => 'INAPTA',
    ]);

    expect($cliente->fresh()->razao_social)->toBe('SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.')
        ->and($cliente->fresh()->nome)->toBe('SISTAL - ALIMENTACAO DE COLETIVIDADE LTDA.');
});

it('CNPJ: propaga para toda ficha da conta com o mesmo documento, e nunca para outra conta', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();

    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME ANTIGA', 'nome' => 'ACME ANTIGA',
    ]);
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME ANTIGA',
    ]);
    $alheio = Participante::create([
        'cliente_id' => donoTeste($outro->id), 'user_id' => $outro->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME ANTIGA',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($participante, ['razao_social' => 'ACME NOVA LTDA']);

    expect($participante->fresh()->razao_social)->toBe('ACME NOVA LTDA')
        ->and($cliente->fresh()->razao_social)->toBe('ACME NOVA LTDA')
        ->and($cliente->fresh()->nome)->toBe('ACME NOVA LTDA')
        ->and($alheio->fresh()->razao_social)->toBe('ACME ANTIGA');
});

it('CNPJ: o nome do cliente que não era a razão (contato) é preservado', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME ANTIGA', 'nome' => 'Maria do financeiro',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($cliente, ['razao_social' => 'ACME NOVA LTDA']);

    expect($cliente->fresh()->razao_social)->toBe('ACME NOVA LTDA')
        ->and($cliente->fresh()->nome)->toBe('Maria do financeiro');
});

it('CPF: o nome civil do cadastro_pf da Receita vai para a ficha do participante', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'Joao Silva', 'nome_fantasia' => 'Joao Silva',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($p, blocoCadastroPf('52998224725', 'JOAO CARLOS DA SILVA'));

    expect($p->fresh()->razao_social)->toBe('JOAO CARLOS DA SILVA')
        ->and($p->fresh()->nome_fantasia)->toBe('JOAO CARLOS DA SILVA');
});

it('CPF: o nome civil do cadastro_pf da Receita vai para a ficha do cliente PF', function () {
    $user = User::factory()->create();
    $c = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Joao Silva',
    ]);

    app(AtualizarFichaCadastralService::class)->aplicar($c, blocoCadastroPf('52998224725', 'JOAO CARLOS DA SILVA'));

    expect($c->fresh()->nome)->toBe('JOAO CARLOS DA SILVA')
        ->and($c->nome)->toBe('JOAO CARLOS DA SILVA');
});

it('CPF: bloco de outro CPF não grava nada', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'Joao Silva',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($p, blocoCadastroPf('11144477735', 'OUTRA PESSOA'));

    expect($p->fresh()->razao_social)->toBe('Joao Silva');
});

it('CPF: cadastro_pf sem sucesso (sem nome) não grava nada', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'Joao Silva',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($p, ['cadastro_pf' => ['status' => 'INDETERMINADO', 'mensagem' => 'x']]);

    expect($p->fresh()->razao_social)->toBe('Joao Silva');
});

it('CPF: nome vindo de fonte sem fé pública (investigativa) nunca vai para a ficha', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'Joao Silva',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($p, [
        'investigativa_cpf' => ['nome' => 'JOAO BASE PRIVADA', 'cpf' => '52998224725'],
    ]);

    expect($p->fresh()->razao_social)->toBe('Joao Silva');
});

it('nome muito diferente fica registrado na ficha como aviso', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'Pedro Almeida',
    ]);

    app(NomeOficialNaFicha::class)->aplicar($p, blocoCadastroPf('52998224725', 'MARIA DE SOUZA'));

    $aviso = $p->fresh()->origem_ref['nome_substituido'] ?? null;
    expect($aviso)->not->toBeNull()
        ->and($aviso['informado'])->toBe('Pedro Almeida')
        ->and($aviso['oficial'])->toBe('MARIA DE SOUZA');
});

it('diferença só de grafia (caixa, acento, abreviação) troca sem aviso', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'José C. Silva',
        'origem_ref' => ['fonte' => 'manual'],
    ]);

    app(NomeOficialNaFicha::class)->aplicar($p, blocoCadastroPf('52998224725', 'JOSE CARLOS DA SILVA'));

    $p->refresh();
    expect($p->razao_social)->toBe('JOSE CARLOS DA SILVA')
        ->and($p->origem_ref)->toBe(['fonte' => 'manual']);
});

it('reconhece abreviação e grafia como o mesmo nome', function (string $informado, string $oficial, bool $esperado) {
    expect(NomeOficialNaFicha::parecido($informado, $oficial))->toBe($esperado);
})->with([
    ['joão silva', 'JOAO SILVA', true],
    ['Joao C. Silva', 'JOAO CARLOS DA SILVA', true],
    ['Joao Silva', 'JOAO CARLOS DA SILVA', true],
    ['Acme', 'ACME COMERCIO DE PECAS LTDA', true],
    ['Acme Ltda', 'ACME LTDA', true],
    ['Pedro Almeida', 'MARIA DE SOUZA', false],
    ['Joao Silva', 'JOSE SILVA', false],
    ['Silva Joao', 'JOAO SILVA', false],
]);

it('o aviso de troca aparece na ficha e diz qual era o nome informado', function () {
    $html = (string) $this->blade('<x-aviso-nome-oficial :ficha="$ficha" :pf="true" />', [
        'ficha' => new Participante(['origem_ref' => ['nome_substituido' => [
            'informado' => 'Pedro Almeida', 'oficial' => 'MARIA DE SOUZA', 'em' => now()->toIso8601String(),
        ]]]),
    ]);

    expect($html)->toContain('MARIA DE SOUZA')
        ->toContain('Pedro Almeida')
        ->toContain('confira o CPF');
});

it('sem troca registrada a ficha não mostra aviso', function () {
    $html = (string) $this->blade('<x-aviso-nome-oficial :ficha="$ficha" />', [
        'ficha' => new Participante(['origem_ref' => ['fonte' => 'manual']]),
    ]);

    expect($html)->not->toContain('data-aviso-nome-oficial');
});

it('salvar a ficha do participante tira o aviso e preserva o resto da origem', function () {
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME NOVA LTDA',
        'origem_ref' => ['fonte' => 'manual', 'nome_substituido' => ['informado' => 'X', 'oficial' => 'ACME NOVA LTDA']],
    ]);

    $this->actingAs($user)->putJson("/app/participante/{$p->id}", [
        'razao_social' => 'ACME NOVA LTDA',
        'cliente_id' => $p->cliente_id,
        'papel' => \App\Support\PapelParticipante::CONTRAPARTE_COMERCIAL,
    ])->assertSuccessful();

    expect($p->fresh()->origem_ref)->toBe(['fonte' => 'manual']);
});

it('salvar a ficha do cliente tira o aviso', function () {
    $user = User::factory()->create();
    $c = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME NOVA LTDA',
        'origem_ref' => ['nome_substituido' => ['informado' => 'X', 'oficial' => 'ACME NOVA LTDA']],
    ]);

    $this->actingAs($user)->putJson('/app/cliente/'.$c->id, [
        'documento' => $c->documento,
        'razao_social' => 'ACME NOVA LTDA',
    ])->assertOk();

    expect($c->fresh()->origem_ref)->toBeNull();
});
