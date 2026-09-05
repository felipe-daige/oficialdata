<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Services\Consultas\Contracts\FonteCodigoNoPdf;
use App\Services\Consultas\Contracts\FonteComercial;
use App\Services\Consultas\Dto\ImprobidadeClasse;
use App\Services\Consultas\Dto\ImprobidadeResultadoV1;
use App\Services\Consultas\Fontes\Advocacia\ImprobidadeFonte;
use App\Services\Consultas\Manifesto\ManifestoFonte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * T10 — `ImprobidadeFonte` roteia por `consultas.improbidade_provider` e ganha o manifesto
 * comercial (playbook Fase 9), SEM alterar o ramo InfoSimples legado.
 * Ver .superpowers/sdd/2026-09-03-cnj-improbidade-nativo/task-10-{brief,augment}.md
 */

it('provider() segue a config: default infosimples, flip para cnj', function () {
    config(['consultas.improbidade_provider' => 'infosimples']);
    expect((new ImprobidadeFonte)->provider())->toBe('infosimples');

    config(['consultas.improbidade_provider' => 'cnj_improbidade']);
    expect((new ImprobidadeFonte)->provider())->toBe('cnj_improbidade');
});

it('provider() sem env resolve o default infosimples do config/consultas.php', function () {
    expect((new ImprobidadeFonte)->provider())->toBe('infosimples');
});

it('pronta() no ramo cnj exige a chave do 2Captcha', function () {
    config([
        'consultas.improbidade_provider' => 'cnj_improbidade',
        'services.twocaptcha.key' => '',
    ]);
    expect((new ImprobidadeFonte)->pronta())->toBeFalse();

    config(['services.twocaptcha.key' => 'k']);
    expect((new ImprobidadeFonte)->pronta())->toBeTrue();
});

it('pronta() no ramo infosimples segue o gate herdado (ativo + token), ignorando o 2Captcha', function () {
    config([
        'consultas.improbidade_provider' => 'infosimples',
        'consultas.infosimples_ativo' => false,
        'services.twocaptcha.key' => 'k',
    ]);
    expect((new ImprobidadeFonte)->pronta())->toBeFalse();

    config([
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 'tok-123',
    ]);
    expect((new ImprobidadeFonte)->pronta())->toBeTrue();
});

it('ramo cnj: normalizar acrescenta certidao_codigo / certidao_oficial / provider_efetivo ao bloco', function () {
    config(['consultas.improbidade_provider' => 'cnj_improbidade']);

    $data0 = ImprobidadeResultadoV1::de(
        ImprobidadeClasse::NEGATIVA,
        0,
        [],
        ImprobidadeClasse::NEGATIVA,
        'A/2026',
        '2026-09-03',
    )->paraProvider();

    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [$data0]], 'sucesso')['improbidade'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('A/2026')
        ->and($bloco['certidao_oficial'])->toBeTrue()
        ->and($bloco['provider_efetivo'])->toBe('cnj');
});

it('ramo cnj: normalizar ergue arquivo_rpa do data[0] e arquivoDoRpa() o expõe', function () {
    config(['consultas.improbidade_provider' => 'cnj_improbidade']);

    $data0 = ImprobidadeResultadoV1::de(
        ImprobidadeClasse::NEGATIVA,
        0,
        [],
        ImprobidadeClasse::NEGATIVA,
        'A/2026',
        '2026-09-03',
        arquivoComprovante: 'rpa/improbidade/x.pdf',
    )->paraProvider();

    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [$data0]], 'sucesso')['improbidade'];

    expect($bloco['arquivo_rpa'])->toBe('rpa/improbidade/x.pdf')
        ->and((new ImprobidadeFonte)->arquivoDoRpa($bloco))->toBe('rpa/improbidade/x.pdf');
});

it('ramo InfoSimples INTACTO: data[0] estilo InfoSimples não ganha os campos de certidão', function () {
    config(['consultas.improbidade_provider' => 'infosimples']);

    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [[
        'registros_lista' => [],
        'registros' => 0,
        'certidao_negativa' => true,
        'certidao_positiva' => false,
    ]]], 'sucesso')['improbidade'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco)->not->toHaveKey('certidao_codigo')
        ->and($bloco)->not->toHaveKey('certidao_oficial')
        ->and($bloco)->not->toHaveKey('provider_efetivo')
        ->and($bloco)->not->toHaveKey('arquivo_rpa');
});

it('manifesto() nasce completo; a fonte é FonteComercial + FonteCodigoNoPdf', function () {
    $f = new ImprobidadeFonte;

    expect($f)->toBeInstanceOf(FonteComercial::class)
        ->and($f)->toBeInstanceOf(FonteCodigoNoPdf::class);

    $m = $f->manifesto();

    expect($m)->toBeInstanceOf(ManifestoFonte::class)
        ->and($m->chave)->toBe('improbidade')
        ->and($m->versao)->toBe('v1')
        ->and($m->nomePublico)->not->toBe('')
        ->and($m->orgao)->toContain('CNJ')
        ->and($m->descricao)->not->toBe('')
        ->and($m->jurisdicao)->toBe(['BR'])
        ->and(class_exists($m->entradaDto))->toBeTrue()
        ->and($m->saidaDto)->toBe(ImprobidadeResultadoV1::class)
        ->and($m->codigos)->not->toBeEmpty()
        ->and($m->marcadores)->not->toBeEmpty()
        ->and($m->latenciaP50Segundos)->toBeNull()
        ->and($m->latenciaP95Segundos)->toBeNull()
        ->and(is_file(base_path($m->exemplo)))->toBeTrue();

    foreach ($m->codigos as $c) {
        expect($c->classe)->toBeIn(['sucesso', 'retry', 'fatal', 'nao_encontrado', 'indeterminado', 'erro_participante'])
            ->and($c->significado)->not->toBe('');
    }
});

it('urlValidador aponta o formulário do CNJ; codigoValidador extrai o número do texto do PDF', function () {
    $f = new ImprobidadeFonte;

    expect($f->urlValidador('6A99.E6FF.27E0.B039'))->toContain('cnj.jus.br')
        ->and($f->codigoValidador('Sua autenticidade pode ser por meio do número de controle 6A99.E6FF.27E0.B039 no seguinte'))->toBe('6A99.E6FF.27E0.B039')
        ->and($f->codigoValidador('documento sem número de certidão'))->toBeNull();
});

it('e2e PELO MOTOR: dispatchSync com provider cnj emite a certidão oficial e persiste o bloco', function () {
    Storage::fake('local');

    config([
        'consultas.improbidade_provider' => 'cnj_improbidade',
        'consultas.improbidade_fallback_infosimples' => true,
        'consultas.infosimples_ativo' => true,
        'consultas.providers.infosimples.token' => 't',
        'consultas.providers.infosimples.base_url' => 'https://api.infosimples.com/api/v2/consultas',
        'consultas.providers.cnj_improbidade.base_url' => 'https://www.cnj.jus.br/improbidade_adm/',
        'consultas.providers.cnj_improbidade.timeout' => 40,
        'consultas.providers.cnj_improbidade.recaptcha_sitekey' => '6Lf3eX8UAAAAAALvetl_ejEffDUcPP1Ir8sw9lJi',
        'consultas.fontes.improbidade' => 1.00,
        'consultas.comprovantes.arquivar' => true,
        'services.twocaptcha.key' => 'k',
        'services.twocaptcha.base_url' => 'https://api.2captcha.com',
        'services.twocaptcha.intervalo_segundos' => 1,
        'services.twocaptcha.espera_maxima_segundos' => 30,
        'advocacia.fontes_publicas_liberadas' => ['improbidade'],
    ]);

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    $sajaxIso = fn (string $nome) => mb_convert_encoding(
        (string) file_get_contents(base_path("tests/Fixtures/CnjImprobidade/{$nome}")),
        'ISO-8859-1',
        'UTF-8',
    );

    // Callback matcher: URL glob briga com o querystring `rsargs[]` (lição da Task 8).
    Http::fake(fn ($request) => match (true) {
        str_contains($request->url(), '/createTask') => Http::response(['taskId' => 't']),
        str_contains($request->url(), '/getTaskResult') => Http::response([
            'status' => 'ready',
            'solution' => ['gRecaptchaResponse' => 'TOK'],
        ]),
        str_contains($request->url(), 'rs=verificarCamposPesquisa') => Http::response($sajaxIso('verificar-ok.sajax.txt')),
        str_contains($request->url(), 'rs=pesquisarRequeridoGetTabela') => Http::response($sajaxIso('nada-consta-cpf.sajax.txt')),
        str_contains($request->url(), 'certidao.php') => Http::response(
            "%PDF-1.4\nSua autenticidade pode ser por meio do número de controle 6A99.E6FF.27E0.B039 no seguinte\n%%EOF",
            200,
            ['Content-Type' => 'application/x-download'],
        ),
        str_contains($request->url(), 'consultar_requerido.php') => Http::response('<form id="frmConsulta"></form>'),
        default => Http::response('', 404),
    });

    try {
        ProcessarConsultaJob::dispatchSync(
            loteId: $loteId,
            alvoTipo: 'participante',
            alvoId: $participanteId,
            userId: $userId,
            tabId: 't',
            consultasIncluidas: ['improbidade'],
            alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ'],
            etapas: ['Preparando consulta', 'Sanções'],
        );
    } finally {
        // o emissor grava o PDF no volume real (`storage/app/rpa/improbidade/…`), fora do fake
        $dir = storage_path('app/rpa/improbidade');
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }

    $bloco = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['improbidade'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('6A99.E6FF.27E0.B039')
        ->and($bloco['certidao_oficial'])->toBeTrue()
        ->and($bloco['arquivo_rpa'] ?? null)->toStartWith('rpa/improbidade/');

    // 🔴 Prova da correção do `CnjCertidaoEmissor`: o job LEU o PDF oficial do volume
    // (`storage/app/rpa/improbidade/…`, via `ComprovanteArquivador::adotarArquivoDoRpa`) e o
    // adotou para `comprovantes/{user}/`. Antes da correção o emissor gravava no disco `local`
    // (raiz `storage/app/private`), o `realpath` do adotador falhava e `arquivo_path` nunca vinha.
    expect($bloco['arquivo_path'] ?? null)->toStartWith('comprovantes/'.$userId.'/');
    Storage::disk('local')->assertExists($bloco['arquivo_path']);

    // 🔴 Fix round 2: a certidão OFICIAL adotada vence a evidência SINTÉTICA de "nada consta" que o
    // job geraria (ProcessarConsultaJob.php:873, fonte de lista com `nada_consta`). `comprovante_arquivo`
    // aponta para o MESMO PDF adotado (`arquivo_path`) e `comprovante_sintetico` fica ausente.
    expect($bloco['comprovante_arquivo'] ?? null)->toBe($bloco['arquivo_path'])
        ->and(array_key_exists('comprovante_sintetico', $bloco) ? $bloco['comprovante_sintetico'] : false)->toBeFalsy();
    Storage::disk('local')->assertExists($bloco['comprovante_arquivo']);
});
