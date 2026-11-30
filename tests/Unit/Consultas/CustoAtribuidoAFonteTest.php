<?php

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Provedores\RegistroCustoProvedor;

// Este arquivo grava no banco (usuário, chamada de fonte, custo de provedor) e não tinha
// transação: a linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * O custo tem de cair na FONTE que gastou, não na primeira da família.
 *
 * 🔴 Slug não identifica fonte: as 4 competências do TJRJ postam em `tjrj-certidoes/pedido`, as 5
 * do TJSP em `tribunal/tjsp/pedido-certidao`, as 3 do TJAL em `saj-certidoes/tjal/pedido` — elas se
 * distinguem pelos PARAMS. `FonteRegistry::chavePorSlug()` devolve a primeira, e por isso o ledger
 * carimbava a família inteira numa competência só: medido em 2026-09-18, R$ 2,40 de 10 pedidos do
 * TJSP inteiros em `certidao_tjsp_falencias`. O total sempre esteve certo; a ATRIBUIÇÃO, não — e é
 * dela que sai a margem por produto.
 */
beforeEach(function () {
    app(RegistroCustoProvedor::class)->esquecerContexto();
});

function respostaPaga(float $preco = 0.03): RespostaProvider
{
    return new RespostaProvider('sucesso', 200, ['data' => []], null, billable: false, price: $preco);
}

it('grava a fonte que quem executa informou, e não a que o slug sugere', function () {
    $ledger = app(RegistroCustoProvedor::class);
    $ledger->fonte('certidao_tjrj_fazendaria');

    $ledger->registrar('tjrj_certidoes', 'tjrj-certidoes/pedido', 'certidao_tjrj_civel', respostaPaga());

    $linha = DB::table('provedor_custos')->latest('id')->first();
    expect($linha->fonte_chave)->toBe('certidao_tjrj_fazendaria')
        ->and((float) $linha->custo_reais)->toBe(0.03);
});

it('sem ninguém informar, mantém o comportamento antigo (a chave do slug)', function () {
    app(RegistroCustoProvedor::class)->registrar(
        'tjrj_certidoes', 'tjrj-certidoes/pedido', 'certidao_tjrj_civel', respostaPaga()
    );

    expect(DB::table('provedor_custos')->latest('id')->first()->fonte_chave)->toBe('certidao_tjrj_civel');
});

it('esquecer o contexto limpa a fonte — a próxima chamada não herda a anterior', function () {
    $ledger = app(RegistroCustoProvedor::class);
    $ledger->fonte('certidao_tjrj_criminal');
    $ledger->esquecerContexto();

    $ledger->registrar('tjrj_certidoes', 'tjrj-certidoes/pedido', 'certidao_tjrj_civel', respostaPaga());

    expect(DB::table('provedor_custos')->latest('id')->first()->fonte_chave)->toBe('certidao_tjrj_civel');
});
