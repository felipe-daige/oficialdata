<?php

use App\Models\AccountMember;
use App\Models\Alerta;
use App\Models\ConsultaLote;
use App\Models\Processo;
use App\Models\ProcessoAvisoPreferencia;
use App\Models\ProcessoAvisoRegra;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Estudio\AlertasEstudio;
use App\Services\Monitoramento\ResolverRegraAvisoProcessual;
use App\Support\AccountContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const ESTUDIO_ALERTAS = '/app/investigacao/estudio/alertas';

function alertaDoEstudio(User $dono, string $tipo, array $atributos = []): Alerta
{
    return Alerta::create($atributos + [
        'user_id' => $dono->id,
        'tipo' => $tipo,
        'categoria' => 'monitoramento',
        'severidade' => 'media',
        'titulo' => 'Alerta da carteira',
        'descricao' => 'Detalhes da carteira',
        'status' => 'ativo',
        'hash' => (string) Str::uuid(),
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

it('classifica pelo tipo, exclui fiscais e mantém as contagens da busca ao filtrar uma família', function () {
    $tipos = [
        'processo_movimentado' => 'processos',
        'oab_intimacao' => 'processos',
        'certidao_positiva' => 'certidoes',
        'certidao_renovada' => 'certidoes',
        'certidao_renovacao_futura' => 'certidoes',
        'monitoramento_certidao_vencendo' => 'certidoes',
        'saldo_baixo' => 'conta',
        'franquia_esgotando' => 'conta',
        'cruzamento_cadastro' => 'pessoas',
        'tipo_novo' => 'monitoramento',
    ];
    foreach (array_keys($tipos) as $tipo) {
        alertaDoEstudio($this->admin, $tipo);
    }
    foreach (['notas_duplicadas', 'pis_cofins_incompleto', 'gap_importacao', 'fornecedor_irregular'] as $tipo) {
        alertaDoEstudio($this->admin, $tipo, ['categoria' => 'conta']);
    }
    alertaDoEstudio($this->admin, 'saldo_baixo', ['status' => 'visto']);
    alertaDoEstudio($this->admin, 'saldo_baixo', ['titulo' => 'Outro Item', 'descricao' => 'Outro Assunto']);
    alertaDoEstudio(User::factory()->create(), 'saldo_baixo');

    $lista = $this->getJson(ESTUDIO_ALERTAS.'?q=carteira')->assertOk()->assertJsonPath('total', 10);
    expect($lista->headers->get('Cache-Control'))->toContain('private', 'no-store');
    expect(collect($lista->json('rows'))->pluck('familia', 'tipo')->all())->toEqual($tipos);

    $this->getJson(ESTUDIO_ALERTAS.'?q=CARTEIRA&familia=certidoes')
        ->assertOk()->assertJsonPath('total', 4)->assertJsonCount(4, 'rows')
        ->assertJsonPath('contagens', ['tudo' => 10, 'processos' => 2, 'certidoes' => 4, 'monitoramento' => 1, 'pessoas' => 1, 'conta' => 2]);
    $this->getJson(ESTUDIO_ALERTAS.'?familia=monitoramento')->assertOk()
        ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.tipo', 'tipo_novo');
    $this->getJson(ESTUDIO_ALERTAS.'?q=%25')->assertOk()->assertJsonPath('total', 0);
    $this->blade('<x-estudio.sidebar />')->assertSee('data-alertas="11"', false);
});

it('agrupa pela data de São Paulo e usa 24 horas para a marca de novo', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-29 03:01:00', 'UTC'));
    foreach (['2026-12-29 03:00:00', '2026-12-29 02:59:00', '2026-12-20 12:00:00', '2026-11-20 12:00:00'] as $data) {
        $alerta = alertaDoEstudio($this->admin, 'saldo_baixo');
        $alerta->forceFill(['created_at' => $data])->save();
    }

    $resposta = $this->getJson(ESTUDIO_ALERTAS)->assertOk();
    expect(array_column($resposta->json('rows'), 'grupo'))->toBe(['hoje', 'semana', 'mes', 'antes']);
    expect(array_column($resposta->json('rows'), 'novo'))->toBe([true, true, false, false]);
    $resposta->assertJsonPath('rows.0.quando', '2026-12-29T03:00:00+00:00');
});

it('pagina vinte alertas com ordem estável para datas iguais', function () {
    $this->freezeTime();
    $ids = collect(range(1, 21))->map(fn () => alertaDoEstudio($this->admin, 'saldo_baixo')->id);
    $this->getJson(ESTUDIO_ALERTAS)->assertOk()->assertJsonCount(20, 'rows')
        ->assertJsonPath('rows.0.id', $ids->last())->assertJsonPath('pages', 2)->assertJsonPath('total', 21);
    $this->getJson(ESTUDIO_ALERTAS.'?pagina=2')->assertOk()
        ->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', $ids->first())->assertJsonPath('page', 2);
});

it('marca vistos e desfaz com autoria, sem aceitar alertas fiscais ou de outra conta', function () {
    $proprio = alertaDoEstudio($this->admin, 'saldo_baixo');
    $alheio = alertaDoEstudio(User::factory()->create(), 'saldo_baixo');
    $fiscal = alertaDoEstudio($this->admin, 'notas_duplicadas');
    $this->postJson(ESTUDIO_ALERTAS.'/vistos', ['ids' => [$proprio->id, $alheio->id, $fiscal->id]])
        ->assertOk()->assertJsonPath('ids', [$proprio->id])->assertJsonPath('contagens.tudo', 0);
    $this->postJson(ESTUDIO_ALERTAS.'/vistos', ['ids' => [$proprio->id]])->assertOk()->assertJsonPath('ids', []);
    $this->assertDatabaseHas('alerta_auditorias', ['alerta_id' => $proprio->id, 'user_id' => $this->admin->id, 'para_status' => 'visto']);

    $this->postJson(ESTUDIO_ALERTAS.'/desfazer', ['ids' => [$proprio->id, $alheio->id]])
        ->assertOk()->assertJsonPath('ids', [$proprio->id])->assertJsonPath('contagens.tudo', 1);
    $this->assertDatabaseHas('alerta_auditorias', ['alerta_id' => $proprio->id, 'user_id' => $this->admin->id, 'para_status' => 'ativo']);
    expect($alheio->fresh()->status)->toBe('ativo')->and($fiscal->fresh()->status)->toBe('ativo');
});

it('marca todos somente na família e na busca escolhidas', function () {
    $certidao = alertaDoEstudio($this->admin, 'certidao_vencendo', ['detalhes' => ['razao_social' => 'Empresa Cruzeiro']]);
    $outra = alertaDoEstudio($this->admin, 'certidao_vencendo');
    $saldo = alertaDoEstudio($this->admin, 'saldo_baixo', ['titulo' => 'Cruzeiro']);
    $this->postJson(ESTUDIO_ALERTAS.'/vistos', ['tudo' => true, 'familia' => 'certidoes', 'q' => 'Cruzeiro'])
        ->assertOk()->assertJsonPath('ids', [$certidao->id])->assertJsonPath('contagens.conta', 1);
    expect($outra->fresh()->status)->toBe('ativo')->and($saldo->fresh()->status)->toBe('ativo');
});

it('liga trilha, resultado, ficha e saldo somente a destinos próprios do Estúdio', function () {
    $vizinho = User::factory()->create();
    $processo = Processo::create([
        'user_id' => $this->admin->id, 'numero_cnj' => '12345678920268260001', 'tribunal' => 'TJSP',
        'polos' => ['polo_ativo' => 'Ana Ribeiro', 'polo_passivo' => 'Empresa Aurora'],
    ]);
    $lote = ConsultaLote::create(['user_id' => $this->admin->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['certidao_stj']]);
    $alheio = ConsultaLote::create(['user_id' => $vizinho->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['certidao_stj']]);
    $ficha = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Ana Ribeiro']);
    $trilha = alertaDoEstudio($this->admin, 'oab_intimacao', ['detalhes' => ['processo_id' => $processo->id], 'descricao' => 'OAB 12345/SP']);
    $processoAlheio = Processo::create(['user_id' => $vizinho->id, 'numero_cnj' => '22345678920268260001']);
    $processoExcluido = Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '32345678920268260001', 'excluido_em' => now()]);
    $semProcesso = alertaDoEstudio($this->admin, 'processo_movimentado');
    $foraDaConta = alertaDoEstudio($this->admin, 'processo_movimentado', ['detalhes' => ['processo_id' => $processoAlheio->id]]);
    $excluido = alertaDoEstudio($this->admin, 'processo_movimentado', ['detalhes' => ['processo_id' => $processoExcluido->id]]);
    $resultado = alertaDoEstudio($this->admin, 'certidao_renovada', ['detalhes' => ['consulta_lote_id' => $lote->id]]);
    $invalido = alertaDoEstudio($this->admin, 'certidao_renovada', ['detalhes' => ['consulta_lote_id' => $alheio->id, 'documento' => '52998224725']]);
    $pessoa = alertaDoEstudio($this->admin, 'cruzamento_cadastro', ['detalhes' => ['documento_citado' => '52998224725']]);
    $saldo = alertaDoEstudio($this->admin, 'saldo_baixo');

    $rows = collect($this->getJson(ESTUDIO_ALERTAS)->assertOk()->json('rows'))->keyBy('id');
    expect($rows[$trilha->id]['acao']['href'])->toBe('/app/processos/studio#trilha/'.$processo->id)
        ->and($rows[$trilha->id]['acao']['processo'])->toBe($processo->id)
        ->and($rows[$semProcesso->id]['acao'])->toBeNull()
        ->and($rows[$foraDaConta->id]['acao'])->toBeNull()
        ->and($rows[$excluido->id]['acao'])->toBeNull()
        ->and($rows[$trilha->id]['apoio'])->toContain('Ana Ribeiro', 'Empresa Aurora', 'TJSP', 'OAB 12345/SP')
        ->and($rows[$resultado->id]['acao']['href'])->toBe(AlertasEstudio::BASE.'#resultado/'.$lote->id)
        ->and($rows[$invalido->id]['acao'])->toBeNull()
        ->and($rows[$pessoa->id]['acao']['href'])->toBe(AlertasEstudio::BASE.'#perfil/'.$ficha)
        ->and($rows[$saldo->id]['acao']['href'])->toBe(AlertasEstudio::BASE.'#conta/saldo');
    $this->getJson(ESTUDIO_ALERTAS.'?q=Empresa%20Aurora')->assertOk()->assertJsonPath('rows.0.id', $trilha->id);
    expect($trilha->fresh()->status)->toBe('ativo');
});

it('leva a renovação da certidão para a gaveta de consulta com a fonte e a pessoa', function () {
    $ficha = DB::table('pessoas')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Ana Ribeiro']);
    $alerta = fn (string $documento, ?string $fonte) => alertaDoEstudio($this->admin, 'certidao_renovacao_pausada', [
        'detalhes' => ['documento' => $documento, 'certidao_tipo' => $fonte], 'cliente_id' => null])->id;
    $comFonte = $alerta('529.982.247-25', 'cnd_federal');
    $semFonte = $alerta('52998224725', null);
    $cartorio = $alerta('52998224725', 'registradores_certidao');

    $rows = collect($this->getJson(ESTUDIO_ALERTAS)->assertOk()->json('rows'))->keyBy('id');
    expect($rows[$comFonte]['acao'])->toMatchArray(['rotulo' => 'Renovar', 'href' => AlertasEstudio::BASE.'#perfil/'.$ficha])
        ->and($rows[$comFonte]['acao']['consulta'])->toMatchArray(['pessoaId' => $ficha, 'documento' => '52998224725', 'fonte' => 'cnd_federal'])
        ->and($rows[$semFonte]['acao']['consulta'])->toMatchArray(['pessoaId' => $ficha, 'familia' => 'certidoes'])->not->toHaveKey('fonte')
        ->and($rows[$cartorio]['acao'])->not->toHaveKey('consulta');
    expect(ConsultaLote::count())->toBe(0);
});

it('reaproveita preferências, calcula automático e preserva regras personalizadas e específicas', function () {
    config(['services.evolution.avisos_ativo' => true]);
    $this->admin->forceFill(['telefone' => '11987654321', 'telefone_verificado_em' => now()->subDay(), 'alertas_monitoramento' => true])->save();
    $categoria = ResolverRegraAvisoProcessual::CATEGORIAS_URGENTES[0];
    $chave = ['user_id' => $this->admin->id, 'categoria' => $categoria, 'canal' => 'email'];
    $padrao = ProcessoAvisoRegra::create($chave + ['escopo' => 'padrao', 'escopo_id' => 0, 'frequencia' => 'diario']);
    $especifica = ProcessoAvisoRegra::create($chave + ['escopo' => 'pasta', 'escopo_id' => 1, 'frequencia' => 'semanal']);
    DB::table('oabs_monitoradas')->insert(['user_id' => $this->admin->id, 'numero' => '12345', 'uf' => 'SP']);
    $cliente = DB::table('clientes')->insertGetId(['user_id' => $this->admin->id, 'documento' => '52998224725', 'nome' => 'Ana']);
    foreach (['TJSP', 'TJMS'] as $tribunal) {
        DB::table('vigilancias_parte')->insert(['user_id' => $this->admin->id, 'cliente_id' => $cliente, 'tribunal' => $tribunal]);
    }

    $this->getJson(ESTUDIO_ALERTAS.'/avisos')->assertOk()->assertJsonPath('processos.urgentes', 'personalizado')
        ->assertJsonPath('processos.hora', '18:00')->assertJsonPath('processos.silencio', null)
        ->assertJsonPath('oabs', ['SP 12345'])->assertJsonPath('partes.pessoas', 1)->assertJsonPath('partes.tribunais', 2);
    $this->putJson(ESTUDIO_ALERTAS.'/avisos', [
        'email_ligado' => true, 'whatsapp_ligado' => true, 'urgentes' => 'personalizado', 'outras' => 'semanal',
        'hora' => '17:30', 'silencio' => ['inicio' => '21:00', 'fim' => '07:00'], 'frequencia_monitoramento' => 'diario',
    ])->assertOk()->assertJsonPath('email.ligado', true)->assertJsonPath('whatsapp.ligado', true)
        ->assertJsonPath('whatsapp.disponivel', true)->assertJsonPath('processos.outras', 'semanal')
        ->assertJsonPath('processos.hora', '17:30')->assertJsonPath('processos.silencio.inicio', '21:00')
        ->assertJsonPath('monitoramento.frequencia', 'diario');
    $this->assertDatabaseHas('processo_aviso_preferencias', ['user_id' => $this->admin->id, 'ativo' => true, 'whatsapp_optin' => true]);
    $this->putJson(ESTUDIO_ALERTAS.'/avisos', ['email_ligado' => false, 'whatsapp_ligado' => false, 'silencio' => null])
        ->assertOk()->assertJsonPath('whatsapp.ligado', false)->assertJsonPath('processos.silencio', null);
    expect($padrao->fresh()->frequencia)->toBe('diario')->and($especifica->fresh()->frequencia)->toBe('semanal');
    $this->assertDatabaseMissing('processo_aviso_regras', [
        'user_id' => $this->admin->id, 'escopo' => 'padrao', 'categoria' => $categoria, 'canal' => 'whatsapp',
    ]);
    expect($this->admin->fresh()->whatsapp_avisos)->toBeFalse();
});

it('recusa WhatsApp sem celular confirmado sem salvar as outras preferências', function () {
    $this->admin->forceFill(['telefone' => '11987654321', 'telefone_verificado_em' => null])->save();
    $this->putJson(ESTUDIO_ALERTAS.'/avisos', ['whatsapp_ligado' => true, 'hora' => '12:00'])
        ->assertUnprocessable()->assertJsonValidationErrors('whatsapp_ligado');
    expect(ProcessoAvisoPreferencia::find($this->admin->id))->toBeNull();
});

it('omite processos do escopo sem permissão e bloqueia escritas de leitura e acesso de não admin', function () {
    $processo = alertaDoEstudio($this->admin, 'processo_movimentado');
    $saldo = alertaDoEstudio($this->admin, 'saldo_baixo');
    $membro = User::factory()->create(['is_admin' => true]);
    $titular = app(AccountService::class)->ensureForOwner($this->admin);
    $vinculo = AccountMember::create([
        'user_id' => $membro->id, 'account_id' => $titular->account_id, 'papel' => AccountMember::PAPEL_LEITURA,
        'permissoes' => ['consultas' => true, 'processos' => false],
    ]);
    $contexto = new AccountContext($membro, $this->admin, $titular->account, $vinculo);
    $lista = app(AlertasEstudio::class)->listar($this->admin->id, $contexto, []);
    expect(array_column($lista['rows'], 'id'))->toBe([$saldo->id])->and($lista['contagens']['processos'])->toBe(0);
    $this->actingAs($membro)->postJson(ESTUDIO_ALERTAS.'/vistos', ['ids' => [$processo->id, $saldo->id]])->assertForbidden();
    $this->actingAs($membro)->putJson(ESTUDIO_ALERTAS.'/avisos', ['email_ligado' => false])->assertForbidden();
    $this->actingAs(User::factory()->create(['is_admin' => false]))->getJson(ESTUDIO_ALERTAS)->assertForbidden();
    expect($saldo->fresh()->status)->toBe('ativo');
});

it('atribui a alteração do status ao ator do contexto da conta', function () {
    $alerta = alertaDoEstudio($this->admin, 'saldo_baixo');
    $operador = User::factory()->create();
    $titular = app(AccountService::class)->ensureForOwner($this->admin);
    $vinculo = AccountMember::create([
        'user_id' => $operador->id, 'account_id' => $titular->account_id, 'papel' => AccountMember::PAPEL_OPERADOR,
    ]);
    $contexto = new AccountContext($operador, $this->admin, $titular->account, $vinculo);

    app(AlertasEstudio::class)->alterar($this->admin->id, $contexto, ['ids' => [$alerta->id]]);

    $this->assertDatabaseHas('alerta_auditorias', [
        'alerta_id' => $alerta->id, 'user_id' => $operador->id, 'de_status' => 'ativo', 'para_status' => 'visto',
    ]);
});
