<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaGoFonte;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazGoCertidaoProvider;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual de GO pelo portal público da SEFAZ-GO, sem provedor. Contrato medido por GET
 * público em 2026-10-30: `docs/provedores/sefaz-go/certidao-debitos.md`.
 *
 *   1. são DOIS passos, e o primeiro (confirmação do nome) NÃO emite;
 *   2. o envelope de erro é XML `<nws>` com `OCORREU O ERRO:{n}`;
 *   3. o restritivo responde sobre o alvo e NÃO é débito;
 *   4. tela não reconhecida é `retry` — nunca "nada consta".
 *
 * A fixture `negativa.pdf` é a CERTIDÃO REAL emitida em 30/10/2026 no nosso próprio CNPJ, com
 * autorização do dono (certidão 77359855, ledger em `docs/provedores/sefaz-go/smokes.md`). O PDF
 * opaco continua aqui de propósito, para provar que situação não lida vira INDETERMINADO com o
 * documento anexado — e não um veredito.
 */
function fixtureSefazGo(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SefazGo/{$arquivo}"));
}

/** @param  list<\GuzzleHttp\Promise\PromiseInterface>  $pedidos */
function fakeSefazGo(array $pedidos): void
{
    Http::fake([
        'www.sefaz.go.gov.br/Certidao/Emissao/certidao.asp' => Http::sequence($pedidos),
        'www.sefaz.go.gov.br/Certidao/Emissao/' => Http::response('<html>formulario</html>'),
        '*' => Http::response('', 500),
    ]);
}

function xmlSefazGo(string $arquivo): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazGo($arquivo), 400, ['Content-Type' => 'application/xml']);
}

function htmlSefazGo(string $arquivo): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazGo($arquivo), 200, ['Content-Type' => 'text/html']);
}

/** A certidão REAL de 30/10/2026 (negativa, nº 77359855). */
function pdfNegativaGo(): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazGo('negativa.pdf'), 200, ['Content-Type' => 'application/pdf']);
}

/** PDF sem texto legível: prova que situação não lida NÃO vira veredito. */
function pdfOpacoSefazGo(): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response("%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n", 200, ['Content-Type' => 'application/pdf']);
}

it('a negativa real é lida inteira do PDF: situação, número, validador, emissão e validade', function () {
    // MEDIDO no ato de 30/10/2026: com o documento completo o portal devolveu o PDF JÁ no primeiro
    // POST, sem pedir confirmação de nome. Os dois caminhos existem e os dois precisam funcionar.
    fakeSefazGo([pdfNegativaGo()]);

    $resposta = (new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);
    $bloco = (new CndEstadualDiretaGoFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['despacho'])->toBe('NAO CONSTA DEBITO')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('GO')
        ->and($bloco['certidao_codigo'])->toBe('77359855')
        ->and($bloco['autenticacao'])->toBe('5.555.528.534.862')
        ->and($bloco['emissao_data'])->toBe('30/10/2026')
        // 120 dias declarados no próprio documento, somados à emissão.
        ->and($bloco['data_validade'])->toBe('27/02/2027')
        ->and(base64_decode($bloco['comprovante_bytes_base64']))->toStartWith('%PDF');

    // Um POST só: quando o portal já emite, não há segunda chamada (nem segunda certidão).
    expect(collect(Http::recorded())->filter(fn ($par) => str_contains($par[0]->url(), 'certidao.asp')))->toHaveCount(1);
});

it('passo 1 confirma o nome e só o passo 2 emite, com os ocultos ecoados', function () {
    fakeSefazGo([htmlSefazGo('confirma-nome.html'), pdfNegativaGo()]);

    $resposta = (new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);
    $bloco = (new CndEstadualDiretaGoFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['contribuinte'])->toBe('OFICIALDATA TECNOLOGIA LTDA')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('GO')
        ->and(base64_decode($bloco['comprovante_bytes_base64']))->toStartWith('%PDF');

    // Passo 1: grafia exata dos campos, documento só na porta escolhida, oculto vazio como no navegador.
    Http::assertSent(function ($r) {
        $campos = $r->data();

        return str_contains($r->url(), 'certidao.asp')
            && ! isset($campos['Certidao.ConfirmaNomeContribuinte'])
            && ($campos['Certidao.Tipo'] ?? null) === '01'
            && ($campos['Certidao.TipoDocumento'] ?? null) === '2'
            && ($campos['Certidao.NumeroDocumento'] ?? null) === ''
            && ($campos['Certidao.NumeroDocumentoCNPJ'] ?? null) === '63112970000107'
            && ($campos['Certidao.Espolio'] ?? null) === 'N';
    });

    // Passo 2: a confirmação, com os ocultos que a própria tela devolveu.
    Http::assertSent(function ($r) {
        $campos = $r->data();

        return str_contains($r->url(), 'certidao.asp')
            && ($campos['Certidao.ConfirmaNomeContribuinte'] ?? null) === 'Sim'
            && ($campos['Certidao.NumeroDocumentoCNPJ'] ?? null) === '63112970000107'
            && ($campos['Certidao.Espolio'] ?? null) === 'N';
    });
});

it('PDF ilegível é INDETERMINADO com o documento anexado, nunca um veredito', function () {
    fakeSefazGo([pdfOpacoSefazGo()]);

    $resposta = (new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);
    $bloco = (new CndEstadualDiretaGoFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('data_validade')
        ->and(base64_decode($bloco['comprovante_bytes_base64']))->toStartWith('%PDF');
});

it('erro 7 (emissão suspensa) é retry: a origem não emitiu e ninguém é acusado', function () {
    fakeSefazGo([xmlSefazGo('erro-tipo-suspenso.xml')]);

    $resposta = (new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('EMISSAO SUSPENSA')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and((new CndEstadualDiretaGoFonte)->normalizar($resposta->raw, 'retry'))->toBe([]);

    // Sem confirmação não há emissão.
    Http::assertNotSent(fn ($r) => isset($r->data()['Certidao.ConfirmaNomeContribuinte']));
});

it('erro 1 (tipo de documento) é fatal: o erro é nosso, não da origem', function () {
    fakeSefazGo([xmlSefazGo('erro-tipo-documento.xml')]);

    expect((new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('fatal');
});

it('restritivo é resposta sobre o alvo, sem afirmar débito e sem documento', function () {
    fakeSefazGo([xmlSefazGo('restrita-hipotese.xml')]);

    $resposta = (new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ]);
    $bloco = (new CndEstadualDiretaGoFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco['status'])->not->toBe('Positiva')
        ->and($bloco['mensagem'])->toContain('próprio contribuinte')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64');
});

it('tela irreconhecível é retry, nunca nada consta', function () {
    fakeSefazGo([Http::response('<html>manutenção</html>', 200, ['Content-Type' => 'text/html'])]);

    expect((new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', [
        'documento' => '63112970000107', 'tipo' => 'cnpj',
    ])->status)->toBe('retry');
});

it('CPF vai no campo de CPF, com o tipo 1', function () {
    fakeSefazGo([htmlSefazGo('confirma-nome.html'), pdfNegativaGo()]);

    (new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', ['documento' => '12345678909', 'tipo' => 'cpf']);

    Http::assertSent(function ($r) {
        $campos = $r->data();

        return str_contains($r->url(), 'certidao.asp')
            && ($campos['Certidao.TipoDocumento'] ?? null) === '1'
            && ($campos['Certidao.NumeroDocumentoCPF'] ?? null) === '12345678909'
            && ! isset($campos['Certidao.NumeroDocumentoCNPJ']);
    });
});

it('documento ausente é fatal sem tocar na origem', function () {
    fakeSefazGo([pdfNegativaGo()]);

    expect((new SefazGoCertidaoProvider)->consultar('sefaz-go/certidao-debitos', ['documento' => '', 'tipo' => 'cnpj'])->status)
        ->toBe('fatal');
    Http::assertNothingSent();
});

it('é a própria cnd_estadual por outro caminho: só GO e só liberada', function () {
    $fonte = new CndEstadualDiretaGoFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($fonte->chave())->toBe('cnd_estadual')
        ->and($fonte->provider())->toBe('sefaz_go_certidao')
        ->and($fonte->custoCreditos())->toBe((float) config('consultas.fontes.cnd_estadual'))
        ->and($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_go']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'GO']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'BA']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '', 'uf' => 'GO']))->toBeFalse();
});

it('o gate de GO e BA está ABERTO no config do repositório desde 10/11/2026', function () {
    // Abertas com ato real antes do gate (PDF negativo no CNPJ da casa, R$ 0 de origem). Fechar de
    // volta é comentar a linha em `config/advocacia.php`. O `toContain` do RS prova que a lista FOI
    // lida (memory [[feedback-assercao-que-nao-pode-falhar]]).
    expect(config('advocacia.fontes_publicas_liberadas'))
        ->toContain('cnd_estadual_direta_rs')
        ->toContain('cnd_estadual_direta_go')
        ->toContain('cnd_estadual_direta_ba');
})->skip(fn () => env('ADVOCACIA_FONTES_PUBLICAS_LIBERADAS') !== null && env('ADVOCACIA_FONTES_PUBLICAS_LIBERADAS') !== '',
    'a env desta máquina soma gates próprios');

it('o resolver troca só o alvo GO liberado; MG e as demais UFs não mudam', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'GO']))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_go']);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'GO']))->toBeInstanceOf(CndEstadualDiretaGoFonte::class)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'SC']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'MG']))->not->toBeInstanceOf(CndEstadualDiretaGoFonte::class)
        ->and(CaminhoDiretoResolver::CAMINHOS_DIRETOS['cnd_estadual'])->toBe((new CndEstadualDiretaMgFonte)->chave());
});

it('e2e: alvo GO sai pelo portal, grava sob cnd_estadual e arquiva o documento', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_go']);
    Storage::fake(config('consultas.comprovantes.disco', 'local'));
    fakeSefazGo([pdfNegativaGo()]);

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cnd-estadual-go',
        consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'municipio' => 'Goiânia', 'uf' => 'GO'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados['cnd_estadual'];

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.infosimples.com'));
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('GO')
        ->and($bloco['certidao_codigo'])->toBe('77359855')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();
});
