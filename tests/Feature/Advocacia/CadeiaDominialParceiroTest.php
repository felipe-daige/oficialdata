<?php

use App\Jobs\AndarCadeiaDominialJob;
use App\Jobs\QuitarCadeiaDominialJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\CadeiaDominialOrcamentoNotification;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Cartorio\CadeiaDominialRobo;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial as O;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/* Cadeia dominial pedida por parceiro isento (Ficha do Imóvel): requerente informado, preço do Gratuito, sem débito. */

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Notification::fake();
    config(['consultas.registradores.cadeia_dominial.habilitado' => true]);
});

function cadpConta(): Account
{
    $u = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);

    return app(AccountService::class)->ensureForOwner($u)->account->fresh();
}

function cadpAlvo(): array
{
    return ['imovel_uf' => 'SP', 'imovel_municipio' => 'Taquaritinga', 'imovel_cartorio' => 1, 'imovel_matricula' => '1000'];
}

function cadpSolicitante(): array
{
    return ['documento' => '52998224725', 'nome' => 'ANA SOUZA'];
}

function cadpOrcada(Account $c, string $ref = 'ficha-1', float $emolumento = 153.96): CertidaoPedido
{
    $s = app(O::class);
    $p = $s->solicitarParceiro($c, cadpAlvo(), cadpSolicitante(), $ref);
    $s->registrarProtocolo($p, 'P26110644881D');
    $s->registrarOrcamento($p, $emolumento, now());

    return $p->fresh();
}

it('pede a R$ 0 sem empresa própria, num lote do parceiro com a referência', function () {
    $c = cadpConta();
    $p = app(O::class)->solicitarParceiro($c, cadpAlvo(), cadpSolicitante(), 'ficha-1');
    $lote = ConsultaLote::findOrFail($p->consulta_lote_id);

    expect($p->estado)->toBe(O::COTANDO)->and($p->alvo_documento)->toBe('52998224725')
        ->and($p->correlacao['parceiro'])->toEqual(['conta' => $c->id, 'referencia' => 'ficha-1', 'isento' => true])
        ->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)->and($lote->tab_id)->toBe('doc-ficha-1')
        ->and($lote->resultado_resumo['documento_parceiro'])->toMatchArray(['referencia' => 'ficha-1', 'doc' => 'cadeia', 'chave' => 'registradores_cadeia_dominial'])
        ->and(SaldoTransacao::count())->toBe(0);
    Queue::assertPushed(AndarCadeiaDominialJob::class);
});

it('a mesma referência devolve o mesmo pedido; outro cliente com o mesmo imóvel é outro pedido', function () {
    $c = cadpConta();
    $a = app(O::class)->solicitarParceiro($c, cadpAlvo(), cadpSolicitante(), 'ficha-1');
    $b = app(O::class)->solicitarParceiro($c, cadpAlvo(), cadpSolicitante(), 'ficha-1');
    $outro = app(O::class)->solicitarParceiro($c, cadpAlvo(), cadpSolicitante(), 'ficha-2');

    expect($b->id)->toBe($a->id)->and($outro->id)->not->toBe($a->id)->and(ConsultaLote::count())->toBe(2);
});

it('o orçamento sai pelo preço do Gratuito e vai também para o resumo do lote', function () {
    $c = cadpConta();
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $c->owner_user_id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => App\Models\AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0,
        'asaas_subscription_id' => 'sub_cad', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);

    $p = cadpOrcada($c);

    expect((float) $p->correlacao['orcamento']['total'])->toBe(214.34)->and((float) $p->correlacao['orcamento']['taxa'])->toBe(60.38)
        ->and(ConsultaLote::findOrFail($p->consulta_lote_id)->resultado_resumo['documento_parceiro']['preco'])
        ->toEqual(['taxa' => 59.9, 'execucao' => 0.48, 'emolumento' => 153.96, 'total' => 214.34]);
});

it('aprova sem débito e manda quitar uma vez', function () {
    $c = cadpConta();
    $p = cadpOrcada($c);

    $p = app(O::class)->aprovarParceiro($p, $c, $p->correlacao['orcamento']['versao'], 153.96)->fresh();
    app(O::class)->aprovarParceiro($p, $c, $p->correlacao['orcamento']['versao'], 153.96);

    expect($p->estado)->toBe(O::QUITANDO)->and(SaldoTransacao::count())->toBe(0);
    Queue::assertPushed(QuitarCadeiaDominialJob::class, 1);
});

it('recusa versão velha, prazo vencido, cartório acima do pago e outra conta', function () {
    $c = cadpConta();
    $p = cadpOrcada($c);
    $versao = $p->correlacao['orcamento']['versao'];

    expect(fn () => app(O::class)->aprovarParceiro($p, $c, 'velha', 153.96))->toThrow(ValidationException::class, 'O orçamento mudou');
    expect(fn () => app(O::class)->aprovarParceiro($p, $c, $versao, 150.00))->toThrow(ValidationException::class, 'O valor do cartório subiu');
    expect(fn () => app(O::class)->aprovarParceiro($p, cadpConta(), $versao, 153.96))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->travel(3)->days();
    expect(fn () => app(O::class)->aprovarParceiro($p, $c, $versao, 153.96))->toThrow(ValidationException::class, 'O orçamento venceu');
    Queue::assertNotPushed(QuitarCadeiaDominialJob::class);
});

it('estorno sem ato do parceiro não credita a conta', function () {
    $c = cadpConta();
    $p = cadpOrcada($c);
    $p = app(O::class)->aprovarParceiro($p, $c, $p->correlacao['orcamento']['versao'], 153.96);

    app(O::class)->estornarSemAto($p, 'o robô recusou antes do clique');

    expect(SaldoTransacao::count())->toBe(0)->and($p->fresh()->estado)->toBe(O::CANCELADO);
});

it('o aviso do orçamento não vai por e-mail à conta parceira: quem avisa o cliente é o parceiro', function () {
    $c = cadpConta();
    $p = cadpOrcada($c);

    app(CadeiaDominialRobo::class)->avisar($p, 'orcado');

    Notification::assertNotSentTo(User::findOrFail($c->owner_user_id), CadeiaDominialOrcamentoNotification::class);
});
