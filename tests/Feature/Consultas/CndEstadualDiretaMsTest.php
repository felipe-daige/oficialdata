<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMsFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazMsPndfisProvider;
use App\Support\CertidaoBadge;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * CND estadual de MS pelo PNDFIS público da SEFAZ-MS. Contrato medido em 30/10/2026:
 * `docs/provedores/sefaz-ms/certidao-debitos.md`.
 *
 *   1. são QUATRO passos, e o `Validar` é de graça — é ele que confere o captcha e diz se já
 *      existe certidão válida;
 *   2. 🔴 `possuiCertidao` é dedup DA ORIGEM: reemitimos a vigente (`chavep`) em vez de gerar
 *      outra (`chave`);
 *   3. o documento vai MASCARADO, como o `maskedinput` da tela monta;
 *   4. captcha não resolvido é falha NOSSA → `retry`, com o custo do OCR em `price` e nunca
 *      veredito.
 */
beforeEach(function () {
    config()->set('services.twocaptcha.key', 'chave-de-teste');
    config()->set('services.twocaptcha.base_url', 'https://2captcha.test');
    config()->set('services.twocaptcha.intervalo_segundos', 0);
    config()->set('services.twocaptcha.espera_maxima_segundos', 5);
    config()->set('consultas.providers.sefaz_ms.custo_captcha', 0.015);
});

function fixtureSefazMs(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/SefazMs/{$arquivo}"));
}

/**
 * @param  array<string, mixed>|list<array<string, mixed>>  $validar  resposta(s) do passo 2
 */
function fakeSefazMs(array $validar, array $emissao = ['status' => 'ok', 'solicitacao' => '987'], ?string $ocr = 'ab3x9', mixed $pdf = null): void
{
    $validar = array_is_list($validar) ? $validar : [$validar];

    Http::fake([
        // O solver é assíncrono: `createTask` devolve o id e `getTaskResult` a solução.
        '2captcha.test/createTask' => Http::response($ocr === null
            ? ['errorId' => 1, 'errorDescription' => 'sem solução']
            : ['taskId' => 'ocr-ms']),
        '2captcha.test/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['text' => (string) $ocr]]),
        'servicos.efazenda.ms.gov.br/pndfis/Captcha/Show*' => Http::response('PNG-FAKE', 200, ['Content-Type' => 'image/png']),
        'servicos.efazenda.ms.gov.br/pndfis/Home/Validar' => Http::sequence(array_map(fn ($v) => Http::response($v), $validar)),
        'servicos.efazenda.ms.gov.br/pndfis/Home/Imprimir*' => $pdf ?? Http::response(fixtureSefazMs('negativa.pdf'), 200, ['Content-Type' => 'application/pdf']),
        // O `Home/Emissao` serve o formulário no GET e emite no POST — a mesma URL, dois papéis.
        'servicos.efazenda.ms.gov.br/pndfis/Home/Emissao' => function ($request) use ($emissao) {
            return $request->method() === 'GET'
                ? Http::response('<html>formulario</html>', 200, ['Content-Type' => 'text/html'])
                : Http::response($emissao);
        },
        '*' => Http::response('', 500),
    ]);
}

function consultarMs(string $documento = '63112970000107', string $tipo = 'cnpj'): \App\Services\Consultas\Dto\RespostaProvider
{
    return (new SefazMsPndfisProvider)->consultar('sefaz-ms/certidao-debitos', ['documento' => $documento, 'tipo' => $tipo]);
}

it('emite e lê o documento, com o captcha em minúsculas e o CNPJ mascarado', function () {
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => false, 'chave' => 'CH-NOVA', 'chavep' => 'CH-VIGENTE'], ocr: 'AB3X9');

    $resposta = consultarMs();
    $bloco = (new CndEstadualDiretaMsFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        // O que foi gasto de OCR, não o preço de venda.
        ->and($resposta->price)->toBe(0.015)
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('MS')
        ->and($bloco['certidao_codigo'])->toBe('2026000123456')
        ->and($bloco['emissao_data'])->toBe('30/10/2026')
        ->and($bloco['data_validade'])->toBe('29/01/2027')
        ->and($bloco['mensagem'])->toContain('do Mato Grosso do Sul')
        ->and(base64_decode($bloco['comprovante_bytes_base64']))->toStartWith('%PDF');

    Http::assertSent(function ($r) {
        $campos = $r->data();

        return str_contains($r->url(), '/Home/Validar')
            && ($campos['tipoIdentificacao'] ?? null) === 'CNPJ'
            && ($campos['numeroIdentificacao'] ?? null) === '63.112.970/0001-07'
            && ($campos['CaptchaNumero'] ?? null) === 'ab3x9';
    });

    // Sem certidão vigente, a chave pedida é a NOVA.
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Home/Emissao')
        && ($r->data()['chave'] ?? null) === 'CH-NOVA');
});

it('certidão vigente é REEMITIDA, não gerada de novo', function () {
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => true, 'chave' => 'CH-NOVA', 'chavep' => 'CH-VIGENTE']);

    $resposta = consultarMs();

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['reemissao_vigente'])->toBeTrue();

    // 🔴 A origem avisou que já existe uma válida: pedir outra seria ato à toa.
    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Home/Emissao')
        && ($r->data()['chave'] ?? null) === 'CH-VIGENTE');
});

it('quem quiser documento novo desliga a reemissão por config', function () {
    config()->set('consultas.providers.sefaz_ms.reemitir_vigente', false);
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => true, 'chave' => 'CH-NOVA', 'chavep' => 'CH-VIGENTE']);

    consultarMs();

    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Home/Emissao')
        && ($r->data()['chave'] ?? null) === 'CH-NOVA');
});

it('captcha errado tenta de novo e cobra só o OCR gasto', function () {
    fakeSefazMs([
        ['status' => 'erro', 'mensagem' => 'Captcha inválido.'],
        ['status' => 'ok', 'possuiCertidao' => false, 'chave' => 'CH-NOVA'],
    ]);

    $resposta = consultarMs();

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->price)->toBe(0.03);
});

it('captcha que nunca resolve é retry, sem veredito e sem emitir', function () {
    config()->set('consultas.providers.sefaz_ms.tentativas_captcha', 2);
    fakeSefazMs([['status' => 'erro', 'mensagem' => 'Captcha inválido.'], ['status' => 'erro', 'mensagem' => 'Captcha inválido.']]);

    $resposta = consultarMs();

    expect($resposta->status)->toBe('retry')
        ->and($resposta->price)->toBe(0.03)
        ->and((new CndEstadualDiretaMsFonte)->normalizar($resposta->raw, 'retry'))->toBe([]);
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Home/Emissao'));
});

it('OCR sem solução não chega a falar com a origem', function () {
    config()->set('consultas.providers.sefaz_ms.tentativas_captcha', 1);
    fakeSefazMs(['status' => 'ok'], ocr: null);

    expect(consultarMs()->status)->toBe('retry');
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/Home/Validar'));
});

it('recusa que não é de captcha não vira veredito', function () {
    fakeSefazMs(['status' => 'erro', 'mensagem' => 'Contribuinte não cadastrado no estado.']);

    $resposta = consultarMs();

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('não cadastrado')
        ->and($resposta->origemRespondeu)->toBeTrue();
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Home/Emissao'));
});

it('restritivo é resposta sobre o alvo, sem afirmar débito e sem documento', function () {
    fakeSefazMs(['status' => 'erro', 'mensagem' => 'Certidão disponível apenas para o sujeito passivo na Agência Fazendária.']);

    $resposta = consultarMs();
    $bloco = (new CndEstadualDiretaMsFonte)->normalizar($resposta->raw)['cnd_estadual'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco['status'])->not->toBe('Positiva')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64');
});

it('emissão que não devolve PDF é retry, nunca veredito', function () {
    fakeSefazMs(
        ['status' => 'ok', 'possuiCertidao' => false, 'chave' => 'CH-NOVA'],
        pdf: Http::response('<html>sessão expirada</html>', 200, ['Content-Type' => 'text/html']),
    );

    expect(consultarMs()->status)->toBe('retry');
});

it('CPF vai mascarado e com o tipo CPF', function () {
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => false, 'chave' => 'CH-NOVA']);

    consultarMs('08403652178', 'cpf');

    Http::assertSent(function ($r) {
        $campos = $r->data();

        return str_contains($r->url(), '/Home/Validar')
            && ($campos['tipoIdentificacao'] ?? null) === 'CPF'
            && ($campos['numeroIdentificacao'] ?? null) === '084.036.521-78';
    });
});

it('documento inválido é fatal sem tocar na origem nem no OCR', function () {
    fakeSefazMs(['status' => 'ok']);

    $resposta = consultarMs('123');

    expect($resposta->status)->toBe('fatal')
        ->and($resposta->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('é a própria cnd_estadual por outro caminho: só MS e só liberada', function () {
    $fonte = new CndEstadualDiretaMsFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual']);
    expect($fonte->chave())->toBe('cnd_estadual')
        ->and($fonte->provider())->toBe('sefaz_ms_pndfis')
        ->and($fonte->custoCreditos())->toBe((float) config('consultas.fontes.cnd_estadual'))
        ->and($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_ms']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MS']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107', 'uf' => 'MT']))->toBeFalse();
});

it('o resolver troca só o alvo MS liberado, sem mexer em GO, BA e MG', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual', 'cnd_estadual_direta_ms']);
    expect($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'MS']))->toBeInstanceOf(CndEstadualDiretaMsFonte::class)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'GO']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'BA']))->toBe($vendida)
        ->and($resolver->efetiva($vendida, ['documento' => '63112970000107', 'uf' => 'MG']))->not->toBeInstanceOf(CndEstadualDiretaMsFonte::class);
});

/**
 * Os campos da certidão REAL 210059/2026 — emitida no nosso CNPJ e lida no ato de 30/10/2026.
 *
 * 🔴 Este caso existe porque o primeiro ato voltou `sucesso` com `situacao` e NADA mais: os três
 * rótulos que eu tinha escrito de cabeça (`Emitida em`, `Número de controle`, `válida por N dias`)
 * não existem em MS. Mesma lição de GO e BA — mapear por GET não revela o documento.
 */
it('lê os campos da certidão real de MS, com o número no título e o prazo por extenso', function () {
    $campos = (new ReflectionMethod(SefazMsPndfisProvider::class, 'camposDoTexto'))
        ->invoke(new SefazMsPndfisProvider, fixtureSefazMs('negativa-real.txt'));

    expect($campos)->toMatchArray([
        'situacao' => 'NEGATIVA',
        // "CERTIDÃO NEGATIVA DE DÉBITOS NÚM:210059/2026"
        'certidao_codigo' => '210059/2026',
        // "Certidão emitida às 18:17:00 horas do dia 07/10/2026 (hora e data - MS)."
        'data_emissao' => '07/10/2026',
        // "Certidão válida até sessenta dias a contar da data de sua expedição." → 07/10 + 60
        'data_validade' => '06/12/2026',
    ]);
});

it('não chuta validade quando o prazo por extenso é desconhecido', function () {
    $metodo = new ReflectionMethod(SefazMsPndfisProvider::class, 'camposDoTexto');
    $base = fixtureSefazMs('negativa-real.txt');

    expect($metodo->invoke(new SefazMsPndfisProvider, str_replace('sessenta dias', 'duzentos e três dias', $base)))
        ->toMatchArray(['data_emissao' => '07/10/2026', 'data_validade' => '']);

    // Dígito continua tendo precedência, para quando a origem trocar a forma.
    expect($metodo->invoke(new SefazMsPndfisProvider, str_replace('sessenta dias', '30 dias', $base)))
        ->toMatchArray(['data_validade' => '06/11/2026']);
});

it('não inventa número de certidão a partir do título', function () {
    $campos = (new ReflectionMethod(SefazMsPndfisProvider::class, 'camposDoTexto'))
        ->invoke(new SefazMsPndfisProvider, 'CERTIDÃO NEGATIVA DE DÉBITOS');

    expect($campos['certidao_codigo'])->toBe('')
        ->and($campos['situacao'])->toBe('NEGATIVA');
});
