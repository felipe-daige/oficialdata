<?php

use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosFonte;
use App\Services\Consultas\Fontes\Advocacia\SigefDetalhesParcelaFonte;
use App\Services\Consultas\Fontes\Advocacia\SigefParcelasFonte;
use App\Support\CertidaoBadge;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['sigef_parcelas', 'sigef_detalhes_parcela']);
});

test('SIGEF fica INDISPONÍVEL sem credencial GOV.BR (não cobra 608 de login)', function () {
    config()->set('consultas.govbr', ['login_cpf' => null, 'login_senha' => null]);
    expect((new SigefParcelasFonte)->pronta())->toBeFalse();

    config()->set('consultas.govbr', ['login_cpf' => '08403652178', 'login_senha' => 'x']);
    expect((new SigefParcelasFonte)->pronta())->toBeTrue();
});

test('SIGEF params levam documento do alvo + login do solicitante', function () {
    config()->set('consultas.govbr', ['login_cpf' => '111', 'login_senha' => 'senha']);
    $p = (new SigefParcelasFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '52998224725', 'cpf' => '52998224725']);

    expect($p['cpf'])->toBe('52998224725')
        ->and($p['login_cpf'])->toBe('111')
        ->and($p['login_senha'])->toBe('senha')
        ->and($p['pagina'])->toBe(1)
        ->and((new SigefParcelasFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '52998224725', 'pagina' => 4])['pagina'])->toBe(4)
        ->and((new SigefParcelasFonte)->paginaMaximaConsultavel())->toBe(5)
        ->and((new SigefParcelasFonte)->paginasPorChamada())->toBe(10);
});

test('MTE exige gate público e credencial GOV.BR sem ficar selecionável por engano', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['mte_certidao_debitos']);
    config()->set('consultas.govbr', ['login_cpf' => null, 'login_senha' => null]);

    expect((new MteCertidaoDebitosFonte)->pronta())->toBeFalse();

    config()->set('consultas.govbr', ['login_cpf' => '084.036.521-78', 'login_senha' => 'segredo']);
    expect((new MteCertidaoDebitosFonte)->pronta())->toBeTrue();
});

test('MTE params levam documento do alvo e login GOV.BR do solicitante', function () {
    config()->set('consultas.govbr', ['login_cpf' => '084.036.521-78', 'login_senha' => 'segredo']);
    $fonte = new MteCertidaoDebitosFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))->toBe([
        'cnpj' => '11111111111111',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ])->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe([
        'cpf' => '52998224725',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ]);
});

test('MTE normaliza o 200 documentado e preserva comprovante', function () {
    $resultado = (new MteCertidaoDebitosFonte)->normalizar([
        'data' => [[
            'cnpj' => '11.111.111/1111-11',
            'codigo_autenticidade' => 'ABC123',
            'conseguiu_emitir_certidao_negativa' => true,
            'cpf' => '',
            'emissao_datahora' => '10/03/2019, às 18h45',
            'empregador' => 'Nome de Exemplo',
            'mensagem' => '',
            'normalizado_cnpj' => '11111111111111',
            'normalizado_cpf' => '',
            'normalizado_emissao_datahora' => '10/03/2019 18:45:00',
            'site_receipt' => 'https://example.test/mte.pdf',
        ]],
    ], 'sucesso')['mte_certidao_debitos'];

    expect($resultado)->toMatchArray([
        'status' => 'Negativa',
        'certidao_codigo' => 'ABC123',
        'emissao_data' => '10/03/2019 18:45:00',
        'conseguiu_emitir' => true,
        'empregador' => 'Nome de Exemplo',
        'documento' => '11111111111111',
        'mensagem' => '',
        'comprovante' => 'https://example.test/mte.pdf',
    ]);
});

test('MTE mantém 611 indeterminado e 612 não encontrada com evidência', function () {
    $fonte = new MteCertidaoDebitosFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/mte-611.pdf'],
    ], 'indeterminado')['mte_certidao_debitos'];
    $ausente = $fonte->normalizar([
        'code_message' => 'A consulta não retornou dados no site de origem.',
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/mte-612.pdf'],
    ], 'nao_encontrado')['mte_certidao_debitos'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/mte-611.pdf')
        ->and($ausente['status'])->toBe('NAO_ENCONTRADA')
        ->and($ausente['mensagem'])->toContain('Nenhum registro foi localizado')
        ->and($ausente['comprovante'])->toBe('https://example.test/mte-612.pdf');
});

test('SIGEF: 612 sem parcelas = Negativa (nada consta, não falha)', function () {
    $n = (new SigefParcelasFonte)->normalizar(['errors' => ['Não foram encontradas parcelas.']], 'nao_encontrado');
    expect($n['sigef_parcelas']['status'])->toBe('Negativa')
        ->and($n['sigef_parcelas']['nada_consta'])->toBeTrue();
});

test('SIGEF: 620 de autorização vira AUTORIZACAO_PENDENTE com url + badge âmbar', function () {
    $raw = ['errors' => ['É necessário autorizar a primeira vez manualmente o gov.br para ter acesso '
        .'ao serviço que você solicitou (https://sigef.incra.gov.br/consultar/parcelas - faça login)']];
    $b = (new SigefParcelasFonte)->normalizar($raw, 'erro_participante')['sigef_parcelas'];

    expect($b['status'])->toBe('AUTORIZACAO_PENDENTE')
        ->and($b['url_autorizacao'])->toBe('https://sigef.incra.gov.br/consultar/parcelas')
        ->and(CertidaoBadge::classificar($b['status'])['label'])->toBe('Autorização pendente');
});

test('SIGEF: 620 de dado inválido (sem "autorizar") NÃO vira autorização pendente', function () {
    $b = (new SigefParcelasFonte)->normalizar(['errors' => ['Dados não conferem.']], 'erro_participante');
    // Sem o padrão autorizar+gov.br, cai no fallback da base (nada persiste / não é pendente).
    expect($b['sigef_parcelas']['status'] ?? null)->not->toBe('AUTORIZACAO_PENDENTE');
});

test('Situação Fiscal: alvo vai em perfil_procurador_* (não cnpj/cpf) + login do solicitante', function () {
    config()->set('consultas.govbr', ['login_cpf' => '39053344705', 'login_senha' => 'segredo']);
    config()->set('advocacia.fontes_publicas_liberadas', ['receita_situacao_fiscal']);
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalFonte;

    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);

    // PJ → perfil_procurador_cnpj (NUNCA cnpj plano); PF → perfil_procurador_cpf.
    $pj = $fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '19.131.243/0001-97']);
    expect($pj)->toBe([
        'perfil_procurador_cnpj' => '19131243000197',
        'login_cpf' => '39053344705',
        'login_senha' => 'segredo',
    ])->and($pj)->not->toHaveKey('cnpj');

    $pf = $fonte->params(['tipo_pessoa' => 'PF', 'documento' => '084.036.521-78']);
    expect($pf['perfil_procurador_cpf'])->toBe('08403652178')
        ->and($pf)->not->toHaveKey('cpf');
});

test('Situação Fiscal: veredito por PENDÊNCIAS (não pela situação cadastral)', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalFonte;

    // CNPJ ATIVO mas com pendência na PGFN → Positiva (irregular).
    $comPendencia = $fonte->normalizar(['data' => [[
        'tipo_documento' => 'cnpj',
        'nome' => 'EMPRESA X',
        'normalizado_cnpj' => '19131243000197',
        'dados_cadastrais_pj_matriz' => ['situacao' => 'REGULAR'],
        'pendencias_procuradoria_geral' => [['tipo' => 'divida ativa']],
        'pendencias_receita_federal' => [],
        'socios_e_administradores' => [['nome' => 'Fulano']],
        'site_receipt' => 'https://x/rf.pdf',
    ]]], 'sucesso')['receita_situacao_fiscal'];

    expect($comPendencia['status'])->toBe('Positiva')
        ->and($comPendencia['total_pendencias'])->toBe(1)
        ->and($comPendencia['situacao_cadastral'])->toBe('REGULAR')
        ->and($comPendencia['total_socios'])->toBe(1)
        ->and($comPendencia['comprovante'])->toBe('https://x/rf.pdf');

    // Sem pendências → Negativa (regular), certidão negativa emitida.
    $regular = $fonte->normalizar(['data' => [[
        'tipo_documento' => 'cpf',
        'normalizado_cpf' => '08403652178',
        'dados_cadastrais_pf' => ['situacao' => 'REGULAR'],
        'pendencias_procuradoria_geral' => [],
        'pendencias_receita_federal' => [],
        'certidao_emitida' => ['certidao_negativa' => '1A11.A111', 'data_validade' => '31/12/2026'],
    ]]], 'sucesso')['receita_situacao_fiscal'];

    expect($regular['status'])->toBe('Negativa')
        ->and($regular['nada_consta'])->toBeTrue()
        ->and($regular['certidao_numero'])->toBe('1A11.A111');
});

test('Situação Fiscal: 620 de autorização gov.br vira AUTORIZACAO_PENDENTE (herdado da base)', function () {
    $raw = ['errors' => ['É necessário autorizar manualmente o gov.br para acessar o serviço '
        .'(https://servicos.receitafederal.gov.br/servico/pendencias - faça login com gov.br)']];
    $b = (new \App\Services\Consultas\Fontes\Advocacia\SituacaoFiscalFonte)
        ->normalizar($raw, 'erro_participante')['receita_situacao_fiscal'];

    expect($b['status'])->toBe('AUTORIZACAO_PENDENTE')
        ->and($b['url_autorizacao'])->toContain('receitafederal');
});

// ─────────────────────────────── SIGEF: shape do SUCESSO (confirmado 2026-08-15, doc pública)
//
// Estes três testes existem porque os defeitos abaixo eram INVISÍVEIS com alvo "nada consta" —
// o único tipo já exercitado. Ver docs/provedores/infosimples/README.md §4.9.

test('SIGEF: total_registros vem de `resultados`, não do tamanho do nosso corte', function () {
    $parcelas = array_map(
        fn (int $i) => ['codigo_parcela' => "uuid-$i", 'nome' => "Fazenda $i", 'area_ha' => '10'],
        range(1, 25),
    );

    $b = (new SigefParcelasFonte)->normalizar([
        'code' => 200,
        'data' => [['parcelas' => $parcelas, 'resultados' => 200, 'paginas' => 10, 'paginas_retornadas' => 1]],
    ])['sigef_parcelas'];

    // Antes: 20 (o tamanho do slice). Detentor com 200 parcelas era reportado como 20.
    expect($b['total_registros'])->toBe(200)
        ->and($b['parcelas'])->toHaveCount(20)
        ->and($b['status'])->toBe('Positiva')
        ->and($b['mensagem'])->toBe('200 parcelas certificadas encontradas. Esta consulta trouxe 20 parcelas.')
        ->and($b['mensagem'])->not->toContain('(s)');
});

test('SIGEF: relação truncada acende tem_mais_paginas — é o que o dossiê de bens lê', function () {
    $fonte = new SigefParcelasFonte;

    // (a) origem tem mais páginas
    $maisPaginas = $fonte->normalizar([
        'code' => 200,
        'data' => [['parcelas' => [['codigo_parcela' => 'u1']], 'resultados' => 50, 'paginas' => 5, 'paginas_retornadas' => 1]],
    ])['sigef_parcelas'];

    // (b) coube numa página só, mas o NOSSO teto cortou — olhar só a paginação esconderia isto
    $tetoNosso = $fonte->normalizar([
        'code' => 200,
        'data' => [[
            'parcelas' => array_fill(0, 30, ['codigo_parcela' => 'u']),
            'resultados' => 30, 'paginas' => 1, 'paginas_retornadas' => 1,
        ]],
    ])['sigef_parcelas'];

    // (c) relação completa não pode acender o aviso — falso alarme corrói o aviso verdadeiro
    $completa = $fonte->normalizar([
        'code' => 200,
        'data' => [['parcelas' => [['codigo_parcela' => 'u1']], 'resultados' => 1, 'paginas' => 1, 'paginas_retornadas' => 1]],
    ])['sigef_parcelas'];

    expect($maisPaginas['tem_mais_paginas'])->toBeTrue()
        ->and($tetoNosso['tem_mais_paginas'])->toBeTrue()
        ->and($completa['tem_mais_paginas'])->toBeFalse()
        ->and($completa['total_paginas'])->toBe(1);
});

test('SIGEF: o corte preserva codigo_parcela e matricula — são a ponte para cartório', function () {
    $b = (new SigefParcelasFonte)->normalizar([
        'code' => 200,
        'data' => [['parcelas' => [[
            'codigo_parcela' => '11111111-2222-3333-4444-555555555555',
            'matricula' => '99999',
            'cns' => '12.345-6',
            'detentor' => 'FULANO',
            'nome' => 'Fazenda Boa Vista',
            'area_ha' => '1234,56',
        ]], 'resultados' => 1, 'paginas' => 1, 'paginas_retornadas' => 1]],
    ])['sigef_parcelas'];

    // Sem `codigo_parcela` não há encadeamento para incra/sigef/detalhes-parcela; sem `matricula`
    // e `cns` não há ponte para o registradores/matric/pedido.
    expect($b['parcelas'][0])->toHaveKeys(['codigo_parcela', 'matricula', 'cns', 'nome']);
});

// ─────────────────────────── SIGEF detalhes-parcela (contrato colado 2026-08-15, não smokado)

test('SIGEF detalhe: params levam SÓ codigo_parcela + credencial — cpf/cnpj daria 607 faturado', function () {
    config()->set('consultas.govbr', ['login_cpf' => '08403652178', 'login_senha' => 'x']);

    $p = (new SigefDetalhesParcelaFonte)->params([
        'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197',
        'cnpj' => '19131243000197',
        'parcela_codigo' => '11111111-2222-3333-4444-555555555555',
    ]);

    expect($p)->toHaveKey('codigo_parcela')
        ->and($p['codigo_parcela'])->toBe('11111111-2222-3333-4444-555555555555')
        ->and($p)->toHaveKeys(['login_cpf', 'login_senha'])
        // A base injeta o documento do alvo; este endpoint não o aceita.
        ->and($p)->not->toHaveKey('cnpj')
        ->and($p)->not->toHaveKey('cpf');
});

test('SIGEF detalhe: municipio_uf é separado, e sem sufixo de UF não se chuta o estado', function () {
    $fonte = new SigefDetalhesParcelaFonte;

    $comUf = $fonte->normalizar(['code' => 200, 'data' => [[
        'informacoes_parcela' => ['codigo' => '111'],
        'registro' => ['municipio_uf' => 'Caeté - MG', 'cartorio' => 'RI de Caeté-MG', 'matricula' => '99999'],
    ]]])['sigef_detalhes_parcela'];

    $semUf = $fonte->normalizar(['code' => 200, 'data' => [[
        'informacoes_parcela' => ['codigo' => '111'],
        'registro' => ['municipio_uf' => 'Caeté'],
    ]]])['sigef_detalhes_parcela'];

    expect($comUf['municipio'])->toBe('Caeté')
        ->and($comUf['uf'])->toBe('MG')
        ->and($comUf['matricula'])->toBe('99999')
        // Chutar UF aqui mandaria o pedido de matrícula para o estado errado.
        ->and($semUf['municipio'])->toBe('Caeté')
        ->and($semUf['uf'])->toBeNull();
});

test('SIGEF detalhe: registro_confirmado tem TRÊS estados — ausência não acusa pendência', function () {
    $fonte = new SigefDetalhesParcelaFonte;
    $de = fn (?string $situacao) => $fonte->normalizar(['code' => 200, 'data' => [[
        'informacoes_parcela' => ['codigo' => '1'],
        'registro' => array_filter(['situacao' => $situacao]),
    ]]])['sigef_detalhes_parcela']['registro_confirmado'];

    expect($de('Não confirmado'))->toBeFalse()
        ->and($de('Confirmado'))->toBeTrue()
        // Sem o campo, "não sei" — tratar como não confirmado acusaria pendência não afirmada.
        ->and($de(null))->toBeNull();
});

test('SIGEF detalhe: vertices e limites são DESCARTADOS (inchariam o jsonb sem uso jurídico)', function () {
    $b = (new SigefDetalhesParcelaFonte)->normalizar(['code' => 200, 'data' => [[
        'informacoes_parcela' => ['codigo' => '1'],
        'registro' => ['municipio_uf' => 'Caeté - MG'],
        'vertices' => array_fill(0, 300, ['codigo' => 'v', 'latitude' => '-00°00\'00"']),
        'limites' => array_fill(0, 300, ['do_vertice' => 'a', 'ao_vertice' => 'b']),
    ]]])['sigef_detalhes_parcela'];

    expect($b)->not->toHaveKey('vertices')
        ->and($b)->not->toHaveKey('limites');
});

test('SIGEF: nada consta PRESERVA o comprovante — a chamada foi paga igual', function () {
    $b = (new SigefParcelasFonte)->normalizar([
        'errors' => ['Não foram encontradas parcelas.'],
        'data' => [['site_receipt' => 'https://exemplo/recibo.html']],
    ], 'nao_encontrado')['sigef_parcelas'];

    // 🔴 A página "não foram encontradas parcelas" é a ÚNICA evidência arquivável de que se
    // procurou. Sem ela o cliente paga e não leva prova nenhuma.
    expect($b['status'])->toBe('Negativa')
        ->and($b['nada_consta'])->toBeTrue()
        ->and($b['comprovante'])->toBe('https://exemplo/recibo.html');
});
