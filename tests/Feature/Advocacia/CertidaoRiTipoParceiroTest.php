<?php

use App\Jobs\AndarCertidaoRiTipoJob;
use App\Models\Account;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Cartorio\CertidaoRiTipoPedido as T;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/* Certidão por tipo pedida por parceiro isento (Ficha do Imóvel): requerente informado, preço do Gratuito, sem débito. */

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    config(['consultas.registradores.certidoes_tipo.habilitado' => true, 'consultas.registradores.certidoes_tipo.somente_admin' => false,
        'consultas.registradores.certidoes_tipo.limite_pedidos' => -1]);
});

/** Conta parceira como a da Ficha: sem CPF/CNPJ, sem empresa própria, sem saldo. */
function ctpConta(): Account
{
    $u = User::factory()->create(['credits' => 0, 'cpf' => null, 'cnpj' => null]);

    return app(AccountService::class)->ensureForOwner($u)->account->fresh();
}

function ctpDados(array $mais = []): array
{
    return $mais + ['produto' => 'registradores_certidao_onus', 'uf' => 'sp', 'municipio' => 'São Paulo', 'cartorio' => 1,
        'pedido_por' => '4', 'campos' => ['matricula' => '019.097']];
}

function ctpSolicitante(string $doc = '52998224725'): array
{
    return ['documento' => $doc, 'nome' => 'ANA SOUZA'];
}

function ctpCotada(Account $c, array $dados = [], ?string $ref = null, float $emolumento = 57.57): CertidaoPedido
{
    $p = app(T::class)->pedirCotacaoParceiro($c, ctpDados($dados), ctpSolicitante(), $ref);
    app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => $emolumento, 'prazo' => '5 Dia(s) útel(eis)', 'cns' => '111450']);

    return $p->fresh();
}

it('cota sem empresa própria, com o solicitante como requerente e a marca do parceiro', function () {
    $c = ctpConta();
    $p = app(T::class)->pedirCotacaoParceiro($c, ctpDados(), ctpSolicitante(), 'ficha-9');

    expect($p->estado)->toBe(T::COTANDO)->and($p->alvo_documento)->toBe('52998224725')
        ->and($p->correlacao['parceiro'])->toEqual(['conta' => $c->id, 'referencia' => 'ficha-9', 'isento' => true]);
    Queue::assertPushed(AndarCertidaoRiTipoJob::class);
});

it('dois pedidos iguais do parceiro são dois pedidos', function () {
    $c = ctpConta();
    $a = app(T::class)->pedirCotacaoParceiro($c, ctpDados(), ctpSolicitante());
    $b = app(T::class)->pedirCotacaoParceiro($c, ctpDados(), ctpSolicitante('11144477735'));

    expect($b->id)->not->toBe($a->id)->and(CertidaoPedido::whereIn('tipo', T::tipos())->count())->toBe(2);
});

it('o preço é o do Gratuito: 39,90 mais o cartório, sem execução, mesmo com plano na conta', function () {
    $c = ctpConta();
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    App\Models\AccountSubscription::create(['user_id' => $c->owner_user_id, 'subscription_plan_id' => App\Models\SubscriptionPlan::where('codigo', 'escritorio')->value('id'),
        'status' => App\Models\AccountSubscription::STATUS_ATIVA, 'ciclo' => 'mensal', 'creditos_inclusos_saldo' => 0, 'saldo_mensal_contratado' => 0,
        'asaas_subscription_id' => 'sub_ctp', 'iniciada_em' => now(), 'renova_em' => now()->addMonth()]);

    $p = ctpCotada($c);

    expect((float) $p->alvo_contexto['preco']['taxa_servico'])->toBe(39.9)->and((float) $p->alvo_contexto['preco']['total'])->toBe(97.47);
});

it('confirma sem débito, com o lote do parceiro e o resumo do documento', function () {
    $c = ctpConta();
    $p = ctpCotada($c);

    $p = app(T::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-5', 57.57)->fresh();
    $lote = ConsultaLote::findOrFail($p->consulta_lote_id);

    expect($p->estado)->toBe(T::ENVIANDO)->and(SaldoTransacao::count())->toBe(0)
        ->and($lote->origem)->toBe(ConsultaLote::ORIGEM_PARCEIRO)->and((float) $lote->creditos_cobrados)->toBe(0.0)->and($lote->tab_id)->toBe('doc-ficha-5')
        ->and($lote->resultado_resumo['documento_parceiro'])->toMatchArray(['referencia' => 'ficha-5', 'doc' => 'certidao', 'chave' => 'registradores_certidao_onus'])
        ->and($lote->resultado_resumo['documento_parceiro']['preco'])->toEqual(['taxa' => 39.9, 'execucao' => 0.0, 'emolumento' => 57.57, 'total' => 97.47])
        ->and(ConsultaResultado::where('consulta_lote_id', $lote->id)->exists())->toBeTrue()
        ->and($p->correlacao['parceiro']['referencia'])->toBe('ficha-5');
    Queue::assertPushed(AndarCertidaoRiTipoJob::class, fn ($j) => true);

    // Repetir não abre outro lote.
    app(T::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-5', 57.57);
    expect(ConsultaLote::count())->toBe(1);
});

it('recusa o cartório acima do que o cliente pagou', function () {
    $c = ctpConta();
    $p = ctpCotada($c, emolumento: 60.00);

    expect(fn () => app(T::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-5', 57.57))
        ->toThrow(ValidationException::class, 'O valor do cartório subiu');
    expect(ConsultaLote::count())->toBe(0);
});

it('confirmar a cotação de outra conta não serve', function () {
    $p = ctpCotada(ctpConta());

    expect(fn () => app(T::class)->confirmarParceiro($p, ctpConta(), $p->correlacao['versao'], 'ficha-5', 57.57))
        ->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
});

it('estorno sem ato do parceiro não credita a conta', function () {
    $c = ctpConta();
    $p = ctpCotada($c);
    $p = app(T::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-5', 57.57);

    expect(app(T::class)->estornarSemAto($p, 'robô recusou antes do ato'))->toBeTrue();
    expect($p->fresh()->estado)->toBe(CertidaoPedido::FALHOU)->and(SaldoTransacao::count())->toBe(0);
});

it('cotação em modo orçamento falha sem cobrança', function () {
    $c = ctpConta();
    $p = app(T::class)->pedirCotacaoParceiro($c, ctpDados(), ctpSolicitante());

    expect(fn () => app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'orcamento', 'emolumento' => 0]))
        ->toThrow(RuntimeException::class);
    expect(SaldoTransacao::count())->toBe(0);
});

it('a cotação pode nascer sem solicitante; a confirmação exige e grava quem pede', function () {
    $c = ctpConta();
    $p = app(T::class)->pedirCotacaoParceiro($c, ctpDados(), []);
    app(T::class)->registrarCotacao($p, ['estado' => 'SUCESSO', 'modo' => 'tabelado', 'emolumento' => 57.57, 'prazo' => '5 Dia(s) útel(eis)']);
    $p = $p->fresh();
    expect($p->alvo_documento)->toBe('');

    expect(fn () => app(T::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-5', 57.57))
        ->toThrow(ValidationException::class, 'Confira o CPF ou CNPJ de quem pede a certidão.');
    $p = app(T::class)->confirmarParceiro($p, $c, $p->correlacao['versao'], 'ficha-5', 57.57, ctpSolicitante())->fresh();

    expect($p->estado)->toBe(T::ENVIANDO)->and($p->alvo_documento)->toBe('52998224725')
        ->and(ConsultaResultado::where('consulta_lote_id', $p->consulta_lote_id)->value('alvo_documento'))->toBe('52998224725');
});
