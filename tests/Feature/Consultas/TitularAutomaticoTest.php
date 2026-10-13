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
        // Formato REAL do job: `normalizar()` devolve [chave => bloco, consultas_realizadas => …]
        // (FonteSkynetBase::bloco). Passar o bloco aberto escondeu que o automático nunca criava nada.
        new ResultadoFonte($fonte, [$fonte => (array) ($r->resultado_dados[$fonte] ?? []), 'consultas_realizadas' => [$fonte]], 'sucesso'),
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
        new ResultadoFonte('titular_telefone', ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'X']], 'sucesso'));

    expect(Participante::count())->toBe(0);
});

it('desfazer apaga so o automatico deste resultado ainda nao usado', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular']]);
    rodarAutomatico($r, 'titular_telefone');
    $p = Participante::where('documento', '52998224725')->firstOrFail();
    $manual = Participante::forceCreate(['user_id' => $user->id, 'cliente_id' => $propria->id, 'documento' => '11144477735',
        'tipo_documento' => 'PF', 'razao_social' => 'Manual', 'origem_tipo' => 'MANUAL', 'papel' => 'investigado']);
    $outro = User::factory()->create();

    $url = "/app/consulta/resultado/{$r->id}/desfazer-titular";
    $this->actingAs($outro)->postJson($url, ['participante_id' => $p->id])->assertNotFound();
    $this->actingAs($user)->postJson($url, ['participante_id' => $manual->id])->assertStatus(422);
    $this->actingAs($user)->postJson($url, ['participante_id' => $p->id])->assertOk()->assertJsonPath('removido', true);
    $this->actingAs($user)->postJson($url, ['participante_id' => $p->id])->assertNotFound();

    expect(Participante::whereKey($p->id)->exists())->toBeFalse()
        ->and(Participante::whereKey($manual->id)->exists())->toBeTrue();
});

it('desfazer recusa participante que ja tem consulta propria', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular']]);
    rodarAutomatico($r, 'titular_telefone');
    $p = Participante::where('documento', '52998224725')->firstOrFail();
    resultadoTitular($user, ['participante_id' => $p->id], ['cadastro_pf' => ['ok' => true]]);

    $this->actingAs($user)->postJson("/app/consulta/resultado/{$r->id}/desfazer-titular", ['participante_id' => $p->id])
        ->assertStatus(422)->assertJsonPath('error', 'Não dá para desfazer: esta pessoa já tem consultas, notas ou monitoramento. Você pode editar a ficha.');
});

it('a tela mostra guardada como com desfazer e o email sem seletor', function () {
    $blade = file_get_contents(resource_path('views/autenticado/consulta/partials/detalhe-blocos.blade.php'));
    $presenter = file_get_contents(app_path('Services/Consultas/ResultadoDetalhePresenter.php'));

    expect($presenter)->toContain('\'guardados\' => $guardados')->toContain('\'um_clique\' => $umClique')
        ->and(substr_count($presenter, 'umClique: true'))->toBe(3); // telefone, e-mail e placa
    expect($blade)->toContain('Guardamos <span class="font-semibold text-gray-800">{{ $g[\'nome\'] }}</span> ({{ $g[\'documento_rotulo\'] }}) como parte relacionada a')->not->toContain('guardada como')
        ->toContain('data-desfazer-url=')
        ->toContain("@if(empty(\$acoesCad['um_clique']))");
});

// Revisão final: o delete cascateia vigilância, grupo e fila do lote, e solta processo, certidão,
// bem e alerta (SET NULL). Pessoa já usada em QUALQUER desses não se desfaz — perda silenciosa.
it('desfazer recusa participante que ja esta num lote em fila', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular']]);
    rodarAutomatico($r, 'titular_telefone');
    $p = Participante::where('documento', '52998224725')->firstOrFail();
    Illuminate\Support\Facades\DB::table('consulta_lote_participantes')->insert([
        'consulta_lote_id' => $r->consulta_lote_id, 'participante_id' => $p->id, 'created_at' => now(),
    ]);

    $this->actingAs($user)->postJson("/app/consulta/resultado/{$r->id}/desfazer-titular", ['participante_id' => $p->id])
        ->assertStatus(422);
    expect(Participante::whereKey($p->id)->exists())->toBeTrue();
});

// Pendência menor (2026-10-08): no Guardar de um clique com o alvo = empresa própria, o texto dizia
// "Parte relacionada a <nome da pessoa>". O vínculo é a empresa própria — e é assim que se diz.
it('um clique com alvo empresa propria diz sua empresa e manda associacao propria', function () {
    $blade = file_get_contents(resource_path('views/autenticado/consulta/partials/detalhe-blocos.blade.php'));
    $presenter = file_get_contents(app_path('Services/Consultas/ResultadoDetalhePresenter.php'));

    expect($presenter)->toContain("'cliente_propria' => (bool) (\$this->arquivoDoAlvo['propria'] ?? false)")
        ->toContain("'propria' => \$alvo instanceof Cliente ? (bool) \$alvo->is_empresa_propria : (bool) (\$alvo->cliente?->is_empresa_propria ?? false)");
    expect($blade)->toContain("\$umCliqueAssoc = !empty(\$acoesCad['cliente_propria']) || empty(\$acoesCad['cliente_id']) ? 'propria' : 'cliente';");
});

// Pendência menor (2026-10-08): as buscas de telefone feitas antes do automático. O comando roda a
// MESMA regra do job; sem --aplicar é ensaio (transação desfeita), só lista o que criaria.
it('o comando retroativo lista no ensaio e so grava com aplicar', function () {
    [$user, $propria] = contaComPropria();
    resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_telefone' => ['titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular']]);
    resultadoTitular($user, ['cliente_id' => $propria->id],
        ['titular_email' => ['candidatos' => [['documento' => '11144477735', 'nome' => 'Cand']]]]);

    $this->artisan('titular:retroativo')->expectsOutputToContain('52998224725')->assertSuccessful();
    expect(Participante::count())->toBe(0);

    $this->artisan('titular:retroativo', ['--aplicar' => true])->assertSuccessful();
    expect(Participante::pluck('documento')->all())->toBe(['52998224725']);
});

// Achado na aplicação retroativa (2026-10-08, resultado 1372): a mesma pessoa nomeada também pela
// busca de CPF por nome fazia o "Guardamos…" aparecer em DOIS blocos. Só o bloco da fonte que
// guardou (telefone/placa) mostra a linha.
it('a linha guardamos aparece so no bloco da fonte que guardou', function () {
    [$user, $propria] = contaComPropria();
    $r = resultadoTitular($user, ['cliente_id' => $propria->id], [
        'titular_telefone' => ['status' => 'OK', 'telefone' => '67999710175', 'titular_documento' => '52998224725', 'titular_nome' => 'Joao Titular'],
        'busca_cpf_por_nome' => ['status' => 'OK', 'candidatos' => [['cpf' => '52998224725', 'nome' => 'Joao Titular']]],
    ]);
    rodarAutomatico($r, 'titular_telefone');

    $blocos = app(App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos($r->fresh());
    $comGuardado = collect($blocos)->filter(fn ($b) => ! empty($b['acoes_cadastro']['guardados']))->pluck('chave')->values()->all();

    expect($comGuardado)->toBe(['titular_telefone']);
});
