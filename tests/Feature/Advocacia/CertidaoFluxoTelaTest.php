<?php

use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * O CONTRATO do `calcular-custo` de que a tela depende para não travar o botão Executar.
 *
 * O POST dispara a cada tecla. Um estado intermediário do formulário (UF com uma letra) responde
 * `422` — e o corpo do 422 **não tem a chave `success`**, então o `if (!data.success)` do JS
 * desabilita o botão. Como as respostas chegam fora de ordem, a resposta velha aterrissava depois
 * da boa e travava o Executar para sempre: sem erro no console e sem motivo na tela. Foi o que
 * derrubou o primeiro teste manual da certidão.
 *
 * O JS ganhou guarda de sequência (`seqCalcularCusto`, em `public/js/consulta-fontes.js`). Estes
 * testes fixam o lado do servidor: estado inválido responde 422 e NÃO finge sucesso.
 *
 * O caminho feliz (preço R$ 98,00 com imóvel completo) é coberto por `PrecoCartorioPorFonteTest`,
 * que não depende do gate de fonte pública — zerado de propósito no container de teste.
 */
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Cache::flush();

    // O container de teste desliga o provider e zera os gates de propósito (docker-compose:
    // app-test), para uma fonte pausada em produção não derrubar teste. Aqui religamos os dois.
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('consultas.registradores.login', 'conta@oficialdata.com.br');
    config()->set('consultas.registradores.senha', 'segredo');

    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['registradores_certidao'],
    ));

    // `CatalogoFontesAvulsas` memoiza `chavesDisponiveis()` por instância, e é singleton: sem
    // descartar, a lista congela de ANTES dos config()->set acima e todo POST volta "Fontes
    // indisponíveis" — que foi o que me fez perseguir o bug errado por um bom tempo.
    app()->forgetInstance(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

    $this->mock(CotacaoRiDigital::class)
        ->shouldReceive('municipios')->andReturn(['Taquaritinga'])
        ->shouldReceive('emolumento')
        ->andReturnUsing(fn ($uf, $mun, $cart, $servico = CotacaoRiDigital::SERVICO_VISUALIZACAO, $tipo = null) => $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? 76.98 : 23.08);

    [, $this->participanteId, $userId] = montarLoteParticipante();
    $this->user = \App\Models\User::findOrFail($userId);
});

function imovelParaCertidao(array $extra = []): array
{
    return array_merge([
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ], $extra);
}

function custoDaCertidao(array $imovel): Illuminate\Testing\TestResponse
{
    return test()->actingAs(test()->user)->postJson('/app/consulta/nova/fontes/calcular-custo', [
        'fontes' => ['registradores_certidao'],
        'quantidade' => 1,
        'tipos_pessoa' => ['PF'],
        'dados_pf' => [array_merge(
            ['tipo' => 'participante', 'id' => test()->participanteId],
            $imovel,
        )],
    ]);
}

/**
 * 🔴 O defeito que travou o primeiro teste manual.
 *
 * O POST dispara a cada tecla. Digitar "S" antes de "SP" produz este 422 — e o corpo dele **não tem
 * a chave `success`**, então o `if (!data.success)` do JS desabilita o botão Executar. Como as
 * respostas chegam fora de ordem, a resposta velha aterrissava depois da boa e travava o botão para
 * sempre: sem erro no console, sem motivo na tela.
 *
 * O JS ganhou guarda de sequência (`seqCalcularCusto`). Este teste fixa o CONTRATO de que a guarda
 * depende: estado intermediário responde 422 e não finge sucesso.
 */
it('UF pela metade responde 422 e NÃO devolve success', function () {
    $r = custoDaCertidao(imovelParaCertidao(['imovel_uf' => 'S']));

    $r->assertStatus(422)->assertJsonValidationErrors(['dados_pf.0.imovel_uf']);

    expect($r->json('success'))->toBeNull();
});

it('município pela metade também é recusado antes de ir à rede', function () {
    // A validação existe para um payload de 1000 alvos com lixo não virar rajada contra o portal.
    custoDaCertidao(imovelParaCertidao(['imovel_municipio' => 'Taquaritinga1']))
        ->assertStatus(422);
});
