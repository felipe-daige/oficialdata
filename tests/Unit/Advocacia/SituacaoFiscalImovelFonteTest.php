<?php

use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalImovelFonte;
use App\Support\Consultas\CidadesImovel;

/**
 * Situação fiscal do imóvel (07/12/2026): IPTU em aberto e dívida ativa pela inscrição, sem fé
 * pública. Produto separado da certidão de IPTU, com a mesma entrada (cidade da lista + inscrição) e
 * cobertura própria.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['situacao_fiscal_imovel', 'cnd_imovel_municipal']);
    config()->set('consultas.situacao_fiscal_imovel.municipios', [
        'sp:itapecerica-da-serra' => ['nome' => 'Itapecerica da Serra', 'uf' => 'SP', 'sistema' => 'prescon',
            'base_url' => 'https://itapecericadaserra.presconinformatica.com.br/ords/pmis/', 'app' => '1679'],
    ]);
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'mg:belo-horizonte' => ['nome' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online', 'base_url' => 'https://cnd.pbh.test/CNDOnline'],
    ]);
});

function alvoSituacao(array $extra = []): array
{
    return array_merge(['tipo_pessoa' => 'PJ', 'documento' => '12345678000190',
        'imovel_prefeitura' => 'sp:itapecerica-da-serra', 'inscricao_imobiliaria' => '22212.22.73.0001.00.000'], $extra);
}

test('params levam a inscrição e o sistema da prefeitura do mapa próprio', function () {
    expect((new SituacaoFiscalImovelFonte)->params(alvoSituacao()))->toMatchArray([
        'inscricao' => '22212.22.73.0001.00.000',
        'sistema' => 'prescon',
        'app' => '1679',
        'municipio' => 'Itapecerica da Serra',
        'uf' => 'SP',
    ])->and((new SituacaoFiscalImovelFonte)->provider())->toBe('prefeitura_situacao')
        ->and((new SituacaoFiscalImovelFonte)->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('cidade só da certidão é recusada antes de cobrar, e vice-versa', function () {
    $situacao = new SituacaoFiscalImovelFonte;
    $certidao = new CndImovelMunicipalFonte;

    expect($situacao->foraDeCobertura(alvoSituacao(['imovel_prefeitura' => 'mg:belo-horizonte'])))->toContain('Itapecerica da Serra/SP')
        ->and($situacao->foraDeCobertura(alvoSituacao()))->toBeNull()
        ->and($situacao->foraDeCobertura(alvoSituacao(['imovel_prefeitura' => ''])))->toBeNull()
        ->and($certidao->foraDeCobertura(alvoSituacao()))->toContain('certidão')
        ->and($certidao->foraDeCobertura(alvoSituacao(['imovel_prefeitura' => 'mg:belo-horizonte'])))->toBeNull();
});

test('a lista de cidades da tela é a união das duas coberturas', function () {
    expect(array_column(CidadesImovel::opcoes(), 'valor'))->toBe(['mg:belo-horizonte', 'sp:itapecerica-da-serra']);
});

test('sem inscrição não é aplicável', function () {
    expect((new SituacaoFiscalImovelFonte)->aplicavelPara(alvoSituacao(['inscricao_imobiliaria' => ''])))->toBeFalse()
        ->and((new SituacaoFiscalImovelFonte)->aplicavelPara(alvoSituacao()))->toBeTrue();
});

test('inscrição fora do formato da prefeitura é recusada antes de cobrar', function (string $inscricao) {
    $fonte = new SituacaoFiscalImovelFonte;
    $alvo = alvoSituacao(['inscricao_imobiliaria' => $inscricao]);

    expect($fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteRecusaDefinitiva::class)
        ->and($fonte->recusaDefinitiva($alvo))->toContain('18 dígitos')->toContain('Itapecerica da Serra')
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('18 dígitos');
})->with(['abc', '2221222730001', '22212.22.73.0001.00.0001']);

test('a recusa de formato não fala por inscrição vazia, cidade fora do mapa nem inscrição boa', function () {
    $fonte = new SituacaoFiscalImovelFonte;

    expect($fonte->recusaDefinitiva(alvoSituacao()))->toBeNull()
        ->and($fonte->recusaDefinitiva(alvoSituacao(['inscricao_imobiliaria' => '222122273000100000'])))->toBeNull()
        ->and($fonte->recusaDefinitiva(alvoSituacao(['inscricao_imobiliaria' => ''])))->toBeNull()
        ->and($fonte->recusaDefinitiva(alvoSituacao(['imovel_prefeitura' => 'mg:belo-horizonte', 'inscricao_imobiliaria' => 'abc'])))->toBeNull();
});

test('com débito vira dado com as duas listas e o aviso de que não é certidão', function () {
    $bloco = (new SituacaoFiscalImovelFonte)->normalizar([
        'municipio' => 'Itapecerica da Serra', 'uf' => 'SP', 'inscricao' => '22212.22.73.0001.00.000',
        'iptu_em_aberto' => [['exercicio' => '2026', 'tributo' => '406 - IPTU', 'total' => 13627.38]],
        'total_iptu' => 13627.38, 'divida_ativa' => [], 'total_divida' => 0.0, 'tem_debito' => true,
    ], 'sucesso')['situacao_fiscal_imovel'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['inscricao_imobiliaria'])->toBe('22212.22.73.0001.00.000')
        ->and($bloco['dados']['situacao_fiscal'])->toBe('Com débitos em aberto')
        ->and($bloco['dados']['total_iptu_em_aberto'])->toBe('R$ 13.627,38')
        ->and($bloco['dados']['total_divida_ativa'])->toBe('R$ 0,00')
        ->and($bloco['dados']['iptu_em_aberto'][0])->toBe(['exercicio' => '2026', 'tributo' => '406 - IPTU', 'total' => 'R$ 13.627,38'])
        ->and($bloco['mensagem'])->toContain('não é certidão');
});

test('sem débito diz sem débitos, e inscrição desconhecida não é "sem débitos"', function () {
    $fonte = new SituacaoFiscalImovelFonte;
    $limpo = $fonte->normalizar(['inscricao' => '1', 'iptu_em_aberto' => [], 'divida_ativa' => [],
        'total_iptu' => 0.0, 'total_divida' => 0.0, 'tem_debito' => false], 'sucesso')['situacao_fiscal_imovel'];
    $desconhecida = $fonte->normalizar(['mensagem' => 'não reconheceu'], 'nao_encontrado')['situacao_fiscal_imovel'];

    expect($limpo['dados']['situacao_fiscal'])->toBe('Sem débitos em aberto')
        ->and($desconhecida['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($desconhecida)->not->toHaveKey('dados');
});

test('nasce fechada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new SituacaoFiscalImovelFonte)->pronta())->toBeFalse();
});
