<?php

use App\Services\Consultas\CnjImprobidade\CnjCertidaoEmissor;
use App\Services\Consultas\CnjImprobidade\CnjImprobidadeSessao;
use App\Services\Consultas\Dto\ImprobidadeClasse;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;

/**
 * O PDF da Certidão é gravado no VOLUME compartilhado (`storage/app/rpa/improbidade/…`, real fs),
 * não no disco `local` — é de lá que `ComprovanteArquivador::adotarArquivoDoRpa()` (chamado pelo
 * `ProcessarConsultaJob`) o adota como `comprovante_arquivo`. `Storage::fake` não cobre esta
 * escrita; a limpeza é manual.
 */
function limparVolumeImprobidade(): void
{
    $dir = storage_path('app/rpa/improbidade');

    if (is_file($dir)) {
        @unlink($dir);

        return;
    }

    if (is_dir($dir)) {
        foreach (glob($dir.'/*') ?: [] as $arquivo) {
            @unlink($arquivo);
        }
        @rmdir($dir);
    }
}

beforeEach(fn () => limparVolumeImprobidade());
afterEach(fn () => limparVolumeImprobidade());

it('emite a certidão negativa: baixa o PDF, grava no volume rpa/, sanitiza o documento e devolve o código', function () {
    Http::fake([
        '*certidao.php*' => Http::response(
            "%PDF-1.4\n conteudo autenticidade pode ser por meio do número de controle 6A99.E6FF.27E0.B039 no seguinte fim",
            200,
            ['Content-Type' => 'application/x-download'],
        ),
    ]);

    $out = (new CnjCertidaoEmissor(new CnjImprobidadeSessao))
        ->emitir(new CookieJar, '123.456.789-09', 'F', ImprobidadeClasse::NEGATIVA);

    expect($out['erro'])->toBeNull()
        ->and($out['arquivo'])->toStartWith('rpa/improbidade/12345678909-N-')
        ->and($out['arquivo'])->toEndWith('.pdf')
        ->and($out['codigo'])->toBe('6A99.E6FF.27E0.B039');

    // Gravado no volume compartilhado (real fs), lido de lá por `adotarArquivoDoRpa`.
    expect(file_exists(storage_path('app/'.$out['arquivo'])))->toBeTrue()
        ->and(str_starts_with($out['arquivo'], 'rpa/improbidade/'))->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'cpfCnpj=12345678909')
        && ! str_contains($request->url(), 'cpfCnpj=123.456'));
});

it('emite a certidão positiva pedindo tipoCertidao=P na mesma sessão', function () {
    Http::fake([
        '*certidao.php*' => Http::response("%PDF-1.4\n sem codigo aqui", 200, ['Content-Type' => 'application/x-download']),
    ]);

    $out = (new CnjCertidaoEmissor(new CnjImprobidadeSessao))
        ->emitir(new CookieJar, '05444853001370', 'J', ImprobidadeClasse::POSITIVA);

    expect($out['erro'])->toBeNull()
        ->and($out['codigo'])->toBeNull()
        ->and($out['arquivo'])->toStartWith('rpa/improbidade/')
        ->and(file_exists(storage_path('app/'.$out['arquivo'])))->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'tipoCertidao=P')
        && str_contains($request->url(), 'cpfCnpj=05444853001370')
        && str_contains($request->url(), 'tipoPessoa=J'));
});

it('emissão que responde 500 devolve erro preenchido sem lançar exceção', function () {
    Http::fake(['*' => Http::response('', 500)]);

    $out = (new CnjCertidaoEmissor(new CnjImprobidadeSessao))
        ->emitir(new CookieJar, '12345678909', 'F', ImprobidadeClasse::NEGATIVA);

    expect($out['erro'])->not->toBeNull()
        ->and($out['codigo'])->toBeNull()
        ->and($out['arquivo'])->toBeNull();
});

it('corpo que não começa com %PDF é tratado como falha', function () {
    Http::fake(['*' => Http::response('<html>erro</html>', 200)]);

    $out = (new CnjCertidaoEmissor(new CnjImprobidadeSessao))
        ->emitir(new CookieJar, '12345678909', 'F', ImprobidadeClasse::NEGATIVA);

    expect($out['erro'])->not->toBeNull()
        ->and($out['codigo'])->toBeNull()
        ->and($out['arquivo'])->toBeNull();
});

it('codigoDoPdf infla stream FlateDecode e acha o número de controle da certidão', function () {
    $miolo = 'Sua autenticidade pode ser por meio do número de controle 6A99.E6FF.27E0.B039 no seguinte';
    $pdf = "%PDF-1.4\n1 0 obj<<>>\nstream\n".gzcompress($miolo)."\nendstream\nendobj";

    expect((new CnjCertidaoEmissor(new CnjImprobidadeSessao))->codigoDoPdf($pdf))->toBe('6A99.E6FF.27E0.B039');
});

it('codigoDoPdf acha o código num content stream fragmentado (frase e código em literais (…)Tj separados)', function () {
    // Molde do PDF real do CNJ: "número de controle" e o código caem em (…)Tj distintos,
    // com operadores de layout no meio; o "ú" é WinAnsi 0xFA no stream.
    $conteudo = "BT (Sua autenticidade pode ser por meio do n\xFAmero de controle ) Tj ET\n"
        .'BT 42.52 372.59 Td (6A99.E6FF.27E0.B039) Tj ET';
    $pdf = "%PDF-1.4\n1 0 obj<<>>\nstream\n".gzcompress($conteudo)."\nendstream\nendobj";

    expect((new CnjCertidaoEmissor(new CnjImprobidadeSessao))->codigoDoPdf($pdf))->toBe('6A99.E6FF.27E0.B039');
});

it('codigoDoPdf devolve null quando não há a frase "número de controle"', function () {
    $pdf = "%PDF-1.4\n1 0 obj<<>>\nstream\n".gzcompress('Certidão Negativa expedida gratuitamente sem código de controle aqui')."\nendstream\nendobj";

    expect((new CnjCertidaoEmissor(new CnjImprobidadeSessao))->codigoDoPdf($pdf))->toBeNull();
});

it('codigoDoPdf não confunde uma coordenada decimal (BT 249.87 372.59 Td) com o código', function () {
    $pdf = "%PDF-1.4\n1 0 obj<<>>\nstream\n".gzcompress('BT 249.87 372.59 Td (Certidao Negativa) Tj ET')."\nendstream\nendobj";

    expect((new CnjCertidaoEmissor(new CnjImprobidadeSessao))->codigoDoPdf($pdf))->toBeNull();
});

it('codigoDoPdf devolve null quando nada infla nem casa', function () {
    expect((new CnjCertidaoEmissor(new CnjImprobidadeSessao))->codigoDoPdf('%PDF-1.4 sem nada util aqui'))->toBeNull();
});

it('falha de escrita no volume vira erro preenchido, sem lançar exceção', function () {
    Http::fake([
        '*certidao.php*' => Http::response("%PDF-1.4\n conteudo valido", 200, ['Content-Type' => 'application/x-download']),
    ]);

    // Ocupa o CAMINHO do diretório-alvo com um ARQUIVO: o `mkdir` recursivo e o
    // `file_put_contents` do emissor abaixo dele passam a falhar.
    $dir = storage_path('app/rpa/improbidade');
    @mkdir(dirname($dir), 0775, true);
    file_put_contents($dir, 'ocupado');

    $out = (new CnjCertidaoEmissor(new CnjImprobidadeSessao))
        ->emitir(new CookieJar, '12345678909', 'F', ImprobidadeClasse::NEGATIVA);

    expect($out['erro'])->not->toBeNull()
        ->and($out['codigo'])->toBeNull()
        ->and($out['arquivo'])->toBeNull();
});
