<?php

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\ConsumoApiService;
use App\Support\AbasConta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function loteApi(User $dono, string $fonte, float $preco, ?string $origem = ConsultaLote::ORIGEM_API): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $dono->id,
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'origem' => $origem,
        'fontes_selecionadas' => [$fonte],
        'total_participantes' => 1,
        'creditos_cobrados' => $preco,
        'processado_em' => now(),
    ]);
}

it('a aba aparece na família "Minha conta" e aponta para a tela que já existia', function () {
    $ids = array_column(AbasConta::conta(), 'id');
    expect($ids)->toContain('api');

    $aba = collect(AbasConta::conta())->firstWhere('id', 'api');
    expect($aba['label'])->toBe('API e consumo');
    // 🔴 URI preservada: a tela já vivia neste endereço, está no Ctrl+K e pode estar em favorito
    // de integrador. A aba é navegação, não rota.
    expect($aba['href'])->toBe('/app/apis/tokens');
});

it('conta só o que passou pela API — o que foi feito na tela tem outra tela', function () {
    $dono = User::factory()->create();
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);

    loteApi($dono, 'registradores_certidao', 96.83);
    loteApi($dono, 'registradores_matricula', 28.85);
    // Mesma fonte, feita na TELA: responde outra pergunta e não entra.
    loteApi($dono, 'registradores_certidao', 96.83, origem: null);

    $r = app(ConsumoApiService::class)->resumo($dono, app(CatalogoApisProprias::class));

    expect($r['consultas'])->toBe(2);
    expect($r['gasto_bruto'])->toBe(125.68);
});

it('o total é LÍQUIDO: o estorno desconta', function () {
    $dono = User::factory()->create();
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);

    $lote = loteApi($dono, 'registradores_certidao', 96.83);

    // Fonte que falha é estornada no fechamento. Mostrar só o débito deixaria este total acima do
    // extrato de saldo — e o cliente estaria certo ao reclamar.
    SaldoTransacao::create([
        'user_id' => $dono->id,
        'amount' => 96.83,
        'balance_after' => 0,
        'type' => 'consulta_refund',
        'description' => 'Estorno',
        'source_type' => ConsultaLote::class,
        'source_id' => $lote->id,
    ]);

    $r = app(ConsumoApiService::class)->resumo($dono, app(CatalogoApisProprias::class));

    expect($r['gasto_bruto'])->toBe(96.83);
    expect($r['estornado'])->toBe(96.83);
    expect($r['gasto_liquido'])->toBe(0.0);
});

it('mostra o NOME da API, nunca a chave crua', function () {
    $dono = User::factory()->create();
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);
    loteApi($dono, 'registradores_certidao', 96.83);

    $r = app(ConsumoApiService::class)->resumo($dono, app(CatalogoApisProprias::class));

    // O cliente comprou "Certidão de Inteiro Teor", não `registradores_certidao`.
    expect($r['por_api'][0]['nome'])->toBe('Certidão de Inteiro Teor');
    expect($r['por_api'][0]['slug'])->toBe('certidao-inteiro-teor');
    expect($r['recentes'][0]['protocolo'])->toBeString();
});

it('não vaza consumo de outra conta', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    app(AccountService::class)->ensureForOwner($a);
    liberarApiTeste($a);
    app(AccountService::class)->ensureForOwner($b);
    liberarApiTeste($b);

    loteApi($b, 'registradores_certidao', 96.83);

    expect(app(ConsumoApiService::class)->resumo($a, app(CatalogoApisProprias::class))['consultas'])->toBe(0);
});

it('sem uso, responde vazio sem quebrar', function () {
    $dono = User::factory()->create();
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);

    $r = app(ConsumoApiService::class)->resumo($dono, app(CatalogoApisProprias::class));

    expect($r['tem_uso'])->toBeFalse();
    expect($r['gasto_liquido'])->toBe(0.0);
    expect($r['por_api'])->toBe([]);
});

it('a tela renderiza o consumo para o dono', function () {
    $dono = User::factory()->create();
    assinarPlanoTeste($dono);
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);
    loteApi($dono, 'registradores_certidao', 96.83);

    $this->actingAs($dono)->get('/app/apis/tokens')
        ->assertOk()
        ->assertSee('Consumo pela API', false)
        ->assertSee('Certidão de Inteiro Teor', false)
        ->assertSee('96,83', false);
});

/*
| Consumo no topo (2026-10-16): no fim da tela ele ficava escondido atrás dos tokens e do webhook.
| A faixa resume; o detalhe (por API e últimas chamadas) continua embaixo, a um clique.
*/

it('o resumo do consumo aparece no topo, antes dos tokens', function () {
    $dono = User::factory()->create();
    assinarPlanoTeste($dono);
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);
    loteApi($dono, 'registradores_certidao', 96.83);

    $html = $this->actingAs($dono)->get('/app/apis/tokens')->assertOk()->getContent();

    $resumo = strpos($html, 'data-tk-resumo');
    $tokens = strpos($html, 'Tokens ativos');

    expect($resumo)->not->toBeFalse()
        ->and($resumo)->toBeLessThan($tokens)
        ->and(substr($html, $resumo, $tokens - $resumo))->toContain('96,83')
        ->and($html)->toContain('id="tk-consumo"');
});

it('sem uso, o topo leva uma linha só e o detalhe some', function () {
    $dono = User::factory()->create();
    assinarPlanoTeste($dono);
    app(AccountService::class)->ensureForOwner($dono);
    liberarApiTeste($dono);

    $html = $this->actingAs($dono)->get('/app/apis/tokens')->assertOk()->getContent();

    $resumo = strpos($html, 'data-tk-resumo');

    expect($resumo)->not->toBeFalse()
        ->and(substr($html, $resumo, strpos($html, 'Tokens ativos') - $resumo))->toContain('Nenhuma consulta por API')
        ->and($html)->not->toContain('id="tk-consumo"');
});
