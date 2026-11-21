<?php

use App\Support\Consultas\BuscaReversa;

it('cadastro do solicitante não acompanha busca por argumento; fonte comum no lote o mantém', function () {
    config(['dados_receita.alvo_nao_e_assunto' => ['titular_telefone', 'confirmacao_veicular', 'registradores_matricula']]);

    expect(BuscaReversa::semAssuntoCadastral(['confirmacao_veicular']))->toBeTrue()
        ->and(BuscaReversa::semAssuntoCadastral(['registradores_matricula']))->toBeTrue()
        ->and(BuscaReversa::semAssuntoCadastral(['confirmacao_veicular', 'cadastro']))->toBeFalse()
        ->and(BuscaReversa::semAssuntoCadastral(null))->toBeFalse();
});
