<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\ThemaGrpImovelProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * GRP da Thema, acesso externo da certidão negativa do imóvel (Mauá, 01/12/2026). Páginas reais com ViewState,
 * sessão e token do PDF trocados; o PDF é sintético, com as frases da certidão emitida naquele dia.
 */
const GRP_BASE = 'https://e-gov.maua.sp.gov.br';

function grpPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/grp_'.$nome));
}

function grpPdf(string $titulo = 'CERTIDÃO NEGATIVA', string $inscricao = '12.147.002'): string
{
    $texto = "PREFEITURA DO MUNICÍPIO DE MAUÁ | PROCURADORIA DA DÍVIDA ATIVA | {$titulo} | Número: 20478/2026"
        ." | Inscrição     : {$inscricao} | Nome          : EMPRESA EXEMPLO SA"
        .' | E ainda, que não constam débitos até a presente data para com esta municipalidade.'
        .' | O referido é verdade e dou fé, tendo validade por 90 dias a contar da data do documento.'
        .' | Mauá, 1 de dezembro de 2026. | Código de Validação: 49XI.JQLJ.QPXQ.F0V5';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/** Portal falso. `respostas`: fila das páginas devolvidas ao envio do formulário; `pdf`: o documento. */
function grpPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['envios' => [], 'captchas' => 0, 'pdfs' => 0];
    $respostas = $opcoes['respostas'] ?? [grpPagina('emitida.html')];
    $html = ['Content-Type' => 'text/html;charset=Windows-1252'];
    Http::swap(new \Illuminate\Http\Client\Factory);

    Http::fake(function (Request $request) use ($opcoes, &$respostas, &$registro, $html) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);

        if (str_contains($caminho, '/acessoexterno/programaAcessoExterno.faces')) {
            if ($request->method() === 'GET') {
                return Http::response($opcoes['redireciona'] ?? grpPagina('redireciona.html'), 200, $html);
            }

            $registro['redirecionamento'] = $request->data();

            return Http::response($opcoes['formulario'] ?? grpPagina('form.html'), 200, $html);
        }

        if (str_contains($caminho, '/javax.faces.resource/captcha.faces')) {
            $registro['captchas']++;

            return Http::response("\x89PNG\r\n\x1a\nfalso", 200, ['Content-Type' => 'image/png']);
        }

        if (str_contains($caminho, '/certidao/certidao.faces')) {
            $registro['envios'][] = $request->data();

            return Http::response(array_shift($respostas) ?? grpPagina('captcha_errado.html'), 200, $html);
        }

        if (str_contains($caminho, 'MediaOutputResource')) {
            $registro['pdfs']++;

            return Http::response($opcoes['pdf'] ?? grpPdf(), 200, ['Content-Type' => 'application/pdf']);
        }

        return Http::response('', 404);
    });
}

function grpCaptcha(int $vezes, ?string $texto = 'xky38p'): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->times($vezes)->andReturn($texto);

    return $m;
}

function grpConsultar(?TwoCaptcha $captcha = null, array $params = [])
{
    return (new ThemaGrpImovelProvider(captcha: $captcha ?? grpCaptcha(1)))->consultar('x', $params + [
        'inscricao' => '12147002', 'base_url' => GRP_BASE.'/', 'entidade' => '684841', 'municipio' => 'Mauá', 'uf' => 'SP', 'sistema' => 'thema_grp',
    ]);
}

beforeEach(fn () => \Illuminate\Support\Carbon::setTestNow('2026-12-01 12:00:00'));
afterEach(fn () => \Illuminate\Support\Carbon::setTestNow());

it('entra pelo programa, divide a inscrição pelos campos, resolve o captcha e baixa a certidão', function () {
    grpPortal([], $registro);

    $r = grpConsultar();

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Negativa')
        ->and($r->raw['numero_certidao'])->toBe('20478/2026')
        ->and($r->raw['emissao_data'])->toBe('01/12/2026')
        ->and($r->raw['data_validade'])->toBe('01/03/2027')
        ->and($r->raw['codigo_autenticidade'])->toBe('49XI.JQLJ.QPXQ.F0V5')
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($registro['redirecionamento'])->toMatchArray(['form:j_id_19' => '{codigo=684841}', 'form:acao' => 'acao', 'form_SUBMIT' => '1'])
        ->and($registro['envios'][0])->toMatchArray([
            'form:camposetor' => '12', 'form:campoquadra' => '147', 'form:campolote' => '002',
            'form:j_id_fw:valorCaptcha' => 'xky38p', 'form:_idcl' => 'form:j_id_55_1_2_1', 'form_SUBMIT' => '1',
        ])
        ->and($registro['pdfs'])->toBe(1);
});

it('captcha que não confere abre outra imagem; sempre errado é retry', function () {
    grpPortal(['respostas' => [grpPagina('captcha_errado.html'), grpPagina('emitida.html')]], $registro);
    expect(grpConsultar(grpCaptcha(2))->status)->toBe('sucesso')->and($registro['captchas'])->toBe(2);

    $errado = grpPagina('captcha_errado.html');
    grpPortal(['respostas' => [$errado, $errado, $errado, $errado]], $registro);
    $r = grpConsultar(grpCaptcha(3));
    expect($r->status)->toBe('retry')->and($registro['envios'])->toHaveCount(3);
});

it('"não foi possível gerar" é fatal com a frase: a prefeitura disse o mesmo para um imóvel real e para um número inventado', function () {
    grpPortal(['respostas' => [grpPagina('nao_gerada.html')]], $registro);

    $r = grpConsultar();

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('Não foi possível gerar a certidão')
        ->and($r->raw)->not->toHaveKey('status')
        ->and($registro['pdfs'])->toBe(0);
});

it('inscrição que não cabe nos campos da tela é recusada antes do captcha', function () {
    grpPortal([], $registro);

    $r = grpConsultar(grpCaptcha(0), ['inscricao' => '121470021']);

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('setor, quadra e lote')->and($registro['captchas'])->toBe(0);
});

it('certidão de outra inscrição nunca é entregue', function () {
    grpPortal(['pdf' => grpPdf(inscricao: '12.147.003')]);

    $r = grpConsultar();

    expect($r->status)->toBe('retry')->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('solver sem resposta, tela mudada e portal fora são retry', function () {
    grpPortal([], $registro);
    expect(grpConsultar(grpCaptcha(1, null))->status)->toBe('retry')->and($registro['envios'])->toBe([]);

    grpPortal(['formulario' => '<html>manutenção</html>'], $registro);
    expect(grpConsultar(grpCaptcha(0))->status)->toBe('retry');

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(fn () => Http::response('', 503));
    expect(grpConsultar(grpCaptcha(0))->status)->toBe('retry');
});

it('a inscrição vai só com dígitos', function () {
    expect(InscricaoImobiliaria::normalizar('thema_grp', '12.147.002'))->toBe('12147002')
        ->and(InscricaoImobiliaria::normalizar('thema_grp', '12147002'))->toBe('12147002')
        ->and(InscricaoImobiliaria::normalizar('thema_grp', '12.147.0A2'))->toBeNull();
});
