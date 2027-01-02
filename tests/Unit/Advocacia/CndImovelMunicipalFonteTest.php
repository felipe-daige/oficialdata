<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Consultas\Providers\TributosWebProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Certidão de débitos do IMÓVEL no Tributos Web (Smarapd/SIL), pela inscrição imobiliária.
 *
 * Medido em Vila Velha em 26/11/2026: a aba abre sem login, o captcha é de IMAGEM, o envio é um
 * `fastSubmit` ao servlet e a resposta é texto `true¬{id}` / `false¬{mensagem}`. As frases
 * "Nenhum cadastro foi encontrado." e "Texto da imagem incorreto." são as da origem. O caminho do
 * PDF (`checkrel` + `finalizar ExecRel`) vem do JavaScript do portal e ainda não teve emissão real.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_imovel_municipal']);
    config()->set('consultas.providers.tributos_web.tentativas_captcha', 2);
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'es:vila-velha' => ['nome' => 'Vila Velha', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://tributacao.vv.test/tbw'],
        'es:serra' => ['nome' => 'Serra', 'uf' => 'ES', 'sistema' => 'tributos_web', 'base_url' => 'https://tributacao.serra.test:8080/tbserra', 'ativo' => false],
    ]);
});

/** A aba como a origem entrega: aspas simples, form `id='form'`, campos com o prefixo da aba. */
function tbwTela(string $prefixo = 'i25', bool $comDono = false): string
{
    // Mogi das Cruzes, Itaquaquecetuba, Cariacica, Sertãozinho e Cubatão: campo do documento do dono.
    $dono = $comDono ? "<input tipo='_input' name='{$prefixo}cnpj' id='{$prefixo}cnpj' type='text' value=''/>" : '';

    return <<<HTML
    <html><body>
    <form action='/tbw/servlet/controle' id='form' name='form' tipo='form'>
      <input type='hidden' id="_{$prefixo}panel1status" name="_{$prefixo}panel1status" value=""/>
      <label tipo='_label' for='{$prefixo}inscricao'>Inscrição do Imóvel</label>
      <input tipo='_input' autocomplete='off' name='{$prefixo}inscricao' id='{$prefixo}inscricao' type='text' value=''/>
      {$dono}
      <img id='{$prefixo}captchaimg' src='/tbw/getCaptcha.jpg'/>
      <input tipo='_input' name='{$prefixo}captchafield' id='{$prefixo}captchafield' type='text' value=''/>
      <button id='{$prefixo}btngerar' type='button' onclick='{$prefixo}btngerar_onclick(this)'>Gerar</button>
      <input type='hidden' name='originurl' value='loginWeb.jsp'/>
      <input type='hidden' name='_context' value='/tbw'/>
      <input type='hidden' name='obj' id='obj' value='ServicosWebSite'/>
      <input type='hidden' name='win' id='win' value='W1'/>
      <input type='hidden' name='tag' id='tag' value=''/>
      <input type='hidden' name='cmd' id='cmd' value=''/>
      <input type='hidden' name='parametros' id='parametros' value=''/>
      <input type='radio' name='opcao' value='1'/>
    </form>
    </body></html>
    HTML;
}

/** PDF mínimo com o texto num stream comprimido, como o parser de certidões lê. */
function tbwPdf(string $titulo = 'CERTIDÃO NEGATIVA DE DÉBITOS IMOBILIÁRIOS'): string
{
    $texto = "(PREFEITURA MUNICIPAL DE VILA VELHA) Tj ({$titulo}) Tj\n"
        .'(Certidão Nº: 12345/2026) Tj (Inscrição do Imóvel: 0123456) Tj'
        ."\n(Data de emissão: 27/11/2026) Tj (Válida até 26/01/2027) Tj";

    $stream = gzcompress(mb_convert_encoding($texto, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/**
 * Portal falso: responde pela URL e, no servlet, pelo `cmd`/`tag` do corpo — os três POSTs vão ao
 * MESMO endereço. `$gerar` é a fila de respostas do botão gerar (uma por tentativa).
 *
 * @param  list<string>  $gerar
 */
function tbwPortal(array $gerar, string $pronto = 'true', ?string $documento = null, ?array &$envios = null, bool $comDono = false): void
{
    $envios = [];

    Http::fake(function (Request $request) use (&$gerar, $pronto, $documento, &$envios, $comDono) {
        $url = $request->url();

        if (str_contains($url, 'loginWeb.jsp')) {
            return Http::response(tbwTela(comDono: $comDono));
        }

        if (str_contains($url, 'getCaptcha.jpg')) {
            return Http::response("\xFF\xD8\xFFimagem", 200, ['Content-Type' => 'image/jpeg']);
        }

        if (str_contains($url, '/tbw/servlet/controle')) {
            $corpo = $request->data();
            $envios[] = ['corpo' => $corpo, 'bruto' => $request->body()];

            // Como o portal real (medido em 28/11/2026): sem os campos do formulário, o servlet
            // responde `<error>null</error>` ao checkrel e ao finalizar.
            $comForm = ($corpo['obj'] ?? null) === 'ServicosWebSite';

            return match ($corpo['cmd'] ?? null) {
                'checkrel' => Http::response($comForm ? $pronto : '<error>null</error>'),
                'finalizar' => $comForm
                    ? Http::response($documento ?? tbwPdf(), 200, ['Content-Type' => 'application/pdf'])
                    : Http::response('<error>null</error>'),
                default => Http::response(array_shift($gerar) ?? 'false¬sem resposta'),
            };
        }

        return Http::response('', 404);
    });
}

/** Provider com captcha de imagem resolvido — o CapSolver real não entra em teste. */
function tbwProvider(?string $texto = 'pby6d', ?int &$chamadas = null): TributosWebProvider
{
    $chamadas = 0;

    $captcha = new class($texto, $chamadas) extends CapSolver
    {
        private ?string $texto;

        private mixed $chamadas;

        public function __construct(?string $texto, int &$chamadas)
        {
            $this->texto = $texto;
            $this->chamadas = &$chamadas;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->chamadas++;

            return $this->texto;
        }
    };

    return new TributosWebProvider($captcha);
}

function tbwParams(string $inscricao = '0123456'): array
{
    return (new CndImovelMunicipalFonte)->params([
        'documento' => '63112970000107',
        'inscricao_imobiliaria' => $inscricao,
        'municipio_imovel' => 'Vila Velha',
        'uf_imovel' => 'ES',
    ]);
}

it('emite a certidão do imóvel: gerar, checkrel e finalizar, e lê o tipo no PDF', function () {
    tbwPortal(['true¬987'], envios: $envios);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['data_validade'])->toBe('26/01/2027')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');

    // O pedido como o portal manda: comando vazio, `fastSubmit`, botão da aba e os ocultos do form.
    $gerar = $envios[0];
    expect($gerar['bruto'])->toStartWith('cmd=&parametros=&submitedType=fastSubmit&tag=i25btngerar&')
        ->and($gerar['corpo']['i25inscricao'])->toBe('0123456')
        ->and($gerar['corpo']['i25captchafield'])->toBe('pby6d')
        ->and($gerar['corpo']['obj'])->toBe('ServicosWebSite')
        ->and($gerar['corpo'])->not->toHaveKey('opcao');

    // Depois o relatório: o id do `true¬{id}` vai no checkrel e no ExecRel.
    expect($envios[1]['corpo'])->toMatchArray(['cmd' => 'checkrel', 'parametros' => '987'])
        ->and($envios[2]['corpo'])->toMatchArray(['cmd' => 'finalizar', 'parametros' => 'ExecRel,987', 'submitedType' => 'toNewWin']);

    $bloco = (new CndImovelMunicipalFonte)->normalizar($resposta->raw)['cnd_imovel_municipal'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['inscricao_imobiliaria'])->toBe('0123456')
        ->and($bloco['municipio'])->toBe('Vila Velha')
        ->and($bloco['uf'])->toBe('ES')
        ->and($bloco['mensagem'])->toContain('não constam débitos do imóvel')
        ->and($bloco['mensagem'])->not->toContain('—');
});

it('inscrição que a prefeitura não conhece é NAO_ENCONTRADA, nunca negativa', function () {
    tbwPortal(['false¬Nenhum cadastro foi encontrado.']);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams('000000000'));

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->origemRespondeu)->toBeTrue();

    $bloco = (new CndImovelMunicipalFonte)->normalizar($resposta->raw, $resposta->status)['cnd_imovel_municipal'];

    expect($bloco['status'])->toBe('NAO_ENCONTRADA')
        ->and($bloco['mensagem'])->toBe('Nenhum cadastro foi encontrado.');
});

it('captcha recusado tenta de novo com imagem nova e segue quando passa', function () {
    tbwPortal(['false¬Texto da imagem incorreto.', 'true¬55'], envios: $envios);

    $resposta = tbwProvider(chamadas: $chamadas)->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($chamadas)->toBe(2)
        ->and($envios[2]['corpo']['parametros'])->toBe('55');
});

it('captcha recusado em todas as tentativas é retry, sem veredito', function () {
    tbwPortal(['false¬Texto da imagem incorreto.', 'false¬Texto da imagem incorreto.']);

    $resposta = tbwProvider(chamadas: $chamadas)->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe(2)
        ->and((new CndImovelMunicipalFonte)->normalizar($resposta->raw, $resposta->status))->toBe([]);
});

it('captcha que o solver não lê é retry e nem chega a enviar', function () {
    tbwPortal([], envios: $envios);

    expect(tbwProvider(texto: null)->consultar('tributos-web/certidao-negativa-imovel', tbwParams())->status)->toBe('retry')
        ->and($envios)->toBe([]);
});

it('recusa por débito é certidão positiva sem documento', function () {
    tbwPortal(['false¬Existem débitos para o imóvel. Não é possível emitir a certidão.']);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeFalse();

    $bloco = (new CndImovelMunicipalFonte)->normalizar($resposta->raw)['cnd_imovel_municipal'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['mensagem'])->toContain('recusou a certidão negativa do imóvel por débito')
        ->and($bloco['mensagem'])->toContain('Existem débitos para o imóvel');
});

it('manda o documento do alvo como o do dono; só vai ao portal se a tela tiver o campo', function () {
    expect(tbwParams()['documento_proprietario'])->toBe('63112970000107');

    $cpf = (new CndImovelMunicipalFonte)->params([
        'documento' => '123.456.789-09', 'inscricao_imobiliaria' => '0123456', 'municipio_imovel' => 'Vila Velha', 'uf_imovel' => 'ES',
    ]);
    expect($cpf['documento_proprietario'])->toBe('12345678909');

    // Vila Velha não tem o campo: o documento não sai daqui.
    tbwPortal(['true¬987'], envios: $envios);
    tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());
    expect($envios[0]['corpo'])->not->toHaveKey('i25cnpj');
});

it('cidade que pede o documento do dono (Mogi, Cariacica…) recebe o CPF/CNPJ do alvo no campo dela', function () {
    tbwPortal(['true¬987'], envios: $envios, comDono: true);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($envios[0]['corpo']['i25cnpj'])->toBe('63112970000107')
        ->and($envios[0]['corpo']['i25inscricao'])->toBe('0123456');
});

it('cidade que pede o documento do dono, sem documento, não gasta captcha', function () {
    tbwPortal([], envios: $envios, comDono: true);

    $resposta = tbwProvider(chamadas: $chamadas)->consultar('tributos-web/certidao-negativa-imovel', ['documento_proprietario' => ''] + tbwParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->mensagem)->toContain('CPF/CNPJ do proprietário')
        ->and($chamadas)->toBe(0)
        ->and($envios)->toBe([]);
});

it('com o documento do dono, cadastro não localizado avisa que o par inscrição + dono não confere', function () {
    tbwPortal(['false¬Cadastro de Imobiliário/Contribuinte não localizado!! '], comDono: true);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->raw['mensagem'])->toStartWith('Cadastro de Imobiliário/Contribuinte não localizado!!')
        ->and($resposta->raw['mensagem'])->toContain('CPF/CNPJ consultado é o do dono no cadastro da prefeitura');
});

it('"restrições" (Mogi, Cariacica, medido em 30/11/2026) é positiva sem documento, com a frase sem HTML', function () {
    tbwPortal(['false¬<p>Aten&ccedil;&atilde;o! Foram encontradas restri&ccedil;&otilde;es. Favor entrar em contato com a prefeitura.</p>¬'], comDono: true);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeFalse()
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['mensagem'])->toBe('Atenção! Foram encontradas restrições. Favor entrar em contato com a prefeitura.');
});

it('frase desconhecida da origem é fatal sem cobrança e preserva o texto', function () {
    tbwPortal(['false¬Serviço temporariamente indisponível para este cadastro.']);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->mensagem)->toBe('Serviço temporariamente indisponível para este cadastro.');
});

it('documento que não é PDF volta retry, nunca vira certidão', function () {
    tbwPortal(['true¬987'], documento: '<html><body>Sessão expirada</body></html>');

    expect(tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams())->status)->toBe('retry');
});

it('relatório não liberado no checkrel volta retry', function () {
    tbwPortal(['true¬987'], pronto: 'false,param,{}');

    expect(tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams())->status)->toBe('retry');
});

it('PDF sem o tipo legível fica INDETERMINADO, sem supor negativa', function () {
    tbwPortal(['true¬987'], documento: tbwPdf('DOCUMENTO DE ARRECADAÇÃO'));

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());
    $bloco = (new CndImovelMunicipalFonte)->normalizar($resposta->raw)['cnd_imovel_municipal'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('Confira o PDF');
});

it('lê o prefixo dos campos da tela, sem fixar i25', function () {
    $form = (new TributosWebProvider)->lerFormulario(str_replace('i25', 'i31', tbwTela()), 'https://tributacao.vv.test/tbw');

    expect($form['prefixo'])->toBe('i31')
        ->and($form['action'])->toBe('https://tributacao.vv.test/tbw/servlet/controle')
        ->and($form['captcha'])->toBe('https://tributacao.vv.test/tbw/getCaptcha.jpg')
        ->and($form['campos'])->not->toHaveKeys(['cmd', 'parametros', 'tag']);
});

it('entende a resposta em Latin-1 do portal antigo', function () {
    $provider = new TributosWebProvider;

    expect($provider->lerRetorno(mb_convert_encoding('false¬Nenhum cadastro foi encontrado.', 'ISO-8859-1', 'UTF-8')))
        ->toBe(['ok' => false, 'valor' => 'Nenhum cadastro foi encontrado.'])
        ->and($provider->lerRetorno('true¬123'))->toBe(['ok' => true, 'valor' => '123'])
        ->and($provider->lerRetorno('<html>erro</html>'))->toBeNull();
});

it('identifica o imóvel pelo município DELE, sem cair no município da pessoa', function () {
    $fonte = new CndImovelMunicipalFonte;

    // Pessoa de Vila Velha, imóvel sem município informado: a numeração de inscrição é local, e
    // usar o município do cadastro daria a certidão de outro imóvel.
    expect($fonte->aplicavelPara(['inscricao_imobiliaria' => '0123456', 'municipio' => 'Vila Velha', 'uf' => 'ES']))->toBeFalse()
        ->and($fonte->aplicavelPara(['inscricao_imobiliaria' => '0123456', 'municipio_imovel' => 'Vila Velha', 'uf_imovel' => 'es']))->toBeTrue()
        ->and($fonte->aplicavelPara(['municipio_imovel' => 'Vila Velha', 'uf_imovel' => 'ES']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('inscrição imobiliária');
});

it('cidade inativa fica fora da cobertura e da aplicação', function () {
    $fonte = new CndImovelMunicipalFonte;

    expect($fonte->aplicavelPara(['inscricao_imobiliaria' => '1', 'municipio_imovel' => 'Serra', 'uf_imovel' => 'ES']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['inscricao_imobiliaria' => '1', 'municipio_imovel' => 'Serra', 'uf_imovel' => 'ES']))->toContain('Serra/ES')
        ->and(CndImovelMunicipalFonte::coberturaPorUf())->toBe(['ES' => ['Vila Velha']]);
});

it('nasce desligada: só abre com a chave liberada', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new CndImovelMunicipalFonte)->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_imovel_municipal']);

    expect((new CndImovelMunicipalFonte)->pronta())->toBeTrue();
});

it('abre só as cidades com emissão real provada: Vila Velha, Belo Horizonte e São Paulo', function () {
    $consultas = require base_path('config/consultas.php');
    $advocacia = require base_path('config/advocacia.php');
    $mapa = $consultas['cnd_imovel_municipal']['municipios'];
    $ativa = fn (string $chave) => ($mapa[$chave]['ativo'] ?? true) !== false;

    expect($advocacia['fontes_publicas_liberadas'])->toContain('cnd_imovel_municipal')
        ->and($ativa('es:vila-velha'))->toBeTrue()
        ->and($ativa('mg:belo-horizonte'))->toBeTrue()
        ->and($ativa('es:cariacica'))->toBeFalse()
        // São Paulo: emissão pelo nó próprio rpa-sp-iptu em 29/11/2026 (nº 0002665489-2026).
        ->and($ativa('sp:sao-paulo'))->toBeTrue()
        ->and($ativa('es:serra'))->toBeFalse()
        // Sondadas em 29/11/2026: mesmo formulário de Vila Velha, mas com o CPF/CNPJ do dono, e
        // nenhuma inscrição de prova localizada sem ele. Fechadas até a emissão real.
        ->and($ativa('sp:mogi-das-cruzes'))->toBeFalse()
        ->and($ativa('sp:itaquaquecetuba'))->toBeFalse()
        ->and($ativa('sp:sertaozinho'))->toBeFalse()
        ->and($ativa('sp:cubatao'))->toBeFalse();
});

it('do Betha abrem só as 20 prefeituras com emissão pelo alvo do endpoint (30/11/2026)', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];
    $abertas = array_keys(array_filter($mapa, fn (array $m) => ($m['sistema'] ?? null) === 'betha_cidadao_web' && ($m['ativo'] ?? true) !== false));
    sort($abertas);

    // Divinópolis e Varginha na 2ª prova (leitura dos modelos de PDF corrigida, nº 46603 e 30112).
    expect($abertas)->toBe(['mg:alfenas', 'mg:barbacena', 'mg:claudio', 'mg:divinopolis', 'mg:formiga', 'mg:ibirite', 'mg:itauna', 'mg:lagoa-da-prata', 'mg:varginha', 'rj:cachoeiras-de-macacu', 'rj:pinheiral', 'rj:resende', 'sp:araras', 'sp:atibaia', 'sp:batatais', 'sp:jardinopolis', 'sp:santa-fe-do-sul', 'sp:santa-rosa-de-viterbo', 'sp:serrana', 'sp:socorro'])
        ->and($mapa['mg:ribeirao-das-neves']['ativo'])->toBeFalse();
});

it('a configuração real cobre Vila Velha e Cariacica, com Serra inativa', function () {
    $municipios = require base_path('config/consultas.php');
    $mapa = $municipios['cnd_imovel_municipal']['municipios'];

    expect($mapa)->toHaveKeys(['es:vila-velha', 'es:cariacica', 'es:serra', 'sp:mogi-das-cruzes', 'sp:itaquaquecetuba', 'sp:sertaozinho', 'sp:cubatao'])
        ->and($mapa['es:serra']['ativo'])->toBeFalse();

    foreach (['es:vila-velha', 'es:cariacica', 'sp:mogi-das-cruzes', 'sp:itaquaquecetuba', 'sp:sertaozinho', 'sp:cubatao'] as $chave) {
        expect($mapa[$chave]['sistema'])->toBe('tributos_web')
            ->and($mapa[$chave]['base_url'])->toStartWith('https://');
    }
});

it('Betha manda a entidade da prefeitura e a inscrição como foi escrita', function () {
    $fonte = new CndImovelMunicipalFonte;
    $params = $fonte->params(imovelAlvo(' 02.02.009.0174.0006.001 ', 'Barbacena', 'MG'));

    expect($params)->toMatchArray([
        'sistema' => 'betha_cidadao_web',
        'base_url' => 'https://e-gov.betha.com.br/cdweb',
        'entidade' => '668',
        'inscricao' => '02.02.009.0174.0006.001',
        'municipio' => 'Barbacena',
        'uf' => 'MG',
    ]);
});

it('a configuração real traz as prefeituras do Betha com entidade', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];
    $betha = array_filter($mapa, fn (array $m) => ($m['sistema'] ?? null) === 'betha_cidadao_web');

    expect(count($betha))->toBeGreaterThanOrEqual(60)
        ->and($mapa['mg:barbacena'] ?? null)->toMatchArray([
            'nome' => 'Barbacena', 'uf' => 'MG', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '668', 'ativo' => true,
        ])
        ->and($mapa['mg:divinopolis']['entidade'] ?? null)->toBe('10065');

    foreach ($betha as $chave => $m) {
        expect($m['entidade'])->toMatch('/^\d+$/', $chave)
            ->and($m['ativo'])->toBeBool()
            ->and(in_array($m['uf'], ['MG', 'SP', 'RJ', 'ES'], true))->toBeTrue()
            ->and($chave)->toBe(strtolower($m['uf']).':'.\App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte::normalizarCidade($m['nome']));
    }
});

it('a configuração real traz as prefeituras do Conam sem captcha; abertas só as 8 com emissão pelo endpoint (30/11/2026)', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];
    $conam = array_filter($mapa, fn (array $m) => ($m['sistema'] ?? null) === 'conam_cidadao');

    expect(array_keys($conam))->toContain('sp:ferraz-de-vasconcelos', 'sp:poa', 'sp:caieiras')
        ->and($conam)->not->toHaveKey('sp:praia-grande')
        ->and($mapa['sp:poa']['base_url'])->toBe('https://portal.cidadao.conam.com.br/poa');

    $abertas = array_keys(array_filter($conam, fn (array $m) => $m['ativo'] !== false));
    sort($abertas);
    expect($abertas)->toBe(['sp:barra-bonita', 'sp:caieiras', 'sp:ferraz-de-vasconcelos', 'sp:igaracu-do-tiete', 'sp:itapeva', 'sp:poa', 'sp:porto-ferreira', 'sp:santa-rita-do-passa-quatro']);

    foreach ($conam as $chave => $m) {
        expect($m['base_url'])->toStartWith('https://portal.cidadao.conam.com.br/')
            ->and($m['ativo'])->toBeBool()
            ->and($chave)->toBe('sp:'.\App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte::normalizarCidade($m['nome']));
    }
});

it('a configuração real traz o Rio no sistema próprio, aberto desde a emissão pelo endpoint (30/11/2026)', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];

    expect($mapa['rj:rio-de-janeiro'] ?? null)->toMatchArray([
        'nome' => 'Rio de Janeiro',
        'uf' => 'RJ',
        'sistema' => 'rio_certidao_fiscal',
        'base_url' => 'https://www2.rio.rj.gov.br/smf/iptucertfiscal',
        'ativo' => true,
    ]);
});

it('a configuração real traz o Cetil com cadastro imobiliário, aberto só o que emitiu pelo endpoint (30/11/2026)', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];
    $cetil = array_filter($mapa, fn (array $m) => ($m['sistema'] ?? null) === 'cetil_cidadao');

    expect(array_keys($cetil))->toContain('mg:montes-claros', 'rj:araruama', 'sp:campo-limpo-paulista')
        // Só emitem pelo CPF/CNPJ do dono, pedem sequência ou só têm HTTP: fora do mapa.
        ->and($cetil)->not->toHaveKeys(['sp:sao-roque', 'mg:arcos', 'sp:sao-pedro', 'sp:teodoro-sampaio']);

    $abertas = array_keys(array_filter($cetil, fn (array $m) => $m['ativo'] !== false));
    sort($abertas);
    expect($abertas)->toBe(['mg:montes-claros', 'rj:araruama']);

    foreach ($cetil as $chave => $m) {
        expect($m['base_url'])->toStartWith('https://')
            ->and($m['base_url'])->toEndWith('/cidadao')
            ->and($m['identificador'])->toBe('cadastro')
            ->and($chave)->toBe(strtolower($m['uf']).':'.\App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte::normalizarCidade($m['nome']));
    }
});

it('Cetil: o cadastro vai só com dígitos, sem o dígito verificador', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'rj:araruama' => ['nome' => 'Araruama', 'uf' => 'RJ', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-araruama.cidade360.cloud:8443/cidadao'],
    ]);
    $fonte = new CndImovelMunicipalFonte;
    $alvo = fn (string $numero) => ['documento' => '63112970000107', 'imovel_prefeitura' => 'rj:araruama', 'inscricao_imobiliaria' => $numero];

    expect($fonte->params($alvo('106964-0'))['inscricao'])->toBe('106964')
        ->and($fonte->aplicavelPara($alvo('106964')))->toBeTrue()
        ->and($fonte->aplicavelPara($alvo('1.07.1R.002.0002.00')))->toBeFalse();
});

it('a configuração real traz Niterói no e-Cidade, aberta desde a emissão pelo endpoint (30/11/2026)', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];

    expect($mapa['rj:niteroi'] ?? null)->toMatchArray([
        'nome' => 'Niterói',
        'uf' => 'RJ',
        'sistema' => 'ecidade_matricula',
        'base_url' => 'https://portais.niteroi.rj.gov.br/e-cidadeonline',
        'identificador' => 'matricula',
        'ativo' => true,
    ]);
});

it('Niterói: a matrícula vai só com dígitos e o que não é número não roda nem cobra', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'rj:niteroi' => ['nome' => 'Niterói', 'uf' => 'RJ', 'sistema' => 'ecidade_matricula', 'base_url' => 'https://portais.niteroi.rj.gov.br/e-cidadeonline'],
    ]);
    $fonte = new CndImovelMunicipalFonte;
    $alvo = fn (string $numero) => ['documento' => '63112970000107', 'imovel_prefeitura' => 'rj:niteroi', 'inscricao_imobiliaria' => $numero];

    expect($fonte->aplicavelPara($alvo('126.462-1')))->toBeTrue()
        ->and($fonte->params($alvo('126.462-1'))['inscricao'])->toBe('1264621')
        ->and($fonte->aplicavelPara($alvo('12A4621')))->toBeFalse()
        ->and($fonte->aplicavelPara($alvo('12345678901')))->toBeFalse();
});

it('o card do resultado mostra a certidão do imóvel com o veredito e a frase', function () {
    $fonte = new CndImovelMunicipalFonte;
    $negativa = $fonte->normalizar([
        'emitida' => true, 'status' => 'Negativa', 'inscricao' => '0123456',
        'municipio' => 'Vila Velha', 'uf' => 'ES', 'data_validade' => '26/01/2027',
    ])['cnd_imovel_municipal'];
    $recusada = $fonte->normalizar([
        'emitida' => false, 'status' => 'Positiva', 'inscricao' => '0123456',
        'municipio' => 'Vila Velha', 'uf' => 'ES', 'mensagem' => 'Existem débitos para o imóvel.',
    ])['cnd_imovel_municipal'];

    $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
    $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    $card = collect($presenter->blocos(new \App\Models\ConsultaResultado(['resultado_dados' => [
        'cnd_imovel_municipal' => $negativa,
    ]])))->keyBy('chave')['cnd_imovel_municipal'] ?? null;

    expect($card)->not->toBeNull()
        ->and(json_encode($card, $json))->toContain('Certidão de débitos do imóvel (IPTU)')
        ->and(json_encode($card, $json))->toContain('não constam débitos do imóvel')
        ->and(collect($card['itens'])->firstWhere('label', 'Inscrição do imóvel')['valor'] ?? null)->toBe('0123456');

    $card = collect($presenter->blocos(new \App\Models\ConsultaResultado(['resultado_dados' => [
        'cnd_imovel_municipal' => $recusada,
    ]])))->keyBy('chave')['cnd_imovel_municipal'] ?? null;

    expect(json_encode($card, $json))->toContain('Existem débitos para o imóvel');
});

/** Alvo de imóvel numa cidade do mapa; põe SP, BH, Rio e Barbacena (ativas) no mapa do teste. */
function imovelAlvo(string $inscricao, string $cidade, string $uf): array
{
    config()->set('consultas.cnd_imovel_municipal.municipios', array_merge(
        (array) config('consultas.cnd_imovel_municipal.municipios'),
        [
            'sp:sao-paulo' => ['nome' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima', 'base_url' => 'https://duc.prefeitura.sp.gov.br/certidoes', 'ativo' => true],
            'mg:belo-horizonte' => ['nome' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online', 'base_url' => 'https://cnd.pbh.gov.br/CNDOnline', 'ativo' => true],
            'rj:rio-de-janeiro' => ['nome' => 'Rio de Janeiro', 'uf' => 'RJ', 'sistema' => 'rio_certidao_fiscal', 'base_url' => 'https://www2.rio.rj.gov.br/smf/iptucertfiscal', 'ativo' => true],
            'mg:barbacena' => ['nome' => 'Barbacena', 'uf' => 'MG', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '668', 'ativo' => true],
        ],
    ));

    return ['documento' => '63112970000107', 'inscricao_imobiliaria' => $inscricao, 'municipio_imovel' => $cidade, 'uf_imovel' => $uf];
}

it('SP normaliza o SQL e manda ao roteador', function () {
    $fonte = new CndImovelMunicipalFonte;
    $params = $fonte->params(imovelAlvo('001.071.0393-1', 'São Paulo', 'SP'));

    expect($fonte->provider())->toBe('prefeitura_imovel')
        ->and($params['sistema'])->toBe('sp_certidao_anonima')
        ->and($params['inscricao'])->toBe('00107103931')
        ->and($params['inscricao_informada'])->toBe('001.071.0393-1');
});

it('BH põe o índice na máscara do campo', function () {
    $fonte = new CndImovelMunicipalFonte;

    expect($fonte->params(imovelAlvo('122085 005 0018', 'Belo Horizonte', 'MG'))['inscricao'])->toBe('122.085 .005 .001.8')
        ->and($fonte->params(imovelAlvo('121374a027 0028', 'Belo Horizonte', 'MG'))['inscricao'])->toBe('121.374A.027 .002.8')
        ->and($fonte->params(imovelAlvo('122085 005 0018', 'Belo Horizonte', 'MG'))['sistema'])->toBe('pbh_cnd_online');
});

it('inscrição de formato inválido não roda nem cobra', function () {
    $fonte = new CndImovelMunicipalFonte;
    $alvo = imovelAlvo('12345', 'São Paulo', 'SP');

    expect($fonte->aplicavelPara($alvo))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo))->toContain('formato')
        ->and($fonte->motivoIndisponivel($alvo))->toContain('São Paulo')
        ->and($fonte->motivoIndisponivel($alvo))->not->toContain('—');
});

it('Tributos Web segue como estava', function () {
    $params = (new CndImovelMunicipalFonte)->params(imovelAlvo('0123456', 'Vila Velha', 'ES'));

    expect($params['sistema'])->toBe('tributos_web')
        ->and($params['inscricao'])->toBe('0123456');
});

it('SQL com dígito verificador errado não roda nem gasta captcha', function () {
    $fonte = new CndImovelMunicipalFonte;
    $aplica = fn (string $sql) => $fonte->aplicavelPara(imovelAlvo($sql, 'São Paulo', 'SP'));

    // Medido em 28/11/2026: o formulário recusa `…0393-2` ("Setor Quadra Lote informado
    // incorretamente") e aceita `…9999-8`, que só cai depois, como SQL inexistente.
    expect($aplica('001.071.0393-1'))->toBeTrue()
        ->and($aplica('001.071.0393-2'))->toBeFalse()
        ->and($aplica('001.071.9999-8'))->toBeTrue()
        ->and($aplica('001.071.9999-7'))->toBeFalse()
        ->and($fonte->motivoIndisponivel(imovelAlvo('001.071.0393-2', 'São Paulo', 'SP')))->toContain('carnê');
});

it('resto 10 do dígito do SQL aceita 0 ou 1 até haver SQL real com esse resto', function () {
    $fonte = new CndImovelMunicipalFonte;
    $aplica = fn (string $sql) => $fonte->aplicavelPara(imovelAlvo($sql, 'São Paulo', 'SP'));

    expect($aplica('001.071.0007-0'))->toBeTrue()
        ->and($aplica('001.071.0007-1'))->toBeTrue()
        ->and($aplica('001.071.0007-2'))->toBeFalse();
});

it('SQL copiado de PDF com travessão também normaliza', function () {
    $fonte = new CndImovelMunicipalFonte;

    expect($fonte->params(imovelAlvo('001.071.0393–1', 'São Paulo', 'SP'))['inscricao'])->toBe('00107103931')
        ->and($fonte->params(imovelAlvo('001.071.0393—1', 'São Paulo', 'SP'))['inscricao'])->toBe('00107103931');
});

it('Rio manda a inscrição com 8 dígitos, zero à esquerda incluído', function () {
    $fonte = new CndImovelMunicipalFonte;
    $inscricao = fn (string $bruta) => $fonte->params(imovelAlvo($bruta, 'Rio de Janeiro', 'RJ'))['inscricao'];

    // Inscrições reais de editais da JFRJ, emitidas em 30/11/2026.
    expect($inscricao('1.721.285-3'))->toBe('17212853')
        ->and($inscricao('0.764.018-8'))->toBe('07640188')
        ->and($inscricao('764018-8'))->toBe('07640188')
        ->and($inscricao('0680440 5'))->toBe('06804405')
        ->and($fonte->params(imovelAlvo('1.721.285-3', 'Rio de Janeiro', 'RJ'))['sistema'])->toBe('rio_certidao_fiscal');
});

it('inscrição do Rio com dígito errado não roda nem gasta captcha', function () {
    $fonte = new CndImovelMunicipalFonte;
    $aplica = fn (string $bruta) => $fonte->aplicavelPara(imovelAlvo($bruta, 'Rio de Janeiro', 'RJ'));

    // Dígito pelo Luhn (módulo 10), que bate nas quatro inscrições reais; medido em 30/11/2026:
    // `1.721.285-4` só cai DEPOIS do captcha, com "Inscrição Imobiliária Inválida!".
    expect($aplica('1.721.285-3'))->toBeTrue()
        ->and($aplica('1.721.285-4'))->toBeFalse()
        ->and($aplica('0.688.460-5'))->toBeTrue()
        ->and($aplica('0.688.460-6'))->toBeFalse()
        ->and($aplica('123456789'))->toBeFalse()
        ->and($aplica('1721A85-3'))->toBeFalse()
        ->and($fonte->motivoIndisponivel(imovelAlvo('1.721.285-4', 'Rio de Janeiro', 'RJ')))->toContain('Rio de Janeiro');
});

it('índice de BH fora do formato não roda', function () {
    $fonte = new CndImovelMunicipalFonte;

    expect($fonte->aplicavelPara(imovelAlvo('12345', 'Belo Horizonte', 'MG')))->toBeFalse()
        ->and($fonte->aplicavelPara(imovelAlvo('122085 005 001', 'Belo Horizonte', 'MG')))->toBeFalse()
        ->and($fonte->motivoIndisponivel(imovelAlvo('12345', 'Belo Horizonte', 'MG')))->toContain('Belo Horizonte');
});

it('a fonte avisa que a emissão pode levar perto de um minuto', function () {
    $aviso = (string) config('consultas.tempos_fontes.cnd_imovel_municipal.prefeitura_imovel.aviso');

    expect($aviso)->toContain('minuto')
        ->and($aviso)->not->toContain('—');
});

/** PDF mínimo com o texto na ORDEM em que o parser lê a certidão real de Vila Velha (28/11/2026). */
function tbwPdfVilaVelha(string $inscricao = '04.06.026.1173.000'): string
{
    $texto = "(PREFEITURA MUNICIPAL DE VILA VELHA) Tj (Data Emissão: Data Geração: 28/11/2026) Tj\n"
        ."(Inscrição Proprietário Responsável Trib Local do Imóvel) Tj ({$inscricao} IdFisico 148514 Situação: Ativo) Tj\n"
        ."(Certificamos que, até a presente data, não existe débito em face do Cadastro Municipal especificado) Tj\n"
        ."(Controle: 273801/2026 28/12/2026 Esta Certidão é valida até: Número da Certidão: 273801/2026) Tj\n"
        ."(DE DÉBITOS PARA COM A FAZENDA PÚBLICA MUNICIPAL) Tj (N° CERTIDÃO NEGATIVA) Tj\n"
        .'(Certidão emitida gratuitamente pela internet em 28/11/2026) Tj';

    $stream = gzcompress(mb_convert_encoding($texto, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

it('checkrel e finalizar levam os campos do formulário, como o portal', function () {
    tbwPortal(['true¬CertidaoNegativadeDebito'], envios: $envios);

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($envios[1]['corpo'])->toMatchArray(['cmd' => 'checkrel', 'parametros' => 'CertidaoNegativadeDebito', 'obj' => 'ServicosWebSite', 'i25inscricao' => '0123456'])
        ->and($envios[2]['corpo'])->toMatchArray(['cmd' => 'finalizar', 'parametros' => 'ExecRel,CertidaoNegativadeDebito', 'submitedType' => 'toNewWin', 'obj' => 'ServicosWebSite']);
});

it('lê número, validade e emissão da certidão real de Vila Velha', function () {
    tbwPortal(['true¬CertidaoNegativadeDebito'], documento: tbwPdfVilaVelha());

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams('04.06.026.1173.000'));

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('273801/2026')
        ->and($resposta->raw['data_validade'])->toBe('28/12/2026')
        ->and($resposta->raw['emissao_data'])->toBe('28/11/2026');
});

it('PDF de outra inscrição não é entregue', function () {
    tbwPortal(['true¬CertidaoNegativadeDebito'], documento: tbwPdfVilaVelha('09.09.099.9999.999'));

    $resposta = tbwProvider()->consultar('tributos-web/certidao-negativa-imovel', tbwParams('04.06.026.1173.000'));

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('endereça a cidade pela chave da lista', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios.mg:belo-horizonte', ['nome' => 'Belo Horizonte', 'uf' => 'MG', 'sistema' => 'pbh_cnd_online', 'base_url' => 'https://cnd.pbh.gov.br/CNDOnline', 'ativo' => true]);
    $fonte = new CndImovelMunicipalFonte;
    $alvo = ['documento' => '63112970000107', 'imovel_prefeitura' => 'mg:belo-horizonte', 'inscricao_imobiliaria' => '122085 005 0018'];

    expect($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->params($alvo))->toMatchArray(['sistema' => 'pbh_cnd_online', 'municipio' => 'Belo Horizonte', 'uf' => 'MG']);
});

it('chave de cidade fechada ou desconhecida não roda', function () {
    $fonte = new CndImovelMunicipalFonte;

    expect($fonte->aplicavelPara(['imovel_prefeitura' => 'es:serra', 'inscricao_imobiliaria' => '1']))->toBeFalse()
        ->and($fonte->aplicavelPara(['imovel_prefeitura' => 'xx:nada', 'inscricao_imobiliaria' => '1']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['imovel_prefeitura' => 'xx:nada', 'inscricao_imobiliaria' => '1']))
        ->toContain('ainda não é emitida para esta cidade')
        ->not->toContain('xx:nada');
});

it('cidade que pede o código do imóvel: a lista diz e só aceita o código, sem rodar nem cobrar a inscrição', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'sp:serrana' => ['nome' => 'Serrana', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '1134', 'identificador' => 'codigo'],
        'sp:socorro' => ['nome' => 'Socorro', 'uf' => 'SP', 'sistema' => 'betha_cidadao_web', 'base_url' => 'https://e-gov.betha.com.br/cdweb', 'entidade' => '12008'],
    ]);
    $fonte = new CndImovelMunicipalFonte;
    $alvo = fn (string $numero) => ['documento' => '63112970000107', 'imovel_prefeitura' => 'sp:serrana', 'inscricao_imobiliaria' => $numero];

    expect(array_column(CndImovelMunicipalFonte::opcoesPrefeitura(), 'label'))->toBe(['Serrana/SP (código do imóvel)', 'Socorro/SP'])
        ->and($fonte->aplicavelPara($alvo('1050425')))->toBeTrue()
        ->and($fonte->params($alvo(' 1050425 '))['inscricao'])->toBe('1050425');

    foreach (['1.053.00624.00.1', '10106013I001091', '02041030115001', '2147483648', '0', ''] as $numero) {
        expect($fonte->aplicavelPara($alvo($numero)))->toBeFalse("aceitou {$numero}");
    }

    expect($fonte->motivoIndisponivel($alvo('1.053.00624.00.1')))->toContain('código do imóvel')->not->toContain('—')
        // A cidade sem a marca segue aceitando a inscrição como está no carnê.
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'imovel_prefeitura' => 'sp:socorro', 'inscricao_imobiliaria' => '01.02.251.0070.001']))->toBeTrue();
});

it('cidade que pede matrícula ou cadastro do IPTU diz isso na lista e na recusa, sem mudar a validação do sistema', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios', [
        'rj:niteroi' => ['nome' => 'Niterói', 'uf' => 'RJ', 'sistema' => 'ecidade_matricula', 'base_url' => 'https://portais.niteroi.rj.gov.br/e-cidadeonline', 'identificador' => 'matricula'],
        'rj:araruama' => ['nome' => 'Araruama', 'uf' => 'RJ', 'sistema' => 'cetil_cidadao', 'base_url' => 'https://webapp1-araruama.cidade360.cloud:8443/cidadao', 'identificador' => 'cadastro'],
        'sp:campinas' => ['nome' => 'Campinas', 'uf' => 'SP', 'sistema' => 'campinas_certidoes_web', 'base_url' => 'https://certidoes-web.campinas.sp.gov.br', 'identificador' => 'cartografico'],
    ]);
    $fonte = new CndImovelMunicipalFonte;
    $alvo = fn (string $chave, string $numero) => ['documento' => '63112970000107', 'imovel_prefeitura' => $chave, 'inscricao_imobiliaria' => $numero];

    expect(array_column(CndImovelMunicipalFonte::opcoesPrefeitura(), 'label'))->toBe([
        'Araruama/RJ (número do cadastro do IPTU)',
        'Campinas/SP (código cartográfico)',
        'Niterói/RJ (matrícula do IPTU, não a do cartório)',
    ])
        ->and($fonte->params($alvo('sp:campinas', '34125333026601001'))['inscricao'])->toBe('3412.53.33.0266.01001')
        ->and($fonte->aplicavelPara($alvo('sp:campinas', '3412.53.33.0266')))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo('sp:campinas', '3412.53.33.0266')))->toContain('código cartográfico')
        // A normalização segue a do sistema.
        ->and($fonte->params($alvo('rj:araruama', '106964-0'))['inscricao'])->toBe('106964')
        ->and($fonte->params($alvo('rj:niteroi', '126.462-1'))['inscricao'])->toBe('1264621')
        ->and($fonte->aplicavelPara($alvo('rj:niteroi', '12A4621')))->toBeFalse()
        ->and($fonte->motivoIndisponivel($alvo('rj:niteroi', '12A4621')))->toContain('matrícula do IPTU, não a do cartório')
        ->and($fonte->motivoIndisponivel($alvo('rj:araruama', '1.07.1R.002')))->toContain('número do cadastro do IPTU');
});

it('a configuração real marca o código só em cidades do Betha e do Conam que não aceitam a inscrição', function () {
    $mapa = (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'];
    $marcadas = array_filter($mapa, fn (array $m) => ($m['identificador'] ?? null) === 'codigo');

    expect(array_keys($marcadas))->toContain('sp:jardinopolis', 'sp:serrana', 'rj:cachoeiras-de-macacu', 'mg:conselheiro-lafaiete', 'sp:itapeva', 'sp:embu-guacu')
        ->and(array_unique(array_column($marcadas, 'sistema')))->each->toBeIn(['betha_cidadao_web', 'conam_cidadao']);
});

it('a lista da tela tem só as cidades abertas', function () {
    config()->set('consultas.cnd_imovel_municipal.municipios', (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios']);

    expect(CndImovelMunicipalFonte::opcoesPrefeitura())->toBe([
        ['valor' => 'mg:alfenas', 'label' => 'Alfenas/MG'],
        ['valor' => 'sp:araras', 'label' => 'Araras/SP'],
        ['valor' => 'rj:araruama', 'label' => 'Araruama/RJ (número do cadastro do IPTU)'],
        ['valor' => 'sp:atibaia', 'label' => 'Atibaia/SP'],
        ['valor' => 'mg:barbacena', 'label' => 'Barbacena/MG'],
        ['valor' => 'sp:barra-bonita', 'label' => 'Barra Bonita/SP'],
        ['valor' => 'sp:batatais', 'label' => 'Batatais/SP'],
        ['valor' => 'mg:belo-horizonte', 'label' => 'Belo Horizonte/MG'],
        ['valor' => 'rj:cachoeiras-de-macacu', 'label' => 'Cachoeiras de Macacu/RJ (código do imóvel)'],
        ['valor' => 'sp:caieiras', 'label' => 'Caieiras/SP'],
        ['valor' => 'sp:campinas', 'label' => 'Campinas/SP (código cartográfico)'],
        ['valor' => 'mg:claudio', 'label' => 'Cláudio/MG'],
        ['valor' => 'mg:divinopolis', 'label' => 'Divinópolis/MG'],
        ['valor' => 'sp:ferraz-de-vasconcelos', 'label' => 'Ferraz de Vasconcelos/SP'],
        ['valor' => 'mg:formiga', 'label' => 'Formiga/MG'],
        ['valor' => 'mg:ibirite', 'label' => 'Ibirité/MG'],
        ['valor' => 'sp:igaracu-do-tiete', 'label' => 'Igaraçu do Tietê/SP'],
        ['valor' => 'sp:itapeva', 'label' => 'Itapeva/SP (código do imóvel)'],
        ['valor' => 'mg:itauna', 'label' => 'Itaúna/MG'],
        ['valor' => 'sp:jacarei', 'label' => 'Jacareí/SP'],
        ['valor' => 'rj:japeri', 'label' => 'Japeri/RJ'],
        ['valor' => 'sp:jardinopolis', 'label' => 'Jardinópolis/SP (código do imóvel)'],
        ['valor' => 'mg:lagoa-da-prata', 'label' => 'Lagoa da Prata/MG'],
        ['valor' => 'sp:maua', 'label' => 'Mauá/SP'],
        ['valor' => 'mg:montes-claros', 'label' => 'Montes Claros/MG (número do cadastro do IPTU)'],
        ['valor' => 'rj:nilopolis', 'label' => 'Nilópolis/RJ'],
        ['valor' => 'rj:niteroi', 'label' => 'Niterói/RJ (matrícula do IPTU, não a do cartório)'],
        ['valor' => 'rj:pinheiral', 'label' => 'Pinheiral/RJ'],
        ['valor' => 'sp:porto-ferreira', 'label' => 'Porto Ferreira/SP'],
        ['valor' => 'sp:poa', 'label' => 'Poá/SP'],
        ['valor' => 'rj:resende', 'label' => 'Resende/RJ'],
        ['valor' => 'rj:rio-de-janeiro', 'label' => 'Rio de Janeiro/RJ'],
        ['valor' => 'sp:santa-fe-do-sul', 'label' => 'Santa Fé do Sul/SP'],
        ['valor' => 'sp:santa-rita-do-passa-quatro', 'label' => 'Santa Rita do Passa Quatro/SP'],
        ['valor' => 'sp:santa-rosa-de-viterbo', 'label' => 'Santa Rosa de Viterbo/SP'],
        ['valor' => 'sp:serrana', 'label' => 'Serrana/SP (código do imóvel)'],
        ['valor' => 'sp:socorro', 'label' => 'Socorro/SP'],
        ['valor' => 'sp:sorocaba', 'label' => 'Sorocaba/SP'],
        ['valor' => 'ma:sao-luis', 'label' => 'São Luís/MA'],
        ['valor' => 'sp:sao-paulo', 'label' => 'São Paulo/SP'],
        ['valor' => 'mg:varginha', 'label' => 'Varginha/MG'],
        ['valor' => 'es:vila-velha', 'label' => 'Vila Velha/ES'],
        ['valor' => 'es:vitoria', 'label' => 'Vitória/ES (inscrição fiscal do carnê, não a imobiliária)'],
    ])->and(config('advocacia.requisitos_alvo.cnd_imovel_municipal'))->toBe(['imovel_prefeitura', 'inscricao_imobiliaria']);
});

it('Siap e-Gov: três cidades sem captcha abertas, São Gonçalo fechada até a primeira certidão emitida', function () {
    $mapa = array_filter(
        (require base_path('config/consultas.php'))['cnd_imovel_municipal']['municipios'],
        fn (array $m) => ($m['sistema'] ?? null) === 'siap_egov',
    );

    expect(array_map(fn (array $m) => (bool) ($m['ativo'] ?? true), $mapa))->toBe([
        'sp:jacarei' => true, 'rj:nilopolis' => true, 'rj:japeri' => true, 'rj:sao-goncalo' => false,
    ])
        ->and(array_column($mapa, 'base_url'))->each->toMatch('#^https://[a-z.]+/[a-z]+/websis$#');
});

/*
 * 🔴 `status_consulta` como nas outras APIs do imóvel (07/12/2026). Matrícula, inteiro teor e AVCB
 * devolvem `status_consulta`; o IPTU não, e o app de um integrador (conta 165) que lê esse campo
 * marcava as 7 certidões emitidas como "A OficialData não concluiu a solicitação".
 */
it('o bloco do IPTU diz o estado da consulta como as outras APIs do imóvel', function () {
    $fonte = new CndImovelMunicipalFonte;
    $base = ['inscricao' => '0123456', 'municipio' => 'Vila Velha', 'uf' => 'ES'];

    $emitida = $fonte->normalizar($base + ['emitida' => true, 'status' => 'Negativa'])['cnd_imovel_municipal'];
    $recusada = $fonte->normalizar($base + ['emitida' => false, 'status' => 'Positiva', 'mensagem' => 'Existem débitos.'])['cnd_imovel_municipal'];
    $naoAchou = $fonte->normalizar($base, 'nao_encontrado')['cnd_imovel_municipal'];
    $fora = $fonte->normalizar(['_motivo' => 'Fora da cobertura.'], 'nao_aplicavel')['cnd_imovel_municipal'];

    expect($emitida['status_consulta'])->toBe('SUCESSO')
        ->and($recusada['status_consulta'])->toBe('SUCESSO')
        ->and($naoAchou['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($fora['status_consulta'])->toBe('INDISPONIVEL');

    $card = collect(app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->blocos(new \App\Models\ConsultaResultado([
        'resultado_dados' => ['cnd_imovel_municipal' => $emitida],
    ])))->keyBy('chave')['cnd_imovel_municipal'];

    expect(collect($card['itens'])->pluck('valor')->all())->not->toContain('SUCESSO');
});
