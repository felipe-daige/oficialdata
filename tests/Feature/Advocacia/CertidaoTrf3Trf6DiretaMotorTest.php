<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * `certidao_trf3` e `certidao_trf6_*` vendidas saem pelos caminhos próprios QUANDO liberados —
 * provado pelo MOTOR (`ProcessarConsultaJob`), não só pelo provider (lote 339, playbook §6.1). O
 * robô e os portais são fingidos na rede; o PDF que o robô "gravou" está no volume.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('rpa.token', 'test-token');
    config()->set('rpa.trf3.base_url', 'http://rpa-cjf:3000');
    config()->set('rpa.trf6.base_url', 'http://rpa-cjf:3000');

    $this->pdf = 'rpa/trf3/trf36-teste-'.uniqid().'.pdf';
    @mkdir(dirname(storage_path('app/'.$this->pdf)), 0775, true);
    file_put_contents(storage_path('app/'.$this->pdf), "%PDF-1.4\n% certidao de teste\n");
});

afterEach(function () {
    @unlink(storage_path('app/'.$this->pdf));
    foreach (glob(storage_path('app/rpa/trf6/trf6-eproc-*-63112970000107-*.pdf')) ?: [] as $f) {
        @unlink($f);
    }
});

function rodarCertidaoTrf36(string $chave): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: [$chave],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    return (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;
}

/** O portal do eproc do TRF6, no fluxo medido: formulário → captcha → 302 → tela da negativa → PDF. */
function eprocTrf6NaRede(): \Closure
{
    $pagina = fn (string $componente, array $props) => '<div id="app" data-page="'
        .htmlspecialchars(json_encode(['component' => $componente, 'props' => $props, 'url' => '/', 'version' => 'cecca587']), ENT_QUOTES)
        .'"></div>';

    return function (Request $req) use ($pagina) {
        $url = $req->url();

        return match (true) {
            str_contains($url, '/captcha/api/default') => Http::response(['sensitive' => false, 'key' => password_hash('17', PASSWORD_BCRYPT, ['cost' => 4]), 'img' => 'data:image/jpeg;base64,']),
            str_contains($url, '/certidao/download/') => Http::response("%PDF-1.7\n% eproc\n", 200, ['Content-Type' => 'application/pdf']),
            str_contains($url, '/certidao/01M3') => Http::response($pagina('Certidao/Negativa', ['certidao' => ['status' => 'Negativa', 'codigo' => '01M3']])),
            $req->method() === 'POST' && ($req->data()['captcha'] ?? null) === '17' => Http::response('', 302, ['Location' => 'https://certidao.trf6.jus.br/certidao/01M3']),
            str_contains($url, '/consulta') => Http::response($pagina('Consulta/Index', ['errors' => []])),
            default => Http::response('', 404),
        };
    };
}

it('TRF3 liberada: o job troca para o robô, grava Positiva com os processos e adota o PDF', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf3_direta']);
    Http::fake([
        'rpa-cjf:3000/trf3/certidao' => Http::response([
            'estado' => 'SUCESSO', 'emitida' => true, 'arquivo' => $this->pdf,
            'texto' => str_replace(['MERCADO LIVRE BRASIL LTDA', '03.007.331/0001-41'], ['F. D. D. SERVICOS LTDA', '63.112.970/0001-07'], (string) file_get_contents(base_path('tests/Fixtures/Trf3/positiva_pj.txt'))),
        ]),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);

    $bloco = rodarCertidaoTrf36('certidao_trf3')['certidao_trf3_direta'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['certidao_codigo'] ?? null)->toBe('2026/000006723759')
        ->and($bloco['quantidade_processos'] ?? 0)->toBeGreaterThan(20)
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

it('TRF3 fora da liberação: a vendida (revenda pausada) nem roda — nada cobrado, nada chamado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    Http::fake(['*' => Http::response(['estado' => 'FALHA'], 500)]);

    $dados = rodarCertidaoTrf36('certidao_trf3');

    expect($dados)->not->toHaveKey('certidao_trf3_direta');
    Http::assertNothingSent();
});

it('TRF6 liberada: eproc por HTTP + PJe pelo robô, Negativa só com as duas metades', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf6_criminal_direta']);
    Http::fake([
        'certidao.trf6.jus.br/*' => eprocTrf6NaRede(),
        'rpa-cjf:3000/trf6/certidao' => fn (Request $req) => Http::response([
            'estado' => 'SUCESSO',
            'pje' => ['situacao' => 'negativa', 'texto' => (string) file_get_contents(base_path('tests/Fixtures/Trf6/pje_negativa_pj.txt'))],
            'eproc' => ['texto' => (string) file_get_contents(base_path('tests/Fixtures/Trf6/eproc_negativa_pj.txt'))],
            // O robô junta e devolve UM arquivo; aqui ele é o de teste.
            'arquivo' => str_starts_with((string) ($req->data()['eproc_arquivo'] ?? ''), 'rpa/trf6/trf6-eproc-criminal-') ? $this->pdf : null,
        ]),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);

    $bloco = rodarCertidaoTrf36('certidao_trf6_criminal')['certidao_trf6_criminal_direta'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['certidao_codigo'] ?? null)->toBe('17572688/2026')
        ->and($bloco['certidao_codigo_eproc'] ?? null)->toBe('4709117/2026')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertSent(fn ($req) => str_contains($req->url(), 'rpa-cjf:3000/trf6/certidao') && $req['tipo'] === 'criminal');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

it('⚡ TRF3 e TRF6 com 2 tipos cada: um pedido conjunto por tribunal, nenhuma chamada unitária', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf3_direta', 'certidao_trf3_criminal', 'certidao_trf6_civel_direta', 'certidao_trf6_criminal_direta']);
    \App\Services\Consultas\Providers\RpaTrf3Provider::esquecerAntecipados();
    \App\Services\Consultas\Providers\RpaTrf6Provider::esquecerAntecipados();
    $trf3 = [
        'estado' => 'SUCESSO', 'emitida' => true, 'arquivo' => $this->pdf,
        'texto' => str_replace(['MERCADO LIVRE BRASIL LTDA', '03.007.331/0001-41'], ['F. D. D. SERVICOS LTDA', '63.112.970/0001-07'], (string) file_get_contents(base_path('tests/Fixtures/Trf3/positiva_pj.txt'))),
    ];
    $trf6 = [
        'estado' => 'SUCESSO',
        'pje' => ['situacao' => 'negativa', 'texto' => (string) file_get_contents(base_path('tests/Fixtures/Trf6/pje_negativa_pj.txt'))],
        'eproc' => ['texto' => (string) file_get_contents(base_path('tests/Fixtures/Trf6/eproc_negativa_pj.txt'))],
        'arquivo' => $this->pdf,
    ];
    Http::fake([
        'certidao.trf6.jus.br/*' => eprocTrf6NaRede(),
        'rpa-cjf:3000/trf3/certidoes' => Http::response(['estado' => 'SUCESSO', 'resultados' => ['CIVEL' => $trf3, 'CRIMINAL' => $trf3]]),
        'rpa-cjf:3000/trf6/certidoes' => fn (Request $req) => Http::response(['estado' => 'SUCESSO', 'resultados' => collect($req['pedidos'])
            ->mapWithKeys(fn ($p) => [$p['tipo'] => str_starts_with((string) ($p['eproc_arquivo'] ?? ''), "rpa/trf6/trf6-eproc-{$p['tipo']}-") ? $trf6 : ['estado' => 'FALHA']])->all()]),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
        '*' => Http::response(['estado' => 'FALHA', 'codigo' => 'NAO_ESPERADO'], 500),
    ]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['certidao_trf3', 'certidao_trf3_criminal', 'certidao_trf6_civel', 'certidao_trf6_criminal'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA'],
        etapas: ['Preparando consulta', 'Certidões'],
    );
    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;

    expect($dados['certidao_trf3_direta']['status'] ?? null)->toBe('Positiva')
        ->and($dados['certidao_trf3_criminal']['status'] ?? null)->toBe('Positiva')
        ->and($dados['certidao_trf6_civel_direta']['status'] ?? null)->toBe('Negativa')
        ->and($dados['certidao_trf6_criminal_direta']['status'] ?? null)->toBe('Negativa');

    Http::assertSentCount(1 + 1 + 2 * 5);
    Http::assertNotSent(fn ($req) => preg_match('#/trf[36]/certidao$#', $req->url()) === 1);
});
