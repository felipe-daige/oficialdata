<?php

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Models\Alerta;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\Participante;
use App\Models\User;
use App\Services\Monitoramento\DiffPorFonte;
use App\Support\Monitoramento\MonitoramentoNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * O aviso de CONTAGEM chega ao cliente. Fonte sem veredito de regularidade era muda por
 * construção: rodava, cobrava e não avisava ninguém.
 */
function contagemCiclo(User $user, Participante $p, MonitoramentoAssinatura $a, array $dados): MonitoramentoConsulta
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1, 'tab_id' => (string) Str::uuid(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => $dados,
    ]);

    return MonitoramentoConsulta::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'assinatura_id' => $a->id,
        'tipo' => 'assinatura', 'status' => 'sucesso', 'situacao_geral' => 'regular',
        'consulta_lote_id' => $lote->id, 'creditos_cobrados' => 1,
    ]);
}

function contagemCenario(): array
{
    $user = User::factory()->create();
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '11222333000181', 'razao_social' => 'ACME',
    ]);
    $a = MonitoramentoAssinatura::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'plano_id' => null,
        'fontes' => ['participacao_societaria'], 'status' => 'ativo', 'frequencia_dias' => 30,
        'proxima_execucao_em' => now(),
    ]);

    return [$user, $p, $a];
}

function mudancasDeContagem(int $n): array
{
    return array_map(fn ($i) => [
        'chave' => "fonte_{$i}", 'titulo' => "Fonte {$i}", 'de' => 1, 'para' => 2,
    ], range(1, $n));
}

function mudancasDeBucket(int $n): array
{
    return array_map(fn ($i) => [
        'chave' => "bucket_{$i}", 'titulo' => "Bucket {$i}", 'de' => 'regular', 'para' => 'atencao', 'piorou' => true,
    ], range(1, $n));
}

function avaliarComDiffFalso(array $buckets, array $contagens): MonitoramentoNotifier
{
    [$user, $p, $a] = contagemCenario();
    $antes = contagemCiclo($user, $p, $a, []);
    $agora = contagemCiclo($user, $p, $a, []);

    $diff = Mockery::mock(DiffPorFonte::class);
    $diff->shouldReceive('entre')->andReturn($buckets);
    $diff->shouldReceive('contagens')->andReturn($contagens);

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    (new AvaliarMudancaSituacao($notifier, $diff))->execute($agora);

    return $notifier;
}

it('emite aviso de contagem e respeita o teto de 10 alertas do ciclo', function () {
    $notifier = avaliarComDiffFalso([], mudancasDeContagem(12));

    $notifier->shouldHaveReceived('contagemMudou')->times(10);
});

it('o teto vale para o TOTAL: 8 de bucket + 4 de contagem emitem 10 avisos, nao 12 nem 20', function () {
    $notifier = avaliarComDiffFalso(mudancasDeBucket(8), mudancasDeContagem(4));

    $notifier->shouldHaveReceived('fonteMudou')->times(8);
    $notifier->shouldHaveReceived('contagemMudou')->times(2);
});

it('o teto vale para o TOTAL: 10 de bucket ocupam tudo e a contagem fica de fora', function () {
    $notifier = avaliarComDiffFalso(mudancasDeBucket(12), mudancasDeContagem(3));

    $notifier->shouldHaveReceived('fonteMudou')->times(10);
    $notifier->shouldNotHaveReceived('contagemMudou');
});

it('cada tipo cabe no teto quando a soma nao estoura', function () {
    $notifier = avaliarComDiffFalso(mudancasDeBucket(2), mudancasDeContagem(3));

    $notifier->shouldHaveReceived('fonteMudou')->times(2);
    $notifier->shouldHaveReceived('contagemMudou')->times(3);
});

it('nao emite aviso de contagem na estreia da assinatura', function () {
    [$user, $p, $a] = contagemCenario();
    $primeiro = contagemCiclo($user, $p, $a, ['participacao_societaria' => ['total_registros' => 5]]);

    $notifier = Mockery::spy(MonitoramentoNotifier::class);
    app()->instance(MonitoramentoNotifier::class, $notifier);
    app(AvaliarMudancaSituacao::class)->execute($primeiro);

    $notifier->shouldNotHaveReceived('contagemMudou');
});

it('ponta a ponta: contagem que sobe vira alerta sem cor de pior nem de melhor', function () {
    [$user, $p, $a] = contagemCenario();
    contagemCiclo($user, $p, $a, ['participacao_societaria' => ['total_registros' => 3]]);
    $agora = contagemCiclo($user, $p, $a, ['participacao_societaria' => ['total_registros' => 5]]);

    app(AvaliarMudancaSituacao::class)->execute($agora);

    $alerta = Alerta::where('user_id', $user->id)->where('tipo', 'monitoramento_contagem_mudou')->sole();
    expect($alerta->severidade)->toBe('media')
        ->and($alerta->titulo)->toBe('Participação societária (Receita Federal, base nacional): total subiu de 3 para 5')
        ->and($alerta->descricao)->toContain('de 3 registros para 5 registros');
    expect(Alerta::where('user_id', $user->id)->whereIn('tipo', ['monitoramento_fonte_piorou', 'monitoramento_fonte_melhorou'])->count())->toBe(0);
});

it('redige subida e descida, singular e plural, com a mesma severidade', function (int $de, int $para, string $titulo, string $trecho) {
    [$user, $p, $a] = contagemCenario();
    $consulta = contagemCiclo($user, $p, $a, []);

    app(MonitoramentoNotifier::class)->contagemMudou($consulta, [
        'chave' => 'siam_processos', 'titulo' => 'SIAM (processos)', 'de' => $de, 'para' => $para,
    ]);

    $alerta = Alerta::where('tipo', 'monitoramento_contagem_mudou')->sole();
    expect($alerta->severidade)->toBe('media')
        ->and($alerta->titulo)->toBe($titulo)
        ->and($alerta->descricao)->toContain($trecho);
})->with([
    'sobe plural' => [3, 5, 'SIAM (processos): total subiu de 3 para 5', 'de 3 registros para 5 registros'],
    'sobe para singular' => [0, 1, 'SIAM (processos): total subiu de 0 para 1', 'de 0 registros para 1 registro '],
    'desce plural' => [5, 3, 'SIAM (processos): total caiu de 5 para 3', 'de 5 registros para 3 registros'],
    'desce para singular' => [2, 1, 'SIAM (processos): total caiu de 2 para 1', 'de 2 registros para 1 registro '],
    'desce de singular' => [1, 0, 'SIAM (processos): total caiu de 1 para 0', 'de 1 registro para 0 registros'],
]);

it('dois avisos de contagem na mesma consulta nao se sobrescrevem', function () {
    [$user, $p, $a] = contagemCenario();
    $consulta = contagemCiclo($user, $p, $a, []);
    $notifier = app(MonitoramentoNotifier::class);

    $notifier->contagemMudou($consulta, ['chave' => 'siam_processos', 'titulo' => 'SIAM', 'de' => 1, 'para' => 2]);
    $notifier->contagemMudou($consulta, ['chave' => 'inpi_marcas_titular', 'titulo' => 'INPI', 'de' => 4, 'para' => 3]);

    expect(Alerta::where('tipo', 'monitoramento_contagem_mudou')->count())->toBe(2);
});

it('duas fontes de bucket na mesma direcao no mesmo ciclo geram DOIS alertas gravados', function () {
    [$user, $p, $a] = contagemCenario();
    $consulta = contagemCiclo($user, $p, $a, []);
    $notifier = app(MonitoramentoNotifier::class);

    foreach (['cenprot_sp_protestos' => 'Protestos', 'pref_sp_cadin' => 'CADIN'] as $chave => $titulo) {
        $notifier->fonteMudou($consulta, [
            'chave' => $chave, 'titulo' => $titulo, 'de' => 'regular', 'para' => 'atencao', 'piorou' => true,
        ]);
    }

    // Linhas gravadas, nao chamadas ao notifier: a sobrescrita acontece dentro de
    // registrarAlertaMonitoramento, entao um spy passaria com ou sem o bug.
    expect(Alerta::where('user_id', $user->id)->where('tipo', 'monitoramento_fonte_piorou')->count())->toBe(2);
});

it('com tudo gravado de verdade, bucket e contagem somam 10 alertas persistidos, nao mais', function () {
    [$user, $p, $a] = contagemCenario();
    $antes = contagemCiclo($user, $p, $a, []);
    $agora = contagemCiclo($user, $p, $a, []);

    $diff = Mockery::mock(DiffPorFonte::class);
    $diff->shouldReceive('entre')->andReturn(mudancasDeBucket(8));
    $diff->shouldReceive('contagens')->andReturn(mudancasDeContagem(6));

    (new AvaliarMudancaSituacao(app(MonitoramentoNotifier::class), $diff))->execute($agora);

    expect(Alerta::where('user_id', $user->id)->where('categoria', 'monitoramento')->count())->toBe(10)
        ->and(Alerta::where('user_id', $user->id)->where('tipo', 'monitoramento_fonte_piorou')->count())->toBe(8)
        ->and(Alerta::where('user_id', $user->id)->where('tipo', 'monitoramento_contagem_mudou')->count())->toBe(2);
});
