<?php

use App\Models\ApiIdempotencia;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Support\Api\RespostaApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

/**
 * §3.2 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * O que se testa aqui é dinheiro, não formato: a Pesquisa Prévia debita emolumento do NOSSO
 * saldo pré-pago no ato e **não tem estorno depois do fato**. Um retry do cliente que
 * protocolasse de novo é um segundo emolumento — e o retry do cliente nós não controlamos.
 */
function contaIdem(): array
{
    $owner = User::factory()->create(['empresa' => 'Conta Idem']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();
    $emitido = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens']);

    return [$conta, $owner, $emitido['texto']];
}

function execucoes(): int
{
    return (int) Cache::get('teste:execucoes', 0);
}

beforeEach(function () {
    Cache::forget('teste:execucoes');

    // Rotas de teste com a MESMA pilha do endpoint que cobra. O contador é o que prova o ponto:
    // "devolveu a mesma resposta" não vale nada se o pedido rodou duas vezes por baixo.
    Route::middleware(['api', 'api.token', 'api.idempotencia'])->group(function () {
        Route::post('/v1/_teste/cobra', function () {
            Cache::increment('teste:execucoes');

            return RespostaApi::sucessoSemCobranca([['protocolo' => 'PB'.Cache::get('teste:execucoes')]]);
        })->name('api.v1._teste.cobra');

        Route::post('/v1/_teste/falha', function () {
            Cache::increment('teste:execucoes');

            return RespostaApi::erroTransporte(500, 'Falha na origem.');
        })->name('api.v1._teste.falha');

        foreach (['cndt', 'certidao-inteiro-teor'] as $slug) {
            Route::post('/v1/_teste/automatico/'.$slug, function () {
                Cache::increment('teste:execucoes');

                return RespostaApi::sucessoSemCobranca([['protocolo' => 'PB'.execucoes()]]);
            })->defaults('slug', $slug)->name('api.v1._teste.automatico.'.$slug);
        }
    });

    Cache::increment('teste:execucoes', 0);
});

it('sem header reaproveita corpo ordenado na janela, isola conta e permite emissão explícita', function (string $slug) {
    [$conta, , $texto] = contaIdem();
    $url = '/v1/_teste/automatico/'.$slug;
    $headers = ['Authorization' => 'Bearer '.$texto];
    $this->withHeaders($headers)->postJson($url, ['cpf_cnpj' => '19131243000197', 'uf' => 'SC'])->assertOk();
    Auth::forgetGuards();
    $this->withHeaders($headers)->postJson($url, ['uf' => 'SC', 'cpf_cnpj' => '19131243000197'])
        ->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect(execucoes())->toBe(1);
    $registro = ApiIdempotencia::where('account_id', $conta->id)->sole();
    expect($registro->chave)->toStartWith('auto:')->not->toContain('19131243000197');

    [, , $outroToken] = contaIdem();
    Auth::forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$outroToken)->postJson($url, ['uf' => 'SC', 'cpf_cnpj' => '19131243000197'])->assertOk();
    expect(execucoes())->toBe(2);

    Auth::forgetGuards();
    $this->withHeaders($headers + ['Idempotency-Key' => (string) Str::uuid()])
        ->postJson($url, ['uf' => 'SC', 'cpf_cnpj' => '19131243000197'])->assertOk();
    expect(execucoes())->toBe(3);
    $this->flushHeaders();
    $this->travel(config('api.idempotencia.janela_horas') + 1)->hours();
    Auth::forgetGuards();
    $this->withHeaders($headers)->postJson($url, ['uf' => 'SC', 'cpf_cnpj' => '19131243000197'])->assertOk();
    expect(execucoes())->toBe(4);
})->with(['cndt', 'certidao-inteiro-teor']);

it('sem header recusa repetição ainda em voo e distingue dados diferentes', function () {
    [, , $texto] = contaIdem();
    $url = '/v1/_teste/automatico/cndt';
    $this->withHeader('Authorization', 'Bearer '.$texto)->postJson($url, ['cpf_cnpj' => '19131243000197'])->assertOk();
    ApiIdempotencia::sole()->update(['corpo' => null, 'status_http' => null]);
    Auth::forgetGuards();
    $this->postJson($url, ['cpf_cnpj' => '19131243000197'])->assertStatus(409);
    expect(execucoes())->toBe(1);
    Auth::forgetGuards();
    $this->postJson($url, ['cpf_cnpj' => '11222333000181'])->assertOk();
    expect(execucoes())->toBe(2);
});

it('qualquer endpoint usa proteção interna sem exigir cabeçalho', function () {
    [, , $texto] = contaIdem();

    $primeira = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS'])->assertOk();
    Auth::forgetGuards();
    $segunda = $this->postJson('/v1/_teste/cobra', ['uf' => 'MS'])
        ->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect(execucoes())->toBe(1)->and($segunda->json())->toBe($primeira->json());
});

it('proteção interna separa endpoints e conserva resposta de falha sem reexecutar', function () {
    [, , $texto] = contaIdem();
    $this->withHeader('Authorization', 'Bearer '.$texto)->postJson('/v1/_teste/cobra', ['uf' => 'MS'])->assertOk();
    Auth::forgetGuards();
    $primeira = $this->postJson('/v1/_teste/falha', ['uf' => 'MS'])->assertStatus(500);
    Auth::forgetGuards();
    $segunda = $this->postJson('/v1/_teste/falha', ['uf' => 'MS'])->assertStatus(500)->assertHeader('Idempotent-Replayed', 'true');
    expect(execucoes())->toBe(2)->and($segunda->json())->toBe($primeira->json());
});

it('recusa chave acima de 255 caracteres', function () {
    [, , $texto] = contaIdem();

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => str_repeat('a', 256)])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS'])
        ->assertStatus(422);

    expect(execucoes())->toBe(0);
});

it('recusa CPF ou CNPJ como chave', function (string $chave) {
    [, , $texto] = contaIdem();

    // 🔴 O caminho natural do cliente é usar o próprio documento — e aí dado pessoal viaja em
    // header e fica em log de acesso, fora do controle dele e do nosso.
    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS']);

    $r->assertStatus(422);
    expect($r->json('errors.0'))->toContain('CPF');
    expect(execucoes())->toBe(0);
})->with(['12345678901', '123.456.789-01', '19131243000197', '19.131.243/0001-97']);

it('executa uma vez só e devolve a MESMA resposta na repetição', function () {
    [, , $texto] = contaIdem();
    $chave = (string) Str::uuid();

    $primeira = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS', 'cpf_cnpj' => '19131243000197']);

    $segunda = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS', 'cpf_cnpj' => '19131243000197']);

    expect(execucoes())->toBe(1);
    expect($segunda->json())->toBe($primeira->json());
    // Inclusive o `request_id`: é a resposta guardada, não uma execução nova com a mesma cara.
    expect($segunda->json('header.request_id'))->toBe($primeira->json('header.request_id'));
    expect($segunda->headers->get('Idempotent-Replayed'))->toBe('true');
    expect($primeira->headers->get('Idempotent-Replayed'))->toBeNull();
});

it('ignora a ordem dos campos do corpo — mesma chave, mesmo pedido', function () {
    [, , $texto] = contaIdem();
    $chave = (string) Str::uuid();

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS', 'cpf_cnpj' => '19131243000197']);

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS'])
        ->assertOk();

    expect(execucoes())->toBe(1);
});

it('recusa a mesma chave com payload diferente', function () {
    [, , $texto] = contaIdem();
    $chave = (string) Str::uuid();

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS']);

    // Atender o payload novo sob a chave velha é como um bug de retry do cliente vira a
    // cobrança errada: ele pediu SP e receberia a resposta de MS, ou pior.
    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'RJ'])
        ->assertStatus(422);

    expect(execucoes())->toBe(1);
});

it('guarda a FALHA e a repete — senão o cliente que tomou 500 protocola de novo', function () {
    [, , $texto] = contaIdem();
    $chave = (string) Str::uuid();

    $primeira = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/falha', ['uf' => 'MS']);
    $primeira->assertStatus(500);

    $segunda = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/falha', ['uf' => 'MS']);

    $segunda->assertStatus(500);
    expect(execucoes())->toBe(1);
    expect($segunda->json())->toBe($primeira->json());
});

it('responde 409 enquanto a primeira chamada ainda está em voo', function () {
    [, , $texto] = contaIdem();
    $chave = (string) Str::uuid();

    // Uma chamada de verdade, para a linha nascer com o hash REAL do payload...
    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS']);

    // ...e então o corpo é apagado: é exatamente o estado em que a linha fica entre nascer e a
    // resposta ficar pronta, ou seja, o de duas chamadas simultâneas com a mesma chave.
    ApiIdempotencia::where('chave', $chave)->update(['corpo' => null, 'status_http' => null]);

    $r = $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS']);

    $r->assertStatus(409);
    expect($r->headers->get('Retry-After'))->toBe('5');
    // A segunda não executou: o contador ficou na única execução, a da primeira chamada.
    expect(execucoes())->toBe(1);
});

it('a chave de uma conta não alcança o pedido de outra', function () {
    [, , $textoA] = contaIdem();
    [, , $textoB] = contaIdem();
    $chave = (string) Str::uuid();

    $this->withHeaders(['Authorization' => "Bearer {$textoA}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS']);

    // 🔴 Artefato do harness, não do produto: dentro de UM teste o app não é reconstruído entre
    // as chamadas, e o guard do Sanctum memoiza o usuário da primeira. Em produção cada
    // requisição boota do zero. Sem isto, o segundo token continuaria sendo lido como o primeiro
    // e este teste passaria por acidente, provando o contrário do que diz.
    Auth::forgetGuards();

    $this->withHeaders(['Authorization' => "Bearer {$textoB}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS'])
        ->assertOk();

    expect(execucoes())->toBe(2);
});

it('fora da janela é pedido novo — repesquisar o mesmo alvo é legítimo', function () {
    [, , $texto] = contaIdem();
    $chave = (string) Str::uuid();

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS']);

    // A chave natural do motor não tem componente de tempo, e por isso não serve de contrato de
    // API: o mesmo cliente nunca conseguiria repesquisar o mesmo alvo na mesma UF.
    $this->travel(config('api.idempotencia.janela_horas') + 1)->hours();

    $this->withHeaders(['Authorization' => "Bearer {$texto}", 'Idempotency-Key' => $chave])
        ->postJson('/v1/_teste/cobra', ['uf' => 'MS'])
        ->assertOk();

    expect(execucoes())->toBe(2);
    // Uma linha só: a chave vencida é reaproveitada, não acumulada.
    expect(ApiIdempotencia::where('chave', $chave)->count())->toBe(1);
});
