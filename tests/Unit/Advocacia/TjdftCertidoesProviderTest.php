<?php

use App\Services\Consultas\Providers\TjdftCertidoesProvider;
use Illuminate\Support\Facades\Http;

/**
 * A API pública do NUCER/TJDFT, medida ao vivo em 2026-09-15.
 *
 * O contrato que estes testes travam saiu do bundle da SPA e foi confirmado por seis emissões
 * reais e gratuitas: `GET /api/ext/pessoas/{doc}` identifica o alvo na Receita, `POST
 * /api/ext/solicitacoes` emite, e a URL do PDF é presignada com 900 s de vida.
 * Ver `docs/verticais/advocacia/certidoes-distribuicao-nacional.md` §7 e a memory
 * [[project-tjdft-nucer-api-publica]].
 */
beforeEach(function () {
    config()->set('consultas.providers.tjdft_certidoes', [
        'url' => 'https://cnc-api.tjdft.jus.br',
        'timeout' => 30,
        'pausa_ms' => 0,
        'captcha_segundos' => 10,
    ]);
    // 🔴 URL sem stub iria à origem de verdade: o ALTCHA (22/12/2026) acrescentou uma chamada ao passo 1.
    Http::preventStrayRequests();
    // Registrado primeiro, vale para todo teste do arquivo (stub anterior que casa não é revogado).
    Http::fake(['cnc-api.tjdft.jus.br/api/ext/captcha/desafio' => Http::response(desafioTjdft(), 200)]);
});

/**
 * Desafio ALTCHA no formato medido em 22/12/2026, com custo 1 para o teste não gastar CPU: a chave
 * derivada do `$contador` dá o prefixo, então a solução é ele.
 */
function desafioTjdft(int $contador = 3, string $algoritmo = 'PBKDF2/SHA-256'): array
{
    $nonce = '6cd28723a7e4d3e5aca4a5e5ed0c2ce8';
    $sal = '8e50c61b6e26f0e8f7ae64b22bbf689f';
    $chave = bin2hex(openssl_pbkdf2(hex2bin($nonce).pack('N', $contador), hex2bin($sal), 32, 1, 'sha256'));

    return ['parameters' => ['algorithm' => $algoritmo, 'cost' => 1, 'expiresAt' => time() + 300, 'keyLength' => 32,
        'keyPrefix' => substr($chave, 0, 16), 'nonce' => $nonce, 'salt' => $sal], 'signature' => 'assinatura-da-origem'];
}

function paramsTjdft(array $extra = []): array
{
    // ⚠️ `$extra` PRIMEIRO: o `+` não sobrescreve chave existente — [[feedback-array-mais-nao-sobrescreve]].
    return $extra + ['tipo_certidao' => 'CIVEL', 'documento' => '63112970000107'];
}

function pdfRealTjdft(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Tjdft/civel_negativa.pdf'));
}

/** As 3 respostas do caminho feliz, na ordem em que a origem as devolve. */
function fakeTjdftOk(array $certidao = [], bool $existente = false): void
{
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response([
            'nome_receita' => 'F. D. D. SERVICOS LTDA',
            'tipo_pessoa' => 'JURIDICA',
            'cpf_cnpj' => '63112970000107',
            'situacao' => null,
        ], 200),
        'cnc-api.tjdft.jus.br/api/ext/solicitacoes*' => Http::response([
            'certidao_existente' => $existente,
            'certidao' => $certidao + [
                'id' => 19355066,
                'data_solicitacao' => '2026-09-15T00:36:38.464-03:00',
                'data_validade' => '2026-10-15',
                'data_emissao' => '2026-09-15T00:36:38.471-03:00',
                'tipo_certidao' => 'CIVEL',
                'status' => 'finalizada',
                'url_certidao' => 'https://certidoes.tjdft.jus.br/certidoes/2026/c7/33/abc?X-Amz-Expires=900',
            ],
        ], 200),
        'certidoes.tjdft.jus.br/*' => Http::response(pdfRealTjdft(), 200),
    ]);
}

it('emite em três chamadas e devolve o veredito lido do PDF', function () {
    fakeTjdftOk();

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());
    $dados = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($dados['veredito'])->toBe('NEGATIVA')
        ->and($dados['nada_consta'])->toBeTrue()
        ->and($dados['certidao_codigo'])->toBe('2026.CTD.DUAZ.BVT5.KGZW.NEZX.QQVJ')
        ->and($dados['validade_dias'])->toBe(30)
        ->and($dados['documento_consultado'])->toBe('63112970000107')
        ->and($dados['nome_origem'])->toBe('F. D. D. SERVICOS LTDA')
        // A origem serve o PDF por link efêmero: os bytes vêm junto, não a URL.
        ->and(base64_decode($dados['comprovante_bytes_base64']))->toStartWith('%PDF');
});

it('🔴 nunca cobra do provedor: a origem é gratuita', function () {
    fakeTjdftOk();

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->foiFaturada())->toBeFalse();
});

it('🔴 manda o nome que a ORIGEM resolveu, não o do nosso cadastro', function () {
    fakeTjdftOk();

    (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    Http::assertSent(function ($req) {
        return str_contains($req->url(), '/api/ext/solicitacoes')
            && $req['nome'] === 'F. D. D. SERVICOS LTDA'
            && $req['cpf_cnpj'] === '63112970000107'
            && $req['tipo_certidao'] === 'CIVEL';
    });
});

it('🔴 CNPJ que a Receita não identifica é barrado ANTES da emissão, sem cobrar', function () {
    // Medido: `99999999000191` devolve `500` + `ErroNaConsultaReceita`. É o oposto do TJRS, onde o
    // inexistente RECEBEU certidão negativa — aqui não há como fabricar um "nada consta".
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response([
            'mensagem' => 'Ocorreu um erro ao recuperar os dados do solicitante',
            'erro' => 'ErroNaConsultaReceita',
        ], 500),
    ]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft(['documento' => '99999999000191']));

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('NÃO significa que não existam processos')
        // A origem FALOU: não vota no breaker — cicatriz da CNDT (2026-09-14).
        ->and($r->origemRespondeu)->toBeTrue();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/api/ext/solicitacoes'));
});

it('🔴 pedido que cai em análise do NUCER não vira veredito nem cobrança', function () {
    fakeTjdftOk(['status' => 'aberta', 'url_certidao' => null]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('NUCER')
        ->and($r->mensagem)->toContain('NÃO é um veredito')
        ->and($r->mensagem)->toContain('Nada foi cobrado')
        ->and($r->origemRespondeu)->toBeTrue();
});

it('pedido já em análise para aquele documento tem o mesmo desfecho', function () {
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['nome_receita' => 'X', 'cpf_cnpj' => '63112970000107'], 200),
        'cnc-api.tjdft.jus.br/api/ext/solicitacoes*' => Http::response(['erro' => 'JaExisteSolicitacaoEmAnaliseError'], 422),
    ]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('NÃO é um veredito');
});

it('marca reaproveitada quando o tribunal devolve certidão vigente já emitida', function () {
    // O acervo é COMPARTILHADO: medido no BRB, cuja cível veio emitida 4 dias antes por terceiro.
    fakeTjdftOk(existente: true);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->raw['data'][0]['reaproveitada'])->toBeTrue();
});

it('origem fora do ar é retry, não fatal — nada a estornar e nada a afirmar', function () {
    Http::fake(['cnc-api.tjdft.jus.br/*' => Http::response('', 503)]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->status)->toBe('retry')
        // 🔴 `503` não é resposta da origem: é justamente a queda que o breaker precisa enxergar.
        ->and($r->origemRespondeu)->toBeNull();
});

it('download que não devolve PDF é retry — a certidão existe no tribunal', function () {
    // Sem `fakeTjdftOk()` aqui: um `Http::fake` posterior NÃO revoga o stub anterior que já casa
    // a URL, e o PDF real continuaria sendo servido.
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['nome_receita' => 'X', 'cpf_cnpj' => '63112970000107'], 200),
        'cnc-api.tjdft.jus.br/api/ext/solicitacoes*' => Http::response([
            'certidao_existente' => false,
            'certidao' => ['id' => 1, 'status' => 'finalizada', 'url_certidao' => 'https://certidoes.tjdft.jus.br/x'],
        ], 200),
        'certidoes.tjdft.jus.br/*' => Http::response('<html>erro</html>', 200),
    ]);

    expect((new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft())->status)->toBe('retry');
});

it('situação desconhecida não entrega documento nem cobra', function () {
    fakeTjdftOk(['status' => 'rejeitada', 'url_certidao' => null]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->status)->toBe('fatal')->and($r->mensagem)->toContain('rejeitada');
});

it('slug desconhecido é fatal, sem tocar na origem', function () {
    Http::fake();

    expect((new TjdftCertidoesProvider)->consultar('outro/slug', paramsTjdft())->status)->toBe('fatal');

    Http::assertNothingSent();
});

// ── CPF (só a cível): provado em 22/12/2026 com o CPF do dono ─────────────────────────────────

function paramsTjdftPf(array $extra = []): array
{
    return $extra + ['tipo_certidao' => 'CIVEL', 'documento' => '08403652178', 'nome' => 'Felipe Dévecchi  de Tal'];
}

it('CNPJ segue com `?nome=` vazio no passo 1, como a SPA manda', function () {
    fakeTjdftOk();

    (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    Http::assertSent(fn ($req) => str_contains($req->url(), '/api/ext/pessoas/63112970000107')
        && str_ends_with($req->url(), '?nome='));
});

it('CPF manda o nome informado, em maiúsculas e sem acento, para a origem conferir', function () {
    fakeTjdftOk();

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdftPf());

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['documento_consultado'])->toBe('08403652178');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/api/ext/pessoas/08403652178?nome=FELIPE%20DEVECCHI%20DE%20TAL'));
});

it('CPF: no pedido vai o nome que a origem devolveu; sem ele, o que ela acabou de conferir', function () {
    // Com `nome_receita` (o fake devolve um): vai o da origem, como no CNPJ.
    fakeTjdftOk();
    (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdftPf());
    Http::assertSent(fn ($req) => str_contains($req->url(), '/api/ext/solicitacoes') && $req['nome'] === 'F. D. D. SERVICOS LTDA'
        && $req['cpf_cnpj'] === '08403652178');
});

it('CPF cujo passo 1 não devolve o nome (ou o mascara) pede com o nome conferido', function (?string $nomeReceita) {
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['nome_receita' => $nomeReceita, 'tipo_pessoa' => 'FISICA', 'cpf_cnpj' => '08403652178'], 200),
        'cnc-api.tjdft.jus.br/api/ext/solicitacoes*' => Http::response([
            'certidao_existente' => false,
            'certidao' => ['id' => 1, 'status' => 'finalizada', 'url_certidao' => 'https://certidoes.tjdft.jus.br/x'],
        ], 200),
        'certidoes.tjdft.jus.br/*' => Http::response(pdfRealTjdft(), 200),
    ]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdftPf());

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['nome_origem'])->toBe('FELIPE DEVECCHI DE TAL');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/api/ext/solicitacoes') && $req['nome'] === 'FELIPE DEVECCHI DE TAL');
})->with([null, 'F***** D******']);

it('CPF sem nome é recusado sem tocar na origem e sem cobrar', function () {
    Http::fake();

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdftPf(['nome' => '   ']));

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('sem o nome')
        ->and($r->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('CPF com recusa nomeada pela origem no passo 1 é fatal, não retry: repetir daria o mesmo nome', function () {
    // O nome do erro de "primeiro nome não confere" ainda não foi medido: qualquer recusa NOMEADA
    // da origem (4xx, ou 500 com `erro`) para CPF fecha sem cobrar e pede para conferir o nome.
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['erro' => 'NomeNaoConfere', 'mensagem' => 'x'], 422),
    ]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdftPf());

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('não confirmou o nome')
        ->and($r->mensagem)->toContain('Nada foi cobrado')
        ->and($r->origemRespondeu)->toBeTrue();
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/api/ext/solicitacoes'));
});

it('a mesma recusa nomeada no CNPJ continua retry (contrato PJ inalterado)', function () {
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['erro' => 'NomeNaoConfere'], 422),
    ]);

    expect((new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft())->status)->toBe('retry');
});

it('CPF que a Receita do tribunal não identifica menciona o nome informado', function () {
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['erro' => 'ErroNaConsultaReceita'], 500),
    ]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdftPf());

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('com o nome informado')
        ->and($r->mensagem)->toContain('NÃO significa que não existam processos');
});

// ── ALTCHA no passo 1 (22/12/2026): sem ele a origem responde `400 CaptchaInvalido` ─────────────

it('resolve o desafio ALTCHA como o worker da SPA: nonce + contador uint32, PBKDF2 e prefixo da chave', function () {
    $desafio = desafioTjdft(5);
    $solucao = TjdftCertidoesProvider::resolverDesafioAltcha($desafio, 5);

    expect($solucao['counter'])->toBe(5)
        ->and($solucao['derivedKey'])->toStartWith($desafio['parameters']['keyPrefix'])
        ->and(strlen($solucao['derivedKey']))->toBe(64)
        // Algoritmo fora da lista da SPA, ou parâmetro que não é hex: não tenta.
        ->and(TjdftCertidoesProvider::resolverDesafioAltcha(desafioTjdft(5, 'SHA-256'), 5))->toBeNull()
        ->and(TjdftCertidoesProvider::resolverDesafioAltcha(['parameters' => ['algorithm' => 'PBKDF2/SHA-256', 'cost' => 1, 'keyPrefix' => 'zz', 'nonce' => 'aa', 'salt' => 'bb']], 5))->toBeNull();
});

it('o passo 1 leva a solução no header X-Altcha, com o desafio como a origem mandou', function () {
    fakeTjdftOk();

    expect((new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft())->status)->toBe('sucesso');

    Http::assertSent(function ($req) {
        if (! str_contains($req->url(), '/api/ext/pessoas/')) {
            return false;
        }
        $altcha = json_decode(base64_decode($req->header('X-Altcha')[0] ?? ''), true);

        return $altcha['challenge']['signature'] === 'assinatura-da-origem'
            && $altcha['challenge']['parameters']['nonce'] === '6cd28723a7e4d3e5aca4a5e5ed0c2ce8'
            && $altcha['solution']['counter'] === 3
            && str_starts_with($altcha['solution']['derivedKey'], $altcha['challenge']['parameters']['keyPrefix']);
    });
    // O POST de emissão não pede a verificação (a SPA só a põe no passo 1).
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/api/ext/solicitacoes') && $req->hasHeader('X-Altcha'));
});

it('verificação recusada é retry, nunca "confira o nome", e não chega à emissão', function () {
    // A prova real de 22/12/2026 caiu aqui antes do ALTCHA: a recusa virava "nome não confere".
    Http::fake([
        'cnc-api.tjdft.jus.br/api/ext/pessoas/*' => Http::response(['mensagem' => 'Verificação de segurança inválida ou expirada. Tente novamente.', 'erro' => 'CaptchaInvalido'], 400),
    ]);

    foreach ([paramsTjdftPf(), paramsTjdft()] as $params) {
        $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', $params);
        expect($r->status)->toBe('retry')
            ->and($r->mensagem)->toContain('verificação de segurança')
            ->and($r->mensagem)->not->toContain('nome');
    }
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/api/ext/solicitacoes'));
});

it('sem desafio da origem não chama o passo 1: retry sem cobrar', function () {
    config()->set('consultas.providers.tjdft_certidoes.url', 'https://cnc-api.exemplo.test');
    Http::fake(['cnc-api.exemplo.test/api/ext/captcha/desafio' => Http::response('', 503), 'cnc-api.exemplo.test/*' => Http::response([], 200)]);

    $r = (new TjdftCertidoesProvider)->consultar('tjdft-certidoes/emitir', paramsTjdft());

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse();
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/api/ext/pessoas/'));
});
