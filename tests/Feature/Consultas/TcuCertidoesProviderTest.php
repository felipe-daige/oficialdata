<?php

use App\Services\Consultas\Providers\TcuCertidoesProvider;
use Illuminate\Support\Facades\Http;

/**
 * `TcuCertidoesProvider` — caminho NATIVO das 3 fontes do TCU (certidão consolidada + CNI
 * inidôneo/inabilitado), no lugar da revenda InfoSimples. Origem PÚBLICA e SEM AUTENTICAÇÃO,
 * confirmada ao vivo em 2026-09-04:
 *
 *  - `certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes/{cnpj}` (GET) — certidão consolidada,
 *    devolve `certidoes[]` com `situacao` em `NADA_CONSTA`/`CONSTAM_REGISTROS`.
 *  - `certidoes.apps.tcu.gov.br/api/publico/responsaveis-{inidoneos,inabilitados}` (POST, corpo
 *    `{cnpj|cpf}`) — devolve lista de processos que batem com o documento (`[]` = nada consta).
 *
 * 🔴 Sem filtro válido, o endpoint de responsáveis devolve a LISTA NACIONAL INTEIRA (medido: corpo
 * `{}` devolveu milhares de registros). O provider NUNCA chama sem documento de 11/14 dígitos.
 */
beforeEach(function () {
    config([
        'consultas.providers.tcu_certidoes.base_url_certidoes' => 'https://certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes',
        'consultas.providers.tcu_certidoes.base_url_cni' => 'https://certidoes.apps.tcu.gov.br/api/publico',
        'consultas.providers.tcu_certidoes.timeout' => 30,
    ]);
});

// ---------------------------------------------------------------------------------------------
// certidao_tcu (consolidada)
// ---------------------------------------------------------------------------------------------

function certidaoTcuBruta(string $situacaoInidoneos = 'NADA_CONSTA'): array
{
    return [
        'certidaoPDF' => null,
        'certidoes' => [
            ['dataHoraEmissao' => '04/09/2026 22:40', 'descricao' => 'Licitantes Inidôneos', 'emissor' => 'TCU', 'linkConsultaManual' => 'https://certidoes.apps.tcu.gov.br/lista-inidoneos', 'observacao' => $situacaoInidoneos === 'NADA_CONSTA' ? null : 'Data da Decisão: 19/08/2015', 'situacao' => $situacaoInidoneos, 'tempoGeracao' => 26, 'tipo' => 'Inidôneos'],
            ['dataHoraEmissao' => '04/09/2026 22:40', 'descricao' => 'CNIA', 'emissor' => 'CNJ', 'linkConsultaManual' => 'http://cnj', 'observacao' => null, 'situacao' => 'NADA_CONSTA', 'tempoGeracao' => 100, 'tipo' => 'CNIA'],
            ['dataHoraEmissao' => '04/09/2026 22:40', 'descricao' => 'CEIS', 'emissor' => 'Portal da Transparência', 'linkConsultaManual' => 'http://pt/ceis', 'observacao' => null, 'situacao' => 'NADA_CONSTA', 'tempoGeracao' => 200, 'tipo' => 'CEIS'],
            ['dataHoraEmissao' => '04/09/2026 22:40', 'descricao' => 'CNEP', 'emissor' => 'Portal da Transparência', 'linkConsultaManual' => 'http://pt/cnep', 'observacao' => null, 'situacao' => 'NADA_CONSTA', 'tempoGeracao' => 130, 'tipo' => 'CNEP'],
        ],
        'cnpj' => '63.112.970/0001-07',
        'dataHoraGeracaoInMillis' => 1788572405520,
        'nomeFantasia' => 'AIVRA',
        'razaoSocial' => 'F. D. D. SERVICOS LTDA',
        'seCnpjEncontradoNaBaseTcu' => true,
        'uf' => null,
    ];
}

it('consolidada: todas as bases limpas traduz para resultado_consulta "NADA CONSTA"', function () {
    Http::fake(['*' => Http::response(certidaoTcuBruta(), 200)]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('sucesso');
    expect($r->billable)->toBeFalse(); // origem gratuita
    expect($r->price)->toBe(0.0);
    $certidoes = $r->raw['data'][0]['certidoes'];
    expect($certidoes)->toHaveCount(4);
    foreach ($certidoes as $c) {
        expect($c['resultado_consulta'])->toBe('NADA CONSTA');
    }
    expect($certidoes[0]['emissor'])->toBe('TCU');
    expect($certidoes[0]['descricao'])->toBe('Licitantes Inidôneos');
    expect($certidoes[0]['certidao_orgao_original_url'])->toBe('https://certidoes.apps.tcu.gov.br/lista-inidoneos');
});

it('consolidada: base com CONSTAM_REGISTROS traduz para "CONSTAM REGISTROS"', function () {
    Http::fake(['*' => Http::response(certidaoTcuBruta('CONSTAM_REGISTROS'), 200)]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '07405573000144']);

    expect($r->raw['data'][0]['certidoes'][0]['resultado_consulta'])->toBe('CONSTAM REGISTROS');
});

it('consolidada: CNPJ inválido → fatal, sem chamar a origem', function () {
    Http::fake();
    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '123']);

    expect($r->status)->toBe('fatal');
    expect($r->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('consolidada: HTTP não-200 → retry, não billable', function () {
    Http::fake(['*' => Http::response('erro', 500)]);
    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
});

it('consolidada: GET vai para o endpoint certo com o CNPJ na URL', function () {
    Http::fake(['*' => Http::response(certidaoTcuBruta(), 200)]);
    (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    Http::assertSent(fn ($req) => $req->url() === 'https://certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes/63112970000107'
        && $req->method() === 'GET');
});

// ---------------------------------------------------------------------------------------------
// tcu_cni_inidoneo / tcu_cni_inabilitado
// ---------------------------------------------------------------------------------------------

function itemCni(string $registro, string $tipo = 'CNPJ'): array
{
    return [
        'numeroProcessoFormatado' => '007.720/2012-2',
        'nome' => 'ALVO LTDA',
        'tipoRegistro' => $tipo,
        'numeroRegistro' => $registro,
        'municipio' => 'JUAZEIRO DO NORTE',
        'uf' => 'CE',
        'numeroAcordaoFormatado' => '2099/2015-PL',
        'dataAcordao' => '19/08/2015',
        'dataTransitoEmJulgado' => '30/09/2021',
        'dataFinalSancao' => '30/09/2026',
        'linkDeliberacoesProcesso' => 'https://contas.tcu.gov.br/x',
        'linkAcompanhamentoProcesso' => 'https://conecta-tcu.apps.tcu.gov.br/tvp/1',
        'codigoProcesso' => 48116934,
        'seProcessoGestao' => 'S',
    ];
}

it('CNI inidôneo: lista vazia → conseguiu_emitir_certidao_negativa true', function () {
    Http::fake(['*' => Http::response([], 200)]);
    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '63112970000107', 'tipo_relacao' => 1]);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['conseguiu_emitir_certidao_negativa'])->toBeTrue();
    expect($r->raw['data'][0]['processos'])->toBe([]);
    expect($r->raw['data'][0]['total_processos'] ?? 0)->toBe(0);
});

it('CNI inidôneo: processo encontrado vira conseguiu_emitir_certidao_negativa false com processos mapeados', function () {
    Http::fake(['*' => Http::response([itemCni('07.405.573/0001-44')], 200)]);
    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '07405573000144', 'tipo_relacao' => 1]);

    $data = $r->raw['data'][0];
    expect($data['conseguiu_emitir_certidao_negativa'])->toBeFalse();
    expect($data['nome'])->toBe('ALVO LTDA');
    expect($data['normalizado_cpf_cnpj'])->toBe('07405573000144');
    expect($data['processos'][0]['processo'])->toBe('007.720/2012-2');
    expect($data['processos'][0]['acordao'])->toBe('2099/2015-PL');
    expect($data['processos'][0]['entrada_cadastro'])->toBe('2021-09-30'); // ISO, de dataTransitoEmJulgado
    expect($data['processos'][0]['saida_cadastro'])->toBe('2026-09-30');  // ISO, de dataFinalSancao
});

it('CNI inabilitado: corpo POST leva a chave cpf, nunca cnpj', function () {
    Http::fake(['*' => Http::response([], 200)]);
    (new TcuCertidoesProvider)->consultar('tcu/cni', ['cpf' => '35935162172', 'tipo_relacao' => 2]);

    Http::assertSent(function ($req) {
        $body = json_decode($req->body(), true);

        return $req->url() === 'https://certidoes.apps.tcu.gov.br/api/publico/responsaveis-inabilitados'
            && $req->method() === 'POST'
            && ($body['cpf'] ?? null) === '35935162172'
            && ! array_key_exists('cnpj', $body);
    });
});

it('CNI inidôneo: corpo POST leva a chave cnpj quando o alvo é CNPJ', function () {
    Http::fake(['*' => Http::response([], 200)]);
    (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '07405573000144', 'tipo_relacao' => 1]);

    Http::assertSent(fn ($req) => $req->url() === 'https://certidoes.apps.tcu.gov.br/api/publico/responsaveis-inidoneos'
        && ($json = json_decode($req->body(), true))
        && ($json['cnpj'] ?? null) === '07405573000144');
});

it('CNI: documento ausente/inválido → fatal, sem chamar a origem', function () {
    Http::fake();
    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '123', 'tipo_relacao' => 1]);

    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('CNI: HTTP não-200 → retry', function () {
    Http::fake(['*' => Http::response('erro', 500)]);
    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '07405573000144', 'tipo_relacao' => 1]);

    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
});

it('o ProviderResolver resolve tcu_certidoes embrulhado em ProviderObservado', function () {
    $p = app(\App\Services\Consultas\ProviderResolver::class)->resolver('tcu_certidoes');
    expect($p)->toBeInstanceOf(\App\Services\Consultas\Providers\ProviderObservado::class);
    expect($p->nome())->toBe('tcu_certidoes');
});
