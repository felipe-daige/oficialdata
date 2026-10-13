<?php

use App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte;

/**
 * Regressão de 2026-07-31: a `TjmsPedidoFonte` **ignorava o gate**. `FonteCertidaoInfoSimples` não
 * chama `validadaParaPublico()`, então bastava o token do provedor para o TJMS aparecer vendável,
 * mesmo estando FORA de `advocacia.fontes_publicas_liberadas`.
 *
 * Descoberto ao desligar as certidões de 2 etapas a pedido do dono: TJRJ, TJSP e TJSC saíram do
 * catálogo e o TJMS FICOU. Fonte de 2 etapas fora do gate é pior que fonte comum — ela cobra na
 * etapa 1 e só falha dias depois, quando o dinheiro já saiu.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.email_solicitante', 'contato@oficialdata.com.br');
});

test('fora do gate a fonte NÃO fica pronta, mesmo com provedor ativo e token válido', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_pf']);

    expect((new TjmsPedidoFonte)->pronta())->toBeFalse();
});

test('dentro do gate a fonte fica pronta', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms']);

    expect((new TjmsPedidoFonte)->pronta())->toBeTrue();
});

test('gate vazio não libera nada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new TjmsPedidoFonte)->pronta())->toBeFalse();
});

test('PF só entra com sua liberação e protocolo próprio pronto e sai quando o caminho é pausado', function () {
    config([
        'consultas.saude.ativo' => false,
        'advocacia.fontes_pf_liberadas' => [],
        'advocacia.fontes_publicas_liberadas' => ['certidao_tjms', 'certidao_tjms_direta'],
        'consultas.providers.saj_certidoes.protocolo_direto' => true,
        'consultas.providers.saj_certidoes.portais.tjms' => 'https://esaj.tjms.jus.br',
        'services.capsolver.key' => 'teste',
    ]);
    $fonte = new TjmsPedidoFonte;
    $alvo = ['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'nome' => 'FULANO TESTE', 'uf' => 'SP', 'rg' => '1234567', 'genero' => 'M'];
    expect($fonte->aceitaPessoa())->toBe(['PJ'])
        ->and($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('ainda não está liberada');
    config(['advocacia.fontes_pf_liberadas' => ['certidao_tjms_direta']]);
    expect($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->aplicavelPara($alvo))->toBeTrue();
    $efetiva = app(\App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva($fonte, $alvo);
    expect($efetiva->chave())->toBe('certidao_tjms_direta')
        ->and($efetiva->params($alvo))->toMatchArray(['modelo' => '91', 'tipo_pessoa' => 'PF', 'documento' => '11144477735', 'rg' => '1234567', 'genero' => 'M']);
    unset($alvo['rg']);
    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('RG');
    $alvo['cin_expedicao'] = '2024-01-10';
    expect($fonte->aplicavelPara($alvo))->toBeTrue();
    config(['consultas.providers.saj_certidoes.protocolo_direto' => false]);
    expect($fonte->aceitaPessoa())->toBe(['PJ']);
    config(['consultas.providers.saj_certidoes.protocolo_direto' => true,
        'consultas.fontes_pausadas' => ['certidao_tjms_direta']]);
    expect($fonte->aceitaPessoa())->toBe(['PJ']);
});

test('CPF não usa fallback de protocolo ou download da revenda mesmo após liberação do caminho próprio', function () {
    $fonte = new TjmsPedidoFonte;
    $alvo = ['cpf' => '11144477735', 'nome' => 'FULANO TESTE'];
    expect(fn () => $fonte->params($alvo))->toThrow(LogicException::class, 'sem fallback')
        ->and(fn () => $fonte->paramsObter($alvo, ['numero_pedido' => '123', 'data_pedido' => '2026-10-11']))
        ->toThrow(LogicException::class, 'sem fallback');
});
