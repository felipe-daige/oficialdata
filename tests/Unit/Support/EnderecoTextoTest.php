<?php

use App\Support\Mapas\EnderecoTexto;

/**
 * Endereço em uma linha → partes (docs/produtos/investigacao/README.md §18.9).
 *
 * O que estes testes protegem:
 * 1. **a ficha investigativa passa a ter prévia** — sem as partes, `PreviaLocalizacao::preparar()`
 *    nunca é chamada e o card nasce sem token, ou seja, nunca pede imagem nenhuma;
 * 2. **o mesmo lugar é UM nó** — a RFB e a base agregada escrevem o mesmo endereço de dois jeitos,
 *    e o id do nó é hash do texto;
 * 3. **linha estranha não quebra nada** — devolve `null` e o card volta a ser o que sempre foi.
 *
 * As linhas de entrada são reais: saíram de `consulta_resultados` em 2026-08-26.
 */
it('desmonta a linha da fonte investigativa', function () {
    $partes = EnderecoTexto::partes('R HAYEL BON FAKER, 2277 -  - JD S PEDRO, DOURADOS-MS 79810050');

    expect($partes)->toMatchArray([
        'logradouro' => 'Rua Hayel Bon Faker',
        'numero' => '2277',
        'complemento' => '',
        'bairro' => 'Jardim S Pedro',
        'municipio' => 'Dourados',
        'uf' => 'MS',
        'cep' => '79810050',
    ]);
});

it('lê o complemento mesmo quando ele tem hífen no meio', function () {
    // O separador do bairro é o ÚLTIMO hífen. Lendo o primeiro, "KM 9" viraria bairro e "RURAL"
    // sumiria — e o endereço rural é justamente o que a fonte investigativa mais traz.
    expect(EnderecoTexto::partes('LINHA BARREIRAO,  - KM 9 - RURAL, DOURADOS-MS 79800000'))
        ->toMatchArray([
            'logradouro' => 'Linha Barreirao',
            'numero' => '',
            'complemento' => 'KM 9',
            'bairro' => 'Rural',
        ]);
});

it('não inventa número quando a origem não tem', function () {
    // `numero` decide a ORDEM do geocodificador: com número o Google vem primeiro, sem número o
    // CEP. Preencher "S/N" ali gastaria uma chamada paga para devolver o centro da região.
    expect(EnderecoTexto::partes('SIT SHIROTA BARREIRAO,  - KM 9 1 CORREIO INDAPOLIS - , INDAPOLIS-MS 79868000')['numero'])
        ->toBe('');
});

it('devolve null para linha fora do formato, em vez de chutar', function () {
    expect(EnderecoTexto::partes('endereço não informado'))->toBeNull()
        ->and(EnderecoTexto::partes(''))->toBeNull();
});

it('lê de volta a linha que ele mesmo formata', function () {
    $original = 'R PROJETADA DOIS, 105 - BL B AP 22 - CH TREVO, DOURADOS-MS 79815302';
    $linha = EnderecoTexto::formatar(EnderecoTexto::partes($original));

    expect($linha)->toBe('Rua Projetada Dois, 105, BL B AP 22, Chácara Trevo · Dourados/MS · 79815302')
        ->and(EnderecoTexto::canonico($linha))->toBe(EnderecoTexto::canonico($original));
});

it('dá a MESMA chave ao endereço da Receita e ao da base agregada', function () {
    // 🔴 É o que faz os dois virarem um nó só no quadro. Sem isto, o card do "Endereço cadastral"
    // aparecia com fachada e o card do "Endereço associado" aparecia como texto, lado a lado,
    // apontando para a mesma casa.
    $daReceita = [
        'tipo_logradouro' => 'RUA',
        'logradouro' => 'PONTA PORA',
        'numero' => '615',
        'bairro' => 'JARDIM AMERICA',
        'municipio' => 'DOURADOS',
        'uf' => 'MS',
        'cep' => '79824130',
    ];

    expect(EnderecoTexto::canonico($daReceita))
        ->toBe(EnderecoTexto::canonico('R PONTA PORA, 615 -  - JD AMERICA, DOURADOS-MS 79824130'));
});

it('não funde duas casas da mesma rua', function () {
    expect(EnderecoTexto::canonico('R TOSHINOBU KATAYAMA, 1080 - 1 - VL PLANALTO, DOURADOS-MS 79826110'))
        ->not->toBe(EnderecoTexto::canonico('R TOSHINOBU KATAYAMA, 428 -  - VL PLANALTO, DOURADOS-MS 79826110'));
});

it('exige município quando não há CEP para estreitar', function () {
    // "Rua das Flores, 100" existe em toda cidade do Brasil. Sem CEP, fundir pelo logradouro seria
    // pior do que duplicar: juntaria dois lugares diferentes num nó só.
    $sp = ['logradouro' => 'RUA DAS FLORES', 'numero' => '100', 'municipio' => 'SAO PAULO', 'uf' => 'SP', 'cep' => ''];
    $rj = ['logradouro' => 'RUA DAS FLORES', 'numero' => '100', 'municipio' => 'NITEROI', 'uf' => 'RJ', 'cep' => ''];

    expect(EnderecoTexto::canonico($sp))->not->toBe(EnderecoTexto::canonico($rj));
});

it('separa para leitura o endereço com traços e CEP por extenso', function (string $linha, array $esperado) {
    $partes = EnderecoTexto::partesDeLeitura($linha);

    expect(array_values($partes))->toBe($esperado)
        // A identidade do endereço não muda, então a marcação já feita continua nele.
        ->and(EnderecoTexto::partes($linha))->toBeNull()
        ->and(EnderecoTexto::canonico($linha))->toBeNull();
})->with([
    'sem número' => ['RUA DAS ACACIAS, S/N - VILA NOVA - DOURADOS/MS - CEP 79800-045', ['Rua das Acacias', 'S/N', '', 'Vila Nova', 'Dourados', 'MS', '79800045']],
    'só a rua' => ['RUA DO CERRADO - JD MODELO - DOURADOS/MS - CEP 79800-050', ['Rua do Cerrado', '', '', 'Jardim Modelo', 'Dourados', 'MS', '79800050']],
    'com complemento' => ['AV DO IPE, 1180 - 2 ANDAR - CENTRO - DOURADOS/MS - CEP 79800045', ['Avenida do Ipe', '1180', '2 ANDAR', 'Centro', 'Dourados', 'MS', '79800045']],
]);

it('na leitura, o que já era separado continua igual e a linha estranha segue como texto', function () {
    $linha = 'R HAYEL BON FAKER, 2277 -  - JD S PEDRO, DOURADOS-MS 79810050';

    expect(EnderecoTexto::partesDeLeitura($linha))->toBe(EnderecoTexto::partes($linha))
        ->and(EnderecoTexto::partesDeLeitura('PERTO DA PRACA'))->toBeNull();
});
