<?php

use App\Services\Publico\ConsultaCnpjPublicaService;
use App\Support\Marca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Consulta pública de CNPJ (docs/produtos/consulta-publica/README.md).
 *
 * O que estes testes protegem, em ordem de gravidade:
 * 1. queda da origem NUNCA vira "nada consta" nem 500 — os dois enganam quem decide;
 * 2. CPF de sócio não sai na página nem no export, em nenhum formato;
 * 3. o export sai nos três formatos e não corta o dado no caminho;
 * 4. entrada inválida diz o que houve, em vez de recarregar em silêncio.
 *
 * O catálogo da ficha lê fonte_precos mesmo para visitantes. Preparar o banco de teste aqui
 * permite rodar este arquivo sozinho em uma worktree nova. A origem continua simulada.
 */
uses(RefreshDatabase::class);

const CNPJ = '19131243000197';

function respostaRfb(array $extra = []): array
{
    return array_merge([
        'cnpj' => CNPJ,
        'razao_social' => 'OPEN KNOWLEDGE BRASIL',
        'nome_fantasia' => 'REDE PELO CONHECIMENTO LIVRE',
        'situacao_cadastral' => 2,
        'descricao_situacao_cadastral' => 'ATIVA',
        'descricao_motivo_situacao_cadastral' => 'SEM MOTIVO',
        'identificador_matriz_filial' => 1,
        'data_inicio_atividade' => '2013-10-03',
        'uf' => 'SP',
        'municipio' => 'SAO PAULO',
        'logradouro' => 'PAULISTA',
        'numero' => '37',
        'cnae_fiscal' => 9430800,
        'cnae_fiscal_descricao' => 'Atividades de associações de defesa de direitos sociais',
        'qsa' => [[
            'nome_socio' => 'HAYDEE SVAB',
            // Mascarado na origem — 6 dígitos do meio. É exatamente o que não pode vazar.
            'cnpj_cpf_do_socio' => '***112108**',
            'qualificacao_socio' => 'Presidente',
            'data_entrada_sociedade' => '2024-02-27',
            'identificador_de_socio' => 2,
        ]],
    ], $extra);
}

/** `Http::response()` devolve uma Promise, não array nem callable — daí o `mixed`. */
function fingirRfb(mixed $resposta): void
{
    Cache::forget('consulta_cnpj_publica:v2:'.CNPJ);
    Http::fake(['minhareceita.org/*' => $resposta]);
}

/** @return array<string, string> Rótulos e valores do cartão, sem confundir com FAQ ou JSON-LD. */
function camposEnderecoPublico(string $html): array
{
    $dom = new DOMDocument;
    $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $xpath = new DOMXPath($dom);
    $campos = [];
    // O DOMDocument do PHP 8.3 fecha o address ao encontrar a lista. Localize a lista pelo cartão.
    foreach ($xpath->query('//*[@id="localizacao"]//dl//dt') as $rotulo) {
        $valor = $xpath->query('following-sibling::dd[1]', $rotulo)->item(0);
        $campos[trim($rotulo->textContent)] = trim($valor->textContent);
    }

    return $campos;
}

beforeEach(fn () => Cache::forget('consulta_cnpj_publica:v2:'.CNPJ));

/* ── 1. Origem caída não pode virar "nada consta" ───────────────────────────── */

it('devolve 503, e não 500, quando a origem nem responde', function () {
    // `Http::get()` LANÇA em DNS/conexão/timeout — não devolve resposta. Era a forma mais comum
    // de queda da minhareceita, e ela pulava o ramo `indisponivel` inteiro.
    fingirRfb(fn () => throw new ConnectionException('Connection timed out'));

    $this->get('/consulta/'.CNPJ)
        ->assertStatus(503)
        ->assertSee('não foi descartado', false)
        ->assertDontSee('não tem registro');
});

it('não guarda a falha de origem no cache', function () {
    fingirRfb(fn () => throw new ConnectionException('down'));
    app(ConsultaCnpjPublicaService::class)->consultar(CNPJ);

    expect(Cache::has('consulta_cnpj_publica:v2:'.CNPJ))->toBeFalse();
});

it('separa 404 da Receita de 503 da origem', function () {
    fingirRfb(Http::response([], 404));

    $this->get('/consulta/'.CNPJ)
        ->assertStatus(404)
        ->assertSee('não tem registro', false);
});

it('devolve 503 no export quando a origem está fora', function () {
    fingirRfb(fn () => throw new ConnectionException('down'));

    $this->get('/consulta/'.CNPJ.'/export/pdf')->assertStatus(503);
});

/* ── 2. CPF de sócio não vaza ────────────────────────────────────────────────── */

it('não republica o CPF mascarado do sócio no HTML', function () {
    fingirRfb(Http::response(respostaRfb(), 200));

    $this->get('/consulta/'.CNPJ)
        ->assertStatus(200)
        ->assertSee('HAYDEE SVAB')
        ->assertDontSee('***112108**');
});

it('não republica o CPF mascarado do sócio no JSON', function () {
    fingirRfb(Http::response(respostaRfb(['email' => 'contato-interno@exemplo.com']), 200));

    $json = $this->get('/consulta/'.CNPJ.'/export/json');

    $json->assertStatus(200)->assertDontSee('***112108**');
    expect($json->json('dados.qsa.0.cpf_cnpj'))->toBeNull();
    expect($json->json('dados.qsa.0.nome'))->toBe('HAYDEE SVAB');
    expect($json->json('dados'))->not->toHaveKey('email');
});

it('preserva o email para consumidores autenticados e corta somente na fronteira publica', function () {
    fingirRfb(Http::response(respostaRfb(['email' => 'contato-interno@exemplo.com']), 200));

    $service = app(ConsultaCnpjPublicaService::class);
    $resultado = $service->consultar(CNPJ);

    expect($resultado['dados']['email'])->toBe('contato-interno@exemplo.com')
        ->and($service->paraVisitante($resultado['dados']))->not->toHaveKey('email');
});

it('não oferece os canais da plataforma na consulta de CNPJ, nem nos metadados', function (string $url, int $origem, int $status) {
    fingirRfb(Http::response(respostaRfb(['email' => 'privado@empresa.example']), $origem));

    $this->get($url)->assertStatus($status)->assertDontSee([
        Marca::emailContato(), Marca::cnpj(), 'privado@empresa.example', 'mailto:', 'wa.me',
        config('support.comercial_telefone'), config('support.telefone'),
        'systemSupportConfig', 'contactPoint', '/llms.txt', route('agendar'),
    ], false);
})->with([
    'formulário' => ['/consulta', 200, 200],
    'ficha' => ['/consulta/'.CNPJ, 200, 200],
    'remoção' => ['/consulta/'.CNPJ.'/remocao', 200, 200],
    'sem registro' => ['/consulta/'.CNPJ, 404, 404],
    'origem indisponível' => ['/consulta/'.CNPJ, 503, 503],
    'erro no download' => ['/consulta/'.CNPJ.'/export/pdf', 503, 503],
    'URL inválida' => ['/consulta/123', 200, 404],
]);

it('identifica os telefones do CNPJ antes das ações e publica uma única organização no JSON-LD', function () {
    fingirRfb(Http::response(respostaRfb([
        'ddd_telefone_1' => '1133334444',
        'ddd_telefone_2' => '+55 (21) 98888-7777',
        'email' => 'privado@empresa.example',
    ])));

    $html = $this->get('/consulta/'.CNPJ)->assertOk()
        ->assertSee([
            'OPEN KNOWLEDGE BRASIL', 'Telefones no cadastro da empresa',
            'href="tel:+551133334444"', '(11) 3333-4444', 'href="tel:+5521988887777"', '(21) 98888-7777',
            'não atende em nome de outras empresas', 'Baixar',
        ], false)
        ->assertDontSee('privado@empresa.example')
        ->assertSee(route('consulta.remocao', ['cnpj' => CNPJ]), false)
        ->assertSee('index,follow,max-image-preview:large')
        ->getContent();

    expect(strpos($html, 'href="tel:'))->toBeLessThan(strpos($html, 'Baixar'));
    preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);
    $schemas = collect($matches[1])->map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    $empresa = $schemas->sole('@type', 'Organization');
    expect($empresa['name'])->toBe('OPEN KNOWLEDGE BRASIL')
        ->and($empresa['telephone'])->toBe('+551133334444')
        ->and($empresa['mainEntityOfPage'])->toBe(Marca::url('/consulta/'.CNPJ))
        ->and($schemas->pluck('@type'))->toContain('FAQPage', 'BreadcrumbList');
});

it('abre o dossiê com contato e localização e mantém os atalhos no HTML completo e parcial', function (bool $parcial) {
    fingirRfb(Http::response(respostaRfb([
        'ddd_telefone_1' => '1133334444', 'ddd_telefone_2' => '21988887777',
        'complemento' => 'ANDAR 2 SALA 123', 'bairro' => 'BELA VISTA', 'cep' => '01310000',
        'email' => 'privado@empresa.example',
    ])));

    $headers = $parcial ? ['X-Requested-With' => 'XMLHttpRequest'] : [];
    $html = $this->get('/consulta/'.CNPJ, $headers)->assertOk()
        ->assertDontSee(['privado@empresa.example', 'wa.me', 'mailto:'], false)
        ->getContent();

    $dom = new DOMDocument;
    $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $xpath = new DOMXPath($dom);
    $links = $xpath->query('//nav[@data-dossie-nav]//a');
    $destinos = ['contato', 'localizacao', 'cadastro', 'situacao', 'atividades', 'tributacao', 'socios', 'origem'];
    expect($links->length)->toBe(count($destinos))
        ->and(trim($links->item(0)->textContent))->toBe('Contato');

    foreach ($destinos as $i => $id) {
        expect($links->item($i)->getAttribute('href'))->toBe('#'.$id)
            ->and($xpath->query('//*[@id="'.$id.'"]')->length)->toBe(1);
    }

    $cartao = $xpath->query('//*[@data-dossie-grid]/*[1]')->item(0);
    expect($cartao->getAttribute('id'))->toBe('contato')
        ->and($cartao->textContent)->toContain('Endereço e contato da empresa', 'A consulta pública não exibe o e-mail da empresa.')
        ->and($xpath->query('.//svg[@aria-hidden="true"]', $cartao)->length)->toBeGreaterThanOrEqual(3)
        ->and($xpath->query('.//a[@href="tel:+551133334444"]', $cartao)->length)->toBe(1)
        ->and($xpath->query('.//a[@href="tel:+5521988887777"]', $cartao)->length)->toBe(1)
        ->and(camposEnderecoPublico($html))->toBe([
            'Logradouro' => 'PAULISTA', 'Número' => '37', 'Complemento' => 'ANDAR 2 SALA 123',
            'Bairro' => 'Bela Vista', 'Município' => 'São Paulo', 'UF' => 'SP', 'CEP' => '01310-000',
        ]);
})->with([false, true]);

it('separa o tipo, o logradouro e o número e preserva os identificadores das torres no complemento', function () {
    $endereco = [
        'descricao_tipo_de_logradouro' => 'QUADRA', 'logradouro' => 'SAUN QUADRA 5 BLOCO B TORRE I, II, III',
        'numero' => 'SN', 'complemento' => 'ANDAR T I SL S101 A S1602 T II SL C101 A C1602 TIII SL N101 A N1602',
        'bairro' => 'ASA NORTE', 'municipio' => 'BRASILIA', 'uf' => 'DF', 'cep' => '70040912',
    ];
    fingirRfb(Http::response(respostaRfb($endereco)));

    $html = $this->get('/consulta/'.CNPJ)->assertOk()->getContent();
    expect(camposEnderecoPublico($html))->toBe([
        'Tipo' => 'Quadra', 'Logradouro' => $endereco['logradouro'], 'Número' => 'Sem número',
        'Complemento' => "ANDAR T I SL S101 A S1602\nT II SL C101 A C1602\nTIII SL N101 A N1602",
        'Bairro' => 'Asa Norte', 'Município' => 'Brasília', 'UF' => 'DF', 'CEP' => '70040-912',
    ]);

    $this->get('/consulta/'.CNPJ.'/export/json')->assertOk()
        ->assertJsonPath('dados.endereco.numero', 'SN')
        ->assertJsonPath('dados.endereco.municipio', 'BRASILIA')
        ->assertJsonPath('dados.endereco.complemento', $endereco['complemento']);
});

it('omite campos vazios, preserva o zero e mantém nomes sem correspondência local', function () {
    fingirRfb(Http::response(respostaRfb([
        'numero' => 0, 'bairro' => '  ', 'cep' => '01001-000', 'complemento' => 'TORRE A SALA 02',
        'municipio' => 'VILA SEM CORRESPONDÊNCIA',
    ])));

    $html = $this->get('/consulta/'.CNPJ)->assertOk()->getContent();
    expect(camposEnderecoPublico($html))->toBe([
        'Logradouro' => 'PAULISTA', 'Número' => '0', 'Complemento' => 'TORRE A SALA 02',
        'Município' => 'VILA SEM CORRESPONDÊNCIA', 'UF' => 'SP', 'CEP' => '01001-000',
    ]);
});

it('distingue ausência de número de S/N e protege o texto usado na cópia', function (?string $numero, ?string $exibicao) {
    $logradouro = 'D\'ÁVILA "SUL" & CIA';
    fingirRfb(Http::response(respostaRfb(['numero' => $numero, 'logradouro' => $logradouro])));

    $html = $this->get('/consulta/'.CNPJ)->assertOk()->getContent();
    $campos = camposEnderecoPublico($html);
    $linha = $logradouro.($exibicao === null ? '' : ', '.$exibicao);

    expect($campos['Número'] ?? null)->toBe($exibicao)
        ->and($campos['Logradouro'])->toBe($logradouro)
        ->and(str_contains($html, 'data-copiar-endereco="'.e($linha)."\nSão Paulo/SP\""))->toBeTrue();
})->with([[null, null], ['S/N', 'Sem número'], ['001A', '001A']]);

it('mantém os dois destinos sem inventar endereço, telefone ou atividade quando o cadastro é incompleto', function () {
    fingirRfb(Http::response(respostaRfb([
        'logradouro' => null, 'numero' => null, 'municipio' => null, 'uf' => null,
        'cnae_fiscal' => null, 'cnae_fiscal_descricao' => null,
    ])));

    $this->get('/consulta/'.CNPJ)->assertOk()
        ->assertSeeInOrder([
            'href="#contato"', 'href="#localizacao"', 'id="contato"', 'Telefone indisponível',
            'id="localizacao"', 'Endereço indisponível no cadastro deste CNPJ.',
        ], false)
        ->assertDontSee(['href="#atividades"', 'href="tel:', ', s/n', 'data-copiar-endereco=', 'wa.me', 'mailto:'], false);
});

it('avisa quando não há telefone utilizável, sem criar link ou substituir pelo da plataforma', function () {
    fingirRfb(Http::response(respostaRfb(['ddd_telefone_1' => '0000000000', 'ddd_telefone_2' => '  '])));

    $this->get('/consulta/'.CNPJ)->assertOk()
        ->assertSee('Telefone indisponível no cadastro deste CNPJ')
        ->assertSee('site oficial da empresa')
        ->assertDontSee(['href="tel:', '"telephone"', 'wa.me', Marca::emailContato()], false);
});

it('usa o segundo telefone quando falta o primeiro e não duplica o número em cada área', function (?string $primeiro) {
    fingirRfb(Http::response(respostaRfb(['ddd_telefone_1' => $primeiro, 'ddd_telefone_2' => '1133334444'])));

    $html = $this->get('/consulta/'.CNPJ)->assertOk()
        ->assertSee('Telefone no cadastro da empresa')
        ->assertSee('"telephone":"+551133334444"', false)->getContent();

    $areas = explode('id="contato"', $html);
    expect($areas)->toHaveCount(2);
    foreach ($areas as $area) {
        expect(substr_count($area, 'href="tel:+551133334444"'))->toBe(1);
    }
})->with([null, '(11) 3333-4444']);

it('aceita o telefone numérico da origem também na navegação parcial', function () {
    fingirRfb(Http::response(respostaRfb(['ddd_telefone_1' => 1133334444])));

    $this->withHeader('X-Requested-With', 'XMLHttpRequest')->get('/consulta/'.CNPJ)
        ->assertOk()->assertSee(['data-spa-meta', 'href="tel:+551133334444"'], false)
        ->assertDontSee(['od-home-footer', 'wa.me', 'mailto:'], false);
});

/* ── 3. Export ───────────────────────────────────────────────────────────────── */

it('exporta nos três formatos', function (string $formato, string $contentType) {
    fingirRfb(Http::response(respostaRfb(), 200));

    $this->get('/consulta/'.CNPJ.'/export/'.$formato)
        ->assertStatus(200)
        ->assertHeader('content-type', $contentType);
})->with([
    ['json', 'application/json'],
    ['csv', 'text/csv; charset=UTF-8'],
]);

it('gera PDF de verdade', function () {
    fingirRfb(Http::response(respostaRfb(), 200));

    $resposta = $this->get('/consulta/'.CNPJ.'/export/pdf');

    $resposta->assertStatus(200);
    expect(substr($resposta->getContent(), 0, 5))->toBe('%PDF-');
});

it('não corta a qualificação do sócio quando falta a data de entrada', function () {
    // `trim($x, " ·desde ")` recebe LISTA DE CARACTERES, não sufixo: comia o `e` de "Presidente".
    $linhas = app(ConsultaCnpjPublicaService::class)->linhasExport([
        'qsa' => [['nome' => 'X', 'qualificacao' => 'Presidente', 'data_entrada' => null]],
    ]);

    $societario = collect($linhas)->firstWhere(0, 'Quadro societário');

    expect($societario[2])->toBe('Presidente');
});

/* ── 4. Entrada e navegação ──────────────────────────────────────────────────── */

it('avisa quando o texto informado não é um CNPJ', function () {
    $this->get('/consulta?cnpj=empresa+xyz')
        ->assertStatus(200)
        ->assertSee('CNPJ inválido', false);
});

it('não acusa erro quando ninguém digitou nada', function () {
    $this->get('/consulta')->assertStatus(200)->assertDontSee('CNPJ inválido');
});

it('manda o CNPJ válido para a URL canônica', function () {
    $this->get('/consulta?cnpj=19.131.243/0001-97')
        ->assertRedirect('/consulta/'.CNPJ);
});

it('preserva a query string no 301 da URL antiga', function () {
    // `Route::redirect` descartaria o `?cnpj=`, jogando um link colado no formulário vazio.
    $this->get('/consulta-cnpj?cnpj='.CNPJ)
        ->assertStatus(301)
        ->assertRedirect('/consulta?cnpj='.CNPJ);
});

it('recusa documento fora do formato antes de chamar a origem', function () {
    Http::fake();

    $this->get('/consulta/123')->assertStatus(404);

    Http::assertNothingSent();
});
