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
 * CNDT (TST) por HTTP direto — `docs/provedores/tst/cndt-tst.md`.
 *
 * ⚠️ **Reescrito em 2026-09-05, quando a origem trocou de stack.** O TST substituiu o JSF 1.2 +
 * RichFaces por uma API JSON stateless, e a emissão deixou de precisar de navegador: os fakes agora
 * apontam para `cndt-certidao.tst.jus.br/api/*`, não para as rotas do contêiner. O que se prende é
 * o mesmo de antes — só o transporte mudou.
 *
 *  1. `data[0]` do provider bate com o que `CndtFonte::mapearSucesso` lê — a fonte NÃO muda
 *     (decisão do Felipe: uma chave `cndt` só, o caminho por baixo é detalhe).
 *  2. "Positiva com Efeitos de Negativa" é REGULAR — nunca acusa "consta".
 *  3. classe ilegível = `fatal` (estorna), jamais "negativa" por omissão.
 *  4. OCR falhando as N tentativas → `retry`, `billable=false`, nada cobrado.
 *  5. `400` da origem (captcha recusado) → desafio novo; `422` (documento) → `fatal`.
 *  6. a flag `cndt_provider` não muda o shape do bloco.
 *  7. exercício PELO MOTOR (`ProcessarConsultaJob::dispatchSync`) — playbook §6.1.
 */
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('rpa.cndt.permitir_emissao', true);
    config()->set('rpa.cndt.tentativas_captcha', 3);
    config()->set('rpa.cndt.validade_dias', 180);
    config()->set('rpa.cndt.ocr_provider', 'capsolver');
    config()->set('services.capsolver.base_url', 'https://capsolver.test');
    config()->set('services.capsolver.key', 'chave-ocr');
    config()->set('services.capsolver.intervalo_segundos', 1);
    config()->set('services.capsolver.espera_maxima_segundos', 5);
    config()->set('consultas.fontes.cndt', 0.40);
    config()->set('rpa.cndt.falhas_para_abrir', 3);
    config()->set('rpa.cndt.janela_reabrir_min', 10);

    // 🔴 Nenhum teste pode tocar o TST de verdade. `Http::fake([...])` por padrão deixa a URL não
    // casada ir para a REDE — foi o que travou a suíte na primeira execução deste arquivo depois
    // da troca de transporte (as chamadas novas escapavam para o tribunal e esperavam o timeout).
    Http::preventStrayRequests();

    // O disjuntor vive em cache (driver `array` no teste, persiste no processo). Zera para um
    // teste não herdar o breaker aberto por outro.
    (new CndtDisponibilidade)->fechar();
});

/**
 * Um PDF da CNDT como o TST realmente entrega: literais de texto dentro de um stream
 * `FlateDecode`, em WinAnsi (byte único, NÃO UTF-8).
 *
 * 🔴 Montado assim de propósito. Fixture com o texto já em UTF-8 limpo passaria mesmo com o parser
 * quebrado — e foi exatamente esse tipo de fixture complacente que deixou a grafia errada
 * ("COM EFEITOS DE NEGATIVA", no plural) sobreviver no contrato até morder em produção.
 */
function pdfCndt(string $titulo, ?string $numero = '73893848/2026'): string
{
    $texto = 'PODER JUDICIÁRIO JUSTIÇA DO TRABALHO '.$titulo
        .' Nome: EMPRESA EXEMPLO LTDA CNPJ: 19.131.243/0001-97 '
        .($numero !== null ? "Certidão nº: {$numero} " : '')
        .'Expedição: 05/09/2026, às 10:15:33 Validade: 04/03/2027 - 180 (cento e oitenta) dias. '
        .'Certidão emitida com base no art. 642-A da CLT, acrescentado pela Lei nº 12.440/2011.';

    $conteudo = '';
    foreach (explode(' ', $texto) as $palavra) {
        $conteudo .= '('.str_replace(['(', ')'], ['\\(', '\\)'], $palavra).')Tj ';
    }

    $stream = gzcompress(mb_convert_encoding($conteudo, 'Windows-1252', 'UTF-8'), 9);

    return "%PDF-1.5\n1 0 obj\n<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n".$stream."\nendstream\nendobj\n%%EOF\n";
}

/** Os três títulos legais, com a grafia MEDIDA na origem (singular no "EFEITO"). */
function tituloCndt(string $classe): string
{
    return match ($classe) {
        'NEGATIVA' => 'CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS',
        'POSITIVA_COM_EFEITO_NEGATIVA' => 'CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS COM EFEITO DE NEGATIVA',
        default => 'CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS',
    };
}

/** Respostas felizes: `GET /api/captcha` → OCR → `POST /api/certidao` devolvendo o PDF. */
function fakeCndtFeliz(string $classe = 'NEGATIVA', ?string $numero = '73893848/2026'): void
{
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response([
            'token' => str_repeat('a', 106),
            'imagem' => base64_encode('bytes-do-jpeg'),
            'audio' => null,
        ]),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'x4f9a']]),
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response(
            pdfCndt(tituloCndt($classe), $numero), 200, ['Content-Type' => 'application/pdf'],
        ),
    ]);
}

it('NEGATIVA: o data[0] do provider alimenta mapearSucesso sem a fonte mudar', function () {
    fakeCndtFeliz('NEGATIVA', '73893848/2026');

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeTrue()
        // Custo NOSSO (1 solve de OCR), nunca o preço de venda de `consultas.fontes.cndt`.
        ->and($resp->price)->toBe(0.005);

    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['conseguiu_emitir'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('73893848/2026')
        ->and($bloco['data_validade'])->not->toBeNull()
        ->and($bloco['arquivo_rpa'])->toStartWith('rpa/cndt/');
});

it('manda o documento MASCARADO e a resposta do OCR em minúscula, como a origem exige', function () {
    fakeCndtFeliz('NEGATIVA');

    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), '/api/certidao')
            && $r['cpfCnpj'] === '19.131.243/0001-97'
            && $r['resposta'] === 'x4f9a'
            // 🔴 `email` nulo sempre: preenchido, a origem ENVIA a certidão por e-mail em vez de
            // devolver o PDF — e o cliente ficaria sem comprovante na conta.
            && $r['email'] === null;
    });
});

it('CPF de 11 dígitos também sai mascarado', function () {
    fakeCndtFeliz('NEGATIVA');

    (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cpf' => '08674441939']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/api/certidao') && $r['cpfCnpj'] === '086.744.419-39');
});

it('o número da certidão sai do texto do PDF — data e Lei 12.440/2011 não confundem', function () {
    fakeCndtFeliz('NEGATIVA', '73899123/2026');

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect((new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt']['certidao_codigo'])->toBe('73899123/2026');
});

it('PDF sem número reconhecível ainda é sucesso, mas sem certidao_codigo nem validador_url', function () {
    fakeCndtFeliz('NEGATIVA', null);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($resp->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['certidao_codigo'])->toBeNull()
        ->and($bloco)->not->toHaveKey('validador_url');
});

/**
 * 🔴 O caso que motivou a reescrita. Com a grafia plural do contrato antigo, este PDF era lido como
 * "Positiva" pura e o alvo — REGULAR, com débito garantido ou suspenso — saía acusado de "consta".
 */
it('POSITIVA COM EFEITO DE NEGATIVA é regular e não acusa consta', function () {
    fakeCndtFeliz('POSITIVA_COM_EFEITO_NEGATIVA');

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);
    $bloco = (new CndtFonte)->normalizar($resp->raw, 'sucesso')['cndt'];

    expect($resp->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('Positiva com Efeitos de Negativa')
        // não é negativa, mas TAMBÉM não é a "Positiva" que acusa
        ->and($bloco['conseguiu_emitir'])->toBeFalse();
});

it('PDF ilegível vira fatal, nunca negativa por omissão', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response(
            pdfCndt('PÁGINA DE ERRO SEM TÍTULO DE CERTIDÃO', null), 200, ['Content-Type' => 'application/pdf'],
        ),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->billable)->toBeFalse();

    // a fonte não inventa bloco a partir de um status que não é sucesso
    expect((new CndtFonte)->normalizar($resp->raw, $resp->status))->toBe([]);
});

it('OCR falha as N tentativas: retry, billable false, nada cobrado', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        // OCR nunca resolve
        'capsolver.test/createTask' => Http::response(['errorId' => 1, 'errorDescription' => 'UNSOLVABLE']),
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response([], 500), // nem deve ser chamado
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse()
        ->and($resp->foiFaturada())->toBeFalse();

    // pegou um desafio novo a cada tentativa e nunca tentou emitir. Sem `descartar`: a origem é
    // stateless, não há sessão pendurada para devolver.
    Http::assertSentCount(6); // 3 x (captcha + createTask)
    Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/certidao'));
});

it('400 da origem (captcha recusado) pega desafio novo e a volta seguinte emite', function () {
    $tentativa = 0;

    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'cndt-certidao.tst.jus.br/api/certidao' => function () use (&$tentativa) {
            // A grafia é a medida na origem em 2026-09-05.
            return ++$tentativa === 1
                ? Http::response(['erro' => 'A resposta informada é incorreta'], 400)
                : Http::response(pdfCndt(tituloCndt('NEGATIVA')), 200, ['Content-Type' => 'application/pdf']);
        },
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('sucesso')
        ->and($tentativa)->toBe(2);

    // o disjuntor NÃO abre por captcha errado — é o caminho normal, não sinal de fonte doente
    expect((new CndtDisponibilidade)->degradada())->toBeFalse();
});

it('422 da origem (documento recusado) vira fatal e NÃO degrada a fonte', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response(['erro' => 'O CNPJ / CPF informado é inválido.'], 422),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '11111111111111']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->billable)->toBeFalse();

    // 🔴 Um alvo com dígito verificador ruim não pode tirar a CNDT da venda para todo mundo.
    expect((new CndtDisponibilidade)->degradada())->toBeFalse();
});

it('rpa.cndt.ocr_provider=2captcha roteia o OCR para o 2Captcha', function () {
    config()->set('rpa.cndt.ocr_provider', '2captcha');
    config()->set('services.twocaptcha.base_url', 'https://2captcha.test');
    config()->set('services.twocaptcha.key', 'chave-2c');
    config()->set('services.twocaptcha.intervalo_segundos', 1);
    config()->set('services.twocaptcha.espera_maxima_segundos', 5);

    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        '2captcha.test/createTask' => Http::response(['taskId' => 't1']),
        '2captcha.test/getTaskResult' => Http::response(['status' => 'ready', 'solution' => ['text' => 'wbuh6w']]),
        'capsolver.test/*' => Http::response([], 500), // não pode ser tocado
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response(
            pdfCndt(tituloCndt('NEGATIVA')), 200, ['Content-Type' => 'application/pdf'],
        ),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('sucesso');
    Http::assertSent(fn ($r) => str_contains($r->url(), '2captcha.test/createTask'));
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'capsolver'));
});

it('contrato do captcha mudado (sem token/imagem) vira fatal — defeito nosso, não do participante', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['mensagem' => 'ok']), // sem token nem imagem
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('fatal');
});

it('origem fora do ar (5xx) vira retry, não fatal', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response('indisponível', 503),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('retry')
        ->and($resp->billable)->toBeFalse();
});

it('trava de emissão fechada recusa antes de tocar a origem', function () {
    // 🔴 A trava vivia no contêiner. Com ele fora do caminho, a guarda é do Laravel — sem ela, a
    // fonte emitiria de verdade num sistema de tribunal com o toggle marcado como desligado.
    config()->set('rpa.cndt.permitir_emissao', false);
    Http::fake();

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '19131243000197']);

    expect($resp->status)->toBe('fatal')
        ->and($resp->billable)->toBeFalse();
    Http::assertNothingSent();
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

/**
 * ⚠️ Sem `rpa.ativo`/`rpa.token` de propósito: desde 2026-09-05 a fonte não passa pelo contêiner, e
 * `CndtFonte::pronta()` deixou de exigi-los. Se este teste voltar a precisar deles, o acoplamento
 * ao RPA foi reintroduzido em algum lugar.
 */
it('roda PELO MOTOR: dispatchSync fecha a consulta sem cobrar duas vezes', function () {
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.cndt_provider', 'rpa_cndt');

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
    Http::assertSentCount(3); // captcha + createTask + certidao
    expect(SaldoTransacao::where('user_id', $userId)->count())->toBe(0);
});

it('o PDF emitido volta no resultado da consulta como comprovante', function () {
    Storage::fake('local');

    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    config()->set('consultas.cndt_provider', 'rpa_cndt');
    config()->set('consultas.comprovantes.arquivar', true);

    // 🔴 O provider grava o PDF em `storage/app/rpa/…` (fora do disco fake, lido por
    // `file_get_contents`) e o job o ADOTA de lá. Antes quem gravava era o contêiner, no mesmo
    // caminho — a convenção sobreviveu à troca de transporte justamente para o job não mudar.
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

it('disjuntor: contrato quebrado abre na 1ª e a consulta seguinte nem toca a origem', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['sem' => 'contrato']),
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

it('422 afirma que a ORIGEM RESPONDEU — o breaker genérico não pode contar recusa de alvo', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response(['token' => 'tok', 'imagem' => 'AQID']),
        'capsolver.test/createTask' => Http::response(['errorId' => 0, 'solution' => ['text' => 'abcd']]),
        'cndt-certidao.tst.jus.br/api/certidao' => Http::response(['erro' => 'O CNPJ / CPF informado é inválido.'], 422),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '11111111111111']);

    // O `CndtDisponibilidade` já ignorava este código; o `FonteSaudeService` genérico não sabia
    // disso e contava o voto assim mesmo, porque robô próprio nunca é `billable`. Quem sabe que a
    // origem falou é o provider — então é ele que declara.
    expect($resp->origemRespondeu)->toBeTrue()
        ->and($resp->status)->toBe('fatal');
});

it('origem inalcançável NÃO afirma que respondeu — transporte caído continua votando', function () {
    Http::fake([
        'cndt-certidao.tst.jus.br/api/captcha' => Http::response('', 504),
    ]);

    $resp = (new RpaCndtProvider)->consultar('tribunal/tst/cndt', ['cnpj' => '11111111111111']);

    expect($resp->origemRespondeu)->not->toBeTrue();
});
