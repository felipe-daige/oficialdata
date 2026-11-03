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
 * O portal do MA em TRÊS passos, como medido em 31/10/2026:
 *
 *   1. `GET` → formulário (emissão por Inscrição Estadual, campo `inscricaoEstadual` de 9);
 *   2. `POST` A4J com o gatilho do RÁDIO → parcial com o campo trocado para `cpfCnpj` de 14;
 *   3. `POST` A4J com o gatilho de EMISSÃO → parcial que diz, na condição do `oncomplete`, se há
 *      documento para buscar; havendo, um `POST` final com o submit escondido entrega o PDF.
 *
 * @param  array<string, mixed>|list<array<string, mixed>>  $servlet  resposta(s) do POST final
 */
function fakeSefazMa(
    array $servlet,
    ?string $formulario = null,
    ?string $parcial = null,
    ?string $emissao = null,
    ?string $solverCaptcha = 'A4B7',
): void {
    $fila = array_is_list($servlet) ? $servlet : [$servlet];

    Http::fake([
        'capsolver.test/createTask' => Http::response($solverCaptcha === null
            ? ['errorId' => 1, 'errorCode' => 'CAPTCHA_UNSOLVABLE']
            : ['errorId' => 0, 'status' => 'ready', 'solution' => ['text' => $solverCaptcha]]),
        'sistemas1.sefaz.ma.gov.br/certidoes/a4j/s/*' => Http::response(
            'PNG-de-teste', 200, ['Content-Type' => 'image/png']),
        'sistemas1.sefaz.ma.gov.br/*' => function ($request) use (&$fila, $formulario, $parcial, $emissao) {
            if ($request->method() === 'GET') {
                return Http::response($formulario ?? fixtureSefazMa('formulario.html'));
            }

            $dados = $request->data();

            // Os passos de A4J não consomem a fila: nenhum deles é o documento.
            if (array_key_exists('AJAXREQUEST', $dados)) {
                return Http::response(
                    array_key_exists('form1:j_id28', $dados) || array_key_exists('form1:emitir', $dados)
                        ? ($emissao ?? fixtureSefazMa('parcial-emissao-liberada.html'))
                        : ($parcial ?? fixtureSefazMa('parcial-cpf-cnpj.html')));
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
            // 🔴 Depois do passo de AJAX o campo é `cpfCnpj`, não `inscricaoEstadual` — foi isto
            // que fez o servlet da origem estourar nos dois atos de 31/10/2026.
            && ($d['form1:cpfCnpj'] ?? null) === '63112970000107'
            && ! array_key_exists('form1:inscricaoEstadual', $d)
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
    // A recusa chega no passo de EMISSÃO (A4J), não no POST do documento: é ali que a origem
    // confere o código.
    fakeSefazMa([pdfMa()], emissao: '<html><body><p>Código de segurança inválido.</p></body></html>');

    $r = (new SefazMaCndProvider(ocrSefazMa(['AAAA', 'BBBB', 'CCCC'])))
        ->consultar('sefaz-ma/certidao-debitos', ['documento' => '63112970000107', 'tipo' => 'cnpj']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        // Três tentativas pagas, e nenhum veredito: o gasto aparece, o débito não.
        ->and($r->price)->toBe(0.045)
        ->and($r->raw)->toBe([]);
});

it('cada tentativa abre sessão NOVA, porque o ViewState e o captcha são da sessão', function () {
    fakeSefazMa([pdfMa()], emissao: '<html><body><p>Captcha incorreto</p></body></html>');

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

it('OCR que não lê a imagem não pede a certidão', function () {
    fakeSefazMa([pdfMa()]);

    $r = (new SefazMaCndProvider(ocrSefazMa(['', '', ''])))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('captcha');

    // Os passos de A4J saem (são de graça e vêm antes), mas nada é submetido com o captcha.
    Http::assertNotSent(fn ($request) => $request->method() === 'POST'
        && ! array_key_exists('AJAXREQUEST', $request->data()));
});

/*
 * ———————————————————————————————————————————————————————————————————————————————————————————
 * O que o PRIMEIRO ATO ensinou (31/10/2026): a origem ESTOURA sem o passo de AJAX do rádio.
 * ———————————————————————————————————————————————————————————————————————————————————————————
 */

it('seleciona CPF/CNPJ pelo passo de AJAX antes de pedir a certidão', function () {
    fakeSefazMa([pdfMa()]);

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    // 🔴 O passo manda o container como AJAXREQUEST e o componente de origem como parâmetro, os
    // dois lidos do `onclick` do próprio rádio — renumerar `j_id` no deploy da origem não quebra.
    Http::assertSent(function ($request) {
        $d = $request->data();

        return $request->method() === 'POST'
            && ($d['AJAXREQUEST'] ?? null) === 'form1:j_id6'
            && ($d['form1:j_id15'] ?? null) === 'form1:j_id15'
            && ($d['form1:tipoEmissao'] ?? null) === '2';
    });

    // Três POSTs: o do rádio, o da emissão e o do documento — nenhum a mais.
    expect(collect(Http::recorded())->filter(fn ($par) => $par[0]->method() === 'POST')->count())->toBe(3);
});

it('o passo de AJAX acompanha a renumeração dos j_id da origem', function () {
    $renumerado = str_replace(['form1:j_id6', 'form1:j_id15'], ['form1:j_id61', 'form1:j_id62'],
        fixtureSefazMa('formulario.html'));

    fakeSefazMa([pdfMa()], formulario: $renumerado);

    (new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && ($request->data()['AJAXREQUEST'] ?? null) === 'form1:j_id61'
        && ($request->data()['form1:j_id62'] ?? null) === 'form1:j_id62');
});

it('o passo de AJAX não gasta OCR quando a origem não responde a ele', function () {
    // A origem devolve erro no passo de AJAX: seguimos para o formulário de antes, e o desfecho
    // é `retry` — mas o OCR já foi gasto, então a ORDEM importa: AJAX primeiro, OCR depois.
    Http::fake([
        'sistemas1.sefaz.ma.gov.br/certidoes/a4j/*' => Http::response('PNG', 200, ['Content-Type' => 'image/png']),
        'sistemas1.sefaz.ma.gov.br/*' => function ($request) {
            if ($request->method() === 'GET') {
                return Http::response(fixtureSefazMa('formulario.html'));
            }

            return Http::response('<html><body><p>Ocorreu um erro de sistema.</p></body></html>');
        },
        '*' => Http::response('', 500),
    ]);

    $ocr = ocrSefazMa(['A4B7', 'C9D2', 'E1F3']);

    expect((new SefazMaCndProvider($ocr))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');

    // Uma leitura por tentativa, e o passo de AJAX de cada tentativa não cobra nada.
    expect($ocr->chamadas)->toBe(1);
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

it('depois do passo de AJAX o documento vai em cpfCnpj, e o campo de IE não vai', function () {
    fakeSefazMa([pdfMa()]);

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    // 🔴 O campo do documento TROCA DE NOME com o tipo: `inscricaoEstadual` (9) para a Inscrição
    // Estadual, `cpfCnpj` (14) para CPF/CNPJ. Mandar o CNPJ no campo de IE fez a origem responder
    // `java.lang.NullPointerException` com HTTP 200, nos dois atos de 31/10/2026.
    Http::assertSent(function ($request) {
        $d = $request->data();

        return $request->method() === 'POST'
            && ! array_key_exists('AJAXREQUEST', $d)
            && ($d['form1:cpfCnpj'] ?? null) === '63112970000107';
    });
});

it('acha os campos por TAMANHO, então renomear os dois não quebra', function () {
    // A origem renomeia tudo: `cpfCnpj` → `docContrib`, e o campo do captcha também.
    $parcial = str_replace(['form1:cpfCnpj', 'form1:j_id20'], ['form1:docContrib', 'form1:j_id777'],
        fixtureSefazMa('parcial-cpf-cnpj.html'));

    fakeSefazMa([pdfMa()], parcial: $parcial);

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    Http::assertSent(function ($request) {
        $d = $request->data();

        return $request->method() === 'POST'
            && ! array_key_exists('AJAXREQUEST', $d)
            && ($d['form1:docContrib'] ?? null) === '63112970000107'
            && ($d['form1:j_id777'] ?? null) === 'A4B7';
    });
});

it('origem que não libera o documento não recebe POST do submit', function () {
    // O parcial REAL medido em 31/10/2026 traz `if(false)`: a origem está dizendo que não há
    // documento para buscar. Submeter mesmo assim é o que estourava o servlet deles.
    fakeSefazMa([pdfMa()], emissao: fixtureSefazMa('parcial-cpf-cnpj.html'));

    expect((new SefazMaCndProvider(ocrSefazMa('A4B7')))->consultar('sefaz-ma/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');

    // Só os dois passos de A4J; nenhum POST de submit.
    expect(collect(Http::recorded())->filter(
        fn ($par) => $par[0]->method() === 'POST' && ! array_key_exists('AJAXREQUEST', $par[0]->data())
    )->count())->toBe(0);
});

it('lê o documento REAL emitido em 31/10/2026, e não inventa número', function () {
    $campos = (new ReflectionMethod(SefazMaCndProvider::class, 'camposDoTexto'))
        ->invoke(new SefazMaCndProvider(ocrSefazMa('A4B7')), fixtureSefazMa('negativa-real.txt'));

    expect($campos)->toMatchArray([
        'situacao' => 'NEGATIVA',
        // 🔴 O padrão genérico anterior devolvia "EGATIVA", recortado de "NEGATIVA": número falso
        // no bloco do cliente. O rótulo real é só `Nº` seguido do número.
        'certidao_codigo' => '269601/26',
        'data_emissao' => '31/10/2026',
        'data_validade' => '29/01/2027',
        'prazo_dias' => '90',
    ]);
});

it('não inventa número quando o documento não traz o rótulo', function () {
    $campos = (new ReflectionMethod(SefazMaCndProvider::class, 'camposDoTexto'))
        ->invoke(new SefazMaCndProvider(ocrSefazMa('A4B7')),
            'CERTIDÃO NEGATIVA DE DÉBITO emitida sem número nem validade');

    expect($campos['situacao'])->toBe('NEGATIVA')
        ->and($campos['certidao_codigo'])->toBe('')
        ->and($campos['data_validade'])->toBe('');
});

it('API MA usa CapSolver sem cascata e exige quatro caracteres antes de submeter', function (?string $texto) {
    config()->set('consultas.providers.sefaz_ma.ocr_api', 'capsolver');
    config()->set('services.capsolver.key', 'chave-capsolver-local');
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    $padrao = ocrSefazMa('NAO-UTILIZADO');
    fakeSefazMa([['corpo' => fixtureSefazMa('negativa-original.pdf'),
        'headers' => ['Content-Type' => 'application/pdf']]], solverCaptcha: $texto);
    $r = (new SefazMaCndProvider($padrao))->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe($texto === 'A4B7' ? 'sucesso' : 'retry')
        ->and($padrao->chamadas)->toBe(0);
    $tarefas = Http::recorded(fn ($req) => str_contains($req->url(), 'capsolver.test/createTask'));
    expect($tarefas)->toHaveCount(1);
    expect($tarefas->first()[0]->data()['task'])->toBe([
        'type' => 'ImageToTextTask', 'body' => base64_encode('PNG-de-teste'), 'case' => true,
    ]);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '2captcha') || str_contains($req->url(), 'getTaskResult'));
    if ($texto !== 'A4B7') {
        Http::assertNotSent(fn ($req) => isset($req['form1:j_id28']) || isset($req['form1:emitir']));
    }
})->with(['A4B7', 'AB7', null]);
