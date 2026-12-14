<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRoFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazRoCertidaoProvider;
use App\Services\Consultas\SefazRo\CertidaoRoDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Texto e HTML reais da primeira emissão (09/12/2026, CNPJ da casa), reduzidos ao que o leitor usa.
function htmlRoReal(string $doc = '63112970000107'): string
{
    return '<html><body><p>Governo do Estado de Rondônia</p><p>CERTIDÃO NEGATIVA DE TRIBUTOS ESTADUAIS</p>'
        .'<table><tr><td>Certidão Número:</td><td>20265599919863</td></tr><tr><td>Código de Controle:</td><td>599919863</td></tr>'
        .'<tr><td>CNPJ/CPF:</td><td>'.$doc.'</td></tr></table>'
        .'<p>certifica, que na presente data NÃO CONSTAM débitos vencidos do interessado relativos a tributos estaduais</p>'
        .'<table><tr><td>Emitida em.:</td><td>09/12/2026 13:11:55</td></tr><tr><td>Validade....:</td><td>09/03/2027</td></tr></table></body></html>';
}

it('lê a negativa real do RO: número, controle, datas e alvo', function () {
    $d = CertidaoRoDocumento::deHtml(htmlRoReal(), '63112970000107');
    expect($d)->not->toBeNull()->and($d['situacao'])->toBe('NEGATIVA')
        ->and($d['certidao_codigo'])->toBe('20265599919863')->and($d['codigo_controle'])->toBe('599919863')
        ->and($d['data_emissao'])->toBe('2026-12-09')->and($d['data_validade'])->toBe('2027-03-09');
    expect(CertidaoRoDocumento::deHtml(htmlRoReal(), '19131243000197'))->toBeNull()
        ->and(CertidaoRoDocumento::deHtml(str_replace('NÃO CONSTAM', 'CONSTAM', htmlRoReal()), '63112970000107'))->toBeNull()
        ->and(CertidaoRoDocumento::deHtml(str_replace('09/03/2027', '31/02/2027', htmlRoReal()), '63112970000107'))->toBeNull();
});

it('RO aberto vai ao robô para CNPJ e CPF; gate fechado ou sem endereço volta à revenda', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaRoFonte::GATE]);
    config()->set('rpa.sefaz_ro.base_url', 'http://rpa-cjf:3029');
    $r = app(CaminhoDiretoResolver::class);
    foreach (['63112970000107', '52998224725'] as $doc) {
        expect($r->efetiva(new CndEstadualFonte, ['uf' => 'RO', 'documento' => $doc]))->toBeInstanceOf(CndEstadualDiretaRoFonte::class);
    }
    config()->set('rpa.sefaz_ro.base_url', '');
    expect(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'RO', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
});

it('provider RO recusa documento inválido sem chamar o robô e não aceita retorno sem certidão', function () {
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_ro.base_url', 'http://rpa-ro.test');
    Http::fake(['rpa-ro.test/*' => Http::response(['estado' => 'FALHA', 'codigo' => 'RO_RESULTADO_NAO_CONFERIDO_SEM_REENVIO'])]);
    $p = app(SefazRoCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '63112970000108', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '1'])->status)->toBe('fatal');
    Http::assertNothingSent();
    expect($p->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '1'])->status)->toBe('retry');
    // O host conta: sem o mapeamento em `RpaClient::baseUrlDe` o pedido ia ao nó principal (404 em produção, 10/12/2026).
    Http::assertSent(fn ($req) => $req->url() === 'http://rpa-ro.test/sefaz-ro/certidao' && $req['documento'] === '63112970000107');
    $html = htmlRoReal();
    expect($p->conferirEntrega(['estado' => 'SUCESSO', 'formato_original' => 'HTML', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode('%PDF-1.4 sem texto'), 'sha256' => hash('sha256', '%PDF-1.4 sem texto')], '63112970000107', 1)->status)->toBe('retry');
});

it('provider RO aceita o HTML e a impressão reais e arquiva os dois', function () {
    Illuminate\Support\Facades\Storage::fake('local');
    $html = file_get_contents(base_path('tests/Fixtures/SefazRo/negativa-original.html'));
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazRo/negativa-impressao.pdf'));
    $r = app(SefazRoCertidaoProvider::class)->conferirEntrega(['estado' => 'SUCESSO', 'formato_original' => 'HTML', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)], '63112970000107', 42);
    expect($r->status)->toBe('sucesso')->and($r->raw['certidao_codigo'])->toBe('20265599920079')
        ->and($r->raw['data_validade'])->toBe('2027-03-10')->and($r->raw['documento_formato_original'])->toBe('html')
        ->and(Illuminate\Support\Facades\Storage::disk('local')->get($r->raw['documento_original_arquivo']))->toBe($html)
        ->and(Illuminate\Support\Facades\Storage::disk('local')->get($r->raw['certidao_pdf_arquivo']))->toBe($pdf);
    $bloco = (new CndEstadualDiretaRoFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['status'])->toBe('Negativa')->and($bloco['uf'])->toBe('RO')->and($bloco['mensagem'])->not->toContain('—');
    expect(app(SefazRoCertidaoProvider::class)->conferirEntrega(['estado' => 'SUCESSO', 'formato_original' => 'HTML', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)], '19131243000197', 42)->status)->toBe('retry');
});
