<?php

use App\Jobs\CompletarFichasProcessuaisJob;
use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Remanda para a fila a ficha que ficou pelo caminho.
 *
 * 🔴 Existe por um estrago medido em 2026-09-17: a fatia do `CompletarFichasProcessuaisJob` morria
 * no teto de tempo do worker e o resto dela não voltava para lugar nenhum. Ficaram **2.190
 * processos do TJRJ** com "0 movimentações" — que na tela é indistinguível de processo sem
 * andamento —, e o agendamento só acontece quando uma busca NOVA grava linha rasa. Sem este
 * comando, a única saída era refazer (e repagar) a busca.
 */
beforeEach(function () {
    $this->user = User::factory()->create();

    config()->set('advocacia.fontes_publicas_liberadas', ['tjmg_eproc_primeiro_grau']);
    config()->set('consultas.providers.eproc.portais.tjmg.primeiro-grau', [
        'url' => 'https://tjmg1g.test', 'app' => 'eproc', 'via_proxy' => false,
    ]);
});

function processoPendente(int $userId, string $numero, array $extras): Processo
{
    return Processo::create([
        'user_id' => $userId,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => '8.13',
        'grau' => 1,
        'fonte_chave' => 'tjmg_eproc_primeiro_grau',
        'extras' => $extras,
        'ativo' => true,
    ]);
}

test('enfileira so quem tem endereco de ficha e ainda nao foi lido', function () {
    Queue::fake();

    $pendente = processoPendente($this->user->id, '10004330420258130024', ['ficha_url' => 'externo_controlador.php?hash=a']);
    $outro = processoPendente($this->user->id, '10005170520258130024', ['ficha_url' => 'externo_controlador.php?hash=b']);
    // Já lido: uma requisição a menos no tribunal.
    processoPendente($this->user->id, '10006000120258130024', ['ficha_url' => 'externo_controlador.php?hash=c', 'ficha_lida_em' => '2026-09-17']);
    // Sem endereço: não há o que abrir.
    processoPendente($this->user->id, '10007000120258130024', ['situacao' => 'MOVIMENTO']);

    $this->artisan('processos:completar-fichas')
        ->expectsOutputToContain('2')
        ->assertExitCode(0);

    Queue::assertPushed(
        CompletarFichasProcessuaisJob::class,
        fn ($job) => $job->chaveFonte === 'tjmg_eproc_primeiro_grau'
            && $job->userId === $this->user->id
            && $job->processoIds === [$pendente->id, $outro->id],
    );
});

test('separa por CONTA e por FONTE — um job nunca lê o acervo de outra conta', function () {
    Queue::fake();

    $outraConta = User::factory()->create();
    processoPendente($this->user->id, '10004330420258130024', ['ficha_url' => 'externo_controlador.php?hash=a']);
    processoPendente($outraConta->id, '10005170520258130024', ['ficha_url' => 'externo_controlador.php?hash=b']);

    $this->artisan('processos:completar-fichas')->assertExitCode(0);

    Queue::assertPushed(CompletarFichasProcessuaisJob::class, 2);
    Queue::assertPushed(CompletarFichasProcessuaisJob::class, fn ($job) => $job->userId === $this->user->id && count($job->processoIds) === 1);
    Queue::assertPushed(CompletarFichasProcessuaisJob::class, fn ($job) => $job->userId === $outraConta->id && count($job->processoIds) === 1);
});

test('o filtro por fonte recorta o que vai para a fila', function () {
    Queue::fake();

    processoPendente($this->user->id, '10004330420258130024', ['ficha_url' => 'externo_controlador.php?hash=a']);

    $this->artisan('processos:completar-fichas', ['--fonte' => 'tjrj_eproc_segundo_grau'])
        ->assertExitCode(0);

    Queue::assertNotPushed(CompletarFichasProcessuaisJob::class);
});

test('fonte que nao completa ficha nunca entra na fila', function () {
    Queue::fake();

    // `tjsp_esaj_primeiro_grau` não implementa `FonteFichaCompletavel`: o job devolveria na hora,
    // e enfileirá-la seria trabalho inventado.
    processoPendente($this->user->id, '10004330420258130024', ['ficha_url' => 'x'])
        ->update(['fonte_chave' => 'tjsp_esaj_primeiro_grau']);

    $this->artisan('processos:completar-fichas')->assertExitCode(0);

    Queue::assertNotPushed(CompletarFichasProcessuaisJob::class);
});
