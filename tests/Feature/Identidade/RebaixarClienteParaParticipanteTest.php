<?php

use App\Console\Commands\RebaixarClienteParaParticipante;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: Cliente, 2: Cliente} */
function usuarioComAlvoVirandoCliente(): array
{
    $user = User::factory()->create();

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44373108000600',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    $alvo = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '02916265000160',
        'razao_social' => 'Alvo de diligência',
        'origem_tipo' => 'MANUAL',
        'origem_ref' => ['fonte' => 'consulta_alvo_avulso', 'lgpd' => ['finalidade' => 'Diligência']],
    ]);

    return [$user, $empresa, $alvo];
}

it('simula por padrão: sem --force nada é gravado', function () {
    [, , $alvo] = usuarioComAlvoVirandoCliente();

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$alvo->id]])
        ->assertExitCode(0);

    expect(Cliente::find($alvo->id))->not->toBeNull();
    expect(Participante::where('documento', $alvo->documento)->exists())->toBeFalse();
});

it('rebaixa o alvo para participante da empresa própria e apaga o cliente', function () {
    [$user, $empresa, $alvo] = usuarioComAlvoVirandoCliente();

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$alvo->id], '--force' => true])
        ->assertExitCode(0);

    expect(Cliente::find($alvo->id))->toBeNull();

    $participante = Participante::where('user_id', $user->id)
        ->where('documento', '02916265000160')
        ->firstOrFail();

    expect($participante->cliente_id)->toBe($empresa->id)
        ->and($participante->papel)->toBe(PapelParticipante::INVESTIGADO)
        // A finalidade declarada na criação do alvo é trilha LGPD — não pode evaporar na migração.
        ->and($participante->origem_ref['lgpd']['finalidade'] ?? null)->toBe('Diligência');
});

it('leva a conversa de WhatsApp junto, em vez de deixar o nullOnDelete soltá-la', function () {
    [$user, , $alvo] = usuarioComAlvoVirandoCliente();

    $conversaId = DB::table('whatsapp_conversas')->insertGetId([
        'instance' => 'comercial',
        'remote_jid' => '5567999990000@s.whatsapp.net',
        'cliente_id' => $alvo->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$alvo->id], '--force' => true])
        ->assertExitCode(0);

    $participante = Participante::where('user_id', $user->id)->where('documento', '02916265000160')->firstOrFail();
    $conversa = DB::table('whatsapp_conversas')->find($conversaId);

    expect($conversa->cliente_id)->toBeNull()
        ->and($conversa->participante_id)->toBe($participante->id);
});

it('leva o histórico de consulta junto e carimba ultima_consulta_em', function () {
    [$user, , $alvo] = usuarioComAlvoVirandoCliente();

    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $user->id,
        'cliente_id' => $alvo->id,
        'status' => 'concluido',
        'total_participantes' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('consulta_resultados')->insert([
        'consulta_lote_id' => $loteId,
        'cliente_id' => $alvo->id,
        'status' => 'concluido',
        'consultado_em' => '2026-08-10 12:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$alvo->id], '--force' => true])
        ->assertExitCode(0);

    $participante = Participante::where('documento', '02916265000160')->firstOrFail();

    expect(DB::table('consulta_resultados')->where('participante_id', $participante->id)->count())->toBe(1)
        // `clientes` não tem a coluna; sem o carimbo o alvo voltaria como "Nunca consultado"
        // com o histórico inteiro embaixo.
        ->and($participante->ultima_consulta_em?->toDateTimeString())->toBe('2026-08-10 12:00:00')
        // O lote é escopo de evento passado: perde o cliente e não ganha participante.
        ->and(DB::table('consulta_lotes')->where('id', $loteId)->value('cliente_id'))->toBeNull();
});

it('recusa a empresa própria', function () {
    [, $empresa] = usuarioComAlvoVirandoCliente();

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$empresa->id], '--force' => true])
        ->assertExitCode(1);

    expect(Cliente::find($empresa->id))->not->toBeNull();
});

it('recusa cliente com lastro de carteira', function () {
    [$user, , $alvo] = usuarioComAlvoVirandoCliente();

    Participante::create([
        'user_id' => $user->id,
        'cliente_id' => $alvo->id,
        'documento' => '97551165000193',
        'tipo_documento' => 'PJ',
        'razao_social' => 'Fornecedor do alvo',
    ]);

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$alvo->id], '--force' => true])
        ->assertExitCode(1);

    expect(Cliente::find($alvo->id))->not->toBeNull();
});

it('--user seleciona só os clientes criados por alvo avulso', function () {
    [$user, , $alvo] = usuarioComAlvoVirandoCliente();

    $carteira = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '09305162000293',
        'razao_social' => 'Cliente de verdade',
        'origem_tipo' => 'MANUAL',
    ]);

    $this->artisan('clientes:rebaixar-participante', ['--user' => $user->id, '--force' => true])
        ->assertExitCode(0);

    expect(Cliente::find($alvo->id))->toBeNull()
        ->and(Cliente::find($carteira->id))->not->toBeNull();
});

it('cobre toda coluna de alvo que exista nas duas tabelas', function () {
    $colunasDeAlvo = collect(DB::select(<<<'SQL'
        SELECT tc.table_name, kcu.column_name
          FROM information_schema.table_constraints tc
          JOIN information_schema.key_column_usage kcu ON kcu.constraint_name = tc.constraint_name
          JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name
         WHERE tc.constraint_type = 'FOREIGN KEY'
           AND ccu.table_name = 'clientes'
    SQL))
        // Só é "coluna de alvo" quando a MESMA tabela também referencia participantes: aí existe
        // para onde migrar. O resto é posse (escrituração, XML, sensível) e vira bloqueio.
        ->filter(fn ($fk) => DB::selectOne(<<<'SQL'
            SELECT 1
              FROM information_schema.table_constraints tc
              JOIN information_schema.constraint_column_usage ccu ON ccu.constraint_name = tc.constraint_name
             WHERE tc.constraint_type = 'FOREIGN KEY'
               AND tc.table_name = ?
               AND ccu.table_name = 'participantes'
            SQL, [$fk->table_name]) !== null)
        ->pluck('table_name')
        ->unique()
        ->values();

    $fonte = file_get_contents(
        (new ReflectionClass(RebaixarClienteParaParticipante::class))->getFileName()
    );

    // Guarda-chuva do aviso do F3: a lista do balde 1 cresce a cada alvo novo do produto.
    foreach ($colunasDeAlvo as $tabela) {
        expect($fonte)->toContain("'{$tabela}'");
    }
})->skip(fn () => DB::connection()->getDriverName() !== 'pgsql', 'catálogo de FKs é do PostgreSQL');
