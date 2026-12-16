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

/** A tela de dedup da origem: já existe CND no prazo, com as duas opções. Capturada em 31/10/2026. */
function dedupMt(): array
{
    return ['corpo' => fixtureSefazMt('dedup-certidao-vigente.html')];
}

/** A tela de espera do requerimento, com o `meta refresh`. Capturada em 31/10/2026. */
function requerimentoMt(): array
{
    return ['corpo' => fixtureSefazMt('requerimento-espera.html')];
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

        // A ordem segue o DOM da página, como num navegador.
        return $request->data() === [
            // 🔴 A URL de entrada usa origem=60; o POST manda 76, como a página devolve.
            'origem' => '76',
            'indiceModlCertSelecionado' => '19',
            'numrDoctFinal' => '63112970000107',
            'tipoDoctSele' => '2',
            // Ocultos VAZIOS da página: vão junto, porque o navegador os manda.
            'codgMenu' => '',
            'nomeMenu' => '',
            'barraMenu' => '',
            'codgTemporario' => '',
            'cf-turnstile-response' => '',
            'tipoDocumento' => 'CNPJ',
            'numeroDocumento' => '63112970000107',
        ];
    });
});

it('não manda o botaoSubmit: o onSubmit desabilita os botoes antes de enviar', function () {
    fakeSefazMt([gateMt(), formularioMt(), pdfMt()]);

    (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSent(fn ($request) => $request->method() !== 'POST'
        || ! str_contains($request->url(), 'ServletRotdAberto')
        || ! array_key_exists('botaoSubmit', $request->data()));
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

it('o gate de MT está ABERTO na configuração de produção', function () {
    $liberadas = config('advocacia.fontes_publicas_liberadas');

    // MT entrou em venda por caminho nosso em 10/11/2026. A asserção do RS prova que a lista REAL
    // foi carregada.
    expect($liberadas)->toContain('cnd_estadual_direta_rs')
        ->and($liberadas)->toContain('cnd_estadual_direta_mt');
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

it('recusa do WAF não é confundida com excesso de pedidos nosso', function () {
    Http::fake([
        'www.sefaz.mt.gov.br/auth/captcha/api/altcha/challenge' => Http::response(
            '<html><head><title>Request Rejected</title></head><body>The requested URL was rejected.</body></html>'),
        'www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto*' => Http::response(fixtureSefazMt('gate-interstitial.html')),
        '*' => Http::response('', 500),
    ]);

    // 🔴 A página de recusa do F5 SEM 429 não prova cadência nenhuma: em 31/10/2026 ela veio
    // mais de 24 h depois do último pedido nosso. Chamar isso de "excesso de pedidos" mandou
    // procurar o bug no lugar errado por meio dia.
    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->mensagem)->toContain('barrou o pedido')
        ->not->toContain('excesso de pedidos');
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

/*
 * ———————————————————————————————————————————————————————————————————————————————————————————
 * O que o PRIMEIRO ATO REAL ensinou (31/10/2026, certidão 0065617687, solicitação 450212).
 * Nada disto era visível no mapeamento por GET.
 * ———————————————————————————————————————————————————————————————————————————————————————————
 */

it('MT é assíncrono: segue a tela de espera até a origem entregar o PDF', function () {
    config()->set('consultas.providers.sefaz_mt.espera_maxima_s', 1);

    // 1) entrada = gate · 2) formulário · 3) POST → requerimento em espera · 4) o resultado.
    fakeSefazMt([gateMt(), formularioMt(), requerimentoMt(), pdfMt()]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    // 🔴 O número de solicitação vem da URL do `meta refresh`: é o protocolo do ato na origem.
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['numero_solicitacao'])->toBe('450209');

    // A volta é um GET na URL que a página mandou — repetir o POST emitiria certidão duplicada.
    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_contains($request->url(), 'numeroSolicitacaoCnd=450209'));

    expect(collect(Http::recorded())->filter(
        fn ($par) => $par[0]->method() === 'POST' && str_contains($par[0]->url(), 'ServletRotdAberto')
    )->count())->toBe(1);
});

it('espera que não resolve é retry, e não repete o POST', function () {
    config()->set('consultas.providers.sefaz_mt.espera_maxima_s', 1);
    config()->set('consultas.providers.sefaz_mt.espera_tentativas', 2);

    // A origem devolve a tela de espera para sempre.
    fakeSefazMt([gateMt(), formularioMt(), requerimentoMt()]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('450209')
        ->and($r->billable)->toBeFalse();

    expect(collect(Http::recorded())->filter(
        fn ($par) => $par[0]->method() === 'POST' && str_contains($par[0]->url(), 'ServletRotdAberto')
    )->count())->toBe(1);
});

it('dedup da origem: certidão vigente faz emitir nova com origem=62', function () {
    config()->set('consultas.providers.sefaz_mt.espera_maxima_s', 1);

    // 1) gate · 2) formulário · 3) POST → dedup · 4) POST origem=62 → espera · 5) o PDF.
    fakeSefazMt([gateMt(), formularioMt(), dedupMt(), requerimentoMt(), pdfMt()]);

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('sucesso');

    // 🔴 `origem` é o despachante de etapa do servlet: 76 envia o documento, 62 emite a nova.
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && ($request->data()['origem'] ?? null) === '62'
        && ($request->data()['numrDoctFinal'] ?? null) === '63112970000107');
});

it('reimprimir a vigente é um GET em origem=57, quando ligado', function () {
    config()->set('consultas.providers.sefaz_mt.reemitir_vigente', true);
    config()->set('consultas.providers.sefaz_mt.espera_maxima_s', 1);

    fakeSefazMt([gateMt(), formularioMt(), dedupMt(), pdfMt()]);

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->raw['reemissao_vigente'])->toBeTrue();

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_contains($request->url(), 'origem=57'));
});

it('lê o documento REAL emitido em 31/10/2026, inclusive o número que nenhum padrão pegava', function () {
    $campos = (new ReflectionMethod(SefazMtCndProvider::class, 'camposDoTexto'))
        ->invoke(new SefazMtCndProvider, fixtureSefazMt('negativa-real.txt'));

    expect($campos)->toMatchArray([
        'situacao' => 'NEGATIVA',
        // 🔴 `CND Nº 0065617687`, sem a palavra "certidão" perto: o ato voltou sem número até isto.
        'certidao_codigo' => '0065617687',
        'data_emissao' => '31/10/2026',
        'hora_emissao' => '00:17:11',
        'data_validade' => '29/12/2026',
        'codigo_autenticacao' => '2LUTKLT2M2TLT2MM',
    ]);
});

it('não confunde o JS da página com o texto do desfecho restritivo', function () {
    // A regex do restritivo casa com "agência fazendária"; aqui a frase só existe DENTRO de um
    // <script>. Veredito tirado de comentário de código seria falso positivo com documento nenhum.
    fakeSefazMt([gateMt(), formularioMt(), [
        'corpo' => '<html><body><script>// procure a agência fazendária</script><p>Olá</p></body></html>',
    ]]);

    expect((new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');
});

it('recusa HTTP 200 do Sefaz Segura não vira POST de emissão', function () {
    fakeSefazMt(['corpo' => '<title>Requisição Bloqueada - SEFAZ</title>'
        .'<p>Seu acesso foi temporariamente bloqueado pelo sistema de proteção contra acessos automatizados.</p>']);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSentCount(1);
    Http::assertNotSent(fn ($req) => $req->method() === 'POST');
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('bloqueou');
});

it('exige que os campos da CND pertençam ao formulário emissor', function () {
    fakeSefazMt(['corpo' => str_replace('action="/cnd/certidao/servlet/ServletRotdAberto"',
        'action="/outra-rota"', fixtureSefazMt('formulario.html'))]);

    $r = (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    Http::assertSentCount(1);
    Http::assertNotSent(fn ($req) => $req->method() === 'POST');
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('formulário');
});

function entregaRpaMt(): array
{
    static $pdf;
    if ($pdf === null) {
        $gerador = new Dompdf\Dompdf;
        $gerador->loadHtml('<p>ESTADO DE MATO GROSSO<br>PROCURADORIA GERAL DO ESTADO<br>'
            .'CERTIDAO NEGATIVA DE DEBITOS<br>CND NO 0065617687<br>CNPJ: 63.112.970/0001-07<br>'
            .'Data da emissao: 31/10/2026<br>Certidao valida ate: 29/12/2026</p>');
        $gerador->render();
        $pdf = $gerador->output();
    }

    return [
        'estado' => 'SUCESSO', 'posts' => 1, 'formato_original' => 'PDF', 'pdf_tipo' => 'ORIGINAL',
        'certidao_numero' => '0065617687', 'documento_origem' => '63112970000107',
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf),
    ];
}

function consultarRpaMtCom(array $resposta, string $documento = '63112970000107'): App\Services\Consultas\Dto\RespostaProvider
{
    config(['rpa.sefaz_mt.base_url' => 'http://rpa-cjf:3031', 'rpa.token' => 'token-interno-testes']);
    Http::preventStrayRequests();
    Http::fake(['http://rpa-cjf:3031/sefaz-mt/certidao' => Http::response($resposta)]);

    return (new SefazMtCndProvider)->consultar('sefaz-mt/certidao-debitos', [
        'documento' => $documento, 'tipo' => 'cnpj',
        'pedido_id' => '17520d33-ac49-4531-8a97-aa4b97cbfd64', 'responsavel_api_id' => '42',
    ]);
}

it('usa o robô MT apenas com URL preenchida e confere o PDF original', function (int $posts) {
    $r = consultarRpaMtCom(['posts' => $posts] + entregaRpaMt());

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['certidao_codigo'])->toBe('0065617687')
        ->and($r->raw['identidade_pdf_conferida'])->toBeTrue()
        ->and($r->raw['certidao_pdf_sha256'])->toBe(entregaRpaMt()['sha256']);

    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => $req->url() === 'http://rpa-cjf:3031/sefaz-mt/certidao'
        && $req['documento'] === '63112970000107' && $req['responsavel_id'] === '42'
        && $req['pedido_id'] === '17520d33-ac49-4531-8a97-aa4b97cbfd64');
})->with([1, 2]);

it('recusa envelope RPA MT divergente sem voltar ao HTTP', function (array $alteracao, string $documento) {
    $r = consultarRpaMtCom($alteracao + entregaRpaMt(), $documento);

    expect($r->status)->toBe('retry')->and($r->semRetentativa)->toBeTrue()->and($r->raw)->toBe([]);
    Http::assertSentCount(1);
})->with([
    'número no envelope' => [['certidao_numero' => '0065617688'], '63112970000107'],
    'identidade no texto' => [['documento_origem' => '44230464000160'], '44230464000160'],
    'hash do original' => [['sha256' => str_repeat('f', 64)], '63112970000107'],
    'CAPTCHA' => [['estado' => 'FALHA', 'codigo' => 'MT_CAPTCHA_PRESENTE'], '63112970000107'],
    'três envios' => [['posts' => 3], '63112970000107'],
]);

it('mantém a verificação de identidade MT para CNPJ alfanumérico em PDF', function () {
    $texto = str_replace('63.112.970/0001-07', 'AB.123.CDE/0001-09', fixtureSefazMt('negativa-real.txt'));
    $classe = App\Services\Consultas\Pdf\DocumentoEstadualApi::class;

    expect($classe::conferirTexto('MT', $texto, 'AB123CDE000109')['identidade_pdf_conferida'])->toBeTrue()
        ->and($classe::conferirTexto('MT', $texto, 'AB123CDE000199'))->toBeNull();
});
