<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Identidades\IdentidadeClienteParticipanteService;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('cadastro-duplicado: participante SEM nota que vira cliente é consolidado (dados e IM migram)', function () {
    $user = User::factory()->create();
    $documento = '97551165000193';

    // Pura duplicata de cadastro: participante sem nenhuma nota, com IM já resolvida.
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'tipo_documento' => 'PJ',
        'razao_social' => 'HIDRATOP',
        'inscricao_municipal' => 'IM-42',
    ]);

    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 5, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $resultadoId = DB::table('consulta_resultados')->insertGetId([
        'consulta_lote_id' => $loteId, 'participante_id' => $participante->id,
        'resultado_dados' => json_encode(['situacao_cadastral' => 'ATIVA']),
        'status' => 'sucesso', 'consultado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $scoreId = DB::table('participante_scores')->insertGetId([
        'user_id' => $user->id, 'participante_id' => $participante->id, 'score_total' => 91,
        'classificacao' => 'baixo', 'dados_consultados' => json_encode(['cnd_federal' => ['status' => 'NEGATIVA']]),
        'ultima_consulta_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $certidaoId = DB::table('certidoes')->insertGetId([
        'user_id' => $user->id, 'participante_id' => $participante->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $documento, 'tipo' => 'cnd_federal', 'status' => 'NEGATIVA',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Cliente novo, SEM IM própria — a do participante deve migrar.
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => $documento,
        'razao_social' => 'HIDRATOP',
    ]);

    expect(Participante::whereKey($participante->id)->exists())->toBeFalse()
        ->and(DB::table('consulta_resultados')->where('id', $resultadoId)->value('cliente_id'))->toBe($cliente->id)
        ->and(DB::table('consulta_resultados')->where('id', $resultadoId)->value('participante_id'))->toBeNull()
        ->and(DB::table('participante_scores')->where('id', $scoreId)->value('cliente_id'))->toBe($cliente->id)
        ->and(DB::table('certidoes')->where('id', $certidaoId)->value('cliente_id'))->toBe($cliente->id)
        ->and(DB::table('certidoes')->where('id', $certidaoId)->value('alvo_tipo'))->toBe('cliente')
        ->and($cliente->fresh()->inscricao_municipal)->toBe('IM-42')
        ->and(app(IdentidadeClienteParticipanteService::class)->totalDuplicidades())->toBe(0);
});

it('reinstala a guarda de identidade e consolida colisões anteriores uma única vez', function () {
    $user = User::factory()->create();
    $dados = ['user_id' => $user->id, 'documento' => '97551165000193', 'razao_social' => 'Empresa teste'];
    $participante = Participante::create($dados + [
        'cliente_id' => donoTeste($user->id),
        'tipo_documento' => 'PJ',
        'inscricao_municipal' => 'IM-42',
    ]);

    // Simula uma base com dados anteriores à instalação do gatilho, dentro da transação do teste.
    DB::statement('DROP TRIGGER clientes_identidade_exclusiva_merge ON clientes');
    $cliente = Cliente::create($dados + ['tipo_pessoa' => 'PJ']);
    expect(app(IdentidadeClienteParticipanteService::class)->totalDuplicidades())->toBe(1);

    $this->artisan('identidades:consolidar-cliente-participante')->assertSuccessful();
    $this->artisan('identidades:consolidar-cliente-participante')->assertSuccessful();

    $this->assertDatabaseMissing('participantes', ['id' => $participante->id]);
    expect($cliente->fresh()->inscricao_municipal)->toBe('IM-42')
        ->and(app(IdentidadeClienteParticipanteService::class)->totalDuplicidades())->toBe(0);
});

it('recusa o espelho no cadastro manual com uma mensagem de dominio', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '97551165000193',
        'razao_social' => 'HIDRATOP',
    ]);

    // Dono escolhido no formulário — desde a Task 5 do plano F1 (portas de entrada),
    // `cliente_id` é obrigatório no cadastro manual e é sempre enviado (o <select> do
    // formulário exige escolha). É um cliente distinto do espelhado por documento acima:
    // o check de espelho depende só do `cnpj`, nunca do `cliente_id` escolhido.
    $donoEscolhido = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44373108000600',
        'razao_social' => 'Minha empresa',
    ]);

    $this->actingAs($user)
        ->postJson('/app/participante/novo', [
            'tipo_documento' => 'PJ',
            'cnpj' => '97.551.165/0001-93',
            'razao_social' => 'HIDRATOP espelho',
            'cliente_id' => $donoEscolhido->id,
            // F2: `papel` passou a ser obrigatório no store. Este teste é sobre o guard de
            // domínio do espelho (cnpj que já existe como Cliente), não sobre papel — sem o
            // campo aqui, o validator do Laravel barraria em `papel` ANTES de chegar no guard
            // que o teste quer exercitar. Investigado por não haver nota nem processo no cenário.
            'papel' => PapelParticipante::INVESTIGADO,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('cliente_id', $cliente->id)
        ->assertJsonValidationErrors('cnpj');

    expect(Participante::where('user_id', $user->id)->exists())->toBeFalse();
});

it('permite o mesmo documento em usuarios diferentes', function () {
    $donoCliente = User::factory()->create();
    $donoParticipante = User::factory()->create();
    $documento = '97551165000193';

    Cliente::create([
        'user_id' => $donoCliente->id,
        'tipo_pessoa' => 'PJ',
        'documento' => $documento,
        'razao_social' => 'Cliente de uma conta',
    ]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($donoParticipante->id),
        'user_id' => $donoParticipante->id,
        'documento' => $documento,
        'tipo_documento' => 'PJ',
        'razao_social' => 'Contraparte de outra conta',
    ]);

    expect($participante->exists)->toBeTrue()
        ->and(app(IdentidadeClienteParticipanteService::class)->totalDuplicidades())->toBe(0);
});

it('acervo processual: o processo da parte consolidada passa a apontar para o cliente', function () {
    $user = User::factory()->create();
    $documento = '97551165000193';

    // Duplicata de cadastro (sem nota) que JÁ TEM acervo processual e assinatura paga. A
    // consolidação apaga o participante, e `processos.participante_id` é ON DELETE SET NULL:
    // sem migrar o vínculo, o processo continua cobrado mas some do recorte por parte
    // (`/app/processos?alvo=...`), que é a única forma de chegar nele pela carteira.
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => $documento,
        'tipo_documento' => 'PJ',
        'razao_social' => 'HIDRATOP',
    ]);

    $processoId = DB::table('processos')->insertGetId([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'numero_cnj' => '10000000120268260100',
        'tribunal' => '8.26',
        'grau' => 1,
        'monitorado' => true,
        'monitorado_desde' => now(),
        'cobrado_ate' => now()->addMonth(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => $documento,
        'razao_social' => 'HIDRATOP',
    ]);

    $processo = DB::table('processos')->where('id', $processoId)->first();

    expect(Participante::whereKey($participante->id)->exists())->toBeFalse()
        ->and($processo->participante_id)->toBeNull()
        ->and($processo->cliente_id)->toBe($cliente->id)
        ->and((bool) $processo->monitorado)->toBeTrue();
});
