<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\BethaCidadaoWebProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Betha Cidadão Web (`e-gov.betha.com.br/cdweb`), certidão negativa de imóvel pela inscrição.
 *
 * Medido em 30/11/2026 com três emissões reais em Barbacena/MG (duas negativas e uma positiva):
 * escolha da entidade (UF + código), busca A4J pela inscrição, relatório assíncrono (`report` →
 * `reportId` → `<url>`) e PDF. Sem captcha em 66 das 69 entidades com a certidão; Ribeirão das
 * Neves, Timóteo e Rincão pedem o captcha de imagem (`bfcfaces/captcha.jpg`).
 * As fixtures são as respostas reais com endereço, inscrição, código e IP trocados.
 */
beforeEach(function () {
    Sleep::fake();
    config()->set('consultas.providers.betha_cidadao_web.tentativas_captcha', 3);
    config()->set('consultas.providers.betha_cidadao_web.tentativas_relatorio', 6);
});

function bethaPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/betha_'.$nome));
}

/** PDF mínimo no formato do relatório `cnd-imovel-padrao` (texto fora de ordem, como o parser lê). */
function bethaPdf(string $tipo = 'NEGATIVA', string $inscricao = '01.01.001.0001.0001.1'): string
{
    $aviso = $tipo === 'NEGATIVA' ? 'Sem débitos pendentes até a presente data.' : 'Com débitos pendentes até a presente data.';
    $texto = "(CERTIDÃO {$tipo} DE DÉBITOS) Tj (Minas Gerais) Tj (Número) Tj (SECRETARIA DE FINANÇAS) Tj\n"
        .'(PREFEITURA MUNICIPAL DE BARBACENA) Tj (Validade) Tj (28/02/2027) Tj (Data: 30/11/2026 03h13min) Tj (11877) Tj'
        ."\n(Aviso) Tj (Nome / Razão Social) Tj (CONTRIBUINTE ANONIMIZADO) Tj ({$aviso}) Tj"
        ."\n(Imóvel:) Tj (Endereço:) Tj (12345 - Inscrição: {$inscricao} - Quadra: 0000 - Lote: 0000 - Matrícula: 1000) Tj"
        ."\n(Rua EXEMPLO, 100 - Bairro CENTRO - CEP 36.200-000) Tj (Código de Controle) Tj (Página 1 de 1) Tj (CWSR5EUOVZ7MCWA1) Tj"
        ."\n(A validade do documento pode ser consultada no site da prefeitura por meio do código de controle informado.) Tj";

    $stream = gzcompress(mb_convert_encoding($texto, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/** PDF com um texto qualquer (modelos de relatório de outras prefeituras, medidos em 30/11/2026). */
function bethaPdfTexto(string $texto): string
{
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/** A resposta A4J da busca com a linha do imóvel, para a inscrição pedida. */
function bethaEncontrado(string $inscricao): string
{
    return str_replace('01.01.001.0001.0001.1', $inscricao, bethaPagina('busca_encontrado.xml'));
}

/**
 * Portal falso, roteado por método, caminho e corpo. Opções:
 *  - `existentes`: inscrições que a busca acha (as demais: "Não foi encontrado");
 *  - `formulario`: fixture da tela da certidão (`cndimovel_form.html` por padrão);
 *  - `entidade`: fixture da página da entidade escolhida;
 *  - `relatorio`: fila de respostas do `report` depois do pedido (string ou `null` = conexão fechada);
 *  - `documento`: corpo do PDF;
 *  - `captcha`: fila de respostas da busca quando há captcha (`errado` ou `certo`).
 *
 * @param  array<string, mixed>  $opcoes
 */
function bethaPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['buscas' => [], 'relatorio' => [], 'entrada' => [], 'gets' => []];
    $existentes = $opcoes['existentes'] ?? ['01.01.001.0001.0001.1'];
    $relatorio = $opcoes['relatorio'] ?? ['', null, '<?xml version="1.0" encoding="ISO-8859-1"?><url object="null">/cdweb/03114-578/contribuinte/reportasync.faces/anonymous_cnd-imovel-padrao_1.pdf</url>'];
    $captcha = $opcoes['captcha'] ?? [];
    $iso = ['Content-Type' => 'text/html; charset=iso-8859-1'];
    $xml = ['Content-Type' => 'text/xml;charset=UTF-8'];

    Http::fake(function (Request $request) use ($opcoes, $existentes, &$relatorio, &$captcha, &$registro, $iso, $xml) {
        $url = $request->url();
        $caminho = (string) parse_url($url, PHP_URL_PATH);
        $dados = $request->data();

        if ($request->method() === 'GET') {
            $registro['gets'][] = $url;
        }

        if ($request->method() === 'GET' && preg_match('#/cdweb/?$#', $caminho)) {
            return Http::response(bethaPagina('main.html'), 200, $iso);
        }

        if ($request->method() === 'POST' && str_ends_with($caminho, '/03114-578/main.faces')) {
            $registro['entrada'][] = $dados;

            return isset($dados['AJAXREQUEST'])
                ? Http::response(bethaPagina('estados_mg.xml'), 200, $xml)
                : Http::response(bethaPagina($opcoes['entidade'] ?? 'entidade.html'), 200, $iso);
        }

        if ($request->method() === 'GET' && str_ends_with($caminho, '/contribuinte/rel_cndimovel.faces')) {
            return Http::response(bethaPagina($opcoes['formulario'] ?? 'cndimovel_form.html'), 200, $iso);
        }

        if ($request->method() === 'POST' && str_ends_with($caminho, '/contribuinte/rel_cndimovel.faces')) {
            $registro['buscas'][] = $dados;

            if (array_key_exists('mainForm:validationCaptcha', $dados) && (array_shift($captcha) ?? 'certo') === 'errado') {
                return Http::response(bethaPagina('busca_captcha_errado.xml'), 200, $xml);
            }

            // Variante por código do imóvel: a linha achada traz o código pedido.
            if (isset($dados['mainForm:btIImoveis'])) {
                return in_array($dados['mainForm:iImoveis'], $opcoes['codigos'] ?? [], true)
                    ? Http::response(str_replace('12345', isset($opcoes['linhaErrada']) ? '999' : (string) $dados['mainForm:iImoveis'], bethaPagina('busca_encontrado.xml')), 200, $xml)
                    : Http::response(str_replace('para a inscrição imobiliária informada', 'para o código informado', bethaPagina('busca_nao_encontrado.xml')), 200, $xml);
            }

            $inscricao = (string) ($dados['mainForm:inscrImob'] ?? '');

            return in_array($inscricao, $existentes, true)
                ? Http::response(bethaEncontrado($inscricao), 200, $xml)
                : Http::response(bethaPagina('busca_nao_encontrado.xml'), 200, $xml);
        }

        if (str_contains($caminho, '/bfcfaces/captcha.jpg')) {
            return str_contains($url, 'gen=true')
                ? Http::response('TOKENNOVO_123=', 200, ['Content-Type' => 'text/html;charset=ISO-8859-1'])
                : Http::response("\xFF\xD8\xFFimagem", 200, ['Content-Type' => 'image/jpeg']);
        }

        if ($request->method() === 'POST' && str_ends_with($caminho, '/contribuinte/report')) {
            $registro['relatorio'][] = $dados;

            if (! isset($dados['reportId'])) {
                return Http::response('<?xml version="1.0" encoding="ISO-8859-1"?><report reportId="RID_1=="/>', 200, ['Content-Type' => 'text/xml;charset=ISO-8859-1']);
            }

            $proxima = array_shift($relatorio);

            if ($proxima === null) {
                throw new ConnectionException('Remote end closed connection without response');
            }

            return Http::response($proxima, 200, ['Content-Type' => 'text/xml;charset=ISO-8859-1']);
        }

        if ($request->method() === 'GET' && str_contains($caminho, '/reportasync.faces/')) {
            return Http::response($opcoes['documento'] ?? bethaPdf(), 200, ['Content-Type' => 'application/pdf']);
        }

        return Http::response('', 404);
    });
}

function bethaSolver(?string $texto = 'ab12cd', ?int &$chamadas = null): TwoCaptcha
{
    $chamadas = 0;

    return new class($texto, $chamadas) extends TwoCaptcha
    {
        private mixed $chamadas;

        public function __construct(private ?string $texto, int &$chamadas)
        {
            $this->chamadas = &$chamadas;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->chamadas++;

            return $this->texto;
        }
    };
}

function bethaParams(string $inscricao = '01.01.001.0001.0001.1', string $entidade = '668'): array
{
    return [
        'inscricao' => $inscricao,
        'inscricao_informada' => $inscricao,
        'sistema' => 'betha_cidadao_web',
        'base_url' => 'https://e-gov.betha.com.br/cdweb',
        'entidade' => $entidade,
        'municipio' => 'Barbacena',
        'uf' => 'MG',
    ];
}

it('emite a certidão negativa: entra na entidade, acha a inscrição e baixa o PDF do relatório', function () {
    bethaPortal([], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('11877')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('28/02/2027')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('CWSR5EUOVZ7MCWA1')
        ->and($resposta->raw['codigo_imovel'])->toBe('12345')
        ->and($resposta->raw['inscricao'])->toBe('01.01.001.0001.0001.1')
        ->and($resposta->raw['municipio'])->toBe('Barbacena')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');

    // Entidade: a UF pelo rótulo da lista ("MG - Minas Gerais" = 17) e o código da prefeitura.
    expect($registro['entrada'][0]['mainForm:estados'])->toBe('17')
        ->and($registro['entrada'][0])->toHaveKey('AJAXREQUEST')
        ->and($registro['entrada'][1]['mainForm:municipios'])->toBe('668')
        ->and($registro['entrada'][1])->toHaveKey('mainForm:selecionar-button')
        ->and($registro['entrada'][1])->not->toHaveKey('AJAXREQUEST');

    // O pedido do relatório é o `getData` do portal: campos sem o prefixo do form, com o imóvel
    // escolhido em `iReferList` e o contribuinte devolvido pela busca.
    $pedido = $registro['relatorio'][0];
    expect($pedido['iReferList'])->toBe('12345')
        ->and($pedido['inscrImob'])->toBe('01.01.001.0001.0001.1')
        ->and($pedido['recurso'])->toBe('EMISSAO_CND_IMOVEL')
        ->and($pedido['iContribuintes'])->toBe('100001')
        ->and($pedido['repType'])->toBe('fxhZBwVBptGoo96OIwGFEZf-ehOvpmgD')
        ->and($pedido)->not->toHaveKey('BETHA_SERIALIZABLE_DATA')
        ->and($pedido)->not->toHaveKey('javax.faces.ViewState')
        ->and($pedido)->not->toHaveKey('repParamsEncode');

    // 1ª volta: o pedido inteiro com o `reportId`; as seguintes, só `repType` + `reportId`.
    expect($registro['relatorio'][1]['reportId'])->toBe('RID_1==')
        ->and($registro['relatorio'][1]['iReferList'])->toBe('12345')
        ->and($registro['relatorio'][2])->toBe(['repType' => 'fxhZBwVBptGoo96OIwGFEZf-ehOvpmgD', 'reportId' => 'RID_1=='])
        ->and(collect($registro['gets'])->contains(fn ($u) => str_contains($u, 'bfcfaces/captcha')))->toBeFalse();
});

it('lê a certidão positiva pelo título do PDF', function () {
    bethaPortal(['documento' => bethaPdf('POSITIVA')]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Positiva');
});

it('inscrição inexistente volta não encontrado com a frase da prefeitura, sem pedir relatório', function () {
    bethaPortal(['existentes' => []], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams('09.09.999.9999.9999.9'));

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->mensagem)->toBe('Não foi encontrado o imóvel para a inscrição imobiliária informada.')
        ->and($registro['relatorio'])->toBe([]);
});

it('acha a inscrição escrita com o último grupo de três casas, como os editais publicam', function () {
    // Barbacena: a máscara diz XXX no fim, mas o cadastro guarda "0006.1" (medido em 30/11/2026:
    // "02.02.009.0174.0006.001" do edital só foi achada como "02.02.009.0174.0006.1").
    bethaPortal(['existentes' => ['01.01.001.0001.0001.1']], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams('01.01.001.0001.0001.001'));

    expect($resposta->status)->toBe('sucesso')
        ->and(collect($registro['buscas'])->pluck('mainForm:inscrImob')->all())->toBe(['01.01.001.0001.0001.001', '01.01.001.0001.0001.1'])
        ->and($resposta->raw['inscricao'])->toBe('01.01.001.0001.0001.1');
});

it('aceita a inscrição só com dígitos e põe na máscara que a própria tela mostra', function () {
    bethaPortal(['existentes' => ['01.01.001.0001.0001.001'], 'documento' => bethaPdf('NEGATIVA', '01.01.001.0001.0001.001')], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams('010100100010001001'));

    expect($resposta->status)->toBe('sucesso')
        ->and(collect($registro['buscas'])->pluck('mainForm:inscrImob')->last())->toBe('01.01.001.0001.0001.001');
});

it('inscrição só com dígitos encaixa na máscara mesmo com o último grupo mais curto', function () {
    // Medido em 30/11/2026: Atibaia guarda `07.085.001.03.0121799.1` (máscara termina em XXX) e o
    // edital publica `070850010301217991`; Varginha guarda os 12 dígitos inteiros na máscara.
    $provider = new BethaCidadaoWebProvider(bethaSolver(null));

    expect($provider->candidatos('070850010301217991', 'XX.XXX.XXX.XX.XXXXXXX.XXX'))->toContain('07.085.001.03.0121799.1')
        ->and($provider->candidatos('0202009017400061', 'XX.XX.XXX.XXXX.XXXX.XXX'))->toContain('02.02.009.0174.0006.1')
        ->and($provider->candidatos('311990370000', 'XX.XXX.XXXX.XXX'))->toContain('31.199.0370.000')
        // Faltando um grupo inteiro não se adivinha dígito: só a forma digitada.
        ->and($provider->candidatos('0103600246001360000', 'XX.XXX.XXXXX.XXXXX.XXXXX.XXX'))->toBe(['0103600246001360000'])
        ->and($provider->candidatos('123', null))->toBe(['123']);
});

it('entidade que sumiu da lista da UF não emite e diz o motivo', function () {
    bethaPortal([], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams(entidade: '99999'));

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->mensagem)->toContain('não está mais no portal Betha')
        ->and($registro['buscas'])->toBe([]);
});

it('não busca nada se o portal abriu outra prefeitura', function () {
    // A entidade 668 está na lista, mas a tela da certidão vem de outra (`entidadeName` 8400).
    bethaPortal(['formulario' => 'cndimovel_form_captcha.html'], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver('ab12cd')))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('outra prefeitura')
        ->and($registro['buscas'])->toBe([]);
});

it('cidade que só emite pelo documento do dono volta indisponível, sem busca', function () {
    bethaPortal(['formulario' => 'cndimovel_indisponivel.html'], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams(entidade: '834'));

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->mensagem)->toContain('CPF ou CNPJ do proprietário')
        ->and($registro['buscas'])->toBe([]);
});

it('com captcha: lê a imagem do token da tela, e no erro pede token novo e tenta de novo', function () {
    bethaPortal([
        'formulario' => 'cndimovel_form_captcha.html',
        'captcha' => ['errado', 'certo'],
    ], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver('ab12cd', $chamadas)))->consultar('cnd_imovel_municipal', bethaParams(entidade: '8400'));

    expect($resposta->status)->toBe('sucesso')
        ->and($chamadas)->toBe(2)
        ->and($registro['buscas'][0]['mainForm:validationCaptcha'])->toBe('ab12cd')
        ->and($registro['buscas'][0]['textCaptcha'])->toBe('OFVYlItp2vY5TyeKbr8Q1R6b2b2rkTQYm_-nCsIhhP0=')
        ->and($registro['buscas'][1]['textCaptcha'])->toBe('TOKENNOVO_123=')
        ->and(collect($registro['gets'])->contains(fn ($u) => str_contains($u, 'captcha.jpg?text=OFVYlItp2vY5TyeKbr8Q1R6b2b2rkTQYm_-nCsIhhP0=')))->toBeTrue()
        ->and(collect($registro['gets'])->contains(fn ($u) => str_contains($u, 'captcha.jpg?gen=true')))->toBeTrue();
});

it('captcha recusado em todas as tentativas volta retry com a frase própria', function () {
    bethaPortal(['formulario' => 'cndimovel_form_captcha.html', 'captcha' => ['errado', 'errado', 'errado']], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver('ab12cd', $chamadas)))->consultar('cnd_imovel_municipal', bethaParams(entidade: '8400'));

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe(3)
        ->and($resposta->mensagem)->toContain('captcha')
        ->and($registro['relatorio'])->toBe([]);
});

it('solver sem resposta não envia a busca com captcha vazio', function () {
    bethaPortal(['formulario' => 'cndimovel_form_captcha.html'], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams(entidade: '8400'));

    expect($resposta->status)->toBe('retry')
        ->and($registro['buscas'])->toBe([]);
});

it('mensagem do relatório é recusa da prefeitura: fatal com a frase, sem documento', function () {
    bethaPortal(['relatorio' => ['<?xml version="1.0" encoding="ISO-8859-1"?><message type="error">Imóvel com pendência cadastral. Procure a prefeitura.</message>']]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->mensagem)->toBe('Imóvel com pendência cadastral. Procure a prefeitura.');
});

it('relatório que nunca fica pronto volta retry depois das voltas configuradas', function () {
    bethaPortal(['relatorio' => array_fill(0, 20, '')], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('não liberou o documento')
        ->and(count($registro['relatorio']))->toBe(1 + 6);
});

it('documento que não é PDF nunca vira certidão', function () {
    bethaPortal(['documento' => '<html>Erro</html>']);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('aceita o PDF que imprime a inscrição sem o último grupo, se o código do imóvel bate', function () {
    // Divinópolis (30/11/2026): busca e tabela com `01.036.00246.00136.00002.1`, PDF com
    // "160521 - Inscrição: 01.036.00246.00136.00002".
    $pdf = bethaPdfTexto('CERTIDÃO NEGATIVA DE DÉBITOS | Número | PREFEITURA MUNICIPAL DIVINOPOLIS | Validade | 28/02/2027'
        .' | Data: 30/11/2026 04h05min | 46602 | Imóvel: | Endereço: | 12345 - Inscrição: 01.01.001.0001.0001 - Matrícula: 1000'
        .' | Código de Controle | Página 1 de 1 | CW6NQVCYN77TNOU1');
    bethaPortal(['documento' => $pdf]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('46602');
});

it('PDF com a inscrição curta mas outro código de imóvel nunca é entregue', function () {
    $pdf = bethaPdfTexto('CERTIDÃO NEGATIVA DE DÉBITOS | Imóvel: | Endereço: | 99999 - Inscrição: 01.01.001.0001.0001 - Matrícula: 1000');
    bethaPortal(['documento' => $pdf]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('retry');
});

it('lê o modelo de Varginha: NÚMERO, VÁLIDO ATÉ, número de controle e data por extenso', function () {
    $pdf = bethaPdfTexto('CERTIDÃO NEGATIVA DE TRIBUTOS IMOBILIÁRIOS | NÚMERO | VÁLIDO ATÉ | 29/01/2027 | 30109'
        .' | PREFEITURA MUNICIPAL VARGINHA | INSCRIÇÃO | CADASTRO | MATRÍCULA | 01.01.001.0001.0001.1 | 12345'
        .' | Varginha - MG, Segunda-feira, 30 de Novembro de 2026 | Número de controle: CWI9U3MTQY1CXNR1');
    bethaPortal(['documento' => $pdf]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('30109')
        ->and($resposta->raw['data_validade'])->toBe('29/01/2027')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('CWI9U3MTQY1CXNR1');
});

it('lê o modelo de Atibaia: número depois do nome da prefeitura, sem validade impressa', function () {
    $pdf = bethaPdfTexto('CERTIDÃO POSITIVA DE DÉBITOS RELATIVOS AOS TRIBUTOS IMOBILIARIOS | ESTADO DE SÃO PAULO | Número'
        .' | PREFEITURA DA ESTANCIA DE ATIBAIA | 269735 | Com débitos pendentes até a presente data.'
        .' | Imóvel: | Endereço: | 12345 - Inscrição: 01.01.001.0001.0001.1 - Lote: AREA 4'
        .' | Código de Controle | Página 1 de 1 | CWWAMG6ZMWWKBNA3 | Data: 30/11/2026 04h04min');
    bethaPortal(['documento' => $pdf]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['numero_certidao'])->toBe('269735')
        ->and($resposta->raw['data_validade'])->toBeNull()
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('CWWAMG6ZMWWKBNA3');
});

it('lê o modelo de Socorro: Número e Validade como cabeçalhos, e os valores depois', function () {
    $pdf = bethaPdfTexto('CERTIDÃO NEGATIVA DE DÉBITOS | Número | Validade | 30/12/2026 | 3568 | PREFEITURA MUNICIPAL DE SOCORRO'
        .' | Aviso | Sem débitos pendentes até a presente data. | Inscrição'
        .' | Imóvel: 12345 - Inscrição: 01.01.001.0001.0001.1 - Quadra: I - Lote: 11 - Matrícula: 1000'
        .' | Código de Controle | CWMN1Y6WDWC9MTT1 | Socorro, 30 de Novembro de 2026');
    bethaPortal(['documento' => $pdf]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('3568')
        ->and($resposta->raw['data_validade'])->toBe('30/12/2026')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026');
});

it('PDF de outra inscrição nunca é entregue', function () {
    bethaPortal(['documento' => bethaPdf('NEGATIVA', '07.07.777.7777.7777.7')]);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('não traz a inscrição');
});

it('cidade que só pede o código do imóvel (Jardinópolis, Serrana…) busca por ele e emite', function () {
    bethaPortal(['formulario' => 'cndimovel_form_codigo.html', 'codigos' => ['17389'], 'documento' => bethaPdf()], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams('17389'));

    expect($resposta->status)->toBe('sucesso')
        ->and($registro['buscas'])->toHaveCount(1)
        ->and($registro['buscas'][0]['mainForm:iImoveis'])->toBe('17389')
        ->and($registro['buscas'][0]['mainForm:btIImoveis'])->toBe('mainForm:btIImoveis')
        ->and($registro['buscas'][0])->not->toHaveKey('mainForm:inscrImob')
        // O resultado traz a inscrição da prefeitura, e o relatório é o do código achado.
        ->and($resposta->raw['inscricao'])->toBe('01.01.001.0001.0001.1')
        ->and($registro['relatorio'][0]['iReferList'] ?? null)->toBe('17389');
});

it('cidade que pede o código recusa a inscrição longa ou com letra, sem buscar', function () {
    foreach (['02041030115001', '10106013I001091', '01.01.001.0001.0001.1', '2147483648', '0'] as $inscricao) {
        bethaPortal(['formulario' => 'cndimovel_form_codigo.html', 'codigos' => ['17389']], $registro);

        $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams($inscricao));

        expect($resposta->status)->toBe('fatal')
            ->and($resposta->billable)->toBeFalse()
            ->and($resposta->mensagem)->toContain('código do imóvel')
            ->and($registro['buscas'])->toBe([]);
    }
});

it('código que a prefeitura não conhece é não encontrado, sem pedir relatório', function () {
    bethaPortal(['formulario' => 'cndimovel_form_codigo.html', 'codigos' => []], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams('17389'));

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($registro['relatorio'])->toBe([]);
});

it('linha com outro código nunca vira certidão', function () {
    bethaPortal(['formulario' => 'cndimovel_form_codigo.html', 'codigos' => ['17389'], 'linhaErrada' => true], $registro);

    $resposta = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams('17389'));

    expect($resposta->status)->toBe('retry')
        ->and($registro['relatorio'])->toBe([]);
});

it('sem entidade ou sem inscrição não chama o portal', function () {
    Http::fake();

    $semEntidade = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams(entidade: ''));
    $semInscricao = (new BethaCidadaoWebProvider(bethaSolver(null)))->consultar('cnd_imovel_municipal', bethaParams(''));

    expect($semEntidade->status)->toBe('fatal')
        ->and($semInscricao->status)->toBe('fatal');

    Http::assertNothingSent();
});
