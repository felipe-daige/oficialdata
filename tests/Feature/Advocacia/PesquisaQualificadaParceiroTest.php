<?php

use App\Jobs\AndarPesquisaQualificadaJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/* Pesquisa qualificada pedida por parceiro isento (Ficha do Imóvel): preço do Gratuito, sem débito. */

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['consultas.registradores.qualificada.habilitado' => true, 'consultas.registradores.qualificada.somente_admin' => false,
        'consultas.registradores.qualificada.limite_pedidos' => -1]);
});

/** Conta parceira como a da Ficha: sem CPF/CNPJ, sem empresa própria, sem saldo. */
function pqpConta(): Account
{
    $u = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);

    return app(AccountService::class)->ensureForOwner($u)->account->fresh();
}

function pqpDados(array $mais = []): array
{
    return $mais + ['documento' => '529.982.247-25', 'nome' => 'Ana Souza', 'uf' => 'sp', 'municipio' => 'São Paulo', 'cartorios' => [2, 1]];
}

function pqpPreparo(array $ordinais = [1, 2], float $cada = 7.62): array
{
    return ['estado' => 'SUCESSO', 'total' => round($cada * count($ordinais), 2), 'saldo' => 200.0, 'pedido_permitido' => false,
        'cartorios' => array_map(fn ($n) => ['cidade' => 'SÃO PAULO - CAPITAL', 'numero' => $n, 'nome' => sprintf('%02dº Cartório', $n),
            'valor' => $cada - 0.09, 'iss' => 0.09, 'total' => $cada], $ordinais)];
}

function pqpCotada(Account $c, array $dados = [], array $ordinais = [1, 2], ?string $ref = null): CertidaoPedido
{
    $p = app(Q::class)->pedirCotacaoParceiro($c, pqpDados($dados), $ref);
    app(Q::class)->registrarCotacao($p, pqpPreparo($ordinais));

    return $p->fresh();
}

it('cota a R$ 0 sem empresa própria, com a pessoa pesquisada como alvo e a marca do parceiro', function () {
    $c = pqpConta();
    $p = app(Q::class)->pedirCotacaoParceiro($c, pqpDados(), 'ficha-1');

    expect($p->estado)->toBe(Q::COTANDO)->and($p->alvo_documento)->toBe('52998224725')
        ->and($p->alvo_contexto['cartorios'])->toBe([1, 2])
        ->and($p->correlacao['parceiro'])->toEqual(['conta' => $c->id, 'referencia' => 'ficha-1', 'isento' => true])
        ->and(SaldoTransacao::count())->toBe(0)->and(ConsultaLote::count())->toBe(0);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class);
});

it('a mesma pesquisa para outro cliente é outro pedido, e o protocolado recente não recusa', function () {
    $c = pqpConta();
    $a = pqpCotada($c, [], [1, 2], 'ficha-1');
    $a = app(Q::class)->confirmarParceiro($a, $c, $a->correlacao['versao'], 'ficha-1', 15.24);
    app(Q::class)->registrarProtocolo($a, '123456');
    $b = app(Q::class)->pedirCotacaoParceiro($c, pqpDados(), 'ficha-2');

    expect($b->id)->not->toBe($a->id)->and($b->estado)->toBe(Q::COTANDO);
});

it('o preço é o do Gratuito, mesmo com plano na conta parceira', function () {
    $c = pqpConta();
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $c->owner_user_id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => App\Models\AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0,
        'asaas_subscription_id' => 'sub_pqp', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);

    $p = pqpCotada($c, ['cartorios' => [1]], [1]);

    expect((float) $p->alvo_contexto['preco']['total'])->toBe(37.52)->and((float) $p->alvo_contexto['preco']['emolumento'])->toBe(7.62);
});

it('confirma sem débito num lote do parceiro a R$ 0 e manda enviar uma vez', function () {
    $c = pqpConta();
    $p = pqpCotada($c, ['cartorios' => [1]], [1]);

    $p = app(Q::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-1', 7.62);
    app(Q::class)->confirmarParceiro($p->fresh(), $c, $p->correlacao['versao'], 'ficha-1', 7.62);
    $lote = ConsultaLote::findOrFail($p->consulta_lote_id);

    expect($p->estado)->toBe(Q::ENVIANDO)->and(SaldoTransacao::count())->toBe(0)
        ->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)->and($lote->tab_id)->toBe('doc-ficha-1')
        ->and($lote->resultado_resumo['documento_parceiro'])->toEqual(['referencia' => 'ficha-1', 'doc' => 'qualificada', 'chave' => Q::TIPO,
            'preco' => ['taxa' => 29.9, 'execucao' => 0.0, 'emolumento' => 7.62, 'total' => 37.52]]);
    Queue::assertPushed(AndarPesquisaQualificadaJob::class, fn ($j) => true);
    expect(collect(Queue::pushedJobs()[AndarPesquisaQualificadaJob::class] ?? [])->count())->toBe(2); // cotar + enviar
});

it('recusa versão velha, cartório acima do pago, outra conta e preço vencido', function () {
    $c = pqpConta();
    $p = pqpCotada($c, ['cartorios' => [1]], [1]);
    $versao = $p->correlacao['versao'];

    expect(fn () => app(Q::class)->confirmarParceiro($p, $c, 'velha', 'ficha-1', 7.62))->toThrow(ValidationException::class, 'O preço mudou');
    expect(fn () => app(Q::class)->confirmarParceiro($p, $c, $versao, 'ficha-1', 7.00))->toThrow(ValidationException::class, 'O valor dos cartórios subiu');
    expect(fn () => app(Q::class)->confirmarParceiro($p, pqpConta(), $versao, 'ficha-1', 7.62))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->travel(61)->minutes();
    expect(fn () => app(Q::class)->confirmarParceiro($p, $c, $versao, 'ficha-1', 7.62))->toThrow(ValidationException::class, 'O preço venceu');
    expect(ConsultaLote::count())->toBe(0);
});

it('estorno sem ato do parceiro não credita a conta', function () {
    $c = pqpConta();
    $p = pqpCotada($c, ['cartorios' => [1]], [1]);
    $p = app(Q::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-1', 7.62);

    expect(app(Q::class)->estornarSemAto($p, 'o robô recusou antes do clique'))->toBeTrue()
        ->and(SaldoTransacao::count())->toBe(0)->and($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU);
});
