<?php

use App\Services\Publico\ConsultaCnpjPublicaService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Consulta pública de CNPJ (docs/produtos/consulta-publica/README.md).
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. queda da origem NUNCA vira "nada consta" nem 500 — os dois enganam quem decide;
 * 2. CPF de sócio não sai na página nem no export, em nenhum formato;
 * 3. o export sai nos três formatos e não corta o dado no caminho;
 * 4. entrada inválida diz o que houve, em vez de recarregar em silêncio.
 *
 * Sem banco de propósito: a rota é anônima e a origem é mockada, então a suíte roda isolada das
 * outras sessões que compartilham o Postgres.
 */
const CNPJ = '19131243000197';

function respostaRfb(array $extra = []): array
{
    return array_merge([
        'cnpj' => CNPJ,
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
        'nome_fantasia' => 'REDE PELO CONHECIMENTO LIVRE',
        'situacao_cadastral' => 2,
        'descricao_situacao_cadastral' => 'ATIVA',
        'descricao_motivo_situacao_cadastral' => 'SEM MOTIVO',
        'identificador_matriz_filial' => 1,
        'data_inicio_atividade' => '2013-10-03',
        'uf' => 'SP',
        'municipio' => 'SAO PAULO',
        'logradouro' => 'PAULISTA',
        'numero' => '37',
        'cnae_fiscal' => 9430800,
        'cnae_fiscal_descricao' => 'Atividades de associações de defesa de direitos sociais',
        'qsa' => [[
            'nome_socio' => 'HAYDEE SVAB',
            // Mascarado na origem — 6 dígitos do meio. É exatamente o que não pode vazar.
            'cnpj_cpf_do_socio' => '***112108**',
            'qualificacao_socio' => 'Presidente',
            'data_entrada_sociedade' => '2024-02-27',
            'identificador_de_socio' => 2,
        ]],
    ], $extra);
}

/** `Http::response()` devolve uma Promise, não array nem callable — daí o `mixed`. */
function fingirRfb(mixed $resposta): void
{
    Cache::forget('consulta_cnpj_publica:v2:'.CNPJ);
    Http::fake(['minhareceita.org/*' => $resposta]);
}

beforeEach(fn () => Cache::forget('consulta_cnpj_publica:v2:'.CNPJ));

/* ── 1. Origem caída não pode virar "nada consta" ───────────────────────────── */

it('devolve 503, e não 500, quando a origem nem responde', function () {
    // `Http::get()` LANÇA em DNS/conexão/timeout — não devolve resposta. Era a forma mais comum
    // de queda da minhareceita, e ela pulava o ramo `indisponivel` inteiro.
    fingirRfb(fn () => throw new ConnectionException('Connection timed out'));

    $this->get('/consulta/'.CNPJ)
        ->assertStatus(503)
        ->assertSee('não foi descartado', false)
        ->assertDontSee('não tem registro');
});

it('não guarda a falha de origem no cache', function () {
    fingirRfb(fn () => throw new ConnectionException('down'));
    app(ConsultaCnpjPublicaService::class)->consultar(CNPJ);

    expect(Cache::has('consulta_cnpj_publica:v2:'.CNPJ))->toBeFalse();
});

it('separa 404 da Receita de 503 da origem', function () {
    fingirRfb(Http::response([], 404));

    $this->get('/consulta/'.CNPJ)
        ->assertStatus(404)
        ->assertSee('não tem registro', false);
});

it('devolve 503 no export quando a origem está fora', function () {
    fingirRfb(fn () => throw new ConnectionException('down'));

    $this->get('/consulta/'.CNPJ.'/export/pdf')->assertStatus(503);
});

/* ── 2. CPF de sócio não vaza ────────────────────────────────────────────────── */

it('não republica o CPF mascarado do sócio no HTML', function () {
    fingirRfb(Http::response(respostaRfb(), 200));

    $this->get('/consulta/'.CNPJ)
        ->assertStatus(200)
        ->assertSee('HAYDEE SVAB')
        ->assertDontSee('***112108**');
});

it('não republica o CPF mascarado do sócio no JSON', function () {
    fingirRfb(Http::response(respostaRfb(['email' => 'contato-interno@exemplo.com']), 200));

    $json = $this->get('/consulta/'.CNPJ.'/export/json');

    $json->assertStatus(200)->assertDontSee('***112108**');
    expect($json->json('dados.qsa.0.cpf_cnpj'))->toBeNull();
    expect($json->json('dados.qsa.0.nome'))->toBe('HAYDEE SVAB');
    expect($json->json('dados'))->not->toHaveKey('email');
});

it('preserva o email para consumidores autenticados e corta somente na fronteira publica', function () {
    fingirRfb(Http::response(respostaRfb(['email' => 'contato-interno@exemplo.com']), 200));

    $service = app(ConsultaCnpjPublicaService::class);
    $resultado = $service->consultar(CNPJ);

    expect($resultado['dados']['email'])->toBe('contato-interno@exemplo.com')
        ->and($service->paraVisitante($resultado['dados']))->not->toHaveKey('email');
});

/* ── 3. Export ───────────────────────────────────────────────────────────────── */

it('exporta nos três formatos', function (string $formato, string $contentType) {
    fingirRfb(Http::response(respostaRfb(), 200));

    $this->get('/consulta/'.CNPJ.'/export/'.$formato)
        ->assertStatus(200)
        ->assertHeader('content-type', $contentType);
})->with([
    ['json', 'application/json'],
    ['csv', 'text/csv; charset=UTF-8'],
]);

it('gera PDF de verdade', function () {
    fingirRfb(Http::response(respostaRfb(), 200));

    $resposta = $this->get('/consulta/'.CNPJ.'/export/pdf');

    $resposta->assertStatus(200);
    expect(substr($resposta->getContent(), 0, 5))->toBe('%PDF-');
});

it('não corta a qualificação do sócio quando falta a data de entrada', function () {
    // `trim($x, " ·desde ")` recebe LISTA DE CARACTERES, não sufixo: comia o `e` de "Presidente".
    $linhas = app(ConsultaCnpjPublicaService::class)->linhasExport([
        'qsa' => [['nome' => 'X', 'qualificacao' => 'Presidente', 'data_entrada' => null]],
    ]);

    $societario = collect($linhas)->firstWhere(0, 'Quadro societário');

    expect($societario[2])->toBe('Presidente');
});

/* ── 4. Entrada e navegação ──────────────────────────────────────────────────── */

it('avisa quando o texto informado não é um CNPJ', function () {
    $this->get('/consulta?cnpj=empresa+xyz')
        ->assertStatus(200)
        ->assertSee('CNPJ inválido', false);
});

it('não acusa erro quando ninguém digitou nada', function () {
    $this->get('/consulta')->assertStatus(200)->assertDontSee('CNPJ inválido');
});

it('manda o CNPJ válido para a URL canônica', function () {
    $this->get('/consulta?cnpj=19.131.243/0001-97')
        ->assertRedirect('/consulta/'.CNPJ);
});

it('preserva a query string no 301 da URL antiga', function () {
    // `Route::redirect` descartaria o `?cnpj=`, jogando um link colado no formulário vazio.
    $this->get('/consulta-cnpj?cnpj='.CNPJ)
        ->assertStatus(301)
        ->assertRedirect('/consulta?cnpj='.CNPJ);
});

it('recusa documento fora do formato antes de chamar a origem', function () {
    Http::fake();

    $this->get('/consulta/123')->assertStatus(404);

    Http::assertNothingSent();
});
