<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Pbh\GuiaCndPbh;
use App\Services\Consultas\Providers\PbhCndOnlineProvider;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Certidão de IPTU de Belo Horizonte (CNDOnline, JSF/PrimeFaces), medida em 27/11/2026 com
 * emissão real (nº 40.206.248, índice 122085 005 0018). As fixtures são as respostas daquele dia:
 * página, ajax do rádio do IPTU, ajax da pesquisa (com o `window.open` da guia) e a guia.
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-27 10:00', 'America/Sao_Paulo'));
});

afterEach(function () {
    Carbon::setTestNow();
});

function bhFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/'.$nome));
}

/** Resposta parcial do JSF com uma mensagem no painel e SEM o `window.open` da guia. */
function bhMensagem(string $texto): string
{
    return "<?xml version='1.0' encoding='UTF-8'?>\n<partial-response><changes>"
        .'<update id="meuForm:j_idt32"><![CDATA[<div id="meuForm:j_idt32" class="ui-messages ui-widget">'
        .'<div class="ui-messages-error ui-corner-all"><ul><li><span class="ui-messages-error-summary">'
        .$texto.'</span></li></ul></div></div>]]></update>'
        .'<update id="j_id1:javax.faces.ViewState:0"><![CDATA[4511596631275620361:-1]]></update>'
        .'</changes></partial-response>';
}

/**
 * Portal falso. `$pesquisas` é a fila de respostas do Pesquisar do IPTU (uma por tentativa) e
 * `$autenticacoes` a do Pesquisar da Autenticação (TIPO6), medida em 28/11/2026.
 *
 * @param  list<string>  $pesquisas
 * @param  list<string>|null  $autenticacoes
 */
function bhPortal(array $pesquisas, ?string $guia = null, ?array &$envios = null, ?array $autenticacoes = null, ?string $autenticada = null): void
{
    $envios = [];
    $autenticacoes ??= [bhFixture('bh_autenticacao.xml')];

    Http::fake(function (Request $request) use (&$pesquisas, &$autenticacoes, $guia, $autenticada, &$envios) {
        $url = $request->url();

        if ($request->method() === 'GET' && str_contains($url, 'guiaCND2.xhtml')) {
            return Http::response($autenticada ?? bhFixture('bh_autenticada.html'));
        }

        if ($request->method() === 'GET' && str_contains($url, 'guiaCND.xhtml')) {
            return Http::response($guia ?? bhFixture('bh_guia.html'));
        }

        if ($request->method() === 'GET' && str_contains($url, '/CNDOnline/')) {
            return Http::response(bhFixture('bh_h1.html'));
        }

        if ($request->method() === 'POST') {
            $corpo = $request->data();
            $envios[] = $corpo;

            $autenticacao = ($corpo['meuForm:customRadio'] ?? null) === 'TIPO6';

            return match ($corpo['javax.faces.source'] ?? null) {
                'meuForm:customRadio' => Http::response(bhFixture($autenticacao ? 'bh_painel_autenticacao.xml' : 'bh_h2.xml'), 200, ['Content-Type' => 'text/xml']),
                'meuForm:pesquisa' => Http::response(
                    ($autenticacao ? array_shift($autenticacoes) : array_shift($pesquisas)) ?? bhMensagem('sem resposta'),
                    200, ['Content-Type' => 'text/xml']),
                default => Http::response('', 400),
            };
        }

        return Http::response('', 404);
    });
}

/** Provider com o token do reCAPTCHA resolvido; o CapSolver real não entra em teste. */
function bhProvider(array $tokens = ['tok', 'tok-autenticacao'], ?int &$chamadas = null): PbhCndOnlineProvider
{
    $chamadas = 0;

    $captcha = new class($tokens, $chamadas) extends CapSolver
    {
        private mixed $chamadas;

        public function __construct(private array $tokens, int &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function resolverRecaptchaV3Enterprise(string $siteKey, string $pageUrl, string $pageAction, array $proxy, ?float $scoreMinimo = null): ?string
        {
            $this->chamadas++;

            return array_shift($this->tokens);
        }
    };

    return new PbhCndOnlineProvider($captcha);
}

function bhParams(string $informada = '122085 005 0018', string $mascarada = '122.085 .005 .001.8'): array
{
    return ['inscricao' => $mascarada, 'inscricao_informada' => $informada, 'municipio' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online'];
}

it('emite a guia e entrega PDF', function () {
    bhPortal([bhFixture('bh_h3.xml')]);

    $resposta = bhProvider()->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('40.206.248')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('IDJEGININJ')
        ->and($resposta->raw['emissao_data'])->toBe('27/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('27/12/2026')
        ->and($resposta->raw['municipio'])->toBe('Belo Horizonte')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($resposta->raw['certidao_pdf_sha256'])->toBe(hash('sha256', base64_decode($resposta->raw['certidao_pdf_base64'])));
});

it('o POST da pesquisa leva período, índice mascarado e token', function () {
    bhPortal([bhFixture('bh_h3.xml')], envios: $envios);

    bhProvider()->consultar('pbh/cnd-imovel', bhParams());

    expect($envios[0])->toMatchArray([
        'meuForm:customRadio' => 'TIPO4',
        'javax.faces.source' => 'meuForm:customRadio',
        'javax.faces.partial.render' => 'meuForm:panel',
    ]);

    $pesquisa = $envios[1];

    expect($pesquisa)->toMatchArray([
        'meuForm:j_idt138' => '01/2021',
        'meuForm:j_idt142' => '11/2026',
        'meuForm:inputIndice' => '122.085 .005 .001.8',
        'meuForm:token' => 'tok',
        'meuForm:customRadio' => 'TIPO4',
        'meuForm:publicKey' => '6LdBvoonAAAAAG2RduAxWppMsMH2xp4FLowz6x2t',
        'javax.faces.source' => 'meuForm:pesquisa',
        'javax.faces.partial.execute' => '@all',
        'javax.faces.partial.ajax' => 'true',
        'javax.faces.ViewState' => '4511596631275620361:-7253606316935468992',
    ])->and($pesquisa)->toHaveKey('meuForm:j_idt54');
});

it('guia de outro índice não é entregue', function () {
    $guia = str_replace('122085 005 0018', '999999 999 9999', bhFixture('bh_guia.html'));
    bhPortal([bhFixture('bh_h3.xml')], $guia);

    $resposta = bhProvider()->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('sem token do solver é retry sem chamar a pesquisa', function () {
    bhPortal([bhFixture('bh_h3.xml')], envios: $envios);

    $resposta = bhProvider([null])->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('retry')
        ->and(collect($envios)->pluck('javax.faces.source')->all())->not->toContain('meuForm:pesquisa');
});

it('mensagem desconhecida sem window.open é retry com página coletada', function () {
    bhPortal([bhMensagem('Existem débitos para o índice informado')]);

    $resposta = bhProvider()->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->semRetentativa)->toBeTrue()
        ->and($resposta->paginas)->not->toBeEmpty()
        ->and($resposta->raw)->not->toHaveKey('status')
        ->and($resposta->mensagem)->toContain('Existem débitos')
        ->and($resposta->mensagem)->not->toContain('—');
});

it('captcha inválido tenta de novo até o teto', function () {
    bhPortal([bhMensagem('Captcha inválido'), bhFixture('bh_h3.xml')]);

    $resposta = bhProvider(['tok1', 'tok2', 'tok3'], $chamadas)->consultar('pbh/cnd-imovel', bhParams());

    // 2 na emissão (a 1ª recusada) + 1 na autenticação.
    expect($resposta->status)->toBe('sucesso')
        ->and($chamadas)->toBe(3);
});

it('captcha inválido esgotado não se declara resposta da origem', function () {
    bhPortal([bhMensagem('Captcha inválido'), bhMensagem('Captcha inválido')]);

    $resposta = bhProvider(['tok1', 'tok2'])->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->origemRespondeu)->toBeNull()
        ->and($resposta->semRetentativa)->toBeFalse();
});

it('captcha inválido em todas as tentativas é retry', function () {
    bhPortal([bhMensagem('Captcha inválido'), bhMensagem('Captcha inválido'), bhFixture('bh_h3.xml')]);

    $resposta = bhProvider(['tok1', 'tok2', 'tok3'], $chamadas)->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe(2);
});

it('GuiaCndPbh lê os campos', function () {
    $guia = GuiaCndPbh::deHtml(bhFixture('bh_guia.html'));

    expect($guia->ehGuia())->toBeTrue()
        ->and($guia->numero())->toBe('40.206.248')
        ->and($guia->codigoControle())->toBe('IDJEGININJ')
        ->and($guia->emissao())->toBe('27/11/2026')
        ->and($guia->validade())->toBe('27/12/2026')
        ->and($guia->indice())->toBe('122085 005 0018')
        ->and($guia->regular())->toBeTrue()
        ->and(GuiaCndPbh::deHtml('<html>outra coisa</html>')->ehGuia())->toBeFalse()
        ->and(GuiaCndPbh::deHtml(str_replace('encontra-se regular ', 'encontra-se regularizado parcialmente ', bhFixture('bh_guia.html')))->regular())->toBeFalse();
});

it('falha ao gerar o PDF da guia é retry, sem erro interno', function () {
    bhPortal([bhFixture('bh_h3.xml')]);
    // O Dompdf real desliga o `pcre.jit` no render e não o religa quando lança: o mock reproduz isso.
    $jitAntes = ini_get('pcre.jit');
    Pdf::shouldReceive('loadHTML')->andReturnUsing(function () {
        ini_set('pcre.jit', '0');

        throw new RuntimeException('dompdf caiu');
    });

    $resposta = bhProvider()->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->mensagem)->toContain('PDF')
        // Sem a devolução, o worker seguia sem JIT e a leitura do PDF da CND estadual falhava depois.
        ->and(ini_get('pcre.jit'))->toBe($jitAntes);
});

it('entrega a certidão autenticada pelo código de controle', function () {
    bhPortal([bhFixture('bh_h3.xml')], envios: $envios);

    $resposta = bhProvider(['tok', 'tok-autenticacao'], $chamadas)->consultar('pbh/cnd-imovel', bhParams());

    $autenticacao = collect($envios)->last(fn ($e) => ($e['javax.faces.source'] ?? null) === 'meuForm:pesquisa');

    expect($resposta->status)->toBe('sucesso')
        ->and($chamadas)->toBe(2)
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('40.206.248')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('IDJEGININJ')
        ->and($resposta->raw['documento_pbh'])->toBe('certidao_autenticada')
        ->and($resposta->raw['certidao_texto'])->toContain('CONFIRMAÇÃO DE AUTENTICIDADE')
        ->and($autenticacao)->toMatchArray([
            'meuForm:customRadio' => 'TIPO6',
            'meuForm:j_idt166' => '40206248',
            'meuForm:j_idt170' => '2026',
            'meuForm:j_idt174' => 'IDJEGININJ',
            'meuForm:j_idt178' => '27/11/2026',
            'meuForm:token' => 'tok-autenticacao',
        ]);
});

it('autenticação que falha entrega o documento auxiliar', function () {
    bhPortal([bhFixture('bh_h3.xml')], autenticacoes: [bhMensagem('Captcha inválido'), bhMensagem('Captcha inválido')]);

    $resposta = bhProvider(['tok', 'a1', 'a2'])->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['documento_pbh'])->toBe('documento_auxiliar')
        ->and($resposta->raw['certidao_texto'])->toContain('DOCUMENTO AUXILIAR')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');
});

it('GuiaCndPbh reconhece a certidão autenticada e lê o exercício', function () {
    $autenticada = GuiaCndPbh::deHtml(bhFixture('bh_autenticada.html'));
    $auxiliar = GuiaCndPbh::deHtml(bhFixture('bh_guia.html'));

    expect($autenticada->autenticada())->toBeTrue()
        ->and($autenticada->ehGuia())->toBeFalse()
        ->and($autenticada->indice())->toBe('122085 005 0018')
        ->and($autenticada->regular())->toBeTrue()
        ->and($auxiliar->autenticada())->toBeFalse()
        ->and($auxiliar->exercicio())->toBe('2026');
});

it('certidão autenticada de outro índice não é entregue: vale a guia', function () {
    $outra = str_replace('122085 005 0018', '999999 999 9999', bhFixture('bh_autenticada.html'));
    bhPortal([bhFixture('bh_h3.xml')], autenticada: $outra);

    $resposta = bhProvider()->consultar('pbh/cnd-imovel', bhParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['documento_pbh'])->toBe('documento_auxiliar')
        ->and($resposta->raw['certidao_texto'])->not->toContain('999999 999 9999');
});

it('imóvel com débito: certidão positiva autenticada, status Positiva', function () {
    bhPortal([bhFixture('bh_h3.xml')], bhFixture('bh_guia_positiva.html'), autenticada: bhFixture('bh_autenticada_positiva.html'));

    $resposta = bhProvider()->consultar('pbh/cnd-imovel', bhParams('010013 003A042 8', '010.013 .003A.042.8'));

    expect($resposta->status)->toBe('sucesso')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['documento_pbh'])->toBe('certidao_autenticada')
        ->and($resposta->raw['numero_certidao'])->toBe('40.220.666')
        ->and($resposta->raw['certidao_texto'])->toContain('CERTIDÃO POSITIVA')
        ->and($resposta->raw['certidao_texto'])->not->toContain('599.612');
});

it('GuiaCndPbh lê a positiva e o índice com letra na segunda casa', function () {
    $positiva = GuiaCndPbh::deHtml(bhFixture('bh_guia_positiva.html'));

    expect($positiva->ehGuia())->toBeTrue()
        ->and($positiva->regular())->toBeFalse()
        ->and($positiva->positiva())->toBeTrue()
        ->and($positiva->positivaComEfeitoDeNegativa())->toBeFalse()
        ->and($positiva->indice())->toBe('010013 003A0428')
        ->and(GuiaCndPbh::deHtml(bhFixture('bh_autenticada_positiva.html'))->autenticada())->toBeTrue()
        ->and(GuiaCndPbh::deHtml(bhFixture('bh_guia.html'))->positiva())->toBeFalse();
});
