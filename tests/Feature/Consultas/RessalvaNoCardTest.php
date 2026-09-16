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
        ->and($bloco['ressalvas_leitura'][0]['texto'])->toContain('Só o 2º grau');
});

it('🔴 o atalho leva à fonte que cobre a lacuna — pré-selecionada, nunca comprada', function () {
    $acao = blocoDoCard([
        'certidao_tjal_criminal' => ['status' => 'Negativa', 'nada_consta' => true],
    ], 'certidao_tjal_criminal')['ressalvas_leitura'][0]['acao'];

    // A criminal do TJAL só acusa condenação transitada; quem mostra processo em curso é a
    // pesquisa processual do mesmo tribunal.
    expect($acao['url'])->toContain('fonte=tjal_esaj_primeiro_grau')
        ->and($acao['url'])->toContain('documento=63112970000107')
        // 🔴 O destino é a tela de SELEÇÃO: o cliente ainda vê o preço e confirma.
        ->and($acao['url'])->toStartWith('/app/consultas?')
        ->and($acao['preco'])->toBeFloat()
        // 🔴 Pesquisa processual NUNCA se anuncia como certidão (lote 324).
        ->and($acao['nao_e_certidao'])->toBeTrue()
        ->and($acao['rotulo'])->toStartWith('Pesquisar processos:');
});

it('o complemento que é CERTIDÃO não se anuncia como pesquisa', function () {
    $acao = blocoDoCard([
        'certidao_tjsp_civel_2grau' => ['status' => 'Negativa'],
    ], 'certidao_tjsp_civel_2grau')['ressalvas_leitura'][0]['acao'];

    expect($acao['rotulo'])->toStartWith('Pedir também:')
        ->and($acao['nao_e_certidao'])->toBeFalse()
        ->and($acao['url'])->toContain('fonte=certidao_tjsp_civel');
});

it('🔴 sem atalho quando a complementar JÁ está no mesmo resultado', function () {
    // Oferecer o que o cliente acabou de comprar é ruído — e ruído é o que faz a ressalva de
    // verdade deixar de ser lida.
    $bloco = blocoDoCard([
        'certidao_tjsp_civel_2grau' => ['status' => 'Negativa'],
        'certidao_tjsp_civel' => ['status' => 'Negativa'],
    ], 'certidao_tjsp_civel_2grau');

    expect($bloco['ressalvas_leitura'][0]['acao'])->toBeNull();
});

it('🔴 ressalva sem complemento no catálogo não inventa destino', function () {
    // A criminal do TJDFT avisa que processo em curso não aparece — e NÃO existe pesquisa
    // processual do TJDFT. Um botão aqui prometeria o que não temos.
    $itens = blocoDoCard([
        'certidao_tjdft_criminal' => ['status' => 'Negativa'],
    ], 'certidao_tjdft_criminal')['ressalvas_leitura'];

    expect($itens[0]['texto'])->toContain('transitada em julgado')
        ->and($itens[0]['acao'])->toBeNull();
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
