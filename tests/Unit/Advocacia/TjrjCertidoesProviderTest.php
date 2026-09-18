<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\TjrjCertidoesProvider;
use Illuminate\Support\Facades\Http;

/**
 * O CJE do TJRJ, medido em 2026-09-17 andando o assistente até o Resumo — sem finalizar nenhum
 * requerimento, porque protocolar é ato jurídico em nome do consultado.
 *
 * O contrato que estes testes travam é o que a origem devolveu: seis telas, dois ramos com
 * caminhos diferentes, e o `/AdicionarRequerido` FORA do caminho feliz.
 * Ver `docs/verticais/advocacia/certidoes-distribuicao-nacional.md` §2.3 e §2.4.
 */
beforeEach(function () {
    config()->set('consultas.providers.tjrj_certidoes', [
        'url' => 'https://www3.tjrj.jus.br/CJE',
        'timeout' => 30,
        'pausa_ms' => 0,
        'custo_captcha' => 0.03,
        'via_proxy' => false,
    ]);
    config()->set('advocacia.tjrj.telefone', '(21)3133-2000');
});

function captchaTjrj(?string $token = 'token-hcaptcha'): TwoCaptcha
{
    return new class($token) extends TwoCaptcha
    {
        public array $pedidos = [];

        public function __construct(private ?string $resposta) {}

        public function resolverHCaptcha(string $siteKey, string $pageUrl, array $proxy = [], bool $invisivel = true, ?string $userAgent = null, ?int $tetoSegundos = null): ?string
        {
            $this->pedidos[] = compact('siteKey', 'pageUrl', 'proxy', 'invisivel', 'userAgent', 'tetoSegundos');

            return $this->resposta;
        }
    };
}

function paramsTjrj(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO: o `+` não sobrescreve chave existente — [[feedback-array-mais-nao-sobrescreve]].
    return $extra + [
        'competencia' => 'CV',
        'ramo' => 'capital',
        'comarca' => 'Capital',
        'comarca_id' => null,
        'finalidade' => '172',
        'complemento' => 'Auditoria',
        'tipo_pessoa' => 'PJ',
        'documento' => '33000167000101',
        'nome' => 'PETROLEO BRASILEIRO S A PETROBRAS',
        'email' => 'certidoes-ab12cd34@oficialdata.com.br',
    ];
}

/** A tela do Resumo, com o widget de hCaptcha que o portal renderiza. */
function telaResumoTjrj(): string
{
    return '<html><body><form action="/CJE/certidao/judicial/validaresumo" method="post">'
        .'<div id="divRecaptcha"></div><input name="ReCAPTCHA" type="hidden" value="" />'
        ."</form><script>hcaptcha.render('divRecaptcha', {'sitekey': '62febbd2-c2ac-4156-b9d9-e37347e954b5'});</script>"
        .'</body></html>';
}

/** A tela do requerido, que é onde o assistente prova ter avançado (traz o select da finalidade). */
function telaFinalidadeTjrj(): string
{
    return '<html><body><select name="FinalidadeCombo"><option value="172">Auditoria</option></select></body></html>';
}

/** O caminho feliz inteiro, do `selecionarComarcas` ao número do requerimento. */
function fakeTjrjOk(string $telaFinal = ''): void
{
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/validarequerido' => Http::response(telaFinalidadeTjrj(), 200),
        'www3.tjrj.jus.br/CJE/certidao/judicial/validafinalidade' => Http::response(telaResumoTjrj(), 200),
        'www3.tjrj.jus.br/CJE/certidao/judicial/validaresumo' => Http::response($telaFinal !== '' ? $telaFinal
            : '<html><body><h2>Requerimento Finalizado</h2><p>Número do Requerimento: 2026.6660712.642-1</p></body></html>', 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);
}

it('protocola pelo ramo da CAPITAL e devolve o número do requerimento', function () {
    fakeTjrjOk();
    $captcha = captchaTjrj();

    $r = (new TjrjCertidoesProvider($captcha))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['numero_requerimento'])->toBe('2026.6660712.642-1')
        // O gasto é o token do captcha: dinheiro NOSSO, e a certidão não é faturada pelo provedor.
        ->and($r->price)->toBe(0.03)
        ->and($r->billable)->toBeFalse();

    // A porta da Capital leva a comarca no query string, e o modelo ganha o sufixo `Capital`.
    Http::assertSent(fn ($req) => str_contains($req->url(), 'solicitarCapital?comarca=Capital'));
    Http::assertSent(fn ($req) => str_contains($req->url(), 'CadastrarequerenteCapital')
        && str_contains((string) $req->body(), 'TipoModelo=CVCapital'));
});

it('🔴 NUNCA passa por /AdicionarRequerido — ele derruba o requerimento', function () {
    // Medido em 2026-09-17: o "Adicionar" serve para partes EXTRA; depois dele o "Continuar" leva o
    // formulário em branco e a tela volta para si mesma. O contrato anotado na spec dizia o
    // contrário, e teria matado todo requerimento nos dois ramos.
    fakeTjrjOk();

    (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'AdicionarRequerido'));
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/validarequerido')
        && str_contains((string) $req->body(), 'Documento=33.000.167%2F0001-01'));
});

it('no ramo do INTERIOR abre por /solicitar + /acoes e manda o id da comarca', function () {
    fakeTjrjOk();

    (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj([
        'ramo' => 'interior', 'comarca' => 'Petrópolis', 'comarca_id' => 398, 'finalidade' => '100',
    ]));

    // `/acoes` só existe depois de `/solicitar` — sem ela o portal estoura na própria view.
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/certidao/judicial/solicitar'));
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/certidao/judicial/acoes'));
    Http::assertSent(fn ($req) => str_contains($req->url(), 'cadastrarequerente')
        && str_contains((string) $req->body(), 'TipoModelo=CV&add=Continuar'));
    Http::assertSent(fn ($req) => str_contains($req->url(), 'validafinalidade')
        && str_contains((string) $req->body(), 'Comarca=398'));
});

it('PF sem filiação marca "Não é possível informar"; com ela, manda o nome e desmarca', function () {
    // É o par (texto + indicador) que a própria tela manda — medido nos dois ramos em 2026-09-17.
    fakeTjrjOk();

    (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj([
        'tipo_pessoa' => 'PF', 'documento' => '08403652178', 'nome' => 'FELIPE DEVECCHI DAIGE',
        'data_nascimento' => '07/08/2002', 'nome_mae' => 'MARIA DA SILVA',
    ]));

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/validarequerido')
        && str_contains((string) $req->body(), 'TipoPessoa=F')
        && str_contains((string) $req->body(), 'Documento=084.036.521-78')
        && str_contains((string) $req->body(), 'DataNascimento=07%2F08%2F2002')
        && str_contains((string) $req->body(), 'NomeMae=MARIA+DA+SILVA&IndMaeNPI=false')
        && str_contains((string) $req->body(), 'IndPaiNPI=true'));
});

it('PJ nunca manda nascimento nem filiação, ainda que venham nos params', function () {
    fakeTjrjOk();

    (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj([
        'data_nascimento' => '07/08/2002', 'nome_mae' => 'NAO DEVE IR',
    ]));

    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/validarequerido')
        && str_contains((string) $req->body(), 'DataNascimento=&')
        && ! str_contains((string) $req->body(), 'NAO+DEVE+IR'));
});

it('manda o par do checkbox ImpReq com os DOIS valores, como a tela', function () {
    // `http_build_query` não repete chave: o corpo é montado à mão por causa disto.
    fakeTjrjOk();

    (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    Http::assertSent(fn ($req) => str_contains($req->url(), 'validarequerenteCapital')
        && str_contains((string) $req->body(), 'ImpReq=true&ImpReq=false'));
});

it('pede o hCaptcha como INVISÍVEL, com o sitekey lido da página e o nosso User-Agent', function () {
    // 🔴 A página renderiza o widget VISÍVEL, e é justamente por isso que este teste existe: medido
    // em 2026-09-17, `isInvisible=false` voltou "Workers could not solve the Captcha" duas vezes e
    // `true` entregou token em 68 s. Quem "corrigir" para seguir o HTML derruba todo requerimento.
    // E o token carrega o UA de quem resolveu.
    fakeTjrjOk();
    $captcha = captchaTjrj();

    (new TjrjCertidoesProvider($captcha))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    expect($captcha->pedidos)->toHaveCount(1)
        ->and($captcha->pedidos[0]['siteKey'])->toBe('62febbd2-c2ac-4156-b9d9-e37347e954b5')
        ->and($captcha->pedidos[0]['invisivel'])->toBeTrue()
        ->and($captcha->pedidos[0]['userAgent'])->toContain('Chrome/153')
        // 🔴 Espera MAIOR que os 180 s padrão: medido em 2026-09-17/18, este sitekey resolve entre
        // 68 s e mais de 3 min, e o estouro derrubava 2 de 3 pedidos — sem cobrar, mas obrigando o
        // cliente a repetir a compra. Aqui falhar custa só tempo.
        ->and($captcha->pedidos[0]['tetoSegundos'])->toBe(420);
});

it('🔴 não protocola NADA quando o captcha não resolve — e não cobra', function () {
    fakeTjrjOk();

    $r = (new TjrjCertidoesProvider(captchaTjrj(null)))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('nada foi protocolado')
        ->and($r->price)->toBe(0.0);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'validaresumo'));
});

it('o token vai no campo ReCAPTCHA — o nome mente, o widget é hCaptcha', function () {
    fakeTjrjOk();

    (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    Http::assertSent(fn ($req) => str_contains($req->url(), 'validaresumo')
        && str_contains((string) $req->body(), 'ReCAPTCHA=token-hcaptcha'));
});

it('volta retry quando o assistente não chega ao resumo, sem inventar veredito', function () {
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/validarequerido' => Http::response(telaFinalidadeTjrj(), 200),
        // A origem devolve a tela da finalidade de novo: grafia recusada, sem recado.
        'www3.tjrj.jus.br/CJE/certidao/judicial/validafinalidade' => Http::response(telaFinalidadeTjrj(), 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);

    $r = (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('resumo');

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'validaresumo'));
});

it('volta retry quando o envio não devolve número legível — sem número não há etapa 2', function () {
    fakeTjrjOk('<html><body><div class="alert">Captcha inválido.</div></body></html>');

    $r = (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/pedido', paramsTjrj());

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('Captcha inválido');
});

/** Um PDF no modelo do CJE, negativo — o mesmo desenho de janela que a certidão real traz. */
function pdfNegativaTjrj(): string
{
    $texto = 'Modelo Civel CERTIDAO 2026.6932155.102-1 (14/09/2006 a 14/09/2026) dele(s) '
        .'-.-.-.- NADA CONSTA .-.-.-. no nome de F. DEVECCHI DAIGE E CIA LTDA e CNPJ: 63.112.970/0001-07';

    // Dois detalhes que o extrator exige, e com razão, porque a origem os cumpre: o texto vive
    // dentro de um OBJETO (`N 0 obj … endobj`), e parêntese dentro de literal vai ESCAPADO.
    return "%PDF-1.4\n1 0 obj\nstream\nBT\n(".addcslashes($texto, '()\\').") Tj\nET\nendstream\nendobj\n%%EOF";
}

/** A tabela que o `visualizar` devolve quando a certidão existe — layout medido em 2026-09-17. */
function telaProntaTjrj(string $numero = '2026.6932155.102-1'): string
{
    return '<html><body><h3>A sua busca retornou os seguintes resultados:</h3><table><tr>'
        ."<td><a href=\"/CJE/certidao/judicial/fazerdownload?codigoCertidao={$numero}\">{$numero}</a></td>"
        .'<td>Auditoria</td><td>Pronto para Download</td><td>Comarca da Capital</td>'
        .'<td>17/09/2026</td><td>16/12/2026</td></tr></table></body></html>';
}

it('confere pelo número, baixa pelo link da PÁGINA e não usa captcha', function () {
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/visualizar' => Http::response(telaProntaTjrj(), 200),
        'www3.tjrj.jus.br/CJE/certidao/judicial/fazerdownload*' => Http::response(pdfNegativaTjrj(), 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);
    $captcha = captchaTjrj();

    $r = (new TjrjCertidoesProvider($captcha))->consultar('tjrj-certidoes/obter', [
        'numero_requerimento' => '2026.6932155.102-1', 'documento' => '63112970000107',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['nada_consta'])->toBeTrue()
        ->and($r->raw['data'][0]['data_validade'])->toBe('16/12/2026')
        ->and(base64_decode($r->raw['data'][0]['comprovante_bytes_base64']))->toStartWith('%PDF')
        // A etapa 2 é gratuita: nem captcha, nem custo.
        ->and($captcha->pedidos)->toBe([])
        ->and($r->price)->toBe(0.0);

    // 🔴 `POST /baixar` é da tela de VALIDAÇÃO e devolve HTML aqui — o download é o GET do link.
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/certidao/judicial/baixar'));
});

it('🔴 casa a linha do requerimento pedido — a tabela é uma LISTA', function () {
    // Baixar a linha errada entregaria a certidão de outro pedido.
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/visualizar' => Http::response(telaProntaTjrj('2026.0000000.999-9'), 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);

    $r = (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/obter', [
        'numero_requerimento' => '2026.6932155.102-1', 'documento' => '63112970000107',
    ]);

    expect($r->status)->toBe('erro_participante');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'fazerdownload'));
});

it('"não encontrou resultados" vira erro_participante, não falha — é o pedido ainda em fila', function () {
    // O CJE responde a mesma frase para número inexistente e para requerimento não emitido. Quem
    // decide se insiste é a FONTE, e conferir aqui é gratuito.
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/visualizar' => Http::response(
            '<html><body>A sua busca não encontrou resultados. Verifique os critérios.</body></html>', 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);

    $r = (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/obter', [
        'numero_requerimento' => '2026.0000000.000-0', 'documento' => '63112970000107',
    ]);

    expect($r->status)->toBe('erro_participante')
        ->and($r->mensagem)->toContain('ainda não emitiu');
});

it('marcada como pronta mas sem PDF é retry — não vira veredito', function () {
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/visualizar' => Http::response(telaProntaTjrj(), 200),
        'www3.tjrj.jus.br/CJE/certidao/judicial/fazerdownload*' => Http::response('<html>erro</html>', 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);

    expect((new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/obter', [
        'numero_requerimento' => '2026.6932155.102-1', 'documento' => '63112970000107',
    ])->status)->toBe('retry');
});

it('🔴 "Pré Análise" é situação da ORIGEM, não erro — o pedido segue vivo', function () {
    // Foi o que aconteceu com a primeira criminal real (`2026.6936764.950-1`, 2026-09-17): triagem
    // HUMANA do tribunal, liberada horas depois e colhida pelo sweep sem intervenção. Tratar como
    // falha encerraria um pedido que ia virar certidão — e conferir aqui é grátis.
    Http::fake([
        'www3.tjrj.jus.br/CJE/certidao/judicial/visualizar' => Http::response(
            '<html><body><table><tr><td>2026.6936764.950-1</td><td>Auditoria</td>'
            .'<td>Pré Análise</td><td>Comarca da Capital</td></tr></table></body></html>', 200),
        'www3.tjrj.jus.br/*' => Http::response('<html><body>ok</body></html>', 200),
    ]);

    $r = (new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/obter', [
        'numero_requerimento' => '2026.6936764.950-1', 'documento' => '63112970000107',
    ]);

    expect($r->status)->toBe('erro_participante')
        ->and($r->mensagem)->toContain('Pré Análise')
        // A fonte lê isso como "ainda processando" e reagenda, em vez de falhar o pedido.
        ->and((new App\Services\Consultas\Fontes\Advocacia\TjrjCriminalDiretaFonte)
            ->etapa2AindaProcessando(['errors' => [$r->mensagem]]))->toBeTrue();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'fazerdownload'));
});

it('recusa slug desconhecido sem sair da máquina', function () {
    Http::fake();

    expect((new TjrjCertidoesProvider(captchaTjrj()))->consultar('tjrj-certidoes/xpto', [])->status)->toBe('fatal');

    Http::assertNothingSent();
});
