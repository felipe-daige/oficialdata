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

it('lê a natureza dos 5 documentos novos nos PDFs reais que o tribunal emitiu', function () {
    // Emitidos em 2026-09-21 pelo `tjrs:smoke`, um por `tipoDocumento`. Cada frase é a que separa
    // um documento do outro — o TÍTULO impresso nos sete é "CERTIDÃO JUDICIAL CÍVEL NEGATIVA".
    $esperado = [
        'familia_negativa.pdf' => 'família e sucess',
        'insolvencia_negativa.pdf' => 'insolvência',
        'execucao_patrimonial_negativa.pdf' => 'execução patrimonial',
        'execucao_fiscal_negativa.pdf' => 'execução fiscal',
    ];

    foreach ($esperado as $arquivo => $frase) {
        $doc = CertidaoTjrsDocumento::de(fixtureTjrs($arquivo));

        expect($doc->natureza())->toContain($frase)
            ->and($doc->nadaConsta())->toBeTrue()
            ->and($doc->codigo())->toHaveLength(32)
            ->and($doc->validadeDias())->toBe(90);
    }
});

it('🔴 a recusa do 2º grau é RETENTÁVEL; a do 1º grau é definitiva', function () {
    // Medido em 2026-09-21: o mesmo alvo, com os mesmos params e no mesmo minuto, emitiu em 2 de 3
    // tentativas no tipo 1 — a falha volta em ~10 s e o sucesso leva 17-30 s, ou seja o tribunal
    // desiste da busca. Como a origem é gratuita, `retry` custa só latência e o `retentarFontes`
    // do job absorve. No 1º grau a recusa é ESTÁVEL por nome (um CNPJ recusado nos 12 ao longo de
    // dias), então lá retentar só chegaria no mesmo lugar mais devagar.
    Http::fake([
        // ⚠️ O formulário, não a página de sucesso: `gerado.html` leva o `mostraAlvara(...)` e o
        // fluxo desceria pelo caminho do PDF em vez de chegar na recusa.
        'www.tjrs.jus.br/proc/alvara/' => Http::response('<form id="alvara" action="gera_alvara.php"></form>'),
        'www.tjrs.jus.br/proc/alvara/gera_alvara.php' => Http::response(fixtureTjrs('recusa.html')),
    ]);

    $provider = new TjrsCertidoesProvider;
    $params = ['tipo_pessoa' => 'PF', 'documento' => '08403652178', 'nome' => 'PARTE DE TESTE'];

    foreach (['1', '10'] as $segundoGrau) {
        $r = $provider->consultar('tjrs-certidoes/emitir', $params + ['tipo_documento' => $segundoGrau]);
        expect($r->status)->toBe('retry', "tipo {$segundoGrau}")
            // 🔴 E a origem RESPONDEU: sem isto o breaker leria a recusa como queda e tiraria a
            // fonte da venda para a base inteira — o incidente da CNDT.
            ->and($r->origemRespondeu)->toBeTrue();
    }

    foreach (['0', '2', '3', '7', '9'] as $primeiroGrau) {
        $r = $provider->consultar('tjrs-certidoes/emitir', $params + ['tipo_documento' => $primeiroGrau]);
        expect($r->status)->toBe('fatal', "tipo {$primeiroGrau}")
            ->and($r->origemRespondeu)->toBeTrue();
    }
});

it('lê as três fórmulas de negativa que NÃO são a das nove de 1º grau', function () {
    // 🔴 Texto sintético de propósito: as fórmulas são as dos PDFs reais emitidos em 2026-09-21,
    // mas os documentos de PF trazem RG, CPF, filiação e nascimento de uma pessoa — isso não entra
    // no git como fixture. O que o teste protege é a LEITURA, e ela mora no texto.
    $alvara = new CertidaoTjrsDocumento(
        'ALVARÁ DE FOLHA CORRIDA À vista dos registros … é expedido o presente alvará de folha '
        .'corrida por não constar condenação criminal com trânsito em julgado ou pena ativa contra '
        .'a seguinte parte interessada: PARTE DE TESTE, RG 1234567 / SSP - RS, CPF 08403652178.'
    );
    $criminal = new CertidaoTjrsDocumento(
        'CERTIDÃO JUDICIAL CRIMINAL NEGATIVA … é expedida a presente certidão por não constar '
        .'condenação criminal com trânsito em julgado contra a seguinte parte interessada: PARTE '
        .'DE TESTE, RG 1234567 / SSP - RS.'
    );
    $lc135 = new CertidaoTjrsDocumento(
        'CERTIDÃO JUDICIAL DE DISTRIBUIÇÃO CÍVEL DE 2º GRAU … certifico que não foram localizados '
        .'feitos cíveisrelativamente à parte: PARTE DE TESTE, filho(a) de MAE DE TESTE, nascido(a) '
        .'em 14/03/1980, RG 123456714 de março de 2026, às 10:00:00'
    );

    expect($alvara->nadaConsta())->toBeTrue()
        ->and($criminal->nadaConsta())->toBeTrue()
        ->and($lc135->nadaConsta())->toBeTrue();

    // 🔴 A natureza do alvará CONTÉM a da criminal: só o "ou pena ativa" separa os dois.
    expect($alvara->natureza())->toBe('condenação criminal com trânsito em julgado ou pena ativa')
        ->and($criminal->natureza())->toBe('condenação criminal com trânsito em julgado')
        // E a colagem do gerador não pode vazar para a natureza dos de 2º grau.
        ->and($lc135->natureza())->toBe('feitos cíveis');
});

it('descola a data do RG nos documentos de 2º grau, que a imprimem colada', function () {
    // "RG 123456714 de março de 2026" é o RG 1234567 seguido do dia 14. Sem descolar, a
    // conferência compararia o RG enviado com um número que não existe.
    $doc = new CertidaoTjrsDocumento(
        'certifico que não foram localizados feitos criminais relativamente à parte: PARTE DE '
        .'TESTE, nascido(a) em 14/03/1980, RG 123456714 de março de 2026, às 10:00:00'
    );

    expect($doc->rg())->toBe('1234567');

    // No 1º grau o RG vem seguido do órgão, e ali não há o que descolar.
    expect((new CertidaoTjrsDocumento('… PARTE DE TESTE, RG 1234567 / SSP - RS, CPF 08403652178.'))->rg())
        ->toBe('1234567');
});

it('a orfanológica não fala em "distribuição", e mesmo assim declara a natureza', function () {
    // 🔴 O corpo dela diz "por não constar feito orfanológico em tramitação" — é o único dos 12
    // documentos sem a palavra "distribuição", e foi ele que obrigou o fallback de `natureza()`.
    $doc = CertidaoTjrsDocumento::de(fixtureTjrs('orfanologica_negativa.pdf'));

    expect($doc->natureza())->toContain('orfanológico')
        ->and($doc->nadaConsta())->toBeTrue();

    // E o fallback NÃO pode ter mudado o que a cível devolve: ela continua sem o "distribuição de".
    expect(CertidaoTjrsDocumento::de(fixtureTjrs('civel_negativa.pdf'))->natureza())
        ->toBe('ação cível');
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
