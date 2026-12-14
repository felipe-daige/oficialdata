<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazRrCertidaoProvider;
use App\Services\Consultas\SefazRr\CertidaoRrDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.comprovantes.arquivar', true);
});

it('RR confere o PDF original identidade escopo e datas preservando a ressalva de dados informados pelo solicitante', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazRr/negativa-real.txt'));
    $texto = preg_replace('/\s+/u', ' ', $texto);
    $r = CertidaoRrDocumento::deTexto($texto, '63112970000107');
    expect($r['certidao_codigo'] ?? null)->toBe('0170E6')
        ->and($r['data_emissao'])->toBe('2026-11-04')->and($r['data_validade'])->toBe('2027-02-02')
        ->and($r['escopo'])->toBe('sefaz_rr_tributos_obrigacoes_administrados_sefaz_sem_debitos_nao_processados')
        ->and(CertidaoRrDocumento::deTexto($texto, '44230464000160'))->toBeNull();
    foreach (['tributos/obrigações administradas', 'não foram identificadas pendências', 'não abrange débitos ainda não processados'] as $campo) {
        expect(CertidaoRrDocumento::deTexto(str_replace($campo, '', $texto), '63112970000107'))->toBeNull();
    }
    expect(CertidaoRrDocumento::deTexto(str_replace('02/02/2027', '33/02/2027', $texto), '63112970000107'))->toBeNull();
});

it('RR arquiva somente bytes originais com hash válido e gate permanece fechado', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazRr/negativa-original.pdf'));
    $r = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    $p = app(SefazRrCertidaoProvider::class);
    expect($p->conferirEntrega($r, '44230464000160', 42)->status)->toBe('retry');
    expect($p->conferirEntrega($r + [], '63112970000107', 0)->status)->toBe('retry');
    $s = $p->conferirEntrega($r, '63112970000107', 42);
    expect($s->status)->toBe('sucesso')->and(Storage::disk('local')->get($s->raw['certidao_pdf_arquivo']))->toBe($pdf);
    $r['sha256'] = str_repeat('0', 64);
    expect($p->conferirEntrega($r, '63112970000107', 42)->status)->toBe('retry');
    expect((new CndEstadualDiretaRrFonte)->pronta())->toBeFalse()
        ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'RR', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    Http::assertNothingSent();
});

it('RR sem nó dono ou intenção não envia consulta nem usa fallback', function () {
    Http::fake();
    config()->set('rpa.sefaz_rr.base_url', '');
    $p = app(SefazRrCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('fatal')
        ->and($p->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('RR prontidão do piloto é independente do gate público e recusa reutilização do solver pago', function () {
    $f = new CndEstadualDiretaRrFonte;
    config(['rpa.sefaz_rr.base_url' => 'http://rr-piloto.test', 'rpa.token' => 'token-local-teste',
        'rpa.sefaz_rr.piloto_admin' => true, 'rpa.sefaz_rr.piloto_ocr' => 'local']);
    expect($f->prontaParaPilotoAdministrativo())->toBeTrue()->and($f->pronta())->toBeFalse();
    foreach (['' => 'ausente', '2captcha' => 'limite nominal consumido'] as $modo => $motivo) {
        config(['rpa.sefaz_rr.piloto_ocr' => $modo]);
        expect($f->prontaParaPilotoAdministrativo())->toBeFalse($motivo);
    }
    config(['rpa.sefaz_rr.piloto_ocr' => 'local', 'rpa.sefaz_rr.piloto_admin' => false]);
    expect($f->prontaParaPilotoAdministrativo())->toBeFalse();
    config(['rpa.sefaz_rr.piloto_admin' => true, 'rpa.sefaz_rr.base_url' => '']);
    expect($f->prontaParaPilotoAdministrativo())->toBeFalse();
    config(['rpa.sefaz_rr.base_url' => 'http://rr-piloto.test', 'rpa.token' => '']);
    expect($f->prontaParaPilotoAdministrativo())->toBeFalse();
    Http::assertNothingSent();
});

it('RR aceita qualquer CNPJ válido desde 09/12/2026 e manda a razão social do alvo ao robô', function () {
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_rr.base_url', 'http://rpa-rr.test');
    Illuminate\Support\Facades\Http::fake(['rpa-rr.test/*' => Illuminate\Support\Facades\Http::response(['estado' => 'FALHA', 'codigo' => 'RR_EMISSAO_INDETERMINADA_SEM_REENVIO'])]);
    $f = new App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte;
    $alvo = ['uf' => 'RR', 'documento' => '19131243000197', 'razao_social' => 'ACME COMERCIO LTDA'];
    expect($f->aplicavelPara($alvo))->toBeTrue()->and($f->params($alvo)['razao_social'])->toBe('ACME COMERCIO LTDA')
        ->and($f->aplicavelPara(['uf' => 'RR', 'documento' => '19131243000198']))->toBeFalse();
    $r = app(App\Services\Consultas\Providers\SefazRrCertidaoProvider::class)->consultar('', $f->params($alvo)
        + ['pedido_id' => (string) Illuminate\Support\Str::uuid(), 'responsavel_api_id' => '1']);
    expect($r->status)->toBe('retry');
    Illuminate\Support\Facades\Http::assertSent(fn ($req) => $req['documento'] === '19131243000197' && $req['nome'] === 'ACME COMERCIO LTDA');
    expect(app(App\Services\Consultas\Providers\SefazRrCertidaoProvider::class)->consultar('', ['documento' => '19131243000198',
        'pedido_id' => (string) Illuminate\Support\Str::uuid(), 'responsavel_api_id' => '1'])->status)->toBe('fatal');
});
