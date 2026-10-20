<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Dashboard\PainelAdvogadoService;
use App\Services\Monitoramento\AgendaPrazos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Excluir processo do acervo pelo próprio usuário (2026-10-20).
 *
 * Por baixo é a MESMA dormência da exclusão do cadastro (`arquivado_em`): a linha do tempo paga
 * fica. O que muda é `excluido_em`, que impede a busca passiva (documento, OAB, vigilância) de
 * devolver ao acervo o processo que o usuário tirou de lá. Só o ato explícito pelo número traz
 * de volta.
 *
 * Spec: docs/produtos/monitoramento-processos/exclusao-do-cadastro.md
 */
beforeEach(function () {
    $this->user = User::factory()->create();
});

function processoExcluivel(int $userId, string $numero, array $extra = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.05',
        'classe' => 'Procedimento Comum',
    ], $extra));
}

it('exclui varios processos do acervo sem apagar a linha do tempo', function () {
    $a = processoExcluivel($this->user->id, '00112610720248050001');
    $b = processoExcluivel($this->user->id, '00112610720248050002', [
        'monitorado' => true,
        'proxima_varredura_em' => now()->addDay(),
    ]);
    $fica = processoExcluivel($this->user->id, '00112610720248050003');
    ProcessoMovimentacao::create([
        'processo_id' => $a->id,
        'data' => now()->subDays(3)->toDateString(),
        'texto' => 'Juntada de petição',
        'hash' => ProcessoMovimentacao::hashDe('2026-10-01', 'juntada'.$a->id),
    ]);

    $this->actingAs($this->user)
        ->postJson('/app/processos/excluir', ['ids' => [$a->id, $b->id]])
        ->assertOk()
        ->assertJson(['ok' => true, 'excluidos' => 2]);

    expect(Processo::find($a->id))->toBeNull()
        ->and(Processo::find($b->id))->toBeNull()
        ->and(Processo::find($fica->id))->not->toBeNull();

    $dormente = Processo::comArquivados()->find($b->id);
    expect($dormente->arquivado_em)->not->toBeNull()
        ->and($dormente->excluido_em)->not->toBeNull()
        ->and($dormente->monitorado)->toBeFalse()
        ->and($dormente->proxima_varredura_em)->toBeNull();

    expect(ProcessoMovimentacao::where('processo_id', $a->id)->count())->toBe(1);
});

it('nao exclui processo de outra conta', function () {
    $outro = User::factory()->create();
    $alheio = processoExcluivel($outro->id, '00112610720248050001');

    $this->actingAs($this->user)
        ->postJson('/app/processos/excluir', ['ids' => [$alheio->id]])
        ->assertNotFound();

    expect(Processo::find($alheio->id))->not->toBeNull();
});

it('busca passiva nao devolve ao acervo o processo excluido pelo usuario', function () {
    Bus::fake();
    $numero = '00112610720248050001';
    $processo = processoExcluivel($this->user->id, $numero);

    $this->actingAs($this->user)->postJson('/app/processos/excluir', ['ids' => [$processo->id]])->assertOk();

    // A mesma busca por documento que o achou da primeira vez.
    app(PersistenciaProcessos::class)->gravar(new TjbaProjudiPrimeiroGrauFonte, ['data' => [['processos' => [[
        'processo' => '0011261-07.2024.8.05.0001', 'grau' => 1, 'sistema_origem' => 'projudi',
        'leitura_rasa' => false, 'ultimas_movimentacoes' => [],
    ]]]]], $this->user->id);

    expect(Processo::find($processo->id))->toBeNull()
        ->and(Processo::comArquivados()->where('numero_cnj', $numero)->count())->toBe(1);
});

it('processo arquivado pela exclusao do cadastro continua voltando pela busca', function () {
    Bus::fake();
    $processo = processoExcluivel($this->user->id, '00112610720248050001');
    $processo->arquivar();

    app(PersistenciaProcessos::class)->gravar(new TjbaProjudiPrimeiroGrauFonte, ['data' => [['processos' => [[
        'processo' => '0011261-07.2024.8.05.0001', 'grau' => 1, 'sistema_origem' => 'projudi',
        'leitura_rasa' => false, 'ultimas_movimentacoes' => [],
    ]]]]], $this->user->id);

    expect(Processo::find($processo->id))->not->toBeNull();
});

it('prazo de processo excluido sai da agenda e do painel', function () {
    $processo = processoExcluivel($this->user->id, '00112610720248050001');
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => now()->subDay()->toDateString(),
        'texto' => 'Certidão de Publicação Expedida',
        'hash' => ProcessoMovimentacao::hashDe('2026-10-19', 'prazo'.$processo->id),
        'tier' => ProcessoMovimentacao::TIER_CRITICO,
        'rotulo' => 'certidao de publicacao expedida',
        'prazo_inicio_em' => now()->addDays(5)->toDateString(),
        'detectada_em' => now(),
    ]);
    expect(app(AgendaPrazos::class)->montar($this->user->id))->toHaveCount(1)
        ->and(app(PainelAdvogadoService::class)->montar($this->user->id, $this->user)['movimentacoes'])->toHaveCount(1);

    $this->actingAs($this->user)->postJson('/app/processos/excluir', ['ids' => [$processo->id]])->assertOk();

    expect(app(AgendaPrazos::class)->montar($this->user->id))->toHaveCount(0)
        ->and(app(PainelAdvogadoService::class)->montar($this->user->id, $this->user)['movimentacoes'])->toBe([]);
});

it('acervo por cliente nao conta processo excluido', function () {
    // O agrupamento agrega pela query base (sem hidratar modelo), e o scope de arquivado tem de
    // valer ali também: o grupo contava "5 processos" de um cliente cujos 5 tinham sido excluídos.
    $todosFora = App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '63112970000107', 'razao_social' => 'Empresa Própria', 'ativo' => true,
    ]);
    $parcial = App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '02558157000162', 'razao_social' => 'Acme Comércio', 'ativo' => true,
    ]);
    $saiInteiro = processoExcluivel($this->user->id, '00112610720248050001', ['cliente_id' => $todosFora->id]);
    processoExcluivel($this->user->id, '00112610720248050002', ['cliente_id' => $parcial->id, 'monitorado' => true]);
    processoExcluivel($this->user->id, '00112610720248050003', ['cliente_id' => $parcial->id, 'monitorado' => true]);
    $saiUm = processoExcluivel($this->user->id, '00112610720248050004', ['cliente_id' => $parcial->id]);

    $this->actingAs($this->user)->postJson('/app/processos/excluir', ['ids' => [$saiInteiro->id, $saiUm->id]])->assertOk();

    $carteira = app(App\Services\Monitoramento\AcervoAgrupado::class)
        ->paginar(Processo::query()->where('user_id', $this->user->id), $this->user->id);
    $grupos = collect($carteira['grupos'])->keyBy('chave');

    expect($carteira['total'])->toBe(1)
        ->and($grupos->keys()->all())->toBe(["cliente:{$parcial->id}"])
        ->and($grupos["cliente:{$parcial->id}"]['total'])->toBe(2)
        ->and($grupos["cliente:{$parcial->id}"]['monitorados'])->toBe(2);
});

it('monitorar pelo numero traz de volta o processo excluido', function () {
    gratuitoPorVerificacao();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_primeiro_grau', 'tjsp_segundo_grau']);
    Bus::fake([App\Jobs\VarrerProcessosJob::class]);
    donoTeste($this->user->id);
    app(App\Services\SaldoService::class)->add($this->user, 100, 'manual_add');

    $processo = processoExcluivel($this->user->id, '00419136220068260224', ['tribunal' => '8.26']);
    $this->actingAs($this->user)->postJson('/app/processos/excluir', ['ids' => [$processo->id]])->assertOk();

    // Digitar o número é o ato explícito: a pessoa quer ESTE processo de volta.
    $this->actingAs($this->user)
        ->postJson('/app/processos/monitorar', ['numero' => '0041913-62.2006.8.26.0224'])
        ->assertOk();

    $vivo = Processo::find($processo->id);
    expect($vivo)->not->toBeNull()
        ->and($vivo->excluido_em)->toBeNull();
});

it('ficha e acervo oferecem a exclusao com o modal de confirmacao', function () {
    donoTeste($this->user->id);
    $processo = processoExcluivel($this->user->id, '00112610720248050001');

    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertSee('data-excluir-processo="'.$processo->id.'"', false)
        ->assertSee('id="modal-excluir-processos"', false);

    $this->actingAs($this->user)->get('/app/processos/acervo')
        ->assertOk()
        ->assertSee('id="barra-lote-excluir"', false)
        ->assertSee('id="modal-excluir-processos"', false);
});

it('ficha de processo ja excluido nao oferece excluir de novo', function () {
    $processo = processoExcluivel($this->user->id, '00112610720248050001');
    $this->actingAs($this->user)->postJson('/app/processos/excluir', ['ids' => [$processo->id]])->assertOk();

    // O endereço continua vivo (link antigo de e-mail/PDF), só sem a ação.
    $this->actingAs($this->user)->get("/app/processos/{$processo->id}")
        ->assertOk()
        ->assertDontSee('data-excluir-processo=', false);
});
