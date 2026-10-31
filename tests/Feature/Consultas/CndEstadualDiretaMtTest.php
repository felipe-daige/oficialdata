<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMtFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazMtCndProvider;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual de MT pelo servlet público da SEFAZ-MT. Contrato medido em 30/10/2026:
 * `docs/provedores/sefaz-mt/certidao-debitos.md`.
 *
 *   1. 🟢 o gate de captcha abre de GRAÇA: o serviço aceita `altcha`, que é prova de trabalho, e
 *      quem resolve é a nossa CPU — nenhum solver pago, ao contrário do que o navegador faz;
 *   2. 🔴 o teto da prova é NOSSO: `maxnumber` vem de fora e não pode prender um worker;
 *   3. 🔴 o gate pode interceptar o POST e perder o body — nesse caso o servlet não viu o pedido,
 *      nada foi emitido, e reenviar é seguro;
 *   4. tela não reconhecida é `retry`, nunca "nada consta".
 */
beforeEach(function () {
    config()->set('consultas.providers.sefaz_mt.prova_maxima', 200000);
});

function fixtureSefazMt(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SefazMt/{$arquivo}"));
}

/** O desafio como a origem o manda, com a resposta conhecida de antemão. */
function desafioSefazMt(int $numero = 7, string $salt = 'sal-de-teste?expires=1793410373&', int $max = 100000): array
{
    return [
        'algorithm' => 'SHA-256',
        'challenge' => hash('sha256', $salt.$numero),
        'maxnumber' => $max,
        'salt' => $salt,
        'signature' => 'assinatura-da-origem',
    ];
}

/**
 * @param  array<string, mixed>|list<array<string, mixed>>  $servlet  resposta(s) do servlet, em ordem
 */
function fakeSefazMt(array $servlet, array|bool $desafio = true, bool $libera = true): void
{
    $servlet = array_is_list($servlet) ? $servlet : [$servlet];
    $fila = $servlet;

    Http::fake([
        'www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge' => $desafio === false
            ? Http::response('nao', 500)
            : Http::response(is_array($desafio) ? $desafio : desafioSefazMt()),
        'www.sefaz.mt.gov.br/auth/captcha/validate' => Http::response(['valid' => $libera]),
        'www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto*' => function () use (&$fila) {
            $proxima = count($fila) > 1 ? array_shift($fila) : $fila[0];

            return Http::response($proxima['corpo'], $proxima['http'] ?? 200, $proxima['headers'] ?? []);
        },
        '*' => Http::response('', 500),
    ]);
}

function gateMt(): array
{
    return ['corpo' => fixtureSefazMt('gate-interstitial.html')];
}

function formularioMt(): array
{
    return ['corpo' => fixtureSefazMt('formulario.html')];
}

function pdfMt(): array
{
    return ['corpo' => fixtureSefazMt('negativa.pdf'), 'headers' => ['Content-Type' => 'application/pdf']];
}

it('passa o gate com prova de trabalho nossa e emite, sem solver pago', function () {
    $desafio = desafioSefazMt(numero: 7);
    fakeSefazMt([gateMt(), formularioMt(), pdfMt()], desafio: $desafio);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        // 🔴 O caminho de MT não gasta NADA: nem provedor de certidão, nem OCR, nem solver.
        ->and($r->price)->toBe(0.0)
        ->and($r->raw['certidao_pdf_sha256'])->toBe(hash('sha256', fixtureSefazMt('negativa.pdf')));

    Http::assertSent(function ($request) use ($desafio) {
        if (! str_contains($request->url(), '/auth/captcha/validate')) {
            return false;
        }

        $corpo = $request->data();
        $prova = json_decode((string) base64_decode($corpo['token'], true), true);

        return $corpo['provider'] === 'altcha'
            && $corpo['context'] === 'cnd'
            && $prova['number'] === 7
            && $prova['challenge'] === $desafio['challenge']
            // A assinatura da origem volta INTACTA: é ela que prova que o desafio é dela.
            && $prova['signature'] === 'assinatura-da-origem'
            && $prova['salt'] === $desafio['salt'];
    });
});

it('manda os campos do formulario com a grafia exata medida', function () {
    fakeSefazMt([gateMt(), formularioMt(), pdfMt()]);

    (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSent(function ($request) {
        if ($request->method() !== 'POST' || ! str_contains($request->url(), 'ServletRotdAberto')) {
            return false;
        }

        return $request->data() === [
            // 🔴 A URL de entrada usa origem=60; o POST manda 76, como a página devolve.
            'origem' => '76',
            'indiceModlCertSelecionado' => '19',
            'tipoDocumento' => 'CNPJ',
            'numeroDocumento' => '63112970000107',
            'numrDoctFinal' => '63112970000107',
            'tipoDoctSele' => '2',
            'botaoSubmit' => '     OK     ',
            'cf-turnstile-response' => '',
        ];
    });
});

it('não chama o validate quando a entrada já devolve o formulario', function () {
    fakeSefazMt([formularioMt(), pdfMt()]);

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/auth/captcha/'));
});

it('gate que intercepta o POST perde o body: reenvia uma vez e nada foi emitido antes', function () {
    // 1) entrada = gate · 2) formulário · 3) o POST cai no gate · 4) o POST reenviado entrega.
    // Liberar de novo NÃO refaz o GET do formulário: o POST é reenviado com os campos que já temos.
    fakeSefazMt([gateMt(), formularioMt(), gateMt(), pdfMt()]);

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    $posts = collect(Http::recorded())
        ->filter(fn ($par) => $par[0]->method() === 'POST' && str_contains($par[0]->url(), 'ServletRotdAberto'))
        ->count();

    // Duas tentativas, porque a primeira nunca chegou ao servlet — e não mais que duas.
    expect($posts)->toBe(2);
});

it('gate que não libera é retry, e o formulario nunca é submetido', function () {
    fakeSefazMt([gateMt()], libera: false);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->raw)->toBe([]);

    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), 'ServletRotdAberto'));
});

it('desafio em outro algoritmo não é resolvido nem enviado', function () {
    fakeSefazMt([gateMt()], desafio: ['algorithm' => 'SHA-512'] + desafioSefazMt());

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/auth/captcha/validate'));
});

it('o teto da prova de trabalho é nosso, não o maxnumber da origem', function () {
    // Desafio sem resposta alcançável, mas com `maxnumber` enorme: o teto local corta.
    config()->set('consultas.providers.sefaz_mt.prova_maxima', 50);
    fakeSefazMt([gateMt()], desafio: desafioSefazMt(numero: 999999, max: 99999999));

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/auth/captcha/validate'));
});

it('restritivo é resposta sobre o alvo, sem afirmar débito e sem documento', function () {
    fakeSefazMt([
        gateMt(), formularioMt(),
        ['corpo' => '<html><body><p>Certidão disponível apenas para o sujeito passivo, na Agência Fazendária.</p></body></html>'],
    ]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['restrita_contribuinte'])->toBeTrue()
        ->and($r->raw)->not->toHaveKey('certidao_pdf_base64')
        ->and($r->billable)->toBeFalse();

    $bloco = (new CndEstadualDiretaMtFonte)->normalizar($r->raw);

    // 🔴 Restritivo NUNCA vira débito nem veredito negativo.
    expect($bloco['cnd_estadual']['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco['cnd_estadual'])->not->toHaveKey('debitos');
});

it('tela não reconhecida é retry, nunca nada consta', function () {
    fakeSefazMt([gateMt(), formularioMt(), ['corpo' => '<html><body>Sistema em manutenção.</body></html>']]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('manutenção')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->raw)->toBe([]);
});

it('CPF vai com tipoDoctSele 1', function () {
    fakeSefazMt([gateMt(), formularioMt(), pdfMt()]);

    (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '08403652178', 'tipo' => 'cpf',
    ]);

    Http::assertSent(function ($request) {
        $dados = $request->method() === 'POST' ? $request->data() : [];

        return ($dados['tipoDocumento'] ?? null) === 'CPF'
            && ($dados['tipoDoctSele'] ?? null) === '1'
            && ($dados['numrDoctFinal'] ?? null) === '08403652178';
    });
});

it('preserva CNPJ alfanumérico, porque MT aceita letras', function () {
    fakeSefazMt([gateMt(), formularioMt(), pdfMt()]);

    // O validaForm() da origem testa /^[0-9A-Z]+$/ com 14 caracteres — arrancar letras aqui
    // mandaria um documento diferente do pedido.
    (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '12ABC34501DE35', 'tipo' => 'cnpj',
    ]);

    Http::assertSent(fn ($request) => $request->method() !== 'POST'
        || ($request->data()['numrDoctFinal'] ?? null) === '12ABC34501DE35');
});

it('documento inválido é fatal sem tocar na origem', function () {
    fakeSefazMt([formularioMt()]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', ['documento' => '', 'tipo' => 'cnpj']);

    expect($r->status)->toBe('fatal')
        ->and($r->httpCode)->toBe(400);

    Http::assertNothingSent();
});

it('lê os campos do PDF da certidão', function () {
    $campos = (new ReflectionMethod(SefazMtCndProvider::class, 'camposDoTexto'))->invoke(
        new SefazMtCndProvider,
        'CERTIDAO NEGATIVA DE DEBITOS Numero da certidao: 2026000123456 Emitida em: 30/10/2026 valida por 90 dias',
    );

    expect($campos)->toMatchArray([
        'situacao' => 'NEGATIVA',
        'certidao_codigo' => '2026000123456',
        'data_emissao' => '30/10/2026',
        'data_validade' => '28/01/2027',
    ]);
});

it('não inventa número nem validade quando o documento não traz rótulo', function () {
    $campos = (new ReflectionMethod(SefazMtCndProvider::class, 'camposDoTexto'))
        ->invoke(new SefazMtCndProvider, 'CERTIDAO NEGATIVA DE DEBITOS');

    expect($campos['situacao'])->toBe('NEGATIVA')
        ->and($campos['certidao_codigo'])->toBe('')
        ->and($campos['data_validade'])->toBe('');
});

it('é a própria cnd_estadual por outro caminho: só MT e só liberada', function () {
    $fonte = new CndEstadualDiretaMtFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($fonte->chave())->toBe('cnd_estadual')
        ->and($fonte->provider())->toBe('sefaz_mt_cnd')
        ->and($fonte->custoCreditos())->toBe((float) config('consultas.fontes.cnd_estadual'))
        ->and($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_mt']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MT']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MS']))->toBeFalse();
});

it('o gate de MT nasce FECHADO na configuração de produção', function () {
    $liberadas = config('advocacia.fontes_publicas_liberadas');

    // A asserção só vale se a lista REAL estiver carregada — senão passaria com ela vazia.
    expect($liberadas)->toContain('cnd_estadual_direta_rs')
        ->and($liberadas)->not->toContain('cnd_estadual_direta_mt');
});

it('o resolver troca só o alvo MT liberado, sem mexer nas outras UFs', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_mt']);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'MT']))->toBeInstanceOf(CndEstadualDiretaMtFonte::class)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'MS']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'GO']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'BA']))->toBe($vendida);
});

/**
 * 🔴 Medido em 30/10/2026: o endpoint do desafio tem **limite de taxa por IP**. Sondado umas oito
 * vezes em poucos minutos, passou a responder `429` e, antes disso, a página de recusa do F5 ASM;
 * recuperou sozinho em ~100 s. É `retry` — mas o desfecho tem de dizer que a culpa é do nosso
 * volume, senão o próximo a ver isso vai procurar bug no provider, como eu procurei.
 */
it('limite de taxa da origem é retry que diz a causa, sem submeter o formulario', function () {
    Http::fake([
        'www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge' => Http::response('', 429),
        'www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto*' => Http::response(fixtureSefazMt('gate-interstitial.html')),
        '*' => Http::response('', 500),
    ]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('excesso de pedidos');

    Http::assertNotSent(fn ($request) => $request->method() === 'POST');
});

it('recusa do WAF não é confundida com gate que não abre', function () {
    Http::fake([
        'www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge' => Http::response(
            '<html><head><title>Request Rejected</title></head><body>The requested URL was rejected.</body></html>'),
        'www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto*' => Http::response(fixtureSefazMt('gate-interstitial.html')),
        '*' => Http::response('', 500),
    ]);

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->mensagem)->toContain('excesso de pedidos');
});

it('prova recusada pela origem é retry, nunca veredito', function () {
    fakeSefazMt([gateMt()], libera: false);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    // Sintoma de a origem ter desligado o `altcha` no servidor: MT mudaria de faixa de custo.
    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('não aceitou a prova de trabalho')
        ->and($r->raw)->toBe([]);
});
