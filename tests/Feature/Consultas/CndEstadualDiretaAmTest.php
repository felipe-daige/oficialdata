<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAmFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazAmCertidaoProvider;
use App\Services\Consultas\SefazAm\CertidaoAmDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_am.base_url', 'http://rpa-am.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('consultas.comprovantes.paginas_origem.arquivar', true);
});

it('AM confere HTML latino CNPJ datas e cobertura conjunta sem ampliar produto', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazAm/negativa-real.txt'));
    $html = mb_convert_encoding('<pre>'.$texto.'</pre>', 'ISO-8859-1', 'UTF-8');
    $dados = CertidaoAmDocumento::deHtml($html, '63112970000107');
    expect($dados['certidao_codigo'] ?? null)->toBe('59141963')
        ->and($dados['data_emissao'])->toBe('2026-11-03')->and($dados['data_validade'])->toBe('2026-12-03')
        ->and($dados['escopo'])->toBe('sefaz_e_divida_ativa_pge_debitos_fiscais_em_atraso');
    foreach (['44230464000160', '123'] as $alvo) {
        expect(CertidaoAmDocumento::deHtml($html, $alvo))->toBeNull();
    }
    foreach (['PGE', 'SEFAZ', 'CERTIDÃO NEGATIVA DE DÉBITOS'] as $campo) {
        expect(CertidaoAmDocumento::deTexto(str_replace($campo, '', $texto), '63112970000107'))->toBeNull();
    }
    expect(CertidaoAmDocumento::deTexto(str_replace('03/11/2026', '31/11/2026', $texto), '63112970000107'))->toBeNull();
});

it('AM não inicia transporte sem alvo responsabilidade intenção URL ou gate homologado', function () {
    Http::fake();
    $provider = app(SefazAmCertidaoProvider::class);
    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('fatal');
    expect((new CndEstadualDiretaAmFonte)->pronta())->toBeFalse()
        ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'AM', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_am.base_url', '');
    expect($provider->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('AM confere impressão Chromium real por segunda leitura quando texto nativo longo está incorreto', function () {
    $html = file_get_contents(base_path('tests/Fixtures/SefazAm/negativa-original.html'));
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazAm/impressao-derivada.pdf'));
    $nativo = App\Services\Consultas\Pdf\TextoPdf::melhorEsforco($pdf, true);
    expect(strlen($nativo))->toBeGreaterThan(200)
        ->and(CertidaoAmDocumento::deTexto($nativo, '44230464000160'))->toBeNull();
    Http::fake(['rpa-am.test/sefaz-am/certidao' => Http::response([
        'estado' => 'SUCESSO', 'posts' => 1, 'formato_original' => 'HTML',
        'html_content_type' => 'text/html;charset=ISO-8859-1', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf),
    ])]);
    $r = app(SefazAmCertidaoProvider::class)->consultar('', ['documento' => '44230464000160',
        'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42']);
    expect($r->status)->toBe('sucesso')->and($r->raw['certidao_codigo'])->toBe('59142062')
        ->and($r->raw['documento_pdf_tipo'])->toBe('impressao_derivada')
        ->and(Storage::disk('local')->get($r->raw['documento_original_arquivo']))->toBe($html)
        ->and(Storage::disk('local')->get($r->raw['certidao_pdf_arquivo']))->toBe($pdf);
    Http::assertSentCount(1);
});

it('AM distingue falha antes do envio de ato que exige conferência', function (
    string $codigo,
    int $posts,
    bool $semRetentativa,
    string $mensagem,
) {
    Http::fake(['rpa-am.test/sefaz-am/certidao' => Http::response([
        'estado' => 'FALHA', 'codigo' => $codigo, 'posts' => $posts,
    ])]);

    $r = app(SefazAmCertidaoProvider::class)->consultar('', ['documento' => '63112970000107',
        'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->semRetentativa)->toBe($semRetentativa)
        ->and($r->mensagem)->toContain($mensagem);
    Http::assertSentCount(1);
})->with([
    'sem envio' => ['AM_NADA_ENVIADO', 0, false, 'Nenhum pedido foi enviado'],
    'após envio' => ['ATO_AM_A_CONFERIR_SEM_REPETICAO', 1, true, 'confira o pedido anterior'],
    'contagem divergente' => ['AM_NADA_ENVIADO', 1, true, 'confira o pedido anterior'],
]);
