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
    ]);
});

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
