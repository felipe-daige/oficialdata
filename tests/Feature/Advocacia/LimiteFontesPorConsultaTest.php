<?php

use App\Http\Controllers\Dashboard\ConsultaController;
use App\Models\User;
use Illuminate\Support\Facades\Bus;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O teto de fontes por consulta (`ConsultaController::MAX_FONTES_POR_CONSULTA`) é recusado pela
 * validação do servidor, e o texto dela chega cru no modal da tela. Sem mensagem própria, o
 * usuário via "The fontes field must not have more than 80 items." (locale `en`).
 */
beforeEach(function () {
    Bus::fake();
});

function fontesAcimaDoLimite(): array
{
    $total = ConsultaController::MAX_FONTES_POR_CONSULTA + 3;

    return array_map(fn (int $i) => 'fonte_'.$i, range(1, $total));
}

it('recusa consulta acima do limite com mensagem em português que diz quantas desmarcar', function () {
    $user = User::factory()->create();
    $limite = ConsultaController::MAX_FONTES_POR_CONSULTA;
    $fontes = fontesAcimaDoLimite();

    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [1],
        'fontes' => $fontes,
        'tab_id' => 'tab-test',
    ])->assertStatus(422);

    $mensagem = $resposta->json('errors.fontes.0');
    expect($mensagem)->toBe('Você marcou '.count($fontes).' fontes, mas o limite é '.$limite
        .' por consulta. Desmarque 3 para continuar.')
        ->and($resposta->json('message'))->not->toContain('must not have');
});

it('recusa plano salvo acima do limite com a mesma mensagem em português', function () {
    $user = User::factory()->create();
    $fontes = fontesAcimaDoLimite();

    $resposta = $this->actingAs($user)->postJson('/app/consulta/meus-planos', [
        'nome' => 'Plano grande',
        'fontes' => $fontes,
    ])->assertStatus(422);

    expect($resposta->json('errors.fontes.0'))->toContain('Desmarque 3 para continuar.')
        ->and($resposta->json('message'))->not->toContain('must not have');
});

it('expõe o limite para a tela conferir antes de enviar', function () {
    $view = file_get_contents(resource_path('views/autenticado/consulta/fontes.blade.php'));

    expect($view)->toContain('data-max-fontes="{{ \App\Http\Controllers\Dashboard\ConsultaController::MAX_FONTES_POR_CONSULTA }}"');
});
