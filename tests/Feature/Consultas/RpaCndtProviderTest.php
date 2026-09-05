<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaResultado;
use App\Models\SaldoTransacao;
use App\Services\Consultas\Fontes\CndtFonte;
use App\Services\Consultas\Providers\RpaCndtProvider;
use App\Services\Rpa\CndtDisponibilidade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * CNDT (TST) pelo contêiner de RPA — o lado Laravel da F2 (`docs/plataforma/rpa/cndt-tst.md`).
 *
 * Nenhum teste toca no tribunal nem no CapSolver de verdade. O que se prende:
 *
 *  1. `data[0]` do provider bate com o que `CndtFonte::mapearSucesso` lê — a fonte NÃO muda
 *     (decisão do Felipe: uma chave `cndt` só, RPA por baixo).
 *  2. "Positiva com Efeitos de Negativa" é REGULAR — nunca acusa "consta".
 *  3. `classe` nula = `fatal` (estorna), jamais "negativa" por omissão.
 *  4. OCR falhando as N tentativas → `retry`, `billable=false`, nada cobrado.
 *  5. ramo reCAPTCHA → `retry` (contingência da origem, é recuperável), não `fatal`.
 *  6. a flag `cndt_provider` não muda o shape do bloco.
 *  7. exercício PELO MOTOR (`ProcessarConsultaJob::dispatchSync`) — playbook §6.1.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.cndt.permitir_emissao', true);
    config()->set('rpa.cndt.tentativas_captcha', 3);
    config()->set('rpa.cndt.validade_dias', 180);
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    config()->set('services.capsolver.key', 'chave-ocr');
    config()->set('services.capsolver.intervalo_segundos', 1);
    config()->set('services.capsolver.espera_maxima_segundos', 5);
    config()->set('consultas.fontes.cndt', 0.40);
    config()->set('rpa.cndt.falhas_para_abrir', 3);
    config()->set('rpa.cndt.janela_reabrir_min', 10);

    // O disjuntor vive em cache (driver `array` no teste, persiste no processo). Zera para um
    // teste não herdar o breaker aberto por outro.
    (new CndtDisponibilidade)->fechar();
});

/**
 * Texto de um PDF da CNDT como o `textoDoPdf` do contêiner entrega — frase do veredito + "Certidão
 * nº" no meio de ruído que NÃO pode casar a regex do número (data d/m/Y, a Lei 12.440/2011).
 * `$numero` nulo = PDF sem número reconhecível.
 */
function textoPdfCndt(string $classe, ?string $numero): string
{
    $titulo = match ($classe) {
        'NEGATIVA' => 'CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS',
        'POSITIVA_COM_EFEITO_NEGATIVA' => 'CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS EM NOME DE FULANO, COM EFEITOS DE NEGATIVA',
        default => 'CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS',
    };

    return 'PODER JUDICIÁRIO JUSTIÇA DO TRABALHO '.$titulo.' '
        .'Nome: EMPRESA EXEMPLO LTDA CNPJ: 19.131.243/0001-97 '
        .($numero !== null ? "Certidão nº: {$numero} " : '')
        .'Expedição: 01/09/2026, às 10:15:33. Validade: 27/02/2027 (cento e oitenta dias). '
        .'Certidão emitida com base no art. 642-A da CLT, acrescentado pela Lei nº 12.440/2011.';
}

/** Respostas felizes: desafio → OCR → emissão com a `classe` pedida. */
function fakeCndtFeliz(string $classe = 'NEGATIVA', ?string $numero = '73893848/2026'): void
{
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'SUCESSO',
            'sessao' => 'sessao-cndt-1',
            'ramoCaptcha' => 'proprio',
            'tokenDesafio' => str_repeat('a', 192),
            'imagemBase64' => 'AQIDBA==',
            'imagemMime' => 'image/jpeg',
        ]),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'x4f9a']]),
        'rpa:3000/cndt/emitir' => Http::response([
            'estado' => 'SUCESSO',
            'resultado' => [
                'classe' => $classe,
                'regular' => $classe !== 'POSITIVA',
                // F5: o contêiner entrega o TEXTO do PDF; o número é extraído no Laravel.
                'textoPdf' => textoPdfCndt($classe, $numero),
                'pdfCaminhoLaravel' => 'rpa/cndt/cndt__certidao__x.pdf',
            ],
        ]),
    ]);
}

it('NEGATIVA: o data[0] do provider alimenta mapearSucesso sem a fonte mudar', function () {
    fakeCndtFeliz('NEGATIVA', '73893848/2026');

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeTrue()
        ->and($resp->price)->toBe(0.40);

    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['conseguiu_emitir'])->toBeTrue()
        // F5: número extraído do TEXTO do PDF pela regex canônica da CndtFonte
        ->and($bloco['certidao_codigo'])->toBe('73893848/2026')
        ->and($bloco['validador_url'])->toBe('https://cndt-certidao.tst.jus.br/inicio.faces')
        ->and($bloco['data_validade'])->not->toBeNull()
        ->and($bloco['arquivo_rpa'])->toBe('rpa/cndt/cndt__certidao__x.pdf');
});

it('F5: o número da certidão sai do texto do PDF — data e Lei 12.440/2011 não confundem', function () {
    fakeCndtFeliz('NEGATIVA', '73899123/2026');

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($bloco['certidao_codigo'])->toBe('73899123/2026');
});

it('F5: PDF sem número reconhecível ainda é sucesso, mas sem certidao_codigo nem validador_url', function () {
    fakeCndtFeliz('NEGATIVA', null);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($resp->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['certidao_codigo'])->toBeNull()
        ->and($bloco)->not->toHaveKey('validador_url');
});

it('F5: contêiner ainda não reconstruído (só certidaoCodigo, sem textoPdf) — o número ainda passa', function () {
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'SUCESSO', 'sessao' => 's1', 'ramoCaptcha' => 'proprio',
            'imagemBase64' => 'AQID', 'tokenDesafio' => 'tok',
        ]),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'rpa:3000/cndt/emitir' => Http::response([
            'estado' => 'SUCESSO',
            'resultado' => ['classe' => 'NEGATIVA', 'certidaoCodigo' => '73893848/2026', 'pdfCaminhoLaravel' => 'rpa/cndt/x.pdf'],
        ]),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($resp->status)->toBe('sucesso')
        ->and($bloco['certidao_codigo'])->toBe('73893848/2026');
});

it('POSITIVA COM EFEITO DE NEGATIVA é regular e não acusa consta', function () {
    fakeCndtFeliz('POSITIVA_COM_EFEITO_NEGATIVA');

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($resp->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('Positiva com Efeitos de Negativa')
        // não é negativa, mas TAMBÉM não é a "Positiva" que acusa
        ->and($bloco['conseguiu_emitir'])->toBeFalse();
});

it('classe nula vira fatal, nunca negativa por omissão', function () {
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'SUCESSO', 'sessao' => 's1', 'ramoCaptcha' => 'proprio',
            'imagemBase64' => 'AQID', 'tokenDesafio' => 'tok',
        ]),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'rpa:3000/cndt/emitir' => Http::response([
            'estado' => 'SUCESSO',
            'resultado' => ['classe' => null, 'textoPdf' => 'página de erro sem título de certidão', 'pdfCaminhoLaravel' => 'rpa/cndt/x.pdf'],
        ]),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->billable)->toBeFalse();

    // a fonte não inventa bloco a partir de um status que não é sucesso
    expect((new CndtFonte)->normalizar($resp->raw, $resp->status))->toBe([]);
});

it('OCR falha as N tentativas: retry, billable false, nada cobrado', function () {
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'SUCESSO', 'sessao' => 's1', 'ramoCaptcha' => 'proprio',
            'imagemBase64' => 'AQID', 'tokenDesafio' => 'tok',
        ]),
        // OCR nunca resolve
        'capsolver.test/createTask' => Http::response(['errorId' => 1, 'errorDescription' => 'UNSOLVABLE']),
        'rpa:3000/cndt/descartar' => Http::response(['ok' => true]),
        'rpa:3000/cndt/emitir' => Http::response([], 500), // nem deve ser chamado
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->foiFaturada())->toBeFalse();

    // pegou um desafio novo a cada tentativa e nunca chamou o emitir
    Http::assertSentCount(9); // 3 x (desafio + createTask + descartar)
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/cndt/emitir'));
});

it('rpa.cndt.ocr_provider=2captcha roteia o OCR para o 2Captcha', function () {
    config()->set('rpa.cndt.ocr_provider', '2captcha');
    config()->set('services.twocaptcha.base_url', 'https://2captcha.test');
    config()->set('services.twocaptcha.key', 'chave-2c');
    config()->set('services.twocaptcha.intervalo_segundos', 1);
    config()->set('services.twocaptcha.espera_maxima_segundos', 5);

    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'SUCESSO', 'sessao' => 's1', 'ramoCaptcha' => 'proprio',
            'imagemBase64' => 'AQID', 'tokenDesafio' => 'tok',
        ]),
        '2captcha.test/createTask' => Http::response(['taskId' => 't1']),
        '2captcha.test/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['text' => 'wbuh6w']]),
        'capsolver.test/*' => Http::response([], 500), // não pode ser tocado
        'rpa:3000/cndt/emitir' => Http::response([
            'estado' => 'SUCESSO',
            'resultado' => ['classe' => 'NEGATIVA', 'textoPdf' => textoPdfCndt('NEGATIVA', '73899000/2026'), 'pdfCaminhoLaravel' => 'rpa/cndt/x.pdf'],
        ]),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('sucesso');
    Http::assertSent(fn ($r) => str_contains($r->url(), '2captcha.test/createTask'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'capsolver'));
});

it('ramo reCAPTCHA da origem vira retry, não fatal', function () {
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'FALHA',
            'codigo' => 'CAPTCHA_VISIVEL',
            'mensagem' => 'a CNDT está servindo o ramo de captcha "recaptcha"',
        ], 409),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse();
});

it('layout mudado (FORMA_INESPERADA) vira fatal — defeito nosso, não do participante', function () {
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'FALHA',
            'codigo' => 'FORMA_INESPERADA',
            'mensagem' => 'a view de emissão não montou',
        ], 200),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('fatal');
});

it('documento inválido no alvo é fatal (estorna), nunca erro_participante', function () {
    Http::fake();

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '123']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->billable)->toBeFalse();

    Http::assertNothingSent();
});

it('a flag cndt_provider troca o provider mas não o shape do bloco', function () {
    expect((new CndtFonte)->provider())->toBe('infosimples');

    config()->set('consultas.cndt_provider', 'rpa_cndt');
    expect((new CndtFonte)->provider())->toBe('rpa_cndt');

    // mesmo data[0], normalização idêntica pelas duas flags
    fakeCndtFeliz('NEGATIVA', '73893848/2026');
    $raw = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197'])->raw;

    config()->set('consultas.cndt_provider', 'infosimples');
    $comInfosimples = (new CndtFonte)->normalizar($raw, 'sucesso');

    config()->set('consultas.cndt_provider', 'rpa_cndt');
    $comRpa = (new CndtFonte)->normalizar($raw, 'sucesso');

    expect($comRpa)->toBe($comInfosimples)
        ->and($comRpa['cndt']['status'])->toBe('Negativa');
});

it('roda PELO MOTOR: dispatchSync fecha a consulta sem cobrar duas vezes', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    // F3: com o provider flipado, o gate de `pronta()` é o do contêiner de RPA, não o do InfoSimples.
    config()->set('consultas.cndt_provider', 'rpa_cndt');
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'rpa-tok');

    fakeCndtFeliz('NEGATIVA', '73893848/2026');

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cndt',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta', 'Certidões Federais'],
    );

    $r = ConsultaResultado::where('consulta_lote_id', $loteId)->first();

    expect($r)->not->toBeNull()
        ->and($r->resultado_dados['cndt']['status'])->toBe('Negativa')
        ->and($r->resultado_dados['cndt']['conseguiu_emitir'])->toBeTrue();

    // a origem foi consultada exatamente uma vez (sem re-bater por reexecução do job)
    Http::assertSentCount(3); // desafio + createTask + emitir
    expect(SaldoTransacao::where('user_id', $userId)->count())->toBe(0);
});

it('o PDF emitido volta no resultado da consulta como comprovante (adotado do volume do RPA)', function () {
    Storage::fake('local');

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.cndt_provider', 'rpa_cndt');
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'rpa-tok');

    // o contêiner grava o PDF no volume compartilhado (storage/app/rpa/..., lido direto por
    // `file_get_contents`, fora do disco fake) e devolve o caminho; simulamos esse arquivo.
    $relativo = 'rpa/cndt/cndt__certidao__x.pdf';
    $absoluto = storage_path('app/'.$relativo);
    @mkdir(dirname($absoluto), 0777, true);
    file_put_contents($absoluto, "%PDF-1.4\nCERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS\n%%EOF");

    fakeCndtFeliz('NEGATIVA', '73893848/2026'); // pdfCaminhoLaravel === $relativo

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId,
        alvoTipo: 'participante',
        alvoId: $participanteId,
        userId: $userId,
        tabId: 'tab-cndt',
        consultasIncluidas: ['cndt'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ'],
        etapas: ['Preparando consulta', 'Certidões Federais'],
    );

    @unlink($absoluto);

    $d = ConsultaResultado::where('consulta_lote_id', $loteId)->first()->resultado_dados['cndt'];

    // adotado para comprovantes/{user}/ E espelhado como comprovante da consulta — é o que o
    // `ResultadoDetalhePresenter::comprovanteUrl` procura para montar o link no card.
    expect($d['arquivo_path'] ?? null)->not->toBeNull()
        ->and($d['comprovante_arquivo'] ?? null)->toBe($d['arquivo_path'])
        ->and($d['comprovante_arquivo'])->toStartWith('comprovantes/'.$userId.'/');
});

/*
|--------------------------------------------------------------------------
| Disjuntor próprio da CNDT (Frente 2 — alta disponibilidade)
|--------------------------------------------------------------------------
| Sem fallback automático para a revenda InfoSimples: quando o TST/2Captcha degrada, a fonte PARA
| (marca INDISPONÍVEL sem cobrar) e volta sozinha quando a janela vence. Virar para o InfoSimples
| continua sendo decisão humana (`CONSULTAS_CNDT_PROVIDER=infosimples`).
*/

it('disjuntor: layout quebrado (SELETOR_AUSENTE) abre na 1ª e a consulta seguinte nem toca o contêiner', function () {
    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'FALHA', 'codigo' => 'SELETOR_AUSENTE', 'mensagem' => 'campo #idCampoResposta não existe',
        ], 200),
    ]);

    $primeira = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    expect($primeira->status)->toBe('fatal');
    expect((new CndtDisponibilidade)->degradada())->toBeTrue();

    // a 2ª consulta é barrada ANTES de qualquer chamada: retry sem cobrar, sem OCR, sem TST
    Http::fake();
    $segunda = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($segunda->status)->toBe('retry')
        ->and($segunda->billable)->toBeFalse();
    Http::assertNothingSent();
});

it('disjuntor: uma falha transitória isolada NÃO abre — precisa de N seguidas', function () {
    config()->set('rpa.cndt.falhas_para_abrir', 3);

    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'FALHA', 'codigo' => 'FONTE_EM_MANUTENCAO', 'mensagem' => 'GET /inicio.faces devolveu HTTP 503',
        ], 200),
    ]);

    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    expect((new CndtDisponibilidade)->degradada())->toBeFalse();

    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    expect((new CndtDisponibilidade)->degradada())->toBeFalse();

    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    expect((new CndtDisponibilidade)->degradada())->toBeTrue()
        ->and((new CndtDisponibilidade)->motivo())->toBe('FONTE_EM_MANUTENCAO');
});

it('disjuntor: um sucesso zera o streak e fecha o disjuntor', function () {
    config()->set('rpa.cndt.falhas_para_abrir', 3);
    $breaker = new CndtDisponibilidade;

    $breaker->registrarFalha('FONTE_EM_MANUTENCAO');
    $breaker->registrarFalha('FONTE_EM_MANUTENCAO');
    expect($breaker->falhasSeguidas())->toBe(2);

    fakeCndtFeliz('NEGATIVA', '73893848/2026');
    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($breaker->falhasSeguidas())->toBe(0)
        ->and($breaker->degradada())->toBeFalse();
});

it('disjuntor: OCR esgotado em todas as tentativas conta como falha transitória', function () {
    config()->set('rpa.cndt.falhas_para_abrir', 2);

    Http::fake([
        'rpa:3000/cndt/desafio' => Http::response([
            'estado' => 'SUCESSO', 'sessao' => 's1', 'ramoCaptcha' => 'proprio',
            'imagemBase64' => 'AQID', 'tokenDesafio' => 'tok',
        ]),
        'capsolver.test/createTask' => Http::response(['errorId' => 1, 'errorDescription' => 'UNSOLVABLE']),
        'rpa:3000/cndt/descartar' => Http::response(['ok' => true]),
    ]);

    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect((new CndtDisponibilidade)->degradada())->toBeTrue()
        ->and((new CndtDisponibilidade)->motivo())->toBe('OCR_ESGOTADO');
});
