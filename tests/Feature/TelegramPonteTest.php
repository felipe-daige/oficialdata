<?php

use App\Jobs\EnviarPeloTelegramJob;
use App\Services\Telegram\PonteClient;
use App\Services\Telegram\PonteIndisponivel;
use Illuminate\Contracts\Queue\Job as JobContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.ponte.base_url', 'http://telegram:3100');
    config()->set('telegram.ponte.token', 'ponte-teste');
    config()->set('telegram.ponte.peers', ['@Skynet07Robot']);
    config()->set('telegram.ponte.peer_padrao', '@Skynet07Robot');
});

it('não chama a ponte quando ela está desligada', function () {
    Http::fake();
    config()->set('telegram.ponte.ativa', false);

    expect(fn () => (new PonteClient)->enviar('oi'))
        ->toThrow(PonteIndisponivel::class);

    Http::assertNothingSent();
});

// A segunda lista branca. Uma trava só está a uma linha de distância de um acidente — e aqui o
// acidente custa a conta, não a requisição.
it('barra peer fora da lista antes de tocar a rede', function () {
    Http::fake();

    expect(fn () => (new PonteClient)->enviar('oi', '@qualquer_outro'))
        ->toThrow(PonteIndisponivel::class);

    Http::assertNothingSent();
});

it('envia com o token e o peer padrão', function () {
    Http::fake(['telegram:3100/*' => Http::response(['id' => 7, 'enviado_em' => '2026-08-26T00:00:00Z'])]);

    expect((new PonteClient)->enviar('/status')['id'])->toBe(7);

    Http::assertSent(fn ($r) => $r->url() === 'http://telegram:3100/enviar'
        && $r->hasHeader('Authorization', 'Bearer ponte-teste')
        && $r['para'] === '@Skynet07Robot'
        && $r['texto'] === '/status');
});

it('silêncio do peer não é erro', function () {
    Http::fake(['telegram:3100/*' => Http::response(['enviada' => ['id' => 1], 'respostas' => [], 'respondeu' => false])]);

    expect((new PonteClient)->perguntar('/status')['respondeu'])->toBeFalse();
});

// 🔴 A distinção que evita mensagem repetida: recusa no PORTÃO garante que nada saiu.
it('classifica recusa de ritmo como retentável e de comportamento como não', function () {
    expect((new PonteIndisponivel('EM_PAUSA', 'x', ['segundos_restantes' => 120]))->retentavel())->toBeTrue()
        ->and((new PonteIndisponivel('TETO_ATINGIDO', 'x'))->retentavel())->toBeTrue()
        ->and((new PonteIndisponivel('CONGELADA', 'x'))->retentavel())->toBeFalse()
        ->and((new PonteIndisponivel('SESSAO_INVALIDA', 'x'))->retentavel())->toBeFalse()
        ->and((new PonteIndisponivel('PEER_NAO_PERMITIDO', 'x'))->retentavel())->toBeFalse();
});

it('obedece ao prazo que o servidor do Telegram informou', function () {
    expect((new PonteIndisponivel('EM_PAUSA', 'x', ['segundos_restantes' => 143]))->esperarSegundos())->toBe(143)
        ->and((new PonteIndisponivel('FLOOD_WAIT', 'x', ['segundos' => 600]))->esperarSegundos())->toBe(600);
});

it('o job devolve à fila com o prazo do servidor, sem perder a mensagem', function () {
    Http::fake(['telegram:3100/*' => Http::response(
        ['erro' => 'EM_PAUSA', 'mensagem' => 'em pausa', 'segundos_restantes' => 90], 429,
    )]);

    $fila = Mockery::mock(JobContract::class);
    $fila->shouldReceive('attempts')->andReturn(1);
    // Nada saiu do portão, então a mensagem NÃO se perde: volta para a fila com o prazo do servidor.
    $fila->shouldReceive('release')->once()->with(90);
    $fila->shouldNotReceive('fail');

    (new EnviarPeloTelegramJob('/status'))->setJob($fila)->handle(new PonteClient);

    Http::assertSentCount(1);
});

it('o job desiste quando a recusa é de comportamento', function () {
    Http::fake(['telegram:3100/*' => Http::response(['erro' => 'CONGELADA', 'mensagem' => 'PEER_FLOOD'], 423)]);

    $fila = Mockery::mock(JobContract::class);
    $fila->shouldReceive('attempts')->andReturn(1);
    // 🔴 Insistir no PEER_FLOOD é justamente o que transforma limitação em banimento.
    $fila->shouldNotReceive('release');
    $fila->shouldReceive('fail')->once();

    (new EnviarPeloTelegramJob('/status'))->setJob($fila)->handle(new PonteClient);

    Http::assertSentCount(1);
});

// 🔴 A ponte que quebrou pode ter quebrado DEPOIS de entregar ao MTProto. Só o código que ela
// mesma escolheu escrever prova que nada saiu; `HTTP_*` é erro de transporte e não prova nada.
it('erro de transporte da ponte não é retentável', function () {
    expect((new PonteIndisponivel('HTTP_502', 'x'))->retentavel())->toBeFalse()
        ->and((new PonteIndisponivel('HTTP_500', 'x'))->retentavel())->toBeFalse();
});

it('o job desiste quando a falha é DURANTE o envio', function () {
    // Timeout e queda de rede sobem como `ConnectionException`, não como `PonteIndisponivel`: a
    // mensagem pode ter sido entregue e só a resposta ter se perdido. Retentar duplicaria.
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));

    $fila = Mockery::mock(JobContract::class);
    $fila->shouldReceive('attempts')->andReturn(1);
    $fila->shouldNotReceive('release');
    $fila->shouldReceive('fail')->once();

    (new EnviarPeloTelegramJob('/status'))->setJob($fila)->handle(new PonteClient);
});

it('o job entra na fila telegram, que o worker consome', function () {
    expect((new EnviarPeloTelegramJob('oi'))->queue)->toBe('telegram');
});
