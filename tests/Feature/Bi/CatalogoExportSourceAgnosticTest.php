<?php

use App\Models\User;
use App\Services\BiExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Regressão do code-review: a seção "catálogo" do export lia produtos EFD-only
 * (TopMovimentacaoQuery), então um cliente só-XML exportava catálogo vazio enquanto o
 * dossiê/panorama já mostravam os itens. Agora vem da FONTE ÚNICA (EFD+XML dedup).
 */
it('export de catálogo mostra itens de cliente só-XML (source-agnostic)', function () {
    $user = User::factory()->create();
    $cli = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'SO XML LTDA',
        'is_empresa_propria' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Nota XML (sem nenhum EFD) + item com CFOP/valor.
    $xmlId = DB::table('xml_notas')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $cli, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => str_repeat('9', 44), 'numero_documento' => '1', 'data_emissao' => '2024-05-01',
        'valor_total' => 750, 'tipo_nota' => 1, 'emit_documento' => '11444777000161', 'dest_documento' => '22222222000122',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('xml_notas_itens')->insert([
        'xml_nota_id' => $xmlId, 'user_id' => $user->id, 'numero_item' => 1,
        'codigo_item' => 'PROD-XML', 'descricao' => 'PRODUTO SO XML', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => 750, 'valor_total' => 750,
        'cfop' => '5102', 'cst_icms' => '00', 'aliquota_icms' => 18, 'ncm' => '22011000',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $rel = app(BiExportService::class)->relatorioCompleto($user->id, null, null, $cli);
    $linhas = $rel['secoes']['catalogo']['linhas'] ?? [];

    // Antes do fix: [] (EFD-only). Agora: o item XML consta.
    $codigos = array_map(fn ($l) => $l[0], $linhas);
    expect($codigos)->toContain('PROD-XML');
});
