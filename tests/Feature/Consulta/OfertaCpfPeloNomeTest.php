<?php

use App\Models\User;
use App\Support\Consultas\DescobreDocumento;
use Illuminate\Foundation\Testing\DatabaseTransactions;

use function Pest\Laravel\actingAs;

/*
 * Conversa 50 (26/11/2026): "investigo a pessoa e vem essa fonte CPF pelo nome completo quando já tem o CPF".
 * Na tela de Consultas o alvo é sempre um documento: para pessoa física, a busca que acha o CPF não se oferece.
 * Para empresa segue (o CPF do sócio pelo nome). O contrato da fonte (API, canvas) não muda.
 */

uses(DatabaseTransactions::class);

it('a regra de oferta tira PF só da fonte que descobre o CPF', function () {
    expect(DescobreDocumento::tiposDeOferta('busca_cpf_por_nome', ['PF', 'PJ']))->toBe(['PJ'])
        ->and(DescobreDocumento::tiposDeOferta('cndt', ['PF', 'PJ']))->toBe(['PF', 'PJ']);
});

it('a tela de Consultas oferece a busca do CPF pelo nome só a alvo empresa', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'documento' => '52998224725', 'nome' => 'Pessoa Com CPF', 'tipo_pessoa' => 'PF']);
    $html = actingAs($user)->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id)->assertOk()->getContent();

    preg_match_all('/<input type="checkbox" name="fontes\[\]" value="busca_cpf_por_nome"[^>]*>/', $html, $caixas);
    expect($caixas[0])->not->toBeEmpty();
    foreach ($caixas[0] as $caixa) {
        expect($caixa)->toContain('data-tipos-pessoa=\'["PJ"]\'');
    }
});

it('o contrato da fonte segue aceitando PF e PJ (API e canvas usam o nome de outra pessoa)', function () {
    expect(app(App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte::class)->aceitaPessoa())->toBe(['PF', 'PJ']);
});
