<?php

use App\Models\EventoUso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Sem o gate ligado as fontes pagas caem fora do catálogo e o cálculo responde 422. Fictício:
    // nenhuma chamada de provedor acontece num cálculo de custo.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

function chamarCalculo(User $user, array $extra = [])
{
    return test()->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', $extra + [
        'fontes' => ['cnd_federal', 'cndt'],
        'quantidade' => 1,
        'tab_id' => 'aba-123',
    ]);
}

it('grava custo_calculado com as fontes marcadas e o valor exibido', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['cnd_federal', 'cndt'],
        'quantidade' => 1,
    ])->assertOk();

    $evento = EventoUso::where('user_id', $user->id)->where('tipo', EventoUso::CUSTO_CALCULADO)->sole();
    expect($evento->contexto['fontes'])->toBe(['cnd_federal', 'cndt'])
        ->and($evento->contexto)->toHaveKey('valor_exibido');
});

it('grava o evento mesmo quando o usuario nao tem saldo', function () {
    $user = User::factory()->create(['credits' => 0]);

    $resposta = chamarCalculo($user)->assertOk();

    expect($resposta->json('saldo_suficiente'))->toBeFalse();
    $evento = EventoUso::where('user_id', $user->id)->where('tipo', EventoUso::CUSTO_CALCULADO)->sole();
    expect($evento->sessao_id)->toBe('aba-123')
        ->and($evento->contexto['quantidade'])->toBe(1);
});

it('nao grava documento do alvo no contexto', function () {
    $user = User::factory()->create();
    $cpf = '19131243000197';

    chamarCalculo($user, ['dados_pf' => [['tipo_pessoa' => 'PJ', 'documento' => $cpf]], 'fontes' => ['cndt']])->assertOk();

    $evento = EventoUso::where('user_id', $user->id)->sole();
    expect(json_encode($evento->contexto))->not->toContain($cpf)
        ->and($evento->contexto)->not->toHaveKey('dados_pf');
});

it('nunca lanca: falha de escrita ou dado malformado nao interrompe quem chamou', function () {
    $servico = app(\App\Services\Analista\RegistrarEventoUso::class);

    // Falha de escrita: a tabela some no meio do caminho.
    Illuminate\Support\Facades\Schema::drop('eventos_uso');
    $evento = $servico->registrar(null, EventoUso::TELA_VISTA, ['tela' => '/app/x']);
    expect($evento)->toBeInstanceOf(EventoUso::class)->and($evento->exists)->toBeFalse();

    // Tela chegando como array: conversão para string estoura antes do save.
    $evento = $servico->registrar(null, EventoUso::TELA_VISTA, ['tela' => ['x']]);
    expect($evento->exists)->toBeFalse();
});
