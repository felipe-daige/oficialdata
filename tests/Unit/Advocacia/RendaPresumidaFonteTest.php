<?php

use App\Services\Consultas\Fontes\Advocacia\RendaPresumidaFonte;

/**
 * Renda presumida e classe econômica pela Sollos (#83, só CPF). Fixtures = respostas REAIS de
 * 2026-10-07 (docs/provedores/sollos/smokes.md), sem dado pessoal: um CPF com dado e um vazio.
 */
function credSollosRenda(string $nome): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/Sollos/{$nome}.json")), true);
}

beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['renda_presumida']);
});

test('#83 só para CPF, com o custo da conta', function () {
    $f = new RendaPresumidaFonte;

    expect($f->chave())->toBe('renda_presumida')
        ->and($f->pronta())->toBeTrue()
        ->and($f->aceitaPessoa())->toBe(['PF'])
        ->and($f->slugPara(['tipo_pessoa' => 'PF', 'documento' => '52998224725']))->toBe('83')
        ->and($f->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe(['cpf' => '52998224725'])
        ->and($f->aplicavelPara(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBeFalse()
        ->and($f->custoCreditos())->toBe(0.12);
});

test('com dado: classe, rendas em reais, fonte de renda e profissão, como estimativa da origem', function () {
    $b = (new RendaPresumidaFonte)->normalizar(credSollosRenda('renda_83_pf_com_dado'))['renda_presumida'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['classe_economica'])->toBe('A')
        ->and($b['renda_presumida'])->toBe('R$ 28.161,00')
        ->and($b['renda_familiar'])->toBe('R$ 65.908,00')
        ->and($b['fonte_renda'])->toBe('SOCIO DE EMPRESA')
        ->and($b['profissao'])->toBe('MEDICO CLINICO')
        ->and($b['mensagem'])->toContain('estimativa da origem')
        ->and($b['origem_base'])->toContain('não substitui');
});

test('vazio (classe X, renda nula): sem informação, nunca renda zero', function () {
    $b = (new RendaPresumidaFonte)->normalizar(credSollosRenda('renda_83_pf_vazio'))['renda_presumida'];

    expect($b['status'])->toBe('Negativa')
        ->and($b['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($b)->not->toHaveKey('renda_presumida')
        ->and($b)->not->toHaveKey('renda_familiar')
        ->and($b)->not->toHaveKey('classe_economica')
        ->and($b['mensagem'])->toContain('não tem renda');
});

test('minimização: nome, CPF, RG, sexo e mãe não são gravados', function () {
    $json = json_encode((new RendaPresumidaFonte)->normalizar(credSollosRenda('renda_83_pf_com_dado')));

    expect($json)->not->toContain('TITULAR DE TESTE')
        ->and($json)->not->toContain('52998224725')
        ->and($json)->not->toContain('MAE DE TESTE')
        ->and($json)->not->toContain('0000000');
});

test('sem o bloco de renda: INDETERMINADO', function () {
    $raw = credSollosRenda('renda_83_pf_com_dado');
    unset($raw['resultados']['renda'], $raw['resultados']['classe_economica']);

    expect((new RendaPresumidaFonte)->normalizar($raw)['renda_presumida']['status'])->toBe('INDETERMINADO');
});
