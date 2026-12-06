<?php

use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\NfeConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Models\XmlImportacao;
use App\Models\XmlNota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

function clearanceMakeUser(): User
{
    return User::factory()->create();
}

function clearanceClientePropria(User $u): Cliente
{
    return Cliente::firstOrCreate(
        ['user_id' => $u->id, 'is_empresa_propria' => true],
        [
            'tipo_pessoa' => 'PJ',
            'documento' => '00000000000191',
            'razao_social' => 'Empresa Propria',
        ]
    );
}

function clearanceMakeEfdNota(User $u, array $overrides = []): EfdNota
{
    $cliente = clearanceClientePropria($u);

    $imp = EfdImportacao::create([
        'user_id' => $u->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    $part = Participante::firstOrCreate(
        [
            'user_id' => $u->id,
            'documento' => $overrides['part_cnpj'] ?? '13305697000150',
        ],
        [
            'cliente_id' => $cliente->id,
            'razao_social' => $overrides['part_razao'] ?? 'Participante SPED',
        ]
    );

    unset($overrides['part_cnpj'], $overrides['part_razao']);

    return EfdNota::create(array_merge([
        'user_id' => $u->id,
        'cliente_id' => $cliente->id,
        'participante_id' => $part->id,
        'importacao_id' => $imp->id,
        'chave_acesso' => '35240413305697000150550000000404041953940992',
        'modelo' => '55',
        'numero' => 40404,
        'serie' => '0',
        'data_emissao' => '2026-01-15',
        'tipo_operacao' => 'entrada',
        'valor_total' => 161.00,
        'valor_desconto' => 0,
        'origem_arquivo' => 'fiscal',
        'metadados' => [],
    ], $overrides));
}

function clearanceMakeXmlNota(User $u, array $overrides = []): XmlNota
{
    $cliente = clearanceClientePropria($u);

    $imp = XmlImportacao::create([
        'user_id' => $u->id,
        'cliente_id' => $cliente->id,
        'status' => 'concluido',
        'tipo_documento' => 'NFE',
    ]);

    return XmlNota::create(array_merge([
        'user_id' => $u->id,
        'importacao_xml_id' => $imp->id,
        'cliente_id' => $cliente->id,
        'chave_acesso' => '35240413305697000150550000000404041953940993',
        'tipo_documento' => 'NFE',
        'numero_documento' => 12345,
        'serie' => 1,
        'data_emissao' => '2026-01-10 10:00:00',
        'valor_total' => 999.99,
        'tipo_nota' => XmlNota::TIPO_SAIDA,
        'emit_documento' => '00000000000191',
        'emit_razao_social' => 'Empresa Propria',
        'dest_documento' => '13305697000150',
        'dest_razao_social' => 'Destinatario XYZ',
    ], $overrides));
}

function clearanceMakeNfeSnapshot(User $u, string $chave, string $status = 'AUTORIZADA'): NfeConsulta
{
    return NfeConsulta::create([
        'user_id' => $u->id,
        'chave_acesso' => $chave,
        'tipo_documento' => 'NFE',
        'status' => $status,
        'consultado_em' => '2026-07-13 12:00:00',
    ]);
}

it('retorna grade vazia com mensagem de escopo quando o usuario nao tem notas', function () {
    $u = clearanceMakeUser();

    actingAs($u)
        ->get('/app/clearance/notas')
        ->assertOk()
        ->assertSee('Nenhuma nota');
});

it('lista notas EFD quando o usuario nao possui XML', function () {
    $u = clearanceMakeUser();
    clearanceMakeEfdNota($u, ['numero' => 40404]);

    actingAs($u)
        ->get('/app/clearance/notas')
        ->assertOk()
        ->assertSee('40404')
        ->assertSee('EFD');
});

it('ordena por maior valor total ao abrir a listagem', function () {
    $u = clearanceMakeUser();

    clearanceMakeXmlNota($u, [
        'chave_acesso' => str_repeat('1', 44),
        'numero_documento' => 10001,
        'data_emissao' => '2026-12-31 10:00:00',
        'valor_total' => 100.00,
        'emit_razao_social' => 'Menor Volume Fiscal',
    ]);
    clearanceMakeXmlNota($u, [
        'chave_acesso' => str_repeat('2', 44),
        'numero_documento' => 10002,
        'data_emissao' => '2026-01-01 10:00:00',
        'valor_total' => 900.00,
        'emit_razao_social' => 'Maior Volume Fiscal',
    ]);

    actingAs($u)
        ->get('/app/clearance/notas')
        ->assertOk()
        ->assertSeeInOrder(['Maior Volume Fiscal', 'Menor Volume Fiscal']);
});

it('mostra na lista o status persistido pela consulta SEFAZ para XML e EFD', function () {
    $u = clearanceMakeUser();
    $chaveXml = str_repeat('3', 44);
    $chaveEfd = str_repeat('4', 44);

    clearanceMakeXmlNota($u, [
        'chave_acesso' => $chaveXml,
        'numero_documento' => 31001,
        'validacao' => null,
    ]);
    clearanceMakeEfdNota($u, [
        'chave_acesso' => $chaveEfd,
        'numero' => 41001,
    ]);
    clearanceMakeNfeSnapshot($u, $chaveXml, 'AUTORIZADA');
    clearanceMakeNfeSnapshot($u, $chaveEfd, 'CANCELADA');

    actingAs($u)
        ->get('/app/clearance/notas')
        ->assertOk()
        ->assertSee('>Autorizada</span>', false)
        ->assertSee('>Cancelada</span>', false);
});

it('filtra notas consultadas e nao consultadas e preserva o filtro no todosIds', function () {
    $u = clearanceMakeUser();
    $chaveConsultada = str_repeat('5', 44);
    $chaveNaoConsultada = str_repeat('6', 44);

    $consultada = clearanceMakeXmlNota($u, [
        'chave_acesso' => $chaveConsultada,
        'numero_documento' => 51001,
    ]);
    clearanceMakeXmlNota($u, [
        'chave_acesso' => $chaveNaoConsultada,
        'numero_documento' => 61001,
    ]);
    clearanceMakeNfeSnapshot($u, $chaveConsultada);

    actingAs($u)
        ->get('/app/clearance/notas?status_consulta=consultadas')
        ->assertOk()
        ->assertSee('51001')
        ->assertDontSee('61001');

    actingAs($u)
        ->get('/app/clearance/notas?status_consulta=nao_consultadas')
        ->assertOk()
        ->assertSee('61001')
        ->assertDontSee('51001');

    $ids = actingAs($u)
        ->getJson('/app/clearance/notas/todos-ids?status_consulta=consultadas')
        ->assertOk()
        ->json('ids');

    expect($ids)->toBe([$consultada->id]);
});

it('deduplica linhas pela chave de acesso preferindo XML sobre EFD', function () {
    $u = clearanceMakeUser();
    $chave = '35240413305697000150550000000404041953940992';

    // Número da EFD escolhido p/ NÃO colidir com substring da chave (que contém "40404").
    clearanceMakeEfdNota($u, ['chave_acesso' => $chave, 'numero' => 88888]);
    clearanceMakeXmlNota($u, ['chave_acesso' => $chave, 'numero_documento' => 77777]);

    $response = actingAs($u)->get('/app/clearance/notas')->assertOk();

    $response->assertSee('77777');
    $response->assertDontSee('88888');
});

it('filtra por periodo em linhas XML e EFD', function () {
    $u = clearanceMakeUser();
    clearanceMakeEfdNota($u, ['data_emissao' => '2026-01-15', 'numero' => 1111, 'chave_acesso' => str_repeat('1', 44)]);
    clearanceMakeEfdNota($u, ['data_emissao' => '2026-03-15', 'numero' => 2222, 'chave_acesso' => str_repeat('2', 44)]);
    clearanceMakeXmlNota($u, ['data_emissao' => '2026-01-20 12:00:00', 'numero_documento' => 3333, 'chave_acesso' => str_repeat('3', 44)]);
    clearanceMakeXmlNota($u, ['data_emissao' => '2026-03-20 12:00:00', 'numero_documento' => 4444, 'chave_acesso' => str_repeat('4', 44)]);

    $response = actingAs($u)
        ->get('/app/clearance/notas?periodo_de=2026-01-01&periodo_ate=2026-01-31')
        ->assertOk();

    $response->assertSee('1111');
    $response->assertSee('3333');
    $response->assertDontSee('2222');
    $response->assertDontSee('4444');
});

it('filtra por CNPJ de participante em linhas XML (emit/dest) e EFD (join)', function () {
    $u = clearanceMakeUser();

    clearanceMakeEfdNota($u, [
        'chave_acesso' => str_repeat('1', 44),
        'numero' => 1111,
        'part_cnpj' => '11111111000191',
        'part_razao' => 'Fornecedor A',
    ]);
    clearanceMakeEfdNota($u, [
        'chave_acesso' => str_repeat('2', 44),
        'numero' => 2222,
        'part_cnpj' => '22222222000192',
        'part_razao' => 'Fornecedor B',
    ]);
    clearanceMakeXmlNota($u, [
        'chave_acesso' => str_repeat('3', 44),
        'numero_documento' => 3333,
        'emit_documento' => '11111111000191',
    ]);

    $response = actingAs($u)
        ->get('/app/clearance/notas?participante_cnpj=11111111000191')
        ->assertOk();

    $response->assertSee('1111');
    $response->assertSee('3333');
    $response->assertDontSee('2222');
});

it('filtra por tipo_nota mapeando corretamente entre XML e EFD', function () {
    $u = clearanceMakeUser();

    clearanceMakeEfdNota($u, ['chave_acesso' => str_repeat('1', 44), 'numero' => 1111, 'tipo_operacao' => 'entrada']);
    clearanceMakeEfdNota($u, ['chave_acesso' => str_repeat('2', 44), 'numero' => 2222, 'tipo_operacao' => 'saida']);
    clearanceMakeXmlNota($u, ['chave_acesso' => str_repeat('3', 44), 'numero_documento' => 3333, 'tipo_nota' => XmlNota::TIPO_ENTRADA]);
    clearanceMakeXmlNota($u, ['chave_acesso' => str_repeat('4', 44), 'numero_documento' => 4444, 'tipo_nota' => XmlNota::TIPO_SAIDA]);

    $response = actingAs($u)
        ->get('/app/clearance/notas?tipo_nota=entrada')
        ->assertOk();

    $response->assertSee('1111');
    $response->assertSee('3333');
    $response->assertDontSee('2222');
    $response->assertDontSee('4444');
});

it('status=validadas retorna apenas XML com validacao preenchida', function () {
    $u = clearanceMakeUser();

    clearanceMakeEfdNota($u, ['chave_acesso' => str_repeat('1', 44), 'numero' => 1111]);
    clearanceMakeXmlNota($u, [
        'chave_acesso' => str_repeat('3', 44),
        'numero_documento' => 3333,
        'validacao' => ['classificacao' => 'conforme', 'alertas' => []],
    ]);
    clearanceMakeXmlNota($u, ['chave_acesso' => str_repeat('4', 44), 'numero_documento' => 4444, 'validacao' => null]);

    $response = actingAs($u)
        ->get('/app/clearance/notas?status_validacao=validadas')
        ->assertOk();

    $response->assertSee('3333');
    // `1111` sozinho casa com o SVG do ícone de lua do tema ("0 1111.2 3"): procura o número fora
    // de dígito vizinho e de atributo `d`.
    expect(preg_match('/(?<![\d.])1111(?![\d.])/', preg_replace('/\sd="[^"]*"/', '', $response->getContent())))->toBe(0);
    $response->assertDontSee('4444');
});

it('status=nao_validadas inclui todas as EFD e XML sem validacao', function () {
    $u = clearanceMakeUser();

    clearanceMakeEfdNota($u, ['chave_acesso' => str_repeat('1', 44), 'numero' => 1111]);
    clearanceMakeXmlNota($u, [
        'chave_acesso' => str_repeat('3', 44),
        'numero_documento' => 3333,
        'validacao' => ['classificacao' => 'conforme', 'alertas' => []],
    ]);
    clearanceMakeXmlNota($u, ['chave_acesso' => str_repeat('4', 44), 'numero_documento' => 4444, 'validacao' => null]);

    $response = actingAs($u)
        ->get('/app/clearance/notas?status_validacao=nao_validadas')
        ->assertOk();

    $response->assertSee('1111');
    $response->assertSee('4444');
    $response->assertDontSee('3333');
});

it('todosIds retorna ids totais com mapa de origens respeitando dedupe por chave', function () {
    $u = clearanceMakeUser();

    // Avanca o sequence de xml_notas para evitar colisao de id com efd_notas (id colidido
    // nao consegue ser representado no mapa origens, limitacao conhecida do contrato).
    $cliente = clearanceClientePropria($u);
    $impSeed = XmlImportacao::create([
        'user_id' => $u->id,
        'cliente_id' => $cliente->id,
        'status' => 'concluido',
        'tipo_documento' => 'NFE',
    ]);
    DB::table('xml_notas')->insert([
        'user_id' => $u->id,
        'importacao_xml_id' => $impSeed->id,
        'chave_acesso' => str_repeat('9', 44),
        'tipo_documento' => 'NFE',
        'numero_documento' => 0,
        'serie' => 1,
        'data_emissao' => '2026-01-01 00:00:00',
        'valor_total' => 0,
        'tipo_nota' => XmlNota::TIPO_SAIDA,
        'emit_documento' => '00000000000191',
        'dest_documento' => '00000000000000',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('xml_notas')->where('chave_acesso', str_repeat('9', 44))->delete();

    $efdUnico = clearanceMakeEfdNota($u, ['chave_acesso' => str_repeat('1', 44), 'numero' => 1111]);
    $efdDup = clearanceMakeEfdNota($u, ['chave_acesso' => str_repeat('2', 44), 'numero' => 2222]);
    $xml = clearanceMakeXmlNota($u, ['chave_acesso' => str_repeat('3', 44), 'numero_documento' => 3333]);
    $xmlDup = clearanceMakeXmlNota($u, ['chave_acesso' => str_repeat('2', 44), 'numero_documento' => 4444]);

    $response = actingAs($u)
        ->get('/app/clearance/notas/todos-ids')
        ->assertOk()
        ->assertJson(['success' => true]);

    $payload = $response->json();

    expect($payload['ids'])->toEqualCanonicalizing([$xml->id, $xmlDup->id, $efdUnico->id]);
    expect($payload['total'])->toBe(3);

    $origens = (array) $payload['origens'];
    expect($origens[$xml->id])->toBe('xml');
    expect($origens[$xmlDup->id])->toBe('xml');
    expect($origens[$efdUnico->id])->toBe('efd');
});
