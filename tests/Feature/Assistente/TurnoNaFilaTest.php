<?php

use App\Jobs\ProcessarTurnoAssistenteJob;
use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Assistente\CanalTurno;
use App\Services\Assistente\ContextoTurno;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function turnoAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function turnoTexto(string $texto, array $extra = []): array
{
    return ['status' => 'completed', 'output' => [...$extra, ['content' => [['type' => 'output_text', 'text' => $texto]]]]];
}

function turnoDados(): array
{
    return ['titulo' => 'Custo piloto', 'duracao_meses' => 3, 'dias_uteis_mes' => 21, 'semanas_mes' => 4.33,
        'itens' => [['categoria' => 'judicial', 'descricao' => 'Custas', 'tipo' => 'avulso',
            'quantidade' => 2, 'valor_unit_cents' => 15000, 'reembolsavel' => true]]];
}

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1', 'services.openai.tentativas' => 1]);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    $this->ator = turnoAtor();
});

it('despacha o turno na fila assistente e devolve o turno_id', function () {
    Queue::fake();
    $r = $this->actingAs($this->ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'oi']);

    $r->assertOk()->assertJsonStructure(['conversa_id', 'turno_id']);
    Queue::assertPushedOn('assistente', ProcessarTurnoAssistenteJob::class, fn ($j) => $j->mensagem === 'oi'
        && $j->turnoId === $r->json('turno_id') && $j->conversaId === $r->json('conversa_id'));
    Http::assertNothingSent();
});

it('roda o turno no job, alimenta o canal e grava a resposta', function () {
    Http::fake(['*/responses' => Http::response(turnoTexto('tudo certo'))]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't1', 'oi');

    $canal = new CanalTurno($conversa->id, 't1');
    $lido = $canal->ler(0);
    expect($lido['texto'])->toBe('tudo certo')->and($lido['encerrado'])->toBeTrue()->and($lido['erro'])->toBeNull()
        ->and($canal->ler($lido['offset'])['texto'])->toBe('')
        ->and($canal->resultado()['mensagem'])->toBe('tudo certo')
        ->and(AssistenteMensagem::where('conversa_id', $conversa->id)->orderBy('id')->pluck('papel')->all())->toBe(['usuario', 'assistente']);
});

it('le o canal por offset sem repetir o que ja foi entregue', function () {
    $canal = new CanalTurno(7, 'abc');
    $canal->anexarTexto('olá ');
    $canal->registrarEtapa(['ferramenta' => 'contexto_conta', 'status' => 'ok']);
    $primeira = $canal->ler(0);
    $canal->anexarTexto('mundo');
    $segunda = $canal->ler($primeira['offset']);

    expect($primeira['texto'])->toBe('olá ')->and($primeira['etapas'])->toHaveCount(1)
        ->and($segunda['texto'])->toBe('mundo')->and($segunda['encerrado'])->toBeFalse();
    $canal->falhar('caiu');
    expect($canal->ler(0)['erro'])->toBe('caiu')->and($canal->ler(0)['encerrado'])->toBeTrue();
});

it('preserva o texto parcial quando o provedor cai no meio', function () {
    $chamada = ['type' => 'function_call', 'call_id' => 'c1', 'name' => 'contexto_conta', 'arguments' => '{}'];
    Http::fake(['*/responses' => Http::sequence()
        ->push(turnoTexto('comecei', [$chamada]))
        ->pushFailedConnection(),
    ]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't2', 'resuma');

    $canal = new CanalTurno($conversa->id, 't2');
    expect($canal->ler(0)['texto'])->toContain('comecei')
        ->and($canal->ler(0)['etapas'][0]['ferramenta'])->toBe('contexto_conta');
    expect(AssistenteMensagem::where('conversa_id', $conversa->id)->latest('id')->first()->incompleta)->toBeTrue();
});

it('registra o turno incompleto e o erro quando o provedor cai sem nada para mostrar', function () {
    Http::fake(['*/responses' => Http::sequence()->pushFailedConnection()]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't3', 'oi');

    $lido = (new CanalTurno($conversa->id, 't3'))->ler(0);
    expect($lido['encerrado'])->toBeTrue()->and($lido['erro'])->not->toBeNull();
    $msgs = AssistenteMensagem::where('conversa_id', $conversa->id)->orderBy('id')->get();
    expect($msgs->pluck('papel')->all())->toBe(['usuario', 'assistente'])->and($msgs[1]->incompleta)->toBeTrue();
});

it('nao cobra nada quando o turno falha', function () {
    Http::fake(['*/responses' => Http::sequence()->pushFailedConnection()]);
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $antes = SaldoTransacao::count();

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't4', 'oi');

    expect(SaldoTransacao::count())->toBe($antes);
});

it('recusa no job quem nao e o ator do piloto', function () {
    config(['assistente.aberto_para_todos' => false]); // semântica do piloto (antes da abertura de 21/11/2026)
    Http::fake(['*/responses' => Http::response(turnoTexto('nao deveria'))]);
    $outro = User::factory()->create();
    $conversa = AssistenteConversa::create(['user_id' => $outro->id, 'ator_id' => $outro->id]);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, $outro->id, 't5', 'oi');

    expect((new CanalTurno($conversa->id, 't5'))->ler(0)['erro'])->not->toBeNull();
    Http::assertNothingSent();
});

it('previa criada no job so e confirmavel na conversa que a gerou', function () {
    $chamada = ['type' => 'function_call', 'call_id' => 'c1', 'name' => 'calcular_custo', 'arguments' => json_encode(['dados_json' => json_encode(turnoDados())])];
    Http::fake(['*/responses' => Http::sequence()->push(['status' => 'completed', 'output' => [$chamada]])->push(turnoTexto('prévia pronta'))]);
    $historico = app(HistoricoConversa::class);
    $conversa = $historico->abrir($this->ator);

    ProcessarTurnoAssistenteJob::dispatchSync($conversa->id, 1, 't6', 'calcule');

    $token = (new CanalTurno($conversa->id, 't6'))->resultado()['resultados'][0]['resultado']['confirmacao'];
    $ferramentas = app(FerramentasAssistente::class);
    $req = fn () => tap(Request::create('/app/assistente/confirmar', 'POST'), fn ($r) => $r->setUserResolver(fn () => turnoAtor()));

    // Outra conversa do mesmo ator (a primeira é encerrada): o token não vale lá.
    $historico->encerrar($conversa);
    $outra = $historico->abrir($this->ator);
    expect($outra->id)->not->toBe($conversa->id)
        ->and(fn () => $ferramentas->confirmar($req(), $token))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    // Pedir expressamente a conversa original encerrada também é recusado, e o token segue intacto para ela.
    expect(fn () => $ferramentas->confirmar($req(), $token, $conversa->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $conversa->update(['encerrada_em' => null]);
    expect($ferramentas->confirmar($req(), $token, $conversa->id))->toHaveKey('mensagem')
        ->and(fn () => $ferramentas->confirmar($req(), $token, $conversa->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('nonce diferente na mesma conversa tambem invalida o token', function () {
    $conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $ctx = new ContextoTurno($this->ator, $this->ator, $conversa);
    $ferramentas = app(FerramentasAssistente::class);
    $token = $ferramentas->executar('calcular_custo', ['dados_json' => json_encode(turnoDados())], $ctx)['confirmacao'];
    $req = tap(Request::create('/app/assistente/confirmar', 'POST'), fn ($r) => $r->setUserResolver(fn () => turnoAtor()));

    $conversa->update(['nonce' => 'rotacionado']);

    expect(fn () => $ferramentas->confirmar($req, $token))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('o payload do job nao carrega nada da sessao', function () {
    $campos = array_map(fn ($p) => $p->getName(), (new ReflectionClass(ProcessarTurnoAssistenteJob::class))->getConstructor()->getParameters());

    expect($campos)->toBe(['conversaId', 'atorId', 'turnoId', 'mensagem']);
});

it('barra no controller, sem enfileirar, quando o limite diario ja foi gasto', function () {
    Queue::fake();
    $limite = PoliticaUso::chaveMensagens(1);
    foreach (range(1, 40) as $_) {
        RateLimiter::hit($limite, 86400);
    }

    $this->actingAs($this->ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'oi'])->assertStatus(429);

    Queue::assertNothingPushed();
});

it('barra no controller, sem enfileirar, quando falta a credencial', function () {
    Queue::fake();
    config(['services.openai.key' => '']);

    $this->actingAs($this->ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'oi'])->assertStatus(503);

    Queue::assertNothingPushed();
});
