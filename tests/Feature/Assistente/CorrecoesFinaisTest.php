<?php

use App\Jobs\ProcessarTurnoAssistenteJob;
use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\AssistentePedido;
use App\Models\User;
use App\Services\Analista\LimpezaLgpdAnalista;
use App\Services\Assistente\CanalTurno;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\OrcamentoTurno;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

uses(DatabaseTransactions::class);

function finaisAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function finaisTexto(string $texto, array $extra = []): array
{
    return ['status' => 'completed', 'output' => [...$extra, ['content' => [['type' => 'output_text', 'text' => $texto]]]]];
}

function finaisChamada(string $nome = 'contexto_conta'): array
{
    return ['type' => 'function_call', 'call_id' => 'c-'.$nome, 'name' => $nome, 'arguments' => '{}'];
}

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1,
        'assistente.stream_intervalo_ms' => 1, 'assistente.stream_segundos' => 1]);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    $this->ator = finaisAtor();
});

// 1 -----------------------------------------------------------------------------------------------

it('turno incompleto grava o texto parcial junto do aviso, igual ao que a tela recebe', function () {
    config(['assistente.rodadas_max' => 2]);
    Http::fake(['*/responses' => Http::sequence()
        ->push(finaisTexto('Vou consultar a conta.', [finaisChamada()]))
        ->push(['status' => 'completed', 'output' => [finaisChamada()]]), // rodada final sem ferramentas: encerra
    ]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $canal = new CanalTurno($conversa->id, 'parcial-1');

    $r = app(ConversaAssistente::class)->responder(new ContextoTurno($this->ator, $this->ator, $conversa, $canal), 'resuma');

    $gravada = AssistenteMensagem::where('conversa_id', $conversa->id)->where('papel', 'assistente')->first();
    expect($r['incompleta'])->toBeTrue()
        ->and($r['mensagem'])->toStartWith('Vou consultar a conta.')->toContain('não concluiu a resposta final')
        ->and($gravada->texto)->toBe($r['mensagem'])->and($gravada->incompleta)->toBeTrue();
});

// 2 -----------------------------------------------------------------------------------------------

it('stream de turno inventado termina na hora com erro', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $this->actingAs($this->ator);

    $t0 = microtime(true);
    $corpo = $this->get("/app/assistente/stream/{$conversa->id}/inventado")->streamedContent();

    expect(microtime(true) - $t0)->toBeLessThan(0.5);
    expect($corpo)->toContain('event: erro')->not->toContain('event: fim');
});

it('stream de turno cujo canal expirou termina com erro em vez de girar ate o teto', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $canal = new CanalTurno($conversa->id, 'expira-1');
    $canal->abrir();
    expect($canal->existe())->toBeTrue();
    Cache::forget('assistente:turno:'.$conversa->id.':expira-1'); // TTL / cache:clear
    $this->actingAs($this->ator);

    $t0 = microtime(true);
    $corpo = $this->get("/app/assistente/stream/{$conversa->id}/expira-1")->streamedContent();

    expect(microtime(true) - $t0)->toBeLessThan(0.5);
    expect($corpo)->toContain('event: erro');
});

it('canal aberto e ainda silencioso nao e erro: o stream segue ate o teto', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    (new CanalTurno($conversa->id, 'vivo-1'))->abrir();
    $this->actingAs($this->ator);

    $corpo = $this->get("/app/assistente/stream/{$conversa->id}/vivo-1")->streamedContent();

    expect($corpo)->not->toContain('event: erro')->not->toContain('event: fim');
});

it('a mensagem abre o canal do turno antes de despachar o job', function () {
    Queue::fake();
    $r = $this->actingAs($this->ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'oi']);

    $r->assertOk();
    expect((new CanalTurno($r->json('conversa_id'), $r->json('turno_id')))->existe())->toBeTrue();
});

// 3 -----------------------------------------------------------------------------------------------

function finaisConversaComRastro(User $pessoa): AssistenteConversa
{
    $c = AssistenteConversa::create(['user_id' => $pessoa->id, 'ator_id' => $pessoa->id, 'nonce' => 'n']);
    $c->mensagens()->create(['papel' => 'usuario', 'texto' => 'meu pedido com 529.982.247-25']);
    AssistentePedido::create(['conversa_id' => $c->id, 'user_id' => $pessoa->id, 'ator_id' => $pessoa->id,
        'texto_mascarado' => 'meu pedido com [CPF]']);

    return $c;
}

it('a anonimizacao LGPD apaga conversas, mensagens e pedidos do assistente do titular', function () {
    $titular = User::factory()->create();
    $outra = User::factory()->create();
    $c = finaisConversaComRastro($titular);
    $deOutra = finaisConversaComRastro($outra);

    app(LimpezaLgpdAnalista::class)->anonimizar($titular);

    expect(AssistenteConversa::where('ator_id', $titular->id)->count())->toBe(0)
        ->and(AssistenteMensagem::where('conversa_id', $c->id)->count())->toBe(0)
        ->and(AssistentePedido::where('ator_id', $titular->id)->count())->toBe(0)
        ->and(AssistenteConversa::where('ator_id', $outra->id)->count())->toBe(1)
        ->and(AssistenteMensagem::where('conversa_id', $deOutra->id)->count())->toBe(1)
        ->and(AssistentePedido::where('ator_id', $outra->id)->count())->toBe(1);
});

it('a exportacao do titular inclui conversas e pedidos do assistente', function () {
    $titular = User::factory()->create();
    finaisConversaComRastro($titular);
    finaisConversaComRastro(User::factory()->create());

    $dados = app(LimpezaLgpdAnalista::class)->exportar($titular);

    expect($dados['assistente'])->toHaveCount(1)
        ->and($dados['assistente'][0]['mensagens'][0]['texto'])->toBe('meu pedido com 529.982.247-25')
        ->and($dados['pedidos_assistente'])->toHaveCount(1)
        ->and($dados['pedidos_assistente'][0]['texto'])->toBe('meu pedido com [CPF]');
});

// 5 -----------------------------------------------------------------------------------------------

it('o timeout da chamada nunca passa do que resta do orcamento do turno', function () {
    $orc = new OrcamentoTurno(3, 90, 4);
    expect($orc->timeoutDaChamada(240))->toBeLessThanOrEqual(90)->toBeGreaterThan(80)
        ->and($orc->timeoutDaChamada(30))->toBe(30);

    $curto = new OrcamentoTurno(3, 5, 4);
    expect($curto->timeoutDaChamada(240))->toBeLessThanOrEqual(5);

    $esgotado = new OrcamentoTurno(3, 0, 4);
    expect($esgotado->timeoutDaChamada(240))->toBe(1);
});

it('o timeout do job deriva do orcamento do turno mais a margem', function () {
    config(['assistente.segundos_max' => 100]);
    expect((new ProcessarTurnoAssistenteJob(1, 1, 't', 'x'))->timeout)->toBe(160);
});

// 6 -----------------------------------------------------------------------------------------------

it('a rota de mensagem nao tem throttle nem lock de sessao; confirmar e reiniciar mantem o lock', function () {
    $mw = fn (string $n) => Route::getRoutes()->getByName($n)->gatherMiddleware();
    expect(collect($mw('app.assistente.mensagem'))->filter(fn ($m) => is_string($m) && str_contains($m, 'throttle')))->toBeEmpty()
        ->and(Route::getRoutes()->getByName('app.assistente.mensagem')->locksFor())->toBeNull()
        ->and(Route::getRoutes()->getByName('app.assistente.confirmar')->locksFor())->not->toBeNull()
        ->and(Route::getRoutes()->getByName('app.assistente.reiniciar')->locksFor())->not->toBeNull();
});

// 7 -----------------------------------------------------------------------------------------------

it('failed() grava o parcial como mensagem incompleta e fecha o canal', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $canal = new CanalTurno($conversa->id, 'morto-1');
    $canal->anexarTexto('comecei a responder');

    (new ProcessarTurnoAssistenteJob($conversa->id, 1, 'morto-1', 'pergunta'))->failed(new RuntimeException('timeout'));

    $msgs = AssistenteMensagem::where('conversa_id', $conversa->id)->orderBy('id')->get();
    expect($msgs->pluck('papel')->all())->toBe(['usuario', 'assistente'])
        ->and($msgs[1]->texto)->toBe('comecei a responder')->and($msgs[1]->incompleta)->toBeTrue()
        ->and($canal->ler(0)['encerrado'])->toBeTrue()->and($canal->ler(0)['erro'])->not->toBeNull();
});

it('failed() nao duplica nada quando o canal ja foi encerrado', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $canal = new CanalTurno($conversa->id, 'ok-1');
    $canal->encerrar(['mensagem' => 'feito', 'resultados' => []]);

    (new ProcessarTurnoAssistenteJob($conversa->id, 1, 'ok-1', 'pergunta'))->failed(new RuntimeException('x'));

    expect(AssistenteMensagem::where('conversa_id', $conversa->id)->count())->toBe(0);
});

// 8 -----------------------------------------------------------------------------------------------

it('o token de confirmacao nao e persistido no historico', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $resultados = [['ferramenta' => 'calcular_custo', 'resultado' => ['tipo' => 'calculo_custo', 'confirmacao' => str_repeat('a', 48), 'dados' => ['x' => 1]]]];

    $m = app(HistoricoConversa::class)->registrarAssistente($conversa, 'prévia', $resultados);

    expect(json_encode($m->fresh()->payload))->not->toContain(str_repeat('a', 48))
        ->and($m->fresh()->payload[0]['resultado']['dados'])->toBe(['x' => 1]);
    expect($resultados[0]['resultado']['confirmacao'])->toBe(str_repeat('a', 48)); // o turno vivo ainda a entrega
});

// 9 -----------------------------------------------------------------------------------------------

it('QueryException no turno loga so a classe, sem o SQL com o texto digitado', function () {
    Log::spy();
    Http::fake(['*/responses' => fn () => throw new QueryException('pgsql', 'insert into assistente_mensagens (texto) values (?)', ['529.982.247-25 dado do cliente'], new Exception('falhou 529.982.247-25'))]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 'qe-1', 'oi');

    Log::shouldHaveReceived('error')->withArgs(fn ($msg, $ctx) => $msg === 'Assistente IA: turno falhou'
        && $ctx['classe'] === QueryException::class && ! str_contains(json_encode($ctx), '529.982'))->once();
});
