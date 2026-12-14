<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Fontes\CndMunicipalFonte;
use App\Services\Consultas\InscricaoMunicipalResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function novoUser(): User
{
    return User::factory()->create();
}

it('perfil com IM salva: retorna e NÃO consulta o acervo (número resolvido 1x)', function () {
    $u = novoUser();
    $cli = Cliente::create([
        'user_id' => $u->id, 'documento' => '56786908000127', 'razao_social' => 'COPECAR',
        'inscricao_municipal' => '123456',
    ]);

    $im = app(InscricaoMunicipalResolver::class)
        ->resolver(['cnpj' => '56786908000127'], 'cliente', $cli->id, $u->id);

    expect($im)->toBe('123456');
});

it('persistir nunca sobrescreve IM já informada (manual vence)', function () {
    $u = novoUser();
    $cli = Cliente::create([
        'user_id' => $u->id, 'documento' => '56786908000127', 'razao_social' => 'COPECAR',
        'inscricao_municipal' => 'MANUAL-1',
    ]);

    app(InscricaoMunicipalResolver::class)->persistir('cliente', $cli->id, 'OUTRA');

    expect($cli->fresh()->inscricao_municipal)->toBe('MANUAL-1');
});

it('persistir preenche perfil com IM string-vazia (não só NULL)', function () {
    $u = novoUser();
    $cli = Cliente::create([
        'user_id' => $u->id, 'documento' => '56786908000127', 'razao_social' => 'COPECAR',
        'inscricao_municipal' => '', // ex.: EFD 0000 gravou sentinela vazia
    ]);

    app(InscricaoMunicipalResolver::class)->persistir('cliente', $cli->id, '990141600');

    expect($cli->fresh()->inscricao_municipal)->toBe('990141600');
});

it('nada no perfil nem no acervo: retorna null (CND cai em INDISPONIVEL até colher/manual)', function () {
    $u = novoUser();
    $part = Participante::create([
        'cliente_id' => donoTeste($u->id),
        'user_id' => $u->id, 'documento' => '11222333000199', 'razao_social' => 'SEM IM',
    ]);

    $im = app(InscricaoMunicipalResolver::class)
        ->resolver(['cnpj' => '11222333000199'], 'participante', $part->id, $u->id);

    expect($im)->toBeNull();
});

it('CNPJ que era participante com IM vira cliente: a IM migra na consolidacao e segue resolvivel', function () {
    $u = novoUser();
    // Contraparte (participante) com IM já resolvida (ex.: colhida de uma CND anterior).
    Participante::create([
        'cliente_id' => donoTeste($u->id),
        'user_id' => $u->id, 'documento' => '56786908000127', 'razao_social' => 'COPECAR PART',
        'inscricao_municipal' => 'CROSS-777',
    ]);
    // O usuário passa a administrar esse CNPJ → vira Cliente. A invariante de identidade
    // proíbe o mesmo documento em ambos: consolida o participante no cliente. A IM (número
    // estável, resolvido 1x) MIGRA para o cliente em vez de se perder com o participante.
    $cliente = Cliente::create([
        'user_id' => $u->id, 'documento' => '56786908000127', 'razao_social' => 'COPECAR MATRIZ',
    ]);

    expect($cliente->fresh()->inscricao_municipal)->toBe('CROSS-777')
        ->and(Participante::where('user_id', $u->id)->where('documento', '56786908000127')->exists())->toBeFalse();

    // E o resolver serve a IM pelo perfil do cliente, sem reconsulta.
    $im = app(InscricaoMunicipalResolver::class)
        ->resolver(['cnpj' => '56.786.908/0001-27'], 'cliente', $cliente->id, $u->id);
    expect($im)->toBe('CROSS-777');
});

it('cross-cadastro não vaza IM entre usuários diferentes', function () {
    $u1 = novoUser();
    $u2 = novoUser();
    Cliente::create([
        'user_id' => $u1->id, 'documento' => '56786908000127', 'razao_social' => 'DELE',
        'inscricao_municipal' => 'PRIVADA',
    ]);
    $part = Participante::create([
        'cliente_id' => donoTeste($u2->id),
        'user_id' => $u2->id, 'documento' => '56786908000127', 'razao_social' => 'OUTRO USER',
    ]);

    $im = app(InscricaoMunicipalResolver::class)
        ->resolver(['cnpj' => '56786908000127'], 'participante', $part->id, $u2->id);

    expect($im)->toBeNull();
});

it('CndMunicipalFonte::params envia inscricao_municipal só quando presente', function () {
    $f = new CndMunicipalFonte;

    $sem = $f->params(['cnpj' => '56786908000127', 'uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO']);
    expect($sem)->not->toHaveKey('inscricao_municipal');

    $com = $f->params([
        'cnpj' => '56786908000127', 'uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO',
        'inscricao_municipal' => '123456',
    ]);
    expect($com['inscricao_municipal'])->toBe('123456');
});
