<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TcuContasIrregularesEleitoralFonte;
use App\Services\Consultas\Fontes\Advocacia\TcuContasIrregularesFonte;
use App\Services\Consultas\Providers\TcuCertidoesProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Certidões de CONTAS JULGADAS IRREGULARES do TCU (2026-09-29) — fontes NOVAS, sem par na revenda.
 * Mesmo portal e mesmo captcha Altcha das outras certidões do TCU; a emissão é o veredito.
 *
 * 🔴 A rota de EMISSÃO e a de DOWNLOAD têm nomes diferentes aqui (`contas-julgadas-irregulares…`
 * emite, `contas-irregulares/{codigo}` baixa) — o emissor não pode derivar uma da outra.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

const TCU_CJI_BASE = 'https://certidoes.apps.tcu.gov.br/api/publico';

beforeEach(function () {
    Storage::fake('local');
    config([
        'consultas.providers.tcu_certidoes.base_url_cni' => TCU_CJI_BASE,
        'consultas.providers.tcu_certidoes.timeout' => 30,
        'consultas.providers.tcu_certidoes.pow_teto_segundos' => 10,
    ]);
});

function desafioAltchaCji(): array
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

/** Resposta real da emissão (medida em 2026-09-29 — a POSITIVA é da SISTAL, que está na lista). */
function cjiEmitida(string $modelo = 'NEGATIVA', string $codigo = 'PPJI20260929003655'): array
{
    return ['dadosCertidao' => [
        'nome' => 'F. D. D. SERVICOS LTDA', 'codigoControle' => $codigo, 'seGeraCertidao' => true,
        'modeloCertidao' => $modelo, 'seCertidaoNegativa' => $modelo === 'NEGATIVA',
        'horaEmissao' => '00:36:55', 'dataEmissao' => '29/09/2026', 'dataValidade' => '29/10/2026',
    ]];
}

function fakeCji(array $emissao, int $http = 200): void
{
    Http::fake([
        TCU_CJI_BASE.'/captcha' => Http::response(desafioAltchaCji(), 200),
        TCU_CJI_BASE.'/certidoes/contas-julgadas-irregulares*' => Http::response($emissao, $http),
        TCU_CJI_BASE.'/certidoes/contas-irregulares/*' => Http::response('%PDF-1.7 contas', 200),
        'api.infosimples.com/*' => Http::response(['code' => 500], 500),
    ]);
}

it('contas irregulares PJ: emite na rota de pessoa jurídica e baixa pela família contas-irregulares', function () {
    fakeCji(cjiEmitida());

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cnpj' => '63112970000107']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($d['modelo_certidao'])->toBe('NEGATIVA')
        ->and($d['codigo_controle'])->toBe('PPJI20260929003655')
        ->and($d['data_validade'])->toBe('2026-10-29')
        ->and(base64_decode((string) $d['certidao_pdf_base64'], true))->toBe('%PDF-1.7 contas');

    Http::assertSent(fn ($req) => $req->url() === TCU_CJI_BASE.'/certidoes/contas-julgadas-irregulares/pessoa-juridica'
        && $req['cnpj'] === '63112970000107' && is_string($req['captcha']) && $req['captcha'] !== '');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/certidoes/contas-irregulares/PPJI20260929003655')
        && str_contains($req->url(), 'download=true'));
});

it('contas irregulares PF: rota de pessoa física com a chave cpf', function () {
    fakeCji(cjiEmitida());

    (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cpf' => '08403652178']);

    Http::assertSent(fn ($req) => $req->url() === TCU_CJI_BASE.'/certidoes/contas-julgadas-irregulares/pessoa-fisica'
        && $req['cpf'] === '08403652178');
});

it('fins eleitorais: rota própria, só CPF, e CNPJ nem gasta o captcha', function () {
    fakeCji(cjiEmitida());

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares-eleitoral', ['cpf' => '08403652178']);
    expect($r->status)->toBe('sucesso');
    Http::assertSent(fn ($req) => $req->url() === TCU_CJI_BASE.'/certidoes/contas-julgadas-irregulares-com-implicacoes-eleitorais'
        && $req['cpf'] === '08403652178');

    Http::fake();
    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares-eleitoral', ['cnpj' => '63112970000107']);
    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('emissão recusada vira retry sem cobrança', function () {
    fakeCji(['message' => 'captchaInvalidoException'], 412);

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cnpj' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse();
});

it('POSITIVA é Positiva (irregular de verdade) e NEGATIVA é Negativa', function (string $modelo, string $status) {
    foreach ([new TcuContasIrregularesFonte, new TcuContasIrregularesEleitoralFonte] as $fonte) {
        $bloco = $fonte->normalizar(['data' => [[
            'modelo_certidao' => $modelo, 'codigo_controle' => 'X1', 'certidao_pdf_base64' => 'UERG',
        ]]], 'sucesso')[$fonte->chave()];

        expect($bloco['status'])->toBe($status)
            ->and($bloco['comprovante_bytes_base64'])->toBe('UERG');
    }
})->with([['NEGATIVA', 'Negativa'], ['POSITIVA', 'Positiva']]);

it('as fontes declaram tipo de pessoa, slug próprio e caminho próprio', function () {
    $contas = new TcuContasIrregularesFonte;
    $eleitoral = new TcuContasIrregularesEleitoralFonte;

    expect($contas->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($eleitoral->aceitaPessoa())->toBe(['PF'])
        ->and($contas->slug())->toBe('tcu/contas-irregulares')
        ->and($eleitoral->slug())->toBe('tcu/contas-irregulares-eleitoral')
        ->and($contas->provider())->toBe('tcu_certidoes')
        ->and($eleitoral->provider())->toBe('tcu_certidoes');

    config(['advocacia.fontes_publicas_liberadas' => []]);
    expect($contas->pronta())->toBeFalse();
});

it('pelo ProcessarConsultaJob: as duas rodam, gravam e arquivam o PDF do TCU', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tcu_contas_irregulares', 'tcu_contas_irregulares_eleitoral']]);
    fakeCji(cjiEmitida('POSITIVA', 'EULI20260929003703'));

    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['tcu_contas_irregulares', 'tcu_contas_irregulares_eleitoral'],
        alvo: ['cpf' => '08403652178', 'documento' => '08403652178', 'tipo_pessoa' => 'PF'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados;

    foreach (['tcu_contas_irregulares', 'tcu_contas_irregulares_eleitoral'] as $chave) {
        expect($dados[$chave]['status'] ?? null)->toBe('Positiva')
            ->and($dados[$chave]['certidao_codigo'] ?? null)->toBe('EULI20260929003703')
            ->and($dados[$chave]['comprovante_arquivo'] ?? null)->not->toBeNull();
    }

    expect(app(FonteRegistry::class)->fontesDe(['tcu_contas_irregulares', 'tcu_contas_irregulares_eleitoral']))
        ->toHaveCount(2);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'infosimples'));
});

// ---------------------------------------------------------------------------------------------
// Positiva mostra OS PROCESSOS (lote 795): a lista pública do TCU filtrada pelo documento
// ---------------------------------------------------------------------------------------------

function itemContasIrregulares(string $registro = '01.785.999/0001-94', array $extra = []): array
{
    return $extra + [
        'numeroProcessoFormatado' => '015.398/2002-5', 'nome' => 'SISTAL', 'tipoRegistro' => 'CNPJ',
        'numeroRegistro' => $registro, 'municipio' => 'SAO PAULO', 'uf' => 'SP',
        'dataTransitoEmJulgado' => '10/12/2010', 'numeroAcordaoFormatado' => '1386/2010-PL',
        'linkAcompanhamentoProcesso' => 'https://conecta-tcu.apps.tcu.gov.br/tvp/3761856',
    ];
}

function fakeCjiPositiva(array $elementos, int $httpLista = 200): void
{
    Http::fake([
        TCU_CJI_BASE.'/captcha' => Http::response(desafioAltchaCji(), 200),
        TCU_CJI_BASE.'/certidoes/contas-julgadas-irregulares*' => Http::response(cjiEmitida('POSITIVA', 'EULI20260929003703'), 200),
        TCU_CJI_BASE.'/certidoes/contas-irregulares/*' => Http::response('%PDF-1.7 contas', 200),
        TCU_CJI_BASE.'/eleicoes/ultimoAno' => Http::response(['ano' => 2026], 200),
        TCU_CJI_BASE.'/responsaveis-*' => Http::response(['totalElementos' => count($elementos), 'elementos' => $elementos], $httpLista),
    ]);
}

it('positiva: traz os processos da lista pública, filtrada pelo documento do alvo', function () {
    fakeCjiPositiva([itemContasIrregulares()]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cnpj' => '01785999000194']);
    $bloco = (new TcuContasIrregularesFonte)->normalizar($r->raw, $r->status)['tcu_contas_irregulares'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_processos'])->toBe(1)
        ->and($bloco['registros'][0])->toMatchArray([
            'processo' => '015.398/2002-5', 'acordao' => '1386/2010-PL',
            'data_transito_julgado' => '10/12/2010', 'municipio' => 'SAO PAULO', 'uf' => 'SP',
        ]);

    Http::assertSent(fn ($req) => str_contains($req->url(), '/responsaveis-contas-irregulares-com-paginacao')
        && $req['cnpj'] === '01785999000194');
});

it('fins eleitorais: lista do ano de eleição que o TCU publica, com a data final do efeito', function () {
    fakeCjiPositiva([itemContasIrregulares('599.981.481-20', ['dataFinalFinsEleitorais' => '09/05/2032'])]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares-eleitoral', ['cpf' => '59998148120']);
    $bloco = (new TcuContasIrregularesEleitoralFonte)->normalizar($r->raw, $r->status)['tcu_contas_irregulares_eleitoral'];

    expect($bloco['registros'][0]['efeito_eleitoral_ate'])->toBe('09/05/2032');
    Http::assertSent(fn ($req) => str_contains($req->url(), '/responsaveis-fins-eleitorais-com-paginacao')
        && str_contains($req->url(), 'anoEleicao=2026') && $req['cpf'] === '59998148120');
});

it('🔴 registro de OUTRO documento é descartado — filtro ignorado traria a lista nacional', function () {
    fakeCjiPositiva([itemContasIrregulares(), itemContasIrregulares('05.468.317/0001-70')]);

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cnpj' => '01785999000194']);

    expect($r->raw['data'][0]['processos'])->toHaveCount(1)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe('015.398/2002-5');
});

it('lista que falha não muda o veredito — a certidão já foi emitida', function () {
    fakeCjiPositiva([], 500);

    $r = (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cnpj' => '01785999000194']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['modelo_certidao'])->toBe('POSITIVA')
        ->and($r->raw['data'][0]['processos'])->toBeNull();
});

it('negativa nem consulta a lista', function () {
    fakeCji(cjiEmitida());

    (new TcuCertidoesProvider)->consultar('tcu/contas-irregulares', ['cnpj' => '63112970000107']);

    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/responsaveis-'));
});
