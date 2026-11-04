<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAlFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazAlCertidaoProvider;
use App\Services\Consultas\SefazAl\CertidaoAlDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.comprovantes.arquivar', true);
});

it('AL confere o PDF original identidade escopo e datas sem ampliar para PGE', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazAl/negativa-real.txt'));
    $r = CertidaoAlDocumento::deTexto($texto, '63112970000107');
    expect($r['certidao_codigo'] ?? null)->toBe('56AC-A0C2-B761-49C4')
        ->and($r['data_emissao'])->toBe('2026-11-03')->and($r['data_validade'])->toBe('2027-01-02')
        ->and($r['escopo'])->toBe('sefaz_al_debitos_tributarios_e_obrigacoes_acessorias_todos_estabelecimentos')
        ->and(CertidaoAlDocumento::deTexto($texto, '44230464000160'))->toBeNull();
    foreach (['todos os estabelecimentos', 'obrigações acessórias', 'constatamos não existir'] as $campo) {
        expect(CertidaoAlDocumento::deTexto(str_replace($campo, '', $texto), '63112970000107'))->toBeNull();
    }
    expect(CertidaoAlDocumento::deTexto(str_replace('02/01/2027', '32/01/2027', $texto), '63112970000107'))->toBeNull();
});

it('AL arquiva somente bytes originais com hash válido e gate permanece fechado', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazAl/negativa-original.pdf'));
    $r = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    $p = app(SefazAlCertidaoProvider::class);
    expect($p->conferirEntrega($r, '44230464000160', 42)->status)->toBe('retry');
    expect($p->conferirEntrega($r + [], '63112970000107', 0)->status)->toBe('retry');
    $s = $p->conferirEntrega($r, '63112970000107', 42);
    expect($s->status)->toBe('sucesso')->and(Storage::disk('local')->get($s->raw['certidao_pdf_arquivo']))->toBe($pdf);
    $r['sha256'] = str_repeat('0', 64);
    expect($p->conferirEntrega($r, '63112970000107', 42)->status)->toBe('retry');
    expect((new CndEstadualDiretaAlFonte)->pronta())->toBeFalse()
        ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'AL', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    Http::assertNothingSent();
});

it('AL sem nó dono ou intenção não envia consulta nem usa fallback', function () {
    Http::fake();
    config()->set('rpa.sefaz_al.base_url', '');
    $p = app(SefazAlCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('fatal')
        ->and($p->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'])->status)->toBe('retry');
    Http::assertNothingSent();
});
