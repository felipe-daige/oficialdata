<?php

use App\Models\Account;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Provedores\MensalidadeProvedorService;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Services\SaldoService;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function descobertaNomeMock(bool $liberada = true, string $status = 'sucesso'): void
{
    $catalogo = Mockery::mock(CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('precoDe')->with('busca_cpf_por_nome', [], Mockery::any())->andReturn(1.0);
    $catalogo->shouldReceive('chavesDisponiveis')->andReturn($liberada ? ['busca_cpf_por_nome'] : []);
    app()->instance(CatalogoFontesAvulsas::class, $catalogo);
    $fonte = Mockery::mock(BuscaCpfPorNomeFonte::class)->makePartial();
    $fonte->shouldReceive('pronta')->andReturn(true);
    $registry = Mockery::mock(FonteRegistry::class);
    $registry->shouldReceive('get')->with('busca_cpf_por_nome')->andReturn($fonte);
    $registry->shouldReceive('indisponivel')->with('busca_cpf_por_nome')->andReturn(false);
    app()->instance(FonteRegistry::class, $registry);
    $mensalidades = Mockery::mock(MensalidadeProvedorService::class);
    $mensalidades->shouldReceive('bloqueado')->with('skynet')->andReturn(false);
    app()->instance(MensalidadeProvedorService::class, $mensalidades);
    $rfb = Mockery::mock(ParticipacaoSocietaria::class);
    $rfb->shouldReceive('disponivel')->andReturn(false);
    app()->instance(ParticipacaoSocietaria::class, $rfb);
    $provider = Mockery::mock(ConsultaProvider::class);
    if ($liberada) {
        $provider->shouldReceive('consultar')->once()->with('/nome', ['argumento' => 'JOAO DA SILVA'])
            ->andReturn(new RespostaProvider($status, 200, ['estruturado' => ['total' => 2, 'candidatos' => [
                ['cpf' => '52998224725', 'nome' => 'JOAO DA SILVA', 'nascimento' => '10/05/1980', 'sexo' => 'M'],
                ['cpf' => '11144477735', 'nome' => 'JOAO DA SILVA', 'nascimento' => '12/08/1990', 'sexo' => 'M'],
            ]]]));
    } else {
        $provider->shouldNotReceive('consultar');
    }
    $resolver = Mockery::mock(ProviderResolver::class);
    $resolver->shouldReceive('resolver')->with('skynet')->andReturn($provider);
    app()->instance(ProviderResolver::class, $resolver);
}

function descobertaNomeDados(): array
{
    return ['nome' => 'João da Silva', 'finalidade' => 'Análise cadastral para contratação de serviços.',
        'preco_confirmado' => 1, 'idempotencia' => (string) Str::uuid()];
}

it('descobre na primeira etapa sem lote e salva o candidato como cliente com nascimento sem nova cobrança', function () {
    descobertaNomeMock();
    $user = User::factory()->create(['is_admin' => true]);
    app(SaldoService::class)->add($user, 20);
    $dados = descobertaNomeDados();
    $resposta = $this->actingAs($user)->postJson('/app/consultas/alvos/descobrir-nome', $dados)
        ->assertOk()->assertJsonCount(2, 'candidatos')->assertJsonPath('candidatos.0.nascimento', '10/05/1980');
    $this->postJson('/app/consultas/alvos/descobrir-nome', $dados)->assertOk();
    expect(ConsultaLote::count())->toBe(0)
        ->and(Cliente::where('documento', '52998224725')->exists())->toBeFalse();
    $payload = ['selecao_token' => $resposta->json('selecao_token'), 'documento' => '52998224725',
        'nome' => 'Nome adulterado', 'birthdate' => '2000-01-01', 'sexo' => 'F', 'finalidade' => 'Finalidade adulterada'];
    $this->postJson('/app/consultas/alvos/guardar-cpf', $payload)->assertOk()
        ->assertJsonPath('tipo', 'cliente')->assertJsonPath('nome', 'JOAO DA SILVA')
        ->assertJsonPath('dados_pf.birthdate', '1980-05-10')->assertJsonPath('dados_pf.sexo', 'M');
    $this->postJson('/app/consultas/alvos/guardar-cpf', $payload)->assertOk();
    expect(Cliente::where('user_id', $user->id)->where('documento', '52998224725')->count())->toBe(1)
        ->and(app(SaldoService::class)->getBalance($user->fresh()))->toBe(19.0)
        ->and(ConsultaLote::count())->toBe(0);
    $this->assertDatabaseHas('priv_cpf_cadastro', ['cpf' => '52998224725', 'birthdate' => '1980-05-10', 'sexo' => 'M']);
    $this->assertDatabaseMissing('priv_cpf_cadastro', ['cpf' => '11144477735']);
    $this->getJson('/app/consulta/nova/perfil-pf?documento=52998224725')->assertOk()
        ->assertJsonPath('dados_pf.nome', 'JOAO DA SILVA')->assertJsonPath('dados_pf.birthdate', '1980-05-10')
        ->assertJsonPath('dados_pf.sexo', 'M');
});

it('recusa candidato ausente da resposta e token de outra conta sem cadastrar', function () {
    descobertaNomeMock();
    $user = User::factory()->create(['is_admin' => true]);
    app(SaldoService::class)->add($user, 20);
    $r = $this->actingAs($user)->postJson('/app/consultas/alvos/descobrir-nome', descobertaNomeDados())->assertOk();
    $this->postJson('/app/consultas/alvos/guardar-cpf', ['selecao_token' => $r->json('selecao_token'), 'documento' => '39053344705'])->assertUnprocessable();
    $outro = User::factory()->create(['is_admin' => true]);
    $this->actingAs($outro)->postJson('/app/consultas/alvos/guardar-cpf', ['selecao_token' => $r->json('selecao_token'), 'documento' => '52998224725'])->assertUnprocessable();
    expect(Cliente::where('documento', '52998224725')->exists())->toBeFalse();
});

it('recusa conta sem liberação antes de cobrar ou consultar', function () {
    descobertaNomeMock(false);
    $user = User::factory()->create(['is_admin' => true]);
    app(SaldoService::class)->add($user, 20);
    $this->actingAs($user)->postJson('/app/consultas/alvos/descobrir-nome', descobertaNomeDados())->assertForbidden();
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(20.0);
});

it('falha da origem estorna uma vez e o reenvio não chama nem cobra novamente', function () {
    descobertaNomeMock(true, 'fatal');
    $user = User::factory()->create(['is_admin' => true]);
    app(SaldoService::class)->add($user, 20);
    $dados = descobertaNomeDados();
    $this->actingAs($user)->postJson('/app/consultas/alvos/descobrir-nome', $dados)->assertUnprocessable();
    $this->postJson('/app/consultas/alvos/descobrir-nome', $dados)->assertUnprocessable();
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(20.0);
    $this->assertDatabaseCount('credit_transactions', 3);
});

function contaComCotaNome(): User
{
    $user = usuarioNoPlano('corporativo');
    $user->forceFill(['is_admin' => true])->save();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Comercial']);

    return $user->fresh();
}

it('consome uma única especial da conta na busca por nome, inclusive no reenvio do Estúdio', function () {
    descobertaNomeMock();
    $user = contaComCotaNome();
    $dados = array_replace(descobertaNomeDados(), ['preco_confirmado' => 0]);
    $this->actingAs($user);
    foreach ([1, 2] as $tentativa) {
        $this->postJson('/app/consultas/alvos/descobrir-nome', $dados)->assertOk()
            ->assertJsonPath('preco', 0)->assertJsonPath('oferta.cota.usado', 1)
            ->assertJsonPath('oferta.cota.restante', 149)->assertJsonPath('oferta.cota.eixo', 'especiais');
    }
    $registro = FranquiaConsumoRegistro::sole();
    expect($registro->account_id)->toBe($user->ownedAccount->id)
        ->and($registro->fonte_chave)->toBe('busca_cpf_por_nome')
        ->and($registro->alvo_chave)->not->toContain('JOAO')
        ->and($registro->estornado_em)->toBeNull();
    $this->assertDatabaseCount('credit_transactions', 0);
});

it('devolve a especial quando a busca por nome falha sem consumir de novo no reenvio', function () {
    descobertaNomeMock(true, 'fatal');
    $user = contaComCotaNome();
    $dados = array_replace(descobertaNomeDados(), ['preco_confirmado' => 0]);
    $this->actingAs($user);
    foreach ([1, 2] as $tentativa) {
        $this->postJson('/app/consultas/alvos/descobrir-nome', $dados)->assertUnprocessable();
    }
    expect(FranquiaConsumoRegistro::sole()->estornado_em)->not->toBeNull()
        ->and(app(\App\Services\Consultas\FranquiaCota::class)->restante($user, 'especiais'))->toBe(150);
    $this->assertDatabaseCount('credit_transactions', 0);
});

it('não debita o excedente por nome sem nova confirmação quando a cota acaba', function () {
    descobertaNomeMock();
    $user = contaComCotaNome();
    app(SaldoService::class)->add($user, 20);
    FranquiaConsumoRegistro::create(['account_id' => $user->ownedAccount->id, 'eixo' => 'especiais',
        'unidades' => 150, 'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'teste', 'created_at' => now()]);
    $dados = descobertaNomeDados();
    $this->actingAs($user)->postJson('/app/consultas/alvos/descobrir-nome', array_replace($dados, ['preco_confirmado' => 0]))
        ->assertUnprocessable()->assertJsonValidationErrors('descoberta');
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(20.0);
    $this->postJson('/app/consultas/alvos/descobrir-nome', $dados)->assertOk()
        ->assertJsonPath('preco', 1)->assertJsonPath('oferta.cota.cheia', true);
    expect(app(SaldoService::class)->getBalance($user->fresh()))->toBe(19.0)
        ->and(FranquiaConsumoRegistro::count())->toBe(1);
});

it('a busca pedida pela Clara aparece como Clara no extrato, não como Relatórios', function () {
    descobertaNomeMock();
    $user = User::factory()->create(['is_admin' => true]);
    app(SaldoService::class)->add($user, 20);

    app(\App\Services\Relatorios\DescobrirAlvoRelatorio::class)
        ->executar($user, $user, descobertaNomeDados() + ['tipo_pessoa' => 'PF'], 'assistente');

    expect(\App\Models\SaldoTransacao::where('user_id', $user->id)->latest('id')->value('description'))
        ->toBe('Clara · busca de CPF por nome');
});
