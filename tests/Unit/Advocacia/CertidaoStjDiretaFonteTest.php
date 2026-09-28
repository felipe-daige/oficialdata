<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoStjDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoStjFonte;
use App\Services\Consultas\Providers\StjCertidoesProvider;
use App\Services\Consultas\Stj\CertidaoStjDocumento;
use Illuminate\Support\Facades\Http;

/**
 * Caminho direto da certidão do STJ (`processo.stj.jus.br/processo/certidao/emitir`). Os PDFs são
 * os REAIS emitidos em 2026-09-28: negativa do CNPJ da casa e positiva da Petrobras (575 processos,
 * 13 páginas). A PF é o texto extraído de uma certidão real, com nome, CPF e mãe trocados.
 */
function pdfStj(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Stj/{$arquivo}"));
}

/** O formulário que o STJ devolve quando não emite — só o trecho que importa, em ISO-8859-1. */
function htmlRecusaStj(string $mensagem): string
{
    return mb_convert_encoding(
        '<html><body><form id="idFrm"><input type="hidden" id="idMensagem_0" value="'.$mensagem.'"></form></body></html>',
        'ISO-8859-1',
        'UTF-8',
    );
}

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_stj_direta']);
    config()->set('consultas.providers.stj_certidoes.pausa_ms', 0);
});

it('documento: negativa PJ com número, código, data e o CNPJ que o STJ certificou', function () {
    $doc = CertidaoStjDocumento::dePdf(pdfStj('negativa_pj.pdf'));

    expect($doc->veredito())->toBe(CertidaoStjDocumento::NEGATIVA)
        ->and($doc->numero())->toBe('5206629')
        ->and($doc->codigoSeguranca())->toBe('F6DC.7BDB.C166.72E')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->documento())->toBe('63112970000107')
        ->and($doc->nome())->toBe('F. D. D. SERVICOS LTDA')
        ->and($doc->quantidadeProcessos())->toBe(0);
});

it('documento: positiva conta os processos em trâmite', function () {
    $doc = CertidaoStjDocumento::dePdf(pdfStj('positiva_pj.pdf'));

    expect($doc->veredito())->toBe(CertidaoStjDocumento::POSITIVA)
        ->and($doc->quantidadeProcessos())->toBe(575)
        ->and($doc->documento())->toBe('33000167000101')
        ->and($doc->numero())->toBe('5206630');
});

it('documento: positiva lista TODOS os processos — rodapé de página no meio do item não come nenhum', function () {
    $doc = CertidaoStjDocumento::dePdf(pdfStj('positiva_pj.pdf'));
    $processos = $doc->processos();

    // 575 declarados, 575 lidos. O rodapé ("… Página 4 de") cai entre a classe e o número e já
    // engoliu o número como "total de páginas" — foram 573 até isso ser corrigido.
    expect($processos)->toHaveCount(575)
        ->and(array_unique($processos))->toHaveCount(575)
        ->and($processos[0])->toBe('ExeMS 7200/DF · registro 2006/0092361-8 · autuado em 08/05/2006')
        ->and($processos)->toContain('AREsp 2901825/RJ · registro 2025/0119340-1 · autuado em 04/04/2025')
        // Registrado e ainda sem número: sai sem autuação, não some.
        ->and($processos)->toContain('AREsp/SP · registro 2026/0409736-8')
        ->and($doc->segredoDeJustica())->toBeTrue();
});

it('documento: negativa não tem lista nem segredo', function () {
    $doc = CertidaoStjDocumento::dePdf(pdfStj('negativa_pj.pdf'));

    expect($doc->processos())->toBe([])->and($doc->segredoDeJustica())->toBeFalse();
});

it('card: positiva mostra a contagem e QUAIS processos, no padrão da CEAT', function () {
    $bloco = (new CertidaoStjDiretaFonte)->normalizar(['data' => [[
        'veredito' => CertidaoStjDocumento::POSITIVA,
        'quantidade_processos' => 2,
        'processos' => ['REsp 1/RJ · registro 2020/0000001-1 · autuado em 01/01/2020', 'AREsp/SP · registro 2026/0000002-2'],
        'segredo_justica' => true,
        'emissao_data' => '28/09/2026',
        'documento_certidao' => '33000167000101',
        'documento_consultado' => '33000167000101',
    ]]])['certidao_stj_direta'];

    $card = (fn () => $this->blocoCertidao('certidao_stj_direta', $bloco))->call(app(\App\Services\Consultas\ResultadoDetalhePresenter::class));
    $itens = collect($card['itens'])->pluck('valor', 'label');

    expect($itens['Processos em trâmite'] ?? null)->toBe('2')
        ->and($itens->has('Segredo de justiça'))->toBeTrue()
        ->and($card['listas'][0]['titulo'] ?? null)->toBe('Processos encontrados')
        ->and($bloco['mensagem'])->toContain('segredo de justiça');
});

it('documento: PF lê o CPF e para o nome antes do CPF', function () {
    $doc = CertidaoStjDocumento::deTexto(pdfStj('negativa_pf.txt'));

    expect($doc->veredito())->toBe(CertidaoStjDocumento::NEGATIVA)
        ->and($doc->documento())->toBe('52998224725')
        ->and($doc->nome())->toBe('FULANO DE TAL');
});

it('documento: texto sem a frase do veredito não vira "nada consta"', function () {
    expect(CertidaoStjDocumento::deTexto('CERTIDÃO JUDICIAL DE DISTRIBUIÇÃO em manutenção')->veredito())->toBeNull();
});

it('provider: emite pelo formulário e devolve veredito + bytes do PDF', function () {
    Http::fake([
        'processo.stj.jus.br/*' => Http::sequence()
            ->push('<html>form</html>', 200, ['Content-Type' => 'text/html;charset=ISO-8859-1'])
            ->push(pdfStj('negativa_pj.pdf'), 200, ['Content-Type' => 'application/pdf']),
    ]);

    $r = (new StjCertidoesProvider)->consultar('stj-certidoes/emitir', ['documento' => '63112970000107']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($d['veredito'])->toBe(CertidaoStjDocumento::NEGATIVA)
        ->and($d['certidao_codigo'])->toBe('5206629')
        ->and(base64_decode($d['comprovante_bytes_base64']))->toStartWith('%PDF');

    // 🔴 `parteCPF` e `parteNome` vão mesmo vazios: sem eles o STJ devolve o formulário em branco.
    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && $req['certidaoTipo'] === 'pessoajuridicaconstanadaconsta'
        && $req['parteCNPJ'] === '63112970000107'
        && array_key_exists('parteCPF', $req->data())
        && array_key_exists('parteNome', $req->data())
        && $req['acao'] === 'emitir');
});

it('provider: PF vai no campo e no tipo de pessoa física', function () {
    Http::fake([
        'processo.stj.jus.br/*' => Http::sequence()
            ->push('<html>form</html>')
            ->push(pdfStj('negativa_pj.pdf'), 200, ['Content-Type' => 'application/pdf']),
    ]);

    (new StjCertidoesProvider)->consultar('stj-certidoes/emitir', ['documento' => '52998224725']);

    Http::assertSent(fn ($req) => $req->method() === 'POST'
        && $req['certidaoTipo'] === 'pessoafisicaconstanadaconsta'
        && $req['parteCPF'] === '52998224725'
        && $req['parteCNPJ'] === '');
});

it('provider: documento que a Receita não acha é fatal, com o recado da origem, e a origem respondeu', function () {
    Http::fake([
        'processo.stj.jus.br/*' => Http::sequence()
            ->push('<html>form</html>')
            ->push(htmlRecusaStj("A consulta na receita federal pelo CNPJ '99987654000118' não retornou resultado!"), 200, ['Content-Type' => 'text/html;charset=ISO-8859-1']),
    ]);

    $r = (new StjCertidoesProvider)->consultar('stj-certidoes/emitir', ['documento' => '99987654000118']);

    expect($r->status)->toBe('fatal')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('não retornou resultado');
});

it('provider: formulário de volta sem recado é retry — não é veredito nem culpa do alvo', function () {
    Http::fake([
        'processo.stj.jus.br/*' => Http::sequence()->push('<html>form</html>')->push('<html>form</html>'),
    ]);

    expect((new StjCertidoesProvider)->consultar('stj-certidoes/emitir', ['documento' => '63112970000107'])->status)
        ->toBe('retry');
});

it('fonte: negativa vira bloco de certidão com validade de 90 dias e o PDF para o motor arquivar', function () {
    $fonte = new CertidaoStjDiretaFonte;
    $bloco = $fonte->normalizar(['data' => [[
        'veredito' => CertidaoStjDocumento::NEGATIVA,
        'certidao_codigo' => '5206629',
        'codigo_seguranca' => 'F6DC.7BDB.C166.72E',
        'emissao_data' => '28/09/2026',
        'quantidade_processos' => 0,
        'documento_certidao' => '63112970000107',
        'documento_consultado' => '63112970000107',
        'comprovante_bytes_base64' => base64_encode('%PDF-1.4'),
    ]]])['certidao_stj_direta'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['data_validade'])->toBe('27/12/2026')
        ->and($bloco['comprovante_bytes_base64'])->not->toBeEmpty()
        ->and($bloco['consultas_realizadas'] ?? null)->toBeNull()
        ->and($fonte->documentoComVigencia())->toBeTrue();
});

it('fonte: positiva diz quantos processos', function () {
    $bloco = (new CertidaoStjDiretaFonte)->normalizar(['data' => [[
        'veredito' => CertidaoStjDocumento::POSITIVA,
        'quantidade_processos' => 575,
        'emissao_data' => '28/09/2026',
        'documento_certidao' => '33000167000101',
        'documento_consultado' => '33000167000101',
    ]]])['certidao_stj_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['quantidade_processos'])->toBe(575)
        ->and($bloco['mensagem'])->toContain('575 processos');
});

it('fonte: certidão em nome de OUTRO documento, ou ilegível, é INDETERMINADO — nunca veredito', function (array $dados) {
    $bloco = (new CertidaoStjDiretaFonte)->normalizar(['data' => [$dados + [
        'emissao_data' => '28/09/2026',
        'documento_consultado' => '63112970000107',
    ]]])['certidao_stj_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO');
})->with([
    'outro documento' => [['veredito' => CertidaoStjDocumento::NEGATIVA, 'documento_certidao' => '33000167000101']],
    'sem veredito' => [['veredito' => null, 'documento_certidao' => '63112970000107']],
]);

it('fonte: recusa da origem vira INDISPONIVEL com o recado, sem veredito', function () {
    $bloco = (new CertidaoStjDiretaFonte)->normalizar(['errors' => ['O STJ não achou o CNPJ.'], 'data' => []], 'fatal')['certidao_stj_direta'];

    expect($bloco['status'])->toBe('INDISPONIVEL')
        ->and($bloco['mensagem'])->toBe('O STJ não achou o CNPJ.');
});

it('o preço é o da chave VENDIDA — o caminho não barateia o produto', function () {
    config()->set('consultas.fontes.certidao_stj', 1.50);

    expect((new CertidaoStjDiretaFonte)->custoCreditos())->toBe(1.50);
});

it('o registry enxerga a direta pelo atributo — senão o job roda zero fonte e cobra', function () {
    expect(array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->fontesDe(['certidao_stj_direta'])))
        ->toBe(['certidao_stj_direta']);
});

it('resolver: troca com a direta liberada, PF e PJ; fora da lista a revenda volta', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CertidaoStjFonte;

    expect($resolver->efetiva($vendida, ['documento' => '63112970000107'])->chave())->toBe('certidao_stj_direta')
        ->and($resolver->efetiva($vendida, ['documento' => '52998224725'])->chave())->toBe('certidao_stj_direta')
        ->and(CaminhoDiretoResolver::CAMINHOS_DIRETOS['certidao_stj'])->toBe('certidao_stj_direta');

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107'])->chave())->toBe('certidao_stj');
});
