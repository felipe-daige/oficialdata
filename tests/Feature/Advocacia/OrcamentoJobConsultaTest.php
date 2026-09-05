<?php

use App\Jobs\ProcessarConsultaJob;

/**
 * 🔴 O job de consulta precisa de orçamento próprio quando roda fonte lenta.
 *
 * Medido no lote 432 (2026-08-28): duas certidões do TJMG num alvo consumiram **591 s** contra o
 * `--timeout=600` do worker — **nove segundos de folga**. Job morto ali morre DEPOIS de o tribunal
 * ter protocolado: o dinheiro volta e ficam solicitações órfãs que o cliente nunca recebe. Foi
 * exatamente o desfecho do lote 431.
 *
 * O TJMG não é lento por defeito — são DUAS etapas com um e-mail no meio (~254 s por natureza).
 */
function jobCom(array $fontes, ?array $somente = null): ProcessarConsultaJob
{
    return new ProcessarConsultaJob(
        loteId: 1,
        alvoTipo: 'participante',
        alvoId: 1,
        userId: 1,
        tabId: 'tab',
        consultasIncluidas: array_fill_keys($fontes, true),
        alvo: ['documento' => '07464960000151'],
        etapas: [],
        somenteFontes: $somente,
    );
}

beforeEach(function () {
    config()->set('consultas.orcamento_job.base', 600);
    config()->set('consultas.orcamento_job.extra_por_fonte', [
        'certidao_tjmg_civel' => 300,
        'certidao_tjmg_criminal' => 300,
    ]);
    config()->set('queue.connections.database.retry_after', 1000);
});

it('consulta comum fica no orcamento base', function () {
    expect(jobCom(['cnd_federal', 'cndt'])->timeout)->toBe(600);
});

it('fonte lenta ganha o extra medido', function () {
    expect(jobCom(['cnd_federal', 'certidao_tjmg_civel'])->timeout)->toBe(900);
});

it('o teto vem do retry_after da fila, nao de um numero escolhido', function () {
    // 🔴 Job que passa do `retry_after` é RE-RESERVADO enquanto ainda roda — e numa fonte não
    // idempotente isso protocola o mesmo pedido DUAS vezes no tribunal. 600+300+300 = 1200 seria
    // maior que o retry_after de 1000; o teto corta em 900.
    expect(jobCom(['certidao_tjmg_civel', 'certidao_tjmg_criminal'])->timeout)->toBe(900)
        ->and(jobCom(['certidao_tjmg_civel', 'certidao_tjmg_criminal'])->timeout)
        ->toBeLessThan(config('queue.connections.database.retry_after'));
});

it('o teto acompanha o retry_after quando ele muda', function () {
    config()->set('queue.connections.database.retry_after', 400);

    // Baixar o retry_after tem de baixar o orçamento junto, senão a dupla protocolagem volta.
    expect(jobCom(['certidao_tjmg_civel'])->timeout)->toBe(300);
});

it('a reconsulta orca so as fontes que vai realmente rodar', function () {
    // Reconsulta de uma fonte rápida dentro de um plano que TEM TJMG não merece o extra.
    $job = jobCom(['certidao_tjmg_civel', 'certidao_tjmg_criminal', 'cnd_federal'], somente: ['cnd_federal']);

    expect($job->timeout)->toBe(600);
});

it('o orcamento nunca fica absurdo se a config vier zerada', function () {
    config()->set('consultas.orcamento_job.base', 0);
    config()->set('queue.connections.database.retry_after', 90);

    expect(jobCom(['cnd_federal'])->timeout)->toBe(60);
});
