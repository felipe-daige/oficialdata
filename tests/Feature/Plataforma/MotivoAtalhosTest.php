<?php

use App\Models\ConsultaLote;
use App\Models\User;
use App\Support\MotivoAtalhos;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

/*
 * Pedido do Felipe (15/12/2026): atalhos de motivo em todo campo onde se digita o motivo. O comportamento na tela é do
 * script global (`tests/Frontend/finalidade-contador.test.mjs`); aqui, os dados que o servidor entrega a ele.
 */

uses(RefreshDatabase::class);

function motivoLote(User $user, ?string $motivo): void
{
    $lote = new ConsultaLote;
    $lote->forceFill(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'sensivel_finalidade' => $motivo])->save();
}

/** O JSON que o layout entrega ao script, como o navegador o lê. */
function motivoDados(string $html): array
{
    expect(preg_match('#<script type="application/json" id="motivo-atalhos-dados">(.*?)</script>#s', $html, $m))->toBe(1);

    return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
}

it('o último motivo é o da própria pessoa, o mais recente', function () {
    [$ana, $bia] = [User::factory()->create(), User::factory()->create()];
    motivoLote($ana, 'Auditoria interna de contratos');
    motivoLote($ana, 'Cobrança extrajudicial do contrato 12');
    motivoLote($ana, null);
    motivoLote($bia, 'Motivo que a Ana não pode ver');

    expect(MotivoAtalhos::dados($ana)['ultimo'])->toBe('Cobrança extrajudicial do contrato 12')
        ->and(MotivoAtalhos::dados(User::factory()->create())['ultimo'])->toBeNull()
        ->and(MotivoAtalhos::dados(null)['ultimo'])->toBeNull();
});

it('motivo curto demais ou igual a um atalho não vira "último"', function (string $motivo) {
    $user = User::factory()->create();
    motivoLote($user, $motivo);

    expect(MotivoAtalhos::dados($user)['ultimo'])->toBeNull();
})->with([
    'abaixo do mínimo' => 'curto',
    'atalho aparado' => 'Diligência da parte contrária no processo nº',
    'atalho em minúsculas' => 'compliance de cliente ou fornecedor antes de contratar',
]);

it('o "usado" é o último motivo mesmo quando é o texto de um atalho, e some abaixo do mínimo', function () {
    $user = User::factory()->create();
    $atalho = config('advocacia.sensivel.atalhos')[0]['texto'];
    motivoLote($user, '  '.$atalho.'  ');

    expect(MotivoAtalhos::dados($user))->toMatchArray(['ultimo' => null, 'usado' => trim($atalho)]);
    motivoLote($user, 'curto');
    expect(MotivoAtalhos::dados($user)['usado'])->toBeNull()
        ->and(MotivoAtalhos::dados($user, MotivoAtalhos::PUBLICO_FICHA)['usado'])->toBeNull();
});

it('todo atalho tem rótulo curto e passa do mínimo sozinho, sem travessão', function (string $publico) {
    $atalhos = MotivoAtalhos::atalhos($publico);

    expect($atalhos)->not->toBeEmpty();
    foreach ($atalhos as $a) {
        expect(mb_strlen(trim($a['texto'])))->toBeGreaterThanOrEqual((int) config('advocacia.sensivel.finalidade_min'))
            ->and(mb_strlen($a['rotulo']))->toBeLessThanOrEqual(24)
            ->and($a['rotulo'].$a['texto'])->not->toContain('—');
    }
})->with([MotivoAtalhos::PUBLICO_APP, MotivoAtalhos::PUBLICO_FICHA]);

it('a tela logada leva os atalhos e o último motivo, e o texto da pessoa não fecha a tag', function () {
    $user = User::factory()->create(['is_admin' => true]);
    motivoLote($user, 'Cobrança </script><script>alert(1)</script>');

    $html = actingAs($user)->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)');
    $dados = motivoDados($html);
    expect($dados['ultimo'])->toBe('Cobrança </script><script>alert(1)</script>')
        ->and(array_column($dados['atalhos'], 'rotulo'))->toBe(array_column(config('advocacia.sensivel.atalhos'), 'rotulo'));
});

it('a Ficha leva os atalhos de imóvel, nunca o motivo da área logada', function () {
    $user = User::factory()->create();
    motivoLote($user, 'Motivo escrito na OficialData');

    $html = actingAs($user)->get('https://fichadoimovel.com.br/')->assertOk()
        ->assertSee('js/finalidade-contador.js', false)->getContent();

    $dados = motivoDados($html);
    expect($dados['ultimo'])->toBeNull()
        ->and(array_column($dados['atalhos'], 'rotulo'))->toBe(array_column(config('advocacia.sensivel.atalhos_ficha'), 'rotulo'));
});
