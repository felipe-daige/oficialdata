<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTcuFonte;
use App\Services\Consultas\Fontes\Advocacia\TcuCniInabilitadoFonte;
use App\Services\Consultas\Fontes\Advocacia\TcuCniInidoneoFonte;

/**
 * Flip STAGED das 3 fontes do TCU para `TcuCertidoesProvider` (API pública sem autenticação),
 * no lugar da revenda InfoSimples. Mesmo padrão do Portal da Transparência
 * (`PortalTransparenciaFonteNativaTest`): `chave`/`slug`/`custoCreditos` não mudam.
 */
beforeEach(function () {
    config([
        'consultas.certidao_tcu_provider' => 'infosimples',
        'consultas.tcu_cni_inidoneo_provider' => 'infosimples',
        'consultas.tcu_cni_inabilitado_provider' => 'infosimples',
        'consultas.providers.tcu_certidoes.base_url_certidoes' => 'https://certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes',
        'consultas.providers.tcu_certidoes.base_url_cni' => 'https://certidoes.apps.tcu.gov.br/api/publico',
    ]);
});

it('certidao_tcu: provider() segue o flip', function () {
    expect((new CertidaoTcuFonte)->provider())->toBe('infosimples');
    config(['consultas.certidao_tcu_provider' => 'tcu_certidoes']);
    expect((new CertidaoTcuFonte)->provider())->toBe('tcu_certidoes');
});

it('certidao_tcu: pronta() no ramo nativo não depende do gate InfoSimples', function () {
    config(['consultas.infosimples_ativo' => false]);
    config(['consultas.certidao_tcu_provider' => 'tcu_certidoes']);
    expect((new CertidaoTcuFonte)->pronta())->toBeTrue();
});

it('tcu_cni_inidoneo e tcu_cni_inabilitado seguem o flip por chave própria, independentes', function () {
    config(['consultas.tcu_cni_inidoneo_provider' => 'tcu_certidoes']);

    expect((new TcuCniInidoneoFonte)->provider())->toBe('tcu_certidoes');
    expect((new TcuCniInabilitadoFonte)->provider())->toBe('infosimples'); // não mexeu nesta chave
});

it('tcu_cni_*: pronta() no ramo nativo não depende do gate InfoSimples, mas ainda exige validadaParaPublico()', function () {
    // Corrigido em 2026-09-05: a primeira versão só checava `base_url_cni`, e as 2 fontes viravam
    // `pronta()=true` incondicionalmente assim que o flip ligava — quebrando testes de catálogo
    // que fixam lista exata (`CatalogoFontesAvulsasTest`), porque o gate de LANÇAMENTO deixava de
    // valer. `certidao_tcu` é diferente por natureza (nunca teve esse gate nem na revenda) e segue
    // sem ele — só `TcuCniFonteBase` (que já exigia o gate na revenda) precisava da correção.
    config([
        'consultas.infosimples_ativo' => false,
        'consultas.tcu_cni_inidoneo_provider' => 'tcu_certidoes',
        'advocacia.fontes_publicas_liberadas' => [],
    ]);
    expect((new TcuCniInidoneoFonte)->pronta())->toBeFalse();

    config(['advocacia.fontes_publicas_liberadas' => ['tcu_cni_inidoneo']]);
    expect((new TcuCniInidoneoFonte)->pronta())->toBeTrue();
});

it('certidao_tcu nativo: normalizar() classifica as 4 bases limpas como Negativa', function () {
    config(['consultas.certidao_tcu_provider' => 'tcu_certidoes']);

    $envelope = ['data' => [[
        'certidoes' => [
            ['emissor' => 'TCU', 'descricao' => 'Licitantes Inidôneos', 'resultado_consulta' => 'NADA CONSTA', 'observacao' => null, 'certidao_orgao_original_url' => 'https://x'],
            ['emissor' => 'CNJ', 'descricao' => 'CNIA', 'resultado_consulta' => 'NADA CONSTA', 'observacao' => null, 'certidao_orgao_original_url' => 'http://y'],
            ['emissor' => 'Portal da Transparência', 'descricao' => 'CEIS', 'resultado_consulta' => 'NADA CONSTA', 'observacao' => null, 'certidao_orgao_original_url' => 'http://z'],
            ['emissor' => 'Portal da Transparência', 'descricao' => 'CNEP', 'resultado_consulta' => 'NADA CONSTA', 'observacao' => null, 'certidao_orgao_original_url' => 'http://w'],
        ],
    ]]];

    $bloco = (new CertidaoTcuFonte)->normalizar($envelope, 'sucesso')['certidao_tcu'];

    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['total_bases'])->toBe(4);
    expect($bloco['bases_com_apontamento'])->toBe([]);
});

it('certidao_tcu nativo: uma base com apontamento vira Positiva', function () {
    config(['consultas.certidao_tcu_provider' => 'tcu_certidoes']);

    $envelope = ['data' => [[
        'certidoes' => [
            ['emissor' => 'TCU', 'descricao' => 'Licitantes Inidôneos', 'resultado_consulta' => 'CONSTAM REGISTROS', 'observacao' => 'Data da Decisão: 19/08/2015', 'certidao_orgao_original_url' => 'https://x'],
            ['emissor' => 'CNJ', 'descricao' => 'CNIA', 'resultado_consulta' => 'NADA CONSTA', 'observacao' => null, 'certidao_orgao_original_url' => 'http://y'],
        ],
    ]]];

    $bloco = (new CertidaoTcuFonte)->normalizar($envelope, 'sucesso')['certidao_tcu'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['bases_com_apontamento'])->toBe(['Licitantes Inidôneos']);
});

it('tcu_cni_inidoneo nativo: normalizar() sem processos vira Negativa', function () {
    config(['consultas.tcu_cni_inidoneo_provider' => 'tcu_certidoes']);

    $envelope = ['data' => [[
        'conseguiu_emitir_certidao_negativa' => true,
        'normalizado_cpf_cnpj' => '07405573000144',
        'processos' => [],
    ]]];

    $bloco = (new TcuCniInidoneoFonte)->normalizar($envelope, 'sucesso')['tcu_cni_inidoneo'];

    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['total_processos'])->toBe(0);
});

it('tcu_cni_inidoneo nativo: com processo vira Positiva com o processo mapeado', function () {
    config(['consultas.tcu_cni_inidoneo_provider' => 'tcu_certidoes']);

    $envelope = ['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'nome' => 'ALVO LTDA',
        'normalizado_cpf_cnpj' => '07405573000144',
        'processos' => [['processo' => '007.720/2012-2', 'acordao' => '2099/2015-PL', 'entrada_cadastro' => '2021-09-30', 'saida_cadastro' => '2026-09-30']],
    ]]];

    $bloco = (new TcuCniInidoneoFonte)->normalizar($envelope, 'sucesso')['tcu_cni_inidoneo'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['total_processos'])->toBe(1);
    expect($bloco['processos'][0]['processo'])->toBe('007.720/2012-2');
});

/**
 * As 3 fontes do TCU não têm `site_receipt` — a origem nativa devolve JSON, sem certidão em PDF
 * (o campo `certidaoPDF` chegou `null` em todo teste ao vivo). Sem `FonteSemComprovanteDaOrigem`,
 * um desfecho Positivo saía sem NENHUM documento arquivado — mesmo defeito que já aconteceu e foi
 * corrigido no Portal da Transparência (CEIS/CNEP/CEPIM/leniência, lote 565).
 */
it('as 3 fontes do TCU implementam FonteSemComprovanteDaOrigem', function () {
    expect(new CertidaoTcuFonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem::class);
    expect(new TcuCniInidoneoFonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem::class);
    expect(new TcuCniInabilitadoFonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem::class);
});

it('certidao_tcu: bloco carrega "registros" = bases_consultadas, pra tabela do comprovante ter linha', function () {
    $envelope = ['data' => [[
        'certidoes' => [
            ['emissor' => 'TCU', 'descricao' => 'Licitantes Inidôneos', 'resultado_consulta' => 'CONSTAM REGISTROS', 'observacao' => 'Data da Decisão: 19/08/2015', 'certidao_orgao_original_url' => 'https://x'],
        ],
    ]]];

    $bloco = (new CertidaoTcuFonte)->normalizar($envelope, 'sucesso')['certidao_tcu'];

    expect($bloco['registros'])->toBe($bloco['bases_consultadas']);
    expect((new CertidaoTcuFonte)->colunasComprovante())->toHaveKeys(['emissor', 'descricao', 'resultado_consulta', 'observacao']);
});

it('tcu_cni_inidoneo: bloco carrega "registros" = processos, pra tabela do comprovante ter linha', function () {
    $envelope = ['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'processos' => [['processo' => '007.720/2012-2', 'acordao' => '2099/2015-PL', 'entrada_cadastro' => '2021-09-30', 'saida_cadastro' => '2026-09-30']],
    ]]];

    $bloco = (new TcuCniInidoneoFonte)->normalizar($envelope, 'sucesso')['tcu_cni_inidoneo'];

    expect($bloco['registros'])->toBe($bloco['processos']);
    expect((new TcuCniInidoneoFonte)->colunasComprovante())->toHaveKeys(['processo', 'acordao', 'entrada_cadastro', 'saida_cadastro']);
});
