<?php

use App\Models\User;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

$requisicaoDoAtor = function (): Request {
    $user = User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('turno-resiliente-test');
    $session->start();
    $session->forget('assistente');
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
};

$chamada = fn (string $id, string $nome = 'contexto_conta') => [
    'type' => 'function_call', 'call_id' => $id, 'name' => $nome, 'arguments' => '{}',
];

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key',
        'services.openai.base_url' => 'https://api.openai.com/v1',
        'services.openai.tentativas' => 2, 'services.openai.timeout' => 240]);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
});

it('usa timeout e tentativas do config do provedor', function () use ($requisicaoDoAtor) {
    Http::fake([
        '*/responses' => Http::sequence()
            ->push(['status' => 'incomplete'], 500)
            ->push(['status' => 'completed', 'output' => [
                ['content' => [['type' => 'output_text', 'text' => 'pronto']]],
            ]], 200),
    ]);

    $resposta = app(ConversaAssistente::class)->responder($requisicaoDoAtor(), 'resume meu acervo');

    expect($resposta['mensagem'])->toBe('pronto');
    Http::assertSentCount(2);
});

it('executa duas ferramentas de leitura na mesma resposta', function () use ($requisicaoDoAtor, $chamada) {
    Http::fake([
        '*/responses' => Http::sequence()
            ->push(['status' => 'completed', 'output' => [$chamada('c1'), $chamada('c2')]], 200)
            ->push(['status' => 'completed', 'output' => [
                ['content' => [['type' => 'output_text', 'text' => 'feito']]],
            ]], 200),
    ]);

    $resposta = app(ConversaAssistente::class)->responder($requisicaoDoAtor(), 'resume meu acervo');

    expect($resposta['mensagem'])->toBe('feito')
        ->and($resposta['resultados'])->toHaveCount(2);
    Http::assertSent(function ($req) {
        $input = $req['input'] ?? [];
        $saidas = array_values(array_filter($input, fn ($i) => ($i['type'] ?? '') === 'function_call_output'));

        return count($saidas) === 2 && $saidas[0]['call_id'] === 'c1' && $saidas[1]['call_id'] === 'c2';
    });
});

it('encerra pelo orcamento sem abortar o turno', function () use ($requisicaoDoAtor, $chamada) {
    Http::fake([
        '*/responses' => Http::response(['status' => 'completed', 'output' => [$chamada('a'), $chamada('b')]], 200),
    ]);

    $resposta = app(ConversaAssistente::class)->responder($requisicaoDoAtor(), 'resume meu acervo');

    expect($resposta['mensagem'])->toContain('Confira os resultados')
        ->and($resposta)->not->toHaveKey('erro')
        ->and($resposta['resultados'])->toHaveCount(4);
});
