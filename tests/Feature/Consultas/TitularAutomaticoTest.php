<?php

use App\Actions\Consultas\GuardarDocumentoDescoberto;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\TitularAutomatico;
use App\Support\PapelParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function contaComPropria(): array
{
    $user = User::factory()->create(['name' => 'Ana', 'sobrenome' => 'Dona', 'cpf' => '39053344705']);
    $propria = Cliente::forceCreate([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '39053344705',
        'nome' => 'Ana Dona', 'is_empresa_propria' => true,
    ]);

    return [$user, $propria];
}

function resultadoTitular(User $user, array $alvo, array $blocos, array $lote = []): ConsultaResultado
{
    $l = ConsultaLote::forceCreate(array_merge([
        'user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => array_keys($blocos),
        'sensivel_finalidade' => 'Localizar a parte contrária no processo 123',
    ], $lote));

    return ConsultaResultado::forceCreate(array_merge([
        'consulta_lote_id' => $l->id, 'status' => 'sucesso',
        'resultado_dados' => $blocos + ['_alvo_contexto' => ['telefone' => '67999710175']],
    ], $alvo));
}

it('a action cria participante investigado ligado ao cliente e marca automatico', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id, 'alvo_tipo' => 'cliente', 'alvo_documento' => $propria->documento],
        ['titular_telefone' => ['status' => 'Positiva', 'titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular', 'telefone' => '67999710175']]);

    $saida = app(GuardarDocumentoDescoberto::class)->execute($r, '52998224725', 'Joao Titular', $propria->id, automatico: true);

    $p = Participante::where('user_id', $user->id)->where('documento', '52998224725')->firstOrFail();
    expect($saida)->toMatchArray(['status' => 'criado', 'tipo' => 'participante', 'id' => $p->id])
        ->and($p->cliente_id)->toBe($propria->id)
        ->and($p->papel)->toBe(PapelParticipante::INVESTIGADO)
        ->and($p->origem_ref['automatico'])->toBeTrue()
        ->and($p->origem_ref['resultado_id'])->toBe($r->id)
        ->and($p->origem_ref['lgpd']['finalidade'])->toBe('Localizar a parte contrária no processo 123');
});

it('a action nao duplica documento que ja e da conta', function () {
    [$user, $propria] = contaComPropria();
    $ja = Cliente::forceCreate(['user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '52998224725', 'nome' => 'Joao']);
    $r = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular']]);

    $saida = app(GuardarDocumentoDescoberto::class)->execute($r, '52998224725', 'Joao Titular', $propria->id, automatico: true);

    expect($saida)->toMatchArray(['status' => 'existente', 'tipo' => 'cliente', 'id' => $ja->id])
        ->and(Participante::where('documento', '52998224725')->exists())->toBeFalse();
});

it('a action pula PF sem finalidade e documento que a consulta nao devolveu', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao']], ['sensivel_finalidade' => null]);

    expect(app(GuardarDocumentoDescoberto::class)->execute($r, '52998224725', 'Joao', $propria->id)['status'])->toBe('pulado')
        ->and(app(GuardarDocumentoDescoberto::class)->execute($r, '11144477735', 'Outro', $propria->id)['status'])->toBe('pulado')
        ->and(Participante::count())->toBe(0);
});

function rodarAutomatico(ConsultaResultado $r, string $fonte): void
{
    app(TitularAutomatico::class)->aposResultado(
        (int) $r->consulta_lote_id,
        $r->participante_id ? 'participante' : 'cliente',
        (int) ($r->participante_id ?: $r->cliente_id),
        new ResultadoFonte($fonte, (array) ($r->resultado_dados[$fonte] ?? []), 'sucesso'),
    );
}

it('titular do telefone vira participante da empresa propria quando o alvo e ela', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '529.982.247-25', 'titular_nome' => 'Joao Titular']]);

    rodarAutomatico($r, 'titular_telefone');
    rodarAutomatico($r, 'titular_telefone'); // retry do job

    expect(Participante::where('documento', '52998224725')->count())->toBe(1)
        ->and(Participante::where('documento', '52998224725')->value('cliente_id'))->toBe($propria->id);
});

it('alvo participante liga o titular ao cliente do participante', function () {
    [$user, $propria] = contaComPropria();
    $cli = Cliente::forceCreate(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'nome' => 'Horizonte']);
    $par = Participante::forceCreate(['user_id' => $user->id, 'cliente_id' => $cli->id, 'documento' => '11144477735',
        'tipo_documento' => 'PF', 'razao_social' => 'Alvo', 'origem_tipo' => 'MANUAL', 'papel' => 'investigado']);
    $r = resultadoTitular($user, ['participante_id' => $par->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular']]);

    rodarAutomatico($r, 'titular_telefone');

    expect(Participante::where('documento', '52998224725')->value('cliente_id'))->toBe($cli->id);
});

it('placa salva proprietario e possuidor e ignora o proprio alvo', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id], ['confirmacao_veicular' => [
        'placa' => 'RWD8J94',
        'proprietario_documento' => '39053344705', 'proprietario_nome' => 'Ana Dona', // o próprio alvo
        'possuidor_documento' => '52998224725', 'possuidor_nome' => 'Joao Possuidor',
    ]]);

    rodarAutomatico($r, 'confirmacao_veicular');

    expect(Participante::pluck('documento')->all())->toBe(['52998224725']);
});

it('lote da API e email nao salvam sozinhos, e erro nao derruba', function () {
    [$user, $propria] = contaComPropria();
    $api = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao']], ['origem' => ConsultaLote::ORIGEM_API]);
    $email = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_email' => ['candidatos' => [['documento' => '11144477735', 'nome' => 'Cand']]]]);

    rodarAutomatico($api, 'titular_telefone');
    rodarAutomatico($email, 'titular_email');
    app(TitularAutomatico::class)->aposResultado(999999, 'cliente', 999999,
        new ResultadoFonte('titular_telefone', ['titular_documento' => '52998224725', 'titular_nome' => 'X'], 'sucesso'));

    expect(Participante::count())->toBe(0);
});
