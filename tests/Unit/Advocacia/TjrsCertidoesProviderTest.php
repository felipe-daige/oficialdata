<?php

use App\Services\Consultas\Providers\TjrsCertidoesProvider;
use App\Services\Consultas\Tjrs\CertidaoTjrsDocumento;
use Illuminate\Support\Facades\Http;

/**
 * As certidões do TJRS medidas ao vivo em 2026-09-14, sem revenda por baixo.
 *
 * 🔴 O que estes testes travam é o que a medição estabeleceu, e o achado central é desagradável: o
 * TJRS pesquisa pelo NOME digitado — o CNPJ é impresso mas não é chave de busca, e o próprio PDF
 * declara que os dados são "de livre preenchimento (...) não sendo submetidas a processo de
 * validação pelo sistema". Um CNPJ inexistente recebeu certidão negativa; o CNPJ real da casa foi
 * RECUSADO. Ver `docs/verticais/advocacia/certidoes-distribuicao-nacional.md` §2.2.
 */
beforeEach(function () {
    config()->set('consultas.providers.tjrs_certidoes', [
        'url' => 'https://www.tjrs.jus.br',
        'timeout' => 30,
        'pausa_ms' => 0,
    ]);
});

function paramsTjrs(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO: o `+` de array não sobrescreve chave existente, e o override viraria
    // silêncio — [[feedback-array-mais-nao-sobrescreve]].
    return $extra + [
        'tipo_documento' => '3',
        'tipo_pessoa' => 'PJ',
        'documento' => '63112970000107',
        'nome' => 'F. D. D. SERVICOS LTDA',
        'endereco' => 'AVENIDA MARCELINO PIRES 6385',
    ];
}

function fixtureTjrs(string $arquivo): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Tjrs/'.$arquivo));
}

// ── O documento

it('lê a certidão cível negativa real do TJRS', function () {
    $doc = CertidaoTjrsDocumento::de(fixtureTjrs('civel_negativa.pdf'));

    expect($doc->nadaConsta())->toBeTrue()
        ->and($doc->documento())->toBe('99999999000191')
        ->and($doc->codigo())->toBe('4056f83d9ccc0363f6ca990b4033e283')
        ->and($doc->emissao())->toBe('14/09/2026')
        ->and($doc->validadeDias())->toBe(90)
        ->and($doc->natureza())->toContain('cível');
});

it('separa a natureza cível da natureza falimentar — o título dos dois é o mesmo', function () {
    // Os dois PDFs se chamam "CERTIDÃO JUDICIAL CÍVEL NEGATIVA"; só o corpo diz o que foi
    // pesquisado. Sem isso, pedir falência e receber cível passaria despercebido.
    $civel = CertidaoTjrsDocumento::de(fixtureTjrs('civel_negativa.pdf'));
    $falencia = CertidaoTjrsDocumento::de(fixtureTjrs('falencia_negativa.pdf'));

    expect($falencia->natureza())->toContain('falimentar')
        ->and($civel->natureza())->not->toContain('falimentar')
        ->and($falencia->nadaConsta())->toBeTrue();
});

it('texto sem a frase de negativa devolve null, nunca false', function () {
    // Nenhuma certidão POSITIVA do TJRS foi vista — ela não sai pela internet. Devolver `false`
    // aqui acusaria o alvo com base num layout que ninguém conferiu.
    expect((new CertidaoTjrsDocumento('CERTIDÃO JUDICIAL qualquer coisa CNPJ 63112970000107'))->nadaConsta())->toBeNull();
});

// ── O provider

it('emite a certidão e devolve os bytes do PDF', function () {
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::sequence()
            ->push('<form id="alvara" action="gera_alvara.php"></form>')
            ->push(fixtureTjrs('gerado.html')),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('gerado.html')),
        'www.tjrs.jus.br/proc/alvara/alvara.php*' => Http::response(fixtureTjrs('civel_negativa.pdf'), 200, ['Content-Type' => 'application/pdf']),
    ]);

    $r = (new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs());

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['nada_consta'])->toBeTrue()
        ->and($r->raw['data'][0]['certidao_codigo'])->toBe('4056f83d9ccc0363f6ca990b4033e283')
        ->and($r->raw['data'][0]['documento_consultado'])->toBe('63112970000107')
        ->and(base64_decode((string) $r->raw['data'][0]['comprovante_bytes_base64']))->toStartWith('%PDF');
});

it('manda o nome EXATO do cadastro, com pontuação — sanear mudaria a busca', function () {
    // 🔴 O `.alfa` que recusa pontos é validação do JAVASCRIPT da tela. O servidor aceita, e foi
    // medido: "COMERCIO DE PARAFUSOS Z.Y.X. QWERTY LTDA" emitiu certidão com a pontuação impressa.
    // Como a busca é POR NOME, sanear a razão social trocaria a chave da pesquisa por outra.
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('gerado.html')),
        'www.tjrs.jus.br/proc/alvara/alvara.php*' => Http::response(fixtureTjrs('civel_negativa.pdf'), 200, ['Content-Type' => 'application/pdf']),
    ]);

    (new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs());

    Http::assertSent(fn ($req) => str_ends_with($req->url(), 'gera_alvara.php')
        && str_contains(urldecode($req->body()), 'nome=F. D. D. SERVICOS LTDA')
        && str_contains($req->body(), 'tipoDocumento=3')
        && str_contains($req->body(), 'tipoPessoa=J')
        && str_contains($req->body(), 'cnpj=63112970000107'));
});

it('recusa do tribunal é fatal com o recado literal — nunca veredito', function () {
    // 🔴 A recusa é a MESMA para o CNPJ da casa e para o Banrisul: "possível homonímia ou
    // duplicidade de registros". Ter processo e ter homônimo chegam idênticos, então o §5 da spec
    // proíbe ler isso como "consta processo".
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('recusa.html')),
    ]);

    $r = (new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs());

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('não pode ser fornecido por meio eletrônico')
        ->and($r->billable)->toBeFalse();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'alvara.php?'));
});

it('a recusa que chega ao cliente é o aviso, não a página inteira', function () {
    // 🔴 Achado do primeiro e2e real (2026-09-14): a mensagem saía com o cabeçalho do portal
    // colado no nome ("...Certidões Judiciais F. D. D. SERVICOS LTDAO documento solicitado..."),
    // mais os três e-mails de atendimento e a hora da consulta. O card mostra esse texto.
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('recusa.html')),
    ]);

    $mensagem = (string) (new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs())->mensagem;

    expect($mensagem)->toStartWith('O documento solicitado não pode ser fornecido')
        ->and($mensagem)->toEndWith('dirija-se ao Foro mais próximo.')
        ->and($mensagem)->not->toContain('Alvará de Folha Corrida')
        ->and($mensagem)->not->toContain('@tjrs.jus.br')
        ->and($mensagem)->not->toContain('Hora da consulta');
});

it('formulário fora do ar é retry e não chega a emitir', function () {
    Http::fake(['www.tjrs.jus.br/*' => Http::response('', 503)]);

    expect((new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs())->status)->toBe('retry');

    Http::assertNotSent(fn ($req) => str_ends_with($req->url(), 'gera_alvara.php'));
});

it('documento emitido que não volta como PDF é retry, não sucesso vazio', function () {
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('gerado.html')),
        'www.tjrs.jus.br/proc/alvara/alvara.php*' => Http::response('<html>sessão expirada</html>'),
    ]);

    expect((new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs())->status)->toBe('retry');
});

it('baixa o documento pelo tipo que foi pedido', function () {
    Http::fake([
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('gerado.html')),
        'www.tjrs.jus.br/proc/alvara/alvara.php*' => Http::response(fixtureTjrs('falencia_negativa.pdf'), 200, ['Content-Type' => 'application/pdf']),
    ]);

    (new TjrsCertidoesProvider)->consultar('tjrs-certidoes/emitir', paramsTjrs(['tipo_documento' => '7']));

    Http::assertSent(fn ($req) => str_contains($req->url(), 'alvara.php?')
        && str_contains($req->url(), 'identificador=4056f83d9ccc0363f6ca990b4033e283')
        && str_contains($req->url(), 't=7'));
});

it('slug desconhecido é fatal sem tocar na origem', function () {
    Http::fake();

    expect((new TjrsCertidoesProvider)->consultar('tjrs-certidoes/outra', paramsTjrs())->status)->toBe('fatal');

    Http::assertNothingSent();
});
