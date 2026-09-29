<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TcuCnpFonte;
use App\Services\Consultas\Providers\TcuCertidoesProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * `tcu_cnp` — Certidão de Processos do TCU pelo portal público (2026-09-29), no lugar da revenda
 * InfoSimples (`tcu/cnp`, R$ 0,19–0,24).
 *
 * Diferente do CNI, aqui NÃO existe endpoint de "responsáveis" que decida o veredito antes: a
 * própria emissão é o veredito (`modeloCertidao`). Por isso emissão que falha é `retry` sem
 * cobrança — nunca `sucesso` sem certidão.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

const TCU_CNP_BASE = 'https://certidoes.apps.tcu.gov.br/api/publico';

beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.providers.tcu_certidoes.base_url_cni' => TCU_CNP_BASE,
        'consultas.providers.tcu_certidoes.timeout' => 30,
        'consultas.providers.tcu_certidoes.pow_teto_segundos' => 10,
        'consultas.tcu_cnp_provider' => 'tcu_certidoes',
    ]);
});

/** Desafio Altcha resolvível de graça (`cost = 1`, segredo no contador 0). */
function desafioAltchaCnp(): array
{
    $nonce = str_repeat('ab', 16);
    $salt = str_repeat('cd', 16);
    $chave = hash_pbkdf2('sha256', hex2bin($nonce).pack('N', 0), hex2bin($salt), 1, 32, true);

    return [
        'parameters' => [
            'algorithm' => 'PBKDF2/SHA-256', 'nonce' => $nonce, 'salt' => $salt, 'cost' => 1,
            'keyLength' => 32, 'keyPrefix' => substr(bin2hex($chave), 0, 32),
            'keySignature' => str_repeat('0', 64), 'expiresAt' => time() + 600, 'data' => [],
        ],
        'signature' => 'assinatura-da-origem',
    ];
}

/** Resposta real da emissão (medida em 2026-09-29), com o modelo trocável. */
function cnpEmitida(string $modelo = 'NEGATIVA', string $codigo = 'IKCH20260929002615'): array
{
    return ['dadosCertidao' => [
        'nome' => 'F. D. D. SERVICOS LTDA',
        'codigoControle' => $codigo,
        'seGeraCertidao' => true,
        'modeloCertidao' => $modelo,
        'seCertidaoNegativa' => $modelo === 'NEGATIVA',
        'horaEmissao' => '00:26:15',
        'dataEmissao' => '29/09/2026',
        'dataValidade' => '29/10/2026',
    ]];
}

function fakeCnp(array|string $emissao, int $httpEmissao = 200, string $pdf = '%PDF-1.7 cnp'): void
{
    Http::fake([
        TCU_CNP_BASE.'/captcha' => Http::response(desafioAltchaCnp(), 200),
        TCU_CNP_BASE.'/certidoes/processos/pessoa-*' => Http::response($emissao, $httpEmissao),
        TCU_CNP_BASE.'/certidoes/processos/*' => Http::response($pdf, 200),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);
}

// ---------------------------------------------------------------------------------------------
// Provider
// ---------------------------------------------------------------------------------------------

it('PJ: emite pela rota de pessoa jurídica e devolve código, datas e PDF oficiais', function () {
    fakeCnp(cnpEmitida());

    $r = (new TcuCertidoesProvider)->consultar('tcu/cnp', ['cnpj' => '63112970000107']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($d['modelo_certidao'])->toBe('NEGATIVA')
        ->and($d['conseguiu_emitir_certidao_negativa'])->toBeTrue()
        ->and($d['codigo_controle'])->toBe('IKCH20260929002615')
        ->and($d['data_emissao'])->toBe('2026-09-29')
        ->and($d['data_validade'])->toBe('2026-10-29')
        ->and($d['nome'])->toBe('F. D. D. SERVICOS LTDA')
        ->and(base64_decode((string) $d['certidao_pdf_base64'], true))->toBe('%PDF-1.7 cnp');

    Http::assertSent(fn ($req) => $req->url() === TCU_CNP_BASE.'/certidoes/processos/pessoa-juridica'
        && $req['cnpj'] === '63112970000107'
        && is_string($req['captcha']) && $req['captcha'] !== '');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/certidoes/processos/IKCH20260929002615')
        && str_contains($req->url(), 'download=true'));
});

it('PF: emite pela rota de pessoa física, com a chave cpf', function () {
    fakeCnp(cnpEmitida());

    (new TcuCertidoesProvider)->consultar('tcu/cnp', ['cpf' => '08403652178']);

    Http::assertSent(fn ($req) => $req->url() === TCU_CNP_BASE.'/certidoes/processos/pessoa-fisica'
        && $req['cpf'] === '08403652178');
});

it('emissão recusada vira retry sem cobrança — a emissão É o veredito', function () {
    fakeCnp(['message' => 'captchaInvalidoException'], 412);

    $r = (new TcuCertidoesProvider)->consultar('tcu/cnp', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse();
});

it('certidão emitida sem PDF ainda entrega: o código de controle já é conferível', function () {
    fakeCnp(cnpEmitida(), pdf: 'página de erro');

    $r = (new TcuCertidoesProvider)->consultar('tcu/cnp', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['codigo_controle'])->toBe('IKCH20260929002615')
        ->and($r->raw['data'][0]['certidao_pdf_base64'])->toBeNull();
});

it('documento inválido é fatal e não chama a origem', function () {
    Http::fake();

    $r = (new TcuCertidoesProvider)->consultar('tcu/cnp', ['cnpj' => '123']);

    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

// ---------------------------------------------------------------------------------------------
// Fonte
// ---------------------------------------------------------------------------------------------

it('provider segue o flip por chave, e pronta() respeita a liberação nos dois ramos', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tcu_cnp']]);
    expect((new TcuCnpFonte)->provider())->toBe('tcu_certidoes')
        ->and((new TcuCnpFonte)->pronta())->toBeTrue();

    config(['advocacia.fontes_publicas_liberadas' => []]);
    expect((new TcuCnpFonte)->pronta())->toBeFalse();

    config(['consultas.tcu_cnp_provider' => 'infosimples']);
    expect((new TcuCnpFonte)->provider())->toBe('infosimples');
});

it('modelo da origem vira o status da certidão', function (string $modelo, string $status) {
    $bloco = (new TcuCnpFonte)->normalizar(['data' => [[
        'modelo_certidao' => $modelo,
        'conseguiu_emitir_certidao_negativa' => $modelo === 'NEGATIVA',
        'codigo_controle' => 'X1', 'certidao_pdf_base64' => 'UERG',
    ]]], 'sucesso')['tcu_cnp'];

    expect($bloco['status'])->toBe($status)
        ->and($bloco['certidao_codigo'])->toBe('X1')
        ->and($bloco['comprovante_bytes_base64'])->toBe('UERG');
})->with([
    ['NEGATIVA', 'Negativa'],
    // "consta como responsável ou interessado em processos, nos quais não constam pendências" —
    // medido na Petrobras (965 processos). Não é irregular: é o "efeito de negativa" da CND.
    ['POSITIVA_COM_EFEITO_NEGATIVA', 'Positiva com efeitos de negativa'],
    // Modelo que o bundle de hoje não conhece: nunca vira Negativa por omissão.
    ['POSITIVA', 'Positiva'],
]);

it('revenda InfoSimples segue mapeando pelo conseguiu_emitir_certidao_negativa', function () {
    config(['consultas.tcu_cnp_provider' => 'infosimples']);

    $bloco = (new TcuCnpFonte)->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => true, 'codigo_controle' => 'IS1',
    ]]], 'sucesso')['tcu_cnp'];

    expect($bloco['status'])->toBe('Negativa');
});

// ---------------------------------------------------------------------------------------------
// Motor — entre o catálogo e o job é onde fonte nova some e cobra sem rodar (playbook §6.1)
// ---------------------------------------------------------------------------------------------

it('pelo ProcessarConsultaJob: grava Negativa, arquiva o PDF oficial e não toca a InfoSimples', function () {
    config([
        'advocacia.fontes_publicas_liberadas' => ['tcu_cnp'],
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'tok',
    ]);
    fakeCnp(cnpEmitida());

    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['tcu_cnp'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $bloco = (array) (ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados['tcu_cnp'] ?? []);

    expect($bloco['status'] ?? null)->toBe('Negativa')
        ->and($bloco['certidao_codigo'] ?? null)->toBe('IKCH20260929002615')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();

    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
    expect(app(FonteRegistry::class)->fontesDe(['tcu_cnp']))->not->toBeEmpty();
});
