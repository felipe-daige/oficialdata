<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CibImovelFonte;
use App\Services\Consultas\ProviderResolver;

/**
 * Fonte `cib_imovel`: CIB urbano pela tela da Receita. Cadastro do Rio (edital de leilão da JFRJ,
 * recon de 22/12/2026), com o terreno em 0 como a prefeitura manda para apartamento.
 */
$rio = [
    'cib' => 'VQ9GCFQ1', 'ibge' => '3304557', 'inscricaoImobiliaria' => '1234567-8', 'situacaoCadastral' => 'Ativa',
    'areaTerreno' => 0.0, 'areaConstruida' => 100.0, 'areaPrivativa' => 0, 'areaComum' => null, 'fracaoIdeal' => 0.0123,
    'tipoImovel' => 'Predial', 'tipologiaArquitetonica' => 'Apartamento', 'anoConstrucao' => 1975,
    'tipoLogradouro' => 'RUA', 'nomeLogradouro' => 'CONDE DE BONFIM', 'numeroImovel' => '1349',
    'complementoEndereco' => 'APT 603 BLC 2', 'bairro' => 'TIJUCA', 'municipio' => 'RIO DE JANEIRO', 'uf' => 'RJ', 'cep' => '20520054',
];

it('normaliza o cadastro do Rio com CIB formatado, endereço legível e terreno não informado', function () use ($rio) {
    $bloco = (new CibImovelFonte)->normalizar(['header' => ['requested_at' => '2026-12-22T10:00:00-03:00'], 'data' => [$rio]])['cib_imovel'];

    expect($bloco['cib'])->toBe('VQ9GCFQ-1')
        ->and($bloco['endereco'])->toBe('Rua Conde de Bonfim, 1349, APT 603 BLC 2, Tijuca')
        ->and($bloco['logradouro'])->toBe('Rua Conde de Bonfim')
        ->and($bloco['numero'])->toBe('1349')
        ->and($bloco['area_construida'])->toBe(100.0)
        ->and($bloco['area_terreno'] ?? null)->toBeNull()
        ->and($bloco['area_privativa'] ?? null)->toBeNull()
        ->and($bloco['situacao'])->toBe('Ativa')
        ->and($bloco['municipio'])->toBe('Rio de Janeiro')
        ->and($bloco['origem_dados'])->toBe('Prefeitura de Rio de Janeiro, via Sinter/Receita Federal')
        ->and($bloco['aviso_dono'])->toBe('O CIB não mostra o dono. Para saber quem é o dono, peça a matrícula.')
        ->and($bloco['status_consulta'])->toBe('SUCESSO');
});

it('imóvel rural: cadastro da Receita e do Incra, com o código do CCIR, a área em hectares e o comprovante', function () {
    // Forma do atendente (25/12/2026), lida de um NIRF de edital de leilão da JFMS (nome da fazenda trocado).
    $rural = ['tipoCadastro' => 'rural', 'cib' => '65176820', 'codigoIncra' => '9500502138613', 'denominacao' => 'FAZENDA EXEMPLO',
        'localizacao' => 'MT 338 KM 162', 'areaTotalHa' => 2099.525, 'situacaoCadastral' => 'Ativa', 'municipio' => 'Tapurah', 'uf' => 'MT',
        'ibge' => 5108006, 'parcelas' => 1, 'temGeo' => true, 'certificacao' => ['status' => 'certificado', 'dataAprovacao' => '2006-03-28', 'areaHa' => 2103.0935]];
    $fonte = new CibImovelFonte;
    $bloco = $fonte->normalizar(['data' => [$rural]])['cib_imovel'];

    expect($bloco['tipo_cadastro'])->toBe('rural')
        ->and($bloco['cib'])->toBe('6517682-0')
        ->and($bloco['codigo_incra'])->toBe('9500502138613')
        ->and($bloco['area_total_ha'])->toBe(2099.525)
        ->and($bloco['denominacao'])->toBe('Fazenda Exemplo')
        ->and($bloco['municipio'])->toBe('Tapurah')
        ->and($bloco['georreferenciado'])->toBeTrue()
        ->and($bloco['status_consulta'])->toBe('SUCESSO');

    $itens = collect($fonte->fichasComprovante($bloco))->flatMap(fn ($f) => $f['itens'])->pluck('valor', 'rotulo');
    expect($itens['Área total'])->toBe('2.099,5250 ha')
        ->and($itens['Código do imóvel no Incra (CCIR)'])->toBe('9500502138613')
        ->and($itens['Georreferenciamento'])->toBe('certificado em 28/03/2006')
        ->and($itens['Dono'])->toBe(CibImovelFonte::AVISO_DONO);

    $api = App\Services\Api\AndamentoApi::cib($bloco);
    expect($api['tipo_cadastro'])->toBe('rural')->and($api['codigo_incra'])->toBe('9500502138613')->and($api['area_total_ha'])->toBe(2099.525);
});

it('com CIB e cidade juntos manda só o CIB, sem pontuação e em maiúscula', function () {
    expect((new CibImovelFonte)->params(['cib' => 'vq9gcfq-1', 'imovel_municipio' => 'Dourados', 'imovel_uf' => 'ms', 'inscricao_imobiliaria' => '1000']))
        ->toBe(['cib' => 'VQ9GCFQ1']);
});

it('sem CIB manda cidade, UF e inscrição como vieram', function () {
    expect((new CibImovelFonte)->params(['imovel_municipio' => '  Dourados ', 'imovel_uf' => 'ms', 'inscricao_imobiliaria' => ' 01.02.003 ']))
        ->toBe(['municipio' => 'Dourados', 'uf' => 'MS', 'inscricao' => '01.02.003']);
});

it('só se aplica com CIB válido ou com os três campos do IPTU', function () {
    $fonte = new CibImovelFonte;

    expect($fonte->aplicavelPara(['cib' => 'VQ9GCFQ1']))->toBeTrue()
        ->and($fonte->aplicavelPara(['imovel_municipio' => 'Dourados', 'imovel_uf' => 'MS', 'inscricao_imobiliaria' => '1000']))->toBeTrue()
        ->and($fonte->aplicavelPara(['cib' => '123']))->toBeFalse()
        ->and($fonte->aplicavelPara(['imovel_municipio' => 'Dourados', 'inscricao_imobiliaria' => '1000']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse();
});

it('o comprovante em ficha traz o CIB, as áreas e o aviso do dono', function () use ($rio) {
    $fonte = new CibImovelFonte;
    $fichas = $fonte->fichasComprovante($fonte->normalizar(['data' => [$rio]])['cib_imovel']);
    $itens = collect($fichas)->flatMap(fn ($f) => $f['itens'])->pluck('valor', 'rotulo');

    expect($itens['CIB'])->toBe('VQ9GCFQ-1')
        ->and($itens['Área construída'])->toBe('100,00 m²')
        ->and($itens['Área do terreno'])->toBe('')
        ->and($itens['Dono'])->toBe('O CIB não mostra o dono. Para saber quem é o dono, peça a matrícula.');
});

it('o não encontrado guarda a mensagem da origem e o aviso do dono', function () {
    $fonte = new CibImovelFonte;
    $bloco = $fonte->normalizar(['errors' => ['A prefeitura ainda não enviou este imóvel ao CIB.']], 'nao_encontrado')['cib_imovel'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco['mensagem'])->toBe('A prefeitura ainda não enviou este imóvel ao CIB.')
        ->and($bloco['aviso_dono'])->toBe(CibImovelFonte::AVISO_DONO)
        ->and($fonte->fichasComprovante($bloco)[0]['meta'])->toBe('A prefeitura ainda não enviou este imóvel ao CIB.');
});

it('fica registrada, aberta ao público e ligada ao provider próprio', function () {
    $fonte = app(FonteRegistry::class)->get('cib_imovel');

    expect($fonte)->toBeInstanceOf(CibImovelFonte::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and(app(ProviderResolver::class)->resolver('receita_cib')->nome())->toBe('receita_cib');

    config(['advocacia.fontes_publicas_liberadas' => []]);
    expect($fonte->pronta())->toBeFalse();
});

it('abre a API do CIB, com os campos do imóvel e o aviso do dono', function () {
    $spec = app(\App\Services\Api\CatalogoApisProprias::class)->porSlug('cib-imovel');

    expect($spec)->not->toBeNull()
        ->and($spec->integravel())->toBeTrue()
        ->and($spec->chaveFonte())->toBe('cib_imovel')
        ->and(collect($spec->parametros())->pluck('nome')->all())->toBe(['cpf_cnpj', 'cib', 'imovel_municipio', 'imovel_uf', 'inscricao_imobiliaria'])
        ->and($spec->exemploResposta()['aviso_dono'])->toBe(\App\Services\Consultas\Fontes\Advocacia\CibImovelFonte::AVISO_DONO)
        ->and(app(\App\Services\Api\CatalogoApisProprias::class)->abertasNaVitrine())->toHaveKey('cib_imovel');
});

it('mostra na tela o imóvel que a consulta pagou, uma vez cada dado e sem o dono', function (array $dados, array $espera) {
    $bloco = (new CibImovelFonte)->normalizar(['data' => [$dados]])['cib_imovel'];
    $consulta = new App\Models\ConsultaResultado(['resultado_dados' => ['cib_imovel' => $bloco]]);
    $card = collect((new App\Services\Consultas\ResultadoDetalhePresenter)->blocos($consulta, ['cib_imovel']))->firstWhere('chave', 'cib_imovel');
    $itens = array_column($card['itens'], 'valor', 'label');

    expect($itens)->toMatchArray($espera)
        ->and($itens['Dono'])->toBe(CibImovelFonte::AVISO_DONO)
        ->and(array_unique(array_column($card['itens'], 'label')))->toHaveCount(count($card['itens']));
})->with([
    'urbano' => [['cib' => 'ABC12345', 'municipio' => 'CAMPINAS', 'uf' => 'SP', 'situacaoCadastral' => 'Ativo', 'inscricaoImobiliaria' => '123.45', 'areaTerreno' => 250],
        ['CIB' => 'ABC1234-5', 'Situação' => 'Ativo', 'Inscrição do IPTU' => '123.45', 'Município' => 'Campinas/SP', 'Área do terreno' => '250,00 m²']],
    'rural' => [['tipoCadastro' => 'rural', 'cib' => 'ABC12345', 'denominacao' => 'FAZENDA MODELO', 'municipio' => 'SONORA', 'uf' => 'MS', 'areaTotalHa' => 12.5],
        ['CIB' => 'ABC1234-5', 'Denominação' => 'Fazenda Modelo', 'Município da sede' => 'Sonora/MS', 'Área total' => '12,5000 ha']],
]);
