<?php

use App\Services\Consultas\Dto\CndtClasse;
use App\Services\Consultas\Dto\CndtResultadoV1;

/**
 * `CndtResultadoV1` é o contrato de saída TIPADO da fonte `cndt` no ramo `rpa_cndt`
 * (F4 — `docs/provedores/tst/cndt-tst.md` §6.5 / `contrato-fonte-comercial.md`).
 *
 * O que se prende:
 *  - as 3 classes legais da CNDT e o que cada uma significa (regular? emitiu negativa?);
 *  - 🔴 campo não lido é `null`, NUNCA `0`/`''`/`false` por omissão;
 *  - `paraProvider()` ↔ `deProvider()` fecham o ciclo sem perder informação;
 *  - `projetarBloco()` devolve exatamente o bloco de `resultado_dados` de hoje (datas `d/m/Y`);
 *  - `paraArrayV1()` é a projeção canônica da API (datas ISO, versão explícita).
 */
it('CndtClasse: rótulo e regularidade das três classes legais', function () {
    expect(CndtClasse::NEGATIVA->rotulo())->toBe('Negativa')
        ->and(CndtClasse::NEGATIVA->regular())->toBeTrue()
        ->and(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA->rotulo())->toBe('Positiva com Efeitos de Negativa')
        ->and(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA->regular())->toBeTrue()
        ->and(CndtClasse::POSITIVA->rotulo())->toBe('Positiva')
        ->and(CndtClasse::POSITIVA->regular())->toBeFalse();
});

it('CndtClasse::deRotulo() aceita a grafia que o container emite', function () {
    expect(CndtClasse::deRotulo('Negativa'))->toBe(CndtClasse::NEGATIVA)
        ->and(CndtClasse::deRotulo('Positiva com Efeitos de Negativa'))->toBe(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA)
        ->and(CndtClasse::deRotulo('Positiva'))->toBe(CndtClasse::POSITIVA)
        ->and(CndtClasse::deRotulo('qualquer outra coisa'))->toBeNull();
});

it('CndtClasse::mensagemPadrao() dá a frase legal de cada desfecho', function () {
    expect(CndtClasse::NEGATIVA->mensagemPadrao())->toBe('Certidão Negativa de Débitos Trabalhistas emitida.')
        ->and(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA->mensagemPadrao())->toContain('Efeitos de Negativa')
        ->and(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA->mensagemPadrao())->toContain('exigibilidade suspensa')
        ->and(CndtClasse::POSITIVA->mensagemPadrao())->toBe('Certidão Positiva de Débitos Trabalhistas.');
});

it('só a NEGATIVA "conseguiu emitir certidão negativa"', function () {
    expect(CndtResultadoV1::de(CndtClasse::NEGATIVA)->conseguiuEmitirNegativa)->toBeTrue()
        ->and(CndtResultadoV1::de(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA)->conseguiuEmitirNegativa)->toBeFalse()
        ->and(CndtResultadoV1::de(CndtClasse::POSITIVA)->conseguiuEmitirNegativa)->toBeFalse();
});

it('campo não lido é null, nunca 0 nem string vazia', function () {
    $r = CndtResultadoV1::de(CndtClasse::NEGATIVA);

    expect($r->certidaoCodigo)->toBeNull()
        ->and($r->emissaoData)->toBeNull()
        ->and($r->dataValidade)->toBeNull()
        ->and($r->mensagem)->toBeNull()
        ->and($r->arquivoComprovante)->toBeNull();
});

it('paraProvider() emite o data[0] no shape InfoSimples-compatível, datas em d/m/Y', function () {
    $data0 = CndtResultadoV1::de(
        CndtClasse::NEGATIVA,
        certidaoCodigo: '73869460/2026',
        emissaoData: '2026-09-01',
        dataValidade: '2027-02-28',
        mensagem: 'Certidão Negativa de Débitos Trabalhistas emitida.',
        arquivoComprovante: 'rpa/cndt/x.pdf',
    )->paraProvider();

    expect($data0['tipo'])->toBe('Negativa')
        ->and($data0['conseguiu_emitir_certidao_negativa'])->toBeTrue()
        ->and($data0['certidao_codigo'])->toBe('73869460/2026')
        ->and($data0['numero_certidao'])->toBe('73869460/2026')
        ->and($data0['emissao_data'])->toBe('01/09/2026')
        ->and($data0['validade_data'])->toBe('28/02/2027')
        ->and($data0['mensagem'])->toBe('Certidão Negativa de Débitos Trabalhistas emitida.')
        ->and($data0['arquivo_rpa'])->toBe('rpa/cndt/x.pdf');
});

it('deProvider() reidrata o DTO a partir do data[0] (datas voltam a ISO)', function () {
    $data0 = CndtResultadoV1::de(
        CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA,
        certidaoCodigo: '9/2026',
        emissaoData: '2026-09-01',
        dataValidade: '2027-02-28',
    )->paraProvider();

    $r = CndtResultadoV1::deProvider($data0);

    expect($r->classe)->toBe(CndtClasse::POSITIVA_COM_EFEITO_NEGATIVA)
        ->and($r->regular)->toBeTrue()
        ->and($r->conseguiuEmitirNegativa)->toBeFalse()
        ->and($r->certidaoCodigo)->toBe('9/2026')
        ->and($r->emissaoData)->toBe('2026-09-01')
        ->and($r->dataValidade)->toBe('2027-02-28');
});

it('deProvider() com data[0] vazio/sem classe legível devolve null', function () {
    expect(CndtResultadoV1::deProvider([]))->toBeNull()
        ->and(CndtResultadoV1::deProvider(['tipo' => 'coisa estranha']))->toBeNull();
});

it('projetarBloco() devolve o bloco de resultado_dados com datas d/m/Y e status = rótulo da classe', function () {
    $bloco = CndtResultadoV1::de(
        CndtClasse::NEGATIVA,
        certidaoCodigo: '1/2026',
        emissaoData: '2026-09-01',
        dataValidade: '2027-02-28',
        mensagem: 'm',
    )->projetarBloco();

    expect($bloco)->toBe([
        'status' => 'Negativa',
        'certidao_codigo' => '1/2026',
        'emissao_data' => '01/09/2026',
        'data_validade' => '28/02/2027',
        'conseguiu_emitir' => true,
        'mensagem' => 'm',
    ]);
});

it('paraArrayV1() é a projeção canônica da API: datas ISO, classe como string, versão explícita', function () {
    $v1 = CndtResultadoV1::de(
        CndtClasse::POSITIVA,
        certidaoCodigo: '1/2026',
        emissaoData: '2026-09-01',
        dataValidade: '2027-02-28',
        mensagem: 'Certidão Positiva de Débitos Trabalhistas.',
        arquivoComprovante: 'rpa/cndt/x.pdf',
    )->paraArrayV1();

    expect($v1)->toBe([
        'versao' => 'v1',
        'classe' => 'POSITIVA',
        'regular' => false,
        'conseguiu_emitir_negativa' => false,
        'certidao_codigo' => '1/2026',
        'emissao_data' => '2026-09-01',
        'data_validade' => '2027-02-28',
        'mensagem' => 'Certidão Positiva de Débitos Trabalhistas.',
        'arquivo_comprovante' => 'rpa/cndt/x.pdf',
    ]);
});
