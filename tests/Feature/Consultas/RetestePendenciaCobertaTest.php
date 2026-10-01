<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\CertidaoPedidoService;
use App\Services\Consultas\Saude\Handlers\ConsultaCnpjPendenciaHandler;
use Illuminate\Support\Facades\Bus;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Reteste de pendência de célula COBERTA pela cota (#2 residual, 2026-09-30).
 *
 * O reteste chamava `montarJob(precosVenda: null)`, que no lote avulso reprecifica pela tabela
 * CHEIA. A certidão de 2 etapas criada nesse reteste congelava `alvo_contexto.preco.total` com o
 * preço cheio e, se o tribunal não emitisse, `estornar()` devolvia dinheiro nunca cobrado — a
 * célula tinha saído a R$ 0 pela cota. O preço deste reteste é o que a pendência RETÉM.
 */
function pendenciaDeLoteAvulso(float $valorRetido, string $fonte = 'certidao_tjms'): ConsultaPendencia
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ConsultaLote::whereKey($loteId)->update(['fontes_selecionadas' => json_encode(['certidao_tjms'])]);

    return ConsultaPendencia::create([
        'user_id' => $userId, 'tipo' => ConsultaPendencia::TIPO_CONSULTA_CNPJ,
        'referencia_id' => $loteId, 'fonte' => $fonte,
        'alvo_tipo' => 'participante', 'alvo_id' => $participanteId,
        'alvo_documento' => '19131243000197', 'status' => ConsultaPendencia::STATUS_AGUARDANDO,
        'tentativas' => 0, 'proximo_reteste_em' => now(), 'expira_em' => now()->addDays(3),
        'valor_retido' => $valorRetido,
    ]);
}

function jobDoReteste(ConsultaPendencia $pendencia): ProcessarConsultaJob
{
    Bus::fake();
    app(ConsultaCnpjPendenciaHandler::class)->reprocessar($pendencia);

    $job = null;
    Bus::assertDispatchedSync(ProcessarConsultaJob::class, function (ProcessarConsultaJob $j) use (&$job) {
        $job = $j;

        return true;
    });

    return $job;
}

function valorEstornavelDoReteste(ProcessarConsultaJob $job, string $chave): float
{
    $m = new ReflectionMethod($job, 'valorEstornavel');
    $m->setAccessible(true);

    return $m->invoke($job, $chave, 9.99);
}

test('🔴 reteste de célula coberta: falha na etapa 2 estorna R$ 0', function () {
    config()->set('advocacia.precos.certidao_tjms', 2.00);
    $pendencia = pendenciaDeLoteAvulso(0.0);

    $job = jobDoReteste($pendencia);
    $preco = valorEstornavelDoReteste($job, 'certidao_tjms');

    expect($job->precosVenda)->toBe(['certidao_tjms' => 0.0])
        ->and($preco)->toBe(0.0);

    // Etapa 2: o pedido nasce com o preço deste reteste congelado (como o job faz em `criar()`)
    // e o tribunal não emite.
    $pedido = CertidaoPedido::create([
        'user_id' => $pendencia->user_id, 'alvo_tipo' => 'participante',
        'participante_id' => $pendencia->alvo_id, 'alvo_documento' => '19131243000197',
        'tipo' => 'certidao_tjms', 'slug_obter' => 'tribunal/tjms/obter-certidao',
        'estado' => CertidaoPedido::PROCESSANDO, 'correlacao' => ['numero_pedido' => '1'],
        'consulta_lote_id' => $pendencia->referencia_id, 'entrega' => CertidaoPedido::ENTREGA_PROTOCOLO,
        'solicitado_em' => now(), 'alvo_contexto' => ['preco' => ['total' => $preco]],
    ]);
    $svc = app(CertidaoPedidoService::class);
    $falhar = new ReflectionMethod($svc, 'falhar');
    $falhar->setAccessible(true);
    $falhar->invoke($svc, $pedido, 'Tribunal não emitiu.');

    expect((float) User::find($pendencia->user_id)->credits)->toBe(0.0)
        ->and(SaldoTransacao::where('source_type', CertidaoPedido::class)
            ->where('source_id', $pedido->getKey())->where('amount', '>', 0)->count())->toBe(0);
});

test('reteste de célula cobrada retém o que a pendência guarda, não a tabela vigente', function () {
    // A pendência guarda o preço da venda (com desconto de kit, se houve). A tabela de hoje pode
    // ter mudado: devolver por ela pagaria a mais ou a menos.
    config()->set('advocacia.precos.certidao_tjms', 2.00);

    $job = jobDoReteste(pendenciaDeLoteAvulso(0.70));

    expect(valorEstornavelDoReteste($job, 'certidao_tjms'))->toBe(0.7);
});

test('pendência gravada pela chave DIRETA retém pela chave VENDIDA', function () {
    $job = jobDoReteste(pendenciaDeLoteAvulso(0.0, 'certidao_stj_direta'));

    expect($job->precosVenda)->toBe(['certidao_stj' => 0.0])
        ->and(valorEstornavelDoReteste($job, 'certidao_stj_direta'))->toBe(0.0);
});
