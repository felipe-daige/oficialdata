<?php

use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\User;
use App\Services\Consultas\ClienteFiscalResumoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function cfrSetup(): array
{
    $user = User::factory()->create();
    $cliente = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'HIDRATOP LTDA', 'documento' => '00000000000100',
        'is_empresa_propria' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $fornecedor = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'razao_social' => 'DISTRIBUIDORA X',
        'documento' => '11111111000111', 'origem_tipo' => 'MANUAL', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $comprador = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'razao_social' => 'MERCADO Y',
        'documento' => '22222222000122', 'origem_tipo' => 'MANUAL', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);

    DB::table('efd_catalogo_itens')->insert([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'importacao_id' => $imp->id,
        'cod_item' => 'AGUA', 'descr_item' => 'AGUA MINERAL 500ML', 'tipo_item' => '00',
        'cod_ncm' => '22011000', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $mkNota = fn (int $pid, string $op, float $v, string $dt) => EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'participante_id' => $pid,
        'importacao_id' => $imp->id, 'numero' => random_int(1, 1_000_000), 'serie' => '1',
        'modelo' => '55', 'origem_arquivo' => 'fiscal', 'tipo_operacao' => $op,
        'valor_total' => $v, 'valor_desconto' => 0, 'cancelada' => false, 'data_emissao' => $dt,
    ])->id;

    $ni = 0;
    $mkItem = function (int $notaId, string $cod, float $valor) use ($user, &$ni) {
        $ni++;
        DB::table('efd_notas_itens')->insert([
            'efd_nota_id' => $notaId, 'user_id' => $user->id, 'numero_item' => $ni,
            'codigo_item' => $cod, 'descricao' => 'item', 'quantidade' => 1,
            'unidade_medida' => 'UN', 'valor_unitario' => $valor, 'valor_total' => $valor,
            'cfop' => 1102, 'cst_icms' => '00', 'aliquota_icms' => 18, 'created_at' => now(), 'updated_at' => now(),
        ]);
    };

    // 2 entradas (compras) do fornecedor: 1000 + 200; 1 saida (venda) ao comprador: 700
    $e1 = $mkNota($fornecedor, 'entrada', 1000, '2024-01-05');
    $e2 = $mkNota($fornecedor, 'entrada', 200, '2024-03-10');
    $s1 = $mkNota($comprador, 'saida', 700, '2024-06-20');
    $mkItem($e1, 'AGUA', 1000);
    $mkItem($e2, 'AGUA', 200);
    $mkItem($s1, 'AGUA', 700);

    // ruído ignorado: contribuicoes + cancelada
    $mkNota($fornecedor, 'entrada', 9999, '2024-02-02'); // será marcada contrib abaixo
    DB::table('efd_notas')->where('valor_total', 9999)->update(['origem_arquivo' => 'contribuicoes']);

    return compact('user', 'cliente', 'fornecedor', 'comprador');
}

it('agrega volume do ledger próprio do cliente (entradas/saídas, período)', function () {
    $d = cfrSetup();
    $r = app(ClienteFiscalResumoService::class)->paraClientes($d['user']->id, [$d['cliente']]);

    expect($r)->toHaveKey($d['cliente']);
    $f = $r[$d['cliente']];
    expect($f['perspectiva'])->toBe('cliente');
    expect($f['papel'])->toBeNull();
    expect($f['total_comprado'])->toEqual(1200.0);  // 1000+200, sem contrib
    expect($f['total_vendido'])->toEqual(700.0);
    expect($f['qtd_entrada'])->toBe(2);
    expect($f['qtd_saida'])->toBe(1);
    expect($f['qtd_notas'])->toBe(3);
    expect($f['primeira_nota'])->toBe('2024-01-05');
    expect($f['ultima_nota'])->toBe('2024-06-20');
    expect($f['relacionamentos_titulo'])->toBe('Principais contrapartes');
});

it('top_produtos do cliente vem do catálogo, ordenado por valor', function () {
    $d = cfrSetup();
    $f = app(ClienteFiscalResumoService::class)->paraClientes($d['user']->id, [$d['cliente']])[$d['cliente']];
    expect($f['top_produtos'][0]['cod_item'])->toBe('AGUA');
    expect($f['top_produtos'][0]['valor'])->toEqual(1900.0);  // 1000+200+700
    expect($f['top_produtos'][0]['ncm'])->toBe('22011000');
});

it('relacionamentos = contrapartes (participantes) com papel', function () {
    $d = cfrSetup();
    $f = app(ClienteFiscalResumoService::class)->paraClientes($d['user']->id, [$d['cliente']])[$d['cliente']];
    $porNome = collect($f['relacionamentos'])->keyBy('nome');
    expect($f['empresas_count'])->toBe(2);
    expect($porNome['DISTRIBUIDORA X']['papel'])->toBe('fornecedor');  // só entrada
    expect($porNome['DISTRIBUIDORA X']['valor_entrada'])->toEqual(1200.0);
    expect($porNome['DISTRIBUIDORA X']['is_propria'])->toBeFalse();
    expect($porNome['MERCADO Y']['papel'])->toBe('cliente');           // só saida
    expect($porNome['MERCADO Y']['valor_saida'])->toEqual(700.0);
});

it('cliente sem nota fica ausente; não vaza entre usuários', function () {
    $d = cfrSetup();
    $vazio = DB::table('clientes')->insertGetId([
        'user_id' => $d['user']->id, 'razao_social' => 'SEM NOTA', 'documento' => '00000000000999',
        'is_empresa_propria' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $r = app(ClienteFiscalResumoService::class)->paraClientes($d['user']->id, [$vazio]);
    expect($r)->toBe([]);

    $outro = User::factory()->create();
    expect(app(ClienteFiscalResumoService::class)->paraClientes($outro->id, [$d['cliente']]))->toBe([]);
});

it('config panorama_fiscal.maximo limita o nº de contrapartes', function () {
    config(['consultas.panorama_fiscal.maximo' => 1]);  // cfrSetup tem 2 contrapartes
    $d = cfrSetup();
    $f = app(ClienteFiscalResumoService::class)->paraClientes($d['user']->id, [$d['cliente']])[$d['cliente']];
    expect($f['relacionamentos'])->toHaveCount(1);
    expect($f['empresas_count'])->toBe(2);  // contagem real preservada (só a lista é capada)
});

it('cliente: top_notas preenchido sempre (sem flag), ordenado por valor', function () {
    $d = cfrSetup();
    $f = app(ClienteFiscalResumoService::class)->paraClientes($d['user']->id, [$d['cliente']])[$d['cliente']];
    expect($f)->toHaveKeys(['top_notas_entrada', 'top_notas_saida']);
    expect($f['top_notas_entrada'][0]['valor'])->toEqual(1000.0);  // 1000 > 200; contribuicoes(9999) fora
    expect($f['top_notas_saida'][0]['valor'])->toEqual(700.0);
});

/** Insere nota XML de um cliente. tipo_nota já na perspectiva do dono: entrada=0, saída=1. */
function xmlResumo(User $u, int $clienteId, string $papel, float $v, string $chave): void
{
    DB::table('xml_notas')->insert([
        'user_id' => $u->id, 'cliente_id' => $clienteId, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => $chave, 'numero_documento' => (string) random_int(1, 9999999),
        'data_emissao' => '2024-07-01', 'valor_total' => $v,
        'tipo_nota' => $papel === 'entrada' ? 0 : 1,
        'emit_documento' => '11111111000111', 'dest_documento' => '00000000000100',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('inclui movimentação só-XML no panorama (cliente sem nenhum EFD)', function () {
    $user = User::factory()->create();
    $cliente = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'SO XML LTDA', 'documento' => '55555555000155',
        'is_empresa_propria' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    xmlResumo($user, $cliente, 'entrada', 5000, str_repeat('7', 44));
    xmlResumo($user, $cliente, 'saida', 2000, str_repeat('8', 44));

    $r = app(ClienteFiscalResumoService::class)->paraClientes($user->id, [$cliente]);
    expect($r)->toHaveKey($cliente);            // antes: cliente só-XML sumia do panorama
    $f = $r[$cliente];
    expect($f['total_comprado'])->toEqual(5000.0);
    expect($f['total_vendido'])->toEqual(2000.0);
    expect($f['qtd_notas'])->toBe(2);
});

it('não dobra nota presente em XML e EFD — EFD vence na chave', function () {
    $user = User::factory()->create();
    $cliente = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'DEDUP LTDA', 'documento' => '66666666000166',
        'is_empresa_propria' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);
    $chaveEfd = str_repeat('9', 44);

    // EFD entrada 1000 com chave; XML mesma chave (ignorado) + XML entrada 500 chave nova (conta).
    EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'importacao_id' => $imp->id,
        'numero' => 1, 'serie' => '1', 'modelo' => '55', 'origem_arquivo' => 'fiscal',
        'tipo_operacao' => 'entrada', 'valor_total' => 1000, 'valor_desconto' => 0,
        'cancelada' => false, 'data_emissao' => '2024-07-02', 'chave_acesso' => $chaveEfd,
    ]);
    xmlResumo($user, $cliente, 'entrada', 1000, $chaveEfd);           // duplicata → ignorada
    xmlResumo($user, $cliente, 'entrada', 500, str_repeat('a', 44));  // nova → conta

    $f = app(ClienteFiscalResumoService::class)->paraClientes($user->id, [$cliente])[$cliente];
    expect($f['total_comprado'])->toEqual(1500.0);  // 1000 EFD + 500 XML novo, NÃO 2500
    expect($f['qtd_entrada'])->toBe(2);
});

it('panorama: top_cfops/top_produtos/contrapartes incluem XML (cliente só-XML)', function () {
    $user = User::factory()->create();
    $cliente = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'PANORAMA XML', 'documento' => '99999999000199',
        'is_empresa_propria' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $forn = DB::table('participantes')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'razao_social' => 'FORNEC XML',
        'documento' => '12312312000199', 'origem_tipo' => 'xml', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // XML: cliente é dono (dest → entrada, tipo_nota=0); contraparte = emit_participante_id = FORN.
    $xmlId = DB::table('xml_notas')->insertGetId([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'tipo_documento' => 'NFE', 'origem' => 'importacao',
        'chave_acesso' => str_repeat('b', 44), 'numero_documento' => '1', 'data_emissao' => '2024-09-01',
        'valor_total' => 500, 'tipo_nota' => 0, 'emit_participante_id' => $forn,
        'emit_documento' => '12312312000199', 'dest_documento' => '99999999000199',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('xml_notas_itens')->insert([
        'xml_nota_id' => $xmlId, 'user_id' => $user->id, 'numero_item' => 1,
        'codigo_item' => 'XPROD', 'descricao' => 'PRODUTO XML', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => 500, 'valor_total' => 500,
        'cfop' => '1102', 'cst_icms' => '00', 'aliquota_icms' => 18, 'ncm' => '22011000',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $f = app(ClienteFiscalResumoService::class)->paraClientes($user->id, [$cliente])[$cliente];

    expect($f['total_comprado'])->toEqual(500.0);
    expect(collect($f['top_cfops'])->pluck('cfop'))->toContain(1102);
    expect(collect($f['top_produtos'])->pluck('cod_item'))->toContain('XPROD');
    expect(collect($f['relacionamentos'])->pluck('nome'))->toContain('FORNEC XML');
    expect($f['empresas_count'])->toBe(1);
});
