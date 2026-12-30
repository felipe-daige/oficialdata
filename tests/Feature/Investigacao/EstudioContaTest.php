<?php

use App\Http\Controllers\Dashboard\EstudioContaController;
use App\Models\Account;
use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\FranquiaConsumoRegistro;
use App\Models\MercadoPagoPayment;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\PricingCatalogService;
use App\Support\AccountContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->titular = User::factory()->create(['is_admin' => true, 'telefone_verificado_em' => null, 'cpf' => '52998224725']);
    $this->actingAs($this->titular);
});

afterEach(fn () => Http::assertNothingSent());

it('usa apenas as confirmações do login e omite aparelhos fora do driver de banco', function () {
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()
        ->assertJsonPath('aparelhos', null)->assertJsonPath('cpf', '52998224725')
        ->assertJsonPath('celular_confirmado', false)->assertJsonPath('cpf_conferido', false)
        ->assertJsonPath('verificado', $this->titular->hasVerifiedEmail());
});

it('fecha os dados pessoais para fora do piloto', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->getJson('/app/investigacao/estudio/conta')->assertForbidden();
});

it('lista apenas sessões ativas e encerra apenas as outras do titular com senha', function () {
    config(['session.driver' => 'database', 'session.table' => 'sessions']);
    $outra = User::factory()->create();
    $atual = session()->getId();
    $this->withCredentials()->withCookie(config('session.cookie'), $atual);
    foreach ([$atual, 'outro', 'expirado', 'vizinho'] as $id) {
        DB::table('sessions')->insert([
            'id' => $id, 'payload' => 'privado', 'user_id' => $id === 'vizinho' ? $outra->id : $this->titular->id,
            'last_activity' => $id === 'expirado' ? 0 : time(),
        ]);
    }
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()
        ->assertJsonCount(2, 'aparelhos')->assertJsonMissingPath('aparelhos.0.id')->assertDontSee('privado');
    $this->deleteJson('/app/investigacao/estudio/conta/aparelhos')->assertUnprocessable();
    $this->assertDatabaseHas('sessions', ['id' => 'outro']);
    $this->deleteJson('/app/investigacao/estudio/conta/aparelhos', ['current_password' => 'password'])->assertOk();
    $this->assertDatabaseMissing('sessions', ['id' => 'outro']);
    $this->assertDatabaseHas('sessions', ['id' => 'vizinho']);
    $this->assertDatabaseHas('sessions', ['id' => $atual]);
});

it('filtra o extrato do titular sem consultar o gateway', function () {
    $outro = User::factory()->create();
    foreach ([[$this->titular, 100, 'Depósito próprio'], [$this->titular, -20, 'Consulta própria'], [$outro, 90, 'Depósito alheio']] as [$user, $valor, $descricao]) {
        \App\Models\SaldoTransacao::create([
            'user_id' => $user->id, 'amount' => $valor, 'balance_after' => 100,
            'type' => $valor > 0 ? 'purchase' : 'consulta', 'description' => $descricao,
        ]);
    }
    $this->getJson('/app/investigacao/estudio/conta/saldo?mostrar=entradas')->assertOk()
        ->assertJsonCount(1, 'extrato')->assertJsonPath('extrato.0.descricao', 'Depósito próprio');
    $this->getJson('/app/investigacao/estudio/conta/saldo?mostrar=saidas')->assertOk()
        ->assertJsonCount(1, 'extrato')->assertJsonPath('extrato.0.descricao', 'Consulta própria');
});

function contaResultadoCpf(User $dono, string $cpf, array $bloco): void
{
    $lote = ConsultaLote::create(['user_id' => $dono->id, 'status' => 'concluido', 'total_participantes' => 1]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'alvo_tipo' => 'cpf', 'alvo_documento' => $cpf, 'resultado_dados' => ['cadastro_pf' => $bloco],
    ]);
}

it('mostra o CPF conferido só com resultado da Receita já gravado na conta, sem consultar nada', function () {
    $this->titular->forceFill(['name' => 'Marina', 'sobrenome' => 'Costa'])->save();
    $lotes = ConsultaLote::count();
    // Situação irregular, outro nome e outra conta não conferem o cadastro.
    contaResultadoCpf($this->titular, '52998224725', ['situacao_cadastral' => 'SUSPENSA', 'nome' => 'MARINA COSTA']);
    contaResultadoCpf($this->titular, '52998224725', ['situacao_cadastral' => 'REGULAR', 'nome' => 'OUTRA PESSOA']);
    contaResultadoCpf(User::factory()->create(), '52998224725', ['situacao_cadastral' => 'REGULAR', 'nome' => 'MARINA COSTA']);
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()->assertJsonPath('cpf_conferido', false);

    contaResultadoCpf($this->titular, '52998224725', ['situacao_cadastral' => 'REGULAR', 'nome' => 'MARINA COSTA']);
    $this->getJson('/app/investigacao/estudio/conta')->assertOk()->assertJsonPath('cpf_conferido', true);
    expect(ConsultaLote::count())->toBe($lotes + 4);
});

it('junta ao extrato o que a cota cobriu e diz por onde entrou o depósito', function () {
    $user = usuarioNoPlano('profissional');
    $user->forceFill(['is_admin' => true])->save();
    $this->actingAs($user);
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta']);
    $alvo = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '52998224725', 'razao_social' => 'Rafael Duarte']);
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1]);
    FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1,
        'fonte_chave' => 'certidao_stj', 'alvo_chave' => 'participante:'.$alvo->id, 'consulta_lote_id' => $lote->id,
        'created_at' => now()->subDay()]);
    // Contador de volume e cota estornada não são uso da cota.
    FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'volume_api', 'unidades' => 1,
        'fonte_chave' => 'cndt', 'alvo_chave' => 'x', 'created_at' => now()]);
    FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1,
        'fonte_chave' => 'cndt', 'alvo_chave' => 'x', 'estornado_em' => now(), 'created_at' => now()]);
    $pagamento = MercadoPagoPayment::forceCreate(['user_id' => $user->id, 'gateway' => 'asaas', 'mp_payment_id' => 'pay_teste',
        'status' => 'approved', 'valor' => 100, 'creditos' => 100, 'payment_method' => 'credit_card', 'pacote' => 'avulso', 'idempotency_key' => 'teste-cartao']);
    SaldoTransacao::create(['user_id' => $user->id, 'amount' => 100, 'balance_after' => 100, 'type' => 'purchase',
        'description' => 'Depósito', 'source_type' => MercadoPagoPayment::class, 'source_id' => $pagamento->id]);

    $saldo = $this->getJson('/app/investigacao/estudio/conta/saldo')->assertOk()
        ->assertJsonCount(2, 'extrato')
        ->assertJsonPath('extrato.0.descricao', 'Depósito por Cartão')->assertJsonPath('extrato.0.meio', 'cartao')
        ->assertJsonPath('extrato.1.valor', 0)->assertJsonPath('extrato.1.cota', 'Cota do Dia')
        ->assertJsonPath('extrato.1.descricao', \App\Support\NomeFonte::de('certidao_stj').', Rafael Duarte')
        ->assertJsonPath('fora_da_cota', 'R$ 0,50 por consulta')
        ->assertJsonMissingPath('extrato.0.quando');
    expect($saldo->json('renova_em'))->toMatch('/^\d{2}\/\d{2}\/\d{4}$/');
    $this->getJson('/app/investigacao/estudio/conta/saldo?mostrar=entradas')->assertOk()->assertJsonCount(1, 'extrato');
});

/** Membro da conta do titular, com o contexto resolvido como no request dele. */
function contaMembro(User $dono, ?float $cota = null): array
{
    $conta = Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta']);
    $membro = User::factory()->create(['is_admin' => true]);
    AccountMember::where('user_id', $membro->id)->delete();
    $membership = AccountMember::create(['account_id' => $conta->id, 'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_OPERADOR, 'cota_reais' => $cota]);
    $context = new AccountContext($membro, $dono, $conta, $membership);
    app()->instance(AccountContext::class, $context);

    return [$membro, $context];
}

function contaLinha(User $dono, User $ator, float $valor, string $descricao): void
{
    SaldoTransacao::create(['user_id' => $dono->id, 'actor_user_id' => $ator->id, 'amount' => $valor, 'balance_after' => 100,
        'type' => $valor > 0 ? 'purchase' : 'consulta', 'description' => $descricao]);
}

function contaSaldo(AccountContext $context): array
{
    $dados = app(EstudioContaController::class)->dadosDoSaldo($context, null,
        app(PricingCatalogService::class), app(CatalogoFontesAvulsas::class));

    return [...$dados, 'descricoes' => $dados['extrato']->pluck('descricao')->sort()->values()->all()];
}

it('mostra ao titular o extrato inteiro da conta, sem limite de membro', function () {
    $this->titular->forceFill(['credits' => 80])->save();
    [$membro] = contaMembro($this->titular);
    contaLinha($this->titular, $this->titular, -20, 'Do titular');
    contaLinha($this->titular, $membro, -5, 'Do membro');
    $this->getJson('/app/investigacao/estudio/conta/saldo')->assertOk()
        ->assertJsonPath('saldo', 80)->assertJsonPath('titular', true)->assertJsonPath('limite_membro', null)
        ->assertJsonCount(2, 'extrato');
});

it('mostra ao membro o saldo da conta e só as linhas em que ele é o ator', function () {
    $this->titular->forceFill(['credits' => 80])->save();
    [$membro, $context] = contaMembro($this->titular);
    $membro->forceFill(['credits' => 3])->save();
    contaLinha($this->titular, $this->titular, -20, 'Do titular');
    contaLinha($this->titular, $membro, -5, 'Do membro');
    FranquiaConsumoRegistro::create(['account_id' => $context->account()->id, 'eixo' => 'consultas', 'unidades' => 1,
        'fonte_chave' => 'cndt', 'alvo_chave' => 'x', 'created_at' => now()]);

    expect(contaSaldo($context))->toMatchArray([
        'saldo' => 80.0, 'titular' => false, 'limite_membro' => null,
        'cartao' => null, 'recarga' => null, 'descricoes' => ['Do membro'],
    ]);
});

it('mostra ao membro o uso da cota só nas consultas que ele criou', function () {
    [$membro, $context] = contaMembro($this->titular);
    $usar = function (User $ator, string $fonte) use ($context) {
        app()->instance(AccountContext::class, new AccountContext($ator, $this->titular, $context->account(), $context->membership()));
        $lote = ConsultaLote::create(['user_id' => $this->titular->id, 'status' => 'concluido', 'total_participantes' => 1]);
        FranquiaConsumoRegistro::create(['account_id' => $context->account()->id, 'eixo' => 'consultas', 'unidades' => 1,
            'fonte_chave' => $fonte, 'alvo_chave' => 'x', 'consulta_lote_id' => $lote->id, 'created_at' => now()]);
    };
    $usar($membro, 'cndt');
    $usar($this->titular, 'certidao_stj');

    expect(contaSaldo($context)['descricoes'])->toBe([\App\Support\NomeFonte::de('cndt')]);
});

it('mostra ao membro os dados pessoais dele e a empresa da conta', function () {
    $this->titular->forceFill(['name' => 'Dona', 'empresa' => 'Escritório da Conta', 'credits' => 80])->save();
    [$membro, $context] = contaMembro($this->titular);
    $membro->forceFill(['name' => 'Pedro', 'sobrenome' => 'Lima', 'cpf' => '11144477735', 'empresa' => 'Outra'])->save();

    expect(app(EstudioContaController::class)->dadosDoPerfil(request(), $context))->toMatchArray([
        'name' => 'Pedro', 'sobrenome' => 'Lima', 'cpf' => '11144477735', 'email' => $membro->email,
        'empresa' => 'Escritório da Conta', 'saldo' => 80.0, 'titular' => false,
    ]);
});

it('mantém o próprio membro autenticado no Perfil, e não o dono da conta', function (string $metodo, string $rota) {
    [$membro] = contaMembro($this->titular);
    app()->forgetInstance(AccountContext::class);
    $this->actingAs($membro)->json($metodo, $rota)->assertForbidden();
    expect(auth()->id())->toBe($membro->id);
})->with([
    ['GET', '/app/investigacao/estudio/conta'],
    ['DELETE', '/app/investigacao/estudio/conta/aparelhos'],
]);

it('mostra ao membro o limite de gasto dele', function () {
    $this->titular->forceFill(['credits' => 80])->save();
    [$membro, $context] = contaMembro($this->titular, 30);
    contaLinha($this->titular, $membro, -12, 'Do membro');

    expect(app(EstudioContaController::class)->caixaDaConta($context))->toEqual([
        'saldo' => 80, 'titular' => false, 'limite_membro' => ['teto' => 30, 'disponivel' => 18],
    ]);
});

it('mantém o Estúdio fechado ao membro e recusa as escritas de cobrança dele', function () {
    [$membro] = contaMembro($this->titular);
    app()->forgetInstance(AccountContext::class);
    $this->actingAs($membro)->getJson('/app/investigacao/estudio/conta/saldo')->assertForbidden();
    foreach (['/app/pagamento/asaas', '/app/pagamento/meios/remover', '/app/pagamento/meios/1/selecionar',
        '/app/recarga-automatica/saldo', '/app/recarga-automatica/valores', '/app/recarga-automatica/cartao',
        '/app/recarga-automatica/cancelar'] as $rota) {
        // De novo a cada volta: o request anterior troca o usuário autenticado pelo dono.
        $this->actingAs($membro)->postJson($rota)->assertForbidden();
    }
});

it('mostra e grava os próprios dados na gaveta do Estúdio, sem sair da página', function () {
    $dados = '/app/perfil/privacidade?estudio=1';
    $this->getJson($dados)->assertOk()->assertJsonCount(2, 'documentos')->assertJsonPath('documentos.0.url', '/termos')
        ->assertJsonPath('novidades', false)->assertJsonPath('exclusao_em', null)->assertJsonPath('papel', 'titular');
    $this->postJson('/app/privacidade/marketing/conceder')->assertOk()->assertJsonStructure(['message']);
    $this->postJson('/app/privacidade/exclusao')->assertOk();
    $this->getJson($dados)->assertJsonPath('novidades', true)->assertJsonPath('exclusao_em', fn ($data) => $data !== null);
    $this->postJson('/app/privacidade/marketing/revogar')->assertOk();
    $this->postJson('/app/privacidade/exclusao/cancelar')->assertOk();
    $this->getJson($dados)->assertJsonPath('novidades', false)->assertJsonPath('exclusao_em', null);
    // A tela antiga continua voltando para ela mesma.
    $this->from('/app/perfil/privacidade')->post('/app/privacidade/marketing/conceder')->assertRedirect('/app/perfil/privacidade');
});
