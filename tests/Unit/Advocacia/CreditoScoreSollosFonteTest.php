<?php

use App\Services\Consultas\Fontes\Advocacia\CreditoScorePfFonte;
use App\Services\Consultas\Fontes\Advocacia\CreditoScorePjFonte;

/**
 * Score de crédito pela Sollos: #49 (CPF, SCPC Net + Score PF) e #88 (CNPJ, BVS Define Risco +
 * Score PJ). Fixtures = respostas REAIS da Fase A de 2026-10-07 (docs/provedores/sollos/smokes.md),
 * sem dado pessoal.
 */
function credSollosFixture(string $nome): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/Sollos/{$nome}.json")), true);
}

/** Troca o bloco de crédito do #88 por outro, mantendo o envelope real. */
function credSollosComCredito(array $registroCredito): array
{
    $raw = credSollosFixture('credito_88_pj_com_debito');
    $raw['resultados']['registroCredito'] = $registroCredito;

    return $raw;
}

beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['credito_score_pf', 'credito_score_pj']);
});

test('#49 só para CPF e #88 só para CNPJ, com o custo da conta', function () {
    $pf = new CreditoScorePfFonte;
    $pj = new CreditoScorePjFonte;

    expect($pf->chave())->toBe('credito_score_pf')
        ->and($pf->provider())->toBe('sollos')
        ->and($pf->pronta())->toBeTrue()
        ->and($pf->aceitaPessoa())->toBe(['PF'])
        ->and($pf->slugPara(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe('49')
        ->and($pf->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe(['cpf' => '52998224725'])
        ->and($pf->aplicavelPara(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBeFalse()
        ->and($pf->custoCreditos())->toBe(0.89)
        ->and($pj->chave())->toBe('credito_score_pj')
        ->and($pj->aceitaPessoa())->toBe(['PJ'])
        ->and($pj->slugPara(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBe('88')
        ->and($pj->params(['tipo_pessoa' => 'PJ', 'documento' => '06.007.841/0001-07']))->toBe(['cnpj' => '06007841000107'])
        ->and($pj->aplicavelPara(['tipo_pessoa' => 'PF', 'documento' => '52998224725']))->toBeFalse()
        ->and($pj->custoCreditos())->toBe(1.29);
});

test('PJ com débito: Positiva, score, total e a linha da negativação com datas em pt-BR', function () {
    $b = (new CreditoScorePjFonte)->normalizar(credSollosFixture('credito_88_pj_com_debito'))['credito_score_pj'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['nada_consta'])->toBeFalse()
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['score'])->toBe(595)
        ->and($b['score_texto'])->toContain('estimativa da origem')
        ->and($b['total_registros'])->toBe(1)
        ->and($b['valor_total'])->toBe('R$ 55.722,47')
        ->and($b['primeiro_debito'])->toBe('07/09/2026')
        ->and($b['registros'][0])->toBe([
            'informante' => 'BANCO BRADESCO FINANCIAMENTOS S/A',
            'data_debito' => '07/09/2026',
            'data_disponibilizacao' => '02/10/2026',
            'praca' => 'SCPC SAO PAULO',
            'uf' => 'SP',
            'valor' => 'R$ 55.722,47',
        ])
        ->and($b['origem_base'])->toContain('bureau de crédito')
        ->and($b['origem_base'])->toContain('não substitui');
});

test('PF sem débito: Negativa com o score e a faixa da origem', function () {
    $b = (new CreditoScorePfFonte)->normalizar(credSollosFixture('credito_49_pf_sem_debito'))['credito_score_pf'];

    expect($b['status'])->toBe('Negativa')
        ->and($b['nada_consta'])->toBeTrue()
        ->and($b['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($b['score'])->toBe(371)
        ->and($b['score_faixa'])->toBe('Regular')
        ->and($b['registros'])->toBe([])
        ->and($b['total_registros'])->toBe(0);
});

test('minimização: nome, CPF, nascimento, sócios e contatos que vêm junto não são gravados', function () {
    $json = json_encode((new CreditoScorePfFonte)->normalizar(credSollosFixture('credito_49_pf_sem_debito')))
        .json_encode((new CreditoScorePjFonte)->normalizar(credSollosFixture('credito_88_pj_com_debito')));

    expect($json)->not->toContain('TITULAR DE TESTE')
        ->and($json)->not->toContain('52998224725')
        ->and($json)->not->toContain('01011990')
        ->and($json)->not->toContain('SOCIO DE TESTE')
        ->and($json)->not->toContain('exemplo.com.br')
        ->and($json)->not->toContain('1100000000');
});

test('várias negativações vêm como LISTA: uma linha por débito', function () {
    $um = credSollosFixture('credito_88_pj_com_debito')['resultados']['registroCredito']['NET-301-RELACAO-DEB'];
    $dois = array_merge($um, ['NET-301-INFORMANTE' => 'OUTRO CREDOR SA', 'NET-301-VALORN' => '100,00']);
    $raw = credSollosComCredito([
        'NET-146-TIT-PROT' => '',
        'NET-300-TOT-DEBITOS' => ['NET-300-QUANT' => '00002', 'NET-300-VALORN' => '55822,47'],
        'NET-301-RELACAO-DEB' => [$um, $dois],
    ]);

    $b = (new CreditoScorePjFonte)->normalizar($raw)['credito_score_pj'];

    expect($b['total_registros'])->toBe(2)
        ->and(array_column($b['registros'], 'informante'))->toBe(['BANCO BRADESCO FINANCIAMENTOS S/A', 'OUTRO CREDOR SA'])
        ->and($b['valor_total'])->toBe('R$ 55.822,47');
});

test('protesto informado sem débito também é restrição', function () {
    $raw = credSollosComCredito(['NET-146-TIT-PROT' => [['NET-146-VALOR' => '1000,00']]]);

    $b = (new CreditoScorePjFonte)->normalizar($raw)['credito_score_pj'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['protestos_informados'])->toBe(1)
        ->and($b['mensagem'])->toContain('protesto');
});

test('sem o bloco de crédito: INDETERMINADO, nunca nada consta — mesmo com score', function () {
    $raw = credSollosFixture('credito_88_pj_com_debito');
    unset($raw['resultados']['registroCredito']);

    $b = (new CreditoScorePjFonte)->normalizar($raw)['credito_score_pj'];

    expect($b['status'])->toBe('INDETERMINADO')
        ->and($b['status_consulta'])->toBe('INDETERMINADO')
        ->and($b)->not->toHaveKey('nada_consta')
        ->and($b['score'])->toBe(595);
});

test('erro 500 da origem: NAO_CONSULTADA com a mensagem', function () {
    $b = (new CreditoScorePfFonte)->normalizar(credSollosFixture('erro_500'), 'erro')['credito_score_pf'];

    expect($b['status'])->toBe('NAO_CONSULTADA')
        ->and($b['status_consulta'])->toBe('INDISPONIVEL');
});

it('preserva score zero informado e distingue de score ausente', function () {
    $raw = credSollosFixture('credito_49_pf_sem_debito');
    $raw['resultados']['score']['valor'] = 0;
    expect((new CreditoScorePfFonte)->normalizar($raw)['credito_score_pf']['score'])->toBe(0);
    unset($raw['resultados']['score']['valor']);
    expect((new CreditoScorePfFonte)->normalizar($raw)['credito_score_pf'])->not->toHaveKey('score');
});
