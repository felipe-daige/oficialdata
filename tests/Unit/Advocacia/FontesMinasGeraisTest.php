<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CivelFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;
use App\Services\Consultas\Fontes\Advocacia\SefazMgCadinFonte;
use App\Services\Consultas\Fontes\Advocacia\SefazMgProtestoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmgProcessosFonte;

/**
 * As 5 fontes de MINAS GERAIS. Contratos colados do painel em 2026-08-23 — nenhuma smokada ainda,
 * então estes testes travam o que se SABE do contrato, não o que se mediu.
 *
 * O fio que liga todas: Minas era o buraco do catálogo. A certidão unificada da Justiça Federal
 * declara MG como região FORA, e o provedor não tem certidão cível/criminal ESTADUAL de MG.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', [
        'certidao_trf6_civel', 'certidao_trf6_criminal',
        'tjmg_processos', 'sefaz_mg_cadin', 'sefaz_mg_protesto',
    ]);
});

it('TRF6 cobre exatamente a região que a certidão unificada declara de fora', function () {
    $cobertura = CertidaoTrfFonte::coberturaPorRegiao();

    // 🔴 Se algum dia a unificada passar a cobrir o TRF6, este teste vira o aviso de que as duas
    // fontes do TRF6 viraram redundantes — e de que a vitrine está prometendo MG duas vezes.
    expect($cobertura['TRF6']['coberta'])->toBeFalse()
        ->and(collect($cobertura['TRF6']['ufs'])->pluck('sigla')->all())->toBe(['MG']);
});

it('cível e criminal do TRF6 são duas fontes porque tipo_certidao é escalar', function () {
    $civel = new CertidaoTrf6CivelFonte;
    $criminal = new CertidaoTrf6CriminalFonte;

    $alvo = ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ'];

    // Mesmo slug, mesma origem — o que muda é o tipo, e cada tipo é uma chamada paga.
    expect($civel->slug())->toBe('tribunal/trf6/certidao')
        ->and($criminal->slug())->toBe($civel->slug())
        ->and($civel->params($alvo)['tipo_certidao'])->toBe('CIVEL')
        ->and($criminal->params($alvo)['tipo_certidao'])->toBe('CRIMINAL');

    // Grafia EXATA da origem: sem acento e em caixa alta. Um `Cível` aqui vira 606 billable.
    expect($civel->params($alvo)['tipo_certidao'])->toBe(mb_strtoupper($civel->params($alvo)['tipo_certidao']));
});

it('TRF6 manda documento direto, com órgão e filiais explícitos', function () {
    $params = (new CertidaoTrf6CivelFonte)->params(['documento' => '02558157000162', 'tipo_pessoa' => 'PJ']);

    expect($params['cnpj'])->toBe('02558157000162')
        // Defaults do provedor escritos à mão: depender de default silencioso de origem é como a
        // abrangência muda sem ninguém perceber.
        ->and($params['orgao'])->toBe('1_2_GRAU')
        // Matriz E filiais: em due diligence de PJ, "nada consta" que ignora filial não vale nada.
        ->and($params['considera_filiais'])->toBe('1');

    // Ao contrário do TRF3 (que recusa documento + nome juntos, 607), aqui não se manda nome.
    expect($params)->not->toHaveKey('nome')->not->toHaveKey('razao_social');
});

it('TRF6 lê o veredito e a data sem a hora, e não inventa validade', function () {
    $raw = ['data' => [[
        'certidao_codigo' => '111111',
        'certidao_codigo_com_ano' => '11111111/2023',
        'codigo_validacao' => '11111111111111111111111111111111',
        'conseguiu_emitir_certidao_negativa' => true,
        'cpf_cnpj' => '12.345.678/9012-34',
        'normalizado_cpf_cnpj' => '12345678901234',
        'emissao_datahora' => '11/11/2023 11:11:11',
        'nome' => 'Exemplo de Nome',
        'mensagem' => 'Exemplo de mensagem',
        'site_receipt' => 'https://exemplo/certidao.pdf',
    ]]];

    $bloco = (new CertidaoTrf6CivelFonte)->normalizar($raw)['certidao_trf6_civel'];

    expect($bloco['status'])->toBe('Negativa')
        // O código COM ano é o que o cidadão usa para validar no site do tribunal.
        ->and($bloco['certidao_codigo'])->toBe('11111111/2023')
        ->and($bloco['codigo_verificacao'])->toBe('11111111111111111111111111111111')
        // A origem devolve `dd/mm/aaaa HH:MM:SS`; o card mostra a data.
        ->and($bloco['emissao_data'])->toBe('11/11/2023')
        ->and($bloco['comprovante'])->toBe('https://exemplo/certidao.pdf')
        // 🔴 O contrato NÃO publica validade. Inventar fallback aqui é o bug que deixou a CND de
        // Belo Horizonte fora dos alertas de vencimento — a regra de vigência é do CertidaoRegistro.
        ->and($bloco)->not->toHaveKey('data_validade');
});

it('TRF6 sem emissão vira Positiva, e é certidão com vigência', function () {
    $raw = ['data' => [['conseguiu_emitir_certidao_negativa' => false, 'mensagem' => 'Constam feitos']]];

    expect((new CertidaoTrf6CriminalFonte)->normalizar($raw)['certidao_trf6_criminal']['status'])->toBe('Positiva')
        // Certidão de verdade: entra em `certidoes` e nos alertas de prazo.
        ->and((new CertidaoTrf6CriminalFonte)->documentoComVigencia())->toBeTrue();
});

it('TJMG entrega processos, e é declarada como NÃO certidão', function () {
    $fonte = new TjmgProcessosFonte;

    $raw = ['data' => [[
        // 🔴 Lista de NÚMEROS soltos, não de objetos — como no TJSP 2º grau.
        'lista_processos' => ['11112022111111111111', '11112022222222222222'],
        'numero_processo' => '111111-11.1111.1.11.1111',
        'classe_judicial' => '[CÍVEL] PROCEDIMENTO COMUM CÍVEL (7)',
        'assunto' => 'DIREITO CIVIL (899)',
        'jurisdicao' => 'Elói Mendes',
        'orgao_julgador' => 'Vara Única da Comarca de Elói Mendes',
        'polo_ativo' => [['nome' => 'Fulano', 'cpf_cnpj' => '11111111111', 'oab' => null]],
    ]]];

    $bloco = $fonte->normalizar($raw)['tjmg_processos'];

    expect($bloco['total_registros'])->toBe(2)
        ->and($bloco['status'])->toBe('Positiva')
        // O escalar vira `processo`, não `descricao`: com `descricao` a coluna sairia rotulada
        // como texto solto na tabela do resultado.
        ->and($bloco['registros'][0])->toBe(['processo' => '11112022111111111111'])
        // O drill é de UM processo e o contrato não diz que é o primeiro da lista — por isso vive
        // separado, e nunca é apresentado como "o primeiro".
        ->and($bloco['processo_detalhado']['numero_processo'])->toBe('111111-11.1111.1.11.1111')
        ->and($bloco['processo_detalhado'])->not->toHaveKey('lista_processos');

    // 🔴 Relação processual NÃO é documento vigente — não entra em `certidoes` nem gera alerta.
    expect($fonte->documentoComVigencia())->toBeFalse();

    // O grupo `processual` é o que carrega o chip "Não é certidão" por toda a trilha de compra.
    // 🔴 Minas ficou SEM card processual por algumas horas em 2026-09-14: as cinco leituras pelo PJe
    // saíram do projeto e a paga `tjmg_processos` já estava fora da prateleira desde 2026-09-03. No
    // mesmo dia o eproc do TJMG entrou nos dois graus (`EprocTjmgTest`), e é ele o card de Minas.
    // A paga continua fora: ela lê o PJe, a porta que parava em 30 processos.
    expect(config('advocacia.grupos.processual.fontes'))
        ->toContain('tjmg_eproc_primeiro_grau')
        ->toContain('tjmg_eproc_segundo_grau')
        ->not->toContain('tjmg_processos')
        ->not->toContain('tjmg_pje_processos');
});

it('TJMG não se declara ao monitoramento, porque não consegue alimentá-lo', function () {
    // A origem devolve movimentação de UM processo por chamada. Implementar `FonteProcessual`
    // faria o TribunalRouter mandar o segmento 8.13 (MG) para uma fonte incapaz de entregar,
    // e o monitor de Minas nasceria quebrado em silêncio.
    expect(new TjmgProcessosFonte)->not->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteProcessual::class);
});

it('CADIN de MG conta o alvo limpo como nada consta, não como indeterminado', function () {
    // 🔴 Alvo limpo vem SEM `pta_relacionado`. Sem os sinais do bloco, `relacaoAusente()` acharia
    // que a origem não respondeu e devolveria INDETERMINADO — o cliente pagaria por um "não sei".
    $raw = ['data' => [[
        'consta_pendencia' => false,
        'nome_empresarial' => 'Exemplo',
        'data_emissao' => '11/11/2025',
        'mensagem' => 'Exemplo de mensagem',
    ]]];

    $bloco = (new SefazMgCadinFonte)->normalizar($raw)['sefaz_mg_cadin'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(0);
});

it('CADIN de MG lista os PTAs, que são escalares', function () {
    $raw = ['data' => [[
        'consta_pendencia' => true,
        'pta_relacionado' => ['00.000000000.00', '11.111111111.11'],
    ]]];

    $bloco = (new SefazMgCadinFonte)->normalizar($raw)['sefaz_mg_cadin'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['registros'][0])->toBe(['descricao' => '00.000000000.00']);
});

it('protesto de MG guarda a relação inteira e não atribui o drill ao conjunto', function () {
    $raw = ['data' => [[
        'lista_protestos' => [
            ['pta' => '12.345678910-12', 'tipo_tributo' => 'IPVA', 'responsabilidade' => 'X'],
            ['pta' => '99.999999999-99', 'tipo_tributo' => 'ICMS', 'responsabilidade' => 'Y'],
        ],
        // ⚠️ Pertence a UM protesto só — o primeiro, quando `pta` não é informado.
        'protesto_detalhes' => ['total' => 'R$ 4.467,15', 'normalizado_total' => 4467.15],
        'pta' => '12.345678910-12',
    ]]];

    $bloco = (new SefazMgProtestoFonte)->normalizar($raw)['sefaz_mg_protesto'];

    expect($bloco['total_registros'])->toBe(2)
        ->and($bloco['registros'][0])->toBe(['pta' => '12.345678910-12', 'tipo_tributo' => 'IPVA', 'responsabilidade' => 'X'])
        // O detalhe do primeiro NÃO vaza para o bloco: dizer que os 2 protestos valem R$ 4.467,15
        // seria atribuir ao conjunto o que a origem afirmou de um só.
        ->and($bloco)->not->toHaveKey('protesto_detalhes')
        ->and($bloco)->not->toHaveKey('normalizado_total');
});

it('as 5 fontes de MG aceitam PF e PJ e ficam atrás do gate público', function () {
    $fontes = [
        new CertidaoTrf6CivelFonte, new CertidaoTrf6CriminalFonte,
        new TjmgProcessosFonte, new SefazMgCadinFonte, new SefazMgProtestoFonte,
    ];

    foreach ($fontes as $fonte) {
        expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'], $fonte->chave())
            ->and($fonte->pronta())->toBeTrue($fonte->chave());
    }

    // Tirar do gate desliga a venda sem deploy — é a trava que segura fonte não smokada.
    config()->set('advocacia.fontes_publicas_liberadas', []);

    foreach ($fontes as $fonte) {
        expect($fonte->pronta())->toBeFalse($fonte->chave());
    }
});
