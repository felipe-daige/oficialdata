<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Fontes\Advocacia\Trt15PjeConsultaApiPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trt24PjeConsultaApiPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trt24PjeConsultaApiSegundoGrauFonte;
use App\Services\Consultas\Providers\PjeConsultaApiProvider;
use Illuminate\Support\Facades\Http;

/**
 * `pje-consulta-api` — a API pública do PJe da Justiça do Trabalho. Contrato MEDIDO em 2026-09-02.
 *
 * As fixtures são a resposta REAL da origem, com uma única edição: os CPF/CNPJ das partes foram
 * trocados por documentos sintéticos. O resto — inclusive os nomes abreviados, que é como o
 * tribunal publica — está como veio.
 *
 * Cada caso aqui é uma armadilha que custou medição:
 *
 *  1. **O captcha recusado devolve `200` com um desafio NOVO no corpo**, no lugar onde a ficha
 *     deveria estar. Quem olha só o status HTTP grava "processo não encontrado" para processo que
 *     existe — e o `dadosbasicos` já tinha provado que existe.
 *  2. **O `dadosbasicos` é NACIONAL, a ficha não.** Qualquer host de TRT resolve o número de
 *     qualquer outro e devolve `200` com `integracaoExterna`. Pedir a ficha ali devolve
 *     `404 CPU-003` — depois de o captcha já ter sido comprado.
 *  3. **A ficha é endereçada pelo `id`, nunca pelo número** (`500 ARQ-505` pelo número). É por
 *     isso que os três saltos não podem virar dois.
 *  4. **O grau é CABEÇALHO** (`X-Grau-Instancia`), não caminho: os dois graus moram no mesmo host.
 *  5. **Só por número.** `aceitaBuscaPorDocumento()` é `false` e é medido — `consultaterceiros`
 *     aceita CPF/CNPJ mas exige login.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', [
        'trt24_pje_consulta_api_primeiro_grau',
        'trt24_pje_consulta_api_segundo_grau',
        'trt15_pje_consulta_api_primeiro_grau',
    ]);
    config()->set('consultas.providers.pje_consulta_api.portais.trt24', ['url' => 'https://trt24.test']);
    config()->set('consultas.providers.pje_consulta_api.custo_captcha', 0.015);
    // Sem saída residencial no teste: o que se exercita é o contrato, não a rota de rede.
    config()->set('rpa.proxy_residencial.ativo', false);
});

function pjeApiFixture(string $nome): array
{
    return json_decode(file_get_contents(base_path("tests/Fixtures/PjeConsultaApi/{$nome}.json")), true);
}

/** O solver que sempre acerta — o que se testa aqui é o fluxo, não o OCR. */
function pjeApiSolverOk(string $resposta = 'nd9mt3'): TwoCaptcha
{
    return new class($resposta) extends TwoCaptcha
    {
        public function __construct(private readonly string $texto)
        {
            parent::__construct('chave-de-teste');
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            return $this->texto;
        }
    };
}

/** O solver que desiste — 2Captcha fora do ar, cota estourada, imagem ilegível. */
function pjeApiSolverFalha(): TwoCaptcha
{
    return new class extends TwoCaptcha
    {
        public function __construct()
        {
            parent::__construct('chave-de-teste');
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            return null;
        }
    };
}

function pjeApiProvider(?TwoCaptcha $solver = null): PjeConsultaApiProvider
{
    return new PjeConsultaApiProvider(
        new App\Services\Consultas\PjeConsultaApi\FichaParser,
        $solver ?? pjeApiSolverOk(),
    );
}

it('lê a ficha inteira nos três saltos, e cobra um captcha', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response(pjeApiFixture('dadosbasicos')),
        'trt24.test/pje-consulta-api/api/captcha*' => Http::response(pjeApiFixture('desafio')),
        'trt24.test/pje-consulta-api/api/processos/270889*' => Http::response(pjeApiFixture('ficha')),
    ]);

    $r = pjeApiProvider()->consultar('pje-consulta-api/trt24/primeiro-grau', [
        'processo' => '0024067-19.2020.5.24.0007',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.015);

    $p = $r->raw['data'][0]['processos'][0];

    expect($p['numero_processo'])->toBe('0024067-19.2020.5.24.0007')
        ->and($p['classe'])->toBe('ExProvAS')
        ->and($p['orgao_julgador'])->toBe('7ª Vara do Trabalho de Campo Grande')
        ->and($p['grau'])->toBe(1)
        ->and($p['data_distribuicao'])->toBe('2020-01-30')
        ->and($p['valor_acao'])->toBe(1626112.31)
        ->and($p['assunto'])->toBe('Execução Provisória')
        ->and($p['situacao'])->toBe('Aguardando apreciação pela instância superior');
});

/**
 * 🔴 O caso que separa esta família do PJe legado: lá a trilha vem cortada em 15 e a fonte precisa
 * imprimir "15 de 43". Aqui vem inteira, e o comprovante diz o número seco.
 */
it('traz a trilha completa, com documentos e expedientes separados', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response(pjeApiFixture('dadosbasicos')),
        'trt24.test/pje-consulta-api/api/captcha*' => Http::response(pjeApiFixture('desafio')),
        'trt24.test/pje-consulta-api/api/processos/270889*' => Http::response(pjeApiFixture('ficha')),
    ]);

    $fonte = new Trt24PjeConsultaApiPrimeiroGrauFonte;
    $r = pjeApiProvider()->consultar($fonte->slug(), ['processo' => '0024067-19.2020.5.24.0007']);
    $p = $r->raw['data'][0]['processos'][0];

    // Os eventos com peça juntada NÃO viajam dentro do texto do ato: o hash de deduplicação é
    // `data|texto`, e concatenar faria o mesmo ato mudar de identidade entre consultas.
    expect($p['documentos'])->not->toBeEmpty()
        ->and($p['documentos'][0])->toHaveKeys(['id', 'tipo', 'formato', 'data'])
        // `ciencia_em` é de onde o prazo corre — `criado_em` não é (CPC 224 §2º).
        ->and($p['expedientes'][0])->toHaveKeys(['destinatario', 'tipo', 'criado_em']);

    $movimentacoes = $fonte->movimentacoesDe($p);

    expect($movimentacoes)->not->toBeEmpty()
        ->and($movimentacoes[0]['data'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        // A origem quebra a linha NO MEIO da palavra ("Disponibilizado\n(a) o(a)"). Sem colapsar,
        // o texto entra partido e o diff acusa mudança que não houve.
        ->and($movimentacoes[0]['texto'])->not->toContain("\n");
});

/**
 * 🔴 A armadilha número 1: `200`, corpo no lugar certo, conteúdo errado.
 *
 * O `dadosbasicos` JÁ provou que o processo existe. Chamar isto de `nao_encontrado` apagaria
 * acervo do cliente — por isso é `retry`.
 */
it('trata desafio novo no corpo como retry, nunca como nada consta', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response(pjeApiFixture('dadosbasicos')),
        'trt24.test/pje-consulta-api/api/captcha*' => Http::response(pjeApiFixture('desafio')),
        // A origem devolve `200` com OUTRO desafio no lugar da ficha.
        'trt24.test/pje-consulta-api/api/processos/270889*' => Http::response(pjeApiFixture('desafio')),
    ]);

    $r = pjeApiProvider()->consultar('pje-consulta-api/trt24/primeiro-grau', [
        'processo' => '0024067-19.2020.5.24.0007',
    ]);

    expect($r->status)->toBe('retry')
        ->and($r->status)->not->toBe('nao_encontrado')
        // O token foi comprado do mesmo jeito: esconder isso faria a fonte parecer mais barata.
        ->and($r->price)->toBe(0.015);
});

/**
 * 🔴 A armadilha número 2, e ela custa dinheiro: o `dadosbasicos` é nacional, a ficha não.
 */
it('recusa processo de outra região ANTES de comprar captcha', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response(pjeApiFixture('dadosbasicos-outro-trt')),
        // Se o provider chegar aqui, o teste falha no custo — e é essa a asserção que importa.
        'trt24.test/pje-consulta-api/api/captcha*' => Http::response(pjeApiFixture('desafio')),
    ]);

    $r = pjeApiProvider()->consultar('pje-consulta-api/trt24/primeiro-grau', [
        'processo' => '0001270-53.2026.5.09.0008',
    ]);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->price)->toBe(0.0)
        ->and($r->mensagem)->toContain('TRT9');
});

it('fecha em nada consta, de graça, quando o tribunal responde 204', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response('', 204),
    ]);

    $r = pjeApiProvider()->consultar('pje-consulta-api/trt24/primeiro-grau', [
        'processo' => '0024067-19.2020.5.24.0007',
    ]);

    expect($r->status)->toBe('nao_encontrado')
        ->and($r->price)->toBe(0.0);
});

/** Sem token não se chuta: o palpite errado é indistinguível de ausência, e custa igual. */
it('não consulta quando o solver desiste', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response(pjeApiFixture('dadosbasicos')),
        'trt24.test/pje-consulta-api/api/captcha*' => Http::response(pjeApiFixture('desafio')),
        'trt24.test/pje-consulta-api/api/processos/270889*' => Http::response(pjeApiFixture('ficha')),
    ]);

    $r = pjeApiProvider(pjeApiSolverFalha())->consultar('pje-consulta-api/trt24/primeiro-grau', [
        'processo' => '0024067-19.2020.5.24.0007',
    ]);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
});

/** O grau é CABEÇALHO. Trocar este número é a diferença entre a Vara e o Gabinete. */
it('manda X-Grau-Instancia conforme o grau da fonte, no mesmo host', function () {
    Http::fake([
        'trt24.test/*' => Http::response(pjeApiFixture('dadosbasicos')),
    ]);

    foreach ([new Trt24PjeConsultaApiPrimeiroGrauFonte, new Trt24PjeConsultaApiSegundoGrauFonte] as $fonte) {
        pjeApiProvider()->consultar($fonte->slug(), ['processo' => '0024067-19.2020.5.24.0007']);
    }

    Http::assertSent(fn ($r) => $r->hasHeader('X-Grau-Instancia', '1'));
    Http::assertSent(fn ($r) => $r->hasHeader('X-Grau-Instancia', '2'));
});

it('exige o número e recusa busca por documento', function () {
    $fonte = new Trt24PjeConsultaApiPrimeiroGrauFonte;

    expect($fonte->aceitaNumeroProcesso())->toBeTrue()
        // 🔴 Medido: `consultaterceiros` aceita `cnpjParte` e devolve `400 SJT-004` sem login.
        // Declarar `true` faria a varredura queimar um captcha por grupo sem trazer processo.
        ->and($fonte->aceitaBuscaPorDocumento())->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '02558157000162']))->toBeFalse()
        ->and($fonte->aplicavelPara(['processo' => '0024067-19.2020.5.24.0007']))->toBeTrue()
        ->and($fonte->params(['processo' => '0024067-19.2020.5.24.0007', 'documento' => '02558157000162']))
        ->toBe(['processo' => '00240671920205240007']);

    $r = pjeApiProvider()->consultar($fonte->slug(), ['documento' => '02558157000162']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
});

/**
 * A terceira trava do `pronta()`: sem saída residencial a origem devolve `403` em todo caminho, e
 * uma fonte que só sabe dar `retry` não pode dizer ao roteador que cobre o tribunal.
 */
it('não fica pronta sem saída residencial, mesmo liberada e configurada', function () {
    $fonte = new Trt24PjeConsultaApiPrimeiroGrauFonte;

    expect($fonte->pronta())->toBeFalse();

    config()->set('rpa.proxy_residencial.ativo', true);

    expect($fonte->pronta())->toBeTrue();

    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect($fonte->pronta())->toBeFalse();
});

/** Portal não configurado é `retry` sem rede — TRT3 e TRT12 vivem exatamente aqui. */
it('não sai para a rede quando o tribunal não está configurado', function () {
    Http::fake();

    $r = pjeApiProvider()->consultar('pje-consulta-api/trt3/primeiro-grau', [
        'processo' => '0229600-45.1992.5.03.0005',
    ]);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('normaliza a ficha no bloco que a vitrine lê', function () {
    Http::fake([
        'trt24.test/pje-consulta-api/api/processos/dadosbasicos/*' => Http::response(pjeApiFixture('dadosbasicos')),
        'trt24.test/pje-consulta-api/api/captcha*' => Http::response(pjeApiFixture('desafio')),
        'trt24.test/pje-consulta-api/api/processos/270889*' => Http::response(pjeApiFixture('ficha')),
    ]);

    $fonte = new Trt24PjeConsultaApiPrimeiroGrauFonte;
    $r = pjeApiProvider()->consultar($fonte->slug(), ['processo' => '0024067-19.2020.5.24.0007']);

    $bloco = $fonte->normalizar($r->raw)[$fonte->chave()];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1);

    $linha = $bloco['registros'][0];

    // Toda coluna impressa precisa de rótulo: chave sem rótulo o presenter descarta em silêncio.
    expect(array_diff(array_keys($linha), array_keys($fonte->colunasComprovante())))->toBe([])
        ->and($linha['partes'])->toContain('no polo ativo')
        // 🔴 Número seco: escrever "8 de 8" sugeriria um corte que esta origem não faz.
        ->and($linha['total_movimentacoes'])->not->toContain(' de ');

    $negativa = $fonte->normalizar([], 'nao_encontrado')[$fonte->chave()];

    expect($negativa['nada_consta'])->toBeTrue()
        ->and($negativa['total_registros'])->toBe(0);
});

/**
 * O contrato que o `TribunalRouter` lê. Errar aqui não estoura: some do roteador em silêncio, que
 * é o pior jeito de uma cobertura não existir.
 */
it('declara o segmento CNJ e o grau de cada tribunal', function () {
    expect((new Trt24PjeConsultaApiPrimeiroGrauFonte)->tribunaisAtendidos())->toBe(['5.24'])
        ->and((new Trt24PjeConsultaApiPrimeiroGrauFonte)->grausAtendidos())->toBe([1])
        ->and((new Trt24PjeConsultaApiSegundoGrauFonte)->grausAtendidos())->toBe([2])
        ->and((new Trt15PjeConsultaApiPrimeiroGrauFonte)->tribunaisAtendidos())->toBe(['5.15'])
        ->and((new Trt24PjeConsultaApiPrimeiroGrauFonte)->siglaCurta())->toBe('TRT24-1')
        ->and((new Trt24PjeConsultaApiSegundoGrauFonte)->slug())->toBe('pje-consulta-api/trt24/segundo-grau')
        // Custa do NOSSO caixa: declarar 0.0 faria a vigilância precificar como grátis.
        ->and((new Trt24PjeConsultaApiPrimeiroGrauFonte)->custoCreditos())->toBe(0.015);
});

if (! function_exists('anubisJwt')) {
    function anubisJwt(int $exp): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        return $b64('{"alg":"EdDSA","typ":"JWT"}').'.'.$b64(json_encode(['action' => 'CHALLENGE', 'exp' => $exp, 'iat' => $exp - 604800])).'.assinatura';
    }
}

/**
 * 🔴 Anubis (TRT23, 2026-10): a origem devolve `200` em HTML no lugar do JSON. Sem tratar, o
 * `json()` vira null e a consulta parece "a origem não respondeu" — e, pior, um HTML não pode
 * nunca virar "nada consta".
 */
it('manda o passaporte do Anubis só no portal que o exige', function () {
    config()->set('consultas.providers.pje_consulta_api.portais.trt24', ['url' => 'https://trt24.test', 'anubis' => true]);
    $passaporte = new App\Services\Consultas\Anubis\PassaporteAnubis;
    $passaporte->guardar('trt24', 'techaro.lol-anubis-auth-x', anubisJwt(now()->addDays(7)->getTimestamp()));
    Http::fake(['trt24.test/*' => Http::response('', 204)]);

    (new PjeConsultaApiProvider(new App\Services\Consultas\PjeConsultaApi\FichaParser, pjeApiSolverOk(), $passaporte))
        ->consultar('pje-consulta-api/trt24/primeiro-grau', ['processo' => '0024067-19.2020.5.24.0007']);

    Http::assertSent(fn ($r) => str_starts_with($r->header('Cookie')[0] ?? '', 'techaro.lol-anubis-auth-x='));
});

it('não manda cookie em portal sem anubis', function () {
    Http::fake(['trt24.test/*' => Http::response('', 204)]);

    pjeApiProvider()->consultar('pje-consulta-api/trt24/primeiro-grau', ['processo' => '0024067-19.2020.5.24.0007']);

    Http::assertNotSent(fn ($r) => $r->hasHeader('Cookie'));
});

it('consulta sem cookie quando não há passaporte, e funciona se a origem não pedir prova', function () {
    config()->set('consultas.providers.pje_consulta_api.portais.trt24', ['url' => 'https://trt24.test', 'anubis' => true]);
    Http::fake(['trt24.test/*' => Http::response('', 204)]);

    $r = pjeApiProvider()->consultar('pje-consulta-api/trt24/primeiro-grau', ['processo' => '0024067-19.2020.5.24.0007']);

    expect($r->status)->toBe('nao_encontrado');
});

it('trata o desafio do Anubis como retry, invalida o passaporte e não compra captcha', function () {
    config()->set('consultas.providers.pje_consulta_api.portais.trt24', ['url' => 'https://trt24.test', 'anubis' => true]);
    $passaporte = new App\Services\Consultas\Anubis\PassaporteAnubis;
    $passaporte->guardar('trt24', 'techaro.lol-anubis-auth-x', anubisJwt(now()->addDays(7)->getTimestamp()));
    Http::fake(['trt24.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Anubis/desafio.html')), 200, ['Content-Type' => 'text/html'])]);

    $r = (new PjeConsultaApiProvider(new App\Services\Consultas\PjeConsultaApi\FichaParser, pjeApiSolverFalha(), $passaporte))
        ->consultar('pje-consulta-api/trt24/primeiro-grau', ['processo' => '0024067-19.2020.5.24.0007']);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toBe(PjeConsultaApiProvider::MSG_ANUBIS)
        ->and($r->price)->toBe(0.0)
        ->and($passaporte->cookie('trt24'))->toBeNull();
    Http::assertSentCount(1);   // não insiste 4× contra o desafio, não chega ao captcha
});
