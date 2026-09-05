<?php

use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;

/**
 * As três certidões que o cliente pediu por CPF (estadual, municipal e CEAT) eram PJ-only por
 * herança da base — não por decisão. Os contratos colados do painel em 2026-08-22 mostram `cpf`
 * nos três, então a venda para PF passa a ser gate de produto (env), como em `cnd_federal`/`cndt`.
 */
it('CND Estadual passa a aceitar PF pelo gate de env', function () {
    $f = new CndEstadualFonte;

    config()->set('advocacia.fontes_pf_liberadas', []);
    expect($f->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_pf_liberadas', ['cnd_estadual']);
    expect($f->aceitaPessoa())->toContain('PF');

    // O documento vai como `cpf` e a UF continua obrigatória (a unificada roteia por ela).
    $params = $f->params(['tipo_pessoa' => 'PF', 'cpf' => '111.444.777-35', 'uf' => 'sp']);
    expect($params['cpf'])->toBe('11144477735')
        ->and($params['uf'])->toBe('SP')
        ->and($params)->not->toHaveKey('cnpj');
});

it('CEAT TRT aceita PF e usa o NOME da pessoa no param obrigatório', function () {
    $f = new CeatTrtFonte;

    config()->set('advocacia.fontes_pf_liberadas', ['ceat_trt']);
    expect($f->aceitaPessoa())->toContain('PF');

    // PF: o cadastro guarda `nome` (não `razao_social`). Sem o fallback o param obrigatório do
    // TRT sairia vazio e a origem devolveria 606, que é billable.
    $pf = [
        'tipo_pessoa' => 'PF', 'cpf' => '11144477735', 'uf' => 'SP', 'municipio' => 'SAO PAULO',
        'nome' => 'MARIA DE SOUZA', 'cpf_solicitante' => '11144477735',
    ];
    expect($f->aplicavelPara($pf))->toBeTrue()
        ->and($f->params($pf)['nome'])->toBe('MARIA DE SOUZA')
        ->and($f->params($pf)['cpf'])->toBe('11144477735');

    // Sem nome nenhum, segue INDISPONÍVEL sem cobrar (comportamento que já existia para PJ).
    $semNome = $pf;
    unset($semNome['nome']);
    expect($f->aplicavelPara($semNome))->toBeFalse();

    // PJ inalterado: razão social continua sendo o nome enviado.
    $pj = [
        'cnpj' => '19131243000197', 'uf' => 'SP', 'municipio' => 'SAO PAULO',
        'razao_social' => 'EMPRESA TESTE LTDA', 'cpf_solicitante' => '11144477735',
    ];
    expect($f->params($pj)['nome'])->toBe('EMPRESA TESTE LTDA');
});

it('a precedência do `nome` inverte entre PF e PJ', function () {
    $f = new CeatTrtFonte;
    $base = ['uf' => 'SP', 'municipio' => 'SAO PAULO', 'cpf_solicitante' => '11144477735'];

    // PF com os DOIS campos: vale o `nome` (nome oficial do preflight), não o rótulo digitado no
    // cadastro. A busca do CEAT casa por grafia exata — o rótulo devolveria a pessoa errada.
    $pf = $base + [
        'tipo_pessoa' => 'PF', 'cpf' => '11144477735',
        'razao_social' => 'MARIA (CLIENTE ANTIGO)', 'nome' => 'MARIA DE SOUZA',
    ];
    expect($f->params($pf)['nome'])->toBe('MARIA DE SOUZA');

    // PJ com os dois: vale a razão social, que o job sobrescreve com a oficial da RFB.
    $pj = $base + [
        'cnpj' => '19131243000197',
        'razao_social' => 'EMPRESA TESTE LTDA', 'nome' => 'apelido comercial',
    ];
    expect($f->params($pj)['nome'])->toBe('EMPRESA TESTE LTDA');

    // Cada ramo cai no outro campo quando o preferido está vazio — melhor um nome do que 606.
    expect($f->params($base + ['tipo_pessoa' => 'PF', 'cpf' => '11144477735', 'razao_social' => 'SÓ O CADASTRO'])['nome'])
        ->toBe('SÓ O CADASTRO')
        ->and($f->params($base + ['cnpj' => '19131243000197', 'nome' => 'SÓ O NOME'])['nome'])
        ->toBe('SÓ O NOME');
});
