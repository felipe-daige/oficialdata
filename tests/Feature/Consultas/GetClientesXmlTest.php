<?php

use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function xmlNotaGet(User $u, Cliente $c, float $v, string $chave, int $tipoNota = 1): void
{
    DB::table('xml_notas')->insert([
        'user_id' => $u->id, 'cliente_id' => $c->id, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => $chave, 'numero_documento' => (string) random_int(1, 9999999),
        'data_emissao' => '2026-04-10', 'valor_total' => $v, 'tipo_nota' => $tipoNota,
        'emit_documento' => '11444777000161', 'dest_documento' => '11444777000242',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('mostra movimentação de cliente só-XML no seletor de alvos (não "sem movimentação")', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'SO XML LTDA', 'ativo' => true,
    ]);

    xmlNotaGet($user, $cliente, 3000.0, str_repeat('1', 44), 1); // saída

    $resp = actingAs($user)->getJson('/app/consulta/nova/clientes')->assertOk();
    $linha = collect($resp->json('data'))->firstWhere('id', $cliente->id);

    expect($linha['fiscal_resumo'])->not->toBeNull();
    expect($linha['fiscal_resumo']['empresa_label'])->toBe('1 nota');
    expect($linha['fiscal_resumo']['total_formatado'])->toContain('3.000,00');
});

it('deduplica no seletor: nota em XML e EFD conta uma vez (EFD vence na chave)', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'DUP LTDA', 'ativo' => true,
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);
    $chave = str_repeat('2', 44);

    DB::table('efd_notas')->insert([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => 1, 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2026-04-01', 'chave_acesso' => $chave,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    xmlNotaGet($user, $cliente, 1000.0, $chave, 0);            // duplicata → ignorada
    xmlNotaGet($user, $cliente, 500.0, str_repeat('3', 44), 0); // nova → conta

    $resp = actingAs($user)->getJson('/app/consulta/nova/clientes')->assertOk();
    $linha = collect($resp->json('data'))->firstWhere('id', $cliente->id);

    expect($linha['fiscal_resumo']['empresa_label'])->toBe('2 notas');       // 1 EFD + 1 XML nova
    expect($linha['fiscal_resumo']['total_formatado'])->toContain('1.500,00'); // não 2.500
});

it('cliente sem nota nenhuma continua sem movimentação', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'VAZIO LTDA', 'ativo' => true,
    ]);

    $resp = actingAs($user)->getJson('/app/consulta/nova/clientes')->assertOk();
    $linha = collect($resp->json('data'))->firstWhere('id', $cliente->id);

    expect($linha['fiscal_resumo'])->toBeNull();
});
