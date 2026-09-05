<?php

use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\User;
use App\Services\Clientes\ClienteMovimentacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('agrega kpis/cfop/cst/impostos escopados por cliente_id, excluindo canceladas', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'razao_social' => 'CLI MOV', 'documento' => '33333333000133',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false,
    ]);
    $outro = Cliente::create([
        'user_id' => $user->id, 'razao_social' => 'OUTRO', 'documento' => '44444444000144',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false,
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);

    // nota do cliente (entrada) + item + consolidado
    $nota = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => '1', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-05-01',
    ]);
    DB::table('efd_notas_itens')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id, 'numero_item' => 1,
        'codigo_item' => 'AGUA', 'descricao' => 'AGUA MINERAL', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => 1000, 'valor_total' => 1000,
        'cfop' => 1102, 'cst_icms' => '00', 'aliquota_icms' => 18, 'valor_icms' => 180,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // C190 consolidado — fonte canônica de CFOP/CST/ICMS lida pelo service.
    DB::table('efd_notas_consolidados')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id,
        'cfop' => '1102', 'cst_icms' => '00', 'aliquota_icms' => 18,
        'valor_operacao' => 1000, 'valor_bc_icms' => 1000, 'valor_icms' => 180, 'valor_ipi' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // nota cancelada do cliente -> deve ser ignorada
    EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => '2', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 9999, 'valor_desconto' => 0,
        'cancelada' => true, 'data_emissao' => '2024-05-02',
    ]);
    // nota de OUTRO cliente -> fora do escopo
    EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $outro->id, 'importacao_id' => $imp->id,
        'numero' => '3', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'saida', 'valor_total' => 7777, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-05-03',
    ]);

    $svc = app(ClienteMovimentacaoService::class);

    expect($svc->kpis($cliente)['total_notas'])->toBe(1);
    expect($svc->kpis($cliente)['valor_movimentado'])->toBe(1000.0);
    expect($svc->porCfop($cliente)[0]['cfop'])->toBe('1102');
    expect($svc->porCst($cliente)[0]['cst'])->toBe('00');
    expect($svc->impostos($cliente)['icms'])->toBe(180.0);
    expect($svc->porCompetencia($cliente)[0]['competencia'])->toBe('2024-05');
});

it('kpis e porCompetencia incluem XML deduplicado (EFD vence na chave)', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'razao_social' => 'CLI XML', 'documento' => '77777777000177',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false,
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);
    $chave = str_repeat('3', 44);

    // EFD entrada 1000 (chave) em 2024-05.
    EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => '1', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-05-01', 'chave_acesso' => $chave,
    ]);

    $xml = fn (float $v, string $chv, int $tipoNota, string $data) => DB::table('xml_notas')->insert([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => $chv, 'numero_documento' => (string) random_int(1, 9999999),
        'data_emissao' => $data, 'valor_total' => $v, 'tipo_nota' => $tipoNota,
        'emit_documento' => '11111111000111', 'dest_documento' => '77777777000177',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $xml(1000, $chave, 0, '2024-05-01');                 // duplicata do EFD → ignorada
    $xml(300, str_repeat('4', 44), 0, '2024-06-10');     // XML entrada nova → conta
    $xml(800, str_repeat('5', 44), 1, '2024-06-20');     // XML saída nova → conta

    $svc = app(ClienteMovimentacaoService::class);
    $kpis = $svc->kpis($cliente);

    expect($kpis['total_notas'])->toBe(3);               // 1 EFD + 2 XML novos (dup fora)
    expect($kpis['valor_movimentado'])->toBe(2100.0);    // 1000 + 300 + 800
    expect($kpis['entradas_valor'])->toBe(1300.0);
    expect($kpis['saidas_valor'])->toBe(800.0);
    expect($kpis['periodo_fim'])->toBe('2024-06');

    $comps = collect($svc->porCompetencia($cliente))->keyBy('competencia');
    expect($comps['2024-05']['entrada'])->toBe(1000.0);
    expect($comps['2024-06']['entrada'])->toBe(300.0);
    expect($comps['2024-06']['saida'])->toBe(800.0);
});

/**
 * Nota XML + 1 item fiscal (cfop/cst/valor/ncm). tipo_nota já na perspectiva do dono.
 *
 * Sufixo `DoCliente` porque helper de teste do Pest é função GLOBAL, e o nome curto colidia com o
 * `xmlNotaComItem()` de `tests/Feature/NotaItemUnificadoServiceTest.php` — outra assinatura, outro
 * propósito. A colisão só aparece na suíte inteira; rodando por diretório passava despercebida.
 */
function xmlNotaComItemDoCliente(User $u, Cliente $c, string $chave, string $cfop, string $cst, float $valor, string $codItem, string $ncm = '22011000'): void
{
    $id = DB::table('xml_notas')->insertGetId([
        'user_id' => $u->id, 'cliente_id' => $c->id, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => $chave, 'numero_documento' => (string) random_int(1, 9999999),
        'data_emissao' => '2024-08-01', 'valor_total' => $valor, 'tipo_nota' => 0,
        'emit_documento' => '11111111000111', 'dest_documento' => '88888888000188',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('xml_notas_itens')->insert([
        'xml_nota_id' => $id, 'user_id' => $u->id, 'numero_item' => 1,
        'codigo_item' => $codItem, 'descricao' => $codItem, 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => $valor, 'valor_total' => $valor,
        'cfop' => $cfop, 'cst_icms' => $cst, 'aliquota_icms' => 18, 'ncm' => $ncm,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('porCfop/porCst/topProdutos incluem XML (cliente só-XML) e não dobram no dedup por chave', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'razao_social' => 'CLI FISCAL XML', 'documento' => '88888888000188',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false,
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);
    $chaveEfd = str_repeat('6', 44);

    // EFD: nota fiscal (chave) + C190 cfop 1102 / cst 00 / valor 1000.
    $nota = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => '1', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-08-01', 'chave_acesso' => $chaveEfd,
    ]);
    DB::table('efd_notas_consolidados')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id,
        'cfop' => '1102', 'cst_icms' => '00', 'aliquota_icms' => 18,
        'valor_operacao' => 1000, 'valor_bc_icms' => 1000, 'valor_icms' => 180, 'valor_ipi' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // XML mesma chave do EFD (dedup → NÃO conta) + XML chave nova cfop 5102 / valor 400 (conta).
    xmlNotaComItemDoCliente($user, $cliente, $chaveEfd, '1102', '00', 1000, 'DUP');
    xmlNotaComItemDoCliente($user, $cliente, str_repeat('7', 44), '5102', '20', 400, 'AGUA-XML');

    $svc = app(ClienteMovimentacaoService::class);

    $cfops = collect($svc->porCfop($cliente))->keyBy('cfop');
    expect($cfops['1102']['valor'])->toBe(1000.0);   // só EFD, XML duplicado fora
    expect($cfops['5102']['valor'])->toBe(400.0);    // XML novo entra
    expect($cfops)->toHaveCount(2);

    $csts = collect($svc->porCst($cliente))->keyBy('cst');
    expect($csts['00']['valor'])->toBe(1000.0);
    expect($csts['20']['valor'])->toBe(400.0);

    $prod = collect($svc->topProdutos($cliente))->keyBy('cod_item');
    expect($prod)->toHaveKey('AGUA-XML');            // item XML aparece
    expect($prod['AGUA-XML']['valor'])->toBe(400.0);
});

/** Nota XML + 1 item com impostos (icms/pis/cofins). */
function xmlItemTax(User $u, Cliente $c, string $chave, float $icms, float $pis, float $cofins, float $valor): void
{
    $id = DB::table('xml_notas')->insertGetId([
        'user_id' => $u->id, 'cliente_id' => $c->id, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => $chave, 'numero_documento' => (string) random_int(1, 9999999),
        'data_emissao' => '2024-09-01', 'valor_total' => $valor, 'tipo_nota' => 0,
        'emit_documento' => '11111111000111', 'dest_documento' => '20202020000120',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('xml_notas_itens')->insert([
        'xml_nota_id' => $id, 'user_id' => $u->id, 'numero_item' => 1,
        'codigo_item' => 'IT'.substr($chave, 0, 3), 'descricao' => 'item', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => $valor, 'valor_total' => $valor,
        'cfop' => '1102', 'cst_icms' => '00', 'aliquota_icms' => 18,
        'valor_icms' => $icms, 'valor_pis' => $pis, 'valor_cofins' => $cofins,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('impostos: XML soma item-level deduplicado no eixo do imposto (ICMS vs fiscal, PIS/COFINS vs contribuições)', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id, 'razao_social' => 'CLI IMPOSTO', 'documento' => '20202020000120',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false,
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente->id, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);
    $chaveFiscal = str_repeat('c', 44);    // EFD fiscal (C190 icms 180)
    $chaveContrib = str_repeat('d', 44);   // EFD contribuições (pis 16.5 / cofins 76)
    $chaveSoXml = str_repeat('e', 44);     // só XML

    // EFD fiscal + C190 icms 180.
    $nf = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => '1', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-09-01', 'chave_acesso' => $chaveFiscal,
    ]);
    DB::table('efd_notas_consolidados')->insert([
        'efd_nota_id' => $nf->id, 'user_id' => $user->id, 'cfop' => '1102', 'cst_icms' => '00',
        'aliquota_icms' => 18, 'valor_operacao' => 1000, 'valor_bc_icms' => 1000, 'valor_icms' => 180, 'valor_ipi' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // EFD contribuições + item pis 16.5 / cofins 76.
    $nc = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente->id, 'importacao_id' => $imp->id,
        'numero' => '2', 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'contribuicoes',
        'tipo_operacao' => 'entrada', 'valor_total' => 500, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-09-01', 'chave_acesso' => $chaveContrib,
    ]);
    DB::table('efd_notas_itens')->insert([
        'efd_nota_id' => $nc->id, 'user_id' => $user->id, 'numero_item' => 1,
        'codigo_item' => 'PC', 'descricao' => 'item', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => 500, 'valor_total' => 500,
        'cfop' => 1102, 'cst_icms' => '00', 'aliquota_icms' => 0, 'valor_pis' => 16.5, 'valor_cofins' => 76,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // XML: duplicata fiscal (icms 180 → dedup fora) + duplicata contrib (pis/cofins → dedup fora) + só-XML.
    xmlItemTax($user, $cliente, $chaveFiscal, 180, 0, 0, 1000);
    xmlItemTax($user, $cliente, $chaveContrib, 0, 16.5, 76, 500);
    xmlItemTax($user, $cliente, $chaveSoXml, 90, 8, 37, 500);

    $r = app(ClienteMovimentacaoService::class)->impostos($cliente);
    expect($r['icms'])->toBe(270.0);     // 180 EFD-C190 + 90 só-XML (XML fiscal-dup fora)
    expect($r['pis'])->toBe(24.5);       // 16.5 EFD-contrib + 8 só-XML (XML contrib-dup fora)
    expect($r['cofins'])->toBe(113.0);   // 76 EFD-contrib + 37 só-XML
});
