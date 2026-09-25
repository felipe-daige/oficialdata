<?php

use App\Services\Consultas\Fontes\CndFederalFonte;

/**
 * No `611` a mensagem é a frase da Receita, sem o jargão da InfoSimples na frente.
 *
 * O card da CND Federal abria com "Os dados estão incompletos no site ou aplicativo de origem e
 * não puderam ser retornados." — texto do provedor que soa como falha técnica — antes do que a
 * Receita de fato disse sobre o contribuinte (lote 763, 2026-09-24).
 */
it('611 mostra só o que a Receita escreveu', function () {
    $raw = [
        'code' => 611,
        'code_message' => 'Os dados estão incompletos no site ou aplicativo de origem e não puderam ser retornados.',
        'errors' => ['As informações disponíveis na Receita Federal sobre o contribuinte 65.608.365/0001-49 são insuficientes para emitir a certidão pela Internet.'],
        'data' => [],
    ];

    $bloco = (new CndFederalFonte)->normalizar($raw, 'indeterminado')['cnd_federal'];

    expect($bloco['mensagem'])->toBe('As informações disponíveis na Receita Federal sobre o contribuinte 65.608.365/0001-49 são insuficientes para emitir a certidão pela Internet.')
        ->and($bloco['status'])->toBe('INDETERMINADO');
});

it('611 sem errors mantém o texto do provedor, para não ficar sem mensagem', function () {
    $raw = ['code' => 611, 'code_message' => 'Os dados estão incompletos.', 'errors' => [], 'data' => []];

    expect((new CndFederalFonte)->normalizar($raw, 'indeterminado')['cnd_federal']['mensagem'])->toBe('Os dados estão incompletos.');
});
