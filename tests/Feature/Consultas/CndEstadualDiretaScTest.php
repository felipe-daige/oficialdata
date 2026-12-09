<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazScCertidaoProvider;
use App\Services\Consultas\SefazSc\CertidaoScDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.comprovantes.arquivar', true);
});

it('SC confere o PDF original identidade escopo e datas sem ampliar para PGE', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSc/negativa-real.txt'));
    $texto = preg_replace('/\s+/u', ' ', $texto);
    $r = CertidaoScDocumento::deTexto($texto, '63112970000107');
    expect($r['certidao_codigo'] ?? null)->toBe('260140514066776')
        ->and($r['data_emissao'])->toBe('2026-11-04')->and($r['data_validade'])->toBe('2027-05-03')
        ->and($r['escopo'])->toBe('sefaz_sc_tributos_divida_ativa_demais_debitos_administrados_sefaz')
        ->and(CertidaoScDocumento::deTexto($texto, '44230464000160'))->toBeNull();
    foreach (['tributos, dívida ativa', 'não constam, na presente data, pendências', 'Solicitante sem inscrição'] as $campo) {
        expect(CertidaoScDocumento::deTexto(str_replace($campo, '', $texto), '63112970000107'))->toBeNull();
    }
    expect(CertidaoScDocumento::deTexto(str_replace('03/05/2027', '33/05/2027', $texto), '63112970000107'))->toBeNull();
});

it('SC arquiva somente bytes originais com hash válido e gate permanece fechado', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSc/negativa-original.pdf'));
    $r = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    $p = app(SefazScCertidaoProvider::class);
    expect($p->conferirEntrega($r, '44230464000160', 42)->status)->toBe('retry');
    expect($p->conferirEntrega($r + [], '63112970000107', 0)->status)->toBe('retry');
    $s = $p->conferirEntrega($r, '63112970000107', 42);
    expect($s->status)->toBe('sucesso')->and(Storage::disk('local')->get($s->raw['certidao_pdf_arquivo']))->toBe($pdf);
    $r['sha256'] = str_repeat('0', 64);
    expect($p->conferirEntrega($r, '63112970000107', 42)->status)->toBe('retry');
    expect((new CndEstadualDiretaScFonte)->pronta())->toBeFalse()
        ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'SC', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    Http::assertNothingSent();
});

it('SC sem nó dono ou intenção não envia consulta nem usa fallback', function () {
    Http::fake();
    config()->set('rpa.sefaz_sc.base_url', '');
    $p = app(SefazScCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('fatal')
        ->and($p->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('SC aceita qualquer CNPJ válido desde 09/12/2026 e recusa DV inválido sem chamar o robô', function () {
    expect(App\Services\Consultas\Providers\SefazScCertidaoProvider::documentoAceito('19131243000197'))->toBeTrue()
        ->and(App\Services\Consultas\Providers\SefazScCertidaoProvider::documentoAceito('19131243000198'))->toBeFalse()
        ->and((new App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte)->aplicavelPara(['uf' => 'SC', 'documento' => '19131243000197']))->toBeTrue()
        ->and((new App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte)->aplicavelPara(['uf' => 'SC', 'documento' => '12345678909']))->toBeFalse();
    Illuminate\Support\Facades\Http::fake();
    expect(app(App\Services\Consultas\Providers\SefazScCertidaoProvider::class)->consultar('', ['documento' => '19131243000198',
        'pedido_id' => (string) Illuminate\Support\Str::uuid(), 'responsavel_api_id' => '1'])->status)->toBe('fatal');
    Illuminate\Support\Facades\Http::assertNothingSent();
});

it('na tela (não só na API) o SC aberto sai pelo robô próprio', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte::GATE]);
    config()->set('rpa.sefaz_sc.base_url', 'http://rpa-cjf:3024');
    $r = app(App\Services\Consultas\CaminhoDiretoResolver::class);
    $alvo = ['uf' => 'SC', 'documento' => '19131243000197', 'cnpj' => '19131243000197'];
    expect($r->efetiva(new App\Services\Consultas\Fontes\CndEstadualFonte, $alvo))->toBeInstanceOf(App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect(app(App\Services\Consultas\CaminhoDiretoResolver::class)->efetiva(new App\Services\Consultas\Fontes\CndEstadualFonte, $alvo))
        ->toBeInstanceOf(App\Services\Consultas\Fontes\CndEstadualFonte::class);
});
