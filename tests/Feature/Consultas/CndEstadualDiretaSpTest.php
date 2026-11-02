<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazSpCertidaoProvider;
use App\Services\Consultas\SefazSp\CertidaoSpDocumento;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_sp.base_url', 'http://rpa-sp.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

function contextoSpReal(): array
{
    return ['documento_base_origem' => '63112970', 'data_emissao_origem' => '02/11/2026 01:24:10'];
}

function envelopeSpReal(): array
{
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.pdf'));

    return contextoSpReal() + ['estado' => 'SUCESSO', 'origem_respondeu' => true,
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
}

it('confere o PDF real com a data do link da origem sem interpretar fevereiro', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.txt'));
    $r = CertidaoSpDocumento::deTexto($texto, '63112970000107', contextoSpReal());
    expect($r)->not->toBeNull()->and($r['certidao_codigo'])->toBe('8843B540B02C7')
        ->and($r['data_emissao'])->toBe('2026-11-02')->and($r['data_validade'])->toBe('2027-01-31')
        ->and($r['data_emissao_pdf_original'])->toBe('11/02/2026 01:24:10')
        ->and($r['data_emissao_origem_original'])->toBe('02/11/2026 01:24:10')
        ->and($r['data_conferida_com_origem'])->toBeTrue()
        ->and($r['abrange_matriz_filiais'])->toBeTrue();
});

it('sem contexto pareado nunca deduz formato ou validade do original', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.txt'));
    foreach ([[], ['documento_base_origem' => '63112970'],
        [...contextoSpReal(), 'documento_base_origem' => '19131243'],
        [...contextoSpReal(), 'data_emissao_origem' => '11/02/2026 01:24:10'],
        [...contextoSpReal(), 'data_emissao_origem' => '31/02/2026 01:24:10'],
        [...contextoSpReal(), 'data_emissao_origem' => '02/11/2026 01:24:11']] as $contexto) {
        expect(CertidaoSpDocumento::deTexto($texto, '63112970000107', $contexto))->toBeNull();
    }
});

it('recusa positiva outro alvo escopo incompleto e prazo ou data modificados', function () {
    $t = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.txt'));
    foreach ([str_replace('CERTIDÃO NEGATIVA', 'CERTIDÃO POSITIVA', $t),
        str_replace('63.112.970', '19.131.243', $t), str_replace('(PGE)', '(OUTRO)', $t),
        str_replace('90 dias', '180 dias', $t), str_replace('11/02/2026', '02/11/2026', $t),
        str_replace('não constam pendências', 'constam pendências', $t), 'Em processamento'] as $texto) {
        expect(CertidaoSpDocumento::deTexto($texto, '63112970000107', contextoSpReal()))->toBeNull();
    }
});

it('provider confere bytes e normaliza SFP PGE e datas sem mudar o original', function () {
    $env = envelopeSpReal();
    expect($env['sha256'])->toBe('47ccb5f450ba25838bb51d10ed1bad6b4977c45ec774943bb4caab7abb88cea6');
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($env)]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($r->raw['data_emissao'])->toBe('2026-11-02')
        ->and($r->raw['data_validade'])->toBe('2027-01-31')
        ->and($r->raw['certidao_pdf_base64'])->toBe($env['pdf_base64']);
    $bloco = (new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['uf'])->toBe('SP')->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('SFP')->toContain('PGE')->toContain('mês/dia/ano')
        ->and($bloco['data_validade'])->toBe('2027-01-31')
        ->and($bloco['validade_calculada'])->toBeTrue()
        ->and($bloco['comprovante_sha256'])->toBe($env['sha256']);
    Http::assertSentCount(1);
});

it('sem data pareada PDF ou hash confiáveis não atribui veredito nem cai na revenda', function () {
    $r = envelopeSpReal();
    foreach ([[...$r, 'data_emissao_origem' => ''], [...$r, 'sha256' => 'incorreto'],
        [...$r, 'pdf_base64' => base64_encode('<html>Erro500</html>')]] as $env) {
        Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($env)]);
        $resposta = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
        expect($resposta->status)->toBe('retry')->and($resposta->raw['situacao'] ?? null)->toBeNull();
        Http::assertSentCount(1);
    }
    expect((new CndEstadualDiretaSpFonte)->normalizar(['situacao' => 'NEGATIVA']))->toBe([]);
});

it('preserva chave preço cota gate UF e recusa serviço vazio ou alvo não medido', function () {
    $fonte = new CndEstadualFonte;
    $resolver = app(CaminhoDiretoResolver::class);
    $alvo = ['uf' => 'SP', 'cnpj' => '63112970000107'];
    expect($resolver->efetiva($fonte, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
    $sp = $resolver->efetiva($fonte, $alvo);
    expect($sp)->toBeInstanceOf(CndEstadualDiretaSpFonte::class)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($sp->chave())->toBe('cnd_estadual')->and($sp->custoCreditos())->toBe($fonte->custoCreditos())
        ->and($resolver->efetiva($fonte, ['uf' => 'PE', 'cnpj' => $alvo['cnpj']]))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_sp.base_url', '');
    expect($resolver->efetiva($fonte, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    expect(app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    foreach (['19131243000197', '12345678909', 'AA112970000107'] as $doc) {
        expect(app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => $doc])->status)->toBe('fatal');
    }
    Http::assertNothingSent();
});

it('job SP não repete falha ambígua ou timeout nem abre pendência automática', function (bool $timeout) {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
    config()->set('consultas.retry.auto.cooldown_segundos', 0);
    $pedidos = 0;
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => function () use (&$pedidos, $timeout) {
        $pedidos++;
        if ($timeout) {
            throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida');
        }

        return Http::response(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO']);
    }]);
    [$lote, $participante, $user] = montarLoteParticipante();
    \App\Jobs\ProcessarConsultaJob::dispatchSync(loteId: $lote, alvoTipo: 'participante',
        alvoId: $participante, userId: $user, tabId: 'sp-teste', consultasIncluidas: ['cnd_estadual'],
        alvo: ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'uf' => 'SP'],
        etapas: ['Preparando consulta', 'Certidão estadual']);
    expect($pedidos)->toBe(1)->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
})->with(['falha' => false, 'timeout' => true]);

it('aceita o segundo alvo autorizado no transporte mas recusa PDF do CNPJ próprio', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopeSpReal())]);
    expect(app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '44230464000160'])->status)->toBe('retry');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['documento'] === '44230464000160'
        && \Illuminate\Support\Str::isUuid($r['pedido_id']));
});

it('confere original SP do terceiro com CNPJ base e data pareada sem trocar alvos', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-brasil-salomao.pdf'));
    $contexto = ['documento_base_origem' => '44230464', 'data_emissao_origem' => '02/11/2026 14:37:15'];
    $sha = hash('sha256', $pdf);
    expect($sha)->toBe('b05967a5322554030abdcd534e453a5075ead7bc61697ef74e20afbe5083237c');
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($contexto + [
        'estado' => 'SUCESSO', 'origem_respondeu' => true, 'pdf_base64' => base64_encode($pdf), 'sha256' => $sha,
    ])]);
    $provider = app(SefazSpCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => '44230464000160']);
    expect($r->status)->toBe('sucesso')->and($r->raw['documento_base'])->toBe('44230464')
        ->and($r->raw['certidao_codigo'])->toBe('83234F183084B')
        ->and($r->raw['data_emissao'])->toBe('2026-11-02')
        ->and($r->raw['data_validade'])->toBe('2027-01-31')
        ->and($r->raw['validade_calculada'])->toBeTrue()
        ->and($r->raw['abrange_matriz_filiais'])->toBeTrue();
    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertSentCount(2);
});
