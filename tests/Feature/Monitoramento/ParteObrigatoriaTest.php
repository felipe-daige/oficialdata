<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\Processo;
use App\Models\ProcessoVinculo;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Processo não nasce sem pasta.
 *
 * O bug que originou estes testes (produção, 2026-09-10): três processos monitorados do user 1
 * ficaram com `participante_id` e `cliente_id` nulos. Eram apensos do MESMO processo pai, que
 * estava na pasta do participante 6225 — o botão "Monitorar também" do card de apensos manda só
 * `numero` e `preco_confirmado`, e o backend aceitava. Resultado: 3 chamadas pagas por dia onde
 * uma bastava, e a parte sumida de toda tela que agrupa por cliente.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);

    Bus::fake([VarrerProcessosJob::class]);

    $this->user = User::factory()->create();
    app(SaldoService::class)->add($this->user, 100, 'manual_add');
});

/** Número TJSP 1º grau — o mesmo padrão que o resto da suíte de monitoramento usa. */
const NUMERO_PRINCIPAL = '1008315-79.2019.8.26.0019';
const NUMERO_APENSO = '0004942-81.2024.8.26.0019';

test('monitorar sem parte e sem empresa propria devolve 422 com codigo sem_parte', function () {
    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => NUMERO_APENSO])
        ->assertStatus(422)
        ->assertJsonPath('ok', false)
        ->assertJsonPath('codigo', 'sem_parte');

    // Recusar é o ponto: meio processo gravado seria pior que o 422.
    expect(Processo::count())->toBe(0);
});

test('monitorar sem parte cai na empresa propria quando ela existe', function () {
    $propria = Cliente::create([
        'user_id' => $this->user->id, 'tipo_pessoa' => 'PJ',
        'documento' => '00000000000191', 'razao_social' => 'Escritório do teste',
        'is_empresa_propria' => true,
    ]);

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => NUMERO_APENSO])
        ->assertOk()
        ->json();

    expect(Processo::find($r['processo_id'])->cliente_id)->toBe($propria->id);
});

test('monitorar sem parte cria a empresa propria a partir do cpf', function () {
    // O ramo PF era código morto no middleware: montava `tipo_pessoa = PF` e gravava
    // `documento = $user->cnpj`, que é nulo justamente nesse caso.
    $this->user->update(['cnpj' => null, 'cpf' => '05904500181']);

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => NUMERO_APENSO])
        ->assertOk()
        ->json();

    $propria = $this->user->fresh()->empresaPropria();

    expect($propria)->not->toBeNull()
        ->and($propria->tipo_pessoa)->toBe('PF')
        ->and($propria->documento)->toBe('05904500181')
        ->and(Processo::find($r['processo_id'])->cliente_id)->toBe($propria->id);
});

test('monitorar o apenso herda a parte do processo principal', function () {
    $participante = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => donoTeste($this->user->id),
        'documento' => '23813778000115',
        'tipo_documento' => 'CNPJ',
        'papel' => 'parte_processual',
        'razao_social' => 'TRADE PLAZA RIBEIRAO PRETO SPE S/A',
    ]);

    $principal = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => Processo::normalizarNumero(NUMERO_PRINCIPAL),
        'participante_id' => $participante->id,
        'tribunal' => '8.26',
        'grau' => 1,
    ]);

    ProcessoVinculo::create([
        'processo_id' => $principal->id,
        'numero_cnj' => Processo::normalizarNumero(NUMERO_APENSO),
        'tipo' => ProcessoVinculo::TIPO_APENSO,
    ]);

    $r = $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => NUMERO_APENSO])
        ->assertOk()
        ->json();

    $apenso = Processo::find($r['processo_id']);

    // A pasta é a mesma do principal, e não a empresa própria: o apenso é o mesmo litígio.
    expect($apenso->participante_id)->toBe($participante->id)
        ->and($apenso->cliente_id)->toBeNull()
        // O que isso compra: a MESMA parte na chave de varredura, ou seja uma chamada paga no
        // lugar de duas. (O grau só é preenchido pela varredura, então a chave inteira ainda
        // difere nesse segmento num processo recém-ativado.)
        ->and($apenso->chaveDeVarredura())->toStartWith("{$this->user->id}|p{$participante->id}|8.26|")
        ->and($principal->chaveDeVarredura())->toStartWith("{$this->user->id}|p{$participante->id}|8.26|");
});

test('o apenso nao herda parte de processo de outra conta', function () {
    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Alheio',
    ]);
    $principalAlheio = Processo::create([
        'user_id' => $outro->id,
        'numero_cnj' => Processo::normalizarNumero(NUMERO_PRINCIPAL),
        'cliente_id' => $clienteAlheio->id,
        'tribunal' => '8.26',
        'grau' => 1,
    ]);
    ProcessoVinculo::create([
        'processo_id' => $principalAlheio->id,
        'numero_cnj' => Processo::normalizarNumero(NUMERO_APENSO),
        'tipo' => ProcessoVinculo::TIPO_APENSO,
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => NUMERO_APENSO])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'sem_parte');

    expect(Processo::where('user_id', $this->user->id)->count())->toBe(0);
});

test('cliente_id de outra conta devolve 422 e nao cria processo', function () {
    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Alheio',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', [
            'numero' => NUMERO_APENSO,
            'cliente_id' => $clienteAlheio->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'parte_de_outra_conta');

    expect(Processo::count())->toBe(0);
});

test('participante_id de outra conta devolve 422 e nao cria processo', function () {
    $outro = User::factory()->create();
    $participanteAlheio = Participante::create([
        'user_id' => $outro->id,
        'cliente_id' => donoTeste($outro->id),
        'documento' => '02558157000162',
        'tipo_documento' => 'CNPJ',
        'papel' => 'parte_processual',
        'razao_social' => 'Alheio',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', [
            'numero' => NUMERO_APENSO,
            'participante_id' => $participanteAlheio->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'parte_de_outra_conta');

    expect(Processo::count())->toBe(0);
});

test('o lote inteiro e recusado quando a parte e de outra conta', function () {
    $outro = User::factory()->create();
    $clienteAlheio = Cliente::create([
        'user_id' => $outro->id, 'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162', 'nome' => 'Alheio',
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar-lote', [
            'numeros' => [NUMERO_APENSO, NUMERO_PRINCIPAL],
            'cliente_id' => $clienteAlheio->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('ativados', 0);

    // Nem um: metade do lote numa pasta e metade em outra seria pior que a recusa.
    expect(Processo::count())->toBe(0);
});

test('a ordem dos guards preserva a mensagem de tribunal descoberto', function () {
    // Sem parte E em tribunal não atendido: a resposta útil é a da cobertura, não "escolha um
    // cliente" — o usuário não tem o que escolher se o processo não pode ser monitorado.
    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0000001-11.2024.8.06.0001'])
        ->assertStatus(422)
        ->assertJsonPath('codigo', null);
});
