<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAlFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Fontes\CndEstadualPropriaFonte;
use App\Services\Consultas\Providers\SefazAlCertidaoProvider;
use App\Services\Consultas\SefazAl\CertidaoAlDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

it('AL lê também a negativa emitida para CPF', function () {
    $texto = str_replace('o CNPJ: 63.112.970/0001-07', 'o CPF: 529.982.247-25', file_get_contents(base_path('tests/Fixtures/SefazAl/negativa-real.txt')));
    $r = CertidaoAlDocumento::deTexto($texto, '52998224725');
    expect($r['situacao'] ?? null)->toBe('NEGATIVA')->and($r['tipo_consulta'])->toBe('cpf')
        ->and(CertidaoAlDocumento::deTexto($texto, '63112970000107'))->toBeNull();
});

it('AL arquiva somente bytes originais com hash válido', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazAl/negativa-original.pdf'));
    $r = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    $p = app(SefazAlCertidaoProvider::class);
    expect($p->conferirEntrega($r, '44230464000160', 42)->status)->toBe('retry');
    expect($p->conferirEntrega($r + [], '63112970000107', 0)->status)->toBe('retry');
    $s = $p->conferirEntrega($r, '63112970000107', 42);
    expect($s->status)->toBe('sucesso')->and(Storage::disk('local')->get($s->raw['certidao_pdf_arquivo']))->toBe($pdf);
    $r['sha256'] = str_repeat('0', 64);
    expect($p->conferirEntrega($r, '63112970000107', 42)->status)->toBe('retry');
    Http::assertNothingSent();
});

it('AL abre com gate e endereço, para qualquer CNPJ ou CPF, na tela e na API', function () {
    expect((new CndEstadualDiretaAlFonte)->pronta())->toBeFalse()
        ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, ['uf' => 'AL', 'documento' => '63112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_al']);
    config()->set('rpa.sefaz_al.base_url', 'http://rpa-cjf:3027');
    $fonte = new CndEstadualDiretaAlFonte;
    expect($fonte->pronta())->toBeTrue()->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
    foreach (['11222333000181', '52998224725'] as $doc) {
        $alvo = ['uf' => 'AL', 'documento' => $doc];
        expect($fonte->aplicavelPara($alvo))->toBeTrue()
            ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, $alvo)->provider())->toBe('sefaz_al_certidao')
            ->and(app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualPropriaFonte, $alvo)->provider())->toBe('sefaz_al_certidao');
    }
    expect($fonte->aplicavelPara(['uf' => 'AL', 'documento' => '11222333000182']))->toBeFalse();
});

it('AL sem nó dono ou intenção não envia consulta nem usa fallback', function () {
    Http::fake();
    config()->set('rpa.sefaz_al.base_url', '');
    $p = app(SefazAlCertidaoProvider::class);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('fatal')
        ->and($p->consultar('', ['documento' => '63112970000107', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('AL traduz a recusa da origem e o captcha não concluído em falha final sem cobrança', function () {
    config()->set('rpa.sefaz_al.base_url', 'http://rpa-cjf:3027');
    config()->set('rpa.token', 'token-local-al');
    $p = app(SefazAlCertidaoProvider::class);
    $params = ['documento' => '529.982.247-25', 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '42'];
    Http::fake(['*/sefaz-al/certidao' => Http::sequence()
        ->push(['estado' => 'FALHA', 'codigo' => 'AL_NAO_EMITIU', 'origem_respondeu' => true, 'mensagem_origem' => 'Existem pendências.'])
        ->push(['estado' => 'FALHA', 'codigo' => 'AL_CAPTCHA_NAO_CONCLUIDO_SEM_EMISSAO'])
        ->push(['estado' => 'FALHA', 'codigo' => 'AL_ATO_INDETERMINADO_CONFERIR_CHECKPOINT_SEM_REEMISSAO'])]);
    $recusa = $p->consultar('', $params);
    expect($recusa->status)->toBe('fatal')->and($recusa->billable)->toBeFalse()->and($recusa->origemRespondeu)->toBeTrue()
        ->and($recusa->mensagem)->toContain('Existem pendências.');
    $captcha = $p->consultar('', $params);
    expect($captcha->status)->toBe('fatal')->and($captcha->billable)->toBeFalse()->and($captcha->mensagem)->toContain('nada foi emitido');
    expect($p->consultar('', $params)->status)->toBe('retry');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sefaz-al/certidao') && $r['documento'] === '52998224725' && $r['responsavel_id'] === '42');
    expect($p->consultar('', ['documento' => '52998224726'] + $params)->status)->toBe('fatal');
    Http::assertSentCount(3);
});
