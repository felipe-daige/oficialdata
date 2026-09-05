<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte;
use App\Services\Consultas\Providers\WebCidadaoProvider;
use Illuminate\Support\Facades\Http;

/**
 * CND Municipal pelo caminho DIRETO (WebCidadão/Memory). Contrato medido em Piumhi/MG, 2026-08-27.
 *
 * Cada caso aqui é uma armadilha MEDIDA na origem, não hipótese:
 *   1. a tela tem DOIS formulários e o primeiro `addSubmitParam` da página é o botão **Entrar** do
 *      diálogo de login — submetê-lo devolve `200` com a mesma tela, que parece "não achou";
 *   2. os ids do JSF são gerados (`j_idt72`, `j_idt112`) e mudam a cada deploy da Memory: nada
 *      pode ser fixo no código;
 *   3. a frase `Resposta da soma errada!` vem no HTML **desde o primeiro GET** — é template de
 *      diálogo escondido, não erro de captcha;
 *   4. sem captcha resolvido a resposta é `retry`, nunca "nada consta" — e ninguém é cobrado;
 *   5. "CNPJ NÃO LOCALIZADO" é `NAO_ENCONTRADA`, jamais `Negativa`: a prefeitura não conhece o
 *      documento, o que não certifica ausência de débito;
 *   6. a validade vem em DIAS no PDF ("60 DIAS"), não como data — sem converter, a certidão
 *      entraria sem `valida_ate` e ficaria fora dos alertas de vencimento.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_municipal_direta']);
    config()->set('consultas.providers.webcidadao.host', 'https://webcidadao.test');
    config()->set('consultas.providers.webcidadao.base_url', 'https://webcidadao.test/web-cidadao-web');
    config()->set('consultas.cnd_municipal_direta.municipios', [
        'mg:piumhi' => ['cod_aux' => '9CHJUT', 'nome' => 'Piumhi', 'uf' => 'MG', 'sistema' => 'webcidadao'],
    ]);
});

/**
 * A tela como a origem entrega: dois formulários (login e busca), ids gerados, o template do
 * diálogo escondido e o widget do captcha.
 */
function telaWebCidadao(): string
{
    return <<<'HTML'
    <html><body>
      <form id="j_idt16" name="j_idt16" method="post" action="/web-cidadao-web/pages/certidaodebitos/certidaodebitos.xhtml">
        <input id="j_idt16:email" type="text" name="j_idt16:email" />
        <input id="j_idt16:password" type="password" name="j_idt16:password" />
        <a id="j_idt16:botao-entrar" href="#" onclick="PrimeFaces.addSubmitParam('j_idt16',{'j_idt16:botao-entrar':'j_idt16:botao-entrar'}).submit('j_idt16');">Entrar</a>
        <input type="hidden" name="javax.faces.ViewState" id="javax.faces.ViewState" value="VS-123:456" />
      </form>
      <form id="formularioDefault" name="formularioDefault" method="post" action="/web-cidadao-web/pages/certidaodebitos/certidaodebitos.xhtml" enctype="multipart/form-data">
        <input id="formularioDefault:j_idt72:customRadio:0" name="formularioDefault:j_idt72:customRadio" type="radio" value="0" />
        <input id="formularioDefault:j_idt72:j_idt84:cpfCnpj" name="formularioDefault:j_idt72:j_idt84:cpfCnpj" type="text" class="ui-inputfield cpfOuCnpj" />
        <script>$(function(){PrimeFaces.cw("Captcha","widget_captcha",{id:"formularioDefault:j_idt105:j_idt108:captcha",sitekey:"6LffSNUS-CHAVE",language:"pt-BR"});});</script>
        <a id="formularioDefault:j_idt112:j_idt113:j_idt112:j_idt112" href="#" onclick="PrimeFaces.addSubmitParam('formularioDefault',{'formularioDefault:j_idt112:j_idt113:j_idt112:j_idt112':'formularioDefault:j_idt112:j_idt113:j_idt112:j_idt112'}).submit('formularioDefault');"><span>Pesquisar</span></a>
        <input type="hidden" name="javax.faces.ViewState" id="javax.faces.ViewState" value="VS-123:456" />
      </form>
      <div class="ui-growl">Error! Resposta da soma errada!</div>
    </body></html>
    HTML;
}

/** PDF mínimo, com o texto num stream comprimido — é como o gerador da Memory entrega. */
function pdfCertidaoPiumhi(string $tipo = 'Certidão Negativa de Débitos', string $corpo = 'não possui débito com a Fazenda Publica Municipal'): string
{
    $texto = "PREFEITURA MUNICIPAL DE PIUMHI MINAS GERAIS ({$tipo}) Tj\n"
        ."(Certifico para os devidos fins de direito que o contribuinte acima identificado {$corpo}, até a presente data.) Tj\n"
        .'(INFORMAÇÔES DO CONTRIBUINTE) Tj (Nome/Razão Social:) Tj (CNPJ/CPF:) Tj (QUEIJOS PIUMHI LTDA - EPP) Tj (07.464.960/0001-51) Tj'
        ."\n(Endereço:) Tj (RUA ALVARO ARANTES, 0405, Não informado, JARDIM SANTO ANTONIO, Piumhi, MG, Cep - 37925-000) Tj"
        ."\n(Número de Controle:) Tj (50424) Tj (Chave de Autenticidade:) Tj (15A39239C8CFD54AA25C8D4F945966D101) Tj"
        ."\n(http://webcidadao.com.br:80/web-cidadao-) Tj (web/login?codAux=9CHJUT&pagina=VALIDAR_AUTENTICIDADE&codigoAutenticacao=15A39239C8CFD54AA25C8D4F945966D101) Tj"
        ."\n(Prefeitura Municipal de Piumhi, Quinta-feira, 27 de Agosto de 2026) Tj (Qualquer rasura invalida a certidão.) Tj (Validade do documento: 60 DIAS) Tj";

    // CP1252: o literal do PDF não é UTF-8, e é daí que vem a conversão do parser.
    $stream = gzcompress(mb_convert_encoding($texto, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.5\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

function telaResultado(bool $emitiu, ?string $aviso = null): string
{
    $growl = $aviso !== null
        ? '<script>$(function(){PrimeFaces.cw(\'Growl\',\'widget_growl\',{id:\'growl\',msgs:[{summary:"'.$aviso.'",detail:"",severity:\'error\'}]});});</script>'
        : '';

    // O template do diálogo escondido acompanha TODA resposta, inclusive a bem-sucedida.
    return '<html><body>'.($emitiu ? '<a href="#">Visualizar Certidão</a>' : '')
        .$growl.'<div class="ui-growl">Error! Resposta da soma errada!</div></body></html>';
}

/** Provider com o captcha já resolvido — o CapSolver real não entra em teste. */
function providerWebCidadao(?string $token = 'TOKEN-DO-CAPTCHA'): WebCidadaoProvider
{
    $captcha = new class($token) extends CapSolver
    {
        public function __construct(private ?string $token) {}

        public function resolverRecaptchaV2(string $siteKey, string $pageUrl, ?int $tetoSegundos = null): ?string
        {
            return $this->token;
        }
    };

    return new WebCidadaoProvider($captcha);
}

function paramsPiumhi(string $documento = '07464960000151'): array
{
    return (new CndMunicipalDiretaFonte)->params([
        'documento' => $documento, 'municipio' => 'Piumhi', 'uf' => 'MG',
    ]);
}

it('emite a certidão e lê número, chave e validade do PDF', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: true)),
        '*exibircertidaodebito.xhtml' => Http::response('<object type="application/pdf" data="/web-cidadao-web/gerarPdf?pfdrid_c=true">'),
        '*gerarPdf*' => Http::response(pdfCertidaoPiumhi()),
    ]);

    $resposta = providerWebCidadao()->consultar('webcidadao/certidao-debitos', paramsPiumhi());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_controle'])->toBe('50424')
        ->and($resposta->raw['chave_autenticidade'])->toBe('15A39239C8CFD54AA25C8D4F945966D101')
        ->and($resposta->raw['validade_dias'])->toBe(60)
        ->and($resposta->raw['contribuinte'])->toBe('QUEIJOS PIUMHI LTDA - EPP')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');

    // A validade sai em DIAS e vira data, senão a certidão fica fora do alerta de vencimento.
    $bloco = (new CndMunicipalDiretaFonte)->normalizar($resposta->raw)['cnd_municipal_direta'];

    expect($bloco['data_validade'])->toBe('26/10/2026')
        ->and($bloco['emissao_data'])->toBe('27/08/2026')
        ->and($bloco['certidao_codigo'])->toBe('50424')
        // A UF sai no bloco porque a fonte a conhece pela cobertura: sem ela o card seria
        // "CND Municipal" sem estado, dependendo de um fallback do alvo.
        ->and($bloco['uf'])->toBe('MG')
        ->and($bloco['municipio'])->toBe('Piumhi');
});

it('não confunde o template escondido de "soma errada" com captcha reprovado', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: true)),
        '*exibircertidaodebito.xhtml' => Http::response('<object data="/web-cidadao-web/gerarPdf">'),
        '*gerarPdf*' => Http::response(pdfCertidaoPiumhi()),
    ]);

    // A tela de entrada e a resposta trazem a frase; mesmo assim a consulta é bem-sucedida.
    expect(providerWebCidadao()->consultar('webcidadao/certidao-debitos', paramsPiumhi())->status)->toBe('sucesso');
});

it('trata cadastro inexistente como NAO_ENCONTRADA, nunca como negativa', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(
            telaResultado(emitiu: false, aviso: 'CNPJ NÃO LOCALIZADO \\u2013 PROCURE A PREFEITURA PARA MAIORES INFORMAÇÕES'),
        ),
    ]);

    $resposta = providerWebCidadao()->consultar('webcidadao/certidao-debitos', paramsPiumhi('33000167000101'));

    expect($resposta->status)->toBe('nao_encontrado');

    $bloco = (new CndMunicipalDiretaFonte)->normalizar($resposta->raw, $resposta->status)['cnd_municipal_direta'];

    expect($bloco['status'])->toBe('NAO_ENCONTRADA')
        // O `–` do literal JS vira travessão de verdade na frase que o cliente lê.
        ->and($bloco['mensagem'])->toContain('–')
        ->and($bloco['mensagem'])->not->toContain('u2013');
});

it('devolve retry quando o captcha não é resolvido, sem inventar nada consta', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: true)),
    ]);

    $resposta = providerWebCidadao(token: null)->consultar('webcidadao/certidao-debitos', paramsPiumhi());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and((new CndMunicipalDiretaFonte)->normalizar($resposta->raw, $resposta->status))->toBe([]);
});

it('recusa HTML disfarçado de PDF quando a sessão expira', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: true)),
        '*exibircertidaodebito.xhtml' => Http::response('<object data="/web-cidadao-web/gerarPdf">'),
        // `200` com HTML: é o que o portal devolve quando a sessão morreu.
        '*gerarPdf*' => Http::response('<html><body>Sessão expirada</body></html>'),
    ]);

    expect(providerWebCidadao()->consultar('webcidadao/certidao-debitos', paramsPiumhi())->status)->toBe('retry');
});

it('submete o formulário da BUSCA, não o diálogo de login', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: false, aviso: 'CNPJ NÃO LOCALIZADO')),
    ]);

    providerWebCidadao()->consultar('webcidadao/certidao-debitos', paramsPiumhi());

    Http::assertSent(function ($requisicao) {
        if ($requisicao->method() !== 'POST') {
            return false;
        }

        $corpo = $requisicao->data();

        return array_key_exists('formularioDefault', $corpo)
            && ! array_key_exists('j_idt16', $corpo)
            && ($corpo['formularioDefault:j_idt72:j_idt84:cpfCnpj'] ?? null) === '07464960000151'
            && ($corpo['g-recaptcha-response'] ?? null) === 'TOKEN-DO-CAPTCHA'
            && ($corpo['javax.faces.ViewState'] ?? null) === 'VS-123:456';
    });
});

it('só roda nos municípios da cobertura e explica quando não roda', function () {
    $fonte = new CndMunicipalDiretaFonte;

    expect($fonte->aplicavelPara(['documento' => '07464960000151', 'municipio' => 'Piumhi', 'uf' => 'MG']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '07464960000151', 'municipio' => 'São Paulo', 'uf' => 'SP']))->toBeFalse()
        // Sem município na ficha a fonte se cala — e o motivo diz o que fazer.
        ->and($fonte->aplicavelPara(['documento' => '07464960000151']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['documento' => '07464960000151']))->toContain('município')
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and(CndMunicipalDiretaFonte::cobertura())->toBe(['Piumhi/MG'])
        // Agrupada por UF é o que o painel de cobertura do catálogo desenha. Município sem
        // `cod_aux` fica de fora dos dois: sem o código o caminho direto não roda, e anunciar a
        // cidade seria prometer no card o que `aplicavelPara()` recusa.
        ->and(CndMunicipalDiretaFonte::coberturaPorUf())->toBe(['MG' => ['Piumhi']]);
});

it('aceita CPF pelo mesmo caminho do CNPJ', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: true)),
        '*exibircertidaodebito.xhtml' => Http::response('<object data="/web-cidadao-web/gerarPdf">'),
        '*gerarPdf*' => Http::response(pdfCertidaoPiumhi()),
    ]);

    $fonte = new CndMunicipalDiretaFonte;
    $alvo = ['documento' => '11144477735', 'municipio' => 'Piumhi', 'uf' => 'MG', 'tipo_pessoa' => 'PF'];

    expect($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and(providerWebCidadao()->consultar($fonte->slugPara($alvo), $fonte->params($alvo))->status)->toBe('sucesso');
});

it('lê "positiva com efeito de negativa" como regularidade, não como débito', function () {
    Http::fake([
        '*login?codAux*' => Http::response(telaWebCidadao()),
        '*certidaodebitos.xhtml' => Http::response(telaResultado(emitiu: true)),
        '*exibircertidaodebito.xhtml' => Http::response('<object data="/web-cidadao-web/gerarPdf">'),
        '*gerarPdf*' => Http::response(pdfCertidaoPiumhi(
            tipo: 'Certidão Positiva com Efeito de Negativa de Débitos',
            corpo: 'possui débito com exigibilidade suspensa',
        )),
    ]);

    $resposta = providerWebCidadao()->consultar('webcidadao/certidao-debitos', paramsPiumhi());
    $bloco = (new CndMunicipalDiretaFonte)->normalizar($resposta->raw)['cnd_municipal_direta'];

    expect($bloco['status'])->toBe('Positiva com efeito de negativa')
        ->and($bloco['mensagem'])->toContain('exigibilidade suspensa');
});
