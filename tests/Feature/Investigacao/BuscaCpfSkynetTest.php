<?php

use App\Models\AccountSubscription;
use App\Models\IdentidadeDeclarada;
use App\Models\Investigacao;
use App\Models\PrivCpfCadastro;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use App\Services\Telegram\SkynetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.skynet.comandos.nome', true);
    config()->set('telegram.skynet.precos.nome', 1.00);
    // Preço fixo nesta suíte de débito, estorno e idempotência.
    config()->set('advocacia.preco_gratuito_por_categoria.investigacao', 1.00);
    config()->set('advocacia.precos.busca_cpf_por_nome', 1.00);
});

function contextoBuscaCpf(): array
{
    $user = User::factory()->create(['is_admin' => true, 'credits' => 10.00]);
    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Pessoa Teste',
        'alvo_tipo' => Investigacao::ALVO_CPF_MASCARADO,
        'alvo_documento' => '***982247**',
        'alvo_nome' => 'PESSOA TESTE',
        'alvo_nome_canonico' => 'PESSOA TESTE',
        'finalidade_lgpd' => 'Localização patrimonial para cumprimento de sentença.',
    ]);
    $no = [
        'id' => 'masc_1234567890abcdef',
        'estado' => GrafoService::NO_INCOMPLETO,
        'mascara' => '***982247**',
        'rotulo' => 'PESSOA TESTE',
    ];

    app()->instance(GrafoService::class, Mockery::mock(GrafoService::class, function (MockInterface $mock) use ($no) {
        $mock->shouldReceive('derivarInvestigacao')->andReturn([
            'raiz' => '***982247**', 'nos' => [$no], 'arestas' => [], 'truncado' => false,
        ]);
        // O nó que SUBSTITUI o mascarado quando a identidade é confirmada.
        $mock->shouldReceive('idPessoa')->andReturnUsing(fn (string $cpf) => 'pes_'.$cpf);
    }));

    return [$user, $investigacao, $no];
}

it('cobra uma vez e devolve somente candidato com nome e máscara exatos', function () {
    [$user, $investigacao, $no] = contextoBuscaCpf();

    $texto = <<<'TXT'
• RESULTADO: 1
• NOME: PESSOA TESTE
• CPF: 52998224725
• SEXO: F
• NASCIMENTO: 10/04/1959
• RESULTADO: 2
• NOME: PESSOA TESTE
• CPF: 11144477735
• SEXO: M
• NASCIMENTO: 02/02/1991
TXT;

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'PESSOA TESTE', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $payload = ['no_id' => $no['id'], 'idempotency_key' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'];

    $primeira = $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", $payload)
        ->assertOk()
        ->assertJsonPath('preco', 1)
        ->assertJsonCount(1, 'candidatos')
        ->assertJsonPath('candidatos.0.cpf', '52998224725')
        // 🔴 Candidato único não volta para o usuário confirmar: nome canônico e máscara já não
        // deixaram alternativa, e repetir a conferência no olho seria pior do que a da máquina.
        ->assertJsonPath('confirmado.cpf', '52998224725')
        ->assertJsonPath('confirmado.no_id_novo', 'pes_52998224725')
        // A data que veio de graça no `/nome` é a que a `cadastro_pf` e a CND Federal exigem
        // depois: guardá-la aqui evita "informe a data de nascimento" na fonte seguinte.
        ->assertJsonPath('confirmado.nascimento_guardado', '1959-04-10');

    // Escopo do ATOR — é com esse id que `GrafoService` lê a declaração ao redesenhar a rede.
    expect(IdentidadeDeclarada::where('user_id', $user->id)
        ->where('mascara', '***982247**')
        ->where('decisao', IdentidadeDeclarada::CONFIRMADA)
        ->value('documento'))->toBe('52998224725')
        // 🔴 `10/04/1959` tem dia ≠ mês DE PROPÓSITO: com `01/01` a asserção passaria mesmo se o
        // parse lesse mês como dia. Aqui, `Carbon::parse` devolveria 04 de outubro e o teste cai —
        // é o que garante que a conversão continue passando por `DataBr`.
        ->and(PrivCpfCadastro::where('cpf', '52998224725')->value('birthdate')?->format('Y-m-d'))
        ->toBe('1959-04-10');

    // Retry HTTP idempotente: mesma resposta, sem nova chamada e sem novo débito.
    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", $payload)
        ->assertOk()
        ->assertExactJson($primeira->json());

    expect((float) $user->fresh()->credits)->toBe(9.0)
        ->and(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(1)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(0);
});

it('não debita a busca por nome no plano Corporativo', function () {
    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    [$user, $investigacao, $no] = contextoBuscaCpf();
    $user->update(['credits' => 0]);
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'enterprise')->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'PESSOA TESTE', 'respondeu' => true,
            'texto' => "• RESULTADO: 1\n• NOME: PESSOA TESTE\n• CPF: 52998224725\n• SEXO: F\n• NASCIMENTO: 10/04/1959",
            'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", [
            'no_id' => $no['id'],
            'idempotency_key' => 'bbbbbbbb-cccc-4ddd-8eee-ffffffffffff',
        ])
        ->assertOk()
        ->assertJsonPath('preco', 0);

    expect((float) $user->fresh()->credits)->toBe(0.0)
        ->and(SaldoTransacao::count())->toBe(0);
});

it('estorna quando a ponte não conclui a busca', function () {
    [$user, $investigacao, $no] = contextoBuscaCpf();

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andThrow(new RuntimeException('Ponte indisponível.'));
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", [
            'no_id' => $no['id'],
            'idempotency_key' => 'ffffffff-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ])
        ->assertStatus(503)
        ->assertJsonPath('error', 'Ponte indisponível.');

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(1)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(1);
});

it('recusa antes de cobrar quando falta finalidade declarada', function () {
    [$user, $investigacao, $no] = contextoBuscaCpf();
    $investigacao->update(['finalidade_lgpd' => null]);

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", [
            'no_id' => $no['id'],
            'idempotency_key' => '11111111-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ])
        ->assertStatus(422);

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(SaldoTransacao::count())->toBe(0);
});

it('com mais de um candidato não confirma nada: a escolha é do usuário', function () {
    [$user, $investigacao, $no] = contextoBuscaCpf();

    // Dois homônimos exatos cuja máscara publicada é a MESMA — a máscara esconde 3 dígitos, então
    // ~1000 CPFs cabem em cada uma, e homônimo com máscara igual não é hipótese teórica.
    $texto = <<<'TXT'
• RESULTADO: 2
• NOME: PESSOA TESTE
• CPF: 52998224725
• SEXO: F
• NASCIMENTO: 10/04/1959
• NOME: PESSOA TESTE
• CPF: 00198224729
• SEXO: F
• NASCIMENTO: 22/07/1971
TXT;

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'PESSOA TESTE', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", [
            'no_id' => $no['id'],
            'idempotency_key' => 'cccccccc-dddd-4eee-8fff-999999999999',
        ])
        ->assertOk()
        ->assertJsonCount(2, 'candidatos')
        ->assertJsonPath('confirmado', null);

    // Nada gravado: chutar entre dois é pior que perguntar, e a ficha de quem NÃO foi escolhido
    // não pode receber a data de nascimento do outro.
    expect(IdentidadeDeclarada::where('user_id', $user->id)->count())->toBe(0)
        ->and(PrivCpfCadastro::count())->toBe(0);
});

// 🔴 Respondeu não é o mesmo que respondeu A BUSCA. Aviso de limite do plano voltava como texto
// qualquer, `candidatos` saía vazio e o usuário pagava R$ 1,00 para ler "nenhum CPF bateu" — uma
// resposta que a origem nunca deu.
it('estorna quando a origem responde fora do formato', function () {
    [$user, $investigacao, $no] = contextoBuscaCpf();

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'PESSOA TESTE', 'respondeu' => true,
            'texto' => '❌ Você atingiu o limite de consultas do seu plano.', 'respostas' => [],
        ]);
    }));

    $this->actingAs($user)
        ->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", [
            'no_id' => $no['id'],
            'idempotency_key' => '22222222-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ])
        ->assertStatus(503)
        ->assertJsonPath('error', fn (string $erro) => str_contains($erro, 'fora do formato conhecido'));

    expect((float) $user->fresh()->credits)->toBe(10.0)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(1);
});

// A resposta paga é guardada ANTES da escrita derivada dela: falha na confirmação não pode fazer o
// próximo clique, com a MESMA chave de idempotência, cobrar pela pergunta já respondida.
it('a resposta paga sobrevive a uma falha na confirmação', function () {
    [$user, $investigacao, $no] = contextoBuscaCpf();

    $texto = "• RESULTADO: 1\n• NOME: PESSOA TESTE\n• CPF: 52998224725\n• SEXO: F\n• NASCIMENTO: 10/04/1959";

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) use ($texto) {
        // UMA chamada só: a segunda tentativa tem de sair do cache.
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'PESSOA TESTE', 'respondeu' => true,
            'texto' => $texto, 'respostas' => [],
        ]);
    }));

    // A confirmação estoura DEPOIS do bot ter respondido e do saldo ter sido debitado.
    app()->instance(App\Services\PrivCpfDataService::class, Mockery::mock(App\Services\PrivCpfDataService::class, function (MockInterface $mock) {
        $mock->shouldReceive('lembrarIdentidade')->once()->andThrow(new RuntimeException('banco fora'));
    }));

    $payload = ['no_id' => $no['id'], 'idempotency_key' => '33333333-bbbb-4ccc-8ddd-eeeeeeeeeeee'];

    $this->actingAs($user)->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", $payload)
        ->assertStatus(503);

    // Segundo clique: devolve o que já foi pago, sem nova chamada e sem novo débito.
    $this->actingAs($user)->postJson("/app/investigacao/{$investigacao->id}/buscar-cpf", $payload)
        ->assertOk()
        ->assertJsonPath('candidatos.0.cpf', '52998224725');

    expect((float) $user->fresh()->credits)->toBe(9.0)
        ->and(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(1)
        ->and(SaldoTransacao::where('type', 'consulta_refund')->count())->toBe(0);
});

// 🔴 Idempotência é da CONTA, gravação da identidade é do ATOR. Os dois escopos estão certos; o
// encontro deles é que enganava: o colaborador recebia "CPF confirmado" do cache e o nó continuava
// mascarado ao recarregar, porque a declaração não existe sob o id dele.
it('o colaborador não recebe confirmação que não é dele', function () {
    $this->seed(Database\Seeders\SubscriptionPlanSeeder::class);
    [$owner, $colaborador] = contaComColaborador();
    $owner->ownedAccount()->first()->forceFill(['fontes_sensiveis_liberadas' => ['busca_cpf_por_nome' => ['em' => now()->toIso8601String(), 'por' => null]]])->save();

    $investigacao = Investigacao::create([
        'user_id' => $owner->id,
        'nome' => 'Pessoa Teste',
        'alvo_tipo' => Investigacao::ALVO_CPF_MASCARADO,
        'alvo_documento' => '***982247**',
        'alvo_nome' => 'PESSOA TESTE',
        'alvo_nome_canonico' => 'PESSOA TESTE',
        'finalidade_lgpd' => 'Localização patrimonial para cumprimento de sentença.',
    ]);

    app()->instance(SkynetService::class, Mockery::mock(SkynetService::class, function (MockInterface $mock) {
        // UMA chamada: o segundo membro não paga a mesma pergunta.
        $mock->shouldReceive('consultar')->once()->andReturn([
            'comando' => 'nome', 'argumento' => 'PESSOA TESTE', 'respondeu' => true,
            'texto' => "• RESULTADO: 1\n• NOME: PESSOA TESTE\n• CPF: 52998224725\n• SEXO: F\n• NASCIMENTO: 10/04/1959",
            'respostas' => [],
        ]);
    }));

    $buscar = app(App\Services\Investigacao\BuscarCpfPorNome::class);
    $chave = '44444444-bbbb-4ccc-8ddd-eeeeeeeeeeee';

    $doOwner = $buscar->executar($owner, $investigacao, 'PESSOA TESTE', '***982247**', $chave);
    $doColaborador = $buscar->executar($colaborador, $investigacao, 'PESSOA TESTE', '***982247**', $chave);

    expect($doOwner['confirmado']['cpf'])->toBe('52998224725')
        ->and($doColaborador['confirmado'])->toBeNull()
        // O caminho continua aberto para ele: a lista está lá, e confirmar não cobra.
        ->and($doColaborador['candidatos'])->toHaveCount(1)
        ->and($doColaborador)->not->toHaveKey('_ator')
        // Cota especial (16/12/2026): na escada a localização gasta 1 da especial, sem débito, e o
        // segundo membro não gasta outra.
        ->and(SaldoTransacao::where('type', 'consulta_lote')->count())->toBe(0)
        ->and(App\Models\FranquiaConsumoRegistro::whereNull('estornado_em')->count())->toBe(1);
});
