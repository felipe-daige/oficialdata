<?php

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\CadastroPessoaEstudio;
use App\Services\Investigacao\DesfazerAlvo;
use App\Services\Investigacao\RedeInicioEstudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

/** A pessoa da conta para o documento, como os gatilhos do legado a gravaram. */
function pessoaDoLegadoTeste(int $conta, string $documento): ?object
{
    return DB::table('pessoas')->where(['user_id' => $conta, 'documento' => $documento])->first();
}

it('cliente novo vira pessoa com cadastro e a marca de empresa própria', function () {
    $u = User::factory()->create();
    // O cadastro grava created_at em UTC; a pessoa, na hora local da sessão (a do padrão now()).
    DB::statement("SET LOCAL TIME ZONE 'America/Sao_Paulo'");
    $this->travelTo('2025-03-10 12:00:00');
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'COSTA & LIMA', 'uf' => 'SP', 'municipio' => 'Campinas',
        'inscricao_estadual' => '123', 'is_empresa_propria' => true]);
    $p = DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '11222333000181'])->first();
    expect($p->cliente_id)->toBe($c->id)->and($p->propria)->toBeTrue()->and($p->nome)->toBe('COSTA & LIMA')
        ->and($p->created_at)->toBe('2025-03-10 09:00:00')
        ->and(json_decode($p->cadastro, true))->toMatchArray(['uf' => 'SP', 'municipio' => 'Campinas', 'inscricao_estadual' => '123'])
        ->and(json_decode($p->cadastro, true))->not->toHaveKey('suframa');
});

it('participante liga a pessoa que já existia sem trocar o nome dela', function () {
    $u = User::factory()->create();
    $id = DB::table('pessoas')->insertGetId(['user_id' => $u->id, 'documento' => '52998224725', 'nome' => 'Apelido']);
    $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id),
        'documento' => '52998224725', 'razao_social' => 'FULANO', 'uf' => 'MG', 'nome_fantasia' => '',
        'origem_ref' => ['lgpd' => ['finalidade' => 'Due diligence', 'base_legal' => 'Legítimo interesse']]]);

    $p = pessoaDoLegadoTeste($u->id, '52998224725');
    expect($p->id)->toBe($id)->and($p->nome)->toBe('Apelido')
        ->and($p->participante_id)->toBe($participante->id)->and($p->cliente_id)->toBeNull()->and($p->propria)->toBeFalse()
        ->and(json_decode($p->cadastro, true))->toMatchArray([
            'razao_social' => 'FULANO', 'uf' => 'MG',
            'lgpd' => ['finalidade' => 'Due diligence', 'base_legal' => 'Legítimo interesse'],
        ])
        ->and(json_decode($p->cadastro, true))->not->toHaveKeys(['nome_fantasia', 'email']);
});

it('participante que vira cliente continua a mesma pessoa', function () {
    $u = User::factory()->create();
    DB::statement("SET LOCAL TIME ZONE 'America/Sao_Paulo'");
    $this->travelTo('2025-03-10 12:00:00');
    $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id),
        'documento' => '11222333000181', 'razao_social' => 'ACME']);
    $this->travelBack();
    $antes = pessoaDoLegadoTeste($u->id, '11222333000181');
    expect($antes->participante_id)->toBe($participante->id)->and($antes->created_at)->toBe('2025-03-10 09:00:00');

    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME LTDA', 'uf' => 'RJ']);

    $depois = pessoaDoLegadoTeste($u->id, '11222333000181');
    expect(Participante::whereKey($participante->id)->exists())->toBeFalse()
        ->and($depois->id)->toBe($antes->id)->and($depois->cliente_id)->toBe($c->id)->and($depois->created_at)->toBe($antes->created_at)
        ->and($depois->participante_id)->toBeNull()->and($depois->nome)->toBe('ACME')
        ->and(json_decode($depois->cadastro, true))->toMatchArray(['razao_social' => 'ACME LTDA', 'uf' => 'RJ'])
        // A empresa do teste (dono do participante) e esta.
        ->and(DB::table('pessoas')->where('user_id', $u->id)->count())->toBe(2);
});

it('participante com o documento de um cliente não mexe na pessoa do cliente', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME LTDA', 'uf' => 'RJ']);
    Participante::create(['user_id' => $u->id, 'cliente_id' => $c->id, 'documento' => '11222333000181',
        'razao_social' => 'ACME DA NOTA', 'uf' => 'SP']);

    $p = pessoaDoLegadoTeste($u->id, '11222333000181');
    expect($p->cliente_id)->toBe($c->id)->and($p->participante_id)->toBeNull()->and($p->nome)->toBe('ACME LTDA')
        ->and(json_decode($p->cadastro, true))->toMatchArray(['razao_social' => 'ACME LTDA', 'uf' => 'RJ']);
});

it('renomear cliente leva o nome novo à pessoa', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'NOME ANTIGO']);

    $c->update(['razao_social' => 'NOME NOVO']);

    expect(pessoaDoLegadoTeste($u->id, '11222333000181')->nome)->toBe('NOME NOVO');
});

it('renomear participante leva o nome novo à pessoa', function () {
    $u = User::factory()->create();
    $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => donoTeste($u->id),
        'documento' => '52998224725', 'razao_social' => 'NOME ANTIGO']);

    $participante->update(['razao_social' => 'NOME NOVO']);

    expect(pessoaDoLegadoTeste($u->id, '52998224725')->nome)->toBe('NOME NOVO');
});

it('salvar cliente sem mudar o nome não troca o nome dado à pessoa', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'RAZAO SOCIAL']);
    DB::table('pessoas')->where(['user_id' => $u->id, 'documento' => '11222333000181'])->update(['nome' => 'Apelido']);

    $c->update(['uf' => 'SP']);

    expect(pessoaDoLegadoTeste($u->id, '11222333000181')->nome)->toBe('Apelido');
});

it('cadastro que troca de documento solta a pessoa anterior', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ANTES', 'is_empresa_propria' => true]);
    $c->update(['documento' => '12ABC34501DE35']);

    $antiga = pessoaDoLegadoTeste($u->id, '11222333000181');
    $nova = pessoaDoLegadoTeste($u->id, '12ABC34501DE35');
    expect($antiga->cliente_id)->toBeNull()->and($antiga->propria)->toBeFalse()
        ->and($nova->cliente_id)->toBe($c->id)->and($nova->propria)->toBeTrue();
});

it('cadastro que muda de conta grava e liga a pessoa da conta nova', function () {
    $antes = User::factory()->create();
    $depois = User::factory()->create();
    $c = Cliente::create(['user_id' => $antes->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'MUDA', 'is_empresa_propria' => true]);
    $participante = Participante::create(['user_id' => $antes->id, 'cliente_id' => $c->id,
        'documento' => '52998224725', 'razao_social' => 'MUDA TAMBÉM']);

    $c->update(['user_id' => $depois->id]);
    $participante->update(['user_id' => $depois->id]);

    $velha = pessoaDoLegadoTeste($antes->id, '11222333000181');
    $nova = pessoaDoLegadoTeste($depois->id, '11222333000181');
    expect($velha->cliente_id)->toBeNull()->and($velha->propria)->toBeFalse()
        ->and($nova->cliente_id)->toBe($c->id)->and($nova->propria)->toBeTrue()
        ->and(pessoaDoLegadoTeste($antes->id, '52998224725')->participante_id)->toBeNull()
        ->and(pessoaDoLegadoTeste($depois->id, '52998224725')->participante_id)->toBe($participante->id);
});

it('cliente apagado com participante do mesmo documento religa a pessoa ao participante e tira a marca de empresa própria', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'ACME LTDA', 'uf' => 'RJ', 'is_empresa_propria' => true]);
    $sozinho = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '12ABC34501DE35',
        'razao_social' => 'SEM PARTICIPANTE', 'uf' => 'MG']);
    $dono = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Dono']);
    // Gravado com o cliente de pé: a pessoa continua do cliente até ele sair.
    $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => $dono->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME DA NOTA', 'uf' => 'SP']);
    $antes = pessoaDoLegadoTeste($u->id, '11222333000181');
    expect($antes->cliente_id)->toBe($c->id)->and($antes->participante_id)->toBeNull()->and($antes->propria)->toBeTrue();

    $c->delete();
    $sozinho->delete();

    $depois = pessoaDoLegadoTeste($u->id, '11222333000181');
    expect($depois->id)->toBe($antes->id)->and($depois->cliente_id)->toBeNull()
        ->and($depois->participante_id)->toBe($participante->id)->and($depois->propria)->toBeFalse()
        ->and($depois->nome)->toBe('ACME LTDA')
        ->and(json_decode($depois->cadastro, true))->toMatchArray(['razao_social' => 'ACME DA NOTA', 'uf' => 'SP']);
    $solta = pessoaDoLegadoTeste($u->id, '12ABC34501DE35');
    expect($solta->cliente_id)->toBeNull()->and($solta->participante_id)->toBeNull()
        ->and(json_decode($solta->cadastro, true))->toMatchArray(['razao_social' => 'SEM PARTICIPANTE']);
});

it('rebaixar cliente para participante leva a mesma pessoa ao participante', function () {
    $u = User::factory()->create();
    Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '00000000000191',
        'razao_social' => 'Empresa do teste', 'is_empresa_propria' => true]);
    $alvo = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'Fulano', 'uf' => 'MG']);
    $antes = pessoaDoLegadoTeste($u->id, '52998224725');

    $this->artisan('clientes:rebaixar-participante', ['clientes' => [$alvo->id], '--force' => true])->assertExitCode(0);

    $participante = Participante::where(['user_id' => $u->id, 'documento' => '52998224725'])->sole();
    $depois = pessoaDoLegadoTeste($u->id, '52998224725');
    expect(Cliente::find($alvo->id))->toBeNull()
        ->and($depois->id)->toBe($antes->id)->and($depois->cliente_id)->toBeNull()
        ->and($depois->participante_id)->toBe($participante->id)
        ->and(json_decode($depois->cadastro, true))->toMatchArray(['uf' => 'MG']);
});

it('CNPJ alfanumérico vira pessoa com letras', function () {
    $u = User::factory()->create();
    $outra = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '12ABC34501DE35', 'razao_social' => 'ALFA']);
    Participante::create(['user_id' => $outra->id, 'cliente_id' => donoTeste($outra->id),
        'documento' => '12abc34501de35', 'razao_social' => 'ALFA']);

    expect(pessoaDoLegadoTeste($u->id, '12ABC34501DE35')->cliente_id)->toBe($c->id)
        ->and(pessoaDoLegadoTeste($outra->id, '12ABC34501DE35')->participante_id)->not->toBeNull();
});

it('documento fora do formato grava o cliente e não cria pessoa', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '123', 'razao_social' => 'Sem documento']);
    $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => $c->id, 'documento' => '456', 'razao_social' => 'Outro']);

    expect(Cliente::whereKey($c->id)->exists())->toBeTrue()
        ->and(Participante::whereKey($participante->id)->exists())->toBeTrue()
        ->and(DB::table('pessoas')->where('user_id', $u->id)->count())->toBe(0);
});

it('erro ao gravar a pessoa não derruba o cadastro antigo', function () {
    $u = User::factory()->create();
    DB::statement("ALTER TABLE pessoas ADD CONSTRAINT pessoas_teste_falha CHECK (nome IS DISTINCT FROM 'FALHA')");

    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'razao_social' => 'FALHA']);
    $participante = Participante::create(['user_id' => $u->id, 'cliente_id' => $c->id,
        'documento' => '52998224725', 'razao_social' => 'FALHA']);
    $c->update(['uf' => 'SP']);

    expect(Cliente::find($c->id)->uf)->toBe('SP')
        ->and(Participante::whereKey($participante->id)->exists())->toBeTrue()
        ->and(DB::table('pessoas')->where('user_id', $u->id)->count())->toBe(0);
});

it('nova empresa própria tira a marca da anterior', function () {
    $u = User::factory()->create();
    Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'PRIMEIRA', 'is_empresa_propria' => true]);
    Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725',
        'nome' => 'Dono', 'is_empresa_propria' => true]);

    expect(DB::table('pessoas')->where(['user_id' => $u->id, 'propria' => true])->pluck('documento')->all())
        ->toBe(['52998224725'])
        ->and(DB::table('pessoas')->where('user_id', $u->id)->count())->toBe(2);
});

it('desfazer recusa pessoa que ganhou cadastro antigo', function () {
    $u = User::factory()->create();
    $ficha = app(CadastroPessoaEstudio::class)->cadastrar($u->id, '52998224725');
    expect($ficha)->toHaveKey('desfazer');

    Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Fulano']);

    expect(fn () => app(DesfazerAlvo::class)->executar($u->id, $ficha['id'], $ficha['desfazer']))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(409));
    expect(DB::table('pessoas')->where('id', $ficha['id'])->exists())->toBeTrue();
});

it('empresa própria fica fora das fichas da consulta e do Início', function () {
    Http::preventStrayRequests();
    $admin = User::factory()->create(['is_admin' => true]);
    Cliente::create(['user_id' => $admin->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'MINHA EMPRESA', 'is_empresa_propria' => true]);
    Cliente::create(['user_id' => $admin->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Cliente Comum']);
    $propria = pessoaDoLegadoTeste($admin->id, '11222333000181');
    $comum = pessoaDoLegadoTeste($admin->id, '52998224725');
    expect($propria->propria)->toBeTrue();

    $fichas = $this->actingAs($admin)->getJson(route('app.investigacao.estudio.consultas.fichas'))->assertOk()->json('pessoas');
    expect(array_column($fichas, 'documento'))->toContain('52998224725')->not->toContain('11222333000181');

    $alvos = array_column(app(RedeInicioEstudio::class)->ler($admin, null)['alvos'], 'id');
    expect($alvos)->toContain($comum->id)->not->toContain($propria->id);
    Http::assertNothingSent();
});

it('o SQL roda de novo sem erro', function () {
    $u = User::factory()->create();
    $c = Cliente::create(['user_id' => $u->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'COSTA & LIMA', 'is_empresa_propria' => true]);
    $antes = DB::table('pessoas')->where('user_id', $u->id)->get();

    DB::unprepared(File::get(database_path('sql/pessoa_legado.sql')));
    DB::unprepared(File::get(database_path('sql/pessoa_legado.sql')));

    expect(DB::table('pessoas')->where('user_id', $u->id)->get())->toEqual($antes)
        ->and(DB::table('pg_trigger')->whereIn('tgname', ['clientes_pessoa_sync', 'participantes_pessoa_sync'])->count())->toBe(2);
    $c->update(['razao_social' => 'COSTA E LIMA']);
    expect(json_decode(pessoaDoLegadoTeste($u->id, '11222333000181')->cadastro, true)['razao_social'])->toBe('COSTA E LIMA');
});
