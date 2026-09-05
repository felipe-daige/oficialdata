<?php

use App\Services\Consultas\Contracts\FonteDuasEtapas;
use App\Services\Consultas\Fontes\Advocacia\TjscPedidoCertidaoFonte;

/**
 * Certidão do TJSC em 2 etapas (F5). Contrato em `docs/provedores/infosimples/README.md` §4.6, colado do
 * painel — **nenhuma chamada paga foi feita para escrever esta classe**.
 *
 * O ponto mais caro de errar aqui não é param: é o `conseguiu_emitir_certidao_negativa`. `false` com
 * os campos VAZIOS é falha de emissão da origem, não "Positiva" — ler como Positiva acusaria de ter
 * processo quem só esbarrou num erro do tribunal. Mesma regra que a `antecedentes_sp` já carrega.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjsc']);
    config()->set('advocacia.email_solicitante', 'contato@oficialdata.com.br');
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

function alvoPjTjsc(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678901234',
        'cnpj' => '12345678901234',
        'razao_social' => 'ACME PARTICIPACOES LTDA',
        'uf' => 'sc',
        'municipio' => 'FLORIANOPOLIS',
    ], $extra);
}

function alvoPfTjsc(array $extra = []): array
{
    return array_merge([
        'tipo_pessoa' => 'PF',
        'documento' => '08403652178',
        'cpf' => '08403652178',
        'nome' => 'JOSE DA SILVA',
        'uf' => 'SC',
        'municipio' => 'JOINVILLE',
        'rg' => '1234567',
        'orgao_expedidor' => 'SSP/SC',
        'nome_mae' => 'MARIA DA SILVA',
        'birthdate' => '1985-04-22',
    ], $extra);
}

test('chave e os dois slugs são os do endpoint', function () {
    $fonte = new TjscPedidoCertidaoFonte;

    expect($fonte)->toBeInstanceOf(FonteDuasEtapas::class)
        ->and($fonte->chave())->toBe('certidao_tjsc')
        ->and($fonte->slug())->toBe('tribunal/tjsc/pedido-certidao')
        ->and($fonte->slugObter([]))->toBe('tribunal/tjsc/obter-certidao');
});

test('etapa 1 de PJ leva instância, tipo, finalidade, UF, município e credencial', function () {
    $params = (new TjscPedidoCertidaoFonte)->params(alvoPjTjsc());

    expect($params)->toMatchArray([
        'cnpj' => '12345678901234',
        'nome' => 'ACME PARTICIPACOES LTDA',
        'uf' => 'SC',
        'municipio' => 'FLORIANOPOLIS',
        'instancia' => '1',
        'tipo' => 'civel',
        'finalidade_certidao' => 'Verificação',
        'email' => 'contato@oficialdata.com.br',
        'login_cpf' => '08403652178',
    ])
        // Campos de PF não vazam no pedido de PJ.
        ->and($params)->not->toHaveKeys(['rg', 'orgao_expedidor', 'nome_mae', 'birthdate']);
});

test('etapa 1 de PF leva identidade e filiação, com nascimento em ISO', function () {
    $params = (new TjscPedidoCertidaoFonte)->params(alvoPfTjsc(['birthdate' => '22/04/1985']));

    expect($params)->toMatchArray([
        'cpf' => '08403652178',
        'nome' => 'JOSE DA SILVA',
        'rg' => '1234567',
        'orgao_expedidor' => 'SSP/SC',
        'nome_mae' => 'MARIA DA SILVA',
        // d/m/Y convertido por DataBr: o Carbon leria 22/04 como mês 22.
        'birthdate' => '1985-04-22',
    ]);
});

test('PF roda SEM RG, filiação ou nascimento — eles são opcionais no contrato', function () {
    // Regressão do defeito de 2026-07-31: a classe nasceu exigindo RG + órgão + mãe + nascimento e
    // com isso sumia para quase todo CPF (RG não se deriva do documento). No contrato esses campos
    // não têm o ✅, e a tela real do eSAJ tem "Declaro não conhecer..." para cada um.
    $fonte = new TjscPedidoCertidaoFonte;
    $magro = ['tipo_pessoa' => 'PF', 'documento' => '08403652178', 'cpf' => '08403652178',
        'nome' => 'JOSE DA SILVA', 'uf' => 'SC', 'municipio' => 'JOINVILLE'];

    expect($fonte->aplicavelPara($magro))->toBeTrue()
        ->and($fonte->params($magro))->not->toHaveKeys(['rg', 'orgao_expedidor', 'nome_mae', 'birthdate'])
        // O que É obrigatório continua barrando.
        ->and($fonte->aplicavelPara(array_merge($magro, ['nome' => ''])))->toBeFalse()
        ->and($fonte->aplicavelPara(array_merge($magro, ['municipio' => ''])))->toBeFalse()
        ->and($fonte->motivoIndisponivel(array_merge($magro, ['municipio' => ''])))
        ->toContain('UF e município');
});

test('etapa 2 não leva credencial — só pedido e documento', function () {
    $params = (new TjscPedidoCertidaoFonte)->paramsObter(alvoPjTjsc(), ['numero_pedido' => '555']);

    expect($params)->toBe(['cnpj' => '12345678901234', 'numero_pedido' => '555'])
        ->and($params)->not->toHaveKeys(['login_cpf', 'login_senha', 'tipo', 'instancia']);
});

test('sem credencial a fonte não fica pronta', function () {
    config()->set('consultas.govbr.login_senha', '');

    expect((new TjscPedidoCertidaoFonte)->pronta())->toBeFalse()
        ->and((new TjscPedidoCertidaoFonte)->aplicavelPara(alvoPjTjsc()))->toBeFalse();
});

test('etapa 1 bem-sucedida promete os 5 dias úteis que a origem declara', function () {
    $bloco = (new TjscPedidoCertidaoFonte)->normalizar(['data' => [['numero_pedido' => '555']]], 'sucesso');

    expect($bloco['certidao_tjsc']['status'])->toBe(\App\Support\CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($bloco['certidao_tjsc']['mensagem'])->toContain('5 dias úteis');
});

test('etapa 2 sem pronunciamento continua pendente', function () {
    expect((new TjscPedidoCertidaoFonte)->mapearObter(['tipo_certidao' => 'civel'])['pronta'])->toBeFalse();
});

test('falha de emissão (false com campos vazios) é INDETERMINADO, não Positiva', function () {
    $r = (new TjscPedidoCertidaoFonte)->mapearObter([
        'conseguiu_emitir_certidao_negativa' => false,
        'numero_certidao' => '',
        'data_emissao' => '',
    ]);

    // Pronta: não adianta queimar mais polls pagos. Mas não acusa ninguém.
    expect($r['pronta'])->toBeTrue()
        ->and($r['bloco']['status'])->toBe('INDETERMINADO')
        ->and($r['bloco']['mensagem'])->toContain('não afirma nem nega');
});

test('false COM certidão emitida é Positiva de verdade', function () {
    $r = (new TjscPedidoCertidaoFonte)->mapearObter([
        'conseguiu_emitir_certidao_negativa' => false,
        'numero_certidao' => 'SC-999',
        'data_emissao' => '31/07/2026',
        'hora_emissao' => '14:22',
        'site_receipt' => 'https://exemplo/tjsc.pdf',
    ]);

    expect($r['pronta'])->toBeTrue()
        ->and($r['bloco']['status'])->toBe('Positiva')
        ->and($r['bloco']['nada_consta'])->toBeFalse()
        // Data e hora vêm separadas da origem e são juntadas na exibição.
        ->and($r['bloco']['emissao_data'])->toBe('31/07/2026 14:22')
        ->and($r['bloco']['data_validade'])->toBeNull();
});

test('true é Negativa', function () {
    $r = (new TjscPedidoCertidaoFonte)->mapearObter([
        'conseguiu_emitir_certidao_negativa' => true,
        'numero_certidao' => 'SC-111',
        'data_emissao' => '31/07/2026',
    ]);

    expect($r['bloco']['status'])->toBe('Negativa')
        ->and($r['bloco']['nada_consta'])->toBeTrue()
        ->and($r['bloco']['emissao_data'])->toBe('31/07/2026');
});

test('backoff é mais longo que o do TJSP porque o SLA declarado é de 5 dias úteis', function () {
    $fonte = new TjscPedidoCertidaoFonte;

    expect($fonte->prazoInicialMinutos())->toBe(360)
        ->and($fonte->intervaloVerificacaoMinutos(1))->toBe(360)
        ->and($fonte->intervaloVerificacaoMinutos(4))->toBe(2880)
        ->and($fonte->intervaloVerificacaoMinutos(99))->toBe(2880)
        ->and($fonte->maxVerificacoes())->toBe(6);
});

test('620 "em processamento" é aguardar, não falha terminal', function () {
    // PROVADO no smoke de 2026-07-31 (pedido 7244736): enquanto o tribunal não emite, a etapa 2
    // devolve `620` billable com esta mensagem — não `200` com campos vazios. Sem o override, o
    // CertidaoPedidoService marcava FALHA TERMINAL e o cliente pagava sem receber a certidão.
    $raw = ['errors' => ['O seu pedido está em processamento. Por favor, aguarde o prazo informado '
        .'no momento do requerimento para realizar o download da certidão.']];

    expect((new TjscPedidoCertidaoFonte)->etapa2AindaProcessando($raw))->toBeTrue();
});

test('620 de erro real NÃO vira "aguarde" — senão polla até o teto contra falha definitiva', function () {
    $raw = ['errors' => ['O órgão de origem recusou a consulta para este documento.']];

    expect((new TjscPedidoCertidaoFonte)->etapa2AindaProcessando($raw))->toBeFalse()
        ->and((new TjscPedidoCertidaoFonte)->etapa2AindaProcessando([]))->toBeFalse();
});
