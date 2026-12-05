<?php

use App\Models\IntegracaoStatus;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Saude\FonteSaudeService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 O BREAKER NÃO PODE DERRUBAR UM INSUMO QUE NÃO CUSTA NADA.
 *
 * O `cadastro` (minhareceita, R$ 0 para nós e R$ 0 para o cliente) não é produto: é o que traz UF,
 * município e data de início para as ~41 fontes PJ que decidem aplicabilidade por esses campos.
 * Quando o breaker o derruba, ele não deixa de entregar só a si mesmo — leva junto a CND Municipal,
 * a CEAT e o Valores a Receber, que passam a cair em `nao_aplicavel` por falta de um dado gratuito.
 *
 * Foi o que aconteceu nos lotes #653 e #658 (2026-09-15): `fonte_saude_eventos` registra
 * `operacional→fora` em 2026-09-14 04:00:12 ("3 alvos distintos falharam em 10 min, códigos
 * 400/400/400") e a volta para `degradado` só em 2026-09-15 19:30. Os dois lotes rodaram no meio da
 * janela. A minhareceita, medida no dia seguinte, respondia normalmente os três CNPJs.
 *
 * O breaker existe para não queimar chamada PAGA numa origem morta. Onde não há nada a queimar, o
 * custo de tentar é o tempo de uma requisição; o de não tentar foi uma entrega perdida.
 */
beforeEach(function () {
    config()->set('consultas.fontes_pausadas', []);
    FonteSaudeService::esquecerMemo();
});

function derrubarNoBreaker(string $chave, string $nome): void
{
    IntegracaoStatus::query()->updateOrCreate(
        ['chave' => $chave],
        ['nome' => $nome, 'grupo' => 'consultas', 'status' => IntegracaoStatus::STATUS_FORA],
    );
    FonteSaudeService::esquecerMemo();
}

it('cadastro grátis continua no lote com o breaker aberto', function () {
    $registry = app(FonteRegistry::class);

    derrubarNoBreaker('cadastro', 'Cadastro CNPJ');

    $chaves = array_map(fn ($f) => $f->chave(), $registry->fontesDe(['dados_cadastrais'], 'PJ'));

    expect($chaves)->toContain('cadastro');
    // E não aparece como "fora do ar" para o job carimbar: ela vai ser CHAMADA.
    expect($registry->fontesForaDoArDe(['dados_cadastrais'], 'PJ'))->toBeEmpty();
    expect($registry->indisponivel('cadastro'))->toBeFalse();
});

it('a pausa por env continua derrubando o cadastro — kill-switch é decisão humana', function () {
    // Breaker é suspeita automática, feita para ser desmentida por uma chamada. Pausa é alguém
    // mandando não chamar. Isentar as duas faria o kill-switch deixar de desligar.
    $registry = app(FonteRegistry::class);

    config()->set('consultas.fontes_pausadas', ['cadastro']);

    expect($registry->indisponivel('cadastro'))->toBeTrue();
    expect($registry->fontesDe(['dados_cadastrais'], 'PJ'))->toBeEmpty();
    expect($registry->fontesForaDoArDe(['dados_cadastrais'], 'PJ'))->toHaveCount(1);
});

it('fonte VENDIDA de provedor grátis continua sujeita ao breaker', function () {
    // A isenção é do que não cobra de ninguém, não do provedor ser grátis: com dinheiro do cliente
    // em jogo, o breaker volta a mandar. A `participacao_societaria` deixou de ser o exemplo em
    // 12/10/2026 (ficou R$ 0 ao cliente); o e-SAJ é provedor grátis e a busca é vendida (R$ 3,90 no
    // Gratuito). 🔴 Vermelho desde que o preço saiu da fonte para o catálogo: `insumoGratuito()`
    // lê `custoCreditos()` (0 no e-SAJ) em vez do preço de venda. Decisão pendente (05/12/2026).
    $registry = app(FonteRegistry::class);

    expect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('tjsp_esaj_primeiro_grau'))->toBeGreaterThan(0.0);

    derrubarNoBreaker('tjsp_esaj_primeiro_grau', 'TJSP 1º grau');

    expect($registry->indisponivel('tjsp_esaj_primeiro_grau'))->toBeTrue();
});
