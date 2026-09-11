<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\SajCertidoesProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * SAJ de certidões do TJSP (`esaj.tjsp.jus.br/sco`) por HTTP, sem revenda.
 *
 * Fixtures = páginas e PDFs REAIS de 2026-09-11. O protocolo 100278979 (modelo 58, CNPJ da casa)
 * foi feito para medir a tela de sucesso; os outros PDFs são certidões nossas já emitidas.
 * Contrato medido: `docs/verticais/advocacia/certidoes-distribuicao-tjsp.md`.
 */
beforeEach(function () {
    config()->set('consultas.providers.saj_certidoes.portais.tjsp', 'https://esaj.tjsp.jus.br');
    config()->set('consultas.providers.saj_certidoes.pausa_ms', 0);
});

function sajFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/SajCertidoes/{$nome}"));
}

/** Pares do corpo form-urlencoded, na ordem e com repetição — `parse_str` troca `.` por `_`. */
function sajCampo(Request $request, string $campo): ?string
{
    foreach (explode('&', $request->body()) as $par) {
        [$chave, $valor] = array_pad(explode('=', $par, 2), 2, '');
        if (urldecode($chave) === $campo) {
            return urldecode($valor);
        }
    }

    return null;
}

function sajSolverFalso(?string $token = 'tok-v3'): CapSolver
{
    return new class($token) extends CapSolver
    {
        public array $chamadas = [];

        public function __construct(private ?string $tokenFixo)
        {
            parent::__construct('chave-teste');
        }

        public function resolverRecaptchaV3(string $siteKey, string $pageUrl, string $pageAction = 'submit', ?float $scoreMinimo = null): ?string
        {
            $this->chamadas[] = ['siteKey' => $siteKey, 'pageUrl' => $pageUrl, 'pageAction' => $pageAction];

            return $this->tokenFixo;
        }
    };
}

function sajFakeCadastro(array $sobrescrever = []): void
{
    $html = ['Content-Type' => 'text/html;charset=UTF-8'];

    Http::fake($sobrescrever + [
        'esaj.tjsp.jus.br/sco/abrirCadastro.do' => Http::response(sajFixture('tjsp_cadastro_form.html'), 200, $html),
        'esaj.tjsp.jus.br/sco/captchaControleAcesso.do' => Http::response('{"uuidCaptcha": "sajcaptcha_abc"}', 200, $html),
        'esaj.tjsp.jus.br/sco/checarAvisosEnvio.do' => Http::response('', 200, $html),
        'esaj.tjsp.jus.br/sco/salvarCadastro.do' => Http::response('', 302, ['Location' => '/sco/abrirResultadoCadastro.do?uuidCaptcha=sajcaptcha_abc']),
        'esaj.tjsp.jus.br/sco/abrirResultadoCadastro.do*' => Http::response(sajFixture('tjsp_cadastro_resultado.html'), 200, $html),
    ]);
}

$pedidoPj = [
    'modelo' => '58',
    'tipo_pessoa' => 'PJ',
    'documento' => '63112970000107',
    'nome' => 'F. D. D. SERVICOS LTDA',
    'email' => 'certidoes-c5c554c7@oficialdata.com.br',
];

test('obter: baixa o PDF do pedido e devolve o que a certidão diz, com os bytes para arquivar', function () {
    $pdf = sajFixture('tjsp_certidao_falencias_pj.pdf');
    Http::fake([
        'esaj.tjsp.jus.br/sco/abrirDownload.do' => Http::response(sajFixture('tjsp_download_form.html'), 200, ['Content-Type' => 'text/html;charset=UTF-8']),
        'esaj.tjsp.jus.br/sco/realizarDownload.do' => Http::response($pdf, 200, ['Content-Type' => 'application/pdf;charset=UTF-8']),
    ]);

    $resp = (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjsp/obter', [
        'numero_pedido' => '100278979', 'pedido_data' => '2026-09-10', 'cnpj' => '63112970000107',
    ]);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->billable)->toBeFalse();

    $dados = $resp->raw['data'][0];
    expect($dados['certidao_codigo'])->toBe('4593223')
        ->and($dados['nada_consta'])->toBeTrue()
        ->and($dados['registros'])->toBe('PEDIDOS DE FALÊNCIA, CONCORDATAS, RECUPERAÇÕES JUDICIAIS E EXTRAJUDICIAIS')
        ->and($dados['emissao_data'])->toBe('10/09/2026')
        ->and($dados['documento_certidao'])->toBe('63112970000107')
        ->and($dados['data_base'])->toBe('09/09/2026')
        ->and($dados['validade_dias'])->toBeNull()
        ->and(base64_decode($dados['comprovante_bytes_base64']))->toBe($pdf);

    // A data vai em d/m/Y (a tela), mesmo chegando em ISO (a correlação); o CSRF é o do GET.
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/realizarDownload.do')
        && sajCampo($r, 'entity.nuPedido') === '100278979'
        && sajCampo($r, 'entity.dtPedido') === '10/09/2026'
        && sajCampo($r, 'entity.tpPessoa') === 'J'
        && sajCampo($r, 'entity.nuCnpjFormatado') === '63.112.970/0001-07'
        && sajCampo($r, '_csrf') === '0827d242-3547-403b-97e0-ae7caeed186c');
});

test('obter PF: vai com tpPessoa F e CPF formatado', function () {
    Http::fake([
        'esaj.tjsp.jus.br/sco/abrirDownload.do' => Http::response(sajFixture('tjsp_download_form.html'), 200),
        'esaj.tjsp.jus.br/sco/realizarDownload.do' => Http::response(sajFixture('tjsp_download_nao_encontrado.html'), 200),
    ]);

    (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjsp/obter', [
        'numero_pedido' => '99947820', 'pedido_data' => '30/08/2026', 'cpf' => '11144477735',
    ]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/realizarDownload.do')
        && sajCampo($r, 'entity.tpPessoa') === 'F'
        && sajCampo($r, 'entity.nuCpfFormatado') === '111.444.777-35'
        && sajCampo($r, 'entity.dtPedido') === '30/08/2026');
});

test('obter: página com recado do tribunal não é sucesso nem retry — a fonte decide o que o recado significa', function () {
    Http::fake([
        'esaj.tjsp.jus.br/sco/abrirDownload.do' => Http::response(sajFixture('tjsp_download_form.html'), 200),
        'esaj.tjsp.jus.br/sco/realizarDownload.do' => Http::response(sajFixture('tjsp_download_nao_encontrado.html'), 200),
    ]);

    $resp = (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjsp/obter', [
        'numero_pedido' => '99947784', 'pedido_data' => '2026-08-29', 'cnpj' => '63112970000107',
    ]);

    expect($resp->status)->toBe('erro_participante')
        ->and($resp->raw['errors'][0])->toContain('Pedido não encontrado');
});

test('obter: origem que não responde é retry, nunca veredito', function () {
    Http::fake([
        'esaj.tjsp.jus.br/sco/abrirDownload.do' => Http::response(sajFixture('tjsp_download_form.html'), 200),
        'esaj.tjsp.jus.br/sco/realizarDownload.do' => Http::response('', 503),
    ]);

    $resp = (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjsp/obter', [
        'numero_pedido' => '100278979', 'pedido_data' => '2026-09-10', 'cnpj' => '63112970000107',
    ]);

    expect($resp->status)->toBe('retry');
});

test('pedido: protocola com o token da página certa e devolve número e data do pedido', function () use ($pedidoPj) {
    sajFakeCadastro();
    $solver = sajSolverFalso('tok-v3');

    $resp = (new SajCertidoesProvider($solver))->consultar('saj-certidoes/tjsp/pedido', $pedidoPj);

    expect($resp->status)->toBe('sucesso');
    $dados = $resp->raw['data'][0];
    expect($dados['numero_pedido'])->toBe('100278979')
        ->and($dados['pedido_data'])->toBe('10/09/2026')
        ->and($dados['email_envio'])->toBe('certidoes-c5c554c7@oficialdata.com.br');

    // A chave e a ação saem da PÁGINA (o TJMS usa outra chave), e o token vale para aquela URL.
    expect($solver->chamadas)->toBe([[
        'siteKey' => '6LcXJIAbAAAAAOwprTGEEYwRSe-HMYD-Ys0pSR6f',
        'pageUrl' => 'https://esaj.tjsp.jus.br/sco/abrirCadastro.do',
        'pageAction' => 'consulta',
    ]]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do')
        && sajCampo($r, 'recaptcha_response_token') === 'tok-v3'
        && sajCampo($r, 'uuidCaptcha') === 'sajcaptcha_abc'
        && sajCampo($r, '_csrf') === '0827d242-3547-403b-97e0-ae7caeed186c'
        && sajCampo($r, 'entity.cdModelo') === '58'
        && sajCampo($r, 'entity.tpPessoa') === 'J'
        && sajCampo($r, 'entity.nmPesquisa') === 'F. D. D. SERVICOS LTDA'
        && sajCampo($r, 'entity.nuCnpjFormatado') === '63.112.970/0001-07'
        && sajCampo($r, 'entity.solicitante.deEmail') === 'certidoes-c5c554c7@oficialdata.com.br'
        && sajCampo($r, 'confirmacaoInformacoes') === 'true');

    // O aviso de duplicidade é conferido ANTES do envio — depois dele já existe ato no tribunal.
    $caminhos = collect(Http::recorded())->map(fn ($par) => parse_url($par[0]->url(), PHP_URL_PATH))->values()->all();
    expect(array_search('/sco/checarAvisosEnvio.do', $caminhos))
        ->toBeLessThan(array_search('/sco/salvarCadastro.do', $caminhos));
});

test('pedido: aviso de duplicidade do tribunal barra ANTES do captcha e do envio', function () use ($pedidoPj) {
    $aviso = 'Não foi possível solicitar o pedido, pois já existe outra solicitação com os mesmos dados. '
        .'Aguarde 1 dia(s) para realizar uma nova solicitação.';
    sajFakeCadastro([
        'esaj.tjsp.jus.br/sco/checarAvisosEnvio.do' => Http::response(
            mb_convert_encoding($aviso, 'ISO-8859-1', 'UTF-8'), 500, ['Content-Type' => 'text/html;charset=ISO-8859-1'],
        ),
    ]);
    $solver = sajSolverFalso();

    $resp = (new SajCertidoesProvider($solver))->consultar('saj-certidoes/tjsp/pedido', $pedidoPj);

    expect($resp->status)->toBe('fatal')
        ->and($resp->mensagem)->toContain('já existe outra solicitação com os mesmos dados')
        ->and($solver->chamadas)->toBe([]);
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do'));
});

test('pedido: sem token não envia — é retry, e nada foi protocolado', function () use ($pedidoPj) {
    sajFakeCadastro();

    $resp = (new SajCertidoesProvider(sajSolverFalso(null)))->consultar('saj-certidoes/tjsp/pedido', $pedidoPj);

    expect($resp->status)->toBe('retry');
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do'));
});

test('pedido: token recusado pelo tribunal é retry', function () use ($pedidoPj) {
    sajFakeCadastro([
        'esaj.tjsp.jus.br/sco/salvarCadastro.do' => Http::response(sajFixture('tjsp_cadastro_recaptcha_recusado.html'), 200),
    ]);

    $resp = (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjsp/pedido', $pedidoPj);

    expect($resp->status)->toBe('retry');
});

test('pedido: campo recusado pelo tribunal é fatal, com o recado dele', function () use ($pedidoPj) {
    $recusa = str_replace(
        'Esta página é protegida por reCAPTCHA e ocorreu um problema de validação. Aguarde alguns segundos e tente novamente!',
        'O campo Nome deve ser preenchido.',
        sajFixture('tjsp_cadastro_recaptcha_recusado.html'),
    );
    sajFakeCadastro(['esaj.tjsp.jus.br/sco/salvarCadastro.do' => Http::response($recusa, 200)]);

    $resp = (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjsp/pedido', $pedidoPj);

    expect($resp->status)->toBe('fatal')
        ->and($resp->mensagem)->toContain('O campo Nome deve ser preenchido');
});

/**
 * TJMS — o MESMO produto SAJ (medido em 2026-09-11): mesmos endpoints, mesma ação de captcha,
 * chave própria, modelos 91–95. A diferença que importa está no download.
 */
test('obter: o corpo sai dos campos que o PRÓPRIO formulário declara — o do TJMS não tem pessoa nem documento', function () {
    config()->set('consultas.providers.saj_certidoes.portais.tjms', 'https://esaj.tjms.jus.br');
    Http::fake([
        'esaj.tjms.jus.br/sco/abrirDownload.do' => Http::response(sajFixture('tjms_download_form.html'), 200),
        'esaj.tjms.jus.br/sco/realizarDownload.do' => Http::response(sajFixture('tjsp_certidao_falencias_pj.pdf'), 200, ['Content-Type' => 'application/pdf']),
    ]);

    (new SajCertidoesProvider(sajSolverFalso()))->consultar('saj-certidoes/tjms/obter', [
        'numero_pedido' => '10559945', 'pedido_data' => '2026-07-22', 'cnpj' => '63112970000107',
    ]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/realizarDownload.do')
        && sajCampo($r, 'entity.nuPedido') === '10559945'
        && sajCampo($r, 'entity.dtPedido') === '22/07/2026'
        && sajCampo($r, '_csrf') === 'b6c65047-9ed9-45f7-8fbb-27d793b8b680'
        && sajCampo($r, 'flSegundaVia') === 'N'
        // O formulário do TJMS não declara estes: mandá-los seria inventar contrato.
        && sajCampo($r, 'entity.tpPessoa') === null
        && sajCampo($r, 'entity.nuCnpjFormatado') === null);
});

test('pedido no TJMS: token pedido para a chave DO TRIBUNAL, e o aviso de duplicidade antes do envio', function () {
    config()->set('consultas.providers.saj_certidoes.portais.tjms', 'https://esaj.tjms.jus.br');
    $solver = sajSolverFalso('tok-ms');
    $html = ['Content-Type' => 'text/html;charset=UTF-8'];
    Http::fake([
        'esaj.tjms.jus.br/sco/abrirCadastro.do' => Http::response(sajFixture('tjms_cadastro_form.html'), 200, $html),
        'esaj.tjms.jus.br/sco/captchaControleAcesso.do' => Http::response('{"uuidCaptcha": "sajcaptcha_ms"}', 200, $html),
        'esaj.tjms.jus.br/sco/checarAvisosEnvio.do' => Http::response('', 200, $html),
        'esaj.tjms.jus.br/sco/salvarCadastro.do' => Http::response('', 302, ['Location' => '/sco/abrirResultadoCadastro.do?uuidCaptcha=sajcaptcha_ms']),
        // Tela REAL do protocolo 10678723 (2026-09-11), o primeiro feito pelo motor no TJMS.
        'esaj.tjms.jus.br/sco/abrirResultadoCadastro.do*' => Http::response(sajFixture('tjms_cadastro_resultado.html'), 200, $html),
    ]);

    $resp = (new SajCertidoesProvider($solver))->consultar('saj-certidoes/tjms/pedido', [
        'modelo' => '91', 'tipo_pessoa' => 'PJ', 'documento' => '63112970000107',
        'nome' => 'F. D. D. SERVICOS LTDA', 'email' => 'certidoes-ms@oficialdata.com.br',
    ]);

    expect($resp->status)->toBe('sucesso')
        ->and($resp->raw['data'][0]['numero_pedido'])->toBe('10678723')
        ->and($resp->raw['data'][0]['pedido_data'])->toBe('11/09/2026')
        // 🔴 A chave é POR TRIBUNAL: token assinado para a do TJSP não vale aqui.
        ->and($solver->chamadas)->toBe([[
            'siteKey' => '6Ld7VI4aAAAAAFv5gK5ePhA9j1sXMdAjV3_WX4Gg',
            'pageUrl' => 'https://esaj.tjms.jus.br/sco/abrirCadastro.do',
            'pageAction' => 'consulta',
        ]]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do')
        && sajCampo($r, 'entity.cdModelo') === '91'
        && sajCampo($r, 'recaptcha_response_token') === 'tok-ms'
        && sajCampo($r, '_csrf') === '2c949806-4485-45e9-9c86-421344205819');
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/checarAvisosEnvio.do'));
});

/**
 * 🔴 O TJMS valida no CLIENTE: quando não protocola, devolve o formulário com os valores e NENHUM
 * recado (medido). O sinal é binário — sem `302`, não houve ato —, e ler isso como sucesso criaria
 * um pedido inexistente no banco.
 */
test('TJMS devolve o formulário sem recado quando não protocola: é retry, nunca sucesso', function () {
    config()->set('consultas.providers.saj_certidoes.portais.tjms', 'https://esaj.tjms.jus.br');
    $html = ['Content-Type' => 'text/html;charset=UTF-8'];
    Http::fake([
        'esaj.tjms.jus.br/sco/abrirCadastro.do' => Http::response(sajFixture('tjms_cadastro_form.html'), 200, $html),
        'esaj.tjms.jus.br/sco/captchaControleAcesso.do' => Http::response('{"uuidCaptcha": "sajcaptcha_ms"}', 200, $html),
        'esaj.tjms.jus.br/sco/checarAvisosEnvio.do' => Http::response('', 200, $html),
        'esaj.tjms.jus.br/sco/salvarCadastro.do' => Http::response(sajFixture('tjms_cadastro_devolvido_sem_protocolo.html'), 200, $html),
    ]);

    $resp = (new SajCertidoesProvider(sajSolverFalso('tok-ms')))->consultar('saj-certidoes/tjms/pedido', [
        'modelo' => '91', 'tipo_pessoa' => 'PJ', 'documento' => '63112970000107',
        'nome' => 'F. D. D. SERVICOS LTDA', 'email' => 'certidoes-ms@oficialdata.com.br',
    ]);

    expect($resp->status)->toBe('retry')
        ->and($resp->mensagem)->toContain('sem protocolar');
});

/**
 * PF: os campos extras da tela, com a grafia do formulário real de `abrirCadastro.do`.
 *
 * O que decide QUAIS campos existem é o modelo, e a decisão mora na fonte — aqui se prova só que o
 * provider transporta o que recebeu, na grafia certa, e não inventa campo nenhum.
 */
test('pedido PF: RG, gênero, filiação e nascimento saem com o nome que a TELA usa', function () {
    sajFakeCadastro();

    (new SajCertidoesProvider(sajSolverFalso('tok-v3')))->consultar('saj-certidoes/tjsp/pedido', [
        'modelo' => '6',
        'tipo_pessoa' => 'PF',
        'documento' => '11144477735',
        'nome' => 'FULANO DE TAL',
        'email' => 'certidoes-c5c554c7@oficialdata.com.br',
        'rg' => '12.345.678-X',
        'genero' => 'M',
        'nome_mae' => 'MARIA DE TAL',
        'nome_pai' => 'JOSE DE TAL',
        'birthdate' => '1975-04-20',
    ]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do')
        && sajCampo($r, 'entity.tpPessoa') === 'F'
        && sajCampo($r, 'entity.nuCpfFormatado') === '111.444.777-35'
        && sajCampo($r, 'entity.nuRgFormatado') === '12.345.678-X'
        && sajCampo($r, 'entity.flGenero') === 'M'
        && sajCampo($r, 'entity.nmMae') === 'MARIA DE TAL'
        && sajCampo($r, 'entity.nmPai') === 'JOSE DE TAL'
        // 🔴 A tela escreve a data em `d/m/Y`; o alvo a guarda em ISO.
        && sajCampo($r, 'entity.dtNascimento') === '20/04/1975');
});

/**
 * 🔴 Campo de PF que a FONTE não mandou não pode aparecer no corpo. Medido em 2026-09-11: mandar
 * `entity.dtNascimento` nos modelos 58/54/52 faz o tribunal recusar com `500` — "Nascidos antes de
 * 01/01/1968 só poderão solicitar Certidão diretamente no Fórum" — todo alvo nascido antes de 1968.
 */
test('pedido PF: o que a fonte não mandou não entra no corpo, e PJ não ganha campo de PF', function () use ($pedidoPj) {
    sajFakeCadastro();

    (new SajCertidoesProvider(sajSolverFalso('tok-v3')))->consultar('saj-certidoes/tjsp/pedido', [
        'modelo' => '52', 'tipo_pessoa' => 'PF', 'documento' => '11144477735',
        'nome' => 'FULANO DE TAL', 'email' => 'certidoes-c5c554c7@oficialdata.com.br',
        'rg' => '123456789',
    ]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do')
        && sajCampo($r, 'entity.nuRgFormatado') === '123456789'
        && sajCampo($r, 'entity.dtNascimento') === null
        && sajCampo($r, 'entity.flGenero') === null
        && sajCampo($r, 'entity.nmMae') === null);

    Http::fake();
    sajFakeCadastro();
    (new SajCertidoesProvider(sajSolverFalso('tok-v3')))->consultar('saj-certidoes/tjsp/pedido', $pedidoPj + [
        'rg' => '123456789', 'genero' => 'M',
    ]);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sco/salvarCadastro.do')
        && sajCampo($r, 'entity.nuRgFormatado') === null
        && sajCampo($r, 'entity.flGenero') === null);
});
