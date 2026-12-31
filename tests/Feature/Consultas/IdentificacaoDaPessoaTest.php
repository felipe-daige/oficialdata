<?php

use App\Models\Pessoa;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\FecharLoteService;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use App\Services\Investigacao\IdentificacaoDaPessoa;
use App\Services\PrivCpfDataService;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/* RG, filiação e estado civil ficam na ficha da pessoa, por conta e cifrados (31/12/2026). */

const IDP_CPF = '52998224725';

function idpDados(array $mais = []): array
{
    return $mais + ['documento' => IDP_CPF, 'nome_mae' => 'Ana Teste', 'rg' => '12.345.678', 'rg_digito' => '9', 'orgao_expedidor' => 'SSP',
        'uf_rg' => 'SP', 'genero' => 'FEMININO', 'estado_civil' => 'Casado', 'nacionalidade' => 'Brasileira', 'cin_expedicao' => '2024-05-10'];
}

it('o que se digita uma vez volta preenchido na próxima consulta da mesma conta', function () {
    $u = User::factory()->create();
    $this->actingAs($u)->postJson('/app/consulta/nova/perfil-pf', idpDados())->assertOk()->assertJson(['salvo' => true]);

    $this->getJson('/app/consulta/nova/perfil-pf?documento='.IDP_CPF)->assertOk()->assertJson(['dados_pf' => [
        'nome_mae' => 'Ana Teste', 'rg' => '12345678', 'rg_digito' => '9', 'orgao_expedidor' => 'SSP', 'uf_rg' => 'SP',
        'genero' => 'FEMININO', 'estado_civil' => 'Casado', 'nacionalidade' => 'Brasileira', 'cin_expedicao' => '2024-05-10']]);
});

it('o RG digitado numa conta não aparece em outra nem no perfil comum por CPF', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $this->actingAs($a)->postJson('/app/consulta/nova/perfil-pf', idpDados())->assertOk();

    $deB = $this->actingAs($b)->getJson('/app/consulta/nova/perfil-pf?documento='.IDP_CPF)->assertOk()->json('dados_pf');
    expect($deB)->not->toHaveKeys(['rg', 'rg_digito', 'orgao_expedidor', 'uf_rg', 'genero', 'estado_civil', 'nacionalidade', 'cin_expedicao'])
        ->and(app(PrivCpfDataService::class)->identidadeConhecida(IDP_CPF))->not->toHaveKeys(['rg', 'estado_civil'])
        ->and(app(IdentificacaoDaPessoa::class)->daFicha($b->id, IDP_CPF))->toBe([]);
});

it('fica cifrado no banco e fora da resposta do model', function () {
    $u = User::factory()->create();
    app(IdentificacaoDaPessoa::class)->lembrar($u->id, IDP_CPF, idpDados());

    expect(DB::table('pessoas')->where('user_id', $u->id)->value('identificacao'))->not->toContain('12345678')->not->toContain('Ana')
        ->and(Pessoa::where('user_id', $u->id)->first()->toArray())->not->toHaveKey('identificacao');
});

it('o digitado mais novo vence, o vazio preserva e o inválido não entra', function () {
    $s = app(IdentificacaoDaPessoa::class);
    $u = User::factory()->create();
    $s->lembrar($u->id, IDP_CPF, idpDados());
    $s->lembrar($u->id, IDP_CPF, ['rg' => '999', 'orgao_expedidor' => '', 'uf_rg' => 'XX', 'estado_civil' => 'qualquer', 'cin_expedicao' => '0002-01-01']);

    expect($s->conhecidas($u->id, [IDP_CPF])[IDP_CPF]['informado'])
        ->toMatchArray(['rg' => '999', 'orgao_expedidor' => 'SSP', 'uf_rg' => 'SP', 'estado_civil' => 'Casado', 'cin_expedicao' => '2024-05-10']);
});

it('a consulta paga preenche o que falta e nunca passa por cima do digitado', function () {
    $u = User::factory()->create();
    $cliente = DB::table('clientes')->insertGetId(['user_id' => $u->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now()]);
    $participante = DB::table('participantes')->insertGetId(['user_id' => $u->id, 'cliente_id' => $cliente, 'documento' => IDP_CPF,
        'razao_social' => 'FULANA', 'created_at' => now(), 'updated_at' => now()]);
    $lote = DB::table('consulta_lotes')->insertGetId(['user_id' => $u->id, 'cliente_id' => $cliente, 'status' => 'processando',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 't', 'created_at' => now(), 'updated_at' => now()]);
    $s = app(IdentificacaoDaPessoa::class);
    $s->lembrar($u->id, IDP_CPF, ['nome_mae' => 'Mãe Digitada']);

    app(PersistenciaCnpj::class)->gravar($lote, 'participante', $participante, new ResultadoFonte('investigativa_cpf',
        ['investigativa_cpf' => ['status' => 'Positiva', 'mae' => 'MAE DA FONTE', 'pai' => 'PAI DA FONTE', 'sexo' => 'F',
            'estado_civil' => 'VIÚVA', 'nacionalidade' => 'BRASILEIRA']], 'sucesso', 5));
    app(FecharLoteService::class)->fechar($lote, resumo: []);

    $prefill = app(PrivCpfDataService::class)->identidadesConhecidas([IDP_CPF], $u->id)[IDP_CPF]['dados_pf'];
    expect($prefill)->toMatchArray(['nome_mae' => 'Mãe Digitada', 'nome_pai' => 'PAI DA FONTE', 'genero' => 'FEMININO',
        'estado_civil' => 'Viúvo', 'nacionalidade' => 'BRASILEIRA'])
        // Na ficha, o que veio da fonte sai pela consulta dela, com o filtro de fonte sensível: aqui, só o digitado.
        ->and($s->daFicha($u->id, IDP_CPF))->toBe([['campo' => 'nome_mae', 'label' => 'Mãe', 'valor' => 'Mãe Digitada']]);
});

it('a ficha recebe rótulo e valor legível', function () {
    $u = User::factory()->create();
    app(IdentificacaoDaPessoa::class)->lembrar($u->id, IDP_CPF, ['cin_expedicao' => '2024-05-10', 'genero' => 'FEMININO']);

    expect(app(IdentificacaoDaPessoa::class)->daFicha($u->id, IDP_CPF))->toBe([
        ['campo' => 'cin_expedicao', 'label' => 'Expedição da CIN', 'valor' => '10/05/2024'],
        ['campo' => 'genero', 'label' => 'Gênero', 'valor' => 'Feminino'],
    ]);
});
