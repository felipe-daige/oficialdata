<?php

use App\Services\Consultas\Fontes\Veicular\AgregadosFonte;
use App\Services\Consultas\Fontes\Veicular\EnderecoTelefonePlacaFonte;
use App\Services\Consultas\Fontes\Veicular\FipeFonte;
use App\Services\Consultas\Fontes\Veicular\GravameFonte;
use App\Services\Consultas\Fontes\Veicular\LeilaoScoreFonte;
use App\Services\Consultas\Fontes\Veicular\ProprietarioAtualFonte;
use App\Services\Consultas\Fontes\Veicular\RecallFonte;
use App\Services\Consultas\Fontes\Veicular\RenainfFonte;
use App\Services\Consultas\Fontes\Veicular\RenajudVeicularFonte;
use App\Services\Consultas\Fontes\Veicular\RouboFurtoFonte;
use App\Services\Consultas\Fontes\Veicular\SinistroFonte;

function fixtureDasVeiculares(string $nome): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/AppConsultaAi/{$nome}.json")), true);
}

dataset('veiculares', [
    'recall' => [RecallFonte::class, 'veicular_recall', 'veicular/auto-recall', 1.50, 'auto-recall', 'INDETERMINADO', []],
    'fipe' => [FipeFonte::class, 'veicular_fipe', 'veicular/auto-fipe', 2.00, 'auto-fipe', 'SUCESSO', [
        'precos.0.preco' => '83150,00', 'precos.0.referencia' => 'AGO 2026', 'precos.0.ano_modelo' => '2015',
    ]],
    'proprietario_atual' => [ProprietarioAtualFonte::class, 'veicular_proprietario_atual', 'veicular/auto-proprietario-atual', 2.00, 'auto-proprietario-atual', 'SUCESSO', [
        'proprietarios.0.nome' => 'MOVIDA LOCACAO DE VEICULOS S.A', 'proprietarios.0.documento' => '11.222.333/0001-81', 'proprietarios.0.uf' => 'MG',
    ]],
    'agregados' => [AgregadosFonte::class, 'veicular_agregados', 'veicular/auto-agregados', 2.30, 'auto-agregados', 'SUCESSO', [
        'veiculo.placa' => 'PGM7E91', 'veiculo.ano_modelo' => '2014', 'veiculo.uf' => 'MG', 'veiculo.carroceria' => 'NAO APLICAVEL',
    ]],
    'sinistro' => [SinistroFonte::class, 'veicular_sinistro', 'veicular/auto-sinistro-v2', 5.30, 'auto-sinistro-v2', 'INDETERMINADO', []],
    'renajud' => [RenajudVeicularFonte::class, 'veicular_renajud', 'veicular/auto-renajud', 5.30, 'auto-renajud', 'SUCESSO', [
        'existe_renajud' => true, 'restricoes.0.tribunal' => 'TJPR - TRIBUNAL DE JUSTICA DO PARANA', 'restricoes.0.processo' => '00086532120208160017',
    ]],
    'renainf' => [RenainfFonte::class, 'veicular_renainf', 'veicular/auto-renainf', 5.30, 'auto-renainf', 'INDETERMINADO', []],
    'gravame' => [GravameFonte::class, 'veicular_gravame', 'veicular/auto-gravame', 5.90, 'auto-gravame', 'SUCESSO', [
        'gravames.0.agente' => 'BANCO BRASILEIRO DE CREDITO S A', 'gravames.0.numero' => '01310100',
    ]],
    'endereco_telefone_placa' => [EnderecoTelefonePlacaFonte::class, 'veicular_endereco_telefone_placa', 'veicular/auto-endereco-telefone-placa', 6.00, 'auto-endereco-telefone-placa', 'SUCESSO', [
        'proprietario.nome' => 'MARIA APARECIDA DA SILVA', 'proprietario.documento' => '11144477735',
        'enderecos.0.cidade' => 'PRAIA GRANDE', 'telefones.0.ddd' => '13', 'emails.0.email' => 'contato@exemplo.com.br',
    ]],
    'roubo_furto' => [RouboFurtoFonte::class, 'veicular_roubo_furto', 'veicular/auto-roubo-furto', 6.80, 'auto-roubo-furto', 'INDETERMINADO', []],
    'leilao_score' => [LeilaoScoreFonte::class, 'veicular_leilao_score', 'veicular/auto-leilao-score', 11.20, 'auto-leilao-score', 'INDETERMINADO', []],
]);

it('normaliza_cada_veicular', function (string $classe, string $chave, string $slug, float $custo, string $fixture, string $status, array $campos) {
    $fonte = new $classe;
    $out = $fonte->normalizar(fixtureDasVeiculares($fixture));
    $b = $out[$chave];

    expect($out['consultas_realizadas'])->toBe([$chave])
        ->and($fonte->chave())->toBe($chave)
        ->and($fonte->slug())->toBe($slug)
        ->and($fonte->custoCreditos())->toBe($custo)
        ->and($fonte->fornece())->toBe([$chave])
        ->and($b['status_consulta'])->toBe($status);
    foreach ($campos as $caminho => $esperado) {
        expect(data_get($b, $caminho))->toBe($esperado, $caminho);
    }
    expect(json_encode($b))->not->toContain('"html"');
})->with('veiculares');

it('placa_invalida_recusa', function (string $classe) {
    $fonte = new $classe;

    expect($fonte->aplicavelPara(['placa' => '123']))->toBeFalse()
        ->and($fonte->aplicavelPara(['placa' => 'RNA2I23']))->toBeTrue()
        ->and($fonte->params(['placa' => 'rna-2i23']))->toMatchArray(['documento' => 'RNA2I23', 'include_pdf' => false]);
})->with('veiculares');

it('secao_ausente_vira_null_nao_false', function () {
    $raw = fixtureDasVeiculares('auto-renajud');
    $raw['data']['Infos'] = array_values(array_filter($raw['data']['Infos'], fn ($i) => ! isset($i['Data']['NationalBase'])));
    $b = (new RenajudVeicularFonte)->normalizar($raw)['veicular_renajud'];

    expect($b['existe_renajud'])->toBeTrue()->and($b['restricoes'])->toHaveCount(1);
});

it('fontes_sem_amostra_expoem_secoes_escalares_sem_pessoa', function () {
    $raw = ['data' => ['Infos' => [
        ['Result' => 'Encontrado', 'Status' => 'Sucesso', 'html' => 'x', 'Data' => ['Recall' => [['Description' => 'Airbag', 'OwnerName' => 'Fulano', 'Cpf' => '1', 'html' => '<b>', 'Aninhado' => ['a' => 1]]]]],
        ['Result' => 'Encontrado', 'Data' => ['CurrentOwner' => [['OwnerName' => 'Fulano']]]],
        ['Result' => 'Nao encontrado', 'Data' => ['Outra' => [['x' => 'y']]]],
    ]]];
    $b = (new RecallFonte)->normalizar($raw)['veicular_recall'];

    expect($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['secoes'])->toBe(['Recall' => [['Description' => 'Airbag']]]);
});

it('veicular_nao_esta_liberada_ao_publico_e_exige_placa', function (string $chave) {
    expect(config('advocacia.fontes_publicas_liberadas'))->not->toContain($chave)
        ->and(config("advocacia.fontes_sensiveis.$chave"))->toBeTrue()
        ->and(config("advocacia.requisitos_alvo.$chave"))->toBe(['placa']);
})->with(['veicular_recall', 'veicular_fipe', 'veicular_proprietario_atual', 'veicular_agregados', 'veicular_sinistro', 'veicular_renajud', 'veicular_renainf', 'veicular_gravame', 'veicular_endereco_telefone_placa', 'veicular_roubo_furto', 'veicular_leilao_score']);

it('roubo_furto_deriva_existencia_das_linhas', function () {
    $raw = ['data' => ['Infos' => [
        ['Result' => 'Encontrado', 'Data' => ['NationalBase' => ['Restriction' => ['ExistsTheftRobbery' => false]]]],
        ['Result' => 'Encontrado', 'Data' => ['RouboFurto' => [['Date' => '2024-01-01', 'Occurrence' => 'Roubo', 'VictimName' => 'X']]]],
    ]]];
    $b = (new RouboFurtoFonte)->normalizar($raw)['veicular_roubo_furto'];

    expect($b['existe_roubo_furto'])->toBeTrue()
        ->and($b['secoes']['RouboFurto'])->toBe([['Date' => '2024-01-01', 'Occurrence' => 'Roubo']]);
});
