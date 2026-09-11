<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoMpspCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoMpspCriminalFonte;
use App\Services\Consultas\Providers\RpaMpspProvider;
use App\Services\Rpa\RpaClient;

/**
 * Certidão cível do MPSP por robô próprio. Contrato medido em 2026-09-09 contra o portal real —
 * PDF de 49.791 bytes entregue para o CNPJ `63112970000107`.
 */
beforeEach(function () {
    config()->set('rpa.token', 'test-token');
    config()->set('rpa.mpsp.captcha.sitekey', '6LcvVqcUAAAAAPEDFST6zv6VZGc1-8eHBWDniWx8');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_mpsp_civel']);
});

it('sem sitekey a fonte não fica pronta — o robô sairia e o formulário não submeteria', function () {
    expect((new CertidaoMpspCivelFonte)->pronta())->toBeTrue();

    config()->set('rpa.mpsp.captcha.sitekey', '');
    expect((new CertidaoMpspCivelFonte)->pronta())->toBeFalse();
});

it('exige nome, porque a origem recusa o pedido sem ele', function () {
    $fonte = new CertidaoMpspCivelFonte;

    expect($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'nome' => 'ACME LTDA']))->toBeTrue()
        ->and($fonte->motivoIndisponivel([]))->toContain('Nada foi cobrado');
});

it('o tipo de pessoa sai do DOCUMENTO, não de um campo à parte', function () {
    $fonte = new CertidaoMpspCivelFonte;

    // O formulário do MPSP troca os campos entre PF e PJ (`txtNome`/`txtCpf` contra
    // `txtRazaoSocial`/`txtCnpj`), então errar aqui pede a certidão do tipo errado.
    expect($fonte->params(['documento' => '63112970000107', 'nome' => 'ACME LTDA'])['tipo_pessoa'])->toBe('PJ')
        ->and($fonte->params(['documento' => '08403652178', 'nome' => 'FULANO'])['tipo_pessoa'])->toBe('PF')
        ->and($fonte->params(['documento' => '63112970000107', 'nome' => 'ACME'])['tipo_certidao'])->toBe('Civil');
});

it('o veredito sai do TEXTO do PDF — frase REAL da certidão emitida', function () {
    // Texto medido em 2026-09-09 pelo `pdftotext` sobre a certidão real (49.791 bytes).
    $texto = 'O Ministério Público do Estado de São Paulo CERTIFICA a pedido da parte interessada e '
        .'após a realização de pesquisa nos registros eletrônicos de procedimentos extrajudiciais em '
        .'trâmite nesta instituição, em curso ou arquivados, que NADA CONSTA contra: F. D. D. '
        .'SERVICOS LTDA , CNPJ 63.112.970/0001-07. ... A sua autenticidade poderá ser verificada por '
        .'qualquer interessado no endereço http://www.mpsp.mp.br/, até 30 dias de sua expedição';

    $bloco = (new CertidaoMpspCivelFonte)->normalizar([
        'codigo_validacao' => '712d9f1d-607e-481e-8d0c-dfd27aa1278f',
        'emitida_em' => '2026-09-09T01:32:42.663727-03:00',
        'nome' => 'F. D. D. SERVICOS LTDA',
        'arquivo_rpa' => 'rpa/mpsp/mpsp-civil-63112970000107-1757.pdf',
        'texto' => $texto,
    ])['certidao_mpsp_civel'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('712d9f1d-607e-481e-8d0c-dfd27aa1278f')
        ->and($bloco['emissao_data'])->toBe('2026-09-09')
        // 🔴 Validade LIDA na frase ("até 30 dias de sua expedição"), não hardcodada: se o MPSP
        // mudar o prazo por resolução, a certidão nova já traz o número novo.
        ->and($bloco['data_validade'])->toBe('2026-10-09')
        // Veredito lido: nada a explicar ao cliente.
        ->and($bloco['mensagem'])->toBeNull();
});

it('sem texto legível NÃO inventa veredito — entrega o documento e admite', function () {
    // O `pdftotext` pode falhar (PDF corrompido, binário ausente). O documento já foi emitido e
    // pago: derrubar seria pior. INDETERMINADO com a instrução de abrir o PDF é o honesto.
    $bloco = (new CertidaoMpspCivelFonte)->normalizar([
        'codigo_validacao' => 'abc',
        'emitida_em' => '2026-09-09T01:32:42-03:00',
        'arquivo_rpa' => 'rpa/mpsp/x.pdf',
        'texto' => '',
    ])['certidao_mpsp_civel'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['data_validade'])->toBeNull()
        ->and($bloco['mensagem'])->toContain('Abra o PDF');
});

it('certidão POSITIVA é acusada — "NADA CONSTA" contém "CONSTA", e a ordem importa', function () {
    $bloco = (new CertidaoMpspCivelFonte)->normalizar([
        'emitida_em' => '2026-09-09T01:32:42-03:00',
        'arquivo_rpa' => 'rpa/mpsp/x.pdf',
        'texto' => 'CERTIFICA que CONSTA procedimento extrajudicial em trâmite contra: ACME LTDA',
    ])['certidao_mpsp_civel'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse();
});

it('não registra certidão sem arquivo — alerta não conta prazo de documento que não existe', function () {
    $fonte = new CertidaoMpspCivelFonte;

    expect($fonte->blocoCertidao(['status' => 'INDETERMINADO', 'arquivo_path' => null]))->toBe([])
        ->and($fonte->blocoCertidao(['status' => 'INDETERMINADO', 'arquivo_path' => 'comprovantes/1/x.pdf']))
        ->toHaveKey('comprovante_arquivo');
});

it('o provider recusa entrada incompleta ANTES de gastar captcha', function () {
    $provider = new RpaMpspProvider(new RpaClient);

    // Sem nome a origem devolveria erro de preenchimento — depois de já termos pago o solver.
    $r = $provider->consultar('mpsp/certidao-civel', ['documento' => '63112970000107']);

    expect($r->status)->toBe('fatal')
        ->and($r->raw['codigo'])->toBe('ENTRADA_INCOMPLETA');
});

it('a criminal crava `Criminal` e o operador + não deixa a mãe sobrescrever', function () {
    $alvo = ['documento' => '63112970000107', 'nome' => 'ACME LTDA'];

    // 🔴 Invertida a ordem do `+`, o `Civil` da mãe venceria e o card criminal emitiria a certidão
    // CÍVEL — sem erro nenhum aparecer. O corpo dos dois PDFs é idêntico: só o cabeçalho distingue
    // (`CAOCRIM` contra `CAO CÍVEL E TUTELA COLETIVA`), então nem o veredito denunciaria a troca.
    expect((new CertidaoMpspCriminalFonte)->params($alvo)['tipo_certidao'])->toBe('Criminal')
        ->and((new CertidaoMpspCivelFonte)->params($alvo)['tipo_certidao'])->toBe('Civil')
        ->and((new CertidaoMpspCriminalFonte)->chave())->toBe('certidao_mpsp_criminal')
        ->and((new CertidaoMpspCriminalFonte)->fornece())->toBe(['certidao_mpsp_criminal']);
});

it('a criminal herda a leitura de veredito e validade da irmã', function () {
    // Os helpers da mãe são `protected` de propósito: a filha reusa o comportamento inteiro em vez
    // de manter uma segunda cópia da regra de veredito.
    $bloco = (new CertidaoMpspCriminalFonte)->normalizar([
        'codigo_validacao' => 'abc-123',
        'emitida_em' => '2026-09-09T04:24:00-03:00',
        'arquivo_rpa' => 'rpa/mpsp/mpsp-criminal-x.pdf',
        'texto' => 'CAOCRIM ... que NADA CONSTA contra: F. D. D. SERVICOS LTDA ... '
            .'até 30 dias de sua expedição',
    ])['certidao_mpsp_criminal'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['data_validade'])->toBe('2026-10-09');
});
