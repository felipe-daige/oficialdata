<?php

use App\Models\Alerta;
use App\Models\BemEncontrado;
use App\Models\CertidaoPedido;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Investigacao\NovidadesDosCasos;
use App\Support\Bem;
use Illuminate\Support\Carbon;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Faixa "Novidades nos seus casos" de `/app/investigacao` (2026-10-25).
 *
 * Quatro sinais lidos do banco — cruzamento, documento entregue, pedido na origem e achado que
 * chegou depois da última alteração do quadro. Nada é consultado nem cobrado.
 */
function novidadesUsuario(): User
{
    return User::factory()->create(['is_admin' => true]);
}

function novidadesCaso(User $user, string $documento, string $nome, ?Carbon $mexidoEm = null): Investigacao
{
    $mexidoEm ??= Carbon::now()->subDays(3);

    return Investigacao::forceCreate([
        'user_id' => $user->id,
        'nome' => $nome,
        'alvo_documento' => $documento,
        'alvo_tipo' => 'documento',
        'grafo' => ['nos' => []],
        'created_at' => $mexidoEm,
        'updated_at' => $mexidoEm,
    ]);
}

function novidadesBem(User $user, string $documento, string $tipo, Carbon $criadoEm, string $identificador): BemEncontrado
{
    return BemEncontrado::forceCreate([
        'user_id' => $user->id,
        'alvo_tipo' => strlen($documento) === 11 ? 'participante' : 'cliente',
        'alvo_documento' => $documento,
        'tipo' => $tipo,
        'identificador' => $identificador,
        'vinculo' => 'INDETERMINADO',
        'confianca' => 'REGISTRO_OFICIAL',
        'fonte' => 'teste',
        'created_at' => $criadoEm,
        'updated_at' => $criadoEm,
    ]);
}

function novidadesDe(User $user): array
{
    return app(NovidadesDosCasos::class)->para(
        $user->id,
        Investigacao::doUsuario($user->id)->orderByDesc('updated_at')->get(),
    );
}

it('mostra o pedido que ainda está na origem e a certidão entregue nesta semana', function () {
    $user = novidadesUsuario();
    $caso = novidadesCaso($user, '11222333000181', 'TRANSPORTES PANTANAL');

    CertidaoPedido::forceCreate([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
        'tipo' => 'registradores_certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'solicitado_em' => Carbon::now()->subDay(),
    ]);
    CertidaoPedido::forceCreate([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
        'tipo' => 'registradores_matricula', 'estado' => CertidaoPedido::BAIXADA,
        'concluido_em' => Carbon::now()->subDays(2),
    ]);
    // Entregue há dez dias já não é novidade.
    CertidaoPedido::forceCreate([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
        'tipo' => 'certidao_trf', 'estado' => CertidaoPedido::BAIXADA,
        'concluido_em' => Carbon::now()->subDays(10),
    ]);

    $novidades = novidadesDe($user);
    $porTipo = collect($novidades['itens'])->keyBy('tipo');

    expect($novidades['total'])->toBe(2)
        ->and($porTipo['origem']['titulo'])->toBe('1 pedido ainda na origem')
        ->and($porTipo['origem']['investigacao_id'])->toBe($caso->id)
        ->and($porTipo['entregue']['titulo'])->toBe('Visualização da matrícula entregue')
        ->and($porTipo['entregue']['quando_rotulo'])->toBe('há 2 dias')
        ->and($novidades['por_caso'][$caso->id])->toBe(2);
});

it('conta como novo só o achado gravado depois da última alteração do quadro', function () {
    $user = novidadesUsuario();
    $mexido = Carbon::now()->subDays(2);
    novidadesCaso($user, '52998224725', 'MARIA SOUZA LIMA', $mexido);

    // Gravado 5 min depois do salvamento: foi visto com o quadro aberto.
    novidadesBem($user, '52998224725', Bem::TIPO_IMOVEL_MATRICULADO, $mexido->copy()->addMinutes(5), 'M-1');
    // Gravados um dia depois: novidade de verdade.
    novidadesBem($user, '52998224725', Bem::TIPO_IMOVEL_MATRICULADO, $mexido->copy()->addDay(), 'M-2');
    novidadesBem($user, '52998224725', Bem::TIPO_EMPRESA, $mexido->copy()->addDay(), '11222333000181');

    $itens = novidadesDe($user)['itens'];

    expect($itens)->toHaveCount(1)
        ->and($itens[0]['tipo'])->toBe('achados')
        ->and($itens[0]['titulo'])->toBe('1 bem e 1 empresa novos');
});

it('põe o cruzamento que liga dois casos à frente das outras novidades', function () {
    $user = novidadesUsuario();
    $pessoa = novidadesCaso($user, '52998224725', 'MARIA SOUZA LIMA', Carbon::now()->subDay());
    novidadesCaso($user, '11222333000181', 'AGROPECUARIA SERRA AZUL', Carbon::now()->subDays(4));

    CertidaoPedido::forceCreate([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
        'tipo' => 'registradores_certidao', 'estado' => CertidaoPedido::PROCESSANDO,
    ]);
    Alerta::forceCreate([
        'user_id' => $user->id, 'tipo' => 'cruzamento_cadastro', 'categoria' => 'rede', 'severidade' => 'media',
        'titulo' => 'MARIA SOUZA LIMA (seu cliente) aparece como titular do telefone',
        'descricao' => 'x', 'hash' => str_repeat('a', 64), 'status' => 'ativo',
        'detalhes' => ['fonte' => 'titular_telefone', 'documento_citado' => '52998224725', 'documento_alvo' => '11222333000181'],
    ]);
    // Alerta dispensado não volta como novidade.
    Alerta::forceCreate([
        'user_id' => $user->id, 'tipo' => 'cruzamento_cadastro', 'categoria' => 'rede', 'severidade' => 'media',
        'titulo' => 'ignorado', 'descricao' => 'x', 'hash' => str_repeat('b', 64), 'status' => 'ignorado',
        'detalhes' => ['documento_citado' => '52998224725', 'documento_alvo' => '11222333000181'],
    ]);

    $itens = novidadesDe($user)['itens'];

    expect($itens)->toHaveCount(2)
        ->and($itens[0]['tipo'])->toBe('cruzamento')
        ->and($itens[0]['detalhe'])->toBe('Liga este caso a MARIA SOUZA LIMA.')
        ->and($itens[1]['tipo'])->toBe('origem')
        ->and($pessoa->id)->not->toBe($itens[0]['investigacao_id']);
});

it('não mostra novidade de outra conta', function () {
    $user = novidadesUsuario();
    $outro = novidadesUsuario();
    novidadesCaso($user, '11222333000181', 'EMPRESA');

    CertidaoPedido::forceCreate([
        'user_id' => $outro->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
        'tipo' => 'registradores_certidao', 'estado' => CertidaoPedido::SOLICITADA,
    ]);

    expect(novidadesDe($user))->toBe(['itens' => [], 'total' => 0, 'por_caso' => []]);
});

it('a entrada desenha a faixa de novidades e o continue de onde parou', function () {
    $user = novidadesUsuario();
    novidadesCaso($user, '11222333000181', 'TRANSPORTES PANTANAL', Carbon::now()->subDay());
    novidadesCaso($user, '52998224725', 'MARIA SOUZA LIMA', Carbon::now()->subDays(2));

    CertidaoPedido::forceCreate([
        'user_id' => $user->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => '11222333000181',
        'tipo' => 'registradores_certidao', 'estado' => CertidaoPedido::SOLICITADA,
        'solicitado_em' => Carbon::now()->subDay(),
    ]);

    $this->actingAs($user)->get('/app/investigacao')
        ->assertOk()
        // Pelos ids: o título também aparece num comentário do CSS da página.
        ->assertSee('id="inv-novidades-titulo"', false)
        ->assertSee('1 pedido ainda na origem')
        ->assertSee('id="inv-continuar-titulo"', false)
        ->assertSee('Todas as investigações')
        ->assertSee('1 novidade');
});

it('sem novidade, a faixa não aparece', function () {
    $user = novidadesUsuario();
    novidadesCaso($user, '11222333000181', 'TRANSPORTES PANTANAL');

    $this->actingAs($user)->get('/app/investigacao')
        ->assertOk()
        ->assertDontSee('id="inv-novidades-titulo"', false)
        // Um caso só: o cartão repetiria a única linha da tabela.
        ->assertDontSee('id="inv-continuar-titulo"', false);
});
