<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\CampinasCertidoesWebProvider;
use App\Support\Consultas\InscricaoImobiliaria;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Certidões Web da Prefeitura de Campinas, certidão de débitos do imóvel pelo código cartográfico
 * (01/12/2026). Páginas reais do portal (só texto fixo, sem dado de contribuinte); o PDF é sintético,
 * com as frases da certidão emitida naquele dia.
 */
const CAMPINAS_BASE = 'https://certidoes-web.campinas.sp.gov.br';
const CAMPINAS_SITEKEY = '0x4AAAAAAFOjrVJtVJU1PfSN';

function campinasPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/campinas_'.$nome));
}

function campinasPdf(string $titulo = 'CERTIDÃO POSITIVA COM EFEITO DE NEGATIVA DE IMÓVEL', string $cartografico = '3412.53.33.0266.01001'): string
{
    $texto = "Prefeitura Municipal de Campinas | Secretaria Municipal de Finanças | {$titulo}"
        ." | Código Cartográfico?:  {$cartografico} | Endereço do imóvel?:  RUA EXEMPLO, 175"
        .' | A Prefeitura Municipal de Campinas, através da Secretaria Municipal de Finanças, CERTIFICA'
        .' | DADOS DA CERTIDÃO | Data de emissão: 01/12/2026, às 6:06 horas | Data de Validade: 30/01/2027'
        .' | Assinatura eletrônica: 000452.7821720.261201 | Taxa de certidão: GRATUITA';
    $literais = implode(' ', array_map(fn (string $t) => '('.$t.') Tj', explode(' | ', $texto)));
    $stream = gzcompress(mb_convert_encoding($literais, 'Windows-1252', 'UTF-8'));

    return "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF";
}

/**
 * Portal falso. `cargas`: o `ind_carga` de cada POST, em ordem (`''` devolve o corpo vazio que o
 * portal deu uma vez); `documento`: o corpo do PDF; `formulario`: a página do formulário.
 */
function campinasPortal(array $opcoes = [], ?array &$registro = null): void
{
    $registro = ['posts' => [], 'gets' => []];
    $cargas = $opcoes['cargas'] ?? ['U'];
    $iso = ['Content-Type' => 'text/html; charset=ISO-8859-1'];

    Http::fake(function (Request $request) use ($opcoes, &$cargas, &$registro, $iso) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($request->method() === 'GET') {
            $registro['gets'][] = $caminho;
        }

        if ($caminho === '/form_negativa_debito.php') {
            return Http::response($opcoes['formulario'] ?? campinasPagina('form.html'), 200, $iso);
        }

        if ($caminho === '/validar_negativa_debito.php') {
            $registro['posts'][] = $request->data();
            $carga = array_shift($cargas) ?? 'U';

            if ($carga === '') {
                return Http::response("<html>\n<body>\n</body>\n</html>", 200, $iso);
            }

            return Http::response(str_replace("id='ind_carga' name='ind_carga' value=\"H\"", "id='ind_carga' name='ind_carga' value=\"{$carga}\"", campinasPagina('validar.html')), 200, $iso);
        }

        if ($caminho === '/geracao/gravar_negativa_debito.php') {
            return Http::response("<head></head>\n <meta http-equiv=\"refresh\" content=\"0;url='imprime_certidao.php'\">", 200, $iso);
        }

        if ($caminho === '/geracao/imprime_certidao.php') {
            return Http::response($opcoes['documento'] ?? campinasPdf(), 200, ['Content-Type' => 'application/pdf']);
        }

        return Http::response('', 404);
    });
}

function campinasCaptcha(int $vezes, ?string $token = 'token-turnstile'): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldReceive('resolverTurnstileSemProxy')
        ->times($vezes)
        ->with(CAMPINAS_SITEKEY, CAMPINAS_BASE.'/form_negativa_debito.php', 'certidoes_web')
        ->andReturn($token);

    return $m;
}

function campinasParams(string $cartografico = '3412.53.33.0266.01001'): array
{
    return ['inscricao' => $cartografico, 'base_url' => CAMPINAS_BASE.'/', 'municipio' => 'Campinas', 'uf' => 'SP', 'sistema' => 'campinas_certidoes_web'];
}

it('emite a certidão pronta (U) e lê status, emissão, validade e assinatura do PDF', function () {
    campinasPortal(['cargas' => ['U']], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Positiva com efeito de negativa')
        ->and($r->raw['emissao_data'])->toBe('01/12/2026')
        ->and($r->raw['data_validade'])->toBe('30/01/2027')
        ->and($r->raw['codigo_autenticidade'])->toBe('000452.7821720.261201')
        ->and($r->raw['inscricao'])->toBe('3412.53.33.0266.01001')
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($registro['posts'])->toHaveCount(1)
        ->and($registro['posts'][0])->toMatchArray([
            'cartografico' => '3412.53.33.0266.01001',
            'cf-turnstile-response' => 'token-turnstile',
            'enviar' => 'Enviar',
        ])
        ->and($registro['gets'])->toContain('/geracao/gravar_negativa_debito.php', '/geracao/imprime_certidao.php');
});

it('emite a negativa (T) e a do responsável sem CPF/CNPJ no cadastro (D), que o portal também libera', function (string $carga) {
    campinasPortal(['cargas' => [$carga], 'documento' => campinasPdf('CERTIDÃO NEGATIVA DE DÉBITOS DE IMÓVEL')]);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['emitida'])->toBeTrue()
        ->and($r->raw['status'])->toBe('Negativa');
})->with(['T', 'D']);

it('código cartográfico não localizado (C) é nao_encontrado, sem pedir o PDF', function () {
    campinasPortal(['cargas' => ['C']], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->billable)->toBeFalse()
        ->and($r->mensagem)->toContain('Código Cartográfico não localizado')
        ->and($registro['gets'])->not->toContain('/geracao/gravar_negativa_debito.php');
});

it('imóvel com débito (H) é positiva sem documento, com a frase da prefeitura', function () {
    campinasPortal(['cargas' => ['H']], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['emitida'])->toBeFalse()
        ->and($r->raw['status'])->toBe('Positiva')
        ->and($r->raw['mensagem'])->toContain('Não é possível emitir a Certidão de forma automática')
        ->and($r->raw['mensagem'])->toContain('Demonstrativo de Débitos')
        ->and($registro['gets'])->not->toContain('/geracao/gravar_negativa_debito.php');
});

it('token recusado (I) ou corpo vazio pede outro captcha, e segue', function () {
    campinasPortal(['cargas' => ['I', '', 'U']], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(3)))->consultar('x', campinasParams());

    expect($r->status)->toBe('sucesso')
        ->and($registro['posts'])->toHaveCount(3);
});

it('token recusado em todas as tentativas é retry, sem veredito', function () {
    campinasPortal(['cargas' => ['I', 'I', 'I', 'I']], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(3)))->consultar('x', campinasParams());

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($registro['posts'])->toHaveCount(3);
});

it('captcha não resolvido é retry e não envia o formulário', function () {
    campinasPortal([], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(3, null)))->consultar('x', campinasParams());

    expect($r->status)->toBe('retry')
        ->and($registro['posts'])->toBe([]);
});

it('formulário sem o campo ou sem a chave do Turnstile é retry, sem gastar captcha', function () {
    campinasPortal(['formulario' => str_replace('data-sitekey="'.CAMPINAS_SITEKEY.'"', '', campinasPagina('form.html'))], $registro);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(0)))->consultar('x', campinasParams());

    expect($r->status)->toBe('retry')
        ->and($registro['posts'])->toBe([]);
});

it('certidão de outro código cartográfico nunca é entregue', function () {
    campinasPortal(['documento' => campinasPdf(cartografico: '3412.53.33.0266.01002')]);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('retry')
        ->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('geração que não devolve PDF é retry', function () {
    campinasPortal(['documento' => '<html>erro</html>']);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('retry');
});

it('ind_carga desconhecido é retry com a página arquivada', function () {
    campinasPortal(['cargas' => ['Z']]);

    $r = (new CampinasCertidoesWebProvider(captcha: campinasCaptcha(1)))->consultar('x', campinasParams());

    expect($r->status)->toBe('retry')
        ->and($r->paginas)->not->toBe([]);
});

it('normaliza o código cartográfico na máscara do portal; 17 dígitos ou nada', function () {
    expect(InscricaoImobiliaria::normalizar('campinas_certidoes_web', '34125333026601001'))->toBe('3412.53.33.0266.01001')
        ->and(InscricaoImobiliaria::normalizar('campinas_certidoes_web', '3412.53.33.0266.01001'))->toBe('3412.53.33.0266.01001')
        ->and(InscricaoImobiliaria::normalizar('campinas_certidoes_web', ' 3412 53 33 0266 01001 '))->toBe('3412.53.33.0266.01001')
        ->and(InscricaoImobiliaria::normalizar('campinas_certidoes_web', '3412.53.33.0266.0100'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('campinas_certidoes_web', '3412.53.33.0266.010011'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('campinas_certidoes_web', '3412.53.33.0266.0100A'))->toBeNull()
        ->and(InscricaoImobiliaria::normalizar('campinas_certidoes_web', '00000000000000000'))->toBeNull();
});
