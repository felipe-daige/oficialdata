<?php

use App\Services\Consultas\Fontes\Advocacia\TjmtCertidaoFonte;

beforeEach(function () {
    config(['monitoramento_processos.calendario.so_dia_util' => true]);
});

if (! function_exists('tjmtCertLiberar')) {
    function tjmtCertLiberar(array $chaves): void
    {
        config(['consultas.providers.tjmt_sec.habilitado' => true, 'advocacia.fontes_publicas_liberadas' => $chaves]);
    }
}

if (! function_exists('tjmtCertRaw')) {
    function tjmtCertRaw(array $dados): array
    {
        return ['data' => [$dados + ['sem_documento' => false, 'data_referencia' => '15/10/2026', 'comprovante_bytes_base64' => 'x']]];
    }
}

it('descreve as seis modalidades', function () {
    $f = new TjmtCertidaoFonte('eleitoral', 2);

    expect($f->chave())->toBe('certidao_tjmt_eleitoral_2g')
        ->and($f->provider())->toBe('tjmt_sec')
        ->and($f->slug())->toBe('tjmt-sec/2/eleitoral')
        ->and($f->slugPara([]))->toBe('tjmt-sec/2/eleitoral')
        ->and($f->aceitaPessoa())->toBe(['PF'])
        ->and($f->fornece())->toBe(['certidao_tjmt_eleitoral_2g'])
        ->and($f->documentoComVigencia())->toBeTrue()
        ->and((new TjmtCertidaoFonte('civel', 1))->chave())->toBe('certidao_tjmt_civel')
        ->and((new TjmtCertidaoFonte('criminal', 2))->chave())->toBe('certidao_tjmt_criminal_2g');
});

it('só fica pronta habilitada e liberada', function () {
    tjmtCertLiberar([]);
    expect((new TjmtCertidaoFonte('civel', 1))->pronta())->toBeFalse();

    tjmtCertLiberar(['certidao_tjmt_civel']);
    expect((new TjmtCertidaoFonte('civel', 1))->pronta())->toBeTrue()
        ->and((new TjmtCertidaoFonte('criminal', 1))->pronta())->toBeFalse();

    config(['consultas.providers.tjmt_sec.habilitado' => false]);
    expect((new TjmtCertidaoFonte('civel', 1))->pronta())->toBeFalse();
});

it('diz ANTES do débito que precisa de PF com data de nascimento', function () {
    $f = new TjmtCertidaoFonte('civel', 1);

    expect($f->foraDeCobertura(['tipo_pessoa' => 'PF', 'documento' => '52998224725', 'birthdate' => '1990-01-01']))->toBeNull()
        ->and($f->foraDeCobertura(['tipo_pessoa' => 'PF', 'documento' => '52998224725']))->toContain('data de nascimento')
        ->and($f->foraDeCobertura(['tipo_pessoa' => 'PJ', 'documento' => '00000000000191']))->toContain('pessoa física')
        ->and($f->aplicavelPara(['tipo_pessoa' => 'PF', 'documento' => '52998224725', 'birthdate' => '01/01/1990']))->toBeTrue()
        ->and($f->aplicavelPara(['tipo_pessoa' => 'PF', 'documento' => '52998224725']))->toBeFalse()
        ->and($f->motivoIndisponivel(['tipo_pessoa' => 'PF', 'documento' => '52998224725']))->toContain('data de nascimento')
        ->and($f->params(['documento' => '529.982.247-25', 'birthdate' => '1990-01-01']))->toBe(['documento' => '52998224725', 'birthdate' => '01/01/1990'])
        ->and($f->params(['documento' => '52998224725', 'data_nascimento' => '01/01/1990']))->toBe(['documento' => '52998224725', 'birthdate' => '01/01/1990']);
});

it('negativa de 1º grau: bloco com número, vigência em 30 dias ÚTEIS e o PDF', function () {
    $raw = tjmtCertRaw(['grau' => 1, 'tipo' => 'civel', 'veredito' => 'NEGATIVA', 'numero' => '26743377',
        'validade_dias' => 30, 'validade_uteis' => true, 'quantidade_processos' => 0, 'comprovante_bytes_base64' => base64_encode('%PDF')]);

    $b = (new TjmtCertidaoFonte('civel', 1))->normalizar($raw)['certidao_tjmt_civel'];

    expect($b['status'])->toBe('Negativa')
        ->and($b['nada_consta'])->toBeTrue()
        ->and($b['certidao_codigo'])->toBe('26743377')
        ->and($b['emissao_data'])->toBe('15/10/2026')
        // 30 dias úteis a partir de 15/10/2026, pulando 02/11 e 20/11 (15/11 cai no domingo).
        ->and($b['data_validade'])->toBe('30/11/2026')
        ->and($b['comprovante_bytes_base64'])->toBe(base64_encode('%PDF'))
        ->and($b)->not->toHaveKey('quantidade_processos')
        ->and($b['mensagem'])->toBe('O TJMT certificou que NADA CONSTA.');
});

it('negativa de 2º grau: 60 dias corridos; eleitoral de 2º grau: 30 corridos', function () {
    $civel = tjmtCertRaw(['grau' => 2, 'tipo' => 'criminal', 'veredito' => 'NEGATIVA', 'numero' => '317750/2026',
        'validade_dias' => 60, 'validade_uteis' => false, 'quantidade_processos' => 0]);
    $eleit = tjmtCertRaw(['grau' => 2, 'tipo' => 'eleitoral', 'veredito' => 'NEGATIVA', 'numero' => '317751/2026',
        'validade_dias' => 30, 'validade_uteis' => false, 'quantidade_processos' => 0]);

    expect((new TjmtCertidaoFonte('criminal', 2))->normalizar($civel)['certidao_tjmt_criminal_2g']['data_validade'])->toBe('14/12/2026')
        ->and((new TjmtCertidaoFonte('eleitoral', 2))->normalizar($eleit)['certidao_tjmt_eleitoral_2g']['data_validade'])->toBe('14/11/2026');
});

it('positiva SEM documento do 2º grau: Positiva, sem PDF, explica o pedido pago', function () {
    $raw = ['data' => [['grau' => 2, 'tipo' => 'criminal', 'veredito' => 'POSITIVA', 'sem_documento' => true,
        'mensagem_origem' => 'o sistema não pode emitir a certidão negativa.']]];

    $b = (new TjmtCertidaoFonte('criminal', 2))->normalizar($raw)['certidao_tjmt_criminal_2g'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['nada_consta'])->toBeFalse()
        ->and($b)->not->toHaveKey('comprovante_bytes_base64')
        ->and($b)->not->toHaveKey('data_validade')
        ->and($b['mensagem'])->toContain('constam processos')->toContain('pedido');
});

it('positiva eleitoral de 1º grau com PDF conta os processos', function () {
    $raw = tjmtCertRaw(['grau' => 1, 'tipo' => 'eleitoral', 'veredito' => 'POSITIVA', 'numero' => '26743387',
        'validade_dias' => 30, 'validade_uteis' => true, 'quantidade_processos' => 1]);

    $b = (new TjmtCertidaoFonte('eleitoral', 1))->normalizar($raw)['certidao_tjmt_eleitoral_1g'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['nada_consta'])->toBeFalse()
        ->and($b['quantidade_processos'])->toBe(1)
        ->and($b['mensagem'])->toContain('(1 processo)');
});

it('falha do provider vira INDISPONIVEL com a mensagem da origem', function (string $status) {
    $b = (new TjmtCertidaoFonte('civel', 1))->normalizar(['errors' => ['O TJMT pede um pedido na Central de Distribuição.']], $status)['certidao_tjmt_civel'];

    expect($b['status'])->toBe('INDISPONIVEL')->and($b['mensagem'])->toContain('Central de Distribuição');
})->with(['fatal', 'retry', 'nao_aplicavel']);

it('custo vem da tabela de preços com R$ 1,00 de padrão', function () {
    config(['consultas.fontes.certidao_tjmt_civel_2g' => 1.00]);

    expect((new TjmtCertidaoFonte('civel', 2))->custoCreditos())->toBe(1.0);
});

it('as ressalvas que mudam a leitura viajam no chip, com o complemento da lacuna', function () {
    expect(\App\Support\RessalvaDeLeitura::itens('certidao_tjmt_civel'))->toBe([[
        'texto' => 'Só processos cíveis em andamento em que a pessoa é ré: arquivados e ações em que ela é autora não entram.',
        'complemento' => 'tjmt_processos_primeiro_grau',
    ]])
        ->and(\App\Support\RessalvaDeLeitura::de('certidao_tjmt_criminal_2g'))->toBe(['Só o 2º grau do TJMT, nos últimos 20 anos.']);
});
