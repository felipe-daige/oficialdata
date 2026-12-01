<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\SiapEgovImovelProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Siap e-Gov (GeoSiap), certidão de débitos do imóvel pela inscrição (Jacareí, Nilópolis, Japeri e São
 * Gonçalo, 01/12/2026). Páginas reais com o bloco de depuração e o token do relatório trocados por
 * valores falsos; o PDF é sintético, com as frases da certidão de Jacareí.
 */
const SIAP_BASE = 'https://egov.jacarei.sp.gov.br/pmjacarei/websis';
const SIAP_INSCRICAO = '441125473123305030';

function siapPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/siap_'.$nome));
}

function siapPdfBruto(string $texto): string
{
    $literais = implode(' ', array_map(fn (string $t) => '('.str_replace(['(', ')'], ['\\(', '\\)'], $t).') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

function siapPdf(string $titulo = 'Certidão Negativa de Débitos', string $inscricao = SIAP_INSCRICAO): string
{
    return siapPdfBruto("Prefeitura Municipal de Jacareí | Secretaria de Finanças | {$titulo} | Número da Certidão: 1147048/2026"
        ." | Identificação no Cadastro Imobiliário | {$inscricao} | Situação: ATIVA | Inscrição Cadastral:"
        ." | está devidamente cadastrado sob Inscrição IMOBILIÁRIA {$inscricao}, a qual encontra-se ATIVA."
        .' | Certidão emitida em 01/12/2026 ás 08:02:43 (data e hora de Brasília).'
        .' | Código de Controle da Certidão: 02B3.B3BF.69361 | Válida até 31/12/2026 (30 dias a partir da data de emissão).');
}

/**
 * Portal falso. `formulario`, `lista`, `emitir`: corpos das páginas (latin-1, como a origem);
 * `relatorios`: fila de respostas do PDF; `captcha`: fila de respostas do valida_captcha.
 */
function siapPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['pedidos' => [], 'buscas' => [], 'referers' => [], 'captchas' => []];
    $relatorios = $opcoes['relatorios'] ?? [siapPdf()];
    $captcha = $opcoes['captcha'] ?? ['{"success":true,"valido":true}'];
    $iso = ['Content-Type' => 'text/html; charset=ISO-8859-1'];

    // O primeiro fake vence os seguintes: cada portal começa do zero.
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(function (Request $request) use ($opcoes, &$relatorios, &$captcha, &$registro, $iso) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);
        $registro['pedidos'][] = $request->url();

        if (str_ends_with($caminho, '/baw/certidao.php')) {
            return Http::response($opcoes['formulario'] ?? siapPagina('form.html'), 200, $iso);
        }

        if (preg_match('#/captcha/images/[a-f0-9]+\.png$#', $caminho) === 1) {
            return Http::response("\x89PNG\r\n\x1a\nfalso", 200, ['Content-Type' => 'image/png']);
        }

        if (str_ends_with($caminho, '/_comum/valida_captcha.php')) {
            $registro['captchas'][] = $request->data();

            return Http::response(array_shift($captcha) ?? '{"success":true,"valido":false}', 200, ['Content-Type' => 'application/json']);
        }

        if (str_ends_with($caminho, '/ajax_busca_imoveis_empresas.php')) {
            $registro['buscas'][] = $request->data();

            return Http::response($opcoes['lista'] ?? siapPagina('lista.html'), 200, $iso);
        }

        if (str_ends_with($caminho, '/emitirCertidao.php')) {
            $registro['referers'][] = $request->header('Referer')[0] ?? null;

            return Http::response($opcoes['emitir'] ?? siapPagina('emitir.html'), 200, $iso);
        }

        if (str_contains($caminho, '/_images/')) {
            return Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 200, ['Content-Type' => 'image/png']);
        }

        if (str_contains($caminho, '/relatorios/')) {
            $corpo = array_shift($relatorios) ?? siapPdf();

            return Http::response($corpo, 200, ['Content-Type' => str_starts_with($corpo, '%PDF') ? 'application/pdf' : 'application/json']);
        }

        return Http::response('', 404);
    });
}

function siapCaptcha(int $vezes, ?string $texto = 'xab8'): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->times($vezes)->andReturn($texto);

    return $m;
}

function siapConsultar(?TwoCaptcha $captcha = null, array $params = [])
{
    return (new SiapEgovImovelProvider(captcha: $captcha ?? siapCaptcha(0)))->consultar('x', $params + [
        'inscricao' => SIAP_INSCRICAO, 'base_url' => SIAP_BASE.'/', 'municipio' => 'Jacareí', 'uf' => 'SP', 'sistema' => 'siap_egov',
    ]);
}

beforeEach(fn () => config()->set('consultas.providers.siap_egov.espera_relatorio', 0));

it('emite sem captcha e lê número, situação, datas e código de controle', function () {
    siapPortal([], $registro);

    $r = siapConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Negativa')
        ->and($r->raw['numero_certidao'])->toBe('1147048/2026')
        ->and($r->raw['emissao_data'])->toBe('01/12/2026')
        ->and($r->raw['data_validade'])->toBe('31/12/2026')
        ->and($r->raw['codigo_autenticidade'])->toBe('02B3.B3BF.69361')
        ->and($r->raw['inscricao'])->toBe(SIAP_INSCRICAO)
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($registro['captchas'])->toBe([])
        ->and($registro['buscas'][0])->toMatchArray(['inscricao' => SIAP_INSCRICAO, 'tipo_certidao' => 'imob'])
        // Sem o Referer do formulário o portal responde "Acesso inválido" (medido).
        ->and($registro['referers'])->toBe([SIAP_BASE.'/siapegov/arrecadacao/baw/certidao.php']);
});

it('lê as outras situações do título', function (string $titulo, string $status) {
    siapPortal(['relatorios' => [siapPdf($titulo)]]);

    expect(siapConsultar()->raw['status'])->toBe($status);
})->with([
    ['Certidão Positiva de Débitos', 'Positiva'],
    ['Certidão Positiva com Efeito de Negativa', 'Positiva com efeito de negativa'],
]);

it('nunca guarda nem devolve a lista e o bloco de depuração, que trazem o dono', function () {
    siapPortal();

    $r = siapConsultar();
    // serialize e não json_encode: as páginas são latin-1, e o JSON as descartaria sem acusar nada.
    $tudo = serialize([$r->raw, $r->paginas, $r->mensagem]);

    expect($tudo)->toContain('Formulário da certidão do imóvel')->not->toContain('FULANO')->not->toContain('CPF_CNPJ_PROP')->not->toContain('TOKEN.FALSO');
});

it('imóvel inexistente é nao_encontrado', function () {
    siapPortal(['lista' => mb_convert_encoding('<div>Não foram localizados imóveis de acordo com os dados informados</div>', 'ISO-8859-1', 'UTF-8')], $registro);

    $r = siapConsultar();

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->mensagem)->toContain('Não foram localizados imóveis')
        ->and($registro['referers'])->toBe([]);
});

it('débito avisado na página (Nilópolis) é positiva sem documento, só com a frase do aviso', function () {
    siapPortal(['emitir' => siapPagina('emitir_debito.html')], $registro);

    $r = siapConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['emitida'])->toBeFalse()
        ->and($r->raw['status'])->toBe('Positiva')
        ->and($r->raw['mensagem'])->toContain('Foi localizado débito pendente para essa inscrição')
        ->and($r->raw['mensagem'])->not->toContain('R$')
        ->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
});

/** Nilópolis e Japeri imprimem a certidão na própria página, em HTML. */
function siapHtml(array $opcoes = [], ?array &$registro = null): void
{
    siapPortal($opcoes + [
        'lista' => str_replace(SIAP_INSCRICAO, '00012345', siapPagina('lista.html')),
        'emitir' => siapPagina('emitir_html.html'),
    ], $registro);
}

it('certidão impressa na página vira PDF, só com o quadro da certidão', function () {
    siapHtml([], $registro);

    $r = siapConsultar(params: ['inscricao' => '00012345']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Negativa')
        ->and($r->raw['numero_certidao'])->toBe('170000/2026')
        ->and($r->raw['emissao_data'])->toBe('01/12/2026')
        ->and($r->raw['data_validade'])->toBe('30/01/2027')
        ->and($r->raw['codigo_autenticidade'])->toBe('02B3.E3BA.AAAAA')
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($r->raw['certidao_texto'])->toContain('Certidão Negativa de Débitos')
        ->and($r->raw['certidao_texto'])->not->toContain('CPF_CNPJ_PROP')
        ->and(serialize($r->paginas))->not->toContain('FULANO')
        // O brasão é buscado no host da prefeitura e embutido.
        ->and(collect($registro['pedidos'])->contains(fn ($u) => str_ends_with($u, '/_images/cabecalhos/brasao.pmnilopolis.jpg')))->toBeTrue();
});

it('positiva impressa na página também é entregue com o documento', function () {
    siapHtml(['emitir' => str_replace(mb_convert_encoding('Certidão Negativa', 'ISO-8859-1', 'UTF-8'), mb_convert_encoding('Certidão Positiva', 'ISO-8859-1', 'UTF-8'), siapPagina('emitir_html.html'))]);

    $r = siapConsultar(params: ['inscricao' => '00012345']);

    expect($r->raw['status'])->toBe('Positiva')->and($r->raw['emitida'])->toBeTrue();
});

it('certidão em HTML de outro imóvel, ou com a inscrição só em outro campo, nunca é entregue', function () {
    siapHtml(['emitir' => str_replace('00012345', '00012346', siapPagina('emitir_html.html'))]);
    expect(siapConsultar(params: ['inscricao' => '00012345'])->status)->toBe('retry');

    // O número pedido no telefone da prefeitura não vale como inscrição.
    siapHtml(['emitir' => str_replace(['00012345', 'Tel: 2137629043'], ['00012346', 'Tel: 00012345'], siapPagina('emitir_html.html'))]);
    expect(siapConsultar(params: ['inscricao' => '00012345'])->status)->toBe('retry');
});

it('débito avisado em PDF (São Gonçalo) é positiva sem documento: o aviso não é certidão', function () {
    siapPortal(['relatorios' => [siapPdfBruto('PREFEITURA MUNICIPAL DE SÃO GONÇALO | Número da Certidão | 439218 / 2026 | ATENÇÃO! | Constam débitos anteriores que impedem a geração desta certidão imobiliária | Regularize os débitos para a emissão!')]]);

    $r = siapConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['emitida'])->toBeFalse()
        ->and($r->raw['status'])->toBe('Positiva')
        ->and($r->raw['mensagem'])->toContain('Constam débitos anteriores que impedem')
        ->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('com captcha na tela, valida a imagem antes da busca e manda o id dela', function () {
    siapPortal(['formulario' => siapPagina('form_captcha.html')], $registro);

    $r = siapConsultar(siapCaptcha(1));

    expect($r->status)->toBe('sucesso')
        ->and($registro['captchas'][0]['captcha'])->toMatchArray(['input' => 'xab8', 'id' => 'aaaabbbbccccddddeeeeffff00001111'])
        ->and($registro['buscas'][0]['captcha']['id'])->toBe('aaaabbbbccccddddeeeeffff00001111');
});

it('captcha recusado abre outra imagem; recusado sempre é retry, sem buscar', function () {
    siapPortal(['formulario' => siapPagina('form_captcha.html'), 'captcha' => ['{"success":true,"valido":false}', '{"success":true,"valido":true}']]);
    expect(siapConsultar(siapCaptcha(2))->status)->toBe('sucesso');

    $nao = '{"success":true,"valido":false}';
    siapPortal(['formulario' => siapPagina('form_captcha.html'), 'captcha' => [$nao, $nao, $nao, $nao]], $registro);
    $r = siapConsultar(siapCaptcha(3));

    expect($r->status)->toBe('retry')->and($registro['buscas'])->toBe([]);
});

it('solver sem resposta é retry sem gastar de novo', function () {
    siapPortal(['formulario' => siapPagina('form_captcha.html')], $registro);

    $r = siapConsultar(siapCaptcha(1, null));

    expect($r->status)->toBe('retry')->and($registro['captchas'])->toBe([]);
});

it('servidor de relatório com erro passageiro é tentado de novo; persistente é retry', function () {
    $erro = '{"status":500,"error":"Internal Server Error"}';
    siapPortal(['relatorios' => [$erro, siapPdf()]]);
    expect(siapConsultar()->status)->toBe('sucesso');

    siapPortal(['relatorios' => [$erro, $erro, $erro, $erro]]);
    expect(siapConsultar()->status)->toBe('retry');
});

it('link ou PDF de outro imóvel nunca é entregue', function () {
    siapPortal(['lista' => str_replace(SIAP_INSCRICAO, '441125473123305031', siapPagina('lista.html'))], $registro);
    $r = siapConsultar();
    expect($r->status)->toBe('retry')->and($registro['referers'])->toBe([]);

    siapPortal(['relatorios' => [siapPdf(inscricao: '441125473123305031')]]);
    $r = siapConsultar();
    expect($r->status)->toBe('retry')->and($r->raw)->not->toHaveKey('certidao_pdf_base64');

    // A inscrição pedida como pedaço de um número maior não serve.
    siapPortal(['relatorios' => [siapPdf(inscricao: SIAP_INSCRICAO.'9')]]);
    expect(siapConsultar()->status)->toBe('retry');
});

it('relatório só é buscado no host da própria prefeitura, por HTTPS', function () {
    siapPortal(['emitir' => str_replace('https://egov.jacarei.sp.gov.br/relatorios', 'http://egov.jacarei.sp.gov.br/relatorios', siapPagina('emitir.html'))], $registro);
    expect(siapConsultar()->status)->toBe('sucesso')
        ->and(collect($registro['pedidos'])->filter(fn ($u) => str_starts_with($u, 'http://'))->all())->toBe([]);

    siapPortal(['emitir' => str_replace('egov.jacarei.sp.gov.br/relatorios', 'outro.exemplo/relatorios', siapPagina('emitir.html'))], $registro);
    expect(siapConsultar()->status)->toBe('retry')
        ->and(collect($registro['pedidos'])->filter(fn ($u) => str_contains($u, 'outro.exemplo'))->all())->toBe([]);
});

it('acesso inválido, tela mudada e portal fora são retry', function () {
    siapPortal(['emitir' => mb_convert_encoding('<body>Acesso inválido</body>', 'ISO-8859-1', 'UTF-8')]);
    expect(siapConsultar()->status)->toBe('retry');

    siapPortal(['formulario' => '<html>outra coisa</html>']);
    expect(siapConsultar()->status)->toBe('retry');

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response('', 503));
    expect(siapConsultar()->status)->toBe('retry');
});

it('a inscrição vai só com dígitos, zeros à esquerda preservados', function () {
    expect(InscricaoImobiliaria::normalizar('siap_egov', '00430694'))->toBe('00430694')
        ->and(InscricaoImobiliaria::normalizar('siap_egov', '44112.54-73/1233 05030'))->toBe('441125473123305030')
        ->and(InscricaoImobiliaria::normalizar('siap_egov', '4411A'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('siap_egov', '000'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('siap_egov', str_repeat('1', 26)))->toBeNull();
});
