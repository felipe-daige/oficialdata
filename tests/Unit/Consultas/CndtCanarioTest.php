<?php

use App\Notifications\RpaCanarioQuebrouAdmin;
use App\Services\Consultas\Cndt\CndtOrigem;
use App\Services\Rpa\EstadoLeitura;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * O canário da CNDT sabendo separar ACESSO de FORMA.
 *
 * 🔴 A confusão custou dois dias de alarme falso (2026-09-06/07): um timeout do proxy virava
 * `FORMA_INESPERADA`, o disjuntor abria na PRIMEIRA — tirando a fonte do catálogo por 10 min a cada
 * corrida azarada, de 10 em 10 min — e o e-mail afirmava ao operador que "a forma do portal mudou",
 * mandando caçar diff num portal que ninguém tinha tocado. As duas causas pedem ações opostas:
 * forma alterada é código nosso; acesso caído é conectividade e IP de saída.
 */
beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'rpa.cndt.tentativas_transporte' => 3,
        'rpa.cndt.via_proxy_residencial' => false,
    ]);
});

/** A origem inteira de pé: landing com o link, formulário com os 4 campos, desafio com JPEG. */
function origemCndtDePe(string $url): mixed
{
    return Http::response(match (parse_url($url, PHP_URL_PATH)) {
        '/gerarCertidao' => '<input id="cpfCnpj"><input id="captcha-resposta">'
            .'<input id="captcha-token"><button id="botao-emitir">',
        '/api/captcha' => ['token' => 'tok', 'imagem' => base64_encode("\xFF\xD8\xFFjpeg")],
        default => '<a href="/gerarCertidao">Emitir certidão</a>',
    });
}

function caminhoCndt(mixed $request): string
{
    return (string) parse_url($request->url(), PHP_URL_PATH);
}

it('o transporte cai numa volta e o canário passa na seguinte, sem acusar quebra', function (string $caminho) {
    $caiu = false;
    Http::fake(function ($request) use ($caminho, &$caiu) {
        if (caminhoCndt($request) === $caminho && ! $caiu) {
            $caiu = true;
            throw new ConnectionException('504 do proxy');
        }

        return origemCndtDePe($request->url());
    });

    $resultado = (new CndtOrigem)->canario();

    expect($resultado['estado'])->toBe(EstadoLeitura::SUCESSO->value)
        ->and($resultado['quebradas'])->toBe([]);
})->with(['/', '/gerarCertidao', '/api/captcha']);

it('HTTP de erro na origem é ORIGEM_INDISPONIVEL, e não quebra de forma', function (string $caminho) {
    Http::fake(fn ($request) => caminhoCndt($request) === $caminho
        ? Http::response('indisponível', 503)
        : origemCndtDePe($request->url()));

    $resultado = (new CndtOrigem)->canario();

    expect($resultado['estado'])->toBe(EstadoLeitura::FALHA->value)
        ->and($resultado['codigo'])->toBe('ORIGEM_INDISPONIVEL')
        ->and($resultado['http'])->toBe(503)
        // Nenhuma checagem é dada como reprovada: o que não respondeu não tem forma a conferir.
        ->and($resultado['quebradas'])->toBe([]);
})->with(['/', '/gerarCertidao', '/api/captcha']);

it('transporte que cai em TODAS as voltas é ORIGEM_INALCANCAVEL, sem reprovar api.captcha', function () {
    $voltas = 0;
    Http::fake(function ($request) use (&$voltas) {
        if (caminhoCndt($request) === '/api/captcha') {
            $voltas++;
            throw new ConnectionException('proxy fora');
        }

        return origemCndtDePe($request->url());
    });

    $resultado = (new CndtOrigem)->canario();

    expect($resultado['codigo'])->toBe('ORIGEM_INALCANCAVEL')
        ->and($voltas)->toBe(3)
        ->and($resultado['quebradas'])->toBe([]);
});

it('continua acusando FORMA_INESPERADA quando a origem responde 200 e o contrato mudou', function (string $caminho) {
    Http::fake(fn ($request) => caminhoCndt($request) === $caminho
        ? Http::response('a origem respondeu, mas sem o que o fluxo depende')
        : origemCndtDePe($request->url()));

    $resultado = (new CndtOrigem)->canario();

    expect($resultado['codigo'])->toBe('FORMA_INESPERADA')
        ->and($resultado['quebradas'])->not->toBe([]);
})->with(['/', '/gerarCertidao', '/api/captcha']);

it('o desafio classifica HTTP de erro como ORIGEM_INDISPONIVEL — o TST nunca declarou manutenção', function () {
    Http::fake(['*' => Http::response('', 502)]);

    expect((new CndtOrigem)->desafio())
        ->codigo->toBe('ORIGEM_INDISPONIVEL')
        ->http->toBe(502);
});

it('sem saída residencial o GET não repete: seria bater três vezes no tribunal pela mesma resposta', function () {
    Http::fake(['*' => Http::response('', 503)]);

    (new CndtOrigem)->desafio();

    Http::assertSentCount(1);
});

it('com saída residencial o GET repete trocando de nó — 504 do proxy é do NÓ, não da origem', function () {
    config([
        'rpa.cndt.via_proxy_residencial' => true,
        'rpa.proxy_residencial' => [
            'ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321,
            'usuario' => 'usuario', 'senha' => 'segredo', 'tipo' => 'http',
            'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
        ],
    ]);

    Http::fake(['*' => Http::sequence()
        ->push('', 504)
        ->push(['token' => 'tok', 'imagem' => 'jpeg'], 200)]);

    expect((new CndtOrigem)->desafio()['estado'])->toBe(EstadoLeitura::SUCESSO->value);

    Http::assertSentCount(2);
});

it('a EMISSÃO nunca repete — POST que pode ter emitido não se repete às cegas', function (bool $transporte) {
    config(['rpa.cndt.via_proxy_residencial' => true]);

    $voltas = 0;
    Http::fake(function () use (&$voltas, $transporte) {
        $voltas++;

        if ($transporte) {
            throw new ConnectionException('caiu');
        }

        return Http::response('', 503);
    });

    expect((new CndtOrigem)->emitir('19131243000197', 'tok', 'abc')['estado'])
        ->toBe(EstadoLeitura::FALHA->value)
        ->and($voltas)->toBe(1);
})->with([true, false]);

/**
 * O e-mail é o documento com a CAUSA e o passo a passo. Mandar a causa errada custa a manhã de
 * quem lê — e foi exatamente o que chegou ao operador enquanto o portal estava intacto.
 */
it('o aviso de acesso não afirma que a forma mudou nem manda mexer em seletor', function (string $codigo, string $acao) {
    $aviso = new RpaCanarioQuebrouAdmin('CNDT / TST', $codigo, [], '?');

    $email = implode(' ', array_map(fn ($l) => (string) $l, $aviso->toMail(new stdClass)->introLines));
    $telegram = (string) $aviso->toTelegram(new stdClass);

    foreach ([$email, $telegram] as $texto) {
        expect($texto)->toContain('não respondeu')
            ->and($texto)->not->toContain('forma** do portal mudou')
            ->and($texto)->not->toContain('forma do portal mudou')
            ->and($texto)->not->toContain('seletores.json')
            // 🔴 A ação é POR CAUSA, e não uma só para o ramo inteiro: manutenção DECLARADA se lê
            // no aviso do órgão; portal mudo se mede na conexão. O texto único mandava procurar
            // aviso de manutenção diante de um simples TIMEOUT.
            ->and($texto)->toContain($acao);
    }

    expect($aviso->toMail(new stdClass)->subject)->toContain('não respondeu');
})->with([
    ['ORIGEM_INALCANCAVEL', 'por qual IP estamos saindo'],
    ['ORIGEM_INDISPONIVEL', 'por qual IP estamos saindo'],
    ['TIMEOUT', 'por qual IP estamos saindo'],
    ['FONTE_EM_MANUTENCAO', 'declarou manutenção'],
]);

it('forma alterada na CNDT aponta o contrato HTTP, não o seletores.json que ela não tem mais', function () {
    $aviso = new RpaCanarioQuebrouAdmin('CNDT / TST', 'FORMA_INESPERADA', ['api.captcha'], '?');

    $email = implode(' ', array_map(fn ($l) => (string) $l, $aviso->toMail(new stdClass)->introLines));

    expect($email)->toContain('CndtOrigem.php')
        ->and($email)->not->toContain('seletores.json')
        ->and((string) $aviso->toTelegram(new stdClass))->toContain('CndtOrigem.php');
});

it('forma alterada no ONR continua mandando corrigir o seletores.json', function () {
    $aviso = new RpaCanarioQuebrouAdmin('ONR / RI Digital', 'FORMA_INESPERADA', ['seletor.login.senha'], '2026-08-18.1');

    $email = implode(' ', array_map(fn ($l) => (string) $l, $aviso->toMail(new stdClass)->introLines));

    expect($email)->toContain('seletores.json')
        ->and($email)->not->toContain('CndtOrigem.php');
});

it('código que não é captcha, acesso nem forma não inventa diagnóstico', function () {
    $aviso = new RpaCanarioQuebrouAdmin('CNDT / TST', 'DESCONHECIDO', [], '?');

    $email = implode(' ', array_map(fn ($l) => (string) $l, $aviso->toMail(new stdClass)->introLines));

    expect($email)->toContain('Conferir o código')
        ->and($email)->not->toContain('forma do portal mudou')
        ->and($email)->not->toContain('não respondeu');
});

/**
 * 🔴 A terceira causa. A §4.6 separou ACESSO de FORMA porque pediam ações opostas; o `402` do nosso
 * próprio proxy é uma TERCEIRA, e enquanto ela se disfarçava de `ORIGEM_INALCANCAVEL` o operador
 * era mandado conferir um TST intacto. Em 2026-09-18 foram 19 h assim, 113 aberturas do disjuntor.
 */
function proxySemSaldo(): never
{
    throw new Illuminate\Http\Client\RequestException(
        new Illuminate\Http\Client\Response(
            new GuzzleHttp\Psr7\Response(402, ['X-Response-Origin' => 'proxy-server'])
        )
    );
}

it('a recusa do proprio proxy vira EGRESSO_SEM_SALDO, nao ORIGEM_INALCANCAVEL', function () {
    config(['rpa.cndt.via_proxy_residencial' => true]);
    Http::fake(fn () => proxySemSaldo());

    $desafio = (new CndtOrigem)->desafio();

    expect($desafio['estado'])->toBe(EstadoLeitura::FALHA->value)
        ->and($desafio['codigo'])->toBe('EGRESSO_SEM_SALDO');
});

it('o canario tambem acusa a recusa do proxy em vez de culpar a origem', function () {
    config(['rpa.cndt.via_proxy_residencial' => true]);
    Http::fake(fn () => proxySemSaldo());

    $resultado = (new CndtOrigem)->canario();

    expect($resultado['codigo'])->toBe('EGRESSO_SEM_SALDO')
        ->and($resultado['quebradas'])->toBe([]);
});

/**
 * 🔴 A corrida deixou de ser grátis em 2026-09-06 e ninguém revisitou a premissa. O comentário que
 * justificava `everyTenMinutes` em `routes/console.php` dizia "corrida grátis — não faz login, não
 * emite, não gasta solve": verdade em OCR e emissão, falsa em BANDA desde que a saída virou o
 * proxy pago.
 *
 * 🔴 **E o que pesa é o DESAFIO, não as páginas** — medido em 2026-09-19, contra a intuição:
 * `/` = 1,7 KB, `/gerarCertidao` = 4,2 KB, `/api/captcha` = **460 KB**, dos quais 452 KB são um
 * `audio` (WAV de acessibilidade) que nunca lemos. 98,5% de cada corrida era isso.
 *
 * Por isso o corte é este: a LANDING prova a origem viva por 1,7 KB e roda sempre; o desafio prova
 * o CONTRATO (token + imagem + JPEG), é conferência de forma e ganha cadência própria.
 */
it('a corrida de vivacidade baixa so a landing, nao o desafio', function () {
    $caminhos = [];
    Http::fake(function ($request) use (&$caminhos) {
        $caminhos[] = caminhoCndt($request);

        return origemCndtDePe($request->url());
    });

    $resultado = (new CndtOrigem)->canario(conferirForma: false);

    expect($caminhos)->toBe(['/'])
        ->and($resultado['estado'])->toBe(EstadoLeitura::SUCESSO->value);
});

it('a corrida completa continua conferindo a forma das duas paginas', function () {
    $caminhos = [];
    Http::fake(function ($request) use (&$caminhos) {
        $caminhos[] = caminhoCndt($request);

        return origemCndtDePe($request->url());
    });

    (new CndtOrigem)->canario();

    expect($caminhos)->toBe(['/', '/gerarCertidao', '/api/captcha']);
});
