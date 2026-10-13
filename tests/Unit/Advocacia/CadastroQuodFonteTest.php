<?php

use App\Services\Consultas\Fontes\Advocacia\CadastroQuodFonte;

/**
 * Cadastro no bureau Quod pela Sollos (#118 CPF / #119 CNPJ). Fixtures = respostas REAIS da Fase A
 * de 2026-10-07, com nome, documento, endereço, telefone e e-mail de pessoa trocados.
 */
function credSollosQuod(string $nome): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/Sollos/{$nome}.json")), true);
}

beforeEach(function () {
    config()->set('consultas.sollos_ativo', true);
    config()->set('consultas.providers.sollos.token', 'sk_teste');
    config()->set('advocacia.fontes_publicas_liberadas', ['cadastro_quod']);
});

test('#118 para CPF e #119 para CNPJ', function () {
    $f = new CadastroQuodFonte;

    expect($f->chave())->toBe('cadastro_quod')
        ->and($f->pronta())->toBeTrue()
        ->and($f->slugPara(['tipo_pessoa' => 'PF', 'documento' => '52998224725']))->toBe('118')
        ->and($f->slugPara(['tipo_pessoa' => 'PJ', 'documento' => '06007841000107']))->toBe('119')
        ->and($f->custoCreditos())->toBe(0.79);
});

test('PF: nome, nascimento, situação do CPF, endereços e telefones — e mais nada', function () {
    $b = (new CadastroQuodFonte)->normalizar(credSollosQuod('quod_118_pf'))['cadastro_quod'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['nome'])->toBe('TITULAR DE TESTE')
        ->and($b['data_nascimento'])->toBe('01/01/1990')
        ->and($b['situacao_origem'])->toBe('Regular')
        ->and(collect($b['registros'])->pluck('tipo')->unique()->values()->all())->toBe(['Endereço', 'Telefone'])
        ->and($b['registros'][0]['contato'])->toContain('RUA DE TESTE')
        ->and($b['registros'][0]['contato'])->toContain('CAMPO GRANDE/MS')
        ->and($b['registros'][0]['visto_em'])->toBe('07/11/2025')
        ->and($b['origem_base'])->toContain('bureau de crédito');

    $json = json_encode($b);
    expect($json)->not->toContain('exemplo.com.br')
        ->and($json)->not->toContain('EMPRESA DE TESTE')
        ->and($json)->not->toContain('11222333000181')
        ->and($json)->not->toContain('Gender');
});

test('endereço e telefone repetidos no histórico viram uma linha só', function () {
    $b = (new CadastroQuodFonte)->normalizar(credSollosQuod('quod_118_pf'))['cadastro_quod'];

    $contatos = array_column($b['registros'], 'contato');
    expect($contatos)->toBe(array_values(array_unique($contatos)));
});

test('PJ: razão social, fantasia, abertura, situação, endereços e telefones, sem sócios nem e-mails', function () {
    $b = (new CadastroQuodFonte)->normalizar(credSollosQuod('quod_119_pj'))['cadastro_quod'];

    expect($b['status'])->toBe('Positiva')
        ->and($b['nome'])->toBe('BRANDAO E TORRES CONSTRUCOES LTDA.')
        ->and($b['nome_fantasia'])->toBe('BRANDAO E TORRES CONSTRUCOES')
        ->and($b['data_abertura'])->toBe('28/11/2003')
        ->and($b['situacao_origem'])->toBe('Ativo')
        ->and(collect($b['registros'])->where('tipo', 'Endereço')->count())->toBe(5)
        ->and(collect($b['registros'])->where('tipo', 'Telefone')->count())->toBeGreaterThan(1);

    $json = json_encode($b);
    expect($json)->not->toContain('SOCIO DE TESTE')
        ->and($json)->not->toContain('exemplo.com.br');
});

test('sem registro: Negativa; header com erro: INDETERMINADO', function () {
    $vazio = credSollosQuod('quod_118_pf');
    $vazio['resultados']['resposta']['QuodReportResponseEx']['Response']['Records']['Record'] = [];
    $erro = credSollosQuod('quod_118_pf');
    $erro['resultados']['resposta']['QuodReportResponseEx']['Response']['Header']['Status'] = 9;

    $bVazio = (new CadastroQuodFonte)->normalizar($vazio)['cadastro_quod'];
    $bErro = (new CadastroQuodFonte)->normalizar($erro)['cadastro_quod'];

    expect($bVazio['status'])->toBe('Negativa')
        ->and($bVazio['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bErro['status'])->toBe('INDETERMINADO')
        ->and($bErro)->not->toHaveKey('nome');
});
