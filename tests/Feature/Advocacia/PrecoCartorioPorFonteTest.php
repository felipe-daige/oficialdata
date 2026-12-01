<?php

use App\Models\User;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

// Este arquivo grava no banco (usuário, processo, pedido de certidão) e não tinha transação: a
// linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * A prévia de preço do cartório é por ALVO, mas o emolumento é por DOCUMENTO: visualização e
 * certidão de inteiro teor saem do mesmo cartório por valores bem diferentes (R$ 23,08 × R$ 76,98
 * medidos em Taquaritinga/SP). Antes disto o endpoint cotava sempre a visualização — com a certidão
 * selecionada, a tela prometeria menos da metade do que o saldo pagaria.
 *
 * É a mesma classe de defeito do lote #297, que cobrou o piso da vitrine por um documento nunca
 * pedido — só que aqui a diferença é 3,3× maior.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    $this->user = User::factory()->create();
});

/** Cotação que responde valores DIFERENTES por serviço, como o portal faz de verdade. */
function fakeCotacaoPorServico(): void
{
    test()->mock(CotacaoRiDigital::class)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga'])
        ->shouldReceive('emolumento')
        ->andReturnUsing(function ($uf, $municipio, $cartorio, $servico = CotacaoRiDigital::SERVICO_VISUALIZACAO, $tipo = null) {
            return $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? 76.98 : 23.08;
        })
        // Só o serviço CERTIDÃO publica prazo na tabela; a visualização não tem essa coluna.
        ->shouldReceive('prazoTexto')
        ->andReturnUsing(function ($uf, $municipio, $cartorio, $servico = CotacaoRiDigital::SERVICO_VISUALIZACAO, $tipo = null) {
            return $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? '4 HORA(S) ÚTIL(EIS)' : null;
        });
}

it('cota a VISUALIZAÇÃO quando a fonte não é informada', function () {
    fakeCotacaoPorServico();

    $resposta = $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=Taquaritinga&cartorio=1')
        ->assertOk();

    // Default preservado: quem já chamava sem `fonte` continua vendo a visualização.
    expect($resposta->json('preco.total'))->toBeLessThan(60.00);
});

it('cota a CERTIDÃO quando a fonte é a de inteiro teor', function () {
    fakeCotacaoPorServico();

    $resposta = $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=Taquaritinga&cartorio=1'
            .'&fonte=registradores_certidao')
        ->assertOk();

    // O emolumento da certidão é 3,3× o da visualização — o total tem que refletir isso, senão a
    // diferença sai do nosso bolso.
    expect($resposta->json('preco.total'))->toBeGreaterThan(76.98);
});

it('não deixa a query string escolher qualquer fonte do registro', function () {
    fakeCotacaoPorServico();

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=Taquaritinga&cartorio=1'
            .'&fonte=cadastro_pf')
        ->assertUnprocessable();
});

it('continua sem abrir a margem no JSON, também na certidão', function () {
    fakeCotacaoPorServico();

    $resposta = $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=Taquaritinga&cartorio=1'
            .'&fonte=registradores_certidao')
        ->assertOk();

    // Emolumento, custo de API e margem são do admin e da nota — não do devtools do cliente.
    expect($resposta->json('preco'))->toHaveKey('total')
        ->and($resposta->json('preco'))->not->toHaveKey('emolumento')
        ->and($resposta->json('preco'))->not->toHaveKey('margem')
        ->and($resposta->json('preco'))->not->toHaveKey('custo_api');
});

it('a fonte da certidão cota pelo tipo, não pelo primeiro preço da tabela', function () {
    // A tabela do serviço CERTIDÃO tem ~49 linhas (tipo × chave de busca). Cotar sem o tipo pega o
    // primeiro `R$` da página — que pode ser de outro tipo, ou existir enquanto o inteiro teor está
    // `INATIVO P/ ESSE CARTÓRIO`. Aí venderíamos um documento que aquele cartório não emite, e a
    // recusa vem FATURADA.
    test()->mock(CotacaoRiDigital::class)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga'])
        ->shouldReceive('emolumento')
        ->withArgs(fn ($uf, $mun, $cart, $servico = null, $tipo = null) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO
            && $tipo === RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR)
        ->atLeast()->once()
        ->andReturn(76.98)
        ->shouldReceive('prazoTexto')
        ->withArgs(fn ($uf, $mun, $cart, $servico = null, $tipo = null) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO
            && $tipo === RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR)
        ->andReturn('4 HORA(S) ÚTIL(EIS)');

    $this->actingAs($this->user)
        ->getJson('/app/consulta/nova/fontes/preco-cartorio?uf=SP&municipio=Taquaritinga&cartorio=1'
            .'&fonte=registradores_certidao')
        ->assertOk();
});
