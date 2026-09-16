<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * 🔴 A faixa "Como ler esta certidão" no card do resultado.
 *
 * O chip da vitrine não sobrevive à compra; sem esta faixa, "Negativa" do 2º grau do TJSP vira
 * "não tem processo no TJSP" na primeira olhada.
 */
function blocoDoCard(array $dados, string $chave): ?array
{
    $resultado = new ConsultaResultado([
        'status' => 'sucesso',
        'alvo_tipo' => 'cliente',
        'alvo_documento' => '63112970000107',
        'resultado_dados' => ['consultas_realizadas' => array_keys($dados)] + $dados,
    ]);

    return collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->firstWhere('chave', $chave);
}

it('certidão entregue com ressalva de leitura ganha a faixa no card', function () {
    $bloco = blocoDoCard([
        'certidao_tjsp_civel_2grau' => ['status' => 'Negativa', 'nada_consta' => true, 'certidao_codigo' => '4700101'],
    ], 'certidao_tjsp_civel_2grau');

    expect($bloco['ressalvas_leitura'] ?? null)->toBeArray()
        ->and(implode(' ', $bloco['ressalvas_leitura']))->toContain('Só o 2º grau');
});

it('fonte que não entregou documento não ganha faixa sobre o alcance dele', function () {
    $bloco = blocoDoCard([
        'certidao_tjrs_civel' => ['status' => 'INDISPONIVEL', 'status_consulta' => 'INDISPONIVEL', 'mensagem' => 'Recusa.'],
    ], 'certidao_tjrs_civel');

    expect($bloco)->not->toHaveKey('ressalvas_leitura');
});

it('fonte sem ressalva de leitura não ganha faixa', function () {
    $bloco = blocoDoCard([
        'cnd_federal' => ['status' => 'Negativa'],
    ], 'cnd_federal');

    expect($bloco)->not->toHaveKey('ressalvas_leitura');
});
