<?php

use App\Services\Consultas\Providers\AppConsultaAiProvider;
use Illuminate\Support\Facades\Http;

it('executa_devolve_fatal_sem_token', function () {
    config(['consultas.providers.appconsultaai.token' => '']);
    Http::fake();

    $r = app(AppConsultaAiProvider::class)->consultar('veicular/auto-recall', ['documento' => 'ABC1D23']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('monta_bearer_e_posta_no_slug', function () {
    config([
        'consultas.providers.appconsultaai.token' => 'tok_teste',
        'consultas.providers.appconsultaai.base_url' => 'https://appconsultaai.com/api/v1',
    ]);
    Http::fake([
        'appconsultaai.com/*' => Http::response(['query_id' => 'q1', 'cost_cents' => 150, 'pdf_base64' => null, 'data' => ['ok' => true]], 200),
    ]);

    $r = app(AppConsultaAiProvider::class)->consultar('veicular/auto-recall', ['documento' => 'ABC1D23', 'include_pdf' => false]);

    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeTrue()->and($r->price)->toBe(1.5);
    Http::assertSent(fn ($req) => $req->url() === 'https://appconsultaai.com/api/v1/veicular/auto-recall'
        && $req->method() === 'POST'
        && $req->hasHeader('Authorization', 'Bearer tok_teste')
        && $req['documento'] === 'ABC1D23');
});

function appconsultaaiConfig(): void
{
    config([
        'consultas.providers.appconsultaai.token' => 'tok_teste',
        'consultas.providers.appconsultaai.base_url' => 'https://appconsultaai.com/api/v1',
        'consultas.providers.appconsultaai.polling_segundos' => 0,
        'consultas.providers.appconsultaai.polling_tentativas' => 3,
    ]);
}

it('assincrona_202_pending_depois_concluida_vira_sucesso', function () {
    appconsultaaiConfig();
    Http::fake([
        'appconsultaai.com/api/v1/veicular/auto-recall' => Http::response(['query_id' => 'q9', 'status' => 'PENDING', 'poll' => '/api/v1/queries/q9'], 202),
        'appconsultaai.com/api/v1/queries/q9' => Http::sequence()
            ->push(['query_id' => 'q9', 'status' => 'PENDING'], 202)
            ->push(['query_id' => 'q9', 'cost_cents' => 250, 'data' => ['recall' => []]], 200),
    ]);

    $r = app(AppConsultaAiProvider::class)->consultar('veicular/auto-recall', ['documento' => 'ABC1D23']);

    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeTrue()->and($r->price)->toBe(2.5)
        ->and($r->raw['data'])->toBe(['recall' => []]);
    Http::assertSentCount(3);
});

it('assincrona_que_nao_conclui_devolve_retry_com_query_id_sem_repostar', function () {
    appconsultaaiConfig();
    Http::fake([
        'appconsultaai.com/api/v1/veicular/auto-recall' => Http::response(['query_id' => 'q9', 'status' => 'PENDING'], 202),
        'appconsultaai.com/api/v1/queries/q9' => Http::response(['query_id' => 'q9', 'status' => 'PENDING'], 202),
    ]);

    $r = app(AppConsultaAiProvider::class)->consultar('veicular/auto-recall', ['documento' => 'ABC1D23']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeNull()->and($r->raw['query_id'])->toBe('q9');
    $posts = Http::recorded(fn ($req) => $req->method() === 'POST');
    expect($posts)->toHaveCount(1);
});

it('http_200_sem_data_e_fatal', function () {
    appconsultaaiConfig();
    Http::fake(['appconsultaai.com/*' => Http::response(['query_id' => 'q1', 'cost_cents' => 0], 200)]);

    $r = app(AppConsultaAiProvider::class)->consultar('veicular/auto-recall', ['documento' => 'ABC1D23']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
});

it('http_500_e_retry_nao_cobrado', function () {
    appconsultaaiConfig();
    Http::fake(['appconsultaai.com/*' => Http::response(['message' => 'boom'], 500)]);

    $r = app(AppConsultaAiProvider::class)->consultar('veicular/auto-recall', ['documento' => 'ABC1D23']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse()->and($r->mensagem)->toBe('boom');
});
