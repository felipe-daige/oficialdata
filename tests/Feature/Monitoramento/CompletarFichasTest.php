<?php

use App\Jobs\CompletarFichasProcessuaisJob;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjmgEprocPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * A busca por documento no eproc devolve um ÍNDICE: número, autor e réu. Classe, vara e
 * movimentações moram na ficha, e a busca abre só as primeiras (teto que protege a origem).
 *
 * E2E de 2026-09-16 (CEMIG no TJMG): 1.827 processos encontrados, 50 com conteúdo. Os outros
 * ficavam com "0 movimentações", que é indistinguível de processo sem andamento nenhum.
 *
 * Como o `hash` da linha abre a ficha FORA da sessão da busca, completar não custa provedor — só
 * tempo e requisição. Quem completa é este job, devagar e depois.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->fonte = new TjmgEprocPrimeiroGrauFonte;
    $this->persistencia = app(PersistenciaProcessos::class);

    config()->set('advocacia.fontes_publicas_liberadas', ['tjmg_eproc_primeiro_grau']);
    config()->set('consultas.providers.eproc.portais.tjmg.primeiro-grau', [
        'url' => 'https://tjmg1g.test', 'app' => 'eproc', 'via_proxy' => false, 'teto_relacao' => 1000,
    ]);
    config()->set('consultas.providers.eproc.completar_pausa_ms', 0);
    config()->set('rpa.proxy.ativo', false);
});

function linhaRasa(string $numero, string $hash): array
{
    return ['data' => [['pagina_atual' => 1, 'paginas' => 1, 'processos' => [[
        'processo' => $numero,
        'autor' => 'CENTURY TELECOM LTDA',
        'reu' => 'CEMIG DISTRIBUICAO S.A',
        'partes_rotulos' => ['autor', 'reu'],
        'ficha_url' => 'externo_controlador.php?acao=processo_seleciona_publica&num_processo=X&hash='.$hash,
        'leitura_rasa' => true,
    ]]]]];
}

test('a linha sem ficha guarda o endereco dela e entra na fila de completacao', function () {
    Queue::fake();

    $resumo = $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    $p = Processo::firstOrFail();

    expect($resumo['aguardando_ficha'])->toBe(1)
        // O endereço é dado da LINHA, colhido na mesma resposta — guardá-lo não custa chamada.
        ->and($p->extras['ficha_url'])->toContain('hash=abc')
        ->and($this->fonte->enderecoDaFicha((array) $p->extras))->toContain('hash=abc');

    Queue::assertPushed(CompletarFichasProcessuaisJob::class, fn ($job) => $job->processoIds === [$p->id]
        && $job->chaveFonte === 'tjmg_eproc_primeiro_grau'
        && $job->userId === $this->user->id);
});

test('processo que ja tem trilha NAO entra na fila — nada a completar', function () {
    Queue::fake();

    $raw = ['data' => [['processos' => [[
        'processo' => '1000088-72.2024.8.13.0024',
        'ficha_url' => 'externo_controlador.php?hash=zzz',
        'ultimas_movimentacoes' => [['data' => '10/09/2026', 'movimento' => 'Conclusos para decisão']],
    ]]]]];

    $resumo = $this->persistencia->gravar($this->fonte, $raw, $this->user->id);

    expect($resumo['aguardando_ficha'])->toBe(0);
    Queue::assertNothingPushed();
});

test('o gate por env desliga a fila sem deploy', function () {
    Queue::fake();
    config()->set('consultas.providers.eproc.completar_fichas', false);

    $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    Queue::assertNothingPushed();
});

test('o job abre a ficha pelo endereco guardado, SEM captcha e sem custo', function () {
    $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    $p = Processo::firstOrFail();

    // Uma requisição só: a ficha. Se o job passasse pelo formulário/captcha, a sequência acabaria
    // antes e a ficha não seria lida.
    Http::fakeSequence()->pushResponse(Http::response(
        file_get_contents(base_path('tests/Fixtures/Eproc/tjmg_ficha_1g.html')),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    ));

    (new CompletarFichasProcessuaisJob('tjmg_eproc_primeiro_grau', $this->user->id, [$p->id]))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    $p->refresh();

    expect($p->classe)->toBe('PROCEDIMENTO COMUM CÍVEL')
        // O endereço sobrevive à gravação da ficha: perdê-lo faria a próxima leitura custar um
        // captcha para reencontrar o que já estava guardado.
        ->and($p->extras['ficha_url'])->toContain('hash=abc')
        // O que estava vazio na linha e a ficha publica: foro (comarca dentro do órgão) e valor.
        ->and($p->foro)->toBe('Belo Horizonte')
        ->and((float) $p->valor_acao)->toBe(90351.6)
        ->and($p->vara)->toContain('3ª Vara da Fazenda Pública')
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->count())->toBeGreaterThan(0)
        // A ficha é a autoridade das partes, e sai limpa.
        ->and($p->polos['autor'])->toStartWith('CENTURY TELECOM LTDA Advogado:');

    // Primeira leitura é linha de base: entra na timeline, não vira alerta.
    expect(ProcessoMovimentacao::whereNull('notificada_em')->count())->toBe(0);
});

test('o job anda em FATIAS e re-despacha o resto — job longo demais seria re-executado', function () {
    Queue::fake();
    config()->set('consultas.providers.eproc.completar_por_execucao', 1);

    $ids = [];
    foreach (['1000433-04.2025.8.13.0024', '1000517-05.2025.8.13.0024'] as $i => $numero) {
        $this->persistencia->gravar($this->fonte, linhaRasa($numero, 'h'.$i), $this->user->id);
    }
    $ids = Processo::orderBy('id')->pluck('id')->all();

    Http::fake(['*' => Http::response(
        file_get_contents(base_path('tests/Fixtures/Eproc/tjmg_ficha_1g.html')),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    )]);

    (new CompletarFichasProcessuaisJob('tjmg_eproc_primeiro_grau', $this->user->id, $ids))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    Queue::assertPushed(
        CompletarFichasProcessuaisJob::class,
        fn ($job) => $job->processoIds === [$ids[1]],
    );
});

test('o job NAO lê o acervo de outra conta, mesmo com o id no payload', function () {
    $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    $p = Processo::firstOrFail();
    $intruso = User::factory()->create();

    Http::fake(['*' => Http::response('não deveria ser chamado', 200)]);

    (new CompletarFichasProcessuaisJob('tjmg_eproc_primeiro_grau', $intruso->id, [$p->id]))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    Http::assertNothingSent();
});

test('a ficha lida UMA vez nao volta para a fila, mesmo achada de novo pela busca', function () {
    // A trava é por PROCESSO, não por busca: reconsultar a mesma parte não remanda mil fichas ao
    // tribunal. Quem atualiza processo já lido é a varredura do monitoramento.
    Queue::fake();

    Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10004330420258130024',
        'numero_formatado' => Processo::formatarNumero('10004330420258130024'),
        'tribunal' => '8.13', 'grau' => 1, 'fonte_chave' => 'tjmg_eproc_primeiro_grau',
        'extras' => ['ficha_url' => 'externo_controlador.php?hash=abc', 'ficha_lida_em' => '2026-09-16'],
        'ativo' => true,
    ]);

    $resumo = $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    expect($resumo['aguardando_ficha'])->toBe(0);
    Queue::assertNotPushed(CompletarFichasProcessuaisJob::class);
});

test('processo JA no acervo, sem ficha lida, entra na fila e recebe o endereco', function () {
    // É o caso da CEMIG: 1.827 processos gravados antes de existir a marca, com classe e trilha
    // mas sem valor da ação. A busca seguinte tem de reconhecê-los como não lidos — e o endereço
    // precisa entrar no `extras` que já tinha outras chaves.
    Queue::fake();

    $p = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '10004330420258130024',
        'numero_formatado' => Processo::formatarNumero('10004330420258130024'),
        'tribunal' => '8.13', 'grau' => 1, 'fonte_chave' => 'tjmg_eproc_primeiro_grau',
        'classe' => 'PROCEDIMENTO COMUM CÍVEL',
        'extras' => ['situacao' => 'MOVIMENTO'],
        'ativo' => true,
    ]);

    $resumo = $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    $p->refresh();

    expect($resumo['aguardando_ficha'])->toBe(1)
        ->and($p->extras['ficha_url'])->toContain('hash=abc')
        // O que já estava no extras continua lá.
        ->and($p->extras['situacao'])->toBe('MOVIMENTO');

    Queue::assertPushed(CompletarFichasProcessuaisJob::class);
});

test('a leitura COMPLETA carimba a marca — é ela que fecha a fila', function () {
    $this->persistencia->gravar($this->fonte, linhaRasa('1000433-04.2025.8.13.0024', 'abc'), $this->user->id);

    $p = Processo::firstOrFail();

    expect($p->extras)->not->toHaveKey('ficha_lida_em');

    Http::fake(['*' => Http::response(
        file_get_contents(base_path('tests/Fixtures/Eproc/tjmg_ficha_1g.html')),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    )]);

    (new CompletarFichasProcessuaisJob('tjmg_eproc_primeiro_grau', $this->user->id, [$p->id]))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    expect($p->refresh()->extras['ficha_lida_em'])->toBe(now()->toDateString());
});

test('no TJRJ a fatia inteira abre com UM captcha: a sessão da primeira ficha serve às seguintes', function () {
    // Medido em 2026-09-17: no TJRJ o `hash` da linha NÃO abre fora de uma sessão que passou pelo
    // captcha — devolve o formulário. Mas abre em QUALQUER sessão que já passou por um. Então a
    // primeira ficha sai pela busca por número (um Turnstile) e as demais reusam o pote. Com um
    // provider novo a cada ficha, cada uma pagaria o próprio token: mil fichas, mil captchas.
    Queue::fake();

    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_eproc_primeiro_grau']);
    config()->set('consultas.providers.eproc.portais.tjrj.primeiro-grau', [
        'url' => 'https://tjrj1g.test', 'app' => 'eproc', 'via_proxy' => false,
        'captcha' => 'turnstile', 'custo_captcha' => 0.01, 'fixar_no' => false, 'ficha_exige_sessao' => true,
    ]);
    config()->set('consultas.providers.eproc.pausa_ms', 0);

    $capsolver = Mockery::mock(\App\Services\Captcha\CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstileSemProxy')->once()->andReturn('token-turnstile');
    app()->instance(\App\Services\Captcha\CapSolver::class, $capsolver);

    $ids = [];
    foreach (['30294723620248190038', '08050355920248190066'] as $i => $numero) {
        $ids[] = Processo::create([
            'user_id' => $this->user->id,
            'numero_cnj' => $numero,
            'numero_formatado' => Processo::formatarNumero($numero),
            'tribunal' => '8.19', 'grau' => 1, 'fonte_chave' => 'tjrj_eproc_primeiro_grau',
            'extras' => ['ficha_url' => "externo_controlador.php?acao=processo_seleciona_publica&num_processo={$numero}&hash=h{$i}"],
            'ativo' => true,
        ])->id;
    }

    $html = fn (string $nome) => Http::response(
        file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html")),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    );

    Http::fakeSequence()
        // 1ª ficha: formulário, busca por número com o Turnstile, trilha completa.
        ->pushResponse($html('tjrj_formulario'))
        ->pushResponse($html('tjrj_ficha_10_eventos'))
        ->pushResponse($html('tjrj_ficha_completa'))
        // 2ª ficha: o hash abre na sessão que já passou pelo captcha.
        ->pushResponse($html('tjrj_ficha_10_eventos'))
        ->pushResponse($html('tjrj_ficha_completa'));

    (new CompletarFichasProcessuaisJob('tjrj_eproc_primeiro_grau', $this->user->id, $ids))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    Http::assertSentCount(5);

    expect(Processo::find($ids[0])->classe)->not->toBeNull();
});

test('a fatia respeita o ORÇAMENTO DE TEMPO e devolve o resto para a fila', function () {
    // 🔴 O defeito que isto fecha, medido em produção em 2026-09-17: a fatia é contada em FICHAS
    // (200), mas o limite do worker é em TEMPO (600 s). No TJMG cada ficha custa ~1,7 s e cabe; no
    // 2º grau do TJRJ, que sai pelo proxy residencial, custa ~6 s — 200 fichas dariam 20 minutos.
    // O worker matava o job, o retry batia em `MaxAttemptsExceededException` e o RESTO DA FATIA
    // sumia: 2.190 processos do Rio ficaram com "0 movimentações" e ninguém os remandava.
    //
    // Pior: morrer no meio deixa a conexão com transação abortada, e as fichas seguintes falham
    // em cadeia com `25P02` — o log mostrava esse sintoma, não a causa.
    Queue::fake();
    config()->set('consultas.providers.eproc.completar_tempo_max_s', 0.001);

    foreach (['1000433-04.2025.8.13.0024', '1000517-05.2025.8.13.0024', '1000600-01.2025.8.13.0024'] as $i => $numero) {
        $this->persistencia->gravar($this->fonte, linhaRasa($numero, 'h'.$i), $this->user->id);
    }
    $ids = Processo::orderBy('id')->pluck('id')->all();

    Http::fake(['*' => Http::response(
        file_get_contents(base_path('tests/Fixtures/Eproc/tjmg_ficha_1g.html')),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    )]);

    // Zera o que a GRAVAÇÃO enfileirou: o que este caso mede é o re-despacho do próprio job.
    Queue::fake();

    (new CompletarFichasProcessuaisJob('tjmg_eproc_primeiro_grau', $this->user->id, $ids))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    // Uma ficha lida, e as outras DUAS voltam para a fila — nunca ficam para trás.
    Queue::assertPushed(
        CompletarFichasProcessuaisJob::class,
        fn ($job) => $job->processoIds === [$ids[1], $ids[2]],
    );
});

test('sem orçamento configurado a fatia inteira roda, como antes', function () {
    Queue::fake();
    config()->set('consultas.providers.eproc.completar_tempo_max_s', 0);

    foreach (['1000433-04.2025.8.13.0024', '1000517-05.2025.8.13.0024'] as $i => $numero) {
        $this->persistencia->gravar($this->fonte, linhaRasa($numero, 'h'.$i), $this->user->id);
    }
    $ids = Processo::orderBy('id')->pluck('id')->all();

    Http::fake(['*' => Http::response(
        file_get_contents(base_path('tests/Fixtures/Eproc/tjmg_ficha_1g.html')),
        200,
        ['Content-Type' => 'text/html; charset=ISO-8859-1'],
    )]);

    Queue::fake();

    (new CompletarFichasProcessuaisJob('tjmg_eproc_primeiro_grau', $this->user->id, $ids))
        ->handle(app(\App\Services\Consultas\FonteRegistry::class), app(\App\Services\Consultas\ProviderResolver::class), $this->persistencia);

    Queue::assertNotPushed(CompletarFichasProcessuaisJob::class);
});
