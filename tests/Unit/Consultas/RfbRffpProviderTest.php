<?php

use App\Services\Consultas\Providers\RfbRffpProvider;
use App\Support\PdfTexto;
use Illuminate\Support\Facades\Http;

/**
 * Desfechos do provider da RFFP. Nada chama a Receita (`Http::fake`) e o `pdftotext` é trocado
 * pelo texto da fixture. 🔴 Falha de transporte nunca pode virar "nada consta".
 */
$provider = function (string $texto = ''): RfbRffpProvider {
    return new RfbRffpProvider(new class($texto) extends PdfTexto
    {
        public function __construct(private string $texto) {}

        public function extrair(string $pdf): string
        {
            return $this->texto;
        }
    });
};
$base = 'https://servicos.receitafederal.gov.br/servico/rffp';
$fixture = fn () => file_get_contents(base_path('tests/Fixtures/Rffp/relatorio-raiz.txt'));

it('nada consta em texto vira 612, sem cobrança e com a origem respondendo; empresa vai pela raiz', function () use ($provider, $base) {
    Http::fake([
        $base.'/' => Http::response('<html>tela</html>', 200, ['Content-Type' => 'text/html']),
        $base.'/rffp*' => Http::response(RfbRffpProvider::NENHUM, 200, ['Content-Type' => 'text/plain; charset=utf-8']),
    ]);

    $r = $provider()->consultar('receita-federal/rffp', ['cnpj' => '11.222.333/0001-01']);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->raw['code'])->toBe(612)
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->origemRespondeu)->toBeTrue();

    Http::assertSent(fn ($req) => str_contains($req->url(), '/rffp?cnpj=11222333'));
    Http::assertSent(fn ($req) => $req->url() === $base.'/');
});

it('PDF vira a relação lida, com o PDF para o comprovante; CPF vai inteiro', function () use ($provider, $base, $fixture) {
    Http::fake([
        $base.'/' => Http::response('ok', 200),
        $base.'/rffp*' => Http::response('%PDF-1.6 relatorio', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $texto = str_replace('CNPJ RAIZ: 11.222.333/xxxx-xx', 'CPF: xxx.109.897-xx', $fixture());
    $r = $provider($texto)->consultar('receita-federal/rffp', ['cpf' => '123.109.897-00']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'])->toHaveCount(3)
        ->and($r->raw['data_count'])->toBe(3)
        ->and($r->raw['periodo'])->toBe('14/11/2018 a 22/12/2026')
        ->and(base64_decode($r->raw['comprovante_bytes_base64']))->toBe('%PDF-1.6 relatorio')
        ->and($r->origemRespondeu)->toBeTrue();

    Http::assertSent(fn ($req) => str_contains($req->url(), '/rffp?cpf=12310989700'));
});

it('PDF ilegível não absolve: vira um registro que manda ler o documento', function () use ($provider, $base) {
    Http::fake([
        $base.'/' => Http::response('ok', 200),
        $base.'/rffp*' => Http::response('%PDF-1.6 escaneado', 200, ['Content-Type' => 'application/pdf']),
    ]);

    $r = $provider('')->consultar('receita-federal/rffp', ['cnpj' => '11222333000101']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'])->toHaveCount(1)
        ->and($r->raw['data'][0]['descricao'])->toContain('Leia o documento anexo');
});

it('relatório de outro documento, tela de tempo excedido, 504 e página fora do ar são retry', function (string $caso, string $pedaco) use ($provider, $base, $fixture) {
    Http::fake(match ($caso) {
        'outro' => [$base.'/' => Http::response('ok'), $base.'/rffp*' => Http::response('%PDF-1.6', 200, ['Content-Type' => 'application/pdf'])],
        'tempo' => [$base.'/' => Http::response('ok'), $base.'/rffp*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html'])],
        '504' => [$base.'/' => Http::response('ok'), $base.'/rffp*' => Http::response('', 504)],
        'pagina' => [$base.'/' => Http::response('', 503)],
    });

    $r = $provider($fixture())->consultar('receita-federal/rffp', ['cnpj' => '99222333000101']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->mensagem)->toContain($pedaco);
})->with([
    'outro documento' => ['outro', 'outro documento'],
    'tempo excedido' => ['tempo', 'a tempo'],
    '504' => ['504', 'HTTP 504'],
    'página fora' => ['pagina', 'HTTP 503'],
]);

it('sem documento é fatal e não chama a Receita', function () use ($provider) {
    Http::fake();

    $r = $provider()->consultar('receita-federal/rffp', ['cnpj' => '123']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
    Http::assertNothingSent();
});
