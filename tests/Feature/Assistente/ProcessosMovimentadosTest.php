<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Assistente\ConversaAssistente;
use App\Services\Assistente\FerramentasAssistente;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

uses(DatabaseTransactions::class);

function movDono(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function movRequest(User $user): Request
{
    $request = Request::create('/app/assistente/mensagem', 'POST');
    $session = app('session')->driver();
    $session->setId('mov-test');
    $session->start();
    $session->forget('assistente');
    $request->setLaravelSession($session);
    $request->setUserResolver(fn () => $user);

    return $request;
}

function movProcesso(int $userId, string $cnj, array $extra = []): Processo
{
    return Processo::create(array_merge([
        'user_id' => $userId, 'numero_cnj' => $cnj, 'numero_formatado' => $cnj,
        'tribunal' => 'TJSP', 'classe' => 'Procedimento Comum',
    ], $extra));
}

function movAto(Processo $p, string $data, string $texto = 'Juntada de petição'): void
{
    ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => $data, 'texto' => $texto,
        'hash' => sha1($data.'|'.$texto.'|'.random_int(1, PHP_INT_MAX))]);
}

function movChamar(array $args, ?User $user = null): array
{
    return app(FerramentasAssistente::class)->executar('processos_movimentados', $args, movRequest($user ?? movDono()));
}

beforeEach(function () {
    config(['cache.default' => 'array', 'services.openai.key' => 'fake-test-key', 'services.openai.base_url' => 'https://api.openai.com/v1']);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
    // 02:00 UTC de 08/11 = 23:00 de 07/11 em São Paulo: a janela tem de contar o dia de SP.
    Carbon::setTestNow('2026-11-08 02:00:00');
    movDono();
});

afterEach(fn () => Carbon::setTestNow());

it('respeita a fronteira da janela pelo dia de São Paulo, sem erro de um dia', function () {
    $p = movProcesso(1, '00000000000000000001');
    movAto($p, '2026-10-30'); // 8 dias antes de 07/11: fora
    movAto($p, '2026-10-31'); // 7 dias: dentro (hoje - N, inclusive)
    movAto($p, '2026-11-01'); // 6 dias: dentro
    $r = movChamar(['dias' => 7]);
    expect($r['janela'])->toBe(['dias' => 7, 'de' => '2026-10-31', 'ate' => '2026-11-07'])
        ->and($r['movimentacoes'])->toBe(2)
        ->and($r['processos_movimentados'])->toBe(1)
        ->and($r['processos'][0]['movimentacoes'])->toBe(2)
        ->and($r['processos'][0]['ultima_movimentacao_em'])->toBe('2026-11-01')
        ->and($r['processos'][0]['url'])->toBe('/app/processos/'.$p->id);
});

it('exige dias inteiros entre 1 e 30', function (mixed $dias) {
    expect(fn () => movChamar(['dias' => $dias]))->toThrow(ValidationException::class);
})->with([0, 31, 'sete', 1.5, null]);

it('aceita os extremos 1 e 30', function (int $dias) {
    expect(movChamar(['dias' => $dias])['janela']['dias'])->toBe($dias);
})->with([1, 30]);

it('nunca mostra processo movimentado de outra conta nem de processo arquivado', function () {
    $outro = User::factory()->create();
    $alheio = movProcesso($outro->id, '00000000000000000002');
    movAto($alheio, '2026-11-06');
    $meu = movProcesso(1, '00000000000000000003');
    movAto($meu, '2026-11-06');
    $arq = movProcesso(1, '00000000000000000004', ['arquivado_em' => now()]);
    movAto($arq, '2026-11-06');
    $r = movChamar(['dias' => 7]);
    expect($r['processos_movimentados'])->toBe(1)
        ->and(array_column($r['processos'], 'url'))->toBe(['/app/processos/'.$meu->id]);
});

it('limita a lista a 10, avisa que cortou e mantém os totais verdadeiros', function () {
    for ($i = 1; $i <= 12; $i++) {
        $p = movProcesso(1, str_pad((string) (100 + $i), 20, '0', STR_PAD_LEFT));
        movAto($p, '2026-11-05');
        movAto($p, '2026-11-06');
    }
    $r = movChamar(['dias' => 7]);
    expect($r['processos'])->toHaveCount(10)
        ->and($r['limite'])->toBe(10)
        ->and($r['limitado'])->toBeTrue()
        ->and($r['processos_movimentados'])->toBe(12)
        ->and($r['movimentacoes'])->toBe(24);
});

it('responde com honestidade quando nada se movimentou', function () {
    $p = movProcesso(1, '00000000000000000005');
    movAto($p, '2026-09-01');
    $r = movChamar(['dias' => 7]);
    expect($r['processos'])->toBe([])
        ->and($r['processos_movimentados'])->toBe(0)
        ->and($r['limitado'])->toBeFalse()
        ->and($r['conclusao'])->toContain('Nenhum processo se movimentou');
});

it('entrega o texto da movimentação só à tela e nunca ao modelo', function () {
    $p = movProcesso(1, '00000000000000000006', ['monitorado' => true]);
    movAto($p, '2026-11-06', 'Intimação de FULANO DE TAL SEGREDO para audiência');
    Http::fake(['api.openai.com/*' => Http::sequence()
        ->push(['status' => 'completed', 'output' => [['type' => 'function_call', 'name' => 'processos_movimentados', 'call_id' => 'c1', 'arguments' => json_encode(['dias' => 7])]]])
        ->push(['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => '1 processo se movimentou.']]]]])]);
    $r = app(ConversaAssistente::class)->responder(movRequest(movDono()), 'Algum processo se movimentou nos últimos 7 dias?');
    // A tela recebe o texto...
    expect(json_encode($r['resultados'][0]['resultado']['para_tela']))->toContain('FULANO DE TAL SEGREDO');
    // ...e o modelo, só o sinal derivado.
    $enviado = json_encode(Http::recorded()[1][0]->data());
    expect($enviado)->not->toContain('FULANO')->not->toContain('para_tela')->not->toContain('SEGREDO')
        ->and($enviado)->toContain('processos_movimentados')->toContain('2026-11-06');
});

it('declara a ferramenta com schema estrito de dias inteiros', function () {
    Http::fake(['api.openai.com/*' => Http::response(['status' => 'completed', 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => 'ok']]]]])]);
    app(ConversaAssistente::class)->responder(movRequest(movDono()), 'oi');
    $tool = collect(Http::recorded()[0][0]['tools'])->firstWhere('name', 'processos_movimentados');
    expect($tool['strict'])->toBeTrue()
        ->and($tool['parameters']['properties']->dias['type'] ?? $tool['parameters']['properties']['dias']['type'])->toBe('integer')
        ->and($tool['parameters']['required'])->toBe(['dias'])
        ->and($tool['parameters']['additionalProperties'])->toBeFalse();
});

it('lê pela CONTA (dono) quando o ator é membro, nas três ferramentas, sem vazar outra conta', function () {
    $dono = User::factory()->create();
    $membro = User::factory()->create();
    $outraConta = User::factory()->create();
    $p = movProcesso($dono->id, '00000000000000000010', ['monitorado' => true]);
    movAto($p, '2026-11-06');
    $alheio = movProcesso($outraConta->id, '00000000000000000010');
    movAto($alheio, '2026-11-06');
    \App\Models\Cliente::firstOrCreate(['user_id' => $dono->id, 'documento' => '00000000000191'], ['razao_social' => 'Do dono']);
    \App\Models\Cliente::firstOrCreate(['user_id' => $outraConta->id, 'documento' => '00000000000272'], ['razao_social' => 'Alheio']);
    $conversa = App\Models\AssistenteConversa::forceCreate(['ator_id' => $membro->id, 'user_id' => $dono->id]);

    // Job: ator membro, dono é outra pessoa.
    $porJob = new App\Services\Assistente\ContextoTurno($membro, $dono, $conversa);
    // Tela: usuário efetivo é o membro, mas o contexto de conta aponta o dono.
    $porTela = movRequest($membro);
    $porTela->attributes->set('account_context', new App\Support\AccountContext($membro, $dono, new App\Models\Account, new App\Models\AccountMember));

    $ferramentas = app(FerramentasAssistente::class);
    foreach ([$porJob, $porTela] as $origem) {
        $d = $ferramentas->donoDe($origem);
        expect($d->id)->toBe($dono->id);
        // O gate do piloto (id 1) barra membro em `executar`; aqui se exercita o que ele entregaria.
        $chamar = fn (string $metodo, ...$a) => (new ReflectionMethod($ferramentas, $metodo))->invoke($ferramentas, ...$a);
        $conta = $chamar('contexto', $d->id);
        expect($conta['processos'])->toBe(1)->and($conta['clientes'])->toBe(1)->and($conta['processos_monitorados'])->toBe(1);
        $achados = $chamar('processos', ['busca' => '000000000000000'], $d->id);
        expect($achados['processos'])->toHaveCount(1)->and($achados['processos'][0]['url'])->toBe('/app/processos/'.$p->id);
        $mov = $chamar('movimentados', ['dias' => 7], $d->id);
        expect($mov['processos_movimentados'])->toBe(1)->and($mov['processos'][0]['url'])->toBe('/app/processos/'.$p->id);
    }
});

it('mostra a sigla do tribunal, não o segmento J.TR do CNJ', function () {
    $p = movProcesso(1, '00000000000000000020', ['tribunal' => '8.05']);
    movAto($p, '2026-11-06');
    $outro = movProcesso(1, '00000000000000000021', ['tribunal' => '9.99']);
    movAto($outro, '2026-11-06');
    $siglas = array_column(movChamar(['dias' => 7])['processos'], 'tribunal');
    // Catalogado vira sigla; não catalogado degrada para o próprio segmento, nunca para nome errado.
    expect($siglas)->toContain('TJBA')->toContain('9.99')->not->toContain('8.05');
});
