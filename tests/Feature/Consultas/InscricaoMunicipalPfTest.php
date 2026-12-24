<?php

use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Fontes\CndMunicipalFonte;
use App\Services\Consultas\InscricaoMunicipalResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A ficha do alvo recusava IE e IM em bloco quando o documento era CPF ("só se aplica a CNPJ").
 * O smoke pago de 2026-08-22 mostrou que Ribeirão Preto exige `inscricao_municipal` para CPF
 * TAMBÉM — mesmo `606` billable nos dois documentos —, então o alvo PF ficava sem caminho: a
 * fonte pedia a IM e a tela não deixava cadastrar. A inscrição ESTADUAL segue PJ-only.
 */
function alvoPf(User $user, ?string $im = null): Participante
{
    return Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => '44227304873',
        'razao_social' => 'MARIA DE SOUZA',
        'uf' => 'SP',
        'municipio' => 'RIBEIRAO PRETO',
        'inscricao_municipal' => $im,
    ]);
}

it('aceita inscrição municipal em alvo CPF e recusa inscrição estadual', function () {
    $user = User::factory()->create();
    $p = alvoPf($user);

    $this->actingAs($user)
        ->postJson(route('app.consulta.alvo.inscricoes', ['tipo' => 'participante', 'id' => $p->id]),
            ['inscricao_municipal' => '990141600'])
        ->assertOk()
        ->assertJson(['success' => true, 'inscricao_municipal' => '990141600']);

    expect($p->fresh()->inscricao_municipal)->toBe('990141600');

    // IE em CPF continua recusada — é cadastro de contribuinte de ICMS.
    $this->actingAs($user)
        ->postJson(route('app.consulta.alvo.inscricoes', ['tipo' => 'participante', 'id' => $p->id]),
            ['inscricao_estadual' => '283456789'])
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    expect($p->fresh()->inscricao_estadual)->toBeNull();
});

it('com a IM cadastrada, a CND de Ribeirão Preto passa a ser aplicável ao CPF', function () {
    config()->set('advocacia.fontes_pf_liberadas', ['cnd_municipal']);
    config([
        'consultas.cnd_municipal.infosimples_ativo' => true,
        'consultas.cnd_municipal.slugs_indisponiveis' => [],
        'consultas.cnd_municipal.slugs_pf' => ['pref/sp/ribeirao-preto/cnd'],
    ]);

    $user = User::factory()->create();
    $fonte = new CndMunicipalFonte;
    $resolver = app(InscricaoMunicipalResolver::class);

    $semIm = alvoPf($user);
    $alvo = ['tipo_pessoa' => 'PF', 'cpf' => '44227304873', 'uf' => 'SP', 'municipio' => 'RIBEIRAO PRETO'];

    // Sem IM no perfil: o resolver não inventa número (cross-cadastro e acervo XML são por CNPJ)
    // e a fonte se cala — é o que evita o 606 billable que o smoke pago provou existir.
    expect($resolver->resolver($alvo, 'participante', $semIm->id, $user->id))->toBeNull()
        ->and($fonte->aplicavelPara($alvo))->toBeFalse();

    $semIm->update(['inscricao_municipal' => '990141600']);

    $im = $resolver->resolver($alvo, 'participante', $semIm->id, $user->id);
    expect($im)->toBe('990141600');

    $alvoComIm = $alvo + ['inscricao_municipal' => $im];
    expect($fonte->aplicavelPara($alvoComIm))->toBeTrue()
        ->and($fonte->params($alvoComIm))->toMatchArray([
            'cpf' => '44227304873',
            'inscricao_municipal' => '990141600',
        ]);
});
