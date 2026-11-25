<?php

use App\Models\AssistenteConversa;
use App\Models\AssistenteMensagem;
use App\Models\User;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\HistoricoConversa;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function historicoAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function historicoRequest(User $user): Request
{
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('historico-conversa-test');
    $session->start();
    $session->forget('assistente');
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function historicoTexto(string $texto): array
{
    return ['status' => 'completed', 'output' => [['content' => [['type' => 'output_text', 'text' => $texto]]]]];
}

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1']);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
});

it('mantem a conversa do ator fora do alcance de outro ator da mesma conta', function () {
    $ator = historicoAtor();
    $outro = User::factory()->create();
    $alheia = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $outro->id]);

    $this->actingAs($ator)
        ->postJson('/app/assistente/mensagem', ['mensagem' => 'oi', 'conversa_id' => $alheia->id])
        ->assertForbidden();

    expect(fn () => app(HistoricoConversa::class)->abrir($ator, $alheia->id))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(AssistenteConversa::doAtor($ator->id)->whereKey($alheia->id)->exists())->toBeFalse();
    Http::assertNothingSent();
});

it('abre conversa nova, retoma a aberta e abre outra depois de encerrar', function () {
    $ator = historicoAtor();
    $h = app(HistoricoConversa::class);
    $a = $h->abrir($ator);
    expect($a->ator_id)->toBe($ator->id)->and($a->user_id)->toBe($ator->id)
        ->and($h->abrir($ator)->id)->toBe($a->id)
        ->and($h->abrir($ator, $a->id)->id)->toBe($a->id);
    $h->encerrar($a);
    expect($a->fresh()->encerrada_em)->not->toBeNull()
        ->and($h->abrir($ator)->id)->not->toBe($a->id);
});

it('reconstroi o historico do banco e nao da sessao', function () {
    $ator = historicoAtor();
    $h = app(HistoricoConversa::class);
    $c = $h->abrir($ator);
    $h->registrarUsuario($c, 'quantos processos tenho?');
    $h->registrarAssistente($c, 'Você tem 3.', [['ferramenta' => 'contexto_conta', 'resultado' => ['n' => 3]]]);

    $request = historicoRequest($ator); // sessão limpa
    expect($request->session()->has('assistente.historico'))->toBeFalse()
        ->and($h->paraModelo($c))->toBe([
            ['role' => 'user', 'content' => 'quantos processos tenho?'],
            ['role' => 'assistant', 'content' => 'Você tem 3.'],
        ])
        ->and(AssistenteMensagem::where('conversa_id', $c->id)->where('papel', 'assistente')->first()->payload)
        ->toEqual([['ferramenta' => 'contexto_conta', 'resultado' => ['n' => 3]]]);
});

it('corta o historico por tamanho preservando pares completos', function () {
    $ator = historicoAtor();
    $h = app(HistoricoConversa::class);
    $c = $h->abrir($ator);
    foreach (range(1, 40) as $i) {
        $h->registrarUsuario($c, "pergunta $i ".str_repeat('x', 900));
        $h->registrarAssistente($c, "resposta $i ".str_repeat('y', 900), []);
    }
    $h->registrarUsuario($c, 'pergunta pendente sem resposta');

    $modelo = $h->paraModelo($c);

    expect(count($modelo))->toBeLessThanOrEqual(28)->and(count($modelo) % 2)->toBe(0)
        ->and(strlen(json_encode($modelo)))->toBeLessThanOrEqual(35000)
        ->and($modelo[0]['role'])->toBe('user')
        ->and(end($modelo)['content'])->toStartWith('resposta 40');
    foreach (array_chunk($modelo, 2) as [$u, $a]) {
        expect($u['role'])->toBe('user')->and($a['role'])->toBe('assistant');
    }
});

it('grava o turno no banco, nao na sessao, e a mensagem seguinte enxerga o contexto', function () {
    Http::fake(['*/responses' => Http::sequence()->push(historicoTexto('primeira'))->push(historicoTexto('segunda'))]);
    $request = historicoRequest(historicoAtor());

    app(ConversaAssistente::class)->responder($request, 'pergunta um');
    app(ConversaAssistente::class)->responder($request, 'pergunta dois');

    expect($request->session()->has('assistente.historico'))->toBeFalse();
    $c = AssistenteConversa::doAtor(1)->latest('id')->first();
    expect(AssistenteMensagem::where('conversa_id', $c->id)->orderBy('id')->pluck('texto')->all())
        ->toBe(['pergunta um', 'primeira', 'pergunta dois', 'segunda']);
    $enviados = collect(Http::recorded())->map(fn ($p) => $p[0]->data()['input'])->all();
    expect($enviados[1])->toBe([
        ['role' => 'user', 'content' => 'pergunta um'], ['role' => 'assistant', 'content' => 'primeira'],
        ['role' => 'user', 'content' => 'pergunta dois'],
    ]);
});

it('salva o turno quando o orcamento acaba e a proxima mensagem mantem o contexto', function () {
    config(['assistente.rodadas_max' => 2]);
    $chamada = ['type' => 'function_call', 'call_id' => 'c1', 'name' => 'contexto_conta', 'arguments' => '{}'];
    Http::fake(['*/responses' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [$chamada]])
        ->push(['status' => 'completed', 'output' => [$chamada]]) // rodada final: não deveria pedir ferramenta
        ->push(historicoTexto('depois')),
    ]);
    $request = historicoRequest(historicoAtor());

    $r = app(ConversaAssistente::class)->responder($request, 'faça algo');
    expect($r['resultados'])->not->toBeEmpty();
    $c = AssistenteConversa::doAtor(1)->latest('id')->first();
    $msgs = AssistenteMensagem::where('conversa_id', $c->id)->orderBy('id')->get();
    expect($msgs->pluck('papel')->all())->toBe(['usuario', 'assistente'])
        ->and($msgs[1]->incompleta)->toBeTrue()
        ->and($msgs[1]->texto)->toBe($r['mensagem']);

    app(ConversaAssistente::class)->responder($request, 'e agora?');
    $input = collect(Http::recorded())->last()[0]->data()['input'];
    expect($input[0])->toBe(['role' => 'user', 'content' => 'faça algo'])
        ->and($input[1]['role'])->toBe('assistant');
});

it('abrir a tela de novo retoma a conversa e o que o modelo recebe e o que a tela mostra', function () {
    Http::fake(['*/responses' => Http::sequence()->push(historicoTexto('um'))->push(historicoTexto('dois'))]);
    $ator = historicoAtor();

    $this->actingAs($ator)->get('/app/assistente')->assertOk();
    $this->postJson('/app/assistente/mensagem', ['mensagem' => 'primeira visita'])->assertOk();
    $this->get('/app/assistente')->assertOk()->assertSee('primeira visita', false);
    $this->postJson('/app/assistente/mensagem', ['mensagem' => 'segunda visita'])->assertOk();

    $input = collect(Http::recorded())->last()[0]->data()['input'];
    expect($input)->toBe([['role' => 'user', 'content' => 'primeira visita'], ['role' => 'assistant', 'content' => 'um'], ['role' => 'user', 'content' => 'segunda visita']]);
    expect(AssistenteConversa::doAtor(1)->whereNull('encerrada_em')->count())->toBe(1);
});

it('esconde conversa arquivada do escopo e preserva as mensagens', function () {
    $ator = historicoAtor();
    $c = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Arquivada']);
    $c->mensagens()->create(['papel' => 'usuario', 'texto' => 'oi']);
    $c->update(['arquivada_em' => now()]);

    expect(AssistenteConversa::doAtor($ator->id)->naoArquivada()->pluck('id')->all())->not->toContain($c->id)
        ->and($c->fresh()->arquivada_em)->not->toBeNull()
        ->and($c->mensagens()->count())->toBe(1);
});

it('nomeia a conversa com a primeira frase, uma vez so', function () {
    Queue::fake();
    $ator = historicoAtor();

    $primeiro = $this->actingAs($ator)->postJson('/app/assistente/mensagem', [
        'mensagem' => 'Olha minha pasta e vê se algum processo se movimentou nos últimos 7 dias.',
    ])->assertOk();
    // Com a fila falsa o turno nunca termina; fechá-lo libera a conversa (um turno por conversa, 409).
    app(\App\Services\Assistente\PoliticaUso::class)->fecharTurno($primeiro->json('turno_id'));

    $c = AssistenteConversa::doAtor($ator->id)->latest('id')->first();
    expect($c->titulo)->toBe('Olha minha pasta e vê se algum processo se movimentou nos…');

    $this->actingAs($ator)->postJson('/app/assistente/mensagem', [
        'mensagem' => 'Outro pedido completamente diferente.', 'conversa_id' => $c->id,
    ])->assertOk();

    expect($c->fresh()->titulo)->toBe('Olha minha pasta e vê se algum processo se movimentou nos…');
});

it('corta titulo multibyte sem quebrar caractere', function () {
    $titulo = app(HistoricoConversa::class)->tituloDe(str_repeat('ção ', 30));

    expect(mb_strlen($titulo))->toBeLessThanOrEqual(61)
        ->and(mb_check_encoding($titulo, 'UTF-8'))->toBeTrue()
        ->and($titulo)->toEndWith('…');
});

it('nao enfeita titulo curto com elipse', function () {
    expect(app(HistoricoConversa::class)->tituloDe('  Resumo   do acervo '))->toBe('Resumo do acervo');
});

it('retoma a conversa de atividade mais recente, nao a mais nova por id', function () {
    $ator = historicoAtor();
    // Tres conversas de proposito: a vencedora nao tem nem o menor nem o maior id, entao nem `orderBy('id')`
    // nem `latest('id')` acertam por acidente - so a ordem por atividade.
    $primeira = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Primeira por id']);
    $ativa = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Ativa']);
    $ultima = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Ultima por id']);
    AssistenteConversa::whereKey($primeira->id)->update(['updated_at' => now()->subDays(2)]);
    AssistenteConversa::whereKey($ultima->id)->update(['updated_at' => now()->subHour()]);
    AssistenteConversa::whereKey($ativa->id)->update(['updated_at' => now()]);

    expect(app(HistoricoConversa::class)->abrir($ator)->id)->toBe($ativa->id);
});

it('abre conversa encerrada por id e nega a arquivada', function () {
    $ator = historicoAtor();
    $encerrada = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Encerrada', 'encerrada_em' => now()]);
    $arquivada = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Arquivada', 'arquivada_em' => now()]);
    $historico = app(HistoricoConversa::class);

    expect($historico->abrir($ator, $encerrada->id)->id)->toBe($encerrada->id);
    expect(fn () => $historico->abrir($ator, $arquivada->id))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('nao retoma sozinha a conversa arquivada', function () {
    $ator = historicoAtor();
    $arquivada = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Arquivada', 'arquivada_em' => now()]);

    expect(app(HistoricoConversa::class)->abrir($ator)->id)->not->toBe($arquivada->id);
});

it('mensagem em conversa encerrada a reabre E o turno enfileirado chega ao fim', function () {
    $ator = historicoAtor();
    $c = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Velha', 'encerrada_em' => now()]);
    Http::fake(['api.openai.com/*' => Http::response(historicoTexto('Voltei a esta conversa.'), 200)]);

    $r = $this->actingAs($ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'volta aqui', 'conversa_id' => $c->id])
        ->assertOk()->assertJsonPath('conversa_id', $c->id);

    expect($c->fresh()->encerrada_em)->toBeNull();

    // 🔴 O job roda DE VERDADE: ele e o `failed` e o stream rebuscam a conversa com `whereNull('encerrada_em')`.
    // Se a limpeza sair do controller para depois do dispatch, o turno morre em silêncio com a mensagem do dia
    // já gasta — e um teste com `Queue::fake()` continuaria verde.
    (new App\Jobs\ProcessarTurnoAssistenteJob($c->id, $ator->id, $r->json('turno_id'), 'volta aqui'))
        ->handle(app(ConversaAssistente::class), app(HistoricoConversa::class));

    expect($c->mensagens()->where('papel', 'assistente')->latest('id')->first()?->texto)->toBe('Voltei a esta conversa.');
});

it('toca updated_at da conversa ao registrar mensagem', function () {
    $ator = historicoAtor();
    $c = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'Parada']);
    AssistenteConversa::whereKey($c->id)->update(['updated_at' => now()->subDay()]);
    $historico = app(HistoricoConversa::class);

    $historico->registrarUsuario($c->fresh(), 'oi');
    expect($c->fresh()->updated_at->isToday())->toBeTrue();

    AssistenteConversa::whereKey($c->id)->update(['updated_at' => now()->subDay()]);
    $historico->registrarAssistente($c->fresh(), 'resposta', []);
    expect($c->fresh()->updated_at->isToday())->toBeTrue();
});

it('conversa reaberta não pinta de novo os cartões que a consulta pronta tornou redundantes', function () {
    // O payload guarda tudo o que o modelo leu (o painel admin e o "já na tela" usam); a TELA filtra igual
    // ao turno ao vivo, senão recarregar a página devolvia a cesta do catálogo ao lado da consulta pronta.
    $ator = historicoAtor();
    $c = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => 'CNDT']);
    $c->mensagens()->create(['papel' => 'usuario', 'texto' => 'Quero consultar a CNDT do Felipe Daige']);
    $c->mensagens()->create(['papel' => 'assistente', 'texto' => 'Confira o cartão.', 'payload' => [
        ['ferramenta' => 'buscar_alvo', 'resultado' => ['tipo' => 'alvos', 'alvos' => []]],
        ['ferramenta' => 'catalogo_fontes', 'resultado' => ['tipo' => 'catalogo_fontes', 'grupo' => 'fiscal', 'fontes' => []]],
        ['ferramenta' => 'preparar_consulta', 'resultado' => ['tipo' => 'cesta_consulta', 'estado' => 'pronta']],
    ]]);

    $itens = $this->actingAs($ator)->getJson('/app/assistente/conversas/'.$c->id.'/mensagens?antes_de=999999999')
        ->assertOk()->json('itens');

    expect(array_column($itens[1]['resultados'], 'ferramenta'))->toBe(['preparar_consulta'])
        ->and(count($c->mensagens()->where('papel', 'assistente')->first()->payload))->toBe(3);
});
