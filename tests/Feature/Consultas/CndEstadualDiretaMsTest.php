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
function fakeSefazMs(array $validar, array|string $emissao = ['status' => 'ok', 'solicitacao' => '987'], ?string $ocr = 'ab3x9', mixed $pdf = null): void
{
    $validar = array_is_list($validar) ? $validar : [$validar];

    Http::fake([
        'capsolver.test/createTask' => Http::response($ocr === null
            ? ['errorId' => 1, 'errorCode' => 'CAPTCHA_UNSOLVABLE']
            : ['errorId' => 0, 'status' => 'ready', 'solution' => ['text' => $ocr]]),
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

it('API MS usa somente o CapSolver selecionado e cria uma tarefa de imagem', function (?string $texto) {
    config()->set('consultas.providers.sefaz_ms.ocr_api', 'capsolver');
    config()->set('services.capsolver.key', 'chave-capsolver-local');
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => true, 'chavep' => 'VIGENTE', 'chave' => 'NOVA'], ocr: $texto);

    $r = (new SefazMsPndfisProvider)->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe($texto === null ? 'retry' : 'sucesso');
    $tarefas = Http::recorded(fn ($req) => str_contains($req->url(), 'capsolver.test/createTask'));
    expect($tarefas)->toHaveCount(1);
    $task = $tarefas->first()[0]->data()['task'];
    expect(array_keys($task))->toBe(['type', 'body', 'case'])
        ->and($task)->toBe(['type' => 'ImageToTextTask', 'body' => base64_encode('PNG-FAKE'), 'case' => false]);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '2captcha') || str_contains($req->url(), 'getTaskResult'));
    if ($texto === null) {
        Http::assertNotSent(fn ($req) => $req->method() === 'POST' && str_contains($req->url(), '/pndfis/'));
    }
})->with(['ab3x9', null]);

it('API MS não repete OCR ou emissão quando a origem recusa captcha', function () {
    config()->set('consultas.providers.sefaz_ms.ocr_api', 'capsolver');
    config()->set('services.capsolver.key', 'chave-capsolver-local');
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    fakeSefazMs(['status' => 'erro', 'mensagem' => 'Captcha inválido']);
    $r = (new SefazMsPndfisProvider)->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe('retry')
        ->and(Http::recorded(fn ($req) => str_contains($req->url(), 'createTask')))->toHaveCount(1)
        ->and(Http::recorded(fn ($req) => str_contains($req->url(), '/Home/Validar')))->toHaveCount(1);
    Http::assertNotSent(fn ($req) => $req->method() === 'POST' && str_contains($req->url(), '/Home/Emissao'));
});

it('API MS preserva etapa HTTP e diagnóstico sem dados sensíveis nas falhas', function (string $etapa) {
    $eventos = [];
    Illuminate\Support\Facades\Log::shouldReceive('info')->andReturnUsing(function ($nome, $dados) use (&$eventos) {
        if ($nome === 'cnd_estadual_etapa') {
            $eventos[] = $dados;
        }
    });
    $validar = $etapa === 'VALIDACAO' ? ['HTML-NAO-JSON']
        : ['status' => 'ok', 'possuiCertidao' => true, 'chavep' => 'SEGREDO-NAO-LOGAR'];
    $emissao = $etapa === 'EMISSAO' ? 'HTML-NAO-JSON' : ['status' => 'ok', 'solicitacao' => 'SEGREDO-NAO-LOGAR'];
    fakeSefazMs($validar, $emissao, pdf: $etapa === 'PDF' ? Http::response('HTML-NAO-PDF', 503) : null);
    $r = (new SefazMsPndfisProvider)->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe('retry');
    $esperado = $etapa === 'PDF' ? 'SEM_DOCUMENTO' : 'RESPOSTA_NAO_JSON';
    expect(collect($eventos)->contains(fn ($e) => $e['etapa'] === $etapa && $e['resultado'] === $esperado
        && $e['http'] === ($etapa === 'PDF' ? 503 : 200)))->toBeTrue()
        ->and(collect($eventos)->pluck('diagnostico_id')->unique())->toHaveCount(1);
    foreach ($eventos as $evento) {
        expect(array_keys($evento))->toBe(['uf', 'diagnostico_id', 'etapa', 'resultado', 'http', 'decorrido_ms']);
    }
    expect(json_encode($eventos))->not->toContain('SEGREDO-NAO-LOGAR', '63112970000107', 'HTML-NAO', 'CaptchaNumero', 'http://');
})->with(['VALIDACAO', 'EMISSAO', 'PDF']);

it('API MS cria diagnóstico novo ao reutilizar provider entre operações locais', function () {
    $eventos = [];
    Illuminate\Support\Facades\Log::shouldReceive('info')->andReturnUsing(function ($nome, $dados) use (&$eventos) {
        if ($nome === 'cnd_estadual_etapa') {
            $eventos[] = $dados;
        }
    });
    $validar = ['status' => 'ok', 'possuiCertidao' => true, 'chavep' => 'VIGENTE'];
    fakeSefazMs([$validar, $validar]);
    $p = new SefazMsPndfisProvider;
    for ($i = 0; $i < 2; $i++) {
        expect($p->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true])->status)->toBe('sucesso');
    }
    expect(collect($eventos)->pluck('diagnostico_id')->unique())->toHaveCount(2);
});

it('API MS não busca imagem ou gasta OCR quando o formulário retorna erro HTTP', function () {
    Http::fake(['*' => Http::response('manutenção local', 503)]);
    $r = (new SefazMsPndfisProvider)->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe('retry')->and($r->httpCode)->toBe(503)->and($r->price)->toBe(0.0);
    Http::assertSentCount(1);
});

it('captura privada MS correlaciona imagem OCR e recusa sem exportar cookies ou chave', function () {
    fakeSefazMs(['status' => 'erro', 'mensagem' => 'Captcha inválido'], ocr: 'AB3X9');
    $capturas = [];
    $p = new SefazMsPndfisProvider(evidenciaCaptcha: function ($etapa, $dados) use (&$capturas) {
        $capturas[$etapa] = $dados;
    });
    expect($p->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true])->status)->toBe('retry');
    expect(array_keys($capturas))->toBe(['IMAGEM', 'OCR', 'ANTES_VALIDACAO', 'VALIDACAO'])
        ->and($capturas['IMAGEM']['bytes'])->toBe('PNG-FAKE')
        ->and($capturas['OCR'])->toBe(['texto' => 'AB3X9', 'texto_submetido' => 'ab3x9'])
        ->and($capturas['ANTES_VALIDACAO']['segundos_desde_inicio_imagem'])->toBeGreaterThanOrEqual(0)
        ->and($capturas['ANTES_VALIDACAO']['sessao_preservada_apos_ocr'])->toBeTrue()
        ->and($capturas['VALIDACAO']['captcha_recusado'])->toBeTrue()
        ->and($capturas['VALIDACAO']['status_ok'])->toBeFalse()
        ->and($capturas['VALIDACAO']['sessao_preservada_na_resposta'])->toBeTrue();
    expect(json_encode($capturas))->not->toContain('chavep', 'Set-Cookie', '63112970000107', 'clientKey');
    Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/Home/Emissao'));
});

it('captura privada separa redirect depois da emissão e omite chaves cookies e query', function () {
    Http::globalOptions(['allow_redirects' => false]);
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => true, 'chavep' => 'SEGREDO-VALIDACAO'],
        pdf: Http::response('', 302, ['Location' => '/pndfis/Home/Erro?token=SEGREDO-URL', 'Set-Cookie' => 'sessao=SEGREDO-COOKIE']));
    $capturas = [];
    $p = new SefazMsPndfisProvider(evidenciaCaptcha: function ($etapa, $dados) use (&$capturas) {
        $capturas[$etapa] = $dados;
    });
    $r = $p->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe('retry')->and($capturas['VALIDACAO']['status_ok'])->toBeTrue()
        ->and($capturas['DOWNLOAD']['http'])->toBe(302)
        ->and($capturas['DOWNLOAD']['redirecionamento'])->toBeTrue()
        ->and($capturas['DOWNLOAD']['rota_publica'])->toBe('/pndfis/Home/Erro')
        ->and($capturas['DOWNLOAD']['query_omitida'])->toBeTrue();
    expect(json_encode($capturas))->not->toContain('SEGREDO', 'Location', 'Set-Cookie');
    expect(Http::recorded(fn ($r) => $r->method() === 'POST' && str_contains($r->url(), '/Home/Emissao')))->toHaveCount(1);
    expect(Http::recorded(fn ($r) => str_contains($r->url(), '/Home/Validar')))->toHaveCount(1);
});

function checkpointMsLocal(string $intencao = 'intencao-local', string $responsavel = 'conta-local'): \App\Services\Consultas\SefazMs\CheckpointDownload
{
    $diretorio = sys_get_temp_dir().'/checkpoint-ms-'.bin2hex(random_bytes(12));
    mkdir($diretorio, 0700);
    test()->beforeApplicationDestroyed(function () use ($diretorio) {
        foreach (glob($diretorio.'/*') as $path) {
            unlink($path);
        }
        rmdir($diretorio);
    });

    return new \App\Services\Consultas\SefazMs\CheckpointDownload($diretorio, $intencao, $responsavel);
}

it('checkpoint MS recupera 302 e PDF em outra instância sem OCR POST ou nova sessão', function () {
    $checkpoint = checkpointMsLocal('recuperacao-'.bin2hex(random_bytes(8)));
    fakeSefazMs(['status' => 'ok', 'possuiCertidao' => true, 'chavep' => 'CHAVE-PRIVADA'],
        pdf: Http::failedConnection());
    $p = new SefazMsPndfisProvider(checkpoint: $checkpoint);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    $checkpoint->exclusivo(function ($estado) use ($checkpoint) {
        expect($estado['etapa'])->toBe('DOWNLOAD_INICIADO')
            ->and($estado['url'])->toContain('CHAVE-PRIVADA', 'solicitacao=987');
        $estado['cookies'] = [(new \GuzzleHttp\Cookie\SetCookie([
            'Name' => 'sessao', 'Value' => 'COOKIE-PRIVADO', 'Domain' => 'servicos.efazenda.ms.gov.br',
            'Path' => '/pndfis', 'Secure' => true, 'HttpOnly' => true, 'Discard' => true,
        ]))->toArray()];
        $checkpoint->salvar($estado);
    });
    $chamadas = [];
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => function ($req, $options) use (&$chamadas) {
        $chamadas[] = [$req->method(), $req->url()];
        expect($req->method())->toBe('GET')->and($req->url())->toContain('/Home/Imprimir?');
        expect($options['allow_redirects'])->toBeFalse()->and($options['verify'])->toBeTrue()
            ->and($options['cookies']->getCookieByName('sessao')->getValue())->toBe('COOKIE-PRIVADO');

        return count($chamadas) === 1
            ? Http::response('', 302, ['Location' => '/pndfis/Home/Imprimir?chave=PRIVADA-2&solicitacao=987'])
            : Http::response(fixtureSefazMs('negativa.pdf'), 200, ['Content-Type' => 'application/pdf']);
    }]);
    $novo = new SefazMsPndfisProvider(checkpoint: $checkpoint);
    $r = $novo->recuperarDownload();
    expect($r->status)->toBe('sucesso')->and($chamadas)->toHaveCount(2)
        ->and($novo->recuperarDownload()->raw['certidao_pdf_sha256'])->toBe($r->raw['certidao_pdf_sha256'])
        ->and($chamadas)->toHaveCount(2)
        ->and($novo->consultar('', ['documento' => '44230464000160'])->status)->toBe('retry')
        ->and($chamadas)->toHaveCount(2);
});

it('checkpoint MS bloqueia emissão perdida sem inventar solicitação ou repetir ato', function () {
    $checkpoint = checkpointMsLocal('indeterminada-'.bin2hex(random_bytes(8)));
    fakeSefazMs(['status' => 'ok', 'chave' => 'CHAVE'], emissao: 'RESPOSTA-PERDIDA');
    $p = new SefazMsPndfisProvider(checkpoint: $checkpoint);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::fake(['*' => fn () => throw new RuntimeException('Não pode transmitir')]);
    expect($p->recuperarDownload()->status)->toBe('retry')
        ->and($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertNothingSent();
    $checkpoint->exclusivo(fn ($estado) => expect($estado['etapa'])->toBe('EMISSAO_INICIADA'));
});

it('checkpoint MS desativa redirects também antes do POST para não repetir emissão 307', function () {
    $checkpoint = checkpointMsLocal('post307');
    $ocr = Mockery::mock(\App\Services\Captcha\TwoCaptcha::class);
    $ocr->shouldReceive('resolverImagem')->once()->andReturn('abcd');
    $pedidos = [];
    Http::fake(['*' => function ($req, $options) use (&$pedidos) {
        $pedidos[] = [$req->method(), parse_url($req->url(), PHP_URL_PATH)];
        expect($options['allow_redirects'])->toBeFalse()->and($options['verify'])->toBeTrue();
        if (str_contains($req->url(), '/Captcha/Show')) {
            return Http::response('PNG', 200, ['Content-Type' => 'image/png']);
        }
        if (str_contains($req->url(), '/Home/Validar')) {
            return Http::response(['status' => 'ok', 'chave' => 'CHAVE']);
        }

        return $req->method() === 'GET' ? Http::response('formulario')
            : Http::response('', 307, ['Location' => '/pndfis/Home/Emissao']);
    }]);
    $p = new SefazMsPndfisProvider(ocr: $ocr, checkpoint: $checkpoint);
    expect($p->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry')
        ->and($p->recuperarDownload()->status)->toBe('retry')
        ->and($pedidos)->toHaveCount(4);
    $checkpoint->exclusivo(fn ($estado) => expect($estado['etapa'])->toBe('EMISSAO_INICIADA'));
});

it('checkpoint MS não segue redirects externos login TLS fraco ou loops', function (string $location) {
    $checkpoint = checkpointMsLocal('redirect-'.bin2hex(random_bytes(8)));
    fakeSefazMs(['status' => 'ok', 'chave' => 'SEGREDO'], pdf: Http::response('', 302, ['Location' => $location]));
    $p = new SefazMsPndfisProvider(checkpoint: $checkpoint);
    $r = $p->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])
        ->and($r->mensagem)->not->toContain('SEGREDO');
    expect(Http::recorded(fn ($req) => str_contains($req->url(), '/Home/Imprimir')))->toHaveCount(1);
    Http::assertNotSent(fn ($req) => str_contains($req->url(), 'externo.test'));
})->with([
    'https://externo.test/arquivo?token=SEGREDO',
    'http://servicos.efazenda.ms.gov.br/pndfis/Home/Imprimir?token=SEGREDO',
    '/pndfis/Home/Emissao?token=SEGREDO',
    '/pndfis/Home/Erro?token=SEGREDO',
    '/pndfis/Home/Imprimir?chave=SEGREDO&solicitacao=987',
]);

it('checkpoint MS cifra cookies e chaves isola responsável e falha fechado com adulteração', function () {
    $diretorio = sys_get_temp_dir().'/checkpoint-ms-seguranca-'.bin2hex(random_bytes(8));
    mkdir($diretorio, 0700);
    $arquivo = $diretorio.'/'.hash('sha256', 'intencao').'.enc';
    $checkpoint = new \App\Services\Consultas\SefazMs\CheckpointDownload($diretorio, 'intencao', 'dono-1');
    try {
        $checkpoint->exclusivo(function () use ($checkpoint) {
            $checkpoint->salvar(['etapa' => 'EMISSAO_INICIADA', 'cookies' => ['SEGREDO-COOKIE'], 'chave' => 'SEGREDO-CHAVE']);
        });
        expect(file_get_contents($arquivo))->not->toContain('SEGREDO', 'cookies', 'EMISSAO_INICIADA')
            ->and(fileperms($arquivo) & 0777)->toBe(0600);
        $outro = new \App\Services\Consultas\SefazMs\CheckpointDownload($diretorio, 'intencao', 'dono-2');
        expect(fn () => $outro->exclusivo(fn () => null))->toThrow(RuntimeException::class);
        $checkpoint->exclusivo(function () use ($outro) {
            expect(fn () => $outro->exclusivo(fn () => null))->toThrow(RuntimeException::class, 'CHECKPOINT_MS_EM_USO');
        });
        file_put_contents($arquivo, 'adulterado');
        Http::fake();
        expect((new SefazMsPndfisProvider(checkpoint: $checkpoint))->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
        Http::assertNothingSent();
    } finally {
        foreach (glob($diretorio.'/*') as $path) {
            unlink($path);
        }
        rmdir($diretorio);
    }
});
