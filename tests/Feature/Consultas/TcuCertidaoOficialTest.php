<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\TcuCertidoesProvider;
use App\Services\Consultas\Tcu\AltchaPow;
use Illuminate\Support\Facades\Http;

/**
 * O DOCUMENTO OFICIAL das 3 fontes do TCU no caminho nativo (2026-09-05).
 *
 * Antes disto o caminho nativo entregava o veredito certo e um comprovante autorado por nós,
 * enquanto a revenda InfoSimples entregava a peça do próprio órgão — quem paga certidão quer o
 * código de controle conferível em `certidoes.apps.tcu.gov.br`.
 *
 * A regra dura que estes testes protegem: **a emissão nunca desmente o veredito**. Captcha que não
 * fecha, portal fora do ar ou download quebrado devolvem `sucesso` sem PDF (o job cai no
 * comprovante sintético), jamais `retry`/`fatal` — a consulta já foi respondida.
 */
const TCU_BASE_CERT = 'https://certidoes-apf.apps.tcu.gov.br/api/rest/publico/certidoes';
const TCU_BASE_CNI = 'https://certidoes.apps.tcu.gov.br/api/publico';

beforeEach(function () {
    config([
        'consultas.providers.tcu_certidoes.base_url_certidoes' => TCU_BASE_CERT,
        'consultas.providers.tcu_certidoes.base_url_cni' => TCU_BASE_CNI,
        'consultas.providers.tcu_certidoes.timeout' => 30,
        'consultas.providers.tcu_certidoes.emitir_certidao' => true,
        'consultas.providers.tcu_certidoes.pow_teto_segundos' => 10,
    ]);
});

/**
 * Desafio Altcha resolvível de graça: `cost = 1` e o segredo no contador 0, para o teste medir o
 * CONTRATO (forma do payload, ordem das chamadas) e não a força bruta.
 */
function desafioAltcha(int $segredo = 0, int $custo = 1, ?int $expiraEm = null): array
{
    $nonce = str_repeat('ab', 16);
    $salt = str_repeat('cd', 16);
    $chave = hash_pbkdf2('sha256', hex2bin($nonce).pack('N', $segredo), hex2bin($salt), $custo, 32, true);

    return [
        'parameters' => [
            'algorithm' => 'PBKDF2/SHA-256',
            'nonce' => $nonce,
            'salt' => $salt,
            'cost' => $custo,
            'keyLength' => 32,
            'keyPrefix' => substr(bin2hex($chave), 0, 32),
            'keySignature' => str_repeat('0', 64),
            'expiresAt' => $expiraEm ?? (time() + 600),
            'data' => ['internalKey' => 'x'],
        ],
        'signature' => 'assinatura-da-origem',
    ];
}

function certidaoEmitida(string $codigo = 'AOXW20260905012500', string $modelo = 'NEGATIVA'): array
{
    return ['dadosCertidao' => [
        'codigoControle' => $codigo,
        'nome' => 'F. D. D. SERVICOS LTDA',
        'dataEmissao' => '05/09/2026',
        'dataValidade' => '05/10/2026',
        'modeloCertidao' => $modelo,
        'seCertidaoNegativa' => $modelo === 'NEGATIVA',
    ]];
}

function consolidadaBruta(): array
{
    return [
        'certidaoPDF' => null,
        'certidoes' => [
            ['emissor' => 'TCU', 'descricao' => 'Licitantes Inidôneos', 'situacao' => 'NADA_CONSTA', 'observacao' => null, 'linkConsultaManual' => 'https://x'],
        ],
        'cnpj' => '63.112.970/0001-07',
        'dataHoraGeracaoInMillis' => 1788582186847,
        'razaoSocial' => 'F. D. D. SERVICOS LTDA',
    ];
}

// ---------------------------------------------------------------------------------------------
// AltchaPow — a prova de trabalho
// ---------------------------------------------------------------------------------------------

it('AltchaPow: acha o contador e devolve o payload no formato que a origem espera', function () {
    $desafio = desafioAltcha(segredo: 3);

    $payload = (new AltchaPow)->resolver($desafio);

    expect($payload)->toBeString();
    $aberto = json_decode((string) base64_decode((string) $payload, true), true);

    expect($aberto['solution']['counter'])->toBe(3);
    // O envelope devolve os parâmetros e a assinatura INTACTOS — é o que a origem confere.
    expect($aberto['challenge']['parameters'])->toBe($desafio['parameters']);
    expect($aberto['challenge']['signature'])->toBe('assinatura-da-origem');
    expect($aberto['solution']['derivedKey'])->toStartWith($desafio['parameters']['keyPrefix']);
});

it('AltchaPow: desafio vencido não gasta CPU', function () {
    expect((new AltchaPow)->resolver(desafioAltcha(expiraEm: time() - 1)))->toBeNull();
});

it('AltchaPow: algoritmo fora do contrato devolve null em vez de chutar', function () {
    $desafio = desafioAltcha();
    $desafio['parameters']['algorithm'] = 'SCRYPT';

    expect((new AltchaPow)->resolver($desafio))->toBeNull();
});

it('AltchaPow: orçamento estourado devolve null — o worker não fica preso', function () {
    // Prefixo que nenhum contador reproduz: o laço só sai pelo teto.
    $desafio = desafioAltcha();
    $desafio['parameters']['keyPrefix'] = str_repeat('f', 32);

    expect((new AltchaPow)->resolver($desafio, tetoSegundos: 1))->toBeNull();
});

// ---------------------------------------------------------------------------------------------
// Consolidada — o PDF vem da MESMA URL, só muda o Accept
// ---------------------------------------------------------------------------------------------

/**
 * Responde pela NEGOCIAÇÃO, não pela ordem: JSON e PDF saem em PARALELO (2026-09-28), e requisição
 * concorrente não tem ordem garantida — um `Http::sequence()` aqui trocaria as respostas em silêncio.
 */
function fakeTcuConsolidadaPorAccept(\Closure|array|string $pdf, int $httpPdf = 200, array|string|null $json = null, int $httpJson = 200): void
{
    Http::fake([TCU_BASE_CERT.'/*' => function ($req) use ($pdf, $httpPdf, $json, $httpJson) {
        if (str_contains((string) ($req->header('Accept')[0] ?? ''), 'application/pdf')) {
            return $pdf instanceof \Closure ? $pdf() : Http::response($pdf, $httpPdf);
        }

        return Http::response($json ?? consolidadaBruta(), $httpJson);
    }]);
}

it('consolidada: o PDF oficial sai da mesma URL com Accept: application/pdf', function () {
    fakeTcuConsolidadaPorAccept('%PDF-1.6 certidao');

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('sucesso');
    expect(base64_decode((string) $r->raw['data'][0]['certidao_pdf_base64'], true))->toBe('%PDF-1.6 certidao');
    expect($r->raw['data'][0]['data_emissao'])->toBe('2026-09-05');

    Http::assertSentCount(2);
    Http::assertSent(fn ($req) => $req->method() === 'GET'
        && str_contains((string) ($req->header('Accept')[0] ?? ''), 'application/pdf'));
});

it('consolidada: PDF que não vem NÃO derruba a consulta', function () {
    fakeTcuConsolidadaPorAccept('página de erro', 500);

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
    expect($r->raw['data'][0]['certidoes'])->toHaveCount(1);
});

it('consolidada: queda de rede SÓ no PDF não derruba a consulta', function () {
    fakeTcuConsolidadaPorAccept(fn () => Http::failedConnection('timeout do PDF'));

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
    expect($r->raw['data'][0]['certidoes'])->toHaveCount(1);
});

it('consolidada: JSON que falha vira retry mesmo com o PDF chegando', function () {
    fakeTcuConsolidadaPorAccept('%PDF-1.6 certidao', 200, 'erro', 503);

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('retry');
    expect($r->billable)->toBeFalse();
});

it('consolidada: com o kill-switch desligado, nem tenta o PDF', function () {
    config(['consultas.providers.tcu_certidoes.emitir_certidao' => false]);
    Http::fake([TCU_BASE_CERT.'/*' => Http::response(consolidadaBruta(), 200)]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/consolidada-pj', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
    Http::assertSentCount(1);
});

// ---------------------------------------------------------------------------------------------
// CNI — captcha, emissão e download
// ---------------------------------------------------------------------------------------------

it('CNI inidôneo PJ: resolve o captcha, emite e baixa o PDF na rota de pessoa jurídica', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inidoneos' => Http::response([], 200),
        TCU_BASE_CNI.'/captcha' => Http::response(desafioAltcha(segredo: 2), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/pessoa-juridica' => Http::response(certidaoEmitida(), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/*' => Http::response('%PDF-1.6 inidoneos', 200),
    ]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '63112970000107', 'tipo_relacao' => 1]);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso');
    expect($d['codigo_controle'])->toBe('AOXW20260905012500');
    expect($d['data_emissao'])->toBe('2026-09-05');
    expect($d['data_validade'])->toBe('2026-10-05');
    expect(base64_decode((string) $d['certidao_pdf_base64'], true))->toBe('%PDF-1.6 inidoneos');

    // O captcha vai no corpo junto do documento, e o download pede `download=true`.
    Http::assertSent(fn ($req) => $req->url() === TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/pessoa-juridica'
        && $req['cnpj'] === '63112970000107'
        && is_string($req['captcha']) && $req['captcha'] !== '');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/certidoes/licitantes-inidoneos/AOXW20260905012500')
        && str_contains($req->url(), 'download=true'));
});

it('CNI inidôneo PF: emite pela rota de pessoa física, com a chave cpf', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inidoneos' => Http::response([], 200),
        TCU_BASE_CNI.'/captcha' => Http::response(desafioAltcha(), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/pessoa-fisica' => Http::response(certidaoEmitida(), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/*' => Http::response('%PDF-1.6', 200),
    ]);

    (new TcuCertidoesProvider)->consultar('tcu/cni', ['cpf' => '35935162172', 'tipo_relacao' => 1]);

    Http::assertSent(fn ($req) => $req->url() === TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/pessoa-fisica'
        && $req['cpf'] === '35935162172');
});

it('CNI inabilitado: a certidão sai da rota própria, sem sufixo de tipo de pessoa', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inabilitados' => Http::response([], 200),
        TCU_BASE_CNI.'/captcha' => Http::response(desafioAltcha(), 200),
        TCU_BASE_CNI.'/certidoes/inabilitados' => Http::response(certidaoEmitida(codigo: 'BWNF1', modelo: 'POSITIVA'), 200),
        TCU_BASE_CNI.'/certidoes/inabilitados/*' => Http::response('%PDF-1.6 inab', 200),
    ]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cpf' => '35935162172', 'tipo_relacao' => 2]);

    expect($r->raw['data'][0]['codigo_controle'])->toBe('BWNF1');
    expect(base64_decode((string) $r->raw['data'][0]['certidao_pdf_base64'], true))->toBe('%PDF-1.6 inab');
});

it('CNI: captcha que não fecha entrega a consulta sem PDF, nunca retry', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inidoneos' => Http::response([], 200),
        TCU_BASE_CNI.'/captcha' => Http::response('sem json', 500),
    ]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '63112970000107', 'tipo_relacao' => 1]);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['conseguiu_emitir_certidao_negativa'])->toBeTrue();
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
    expect($r->raw['data'][0]['codigo_controle'])->toBeNull();
});

it('CNI: emissão recusada (412 do captcha) entrega a consulta sem PDF', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inidoneos' => Http::response([], 200),
        TCU_BASE_CNI.'/captcha' => Http::response(desafioAltcha(), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/pessoa-juridica' => Http::response(
            ['violacoes' => [['codigo' => 'captchaInvalidoException']]], 412,
        ),
    ]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '63112970000107', 'tipo_relacao' => 1]);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
});

it('CNI: certidão emitida mas download quebrado preserva o código de controle', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inidoneos' => Http::response([], 200),
        TCU_BASE_CNI.'/captcha' => Http::response(desafioAltcha(), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/pessoa-juridica' => Http::response(certidaoEmitida(), 200),
        TCU_BASE_CNI.'/certidoes/licitantes-inidoneos/*' => Http::response('<html>erro</html>', 200),
    ]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '63112970000107', 'tipo_relacao' => 1]);

    expect($r->raw['data'][0]['codigo_controle'])->toBe('AOXW20260905012500');
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
});

it('CNI inabilitado com CNPJ: nem gasta a prova de trabalho, porque a rota é de CPF', function () {
    Http::fake([
        TCU_BASE_CNI.'/responsaveis-inabilitados' => Http::response([], 200),
        '*' => Http::response([], 200),
    ]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cni', ['cnpj' => '63112970000107', 'tipo_relacao' => 2]);

    expect($r->status)->toBe('sucesso');
    expect($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
    Http::assertSentCount(1);
});

// ---------------------------------------------------------------------------------------------
// A ponte fonte → job: o PDF precisa chegar como `comprovante_bytes_base64`
// ---------------------------------------------------------------------------------------------

it('as 3 fontes entregam o PDF na chave que o ProcessarConsultaJob arquiva', function () {
    $registry = app(FonteRegistry::class);

    $tcu = $registry->get('certidao_tcu')->normalizar([
        'data' => [['certidoes' => [['emissor' => 'TCU', 'descricao' => 'x', 'resultado_consulta' => 'NADA CONSTA']], 'certidao_pdf_base64' => 'UERG']],
    ], 'sucesso');
    expect($tcu['certidao_tcu']['comprovante_bytes_base64'])->toBe('UERG');

    foreach (['tcu_cni_inidoneo', 'tcu_cni_inabilitado'] as $chave) {
        $bloco = $registry->get($chave)->normalizar([
            'data' => [['processos' => [], 'conseguiu_emitir_certidao_negativa' => true, 'certidao_pdf_base64' => 'UERG', 'codigo_controle' => 'ABC1', 'data_validade' => '2026-10-05']],
        ], 'sucesso');

        expect($bloco[$chave]['comprovante_bytes_base64'])->toBe('UERG');
        expect($bloco[$chave]['certidao_codigo'])->toBe('ABC1');
        expect($bloco[$chave]['data_validade'])->toBe('2026-10-05');
    }
});
