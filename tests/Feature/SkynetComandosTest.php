<?php

use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte;
use App\Services\Consultas\Providers\SkynetProvider;
use App\Services\Telegram\PonteIndisponivel;
use App\Services\Telegram\SkynetService;
use App\Support\Telegram\ComandoSkynet;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('telegram.ponte.ativa', true);
    config()->set('telegram.ponte.base_url', 'http://telegram:3100');
    config()->set('telegram.ponte.token', 'ponte-teste');
    config()->set('telegram.ponte.peers', ['@Skynet07Robot']);
    config()->set('telegram.ponte.peer_padrao', '@Skynet07Robot');
    config()->set('telegram.skynet.comandos', array_fill_keys(
        array_column(ComandoSkynet::cases(), 'value'),
        true,
    ));
});

// `/cpf3` não é `/cpf`. A grafia mora num lugar só justamente para não ser decorada errado.
it('cada comando tem a grafia exata', function () {
    expect(ComandoSkynet::Cpf->comando())->toBe('/cpf3')
        ->and(ComandoSkynet::Cnpj->comando())->toBe('/cnpj')
        ->and(ComandoSkynet::Email->comando())->toBe('/email')
        ->and(ComandoSkynet::Placa->comando())->toBe('/placa')
        ->and(ComandoSkynet::Nome->comando())->toBe('/nome')
        ->and(ComandoSkynet::Telefone->comando())->toBe('/telefone');
});

// 🔴 O bot quer DDD + número tudo junto. Mandar formatado gasta consulta para receber "não achei".
it('normaliza telefone para DDD mais número, sem separador', function () {
    expect(ComandoSkynet::Telefone->normalizar('(67) 99984-4366'))->toBe('67999844366')
        ->and(ComandoSkynet::Telefone->normalizar('+55 67 99984 4366'))->toBe('67999844366')
        // 🔴 Fixo com o 55 do país tem 12 dígitos, não 13: só o 13 era tratado, e este era recusado
        // como "10 ou 11" tendo exatamente isso depois do prefixo.
        ->and(ComandoSkynet::Telefone->normalizar('+55 67 3333-4444'))->toBe('6733334444')
        ->and(ComandoSkynet::Telefone->normalizar('6733334444'))->toBe('6733334444')
        ->and(ComandoSkynet::Telefone->normalizar('9998'))->toBeNull();
});

// 🔴 CPF e celular têm os MESMOS 11 dígitos. `669.996.722-08` era normalizado como
// `(66) 99967-2208`, e a tela oferecia "descobrir de quem é este telefone" a quem tinha acabado de
// colar um documento — abrindo diligência de linha telefônica contra um CPF. Ponto e barra são
// pontuação de documento; ninguém escreve telefone com ponto.
it('recusa documento pontuado como telefone', function () {
    expect(ComandoSkynet::Telefone->normalizar('669.996.722-08'))->toBeNull()
        ->and(ComandoSkynet::Telefone->normalizar('11.222.333/0001-81'))->toBeNull()
        ->and(ComandoSkynet::Telefone->normalizar('123.456.789-09'))->toBeNull()
        // O hífen sozinho continua sendo separador de telefone.
        ->and(ComandoSkynet::Telefone->normalizar('(66) 99967-2208'))->toBe('66999672208');
});

it('aceita placa antiga e Mercosul, sempre em caixa alta', function () {
    expect(ComandoSkynet::Placa->normalizar('abc-1234'))->toBe('ABC1234')
        ->and(ComandoSkynet::Placa->normalizar('abc1d23'))->toBe('ABC1D23')
        ->and(ComandoSkynet::Placa->normalizar('AB1234'))->toBeNull();
});

it('exige nome completo, não primeiro nome', function () {
    expect(ComandoSkynet::Nome->normalizar('Felipe Daige'))->toBe('Felipe Daige')
        ->and(ComandoSkynet::Nome->normalizar('  Felipe   Daige  '))->toBe('Felipe Daige')
        ->and(ComandoSkynet::Nome->normalizar('Felipe'))->toBeNull();
});

it('recusa CPF inválido antes de gastar consulta', function () {
    Http::fake();

    expect(fn () => (new SkynetService(new App\Services\Telegram\PonteClient))
        ->consultar(ComandoSkynet::Cpf, '111.111.111-11', 'apuração patrimonial em execução'))
        ->toThrow(PonteIndisponivel::class);

    Http::assertNothingSent();
});

it('manda o comando com o argumento já normalizado', function () {
    Http::fake(['telegram:3100/*' => Http::response([
        'enviada' => ['id' => 1], 'respondeu' => true,
        'respostas' => [['id' => 2, 'texto' => 'Resultado…', 'minha' => false, 'em' => null, 'botoes' => []]],
    ])]);

    $r = (new SkynetService(new App\Services\Telegram\PonteClient))
        ->consultar(ComandoSkynet::Telefone, '(67) 99984-4366', 'localização de parte em execução');

    expect($r['texto'])->toBe('Resultado…');

    Http::assertSent(fn ($req) => $req['texto'] === '/telefone 67999844366');
});

it('lê o conteúdo de resposta grande entregue como arquivo txt', function () {
    Http::fake(['telegram:3100/*' => Http::response([
        'enviada' => ['id' => 1], 'respondeu' => true,
        'respostas' => [[
            'id' => 2,
            'texto' => 'Resultado em anexo',
            'arquivo' => ['nome' => 'resultado.txt', 'mime' => 'text/plain', 'conteudo' => "• RESULTADO: 1\n• NOME: PESSOA TESTE"],
            'minha' => false,
            'em' => null,
            'botoes' => [],
        ]],
    ])]);

    $r = (new SkynetService(new App\Services\Telegram\PonteClient))
        ->consultar(ComandoSkynet::Nome, 'Pessoa Teste', 'localização de parte em execução');

    expect($r['texto'])->toContain('Resultado em anexo')
        ->and($r['texto'])->toContain('• NOME: PESSOA TESTE');
});

// Buscar gente a partir de dado de gente é a operação que o safeguard existe para registrar.
it('comando de dado pessoal exige finalidade', function () {
    Http::fake();

    expect(fn () => (new SkynetService(new App\Services\Telegram\PonteClient))
        ->consultar(ComandoSkynet::Nome, 'Felipe Daige'))
        ->toThrow(PonteIndisponivel::class);

    Http::assertNothingSent();
});

it('CNPJ não exige finalidade: PJ não é titular de dado pessoal', function () {
    Http::fake(['telegram:3100/*' => Http::response(['respondeu' => false, 'respostas' => []])]);

    (new SkynetService(new App\Services\Telegram\PonteClient))
        ->consultar(ComandoSkynet::Cnpj, '00.000.000/0001-91');

    Http::assertSentCount(1);
});

it('comando desligado não sai do lugar', function () {
    Http::fake();
    config()->set('telegram.skynet.comandos.placa', false);

    expect(fn () => (new SkynetService(new App\Services\Telegram\PonteClient))
        ->consultar(ComandoSkynet::Placa, 'ABC1234', 'apuração de bens em execução'))
        ->toThrow(PonteIndisponivel::class);

    Http::assertNothingSent();
});

it('todos os comandos nascem desligados', function () {
    expect(collect(ComandoSkynet::cases())->every(
        fn ($c) => config("telegram.skynet.comandos.{$c->value}") !== null,
    ))->toBeTrue();
});

// 🔴 A origem é um bot atrás de uma conta de USUÁRIO no Telegram, e a mensagem é at-most-once: um
// silêncio pode ter consumido a consulta do plano de lá e perdido só a resposta. Sem o contrato, o
// `retry` entrava no auto-retry in-job e na fila de pendências, e a plataforma reenviava `/cpf3`
// sozinha — duplicando mensagem, que é o padrão de spam que custa a CONTA, não a mensagem.
it('a ficha investigativa não se reteste sozinha', function () {
    $fonte = new InvestigativaCpfFonte;

    expect($fonte)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($fonte->motivoSemReteste())->toContain('devolvido')
        ->and($fonte->slug())->toBe('/cpf3');
});

/** Resposta da ponte no formato que o `perguntar` devolve. */
function respostaDaPonte(string $texto): array
{
    return ['enviada' => ['id' => 1], 'respondeu' => true, 'respostas' => [['texto' => $texto]]];
}

// 🔴 `billable` decide o estorno. Texto fora do formato NÃO é "alvo sem ficha": é a origem falando
// outra coisa — limite de plano, sessão recusada, formato mudado. Cobrar isso grava negativa falsa
// num quadro que decide penhora, e o registro ainda faz o usuário achar que já perguntou.
it('resposta fora do formato não é cobrada nem vira nada consta', function () {
    Http::fake(['telegram:3100/*' => Http::response(
        respostaDaPonte('❌ Você atingiu o limite de consultas do seu plano.'),
    )]);

    $r = (new SkynetProvider(new App\Services\Telegram\PonteClient))
        ->consultar('/cpf3', ['argumento' => '52998224725']);

    expect($r->status)->toBe('retry')
        ->and($r->foiFaturada())->toBeFalse();
});

it('ficha de verdade é cobrada e estruturada', function () {
    Http::fake(['telegram:3100/*' => Http::response(
        respostaDaPonte(file_get_contents(__DIR__.'/../Fixtures/Skynet/cpf3.txt')),
    )]);

    $r = (new SkynetProvider(new App\Services\Telegram\PonteClient))
        ->consultar('/cpf3', ['argumento' => '52998224725']);

    expect($r->status)->toBe('sucesso')
        ->and($r->foiFaturada())->toBeTrue()
        ->and($r->raw['estruturado']['nome'])->toBe('PESSOA TESTE');
});
