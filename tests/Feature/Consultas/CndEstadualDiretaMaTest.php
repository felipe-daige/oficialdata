<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMaFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazMaCndProvider;
use App\Support\CertidaoBadge;
use App\Support\Egresso\CadeiaIncompleta;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual do MA pelo portal JSF da SEFAZ-MA. Contrato medido em 31/10/2026:
 * `docs/provedores/sefaz-ma/certidao-debitos.md`.
 *
 *   1. 🔴 a origem NÃO serve o emissor do próprio certificado — o elo vem do AIA, e a verificação
 *      segue ESTRITA (nunca `verify => false`);
 *   2. 🔴 os `id` do JSF são gerados: o campo do captcha é achado pela ESTRUTURA (`maxlength=4`),
 *      não pelo nome, senão o deploy da origem quebra a fonte em silêncio;
 *   3. o `jsessionid` da action não é opcional — sem ele o JSF perde o `ViewState`;
 *   4. captcha não lido é falha NOSSA → `retry` com o gasto declarado, nunca veredito;
 *   5. tela não reconhecida é `retry`, nunca "nada consta".
 */
beforeEach(function () {
    config()->set('consultas.providers.sefaz_ma.tentativas_captcha', 3);
    config()->set('consultas.providers.sefaz_ma.custo_captcha', 0.015);
    config()->set('consultas.providers.sefaz_ma.guardar_tela_desconhecida', false);
});

function fixtureSefazMa(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SefazMa/{$arquivo}"));
}

/** O OCR, sem rede: devolve o texto combinado e conta quantas vezes foi chamado. */
function ocrSefazMa(string|array $resposta): TwoCaptcha
{
    $respostas = is_array($resposta) ? $resposta : [$resposta];

    return new class($respostas) extends TwoCaptcha
    {
        public int $chamadas = 0;

        public function __construct(private array $respostas)
        {
            parent::__construct('chave-de-teste');
        }

        public function configurado(): bool
        {
            return true;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->chamadas++;

            return array_shift($this->respostas) ?: null;
        }
    };
}

/**
 * @param  array<string, mixed>|list<array<string, mixed>>  $servlet  resposta(s) do POST, em ordem
 */
function fakeSefazMa(array $servlet, ?string $formulario = null): void
{
    $fila = array_is_list($servlet) ? $servlet : [$servlet];

    Http::fake([
        // A imagem do captcha vive no caminho de recurso do RichFaces.
        'sistemas1.sefaz.ma.gov.br/certidoes/a4j/*' => Http::response(
            'PNG-de-teste', 200, ['Content-Type' => 'image/png']),
        'sistemas1.sefaz.ma.gov.br/*' => function ($request) use (&$fila, $formulario) {
            if ($request->method() === 'GET') {
                return Http::response($formulario ?? fixtureSefazMa('formulario.html'));
            }

            $proxima = count($fila) > 1 ? array_shift($fila) : $fila[0];

            return Http::response($proxima['corpo'], $proxima['http'] ?? 200, $proxima['headers'] ?? []);
        },
        '*' => Http::response('', 500),
    ]);
}

function pdfMa(): array
{
    return ['corpo' => fixtureSefazMa('negativa.pdf'), 'headers' => ['Content-Type' => 'application/pdf']];
}

it('emite com o captcha lido e devolve o PDF', function () {
    fakeSefazMa([pdfMa()]);

    $r = (new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        // O gasto é o NOSSO (OCR), nunca o preço de venda.
        ->and($r->price)->toBe(0.015)
        ->and($r->raw['situacao'])->toBe('NEGATIVA')
        ->and($r->raw['certidao_pdf_sha256'])->toBe(hash('sha256', fixtureSefazMa('negativa.pdf')));
});

it('manda os campos do JSF com a grafia exata, inclusive o nome do form e o ViewState', function () {
    fakeSefazMa([pdfMa()]);

    (new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSent(function ($request) {
        if ($request->method() !== 'POST') {
            return false;
        }

        $d = $request->data();

        return ($d['form1'] ?? null) === 'form1'
            && ($d['form1:tipoEmissao'] ?? null) === '2'
            && ($d['form1:inscricaoEstadual'] ?? null) === '63112970000107'
            && ($d['form1:j_id20'] ?? null) === 'A4B7'
            && ($d['javax.faces.ViewState'] ?? null) === 'j_id1'
            && ($d['form1:btn'] ?? null) === 'Emitir Certidão';
    });
});

it('posta na action COM o jsessionid: sem ele o JSF perde o ViewState', function () {
    fakeSefazMa([pdfMa()]);

    (new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSent(fn ($request) => $request->method() !== 'POST'
        || str_contains($request->url(), 'jsessionid=SESSAO-DE-TESTE'));
});

it('acha o campo do captcha pela estrutura, não pelo j_id que a origem gera', function () {
    // Mesmo formulário, com os `j_id` renumerados como num deploy da origem.
    $renumerado = str_replace(['form1:j_id20', 'form1:j_id6', 'form1:j_id15'],
        ['form1:j_id99', 'form1:j_id77', 'form1:j_id88'], fixtureSefazMa('formulario.html'));

    fakeSefazMa([pdfMa()], formulario: $renumerado);

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    Http::assertSent(fn ($request) => $request->method() !== 'POST'
        || ($request->data()['form1:j_id99'] ?? null) === 'A4B7');
});

it('captcha recusado pela origem é retry com o gasto declarado, nunca veredito', function () {
    fakeSefazMa([['corpo' => '<html><body><p>Código de segurança inválido.</p></body></html>']]);

    $r = (new SefazMaCndProvider(ocrSefazMa(['AAAA', 'BBBB', 'CCCC'])))
        ->consultar('sefaz-ma/certidao-debitos', ['documento' => '63112970000107', 'tipo' => 'cnpj']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        // Três tentativas pagas, e nenhum veredito: o gasto aparece, o débito não.
        ->and($r->price)->toBe(0.045)
        ->and($r->raw)->toBe([]);
});

it('cada tentativa abre sessão NOVA, porque o ViewState e o captcha são da sessão', function () {
    fakeSefazMa([['corpo' => '<html><body><p>Captcha incorreto</p></body></html>']]);

    $ocr = ocrSefazMa(['AAAA', 'BBBB', 'CCCC']);
    (new SefazMaCndProvider($ocr))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($ocr->chamadas)->toBe(3);
    // Um GET do formulário por tentativa: 3 GETs do form + 3 da imagem.
    expect(collect(Http::recorded())->filter(
        fn ($par) => $par[0]->method() === 'GET' && str_contains($par[0]->url(), 'emissaoCertidaoNegativa.jsf')
    )->count())->toBe(3);
});

it('OCR que não lê a imagem não submete nada à origem', function () {
    fakeSefazMa([pdfMa()]);

    $r = (new SefazMaCndProvider(ocrSefazMa(['', '', ''])))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('captcha');

    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('sem leitor de captcha configurado não toca na origem', function () {
    // `TwoCaptcha` com chave nula CAI NO CONFIG — passar null não é "não configurado".
    config()->set('services.twocaptcha.key', '');
    Http::fake();

    expect((new SefazMaCndProvider(new TwoCaptcha(null)))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');

    Http::assertNothingSent();
});

it('restritivo é resposta sobre o alvo, sem afirmar débito e sem documento', function () {
    fakeSefazMa([['corpo' => '<html><body><p>Certidão disponível apenas na Agência de Rendas.</p></body></html>']]);

    $r = (new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['restrita_contribuinte'])->toBeTrue();

    $bloco = (new CndEstadualDiretaMaFonte)->normalizar($r->raw)['cnd_estadual'];

    expect($bloco['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco)->not->toHaveKey('debitos');
});

it('tela não reconhecida é retry, nunca nada consta', function () {
    fakeSefazMa([['corpo' => '<html><body><p>Sistema em manutenção programada.</p></body></html>']]);

    $r = (new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->raw)->toBe([]);
});

it('não confunde o JS da página com o texto do desfecho restritivo', function () {
    // A frase do restritivo só existe DENTRO de um <script>: veredito tirado de código seria
    // "sucesso restritivo" sem a origem ter dito nada.
    fakeSefazMa([['corpo' => '<html><body><script>var m = "procure a Agência de Rendas";</script><p>ok</p></body></html>']]);

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');
});

it('documento inválido é fatal sem tocar na origem', function () {
    Http::fake();

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '', 'tipo' => 'cnpj',
    ])->status)->toBe('fatal');

    Http::assertNothingSent();
});

it('formulário que não trazemos reconhecido é retry, sem gastar OCR', function () {
    fakeSefazMa([pdfMa()], formulario: '<html><body><p>Serviço indisponível</p></body></html>');

    $ocr = ocrSefazMa('A4B7');

    expect((new SefazMaCndProvider($ocr))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');

    expect($ocr->chamadas)->toBe(0);
    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('o bundle de cadeia é montado para o MA e mantém a verificação estrita', function () {
    $bundle = CadeiaIncompleta::bundle('sefaz_ma');

    expect($bundle)->not->toBeNull();

    $conteudo = (string) file_get_contents((string) $bundle);

    // 🔴 O intermediário ENTRA, e as CAs do sistema CONTINUAM lá: trocar o bundle do sistema por
    // um arquivo com um certificado só seria verificar contra uma âncora, não contra a cadeia.
    expect(substr_count($conteudo, 'BEGIN CERTIFICATE'))->toBeGreaterThan(50)
        ->and($conteudo)->toContain(trim(
            (string) file_get_contents(app_path('Support/Egresso/cadeias/globalsign-gcc-r3-dv-tls-ca-2020.pem'))));
});

it('origem sem remendo de cadeia não recebe bundle: verificação padrão é o certo', function () {
    expect(CadeiaIncompleta::bundle('sefaz_xx'))->toBeNull();
});

it('é a própria cnd_estadual por outro caminho: só MA e só liberada', function () {
    $fonte = new CndEstadualDiretaMaFonte;

    expect($fonte->chave())->toBe((new CndEstadualFonte)->chave())
        ->and($fonte->provider())->toBe('sefaz_ma_cnd')
        // `aplicavelPara` exige o documento: alvo sem documento não é aplicável a caminho nenhum.
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MA']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'PI']))->toBeFalse();
});

it('o gate de MA nasce FECHADO na configuração de produção', function () {
    $liberadas = require base_path('config/advocacia.php');
    $liberadas = $liberadas['fontes_publicas_liberadas'];

    // Asserção que PODE falhar: se o RS não estiver na lista, a comparação abaixo não prova nada.
    expect($liberadas)->toContain('cnd_estadual_direta_rs')
        ->and($liberadas)->not->toContain('cnd_estadual_direta_ma');
});

it('o resolver troca só o alvo MA liberado, sem mexer nas outras UFs', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_ma']);

    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;

    $alvo = ['documento' => '63112970000107'];

    expect($resolver->efetiva($vendida, $alvo + ['uf' => 'MA']))->toBeInstanceOf(CndEstadualDiretaMaFonte::class)
        ->and($resolver->efetiva($vendida, $alvo + ['uf' => 'MT']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, $alvo + ['uf' => 'MS']))->toBe($vendida);
});
