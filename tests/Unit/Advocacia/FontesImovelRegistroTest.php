<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CarDemonstrativoFonte;
use App\Services\Consultas\Fontes\Advocacia\OnrMapaRegistroImoveisFonte;
use App\Services\Consultas\Fontes\Advocacia\SpuCertidaoImoveisFonte;
use App\Services\Consultas\Fontes\Advocacia\SpuDadosImoveisFonte;

/**
 * Fontes de imóvel entregues em 2026-07-30 a partir dos contratos da doc PÚBLICA da InfoSimples
 * (`infosimples.com/consultas/<slug>/`), sem chamada de descoberta.
 *
 * Vale a regra que já custou `606` FATURADO duas vezes na `sncr/ccir`: a doc pública serve para a
 * GRAFIA do param e o shape da resposta, NUNCA para decidir obrigatoriedade — o guard é local.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', [
        'car_demonstrativo', 'onr_mapa_registro', 'spu_dados_imoveis', 'spu_certidao_imoveis',
    ]);
    config()->set('advocacia.car.demonstrativo_pdf', false);
    config()->set('advocacia.onr.camada', '');
    config()->set('advocacia.spu.tipo_certidao', '');
});

test('as quatro fontes estão registradas com chave e slug do contrato', function () {
    $registry = app(FonteRegistry::class);

    foreach ([
        'car_demonstrativo' => 'car/demonstrativo',
        'onr_mapa_registro' => 'onr/mapa-registro-imoveis',
        'spu_dados_imoveis' => 'sefaz/spu/dados-imoveis',
        'spu_certidao_imoveis' => 'sefaz/spu/certidao-imoveis',
    ] as $chave => $slug) {
        $fonte = $registry->get($chave);
        expect($fonte)->not->toBeNull("fonte {$chave} ausente do registry")
            ->and($fonte->slug())->toBe($slug);
    }
});

/**
 * A variante PDF é o MESMO endpoint com outro slug — toggle, não fonte nova. Duas entradas de
 * catálogo para a mesma pergunta cobrariam duas vezes pelo mesmo trabalho.
 */
test('CAR demonstrativo: entra pelo número do CAR e troca de slug por env', function () {
    $fonte = new CarDemonstrativoFonte;
    $alvo = ['documento' => '11222333000181', 'car' => 'PA-1506807-E7F0AE51202E42E4889D8C1F6A3D68F1'];

    expect($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('CAR')
        // O CAR carrega hífens que fazem parte da grafia — nunca reduzir a dígitos.
        ->and($fonte->params($alvo))->toBe(['car' => 'PA-1506807-E7F0AE51202E42E4889D8C1F6A3D68F1']);

    config()->set('advocacia.car.demonstrativo_pdf', true);
    expect((new CarDemonstrativoFonte)->slug())->toBe('car/demonstrativo-pdf');
});

test('CAR demonstrativo: áreas ambientais e objetos aninhados chegam ao bloco', function () {
    $bloco = (new CarDemonstrativoFonte)->normalizar(['data' => [[
        'car' => 'PA-1506807-E7F0AE51202E42E4889D8C1F6A3D68F1',
        'situacao' => 'Ativo',
        'condicao_cadastro' => 'Aguardando análise',
        'area_preservacao_permanente' => 12.5,
        'area_preservacao_permanente_area_remanescente_vegetacao_nativa' => 10.0,
        'area_preservacao_permanente_area_rural_consolidada' => 2.5,
        'area_uso_restrito' => 0,
        'imovel' => ['area' => 817.48, 'modulos_fiscais' => 11.6, 'endereco_municipio' => 'Mojuí dos Campos', 'endereco_uf' => 'PA'],
        // Shape REAL do smoke de 2026-07-30 — o exemplo público não trazia o interior dos objetos.
        'reserva' => ['situacao' => 'Aprovada', 'area_legal_declarada' => 467.28, 'area_legal_proposta' => 467.28],
        'regularidade_ambiental' => [
            'passivo_excedente_reserva_legal' => -171.84,
            'area_reserva_legal_recompor' => 144.44,
            'area_preservacao_permanente_recompor' => 22.09,
        ],
        'restricoes' => [],
        'solo' => ['area_nativa' => 333.77, 'area_uso' => 428.15, 'area_servidao_administrativa' => 19.31],
    ]]], 'sucesso')['car_demonstrativo'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['dados']['area_preservacao_permanente'])->toBe(12.5)
        // ACHATADOS em campos próprios: o card exibia "situacao: Aprovada; area legal declarada:
        // 467.28" (serialização genérica) justamente na linha mais cara — visto no render headless.
        ->and($bloco['dados']['reserva_legal_situacao'])->toBe('Aprovada')
        ->and($bloco['dados']['reserva_legal_declarada'])->toBe(467.28)
        // Sinal preservado: negativo é EXCEDENTE no vocabulário do SICAR.
        ->and($bloco['dados']['passivo_reserva_legal'])->toBe(-171.84)
        ->and($bloco['dados']['reserva_legal_recompor'])->toBe(144.44)
        ->and($bloco['dados']['solo_area_nativa'])->toBe(333.77)
        ->and($bloco['dados']['modulos_fiscais'])->toBe(11.6)
        ->and($bloco['dados']['municipio'])->toBe('Mojuí dos Campos')
        // Objeto vazio não vira linha vazia no card.
        ->and($bloco['dados'])->not->toHaveKey('restricoes')
        // Fonte de DADO: descreve o cadastro, nunca decreta regularidade ambiental.
        ->and($bloco['mensagem'])->toContain('Situação do cadastro: Ativo')
        ->and($bloco)->not->toHaveKey('status');
});

test('ONR: entra pelo CAR e a camada só vai quando configurada', function () {
    $fonte = new OnrMapaRegistroImoveisFonte;
    $alvo = ['documento' => '11222333000181', 'car' => 'PA-1504752-CE5FDBBAEF32408EBD76F5A90F68B118'];

    // `camada` sem valor conhecido NÃO é enviada: palpite em param é o caminho curto p/ 606 faturado.
    expect($fonte->params($alvo))->toBe(['car' => 'PA-1504752-CE5FDBBAEF32408EBD76F5A90F68B118'])
        ->and($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse();

    config()->set('advocacia.onr.camada', 'imoveis_certificados');
    expect((new OnrMapaRegistroImoveisFonte)->params($alvo))
        ->toBe(['car' => 'PA-1504752-CE5FDBBAEF32408EBD76F5A90F68B118', 'camada' => 'imoveis_certificados']);
});

test('ONR: o CNS do cartório é o achado da consulta', function () {
    $bloco = (new OnrMapaRegistroImoveisFonte)->normalizar(['data' => [[
        'cns_serventia' => '12.345-6',
        'matriculas' => '5.400, 5.401',
        'nome_imovel' => 'FAZENDA CAPIM ROXO',
        'municipio' => 'Caparaó',
        'estado' => 'MG',
        'area_hectares' => 108.4,
        'numero_certificado' => 'CERT-1',
    ]]], 'sucesso')['onr_mapa_registro'];

    expect($bloco['identificadores']['cns_serventia'])->toBe('12.345-6')
        ->and($bloco['dados']['matriculas'])->toBe('5.400, 5.401')
        ->and($bloco['mensagem'])->toContain('CNS 12.345-6');
});

/**
 * O achado que derrubou a premissa da fase: as duas da SPU aceitam CPF/CNPJ. O RIP é campo de
 * RESPOSTA, não de entrada — antes disso a fase estava parada esperando "um RIP real".
 */
test('SPU dados: consulta pelo documento do alvo, RIP é refinamento opcional', function () {
    $fonte = new SpuDadosImoveisFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.222.333/0001-81']))
        ->toBe(['cnpj' => '11222333000181'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '084.036.521-78']))
        ->toBe(['cpf' => '08403652178'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'rip' => '1219.0101387-05']))
        ->toBe(['cnpj' => '11222333000181', 'rip' => '1219.0101387-05'])
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('SPU dados: relação de imóveis da União sobrevive inteira', function () {
    $bloco = (new SpuDadosImoveisFonte)->normalizar(['data' => [[
        'rip_imovel' => '1219.0101387-05',
        'situacao' => 'Ativo',
        'tipo_ocupacao' => 'Ocupação',
        // Como a origem manda de verdade: string SUJA (o "m²" chega quebrado em latin-1) + o
        // `normalizado_*` limpo ao lado. O normalizado tem de vencer.
        'area_terreno_total' => "1.000,00 m\xEF\xBF\xBD",
        'area_terreno_uniao' => "400,00 m\xEF\xBF\xBD",
        'normalizado_area_terreno_total' => 1000.0,
        'normalizado_area_terreno_uniao' => 400.0,
        'situacao_area' => [
            ['nome' => 'Área 1', 'situacao' => 'Aforada'],
            ['nome' => 'Área 2', 'situacao' => 'Em uso'],
        ],
        'nome_responsavel' => 'ACME LTDA',
        'lista_imoveis' => [
            ['rip' => '1219.0101387-05', 'denominacao' => 'Galpão'],
            ['rip' => '1219.0101388-01', 'denominacao' => 'Pátio'],
        ],
    ]]], 'sucesso')['spu_dados_imoveis'];

    expect($bloco['identificadores']['rip'])->toBe('1219.0101387-05')
        ->and($bloco['dados']['total_imoveis'])->toBe(2)
        // Área da União é o número sobre o qual incidem foro e laudêmio — nunca substituir a total.
        ->and($bloco['dados']['area_terreno_uniao'])->toBe(400.0)
        ->and($bloco['dados']['area_terreno_total'])->toBe(1000.0)
        ->and($bloco['imoveis'])->toHaveCount(2)
        ->and($bloco['mensagem'])->toContain('2 imóveis')
        // Mojibake da origem não chega ao card.
        ->and(json_encode($bloco))->not->toContain("\xEF\xBF\xBD")
        // `situacao_area` é LISTA na origem: vira uma linha legível, não campo vazio.
        ->and($bloco['dados']['situacao_area'])->toBe('Área 1: Aforada · Área 2: Em uso');
});

/**
 * `tipo_certidao` é OBRIGATÓRIO na origem — o smoke de 2026-07-30 sem ele levou `606` FATURADO
 * (R$ 0,24). Sem valor configurado a fonte fica INDISPONÍVEL: chamar seria comprar o mesmo erro
 * toda vez. O valor `1` foi provado (Certidão Negativa de Débitos Patrimoniais).
 */
test('SPU certidão: sem tipo_certidao não chama; com valor, vai no param', function () {
    $alvo = ['tipo_pessoa' => 'PJ', 'documento' => '11222333000181'];

    config()->set('advocacia.spu.tipo_certidao', '');
    $semTipo = new SpuCertidaoImoveisFonte;
    expect($semTipo->aplicavelPara($alvo))->toBeFalse()
        ->and($semTipo->motivoIndisponivel($alvo))->toContain('tipo de certidão');

    config()->set('advocacia.spu.tipo_certidao', '1');
    $comTipo = new SpuCertidaoImoveisFonte;
    expect($comTipo->aplicavelPara($alvo))->toBeTrue()
        ->and($comTipo->params($alvo))->toBe(['cnpj' => '11222333000181', 'tipo_certidao' => '1']);
});

/** A relação de imóveis do titular vem junto na certidão — não descartar o que já foi pago. */
test('SPU certidão: relação de imóveis do titular é preservada', function () {
    config()->set('advocacia.spu.tipo_certidao', '1');

    $bloco = (new SpuCertidaoImoveisFonte)->normalizar(['data' => [[
        'detalhes_primeiro_resultado' => [
            'conseguiu_emitir_certidao_negativa' => true,
            'codigo_controle' => '3FC2.383E.5F8E.5278',
            'numero_rip' => '0921000418862',
        ],
        'lista_imoveis' => [
            ['numero_rip' => '0921 0004188-62', 'endereco' => 'PORTO DO ITAQUI'],
            ['numero_rip' => '2785 0000436-50', 'endereco' => 'AV BRASIL'],
        ],
    ]]], 'sucesso')['spu_certidao_imoveis'];

    expect($bloco['total_imoveis'])->toBe(2)
        ->and($bloco['imoveis_do_titular'][0]['numero_rip'])->toBe('0921 0004188-62');
});

test('SPU certidão: lê o envelope detalhes_primeiro_resultado e não confunde falha de emissão com veredito', function () {
    $fonte = new SpuCertidaoImoveisFonte;

    $negativa = $fonte->normalizar(['data' => [['detalhes_primeiro_resultado' => [
        'conseguiu_emitir_certidao_negativa' => true,
        'codigo_controle' => 'ABC123',
        'data_emissao' => '30/07/2026',
        'hora_emissao' => '10:00',
        'numero_rip' => '1219.0101387-05',
        'cidade' => 'Santos',
        'uf' => 'SP',
        'titulo' => 'Certidão de imóveis',
    ]]]], 'sucesso')['spu_certidao_imoveis'];

    expect($negativa['status'])->toBe('Negativa')
        ->and($negativa['certidao_codigo'])->toBe('ABC123')
        ->and($negativa['emissao_data'])->toBe('30/07/2026 10:00')
        ->and($negativa['municipio'])->toBe('Santos');

    // `false` COM código = certidão positiva de verdade.
    $positiva = $fonte->normalizar(['data' => [['detalhes_primeiro_resultado' => [
        'conseguiu_emitir_certidao_negativa' => false,
        'codigo_controle' => 'XYZ999',
    ]]]], 'sucesso')['spu_certidao_imoveis'];
    expect($positiva['status'])->toBe('Positiva');

    // `false` SEM código = falha de emissão, não acusação (lição do antecedentes_sp).
    $semCodigo = $fonte->normalizar(['data' => [['detalhes_primeiro_resultado' => [
        'conseguiu_emitir_certidao_negativa' => false,
        'codigo_controle' => '',
    ]]]], 'sucesso')['spu_certidao_imoveis'];
    expect($semCodigo['status'])->toBe('INDETERMINADO');

    // Envelope ausente não pode devolver bloco vazio com 200 na mão.
    $semEnvelope = $fonte->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => true, 'codigo_controle' => 'DIRETO1',
    ]]], 'sucesso')['spu_certidao_imoveis'];
    expect($semEnvelope['certidao_codigo'])->toBe('DIRETO1');
});

test('as quatro nascem gated e nenhuma vende antes do smoke', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    foreach ([CarDemonstrativoFonte::class, OnrMapaRegistroImoveisFonte::class,
        SpuDadosImoveisFonte::class, SpuCertidaoImoveisFonte::class] as $classe) {
        expect((new $classe)->pronta())->toBeFalse();
    }
});
