<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;
use App\Services\Consultas\Fontes\Advocacia\JucespDocumentoFonte;
use App\Services\Consultas\Fontes\Advocacia\JucespDocumentosFonte;
use App\Services\Consultas\Fontes\Advocacia\JucespSimplificadaFonte;
use App\Services\Consultas\Fontes\Advocacia\SefazSpCadinFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspCertidaoCivelSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspPedidoCertidaoFonte;

/**
 * As fontes abertas em 2026-09-08 para fechar a "Lista Padrão Antecessor(es) SP" — o checklist de
 * due diligence que um cliente mandou. Cada uma foi medida em smoke pago no mesmo dia; estes testes
 * travam o que o smoke PROVOU, não o que o painel do provedor promete.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

it('cível e criminal da Justiça Federal são duas fontes porque tipo é escalar na origem', function () {
    $civel = new CertidaoTrfFonte;
    $criminal = new CertidaoTrfCriminalFonte;

    $alvo = ['documento' => '33000167000101', 'tipo_pessoa' => 'PJ'];

    // Mesmo slug, mesma cobertura, mesma máquina — muda só o `tipo`, e é ele que faz a origem
    // cobrar de novo. Um toggle numa fonte só cobraria uma chamada e entregaria metade.
    expect($criminal->slug())->toBe($civel->slug())
        ->and($civel->params($alvo)['tipo'])->toBe('1')
        ->and($criminal->params($alvo)['tipo'])->toBe('2')
        ->and($criminal->chave())->toBe('certidao_trf_criminal');
});

it('a criminal federal herda a cobertura que deixa Minas Gerais de fora', function () {
    // Se a unificada um dia passar a cobrir o TRF6, este teste avisa que a promessa da vitrine
    // mudou nas DUAS fontes, não só na cível.
    $cobertura = CertidaoTrfCriminalFonte::coberturaPorRegiao();

    expect($cobertura['TRF6']['coberta'])->toBeFalse()
        ->and($cobertura['TRF3']['coberta'])->toBeTrue();
});

it('a criminal federal lê o veredito do mesmo payload da cível', function () {
    $fonte = new CertidaoTrfCriminalFonte;

    // Shape REAL do smoke pago de 2026-09-08 (certidão 4255129/2026, Petrobras): o CJF devolve a
    // flag por tribunal, e só um deles a carrega mesmo numa negativa válida.
    $bloco = $fonte->normalizar(['data' => [[
        'conseguiu_emitir' => true,
        'detalhes_certidao' => [
            'numero_certidao' => '4255129/2026',
            'codigo_validacao' => 'YOBA.XVQA.U29H.LGOC.LMLZ',
            'normalizado_data_hora_emissao' => '08/09/2026 11:12:07',
            'tribunais' => [
                'trf1' => ['conseguiu_emitir_certidao_negativa' => true],
                'trf5' => ['conseguiu_emitir_certidao_negativa' => true],
            ],
        ],
        'mensagem' => 'Solicitação atendida!',
    ]]]);

    expect($bloco['certidao_trf_criminal']['status'])->toBe('Negativa')
        ->and($bloco['certidao_trf_criminal']['certidao_codigo'])->toBe('4255129/2026')
        ->and($bloco['certidao_trf_criminal']['tribunais_com_feitos'])->toBe([]);
});

it('CADIN estadual de SP é fonte de relação e não empresta veredito de outro ente', function () {
    $fonte = new SefazSpCadinFonte;

    expect($fonte->slug())->toBe('sefaz/sp/cadin')
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        // Não é certidão: sem código de autenticidade e sem validade, não entra em `certidoes`.
        ->and($fonte->documentoComVigencia())->toBeFalse()
        // O escopo é do ESTADO. Sem o chip, nada-consta aqui viraria "está limpo" para quem devia
        // no município ou na União.
        ->and(config('advocacia.catalogo_fontes.sefaz_sp_cadin.uf_escopo'))->toBe(['SP']);
});

it('a certidão simplificada da JUCESP lê o shape PLANO, não o aninhado da ficha', function () {
    $fonte = new JucespSimplificadaFonte;

    // Chaves e formatos do smoke pago de 2026-09-08 (Itaú Unibanco Holding, R$ 0,28). O que este
    // teste protege: herdar o `mapearFicha()` da base ENTREGAVA, mas sem capital, objeto, filiais
    // nem código de autenticidade — falha muda, do tipo que só aparece no parecer do cliente.
    $bloco = $fonte->normalizar(['data' => [[
        'razao_social' => 'ITAU UNIBANCO HOLDING S.A.',
        'nire' => '35300010230',
        'normalizado_cnpj' => '60872504000123',
        'inscricao_estadual' => 'ISENTO',
        'tipo' => 'SOCIEDADE ANONIMA ABERTA',
        'objeto' => 'PARTICIPACAO EM OUTRAS SOCIEDADES',
        'normalizado_capital_social' => 97148000000.0,
        'normalizado_constituicao_data' => '1948-05-28',
        'endereco_logradouro' => 'PRACA ALFREDO EGYDIO DE SOUZA ARANHA',
        'endereco_municipio' => 'SAO PAULO',
        'endereco_uf' => 'SP',
        'certidao_emitida' => true,
        'autenticidade' => 'ABC123',
        'normalizado_autenticidade_datahora' => '2026-09-08 11:20:36',
        'filiais' => [
            ['nire' => '35900000001', 'cnpj' => '60872504000212', 'municipio' => 'RIO DE JANEIRO', 'uf' => 'RJ'],
        ],
        'participantes' => [
            ['nome' => 'FULANO DE TAL', 'cpf' => '162.572.558-21', 'cargo' => 'DIRETOR',
                'quantidade_cotas' => '100', 'municipio' => 'SAO PAULO', 'uf' => 'SP'],
        ],
    ]]])['jucesp_simplificada'];

    expect($bloco['identificadores']['nire'])->toBe('35300010230')
        ->and($bloco['dados']['capital_social'])->toBe(97148000000.0)
        ->and($bloco['dados']['objeto_social'])->toBe('PARTICIPACAO EM OUTRAS SOCIEDADES')
        ->and($bloco['dados']['endereco']['municipio'])->toBe('SAO PAULO')
        ->and($bloco['dados']['total_filiais'])->toBe(1)
        // 🔴 A procedência: sem ela o PDF de duas consultas diferentes fica indistinguível.
        ->and($bloco['documentos']['autenticidade'])->toBe('ABC123')
        ->and($bloco['documentos']['certidao_emitida'])->toBeTrue()
        // `cargo` e `quantidade_cotas` são o que a allowlist da FICHA não conhecia.
        ->and($bloco['participantes'][0]['cargo'])->toBe('DIRETOR')
        ->and($bloco['participantes'][0]['quantidade_cotas'])->toBe('100');
});

it('a simplificada não confunde resultado de BUSCA com certidão emitida', function () {
    $fonte = new JucespSimplificadaFonte;

    // Só `nire`+`nome` é o retorno da busca, não da certidão. Sem `camposDeFicha()` próprio, os
    // campos da base (`empresa`, `capital`, `objeto_social`) nunca casariam neste shape e ATÉ a
    // certidão real cairia aqui.
    $bloco = $fonte->normalizar(['data' => [[
        'nome' => 'EMPRESA EM CADASTRAMENTO LTDA',
    ]]])['jucesp_simplificada'];

    expect($bloco['status_consulta'])->toBe('INDETERMINADO');
});

it('a JUCESP recusa alvo de fora de SP sem cobrar', function () {
    $fonte = new JucespSimplificadaFonte;

    expect($fonte->aplicavelPara(['uf' => 'SP']))->toBeTrue()
        ->and($fonte->aplicavelPara(['uf' => 'MG']))->toBeFalse()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['uf' => 'MG']))->toContain('Nada foi cobrado');
});

it('a relação de documentos da JUCESP lê `resultados` e devolve os atos MAIS RECENTES', function () {
    $fonte = new JucespDocumentosFonte;

    // A origem devolve em ordem cronológica CRESCENTE — medido: os 4 primeiros dos 1.826 atos do
    // Itaú são a constituição de 1948. Cortar do começo entregaria o oposto de "última alteração".
    $resultados = [];
    foreach (range(1, 70) as $i) {
        $resultados[] = [
            'sessao' => sprintf('01/01/%04d', 1950 + $i),
            'registro' => (string) (10000000 + $i),
            'protocolo' => sprintf('%010d', $i),
            'descricao' => "ATO {$i}",
            'digitalizacao' => 'DISPONÍVEL',
        ];
    }

    $bloco = $fonte->normalizar(['data' => [[
        'resultados' => $resultados,
        'total' => 1826,
    ]]])['jucesp_documentos'];

    expect($bloco['dados']['total_documentos'])->toBe(1826)      // o total é o da ORIGEM
        ->and($bloco['dados']['documentos_exibidos'])->toBe(60)  // o corte é nosso, e é declarado
        ->and($bloco['documentos_arquivados'][0]['descricao'])->toBe('ATO 70')
        ->and($bloco['documentos_arquivados'][0]['protocolo'])->toBe('0000000070')
        // O bloco de identificação some quando a origem não o manda (esta responde só a relação).
        ->and($bloco)->not->toHaveKey('identificadores');
});

it('a relação exige NIRE porque a origem cobra o 606 de quem manda CNPJ', function () {
    $fonte = new JucespDocumentosFonte;

    expect($fonte->aplicavelPara(['uf' => 'SP', 'nire' => '35300010230']))->toBeTrue()
        ->and($fonte->aplicavelPara(['uf' => 'SP']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['uf' => 'SP']))->toContain('NIRE')
        ->and($fonte->motivoIndisponivel(['uf' => 'SP']))->toContain('Nada foi cobrado');
});

it('o download de ato manda `registro`, que é o nome que a origem cobrou num 606', function () {
    $fonte = new JucespDocumentoFonte;
    $alvo = ['uf' => 'SP', 'nire' => '35300010230', 'registro' => '10005083', 'protocolo' => '0000029508'];

    $params = $fonte->params($alvo);

    expect($params)->toHaveKey('registro')
        ->and($params['registro'])->toBe('10005083')
        // Sem `registro` a chamada é 606 BILLABLE — então nem sai.
        ->and($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->aplicavelPara(['uf' => 'SP', 'nire' => '35300010230', 'protocolo' => '0000029508']))->toBeFalse();
});

it('o 2º grau do TJSP crava instancia=2 e o operador + não deixa a mãe sobrescrever', function () {
    config()->set('advocacia.tjsp.instancia', '1');   // o default da mãe, que precisa PERDER
    config()->set('advocacia.email_solicitante', 'certidoes@exemplo.test');
    config()->set('consultas.govbr.login_cpf', '00000000000');
    config()->set('consultas.govbr.login_senha', 'x');

    $alvo = ['documento' => '33000167000101', 'tipo_pessoa' => 'PJ', 'nome' => 'ACME SA',
        'uf' => 'SP', 'municipio' => 'São Paulo'];

    // 🔴 O `+` preserva a chave da ESQUERDA e descarta a da direita em silêncio. Invertida, a
    // ordem faria o card de 2º grau emitir certidão de 1º grau sem erro nenhum aparecer — a mesma
    // classe de falha do TJMG entregando cível por criminal.
    expect((new TjspCertidaoCivelSegundoGrauFonte)->params($alvo)['instancia'])->toBe('2')
        ->and((new TjspPedidoCertidaoFonte)->params($alvo)['instancia'])->toBe('1')
        // Mesma origem, mesmas duas etapas: o valor da filha é o param, não um endpoint novo.
        ->and((new TjspCertidaoCivelSegundoGrauFonte)->slug())->toBe('tribunal/tjsp/pedido-civel');
});

it('a etapa 2 do TJSP não acredita na flag `nada_consta`, que MENTE nesta origem', function () {
    $fonte = new TjspCertidaoCivelSegundoGrauFonte;

    // 🔴 Payload REAL do pedido 2488753, medido com `var_dump` em 2026-09-08: a origem manda
    // `nada_consta => bool(false)` numa certidão cuja frase diz "NÃO CONSTA processo em andamento".
    // Ler a flag como veredito ACUSA um alvo limpo — o erro mais caro de uma due diligence, e o
    // que o código fazia antes desta medição.
    $r = $fonte->mapearObter([
        'nada_consta' => false,
        'numero_certidao' => '2488753',
        'data_emissao' => '08/09/2026',
        'tipo_certidao' => 'CíVEL',
        'instancia' => 'Tribunal de Justiça (Segundo Grau)',
        'mensagem' => 'CERTIFICA, atendendo a pedido de pessoa interessada, ... verificou-se que NÃO '
            .'CONSTA processo em andamento neste Tribunal em nome de:',
    ]);

    expect($r['pronta'])->toBeTrue()
        ->and($r['bloco']['status'])->toBe('Negativa')
        // 🔴 O campo espelha o veredito. Antes ele gravava `false` ao lado de um status "Negativa".
        ->and($r['bloco']['nada_consta'])->toBeTrue()
        ->and($r['bloco']['certidao_codigo'])->toBe('2488753');
});

it('a etapa 2 do TJSP prefere INDETERMINADO a inventar veredito', function () {
    $fonte = new TjspCertidaoCivelSegundoGrauFonte;

    // Flag muda E texto ilegível: a certidão saiu, mas afirmar o veredito não tem base. Numa fonte
    // paga, inocentar por engano é pior que dizer "não deu para ler".
    $r = $fonte->mapearObter(['nada_consta' => '', 'numero_certidao' => '999', 'mensagem' => '']);
    expect($r['bloco']['status'])->toBe('INDETERMINADO')
        ->and($r['bloco']['nada_consta'])->toBeFalse();

    // `false` SOZINHO não acusa mais: foi justamente ele que se provou mentiroso.
    $r2 = $fonte->mapearObter(['nada_consta' => false, 'numero_certidao' => '999']);
    expect($r2['bloco']['status'])->toBe('INDETERMINADO');

    // `true` sem texto continua valendo: ele é seguro, porque não acusa ninguém.
    $r3 = $fonte->mapearObter(['nada_consta' => true, 'numero_certidao' => '999']);
    expect($r3['bloco']['status'])->toBe('Negativa');

    // E o texto positivo continua acusando, que é o achado pelo qual se paga.
    $r4 = $fonte->mapearObter([
        'nada_consta' => true,   // flag dizendo o contrário: o TEXTO vence
        'numero_certidao' => '999',
        'mensagem' => 'CERTIFICA que CONSTA processo em andamento neste Tribunal em nome de:',
    ]);
    expect($r4['bloco']['status'])->toBe('Positiva');
});
