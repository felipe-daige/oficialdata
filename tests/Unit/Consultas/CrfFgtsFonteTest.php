<?php

use App\Services\Consultas\Fontes\CrfFgtsFonte;

it('expõe metadados da fonte CRF FGTS', function () {
    $f = new CrfFgtsFonte;
    expect($f->chave())->toBe('crf_fgts');
    expect($f->provider())->toBe('infosimples');
    expect($f->slug())->toBe('caixa/regularidade');
    expect($f->fornece())->toBe(['crf_fgts']);
    expect($f->custoCreditos())->toBeGreaterThan(0);
});

it('normaliza sucesso (situacao→status, numero_certificado→codigo) e 611→INDETERMINADO', function () {
    $f = new CrfFgtsFonte;
    $ok = $f->normalizar(['data' => [[
        'situacao' => 'Regular', 'numero_certificado' => 'FGTS999',
        'validade_data' => '15/07/2026', 'conseguiu_emitir_certidao_negativa' => true,
    ]]], 'sucesso');
    expect($ok['crf_fgts']['status'])->toBe('Regular');
    expect($ok['crf_fgts']['certidao_codigo'])->toBe('FGTS999');
    expect($ok['crf_fgts']['data_validade'])->toBe('15/07/2026');

    $ind = $f->normalizar(['code' => 611, 'errors' => ['indisponível']], 'indeterminado');
    expect($ind['crf_fgts']['status'])->toBe('INDETERMINADO');
    expect($ind['crf_fgts']['mensagem'])->toContain('indisponível');
});

/**
 * Lote 450 (2026-08-28, user 553, CPF empregador): a CAIXA RESPONDEU — o comprovante arquivado
 * traz "Situação de Regularidade do Empregador" com inscrição, nome e veredito —, mas o
 * certificado não foi gerado e o `aceita_resultado_parcial` (default "0") transformou o parcial
 * em 620. O bloco dizia só "INDETERMINADO" + jargão do provedor, enquanto o PDF anexado ao mesmo
 * resultado mostrava a resposta real. Preservar o veredito lido é o mínimo; o canônico segue
 * INDETERMINADO porque nenhum CRF foi emitido.
 */
it('preserva o veredito da CAIXA quando o 620 é resultado parcial (situação lida, CRF não emitido)', function () {
    $f = new CrfFgtsFonte;

    $bloco = $f->normalizar([
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta. Leia-o para saber mais.',
        'errors' => ['A empresa abaixo identificada está REGULAR na Procuradoria-Geral da Fazenda Nacional - PGFN. Constam impedimentos na CAIXA para a comprovação da regularidade do empregador no FGTS. Para mais informações, clique aqui https://conectividadesocialv2.caixa.gov.br.'],
        'site_receipts' => ['https://exemplo/comprovante.html'],
    ], 'erro_participante');

    $d = $bloco['crf_fgts'];

    expect($d['status'])->toBe('INDETERMINADO');
    expect($d['situacao_pgfn'])->toBe('Regular');
    expect($d['situacao_fgts'])->toBe('Impedimentos na CAIXA');
    expect($d['mensagem'])->toContain('impedimentos na CAIXA');
    expect($d['mensagem'])->not->toContain('O site ou aplicativo de origem');
    expect($d['comprovante'])->toBe('https://exemplo/comprovante.html');
});

it('lê IRREGULAR na PGFN sem confundir com REGULAR', function () {
    $bloco = (new CrfFgtsFonte)->normalizar([
        'code' => 620,
        'errors' => ['A empresa abaixo identificada está IRREGULAR na Procuradoria-Geral da Fazenda Nacional - PGFN. Constam impedimentos na CAIXA para a comprovação da regularidade do empregador no FGTS.'],
    ], 'erro_participante');

    expect($bloco['crf_fgts']['situacao_pgfn'])->toBe('Irregular');
});

/** Um `620` que não é o "sem empregador" nem traz a PGFN segue sem veredito inventado. */
it('mantém como INDETERMINADO puro o 620 que não é sem empregador nem traz a PGFN', function () {
    $bloco = (new CrfFgtsFonte)->normalizar([
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta. Leia-o para saber mais.',
        'errors' => ['Outro erro qualquer da CAIXA.'],
    ], 'erro_participante');

    $d = $bloco['crf_fgts'];

    expect($d['status'])->toBe('INDETERMINADO');
    expect($d)->not->toHaveKey('situacao_pgfn');
    expect($d)->not->toHaveKey('situacao_fgts');
    expect($d['mensagem'])->toContain('Outro erro qualquer da CAIXA');
});

/**
 * Lote 748 (2026-09-24, CPF que não é empregador): a CAIXA devolveu o `620` "Não foi possível
 * verificar a regularidade" mandando "tentar mais tarde". Desde 2026-10-15 (decisão do dono) é
 * resposta cobrada: a CAIXA respondeu sobre o alvo — não há inscrição de empregador. Sai como
 * "Sem registro", o mesmo desfecho neutro do CTF do IBAMA, e não pede estorno.
 */
it('cobra o 620 sem inscrição de empregador como Sem registro, sem estorno', function () {
    $raw = [
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta. Leia-o para saber mais.',
        'errors' => ['Não foi possível verificar a regularidade junto à CAIXA. Solicitamos tentar mais tarde. Caso persista solicitamos comparecer a uma das Agências da CAIXA para obter esclarecimentos adicionais.'],
    ];

    expect((new CrfFgtsFonte)->blocoDedupReembolsavel($raw))->toBeNull();

    $d = (new CrfFgtsFonte)->normalizar($raw, 'erro_participante')['crf_fgts'];

    expect($d['status'])->toBe('SEM_REGISTRO')
        ->and($d['conseguiu_emitir'])->toBeFalse()
        ->and($d['mensagem'])->toContain('inscrição de empregador')
        ->and($d['mensagem'])->not->toContain('estornado')
        ->and($d['mensagem'])->not->toContain('tentar mais tarde')
        ->and($d['mensagem_origem'])->toContain('Não foi possível verificar a regularidade')
        ->and(\App\Support\CertidaoBadge::classificar($d)['label'])->toBe('Sem registro');
});

/** O 620 do lote 450 LEU a situação da PGFN: entregou dado, continua cobrado. */
it('não estorna o 620 que traz a situação lida na PGFN', function () {
    expect((new CrfFgtsFonte)->blocoDedupReembolsavel([
        'code' => 620,
        'errors' => ['A empresa abaixo identificada está REGULAR na Procuradoria-Geral da Fazenda Nacional - PGFN. Constam impedimentos na CAIXA para a comprovação da regularidade do empregador no FGTS.'],
    ]))->toBeNull();

    expect((new CrfFgtsFonte)->blocoDedupReembolsavel([
        'code' => 620,
        'errors' => ['Outro erro qualquer da CAIXA.'],
    ]))->toBeNull();
});
