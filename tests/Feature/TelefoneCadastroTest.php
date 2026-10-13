<?php

it('recusa telefone inválido nas etapas e no envio final do cadastro', function ($rota, $etapa) {
    $response = $this->postJson($rota, ['etapa' => $etapa, 'telefone' => '55199980929']);
    if ($rota === '/cadastro') {
        $response->assertRedirect()->assertSessionHasErrors('telefone');
    } else {
        $response->assertStatus(422)->assertJsonValidationErrors('telefone');
    }
})->with([
    ['/cadastro/validar-etapa', 'dados'],
    ['/cadastro/validar-etapa', 'conta'],
    ['/cadastro', null],
]);
