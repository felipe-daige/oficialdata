<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Providers\RioCertidaoFiscalProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Certidão de Situação Fiscal e Enfitêutica do Rio (ASP clássico, HTTP puro), medida em
 * 30/11/2026: formulário, captcha de imagem BMP (7 a 9 caracteres, maiúsculas e minúsculas), e o
 * portal recusa como "Sessão expirada!" o envio feito antes de ~7 s da abertura.
 */
beforeEach(function () {
    Sleep::fake();
    config()->set('consultas.providers.rio_iptu.espera_minima', 10);
    config()->set('consultas.providers.rio_iptu.tentativas_captcha', 5);
});

function rioPagina(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/'.$nome));
}

/**
 * Portal falso. `$respostas` é a fila do POST do formulário (uma por tentativa).
 *
 * @param  list<string>  $respostas
 */
function rioPortal(array $respostas, ?array &$envios = null, ?array &$aberturas = null, int $statusFormulario = 200, ?array &$gets = null, bool $semChancela = false): void
{
    $envios = [];
    $aberturas = 0;
    $gets = [];

    Http::fake(function (Request $request) use (&$respostas, &$envios, &$aberturas, $statusFormulario, &$gets, $semChancela) {
        $url = $request->url();
        $iso = ['Content-Type' => 'text/html; Charset=ISO-8859-1'];

        if ($request->method() === 'GET') {
            $gets[] = $url;
        }

        if (str_contains($url, 'css/certidao.css')) {
            return Http::response(rioPagina('rio_certidao.css'), 200, ['Content-Type' => 'text/css']);
        }

        if (str_contains($url, '/imagens/')) {
            return $semChancela && str_contains($url, 'assinatura.png')
                ? Http::response('', 404)
                : Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), 200, ['Content-Type' => 'image/png']);
        }

        if (str_contains($url, 'include/captcha.asp')) {
            return Http::response(rioPagina('rio_captcha.bmp'), 200, ['Content-Type' => 'image/bmp']);
        }

        if ($request->method() === 'GET' && str_contains($url, 'default.asp')) {
            $aberturas++;

            return Http::response($statusFormulario === 200 ? rioPagina('rio_formulario.html') : '', $statusFormulario, $iso);
        }

        if ($request->method() === 'POST' && str_contains($url, 'default.asp')) {
            $envios[] = $request->data();

            return Http::response(array_shift($respostas) ?? rioPagina('rio_sessao_expirada.html'), 200, $iso);
        }

        return Http::response('', 404);
    });
}

/**
 * Solver falso: devolve as leituras na ordem e guarda o que recebeu.
 *
 * @param  list<?string>  $leituras
 */
function rioSolver(array $leituras, ?array &$pedidos = null): TwoCaptcha
{
    $pedidos = [];

    return new class($leituras, $pedidos) extends TwoCaptcha
    {
        private mixed $pedidos;

        public function __construct(private array $leituras, array &$pedidos)
        {
            $this->pedidos = &$pedidos;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->pedidos[] = ['png' => str_starts_with((string) base64_decode($base64), "\x89PNG"), 'opcoes' => $opcoes];

            return array_shift($this->leituras);
        }
    };
}

function rioParams(string $inscricao = '17212853', string $informada = '1.721.285-3'): array
{
    return [
        'inscricao' => $inscricao,
        'inscricao_informada' => $informada,
        'sistema' => 'rio_certidao_fiscal',
        'base_url' => 'https://www2.rio.rj.gov.br/smf/iptucertfiscal',
        'municipio' => 'Rio de Janeiro',
        'uf' => 'RJ',
    ];
}

it('emite a certidão negativa: espera o tempo mínimo e envia inscrição e código lidos da imagem', function () {
    rioPortal([rioPagina('rio_certidao_negativa.html')], $envios);
    $provider = new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'], $pedidos));

    $resposta = $provider->consultar('cnd_imovel_municipal', rioParams());

    expect($provider->nome())->toBe('rio_certidao_fiscal')
        ->and($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('00-9.237.754/2026-3')
        ->and($resposta->raw['cib'])->toBe('VQ9GCFQ-1')
        ->and($resposta->raw['emissao_data'])->toBe('30/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('28/02/2027')
        ->and($resposta->raw['inscricao'])->toBe('1.721.285-3')
        ->and($resposta->raw['municipio'])->toBe('Rio de Janeiro')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($resposta->raw['certidao_texto'])->toContain('QUADRO IV - SITUAÇÃO ENFITÊUTICA')
        ->and($envios)->toHaveCount(1)
        ->and($envios[0])->toMatchArray(['inscricao' => '17212853', 'numcertidao' => '', 'texto_imagem' => 'ER8G63HG', 'btConsultar' => 'Consultar'])
        ->and($pedidos[0]['png'])->toBeTrue()
        ->and($pedidos[0]['opcoes'])->toMatchArray(['case' => true, 'min' => 7, 'max' => 9]);

    Sleep::assertSlept(fn ($duracao) => $duracao->totalMilliseconds > 9000 && $duracao->totalMilliseconds <= 10000);
});

it('código que não confere e sessão expirada pedem sessão e captcha novos', function () {
    rioPortal([rioPagina('rio_codigo_nao_confere.html'), rioPagina('rio_sessao_expirada.html'), rioPagina('rio_certidao_negativa.html')], $envios, $aberturas);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['AAAAAAA1', 'AAAAAAA2', 'ER8G63HG'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($envios)->toHaveCount(3)
        ->and($aberturas)->toBe(3)
        ->and(array_column($envios, 'texto_imagem'))->toBe(['AAAAAAA1', 'AAAAAAA2', 'ER8G63HG']);
});

it('leitura do solver fora do tamanho do captcha não é enviada', function () {
    rioPortal([rioPagina('rio_certidao_negativa.html')], $envios);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['5DQQ', 'ER8G63HG'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('sucesso')
        ->and(array_column($envios, 'texto_imagem'))->toBe(['ER8G63HG']);
});

it('esgotadas as tentativas de captcha, volta retry sem cobrar', function () {
    config()->set('consultas.providers.rio_iptu.tentativas_captcha', 3);
    rioPortal(array_fill(0, 5, rioPagina('rio_codigo_nao_confere.html')), $envios);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['AAAAAAA1', 'AAAAAAA2', 'AAAAAAA3', 'AAAAAAA4'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($envios)->toHaveCount(3)
        ->and($resposta->mensagem)->toContain('captcha');
});

it('solver sem leitura volta retry sem enviar nada', function () {
    rioPortal([], $envios);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver([null])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('retry')
        ->and($envios)->toBe([]);
});

it('portal fora do ar volta retry', function () {
    rioPortal([], $envios, $aberturas, 503);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->httpCode)->toBe(503)
        ->and($envios)->toBe([]);
});

it('inscrição recusada pela prefeitura vira nao_encontrado com a frase dela', function () {
    rioPortal([rioPagina('rio_inscricao_invalida.html')]);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->raw['mensagem'])->toBe('Inscrição Imobiliária Inválida!');
});

it('frase desconhecida da prefeitura volta retry sem veredito nem nova tentativa', function () {
    $outra = str_replace('Inscrição Imobiliária Inválida!', 'Serviço indisponível para esta inscrição.',
        mb_convert_encoding(rioPagina('rio_inscricao_invalida.html'), 'UTF-8', 'ISO-8859-1'));
    rioPortal([mb_convert_encoding($outra, 'ISO-8859-1', 'UTF-8')], $envios);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG', 'ER8G63HG'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->semRetentativa)->toBeTrue()
        ->and($resposta->mensagem)->toContain('Serviço indisponível para esta inscrição.')
        ->and($envios)->toHaveCount(1);
});

it('certidão de outra inscrição nunca é entregue', function () {
    rioPortal([rioPagina('rio_certidao_negativa.html')]);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'])))->consultar('x', rioParams('07640188', '0.764.018-8'));

    expect($resposta->status)->toBe('retry')
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('dívida ativa e cotas vencidas saem Positiva, com os totais', function () {
    rioPortal([rioPagina('rio_certidao_cotas_vencidas.html')]);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'])))->consultar('x', rioParams('06804405', '0.680.440-5'));

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['divida_ativa_total'])->toBe('17.535,67')
        ->and($resposta->raw['cotas_vencidas'])->toBe(10)
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF');
});

it('o PDF leva o CSS e a chancela do portal, baixados na mesma sessão', function () {
    rioPortal([rioPagina('rio_certidao_negativa.html')], $envios, $aberturas, 200, $gets);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'])))->consultar('x', rioParams());

    // A4 deitado: em pé, as células de asteriscos alargam a tabela e o dompdf corta a direita
    // (Dívida Apurada, Valor a Pagar e a chancela), visto em 30/11/2026.
    expect($resposta->status)->toBe('sucesso')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toContain('/MediaBox [0.000 0.000 841.890 595.280]')
        ->and($gets)->toContain('https://www2.rio.rj.gov.br/smf/iptucertfiscal/css/certidao.css')
        ->and($gets)->toContain('https://www2.rio.rj.gov.br/smf/iptucertfiscal/imagens/assinatura.png')
        ->and($gets)->toContain('https://www2.rio.rj.gov.br/smf/iptucertfiscal/imagens/BrasaoG.jpg');
});

it('sem a chancela, a certidão não é entregue: a própria certidão diz não valer sem ela', function () {
    rioPortal([rioPagina('rio_certidao_negativa.html')], $envios, $aberturas, 200, $gets, semChancela: true);

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'])))->consultar('x', rioParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('chancela')
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('portal em manutenção volta retry com a frase própria, sem pedir captcha', function () {
    // Medido em 30/11/2026 às 01:32 (e em 27 e 28/11 de madrugada): o formulário vem com status 200
    // e "Desculpe o transtorno. Serviço em manutenção!".
    Http::fake(fn () => Http::response(rioPagina('rio_manutencao.html'), 200, ['Content-Type' => 'text/html; Charset=ISO-8859-1']));

    $resposta = (new RioCertidaoFiscalProvider(rioSolver(['ER8G63HG'], $pedidos)))->consultar('x', rioParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('em manutenção')
        ->and($pedidos)->toBe([]);

    Http::assertSentCount(1);
});
