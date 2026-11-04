<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaCeFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazCeCertidaoProvider;
use App\Services\Consultas\SefazCe\CertidaoCeDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_ce.base_url', 'http://rpa-ce.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('consultas.comprovantes.paginas_origem.arquivar', true);
});

it('CE exige alvo, datas e negativa CADINE no original e na impressão medidos', function () {
    $html = file_get_contents(base_path('tests/Fixtures/SefazCe/negativa-original.html'));
    $texto = file_get_contents(base_path('tests/Fixtures/SefazCe/negativa-real.txt'));
    $r = CertidaoCeDocumento::deHtml($html, '63112970000107');
    expect($r['certidao_codigo'] ?? null)->toBe('202626503910')
        ->and($r['data_emissao'])->toBe('2026-11-03')->and($r['data_validade'])->toBe('2027-01-02')
        ->and($r['escopo'])->toBe('cadine_fazenda_publica_estadual')
        ->and(CertidaoCeDocumento::deTexto($texto, '63112970000107'))->toBe($r)
        ->and(CertidaoCeDocumento::deHtml($html, '44230464000160'))->toBeNull();
    foreach (['CADINE', 'verificou-se nada existir', 'Procuradoria Geral do Estado'] as $s) {
        expect(CertidaoCeDocumento::deHtml(str_replace($s, '', $html), '63112970000107'))->toBeNull();
    }
    expect(CertidaoCeDocumento::deHtml(str_replace('02/01/2027', '32/01/2027', $html), '63112970000107'))->toBeNull();
});

it('CE preserva os dois formatos com hashes e identidade conferidos, sem gate aberto', function () {
    $html = file_get_contents(base_path('tests/Fixtures/SefazCe/negativa-original.html'));
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazCe/impressao-derivada.pdf'));
    $r = app(SefazCeCertidaoProvider::class)->conferirEntrega(['estado' => 'SUCESSO', 'posts' => 1,
        'formato_original' => 'HTML', 'pdf_tipo' => 'IMPRESSAO_DERIVADA', 'html_content_type' => 'text/html;charset=UTF-8',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)], '63112970000107', 42);
    expect($r->status)->toBe('sucesso')->and($r->raw['documento_formato_original'])->toBe('html')
        ->and(Storage::disk('local')->get($r->raw['documento_original_arquivo']))->toBe($html)
        ->and(Storage::disk('local')->get($r->raw['certidao_pdf_arquivo']))->toBe($pdf)
        ->and((new CndEstadualDiretaCeFonte)->pronta())->toBeFalse();
    Http::assertNothingSent();
});

it('CE não envia pedido sem identidade homologada dono intenção e nó explícito', function () {
    Http::fake();
    $p = app(SefazCeCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('fatal');
    expect(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'CE', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_ce.base_url', '');
    expect($p->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('CE distingue bytes reais do terceiro e recusa atribuí-los ao pedido próprio', function () {
    $html = file_get_contents(base_path('tests/Fixtures/SefazCe/terceiro-original.html'));
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazCe/terceiro-derivado.pdf'));
    $r = ['estado' => 'SUCESSO', 'posts' => 1, 'formato_original' => 'HTML',
        'html_content_type' => 'text/html;charset=UTF-8', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    $provider = app(SefazCeCertidaoProvider::class);
    expect($provider->conferirEntrega($r, '63112970000107', 42)->status)->toBe('retry');
    $terceiro = $provider->conferirEntrega($r, '44230464000160', 42);
    expect($terceiro->status)->toBe('sucesso')->and($terceiro->raw['certidao_codigo'])->toBe('202626504739')
        ->and($terceiro->raw['documento'])->toBe('44230464000160')
        ->and(Storage::disk('local')->get($terceiro->raw['documento_original_arquivo']))->toBe($html);
});
