<?php

use App\Jobs\AvisarPedidoAcessoApiAdminJob;
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\User;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\PedidoAcessoApi;
use App\Services\Assistente\ClassificarTurno;
use App\Services\Assistente\FerramentasAssistente;
use App\Support\Api\FaixaPrecoApi;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    // Tudo aqui é leitura de config + registry e escrita local: nenhuma origem externa.
    Http::preventStrayRequests();
});

// ---- schema ----------------------------------------------------------------------------------

it('accounts tem as colunas do pedido de liberação da API', function () {
    expect(Schema::hasColumns('accounts', ['api_pedida_em', 'api_pedida_por']))->toBeTrue();
});

// ---- pedido de liberação -----------------------------------------------------------------------

/** Helpers com prefixo próprio: helper de Pest é global e colide entre arquivos da suíte. */
function capiDono(): User
{
    $dono = User::factory()->create();
    Account::create(['owner_user_id' => $dono->id, 'nome' => 'Conta '.$dono->id]);

    return $dono->fresh();
}

it('registra o pedido uma vez e avisa o admin', function () {
    Queue::fake();
    $dono = capiDono();

    $r = app(PedidoAcessoApi::class)->registrar($dono, null, 'chat');

    expect($r['acesso'])->toBe('pedido_registrado')
        ->and($dono->ownedAccount()->first()->api_pedida_em)->not->toBeNull()
        ->and($dono->ownedAccount()->first()->api_pedida_por)->toBe($dono->id);
    Queue::assertPushed(AvisarPedidoAcessoApiAdminJob::class, 1);
});

it('segundo pedido não grava nem avisa de novo', function () {
    Queue::fake();
    $dono = capiDono();
    app(PedidoAcessoApi::class)->registrar($dono, null, 'chat');
    $primeira = $dono->ownedAccount()->first()->api_pedida_em;

    $r = app(PedidoAcessoApi::class)->registrar($dono, null, 'tela');

    expect($r['acesso'])->toBe('pedido_registrado')
        ->and($dono->ownedAccount()->first()->api_pedida_em->equalTo($primeira))->toBeTrue();
    Queue::assertPushed(AvisarPedidoAcessoApiAdminJob::class, 1);
});

it('conta já liberada devolve liberada e não avisa', function () {
    Queue::fake();
    $dono = capiDono();
    $dono->ownedAccount()->first()->forceFill(['api_liberada_em' => now()])->save();

    $r = app(PedidoAcessoApi::class)->registrar($dono, null, 'chat');

    expect($r['acesso'])->toBe('liberada')
        ->and($dono->ownedAccount()->first()->api_pedida_em)->toBeNull();
    Queue::assertNothingPushed();
});

it('membro não registra pedido', function () {
    Queue::fake();
    $dono = capiDono();
    $membro = User::factory()->create();

    $r = app(PedidoAcessoApi::class)->registrar($dono, $membro, 'chat');

    expect($r['acesso'])->toBe('nao_responsavel')
        ->and($dono->ownedAccount()->first()->api_pedida_em)->toBeNull();
    Queue::assertNothingPushed();
});

it('situação descreve conta pendente sem token nem plano integrador', function () {
    $dono = capiDono();

    $s = app(PedidoAcessoApi::class)->situacao($dono, null);

    expect($s)->toMatchArray(['acesso' => 'pendente', 'pedido_em' => null, 'liberada_em' => null,
        'token_ativo' => false, 'plano_integrador' => false]);
});

// ---- ferramenta catalogo_apis ------------------------------------------------------------------

/** Ator 1 com conta própria (o gate do piloto exige ator = dono = 1). */
function capiAtor(): User
{
    $u = User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
    if (! $u->ownedAccount()->exists()) {
        Account::create(['owner_user_id' => $u->id, 'nome' => 'Conta 1']);
    }

    return $u->fresh();
}

function capiRequest(User $user): Request
{
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('capi-test');
    $session->start();
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function capiChamar(string $ferramenta, array $args, ?User $user = null): array
{
    return app(FerramentasAssistente::class)->executar($ferramenta, $args, capiRequest($user ?? capiAtor()));
}

it('panorama lista só APIs abertas com os dois degraus de preço', function () {
    $r = capiChamar('catalogo_apis', ['slug' => '']);

    expect($r['tipo'])->toBe('catalogo_apis')->and($r['doc_url'])->toBe('/apis');
    $apis = collect($r['grupos'])->flatMap(fn ($g) => $g['apis']);
    expect($r['total'])->toBe($apis->count())->and($apis->count())->toBeGreaterThan(5);
    $ppb = $apis->firstWhere('slug', 'pesquisa-previa-bens');
    expect($ppb)->not->toBeNull()
        ->and($ppb['preco_avulso'])->toBe(29.90)->and($ppb['preco_atacado'])->toBe(4.90)
        ->and($ppb['faixas'])->toBe(['padrao' => 29.90, 'volume' => 14.90, 'atacado' => 4.90])->and($ppb['cartorio'])->toBeTrue()
        ->and($ppb)->not->toHaveKey('preco_integrador');
    $catalogo = app(CatalogoApisProprias::class);
    foreach ($apis as $a) {
        expect($catalogo->porSlug($a['slug'])?->integravel())->toBeTrue("{$a['slug']} não é integrável");
    }
    expect($r['conta'])->toHaveKeys(['acesso', 'token_ativo', 'volume_mensal'])->not->toHaveKey('integrador')
        ->and($r['conta']['volume_mensal'])->toBe([
            'cartorio' => ['no_mes' => 0, 'faixa' => 'padrao'], 'consultas' => ['no_mes' => 0, 'faixa' => 'padrao'],
        ]);
});

it('detalhe de visualizacao-matricula traz parâmetros, caminho e taxas de cartório', function () {
    $r = capiChamar('catalogo_apis', ['slug' => 'visualizacao-matricula']);

    expect($r['api']['caminho'])->toBe('/v1/consultas/visualizacao-matricula')
        ->and($r['api']['metodo'])->toBe('POST')
        ->and($r['api']['cartorio']['taxa_avulsa'])->toBe(29.9)
        ->and($r['api']['cartorio']['faixas'])->toBe(['padrao' => 29.9, 'volume' => 14.9, 'atacado' => 4.9])
        ->and($r['api']['parametros'])->not->toBeEmpty()
        ->and($r['api']['parametros'][0])->toHaveKeys(['nome', 'obrigatorio', 'descricao'])
        ->and($r['api']['doc_url'])->toStartWith('/apis/');
});

it('detalhe de API de faixa própria usa FaixaPrecoApi', function () {
    $r = capiChamar('catalogo_apis', ['slug' => 'cndt']);

    expect($r['api']['preco_avulso'])->toBe(FaixaPrecoApi::escada('cndt')['padrao'])
        ->and($r['api']['faixas'])->toBe(FaixaPrecoApi::escada('cndt'))
        ->and($r['api']['preco_atacado'])->toBe(FaixaPrecoApi::escada('cndt')['atacado'])
        ->and($r['api']['cartorio'])->toBeNull();
});

it('slug desconhecido devolve erro com slugs válidos', function () {
    $r = capiChamar('catalogo_apis', ['slug' => 'nao-existe']);

    expect($r['erro'])->not->toBeEmpty()->and($r['slugs_validos'])->toContain('cndt');
});

it('conta liberada vê acesso liberada e tokens_url', function () {
    $ator = capiAtor();
    $ator->ownedAccount()->first()->forceFill(['api_liberada_em' => now()])->save();

    $r = capiChamar('catalogo_apis', ['slug' => ''], $ator);

    expect($r['conta']['acesso'])->toBe('liberada')->and($r['tokens_url'])->toBe('/app/apis/tokens');
});

it('preço desta conta inclui o preço próprio da fonte', function () {
    $r = capiChamar('catalogo_apis', ['slug' => 'protestos']);

    expect($r['api']['preco_conta'])->toBe(FaixaPrecoApi::precoDe('protestos', false, 1))
        ->and($r['api']['preco_conta'])->toBeGreaterThanOrEqual($r['api']['preco_atacado']);
});

// ---- ação pedir_acesso_api ---------------------------------------------------------------------

it('prévia só traz confirmação quando a conta está pendente', function () {
    $ator = capiAtor();
    $ator->ownedAccount()->first()->forceFill(['api_liberada_em' => null, 'api_pedida_em' => null])->save();

    $pendente = capiChamar('pedir_acesso_api', ['motivo' => 'integrar ao ERP'], $ator);
    expect($pendente['tipo'])->toBe('pedido_acesso_api')->and($pendente['confirmacao'])->toHaveLength(48)
        ->and($pendente['conta']['acesso'])->toBe('pendente');

    $ator->ownedAccount()->first()->forceFill(['api_liberada_em' => now()])->save();
    $liberada = capiChamar('pedir_acesso_api', ['motivo' => ''], $ator);
    expect($liberada)->not->toHaveKey('confirmacao')->and($liberada['conta']['acesso'])->toBe('liberada');
});

it('confirmar registra o pedido uma vez e a segunda confirmação dá 409', function () {
    Queue::fake();
    $ator = capiAtor();
    $ator->ownedAccount()->first()->forceFill(['api_liberada_em' => null, 'api_pedida_em' => null])->save();
    $r = capiChamar('pedir_acesso_api', ['motivo' => ''], $ator);

    $ok = $this->actingAs($ator)->postJson('/app/assistente/api/confirmar', ['confirmacao' => $r['confirmacao'], 'confirmado' => true])->assertOk()->json();

    expect($ok['url'])->toBe('/app/apis')->and($ator->ownedAccount()->first()->api_pedida_em)->not->toBeNull();
    Queue::assertPushed(AvisarPedidoAcessoApiAdminJob::class, 1);
    $this->actingAs($ator)->postJson('/app/assistente/api/confirmar', ['confirmacao' => $r['confirmacao'], 'confirmado' => true])->assertStatus(409);
});

it('tela /app/apis registra pedido do dono e recusa membro', function () {
    Queue::fake();
    $dono = capiDono();

    $this->actingAs($dono)->post('/app/apis/acesso')->assertRedirect();
    expect($dono->ownedAccount()->first()->api_pedida_em)->not->toBeNull();
    Queue::assertPushed(AvisarPedidoAcessoApiAdminJob::class, 1);

    $membro = User::factory()->create();
    AccountMember::create(['account_id' => $dono->ownedAccount()->first()->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_LEITURA, 'permissoes' => [], 'entrou_em' => now()]);
    $this->actingAs($membro)->post('/app/apis/acesso')->assertStatus(403);
});

// ---- navegação e classificação -----------------------------------------------------------------

it('abrir_tela apis_tokens só sai com conta liberada', function () {
    $ator = capiAtor();
    $ator->ownedAccount()->first()->forceFill(['api_liberada_em' => null])->save();
    expect(capiChamar('abrir_tela', ['tela' => 'apis_tokens'], $ator)['indisponivel'] ?? false)->toBeTrue();

    $ator->ownedAccount()->first()->forceFill(['api_liberada_em' => now()])->save();
    expect(capiChamar('abrir_tela', ['tela' => 'apis_tokens'], $ator)['url'])->toBe('/app/apis/tokens');
    expect(capiChamar('abrir_tela', ['tela' => 'apis'], $ator)['url'])->toBe('/app/apis');
    // Integrador fora da venda (07/12/2026): a Clara não oferece mais a tela de assinar.
    expect(fn () => capiChamar('abrir_tela', ['tela' => 'planos_integrador'], $ator))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('turno com catalogo_apis classifica intenção api', function () {
    $d = ClassificarTurno::dados(['resultados' => [['ferramenta' => 'catalogo_apis', 'resultado' => ['tipo' => 'catalogo_apis']]]], 10);

    expect($d['intencao'])->toBe('api')->and($d['converteu'])->toBeTrue();
});

it('descrição de parâmetro vai curta e sem markdown ou emoji', function () {
    $r = capiChamar('catalogo_apis', ['slug' => 'visualizacao-matricula']);

    foreach ($r['api']['parametros'] as $p) {
        expect($p['descricao'])->not->toContain('**')->not->toContain('`')->not->toContain('🔴')
            ->and(mb_strlen($p['descricao']))->toBeLessThanOrEqual(160);
    }
});
