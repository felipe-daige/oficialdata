<?php

use App\Services\Consultas\Fontes\Advocacia\MandadoPrisaoFonte;

/**
 * Caminho POSITIVO do BNMP provado por payload sintético, não por chamada real.
 *
 * Decisão deliberada: provar este `200` ao vivo exigiria consultar o CPF de uma pessoa real com
 * mandado em aberto — dado pessoal sensível de terceiro (LGPD art. 11), sem a finalidade legítima
 * que o próprio produto exige de quem usa esta fonte. Um teste de parser não é finalidade legítima.
 *
 * O fixture cobre o contrato melhor do que a chamada cobriria: exercita campos que um alvo real
 * qualquer provavelmente não teria todos preenchidos, roda em CI e não custa nada.
 */
test('mandado em aberto vira veredito positivo com os registros preservados', function () {
    $bloco = (new MandadoPrisaoFonte)->normalizar(['data' => [[
        'total' => 2,
        'mandados' => [
            [
                'mandado' => '0000000-00.2024.8.26.0000',
                'processo' => '0000000-00.2024.8.26.0000',
                'situacao' => 'Em aberto',
                'orgao_judicial' => '1ª Vara Criminal',
                'validade_data' => '10/01/2030',
                'tipificacao_penal' => 'Art. 171',
                'campo_que_a_origem_pode_mandar' => 'deve ser descartado',
            ],
            [
                'mandado' => '1111111-11.2025.8.26.0000',
                'processo' => '1111111-11.2025.8.26.0000',
                'situacao' => 'Em aberto',
                'orgao_judicial' => '2ª Vara Criminal',
                'validade_data' => '05/02/2031',
            ],
        ],
        'site_receipt' => 'https://exemplo/bnmp.pdf',
    ]]])['mandado_prisao'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['registros'])->toHaveCount(2)
        ->and($bloco['comprovante'])->toBe('https://exemplo/bnmp.pdf')
        // Só os campos do contrato entram no resumo persistido; ruído da origem fica de fora.
        ->and($bloco['registros'][0])->not->toHaveKey('campo_que_a_origem_pode_mandar')
        ->and($bloco['registros'][0]['situacao'])->toBe('Em aberto');
});

test('sem mandado o veredito e negativo', function () {
    // 612 na origem = nada consta (a fonte é de LISTA, onde a ausência É a resposta).
    $bloco = (new MandadoPrisaoFonte)->normalizar([
        'code' => 612,
        'code_message' => 'A consulta não retornou dados.',
    ], 'nao_encontrado')['mandado_prisao'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(0);
});
