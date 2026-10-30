<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaBaFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazBaDscreProvider;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual da BA pelo DSCRE público da SEFAZ-BA, sem provedor. Contrato e desfecho medidos em
 * 30/10/2026: `docs/provedores/sefaz-ba/certidao-debitos.md`.
 *
 *   1. WebForms: o `__VIEWSTATE`/`__EVENTVALIDATION` do GET voltam no POST, com `__EVENTTARGET`
 *      no botão — sem ele o postback não faz nada;
 *   2. 🔴 **o postback NÃO devolve o documento**: ele manda abrir
 *      `window.open('../../Relatorios/Relatorio.aspx')`, e é esse GET, na mesma sessão, que
 *      entrega o PDF. Foi o que o 1º ato ensinou — parar no postback é concluir "formato não
 *      reconhecido" com a certidão já emitida do outro lado;
 *   3. o documento vai MASCARADO, como o `MascaraCNPJ` da tela monta;
 *   4. a validade é emissão + os dias que o PDF declara, nunca prazo fixo em código;
 *   5. mensagem na tela não é veredito: restritivo é restritivo, o resto é `retry`.
 *
 * `negativa-real.txt` é o texto da certidão REAL 20265414051 (emitida no nosso CNPJ em 30/10/2026,
 * autorizada pelo dono), e é contra ele que as expressões são conferidas. `negativa.pdf` reproduz
 * o mesmo documento num PDF que o leitor NATIVO consegue abrir: o PDF real da SEFAZ-BA só é
 * legível com o poppler, que não existe no contêiner de teste.
 */
function fixtureSefazBa(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SefazBa/{$arquivo}"));
}

/**
 * @param  list<\GuzzleHttp\Promise\PromiseInterface>  $postbacks  respostas do POST, na ordem
 * @param  list<\GuzzleHttp\Promise\PromiseInterface>  $relatorios  respostas do GET do relatório
 */
function fakeSefazBa(array $postbacks, ?string $formulario = 'formulario.html', array $relatorios = []): void
{
    Http::fake([
        'servicos.sefaz.ba.gov.br/sistemas/DSCRE/Relatorios/Relatorio.aspx' => $relatorios === []
            ? Http::response('', 500)
            : Http::sequence($relatorios),
        'servicos.sefaz.ba.gov.br/sistemas/DSCRE/Modulos/Publico/EmissaoCertidao.aspx' => Http::sequence(array_merge(
            [Http::response($formulario === null ? '<html>sem formulario</html>' : fixtureSefazBa($formulario), 200, ['Content-Type' => 'text/html'])],
            $postbacks,
        )),
        '*' => Http::response('', 500),
    ]);
}

function pdfNegativaBa(): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazBa('negativa.pdf'), 200, ['Content-Type' => 'application/pdf']);
}

function htmlSefazBa(string $arquivo): \GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(fixtureSefazBa($arquivo), 200, ['Content-Type' => 'text/html; charset=utf-8']);
}

/** O caminho feliz medido: postback manda abrir o relatório, o relatório devolve o PDF. */
function fakeSefazBaEmitindo(?\GuzzleHttp\Promise\PromiseInterface $pdf = null): void
{
    fakeSefazBa(
        [htmlSefazBa('postback-abre-relatorio.html')],
        relatorios: [$pdf ?? pdfNegativaBa()],
    );
}

function consultarBa(string $documento = '63112970000107', string $tipo = 'cnpj', array $extra = []): \App\Services\Consultas\Dto\RespostaProvider
{
    return (new SefazBaDscreProvider)->consultar('sefaz-ba/certidao-debitos', array_merge([
        'documento' => $documento, 'tipo' => $tipo,
    ], $extra));
}

it('as expressões leem a certidão REAL: situação, número, emissão e os 60 dias', function () {
    $metodo = new ReflectionMethod(SefazBaDscreProvider::class, 'camposDoTexto');
    $metodo->setAccessible(true);

    $campos = $metodo->invoke(new SefazBaDscreProvider, fixtureSefazBa('negativa-real.txt'));

    expect($campos['situacao'])->toBe('Negativa')
        ->and($campos['certidao_codigo'])->toBe('20265414051')
        ->and($campos['data_emissao'])->toBe('30/10/2026')
        ->and($campos['validade_dias'])->toBe('60')
        ->and($campos['data_validade'])->toBe('29/12/2026')
        // A origem mascara a razão social de quem não tem inscrição na BA: fileira de X não é nome.
        ->and($campos['razao_social'])->toBe('');
});

it('o postback manda abrir o relatório e é dele que vem a certidão', function () {
    fakeSefazBaEmitindo();

    $resposta = consultarBa();
    $bloco = (new CndEstadualDiretaBaFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('BA')
        ->and($bloco['certidao_codigo'])->toBe('20265414051')
        ->and($bloco['emissao_data'])->toBe('30/10/2026')
        ->and($bloco['data_validade'])->toBe('29/12/2026')
        ->and($bloco['mensagem'])->toContain('da Bahia')
        ->and($bloco['mensagem'])->toContain('Dívida Ativa')
        ->and(base64_decode($bloco['comprovante_bytes_base64']))->toStartWith('%PDF');

    // O postback leva o estado do WebForms, o alvo no botão e o documento MASCARADO.
    Http::assertSent(function ($r) {
        $campos = $r->data();

        return $r->method() === 'POST'
            && ($campos['__EVENTTARGET'] ?? null) === 'ctl00$PHConteudo$btnImprimir'
            && ($campos['__EVENTARGUMENT'] ?? null) === ''
            && ($campos['__VIEWSTATEGENERATOR'] ?? null) === '33CE3C12'
            && ($campos['__VIEWSTATE'] ?? '') !== ''
            && ($campos['__EVENTVALIDATION'] ?? '') !== ''
            && ($campos['ctl00$PHConteudo$TxtNumCNPJ'] ?? null) === '63.112.970/0001-07'
            && ($campos['ctl00$PHConteudo$TxtNumCPF'] ?? null) === ''
            && ($campos['ctl00$PHConteudo$TxtNumInscricaoEstadual'] ?? null) === '';
    });

    // E o terceiro passo: o relatório, na MESMA sessão, pelo caminho que o script indicou.
    Http::assertSent(fn ($r) => $r->method() === 'GET'
        && $r->url() === 'https://servicos.sefaz.ba.gov.br/sistemas/DSCRE/Relatorios/Relatorio.aspx');
});

it('positiva com efeito de negativa é lida do documento, não presumida', function () {
    fakeSefazBaEmitindo(Http::response(fixtureSefazBa('positiva-efeito-negativa.pdf'), 200, ['Content-Type' => 'application/pdf']));

    $bloco = (new CndEstadualDiretaBaFonte)->normalizar(consultarBa()->raw)['cnd_estadual'];

    expect($bloco['status'])->toBe('Positiva com efeito de negativa')
        ->and($bloco['certidao_codigo'])->toBe('20260511777')
        ->and($bloco['mensagem'])->toContain('positiva com efeito de negativa');
});

it('o relatório que não devolve PDF é retry, nunca veredito', function () {
    fakeSefazBa(
        [htmlSefazBa('postback-abre-relatorio.html')],
        relatorios: [Http::response('<html>sessão expirada</html>', 200, ['Content-Type' => 'text/html'])],
    );

    $resposta = consultarBa();

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('arquivo não veio')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and((new CndEstadualDiretaBaFonte)->normalizar($resposta->raw, 'retry'))->toBe([]);
});

it('CPF vai mascarado no campo de CPF', function () {
    fakeSefazBaEmitindo();

    consultarBa('12345678909', 'cpf');

    Http::assertSent(function ($r) {
        $campos = $r->data();

        return $r->method() === 'POST'
            && ($campos['ctl00$PHConteudo$TxtNumCPF'] ?? null) === '123.456.789-09'
            && ($campos['ctl00$PHConteudo$TxtNumCNPJ'] ?? null) === '';
    });
});

it('inscrição estadual do alvo vai no campo da IE quando existe', function () {
    fakeSefazBaEmitindo();

    consultarBa(extra: ['inscricao_estadual' => '123456789']);

    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && ($r->data()['ctl00$PHConteudo$TxtNumInscricaoEstadual'] ?? null) === '123456789');
});

it('formulário sem VIEWSTATE é retry e não tenta emitir', function () {
    fakeSefazBa([pdfNegativaBa()], formulario: null);

    expect(consultarBa()->status)->toBe('retry');

    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
});

it('restritivo é resposta sobre o alvo, sem afirmar débito e sem documento', function () {
    fakeSefazBa([htmlSefazBa('mensagem-restrita.html')]);

    $resposta = consultarBa();
    $bloco = (new CndEstadualDiretaBaFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco['status'])->not->toBe('Positiva')
        ->and($bloco['mensagem'])->toContain('próprio contribuinte')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64');

    // Sem janela de relatório, não se busca documento nenhum.
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'Relatorio.aspx'));
});

it('mensagem desconhecida na tela é retry, nunca nada consta', function () {
    fakeSefazBa([htmlSefazBa('indisponivel.html')]);

    $resposta = consultarBa();

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('manutencao')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and((new CndEstadualDiretaBaFonte)->normalizar($resposta->raw, 'retry'))->toBe([]);
});

it('tela sem mensagem nenhuma é retry', function () {
    fakeSefazBa([Http::response('<html><body>outra coisa</body></html>', 200, ['Content-Type' => 'text/html'])]);

    expect(consultarBa()->status)->toBe('retry');
});

it('documento inválido é fatal sem tocar na origem', function () {
    fakeSefazBaEmitindo();

    expect(consultarBa('123')->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('é a própria cnd_estadual por outro caminho: só BA e só liberada', function () {
    $fonte = new CndEstadualDiretaBaFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($fonte->chave())->toBe('cnd_estadual')
        ->and($fonte->provider())->toBe('sefaz_ba_dscre')
        ->and($fonte->custoCreditos())->toBe((float) config('consultas.fontes.cnd_estadual'))
        ->and($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_ba']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'BA']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'GO']))->toBeFalse();
});

it('o resolver troca só o alvo BA liberado, e uma UF liberada não abre a outra', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'BA']))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_ba']);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'BA']))->toBeInstanceOf(CndEstadualDiretaBaFonte::class)
        // GO continua na revenda: cada UF tem o seu gate.
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'GO']))->toBe($vendida);
});

it('e2e: alvo BA sai pelo DSCRE, grava sob cnd_estadual e arquiva o PDF da SEFAZ', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.infosimples_teste_cnpjs', []);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_ba']);
    Storage::fake(config('consultas.comprovantes.disco', 'local'));
    fakeSefazBaEmitindo();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cnd-estadual-ba',
        consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'municipio' => 'Salvador', 'uf' => 'BA'],
        etapas: ['Preparando consulta', 'Certidões'],
    );

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados['cnd_estadual'];

    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'api.infosimples.com'));
    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('BA')
        ->and($bloco['certidao_codigo'])->toBe('20265414051')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco['comprovante_arquivo'] ?? null)->not->toBeNull();
});
