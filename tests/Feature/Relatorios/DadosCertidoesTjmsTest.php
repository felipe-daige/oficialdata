<?php

use App\Models\RelatorioPedido;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\DadosCertidoesTjms;
use Illuminate\Validation\ValidationException;

it('pede dados somente das certidões disponíveis na composição escolhida', function () {
    $composicao = Mockery::mock(ComposicaoEssencial::class);
    $composicao->shouldReceive('principal')->with('PF', 'MS', ['MS'], 'essencial')
        ->andReturn(['MS' => []], ['MS' => ['certidao_tjms']], ['MS' => ['certidao_tjms_criminal']]);
    app()->instance(ComposicaoEssencial::class, $composicao);
    $dados = app(DadosCertidoesTjms::class);
    expect($dados->campos('essencial', 'PJ', ['MS']))->toBe([])
        ->and($dados->campos('essencial', 'PF', ['SP']))->toBe([])
        ->and($dados->campos('bens', 'PF', ['MS']))->toBe([])
        ->and($dados->campos('essencial', 'PF', ['MS']))->toBe([])
        ->and($dados->campos('essencial', 'PF', ['MS']))->toBe(['nome', 'rg', 'rg_digito', 'cin_expedicao', 'genero'])
        ->and($dados->campos('essencial', 'PF', ['MS']))->toContain('nome_mae', 'nome_pai', 'nascimento_iso');
});

it('não inventa identidade ou filiação e aceita CIN no lugar do RG', function () {
    $svc = app(DadosCertidoesTjms::class);
    $campos = ['nome', 'rg', 'rg_digito', 'cin_expedicao', 'genero', 'nome_mae', 'nome_pai', 'nascimento_iso'];
    expect(fn () => $svc->validar(['nome' => 'Pessoa de Teste'], $campos))->toThrow(ValidationException::class);
    $dados = ['nome' => 'Pessoa de Teste', 'cin_expedicao' => '2024-01-10', 'genero' => 'F', 'nome_mae' => 'Mãe de Teste', 'nome_pai' => 'Pai de Teste', 'nascimento_iso' => '1990-01-10'];
    expect($svc->validar($dados + ['user_id' => 99], $campos))->toBe($dados);
    $pedido = new RelatorioPedido(['tipo_pessoa' => 'PF', 'documento' => '11144477735', 'alvo_tipo' => 'cliente', 'alvo_id' => 1, 'dados_identificacao' => $dados]);
    $alvo = app(AlvoRelatorio::class)->montar($pedido, 'MS');
    expect($alvo)->toMatchArray(['nome' => 'Pessoa de Teste', 'cin_expedicao' => '2024-01-10', 'genero' => 'F', 'nome_mae' => 'Mãe de Teste', 'nome_pai' => 'Pai de Teste', 'birthdate' => '1990-01-10', 'rg' => '']);
});
