<?php

use App\Http\Middleware\SinalizarDownload;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

it('sinaliza apenas a resposta de arquivo com o token da própria requisição', function () {
    $token = 'd'.str_repeat('a', 32);
    $request = Request::create('/app/processos/1/relatorio.pdf?download_token='.$token);
    $middleware = new SinalizarDownload;
    $response = $middleware->handle($request, fn () => new Response('pdf', 200, ['Content-Type' => 'application/pdf']));
    $cookie = $response->headers->getCookies()[0];
    expect($cookie->getName())->toBe('od_download_'.$token)
        ->and($cookie->isHttpOnly())->toBeFalse();

    foreach ([new Response('erro', 403), new Response('login', 302), new Response('html', 200)] as $response) {
        expect($middleware->handle($request, fn () => $response)->headers->getCookies())->toBeEmpty();
    }
    $request = Request::create('/app/test.pdf?download_token=invalido');
    expect($middleware->handle($request, fn () => new Response('pdf', 200, ['Content-Type' => 'application/pdf']))->headers->getCookies())->toBeEmpty();
});

it('componentes preservam filtros, senha, seleção e callback usando o gerenciador de downloads', function () {
    $button = Blade::render('<x-download-button path="/app/test.pdf" filename="teste.pdf" query="formato=pdf" extra-on-done="window.concluido=true;">Baixar</x-download-button>');
    expect($button)->toContain('window.Downloads.download', 'formato=pdf', 'window.concluido=true;');
    $option = Blade::render('<x-export-option format="xlsx" post-path="/app/clientes/exportar-xlsx" ids-fn="idsSelecionados" />');
    expect($option)->toContain('window.Downloads.form', 'idsSelecionados', 'ids[]');
    $catalogo = Blade::render('<x-catalogo-export-option path="/app/catalogo/exportar-pdf" />');
    expect($catalogo)->toContain('window.Downloads.download', 'URLSearchParams(window.location.search)');
});

it('PDF simples apresenta os nominais de débitos, créditos e custas sem trocar pelos corrigidos', function () {
    $html = view('autenticado.atualizacao-judicial.pdf.memoria', [
        'modeloPdf' => 'simples',
        'form' => ['titulo' => 'Nominais para juntada'],
        'geradoEm' => now(),
        'memoria' => [
            'linhas' => [
                ['tipo' => 'debito', 'descricao' => 'Principal', 'data' => '2025-01-01', 'valor_original_cents' => 100000, 'valor_corrigido_cents' => 120000],
                ['tipo' => 'credito', 'descricao' => 'Pagamento', 'data' => '2025-02-01', 'valor_original_cents' => 12345, 'valor_corrigido_cents' => 14000],
                ['tipo' => 'custas', 'descricao' => 'Guia', 'data' => '2025-03-01', 'valor_original_cents' => 2345],
            ],
            'total_devido_cents' => 108345,
        ],
    ])->render();
    expect($html)->toContain('Valores nominais', 'Valor nominal', 'R$ 1.000,00', '− R$ 123,45', 'R$ 23,45', '01/01/2025', 'Pagamento', 'R$ 1.083,45')
        ->not->toContain('R$ 1.200,00', 'Memória de cálculo');
});

it('o sinal atravessa a pilha HTTP sem criptografar o nome exclusivo', function () {
    Route::get('/__teste-download-spinner', fn () => response('pdf', 200, ['Content-Type' => 'application/pdf']));
    $token = 'd'.str_repeat('b', 32);
    $response = $this->get('/__teste-download-spinner?download_token='.$token);
    $response->assertOk();
    $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === 'od_download_'.$token);
    expect($cookie)->not->toBeNull()->and($cookie->getValue())->toBe('1');
});
