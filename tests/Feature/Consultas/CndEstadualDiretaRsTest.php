<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRsFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazRsCsfProvider;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual do RS pelo portal público da SEFAZ-RS (Certidão de Situação Fiscal), sem provedor.
 * Contrato e desfechos medidos em 2026-10-19: `docs/provedores/sefaz-rs/certidao-situacao-fiscal.md`.
 *
 *   1. ALTCHA é prova de trabalho: resolve aqui, sem solver pago;
 *   2. negativa vem como `application/pdf` na própria resposta do POST;
 *   3. "disponível apenas para o sujeito" é resposta sobre o alvo (não é negativa), não falha;
 *   4. "em processamento" pede o mesmo POST de novo — foi isso que a InfoSimples devolveu como 620.
 */
beforeEach(function () {
    Sleep::fake();
    config()->set('consultas.providers.sefaz_rs.tentativas_processamento', 3);
    config()->set('consultas.providers.sefaz_rs.espera_processamento_s', 20);
});

/** Desafio ALTCHA de verdade, com número pequeno: o provider tem de achar o `n` sozinho. */
function desafioAltchaRs(int $numero = 37): array
{
    $salt = 'abc123?expires=9999999999';

    return [
        'algorithm' => 'SHA-256',
        'challenge' => hash('sha256', $salt.$numero),
        'salt' => $salt,
        'signature' => 'assinatura',
        'maxnumber' => 1000,
    ];
}

function fixtureSefazRs(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SefazRs/{$arquivo}"));
}

/** @param  list<\GuzzleHttp\Promise\PromiseInterface>  $respostas */
function fakeSefazRs(array $respostas): void
{
    Http::fake([
        'api2.sefaz.rs.gov.br/captcha/api/altcha/challenge' => Http::response(desafioAltchaRs()),
        'www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx' => Http::sequence($respostas),
        '*' => Http::response('', 500),
    ]);
}

function pdfNegativaRs(): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazRs('negativa.pdf'), 200, ['Content-Type' => 'application/pdf']);
}

function htmlSefazRs(string $arquivo): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazRs($arquivo), 200, ['Content-Type' => 'text/html; charset=utf-8']);
}

it('negativa sai com PDF, número, autenticação e validade lidos do próprio documento', function () {
    fakeSefazRs([pdfNegativaRs()]);

    $resposta = (new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '63112970000107', 'tipo' => 'cnpj']);
    $bloco = (new CndEstadualDiretaRsFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('RS')
        ->and($bloco['certidao_codigo'])->toBe('42461051')
        ->and($bloco['autenticacao'])->toBe('52966138')
        ->and($bloco['data_validade'])->toBe('17/12/2026')
        ->and($bloco['emissao_data'])->toBe('19/10/2026')
        ->and(base64_decode($bloco['comprovante_bytes_base64']))->toStartWith('%PDF');

    // O POST leva o documento no campo da porta certa e a prova de trabalho RESOLVIDA.
    Http::assertSent(function ($r) {
        if (! str_contains($r->url(), 'CertidaoSitFiscalSolic_result.aspx')) {
            return false;
        }
        $altcha = json_decode(base64_decode((string) $r['altcha']), true);

        return $r['campoCnpj'] === '63112970000107' && $r['campoCpf'] === ''
            && $altcha['number'] === 37 && $altcha['signature'] === 'assinatura';
    });
});

function csfRsDeTexto(string $texto): array
{
    // Um stream de texto em memória reproduz a leitura dos acentos como '?' pelo extrator nativo.
    $bytes = mb_convert_encoding(str_replace("\n", ' ', $texto), 'Windows-1252', 'UTF-8');
    $pdf = "%PDF-1.4\n1 0 obj\n<<>>\nstream\nBT <".bin2hex($bytes)."> Tj ET\nendstream\nendobj\n%%EOF";
    fakeSefazRs([Http::response($pdf, 200, ['Content-Type' => 'application/pdf'])]);

    return (new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '63112970000107'])->raw;
}

it('RS lê a negativa com Obs. no topo e normaliza o mês sem zero à esquerda', function () {
    $raw = csfRsDeTexto(fixtureSefazRs('negativa-obs-no-topo.txt'));
    $bloco = (new CndEstadualDiretaRsFonte)->normalizar($raw)['cnd_estadual'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['data_validade'])->toBe('13/02/2027')
        ->and($bloco['emissao_data'])->toBe('16/12/2026')
        ->and($bloco['certidao_codigo'])->toBe('99990001')
        ->and($bloco['autenticacao'])->toBe('99990002');
});

it('RS lê a situação completa sem confundir a menção a negativa no rodapé', function (string $situacao, string $status) {
    $texto = str_replace('CERTIDAO NEGATIVA', $situacao, fixtureSefazRs('negativa-obs-no-topo.txt'));
    $raw = csfRsDeTexto($texto);

    expect((new CndEstadualDiretaRsFonte)->normalizar($raw)['cnd_estadual']['status'])->toBe($status);
})->with([
    ['CERTIDAO POSITIVA', 'Positiva'],
    ['CERTIDÃO POSITIVA COM EFEITO DE NEGATIVA', 'Positiva com efeito de negativa'],
    ['CERTIDAO POSITIVA COM EFEITOS DE NEGATIVA', 'Positiva com efeito de negativa'],
    ['CERTIDAO EM ANÁLISE', 'INDETERMINADO'],
]);

it('RS normaliza dia e mês da validade sem inventar data', function (string $data, string $esperada) {
    $texto = str_replace('13/2/2027', $data, fixtureSefazRs('negativa-obs-no-topo.txt'));

    expect(csfRsDeTexto($texto)['data_validade'])->toBe($esperada);
})->with([
    ['3/2/2027', '03/02/2027'],
    ['3/02/2027', '03/02/2027'],
    ['31/02/2027', ''],
]);

it('restrita ao sujeito é resposta sobre o alvo, sem afirmar débito', function () {
    fakeSefazRs([htmlSefazRs('restrita-ao-sujeito.html')]);

    $resposta = (new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '04648053000174', 'tipo' => 'cnpj']);
    $bloco = (new CndEstadualDiretaRsFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco['mensagem'])->toContain('próprio contribuinte')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64');
});

it('em processamento repete o pedido e entrega quando o portal termina', function () {
    fakeSefazRs([htmlSefazRs('em-processamento.html'), pdfNegativaRs()]);

    $resposta = (new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '63112970000107', 'tipo' => 'cnpj']);

    expect($resposta->status)->toBe('sucesso')
        ->and(collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), '_result.aspx')))->toHaveCount(2);
    Sleep::assertSleptTimes(1);
});

it('processamento que não termina é retry, nunca veredito', function () {
    fakeSefazRs([
        htmlSefazRs('em-processamento.html'),
        htmlSefazRs('em-processamento.html'),
        htmlSefazRs('em-processamento.html'),
    ]);

    $resposta = (new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '04648053000174', 'tipo' => 'cnpj']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('processando')
        ->and((new CndEstadualDiretaRsFonte)->normalizar($resposta->raw, 'retry'))->toBe([]);
});

it('página irreconhecível é retry, nunca nada consta', function () {
    fakeSefazRs([Http::response('<html>manutenção</html>', 200, ['Content-Type' => 'text/html'])]);

    expect((new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '04648053000174', 'tipo' => 'cnpj'])->status)
        ->toBe('retry');
});

it('desafio sem solução no limite é retry e não envia o pedido', function () {
    Http::fake([
        'api2.sefaz.rs.gov.br/captcha/api/altcha/challenge' => Http::response(['challenge' => str_repeat('0', 64)] + desafioAltchaRs()),
        '*' => Http::response('', 500),
    ]);

    expect((new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '04648053000174', 'tipo' => 'cnpj'])->status)
        ->toBe('retry');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '_result.aspx'));
});

it('CPF vai no campo de CPF', function () {
    fakeSefazRs([pdfNegativaRs()]);

    (new SefazRsCsfProvider)->consultar('sefaz-rs/csf', ['documento' => '12345678909', 'tipo' => 'cpf']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '_result.aspx') && $r['campoCpf'] === '12345678909' && $r['campoCnpj'] === '');
});

it('é a própria cnd_estadual por outro caminho: só RS e só liberada', function () {
    $fonte = new CndEstadualDiretaRsFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($fonte->chave())->toBe('cnd_estadual')
        ->and($fonte->provider())->toBe('sefaz_rs_csf')
        ->and($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_rs']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '04648053000174', 'uf' => 'RS']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '04648053000174', 'uf' => 'SC']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '', 'uf' => 'RS']))->toBeFalse();
});

it('o resolver troca só o alvo RS liberado; MG e as demais UFs não mudam', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($resolver->efetiva($vendida, ['documento' => '04648053000174', 'uf' => 'RS']))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_rs']);
    expect($resolver->efetiva($vendida, ['documento' => '04648053000174', 'uf' => 'RS']))->toBeInstanceOf(CndEstadualDiretaRsFonte::class)
        ->and($resolver->efetiva($vendida, ['documento' => '04648053000174', 'uf' => 'SC']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, ['documento' => '04648053000174', 'uf' => 'MG']))->not->toBeInstanceOf(CndEstadualDiretaRsFonte::class)
        ->and(CaminhoDiretoResolver::CAMINHOS_DIRETOS['cnd_estadual'])->toBe((new CndEstadualDiretaMgFonte)->chave());
});

it('e2e: alvo RS sai pelo portal, grava sob cnd_estadual e arquiva o PDF da SEFAZ', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_rs']);
    Storage::fake(config('consultas.comprovantes.disco', 'local'));
    fakeSefazRs([pdfNegativaRs()]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cnd-estadual-rs',
        consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'municipio' => 'Porto Alegre', 'uf' => 'RS'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados['cnd_estadual'];

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.infosimples.com'));
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();
});
