<?php

use App\Models\Participante;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\AlertaCentralService;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Contracts\FonteCertidaoPorParte;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CeatTrtFonte;
use App\Services\Monitoramento\VigilanciaPartes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Notification::fake();
    config(['monitoramento_processos.vigilancia_parte.habilitada' => true]);
    $this->fonte = Mockery::mock(CeatTrtDiretaFonte::class)->makePartial();
    $this->fonte->shouldReceive('pronta')->andReturn(true);
    $this->fonte->shouldReceive('paramsParaParte')->andReturn(['trt' => 15, 'documento' => '12345678909']);
    app()->instance(CeatTrtDiretaFonte::class, $this->fonte);
    $this->provider = Mockery::mock(ConsultaProvider::class);
    $this->provider->shouldReceive('nome')->andReturn('fake_ceat');
    app()->instance(ConsultaProvider::class, $this->provider);
    $this->alertas = [];
    $alertas = Mockery::mock(AlertaCentralService::class);
    $alertas->shouldReceive('agruparEnvios')->andReturnUsing(fn ($id, $acao) => $acao());
    $alertas->shouldReceive('registrarAlertaMonitoramento')->andReturnUsing(function ($payload) {
        $this->alertas[] = $payload;

        return new App\Models\Alerta;
    });
    app()->instance(AlertaCentralService::class, $alertas);
    $user = User::factory()->create();
    $parte = Participante::create(['user_id' => $user->id, 'cliente_id' => donoTeste($user->id), 'documento' => '12345678909', 'tipo_pessoa' => 'PF', 'razao_social' => 'Parte sintética', 'uf' => 'SP', 'municipio' => 'Campinas']);
    $this->vigilancia = VigilanciaParte::create(['user_id' => $user->id, 'participante_id' => $parte->id, 'tribunal' => 'TRT15', 'grau' => 1, 'status' => 'ativa', 'frequencia_dias' => 7, 'preco_mensal' => 1]);
});

function respostaCeatCiclo(string $veredito, array $numeros = []): RespostaProvider
{
    return new RespostaProvider('sucesso', 200, ['data' => [[
        'veredito' => strtolower($veredito), 'documento_certidao' => '12345678909', 'documento_consultado' => '12345678909', 'trt' => 15,
        'processos_por_vara' => [['vara' => 'Vara do Trabalho', 'processos' => $numeros]],
    ]]]);
}

test('certidao tem contrato proprio e custo real sem aceitar segundo grau', function () {
    expect(new CeatTrtFonte)->toBeInstanceOf(FonteCertidaoPorParte::class);
    $motor = app(VigilanciaPartes::class);
    expect($motor->custoCombinacao('TRT15', 1))->toBe(0.015)
        ->and($motor->custoCombinacao('TRT15', 2))->toBeNull()
        ->and($motor->fonteComEscadaPropria('TRT15'))->toBeTrue();
});

test('negativa positiva diff repeticao e baixa preservam o estado da certidao', function () {
    $numeros = ['0000001-11.2026.5.15.0001', '0000002-22.2026.5.15.0002'];
    $this->provider->shouldReceive('consultar')->times(4)->andReturn(
        respostaCeatCiclo('Negativa'), respostaCeatCiclo('Positiva', $numeros), respostaCeatCiclo('Positiva', $numeros), respostaCeatCiclo('Negativa'),
    );
    $motor = app(VigilanciaPartes::class);
    foreach ([0, 2, 0, 1] as $esperado) {
        expect($motor->executar(collect([$this->vigilancia->fresh()]))['alertas'])->toBe($esperado);
    }
    expect($this->alertas)->toHaveCount(2)
        ->and($this->alertas[0]['descricao'])->toContain(...$numeros)->toContain('TRT15', '1º grau')
        ->and($this->alertas[1]['descricao'])->toContain('não constam');
});

test('positiva sem numeros alerta uma vez e indeterminado nao apaga o estado', function () {
    $this->provider->shouldReceive('consultar')->times(4)->andReturn(
        respostaCeatCiclo('Negativa'), respostaCeatCiclo('Positiva'), respostaCeatCiclo('Positiva'), respostaCeatCiclo('desconhecido'),
    );
    $motor = app(VigilanciaPartes::class);
    foreach ([0, 1, 0, 0] as $esperado) {
        expect($motor->executar(collect([$this->vigilancia->fresh()]))['alertas'])->toBe($esperado);
    }
    expect($this->alertas)->toHaveCount(1)
        ->and($this->alertas[0]['descricao'])->toContain('número indisponível')
        ->and($this->vigilancia->fresh()->certidao_estado['veredito'])->toBe('Positiva');
});

test('teto recusa revenda mesmo se a propria perder liberacao', function () {
    $this->fonte->shouldReceive('pronta')->andReturn(false);
    // Nova instância substitui a anterior para simular o gate operacional desligado.
    $fonte = Mockery::mock(CeatTrtDiretaFonte::class)->makePartial();
    $fonte->shouldReceive('pronta')->andReturn(false);
    app()->instance(CeatTrtDiretaFonte::class, $fonte);
    expect(app(VigilanciaPartes::class)->custoCombinacao('TRT15', 1))->toBeNull();
    $this->provider->shouldNotReceive('consultar');
    expect(app(VigilanciaPartes::class)->executar(collect([$this->vigilancia]))['chamadas'])->toBe(0);
});

test('SP sem municipio recusa antes de chamar a origem', function () {
    $fonte = new CeatTrtDiretaFonte;
    expect(fn () => $fonte->paramsParaParte(['documento' => '12345678909', 'uf' => 'SP'], 'TRT2'))
        ->toThrow(RuntimeException::class, 'município');
});

test('formatos medidos normalizam para o mesmo conjunto CNJ', function (array $dados) {
    $fonte = new CeatTrtFonte;
    $bloco = $fonte->normalizar(['code' => 200, 'data' => [$dados + ['nada_consta' => false]]])['ceat_trt'];
    expect($fonte->processosDe($bloco))->toBe(['00000011120265150001']);
})->with([
    'lista_processos' => [['processos_encontrados_cpf_cnpj' => ['lista_processos' => ['0000001-11.2026.5.15.0001']]]],
    'grupos_processos' => [['grupos_processos' => [['vara' => 'Vara', 'processos' => ['0000001-11.2026.5.15.0001']]]]],
    'processos' => [['processos' => ['0000001-11.2026.5.15.0001']]],
    'acoes_trabalhistas' => [['acoes_trabalhistas' => ['0000001-11.2026.5.15.0001']]],
]);

test('cota aceita CEAT propria e conta cada regional em uma assinatura', function () {
    Illuminate\Support\Facades\Bus::fake([App\Jobs\VarrerVigilanciasParteJob::class]);
    (new Database\Seeders\SubscriptionPlanSeeder)->run();
    $user = usuarioNoPlano('profissional');
    App\Models\Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta CEAT']);
    $this->vigilancia->participante->update(['user_id' => $user->id]);
    $franquia = app(App\Services\Monitoramento\FranquiaPartes::class);
    $motor = app(VigilanciaPartes::class);
    expect($franquia->destinoElegivel($user, 'TRT15', 1, 7))->toBeTrue();
    $this->vigilancia->delete();
    foreach (['TRT2', 'TRT15'] as $trt) {
        $v = $motor->assinar($user, ['tipo' => 'participante', 'id' => $this->vigilancia->participante_id], $trt, 1, 7);
        expect($v->tribunal)->toBe($trt)->and($v->inclusa_plano)->toBeTrue()->and($v->cobranca_por_verificacao)->toBeFalse();
    }
    expect(VigilanciaParte::where('user_id', $user->id)->count())->toBe(2)
        ->and($franquia->inclusas($user)->count())->toBe(2);
    config(['advocacia.custo_maximo.ceat_trt_direta' => 0.24]);
    expect($franquia->destinoElegivel($user, 'TRT15', 1, 7))->toBeFalse();
});

test('numeros alem dos vinte primeiros e homonimos nao se misturam', function () {
    $fonte = new CeatTrtDiretaFonte;
    $numeros = array_map(fn ($i) => sprintf('%07d-11.2026.5.15.0001', $i), range(1, 25));
    $bloco = $fonte->normalizar(respostaCeatCiclo('Positiva', $numeros)->raw)[$fonte->chave()];
    $bloco['processos_por_vara'][] = ['vara' => 'Só pelo nome (homônimo)', 'processos' => ['9999999-11.2026.5.15.0001']];
    expect($fonte->processosDe($bloco))->toHaveCount(25);
});

test('preco CEAT usa tabela propria e nao cria cadencias novas', function () {
    $motor = app(VigilanciaPartes::class);
    // 15 dias ENTROU em 28/10 com preço próprio nas duas tabelas (R$ 1,50 paga, R$ 0,75 própria);
    // 60 continua fora porque `verificacoesNoMes()` devolve int e arredondaria meio mês para um.
    expect($motor->precos(null, 'TRT15', 1))->toBe(config('monitoramento_processos.vigilancia_parte.precos_robo_proprio'))
        ->and(array_keys($motor->precos()))->toContain(15)
        ->and(array_keys($motor->precos()))->not->toContain(60)
        ->and($motor->precos()[15])->toBe(1.50)
        ->and($motor->precos(null, 'TRT15', 1)[15])->toBe(0.75)
        // Duas varreduras no mês: é o que torna o preço explicável na tela.
        ->and($motor->verificacoesNoMes(15))->toBe(2)
        ->and($motor->cadenciaValida(15))->toBe(15);
});

test('delta da certidao e aditivo e idempotente', function () {
    Illuminate\Support\Facades\Schema::table('vigilancias_parte', fn ($t) => $t->dropColumn('certidao_estado'));
    $this->artisan('vigilancia:preparar-certidao')->assertSuccessful();
    expect(Illuminate\Support\Facades\Schema::hasColumn('vigilancias_parte', 'certidao_estado'))->toBeFalse();
    $this->artisan('vigilancia:preparar-certidao', ['--aplicar' => true])->assertSuccessful();
    $this->artisan('vigilancia:preparar-certidao', ['--aplicar' => true])->assertSuccessful();
    expect(VigilanciaParte::find($this->vigilancia->id))->not->toBeNull();
});

test('cadastro perdeu municipio depois da assinatura e cobranca recusa sem debitar', function () {
    $fonte = Mockery::mock(CeatTrtDiretaFonte::class)->makePartial();
    $fonte->shouldReceive('pronta')->andReturn(true);
    app()->instance(CeatTrtDiretaFonte::class, $fonte);
    $this->vigilancia->participante->update(['municipio' => null]);
    $this->provider->shouldNotReceive('consultar');
    $antes = $this->vigilancia->user->credits;
    expect(app(App\Services\Monitoramento\CobrancaMonitoramento::class)->cobrarVigilancia($this->vigilancia))
        ->toBe(App\Services\Monitoramento\CobrancaMonitoramento::SEM_COBERTURA)
        ->and($this->vigilancia->user->fresh()->credits)->toEqual($antes);
    expect(app(VigilanciaPartes::class)->executar(collect([$this->vigilancia->fresh()]))['chamadas'])->toBe(0);
});

test('dois destinos explicitos nao reutilizam o regional da sede', function () {
    $fonte = Mockery::mock(App\Services\Consultas\Fontes\Advocacia\CeatDigitalTrtDiretaFonte::class)->makePartial();
    $fonte->shouldReceive('pronta')->andReturn(true);
    config(['consultas.providers.pje_certidoes.trts' => [2, 15],
        'consultas.providers.pje_certidoes.trts_residencial' => []]);
    $alvo = ['documento' => '12345678909', 'uf' => 'SP', 'municipio' => 'Campinas'];
    expect($fonte->paramsParaParte($alvo, 'TRT2')['trt'])->toBe(2)
        ->and($fonte->paramsParaParte($alvo, 'TRT15')['trt'])->toBe(15);
});

test('positiva que cresce alerta somente o numero novo e regional errado preserva estado', function () {
    $a = '0000001-11.2026.5.15.0001';
    $b = '0000002-22.2026.5.15.0002';
    $errada = respostaCeatCiclo('Negativa')->raw;
    $errada['data'][0]['trt'] = 2;
    $this->provider->shouldReceive('consultar')->times(3)->andReturn(
        respostaCeatCiclo('Positiva', [$a]), respostaCeatCiclo('Positiva', [$a, $b]),
        new RespostaProvider('sucesso', 200, $errada),
    );
    $motor = app(VigilanciaPartes::class);
    foreach ([1, 1, 0] as $esperado) {
        expect($motor->executar(collect([$this->vigilancia->fresh()]))['alertas'])->toBe($esperado);
    }
    expect($this->alertas[1]['descricao'])->toContain($b)->not->toContain($a)
        ->and($this->vigilancia->fresh()->certidao_estado['numeros'])->toHaveCount(2);
});

test('previa HTTP aceita TRT explicito e mantem a mensalidade da tabela propria', function () {
    $v = $this->vigilancia;
    $parte = 'participante:'.$v->participante_id;
    $v->delete();
    $r = $this->actingAs($v->user)->postJson('/app/vigilancia/previa', [
        'alvos' => [$parte], 'destinos' => ['TRT15|1'], 'frequencia_dias' => 7,
    ])->assertOk();
    $r->assertJsonPath('por_verificacao', false)
        ->assertJsonPath('primeiro_ciclo', fn ($valor) => (float) $valor === (float) config('monitoramento_processos.vigilancia_parte.precos_robo_proprio.7'));
    expect(VigilanciaParte::where('user_id', $v->user_id)->exists())->toBeFalse();
});
