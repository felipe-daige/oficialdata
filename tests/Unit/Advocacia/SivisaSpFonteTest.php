<?php

use App\Services\Consultas\Fontes\Advocacia\SivisaSpFonte;

/**
 * SIVISA-SP — licença sanitária estadual. Contrato do painel colado em 2026-07-30, sem chamada
 * externa.
 *
 * Dois riscos pagos que os testes seguram: `municipio` é param OBRIGATÓRIO (chamar sem ele queima
 * `611`/`612`, que são billable) e a licença é ESTADUAL paulista (alvo de outro estado não tem o que
 * consultar).
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['sivisa_sp']);
    config()->set('advocacia.sivisa.formato_municipio', 'simples');
});

/** `data[0]` do exemplo do painel. */
function licencaSivisa(array $extra = []): array
{
    return ['data' => [array_merge([
        'razao_social' => 'ACME COMERCIO DE ALIMENTOS LTDA',
        'nome_fantasia' => 'MERCADO ACME',
        'cnpj' => '12.345.678/9012-34',
        'normalizado_cnpj' => '12345678901234',
        'licenca_sanitaria' => 'COMÉRCIO VAREJISTA DE MERCADORIAS EM GERAL',
        'atividade_economica' => 'MINIMERCADO',
        'situacao' => 'DEFERIDO',
        'data_vencimento' => '31/12/2030',
        'endereco' => 'Avenida Paulista, 807. São Paulo. SP. Brasil.',
        'observacoes' => 'Sem restrições',
    ], $extra)]];
}

test('chave, slug e tipos de pessoa vêm do endpoint', function () {
    $fonte = new SivisaSpFonte;

    expect($fonte->chave())->toBe('sivisa_sp')
        ->and($fonte->slug())->toBe('sivisa/sp')
        // A origem publica `cnpj` E `cpf`: autônomo de saúde licencia no próprio CPF.
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('params levam o documento e o município obrigatório', function () {
    $fonte = new SivisaSpFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34', 'municipio' => 'SAO PAULO', 'uf' => 'SP']))
        ->toBe(['cnpj' => '12345678901234', 'municipio' => 'SAO PAULO']);

    expect($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '084.036.521-78', 'municipio' => 'SAO PAULO']))
        ->toBe(['cpf' => '08403652178', 'municipio' => 'SAO PAULO']);
});

/**
 * A grafia do município é a incógnita PAGA da fonte: o painel ecoa "SAO PAULO / SP", mas o mesmo eco
 * apareceu no AVCB e lá o município puro passou. Por isso é env, não código — o primeiro smoke
 * decide sem deploy.
 */
test('formato do município é trocável por env, com o espaço nos dois lados da barra', function () {
    config()->set('advocacia.sivisa.formato_municipio', 'com_uf');

    expect((new SivisaSpFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12345678901234', 'municipio' => 'SAO PAULO', 'uf' => 'sp']))
        ->toBe(['cnpj' => '12345678901234', 'municipio' => 'SAO PAULO / SP']);

    // Sem UF no alvo não inventa a barra solta.
    expect((new SivisaSpFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12345678901234', 'municipio' => 'CAMPINAS']))
        ->toBe(['cnpj' => '12345678901234', 'municipio' => 'CAMPINAS']);
});

test('sem município ou fora de SP não chama, e o motivo explica qual é o caso', function () {
    $fonte = new SivisaSpFonte;

    expect($fonte->aplicavelPara(['municipio' => '', 'uf' => 'SP']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['municipio' => '', 'uf' => 'SP']))->toContain('município')
        ->and($fonte->aplicavelPara(['municipio' => 'CAMPO GRANDE', 'uf' => 'MS']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['municipio' => 'CAMPO GRANDE', 'uf' => 'MS']))->toContain('MS')
        ->and($fonte->aplicavelPara(['municipio' => 'SAO PAULO', 'uf' => 'SP']))->toBeTrue()
        // UF ausente não bloqueia: o município já veio, e o cadastro pode não ter trazido a UF.
        ->and($fonte->aplicavelPara(['municipio' => 'SAO PAULO']))->toBeTrue();
});

test('200 traz situação, licença e validade da licença', function () {
    $bloco = (new SivisaSpFonte)->normalizar(licencaSivisa(), 'sucesso')['sivisa_sp'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['razao_social'])->toBe('ACME COMERCIO DE ALIMENTOS LTDA')
        // `normalizado_cnpj` vence o formatado.
        ->and($bloco['identificadores']['cnpj'])->toBe('12345678901234')
        ->and($bloco['dados']['situacao_licenca'])->toBe('DEFERIDO')
        ->and($bloco['dados']['vencimento'])->toBe('31/12/2030')
        ->and($bloco['dados']['atividade_economica'])->toBe('MINIMERCADO')
        ->and($bloco['licenca_vencida'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('Válida até 31/12/2030');
});

/**
 * A data vem em `d/m/Y` e o parse padrão do Carbon leria `m/d/Y` — o bug que já produziu "risco
 * crítico" falso em produção. `DataBr::parse` é o parse canônico.
 */
test('vencimento no passado marca vencida; data ausente ou ilegível não afirma nada', function () {
    $vencida = (new SivisaSpFonte)->normalizar(licencaSivisa(['data_vencimento' => '31/01/2020']), 'sucesso')['sivisa_sp'];
    $semData = (new SivisaSpFonte)->normalizar(licencaSivisa(['data_vencimento' => '']), 'sucesso')['sivisa_sp'];
    $ilegivel = (new SivisaSpFonte)->normalizar(licencaSivisa(['data_vencimento' => 'a combinar']), 'sucesso')['sivisa_sp'];

    expect($vencida['licenca_vencida'])->toBeTrue()
        ->and($vencida['mensagem'])->toContain('Vencida em 31/01/2020')
        // "Não sei se venceu" NUNCA pode virar "está vigente".
        ->and($semData)->not->toHaveKey('licenca_vencida')
        ->and($ilegivel)->not->toHaveKey('licenca_vencida');
});

test('612 é licença não encontrada, nunca regularidade', function () {
    $bloco = (new SivisaSpFonte)->normalizar([
        'code' => 612,
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'data' => [],
    ], 'nao_encontrado')['sivisa_sp'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco)->not->toHaveKey('status')
        ->and($bloco)->not->toHaveKey('licenca_vencida');
});

test('gate público segura a fonte até o smoke', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new SivisaSpFonte)->pronta())->toBeFalse();
});

/**
 * O SMOKE de 2026-07-30 (FRUTBALL LTDA, Santa Adélia) desmentiu o exemplo do painel: `licenca_sanitaria`
 * veio com o NÚMERO da licença (`354560501-472-000113-1-2`), não com a descrição da atividade — que
 * veio em `atividade_economica`. Como os dois formatos existem, o destino sai do VALOR.
 */
test('número de licença vira Licença nº; texto continua como licença sanitária', function () {
    $numero = (new SivisaSpFonte)->normalizar(licencaSivisa([
        'licenca_sanitaria' => '354560501-472-000113-1-2',
        'situacao' => 'DOCUMENTOS PROTOCOLADOS',
        'data_vencimento' => '',
    ]), 'sucesso')['sivisa_sp'];

    expect($numero['identificadores']['numero_licenca'])->toBe('354560501-472-000113-1-2')
        ->and($numero['dados'])->not->toHaveKey('licenca_sanitaria')
        // Situação real do smoke: nem tudo é DEFERIDO, e protocolado não tem vencimento.
        ->and($numero['dados']['situacao_licenca'])->toBe('DOCUMENTOS PROTOCOLADOS')
        ->and($numero)->not->toHaveKey('licenca_vencida');

    $texto = (new SivisaSpFonte)->normalizar(licencaSivisa([
        'licenca_sanitaria' => 'COMÉRCIO VAREJISTA DE MERCADORIAS EM GERAL',
    ]), 'sucesso')['sivisa_sp'];

    expect($texto['dados']['licenca_sanitaria'])->toBe('COMÉRCIO VAREJISTA DE MERCADORIAS EM GERAL')
        ->and($texto['identificadores'])->not->toHaveKey('numero_licenca');
});
