<?php

use App\Services\Cartorio\LeituraMatricula;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

// O caminho da OpenAI grava o custo no ledger (`provedor_custos`): sem transação, a linha sobrava
// e quebrava a contagem dos testes do ledger rodados depois.
uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Leitura da matrícula por IA — o serviço (docs/produtos/leitura-matricula.md §5 e §9).
 * Sem chamada real: Gemini por `Http::fake`, PDF por `Storage::fake`.
 */

if (! function_exists('leituraMatResposta')) {
    /** Resposta do Gemini com o JSON da leitura dentro, como a API devolve. */
    function leituraMatResposta(array|string $conteudo): array
    {
        return [
            'candidates' => [['content' => ['parts' => [['text' => is_string($conteudo) ? $conteudo : json_encode($conteudo, JSON_UNESCAPED_UNICODE)]]]]],
            'usageMetadata' => ['promptTokenCount' => 2000, 'candidatesTokenCount' => 1500, 'thoughtsTokenCount' => 100],
        ];
    }

    /** Matrícula plausível: CPF 529.982.247-25 e CNPJ 11.222.333/0001-81 têm DV válido. */
    function leituraMatValida(array $sobrepor = []): array
    {
        return array_replace([
            'legivel' => true,
            'imovel' => ['matricula' => '12.345', 'cartorio' => '1º RI de Campo Grande', 'descricao' => 'Lote 14 da quadra M', 'area' => '360,00 m²', 'endereco' => 'Rua A, 10', 'trecho' => 'MATRÍCULA Nº 12.345. Lote 14 da quadra M, com 360,00 m²'],
            'proprietarios_atuais' => [
                ['nome' => 'MARIA DA SILVA', 'documento' => '529.982.247-25', 'fracao' => '100%', 'forma_aquisicao' => 'compra_e_venda', 'data_aquisicao' => '10/05/2020', 'ato' => 'R.4', 'trecho' => 'R.4/12.345 em 10/05/2020, MARIA DA SILVA, CPF 529.982.247-25, adquiriu'],
            ],
            'cadeia' => [
                ['ato' => 'R.4', 'data' => '10/05/2020', 'forma' => 'compra_e_venda', 'valor' => 'R$ 250.000,00',
                    'transmitentes' => [['nome' => 'CONSTRUTORA ALFA LTDA', 'documento' => '11.222.333/0001-81']],
                    'adquirentes' => [['nome' => 'MARIA DA SILVA', 'documento' => '529.982.247-25']],
                    'trecho' => 'R.4/12.345 CONSTRUTORA ALFA LTDA, CNPJ 11.222.333/0001-81, vendeu a MARIA DA SILVA, CPF 529.982.247-25, por R$ 250.000,00'],
            ],
            'onus_vigentes' => [],
            'onus_cancelados' => [],
        ], $sobrepor);
    }

    function leituraMatArquivo(string $conteudo = "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n2 0 obj << /Type /Page >> endobj\n%%EOF"): string
    {
        Storage::fake('local');
        $path = 'comprovantes/1/2026/10/Registradores Matricula 12345__TESTE.pdf';
        Storage::disk('local')->put($path, $conteudo);

        return $path;
    }
}

beforeEach(function () {
    // Os testes de conteúdo usam o envelope do Gemini; o da OpenAI tem teste próprio no fim.
    config()->set('cartorio.leitura_matricula.modelo', 'gemini-3.6-flash');
    config()->set('services.gemini.key', 'chave-teste');
    config()->set('services.gemini.tentativas', 1);
    config()->set('services.openai.tentativas', 1);
});

it('esquema válido vira leitura concluída com dono, cadeia e medição', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida()))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['status'])->toBe('concluida')
        ->and($saida['recusados'])->toBe(0)
        ->and($saida['leitura']['proprietarios_atuais'][0]['documento'])->toBe('52998224725')
        ->and($saida['leitura']['cadeia'][0]['valor'])->toBe('R$ 250.000,00')
        ->and($saida['leitura']['imovel']['matricula'])->toBe('12.345')
        ->and($saida['medicao']['tokens_entrada'])->toBe(2000)
        ->and($saida['medicao']['tokens_saida'])->toBe(1600)
        ->and($saida['medicao']['custo_reais'])->toBeGreaterThan(0);

    // O PDF vai como arquivo: é imagem escaneada, sem camada de texto.
    Http::assertSent(fn ($req) => data_get($req->data(), 'contents.0.parts.0.inlineData.mimeType') === 'application/pdf'
        && data_get($req->data(), 'generationConfig.temperature') === 0.1);
});

it('cônjuge na qualificação do dono sai com nome, CPF, estado civil e regime', function () {
    $dono = ['nome' => 'MARIA DA SILVA', 'documento' => '529.982.247-25', 'fracao' => '100%', 'ato' => 'R.4',
        'estado_civil' => 'casada', 'regime_bens' => 'comunhão parcial de bens',
        'conjuge' => ['nome' => 'JOAO PRADO', 'documento' => '111.444.777-35', 'trecho' => 'casada com JOAO PRADO, CPF 111.444.777-35, sob o regime da comunhão parcial de bens'],
        'trecho' => 'R.4/12.345 MARIA DA SILVA, CPF 529.982.247-25, casada com JOAO PRADO'];
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida(['proprietarios_atuais' => [$dono]])))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());
    $p = $saida['leitura']['proprietarios_atuais'][0];

    expect($saida['recusados'])->toBe(0)
        ->and($p['estado_civil'])->toBe('casada')
        ->and($p['regime_bens'])->toBe('comunhão parcial de bens')
        ->and($p['conjuge']['nome'])->toBe('JOAO PRADO')
        ->and($p['conjuge']['documento'])->toBe('11144477735')
        ->and($p['conjuge']['documento_ilegivel'])->toBeFalse()
        ->and($p['conjuge'])->not->toHaveKey('trecho')
        ->and($saida['leitura']['versao_esquema'])->toBe(LeituraMatricula::VERSAO_ESQUEMA);
});

it('cônjuge com nome fora do trecho cai e conta em recusados; CPF inválido vira ilegível', function () {
    $inventado = ['nome' => 'MARIA DA SILVA', 'documento' => '529.982.247-25', 'ato' => 'R.4', 'estado_civil' => 'casada',
        'conjuge' => ['nome' => 'PEDRO ALVES', 'trecho' => 'casada com JOAO PRADO'],
        'trecho' => 'R.4/12.345 MARIA DA SILVA, CPF 529.982.247-25, casada com JOAO PRADO'];
    $cpfRuim = ['nome' => 'ANA COSTA', 'ato' => 'R.4', 'estado_civil' => 'casada',
        'conjuge' => ['nome' => 'LUIS COSTA', 'documento' => '111.444.777-00', 'trecho' => 'casada com LUIS COSTA, CPF 111.444.777-00'],
        'trecho' => 'R.4/12.345 ANA COSTA, casada com LUIS COSTA'];
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida(['proprietarios_atuais' => [$inventado, $cpfRuim]])))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());
    [$a, $b] = $saida['leitura']['proprietarios_atuais'];

    expect($a['conjuge'])->toBeNull()
        ->and($b['conjuge']['nome'])->toBe('LUIS COSTA')
        ->and($b['conjuge']['documento'])->toBeNull()
        ->and($b['conjuge']['documento_ilegivel'])->toBeTrue()
        ->and($saida['recusados'])->toBeGreaterThanOrEqual(2);
});

it('dono sem cônjuge escrito sai com conjuge null, sem inventar', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida()))]);

    $p = app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['proprietarios_atuais'][0];

    expect($p['estado_civil'])->toBeNull()
        ->and($p['regime_bens'])->toBeNull()
        ->and($p['conjuge'])->toBeNull();
});

it('item de cadeia ou ônus sem ato não entra', function () {
    $dados = leituraMatValida([
        'onus_vigentes' => [
            ['ato' => '', 'tipo' => 'penhora', 'trecho' => 'penhora sem número de ato'],
            ['ato' => 'Av.6', 'tipo' => 'hipoteca', 'credor' => 'BANCO X', 'trecho' => 'Av.6 hipoteca em favor do BANCO X'],
        ],
    ]);
    $dados['cadeia'][] = ['ato' => 'sem ato', 'forma' => 'doacao', 'adquirentes' => [], 'trecho' => 'doação'];
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['leitura']['onus_vigentes'])->toHaveCount(1)
        ->and($saida['leitura']['onus_vigentes'][0]['ato'])->toBe('Av.6')
        ->and($saida['leitura']['cadeia'])->toHaveCount(1)
        ->and($saida['medicao']['sem_ato'])->toBe(2);
});

it('número que não está no trecho do item é derrubado e contado', function () {
    $dados = leituraMatValida();
    $dados['cadeia'][0]['valor'] = 'R$ 990.000,00';
    $dados['onus_vigentes'] = [['ato' => 'Av.7', 'tipo' => 'penhora', 'processo' => '0801234-55.2021.8.12.0001', 'credor' => 'JOÃO', 'trecho' => 'Av.7 penhora em favor de JOÃO, processo 0009999-11.2020.8.12.0001']];
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['leitura']['cadeia'][0]['valor'])->toBeNull()
        ->and($saida['leitura']['onus_vigentes'][0]['processo'])->toBeNull()
        ->and($saida['leitura']['onus_vigentes'][0]['credor'])->toBe('JOÃO')
        ->and($saida['recusados'])->toBe(2);
});

it('CPF com DV inválido não passa e vira ilegível, nunca corrigido', function () {
    $dados = leituraMatValida();
    $dados['proprietarios_atuais'][0]['documento'] = '529.982.247-26';
    $dados['proprietarios_atuais'][0]['trecho'] = 'R.4 MARIA DA SILVA, CPF 529.982.247-26';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());
    $dona = $saida['leitura']['proprietarios_atuais'][0];

    expect($dona['documento'])->toBeNull()
        ->and($dona['documento_ilegivel'])->toBeTrue()
        ->and($saida['recusados'])->toBe(1);
});

it('legivel=false vira ilegivel com o motivo do modelo', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(['legivel' => false, 'motivo_ilegivel' => 'Páginas cortadas']))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['status'])->toBe('ilegivel')->and($saida['motivo'])->toBe('Páginas cortadas')->and($saida['leitura'])->toBeNull();
});

it('zero atos extraídos vira ilegivel', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida(['proprietarios_atuais' => [], 'cadeia' => []])))]);

    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['status'])->toBe('ilegivel');
});

it('resposta fora do esquema, erro de rede ou sem chave viram falhou', function () {
    Http::fake(['*' => Http::response(leituraMatResposta('{"legivel": true}'))]);
    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['status'])->toBe('falhou');

    Http::fake(['*' => Http::response(leituraMatResposta('isto não é json'))]);
    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['status'])->toBe('falhou');

    Http::fake(['*' => Http::response('erro', 503)]);
    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['status'])->toBe('falhou');

    config()->set('services.gemini.key', '');
    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['status'])->toBe('falhou');
});

it('PDF acima de 15 MB ou de 40 páginas não chama o modelo', function () {
    Http::fake();

    config()->set('cartorio.leitura_matricula.max_bytes', 100);
    $grande = app(LeituraMatricula::class)->ler(leituraMatArquivo(str_repeat('x', 200)));

    config()->set('cartorio.leitura_matricula.max_bytes', 15 * 1024 * 1024);
    $longa = app(LeituraMatricula::class)->ler(leituraMatArquivo(str_repeat("<< /Type /Page >>\n", 41)));

    expect($grande['status'])->toBe('ilegivel')->and($longa['status'])->toBe('ilegivel');
    Http::assertNothingSent();
});

it('alertas: venda depois de penhora que ainda valia', function () {
    $alertas = app(LeituraMatricula::class)->alertas([
        'cadeia' => [['ato' => 'R.5', 'data' => '01/03/2022', 'forma' => 'compra_e_venda']],
        'onus_vigentes' => [['ato' => 'Av.4', 'tipo' => 'penhora', 'data' => '10/01/2021']],
        'onus_cancelados' => [], 'proprietarios_atuais' => [],
    ]);

    expect(array_column($alertas, 'codigo'))->toContain('venda_apos_constricao', 'onus_sem_cancelamento')
        ->and(collect($alertas)->firstWhere('codigo', 'venda_apos_constricao')['nivel'])->toBe('vermelho');
});

it('alertas: penhora cancelada ANTES da venda não acusa', function () {
    $alertas = app(LeituraMatricula::class)->alertas([
        'cadeia' => [['ato' => 'R.5', 'data' => '01/03/2022', 'forma' => 'compra_e_venda']],
        'onus_vigentes' => [],
        'onus_cancelados' => [['ato' => 'Av.4', 'tipo' => 'penhora', 'data' => '10/01/2021', 'ato_cancelamento' => 'Av.5', 'data_cancelamento' => '01/02/2022']],
        'proprietarios_atuais' => [],
    ]);

    expect($alertas)->toBe([]);
});

it('alertas: alienação fiduciária ativa e duas transmissões em 12 meses', function () {
    $alertas = app(LeituraMatricula::class)->alertas([
        'cadeia' => [
            ['ato' => 'R.2', 'data' => '01/01/2023', 'forma' => 'compra_e_venda'],
            ['ato' => 'R.3', 'data' => '15/10/2023', 'forma' => 'compra_e_venda'],
        ],
        'onus_vigentes' => [['ato' => 'R.4', 'tipo' => 'alienacao_fiduciaria', 'data' => '15/10/2023']],
        'onus_cancelados' => [], 'proprietarios_atuais' => [],
    ]);

    expect(array_column($alertas, 'codigo'))->toContain('alienacao_fiduciaria', 'transmissoes_proximas');
});

it('alertas: titular falecido e imóvel em nome de PJ', function () {
    $alertas = app(LeituraMatricula::class)->alertas([
        'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => [],
        'proprietarios_atuais' => [
            ['nome' => 'JOSÉ', 'documento' => null, 'ato' => 'R.2', 'falecido' => true],
            ['nome' => 'CONSTRUTORA ALFA LTDA', 'documento' => '11222333000181', 'ato' => 'R.3'],
        ],
    ]);

    expect(array_column($alertas, 'codigo'))->toBe(['titular_falecido', 'titular_pj']);
});

it('nenhum alerta → lista vazia, e nada da saída diz "livre de ônus"', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida()))]);
    $servico = app(LeituraMatricula::class);
    $saida = $servico->ler(leituraMatArquivo());
    $alertas = $servico->alertas($saida['leitura']);

    expect($alertas)->toBe([])
        ->and(mb_strtolower(json_encode([$saida, $alertas, LeituraMatricula::SEM_ONUS], JSON_UNESCAPED_UNICODE)))->not->toContain('livre de ônus');
});

it('registro sem transmitente e sem forma de transmissão sai da cadeia (cédula, hipoteca)', function () {
    $dados = leituraMatValida();
    array_unshift($dados['cadeia'], ['ato' => 'R.1', 'data' => '18/12/1985', 'forma' => 'outra', 'transmitentes' => [],
        'adquirentes' => [['nome' => 'LUIZ', 'documento' => null]], 'trecho' => 'R.1 cédula de crédito comercial com hipoteca']);
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect(array_column($saida['leitura']['cadeia'], 'ato'))->toBe(['R.4'])->and($saida['medicao']['sem_ato'])->toBe(1);
});

it('alerta de PJ reconhece companhia securitizadora sem CNPJ legível', function () {
    $alertas = app(LeituraMatricula::class)->alertas(['cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => [],
        'proprietarios_atuais' => [['nome' => 'VERT COMPANHIA SECURITIZADORA', 'documento' => null, 'ato' => 'AV.13']]]);

    expect(array_column($alertas, 'codigo'))->toBe(['titular_pj']);
});

it('OpenAI: PDF como input_file, JSON Schema estrito e envelope da Responses API', function () {
    config()->set('cartorio.leitura_matricula.modelo', 'gpt-6-luna');
    config()->set('services.openai.key', 'sk-teste');
    Http::fake(['api.openai.com/*' => Http::response([
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(leituraMatValida(), JSON_UNESCAPED_UNICODE)]]]],
        'usage' => ['input_tokens' => 3000, 'output_tokens' => 2000],
    ])]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['status'])->toBe('concluida')
        ->and($saida['medicao']['tokens_saida'])->toBe(4000)
        // Duas leituras independentes em paralelo (padrão): o custo é das duas.
        ->and($saida['medicao']['leituras'])->toBe(2)
        ->and($saida['medicao']['custo_reais'])->toBe(round(2 * (3000 * 0.10 + 2000 * 0.50) / 1e6 * 5.4, 4));
    Http::assertSentCount(2);
    Http::assertSent(function ($req) {
        $d = $req->data();

        return str_ends_with($req->url(), '/responses')
            && data_get($d, 'input.0.content.0.type') === 'input_file'
            && str_starts_with((string) data_get($d, 'input.0.content.0.file_data'), 'data:application/pdf;base64,')
            && data_get($d, 'text.format.strict') === true
            && data_get($d, 'text.format.schema.additionalProperties') === false
            && in_array('null', (array) data_get($d, 'text.format.schema.properties.motivo_ilegivel.type'), true);
    });
});

it('trava de nomes: credor que não está no trecho do ato cai', function () {
    $dados = leituraMatValida(['onus_cancelados' => [['ato' => 'R.9', 'tipo' => 'alienacao_fiduciaria', 'credor' => 'VERT COMPANHIA SECURITIZADORA',
        'ato_cancelamento' => 'AV.13', 'trecho' => 'R.9 CREDORA FIDUCIÁRIA: BARI COMPANHIA HIPOTECÁRIA']]]);
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $o = app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['onus_cancelados'][0];

    expect($o['credor'])->toBeNull()->and($o['credor_nao_conferido'])->toBeTrue();
});

it('número conferido contra outro trecho do MESMO ato passa; de outro ato, não', function () {
    $dados = leituraMatValida();
    $dados['proprietarios_atuais'][0]['trecho'] = 'R.4 ... MARIA DA SILVA adquiriu';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['proprietarios_atuais'][0]['documento'])->toBe('52998224725');
});

it('ato em grafia antiga (R/Nº01) entra, e compromisso registrado é ônus', function () {
    $dados = leituraMatValida(['onus_vigentes' => [['ato' => 'R/Nº01', 'tipo' => 'compromisso_compra_venda', 'credor' => 'VANIA REGINA', 'trecho' => 'R/Nº01 compromisso de compra e venda a VANIA REGINA']]]);
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $o = app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['onus_vigentes'];

    expect($o)->toHaveCount(1)->and($o[0]['tipo'])->toBe('compromisso_compra_venda')
        ->and(LeituraMatricula::chaveAto('R/Nº01'))->toBe('R1')->and(LeituraMatricula::chaveAto('R.07/8.990'))->toBe('R7');
});

it('alerta de consolidação fiduciária quando o dono atual veio do ato que extinguiu a fiduciária', function () {
    $alertas = app(LeituraMatricula::class)->alertas(['cadeia' => [], 'onus_vigentes' => [],
        'onus_cancelados' => [['ato' => 'R.9', 'tipo' => 'alienacao_fiduciaria', 'ato_cancelamento' => 'AV.13']],
        'proprietarios_atuais' => [['nome' => 'MARIA', 'documento' => null, 'ato' => 'AV. 13']]]);

    expect(array_column($alertas, 'codigo'))->toContain('consolidacao_fiduciaria');
});

it('fusão: cada leitura preenche o que a outra esqueceu, sem criar dado', function () {
    $a = ['imovel' => ['matricula' => '98.244', 'area' => null], 'proprietarios_atuais' => [['nome' => 'VERT', 'documento' => null, 'ato' => 'AV.13']],
        'cadeia' => [['ato' => 'R.08', 'data' => '15/09/2015', 'forma' => 'heranca_partilha', 'valor' => null,
            'transmitentes' => [['nome' => 'ESPOLIO', 'documento' => null]], 'adquirentes' => [['nome' => 'YVELIZE', 'documento' => '96525711134']]]],
        'onus_vigentes' => [], 'onus_cancelados' => [['ato' => 'R.09', 'tipo' => 'alienacao_fiduciaria', 'credor' => 'BARI', 'ato_cancelamento' => 'AV.13']]];
    $b = ['imovel' => ['matricula' => '98.244', 'area' => '1.057,50 m²'], 'proprietarios_atuais' => [['nome' => 'VERT', 'documento' => '25005683000109', 'ato' => 'AV.13']],
        'cadeia' => [['ato' => 'R.8/98.244', 'data' => '15/09/2015', 'forma' => 'heranca_partilha', 'valor' => 'R$ 102.400,00',
            'transmitentes' => [['nome' => 'ESPOLIO', 'documento' => '15217507934']], 'adquirentes' => [['nome' => 'YVELIZE', 'documento' => null]]],
            ['ato' => 'R.05', 'data' => '02/10/1989', 'forma' => 'compra_e_venda', 'transmitentes' => [['nome' => 'PETRELLI']], 'adquirentes' => []]],
        'onus_vigentes' => [], 'onus_cancelados' => [['ato' => 'R.9', 'tipo' => 'alienacao_fiduciaria', 'credor' => null, 'ato_cancelamento' => 'AV.13']]];

    $m = LeituraMatricula::mesclar([$a, $b]);

    expect($m['imovel']['area'])->toBe('1.057,50 m²')
        ->and($m['proprietarios_atuais'])->toHaveCount(1)
        ->and($m['proprietarios_atuais'][0]['documento'])->toBe('25005683000109')
        ->and(array_column($m['cadeia'], 'ato'))->toBe(['R.05', 'R.08'])
        ->and($m['cadeia'][1]['valor'])->toBe('R$ 102.400,00')
        ->and($m['cadeia'][1]['transmitentes'][0]['documento'])->toBe('15217507934')
        ->and($m['cadeia'][1]['adquirentes'][0]['documento'])->toBe('96525711134')
        ->and($m['onus_cancelados'])->toHaveCount(1)
        ->and($m['onus_cancelados'][0]['credor'])->toBe('BARI');
});

it('fusão: ônus vigente numa leitura e cancelado na outra fica vigente com "conferir"', function () {
    $o = ['ato' => 'Av.4', 'tipo' => 'penhora', 'credor' => 'X'];
    $m = LeituraMatricula::mesclar([
        ['imovel' => [], 'proprietarios_atuais' => [], 'cadeia' => [], 'onus_vigentes' => [$o], 'onus_cancelados' => []],
        ['imovel' => [], 'proprietarios_atuais' => [], 'cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => [$o + ['ato_cancelamento' => 'Av.5']]],
    ]);

    expect($m['onus_vigentes'])->toHaveCount(1)->and($m['onus_cancelados'])->toBe([])
        ->and($m['onus_vigentes'][0]['observacao'])->toContain('Conferir');
});

it('custo da leitura vai para o ledger de provedores (saldo da OpenAI no admin)', function () {
    config()->set('cartorio.leitura_matricula.modelo', 'gpt-6-luna');
    config()->set('services.openai.key', 'sk-teste');
    Http::fake(['api.openai.com/*' => Http::response([
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(leituraMatValida(), JSON_UNESCAPED_UNICODE)]]]],
        'usage' => ['input_tokens' => 3000, 'output_tokens' => 2000],
    ])]);

    app(LeituraMatricula::class)->paraConta(null, 'smoke')->ler(leituraMatArquivo());

    $linha = App\Models\ProvedorCusto::where('provedor', 'openai')->latest('id')->first();
    expect($linha)->not->toBeNull()
        ->and($linha->slug)->toBe('responses/gpt-6-luna')
        ->and($linha->origem)->toBe('smoke')
        ->and((float) $linha->custo_reais)->toBe(round(2 * (3000 * 0.10 + 2000 * 0.50) / 1e6 * 5.4, 4));
});

it('valor longe do início do ato passa pela trava quando vem no trecho_valor', function () {
    $dados = leituraMatValida();
    $dados['cadeia'][0]['valor'] = 'R$ 102.400,00';
    $dados['cadeia'][0]['trecho_valor'] = 'VALOR:- R$ 102.400,00 (cento e dois mil e quatrocentos reais)';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['leitura']['cadeia'][0]['valor'])->toBe('R$ 102.400,00');
});

it('sem a passagem do valor, o mesmo número cai: a trava não aceita número sem prova', function () {
    $dados = leituraMatValida();
    $dados['cadeia'][0]['valor'] = 'R$ 102.400,00';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['cadeia'][0]['valor'])->toBeNull();
});

/**
 * A forma da matrícula 28.651 de Lages (pedido 6 da Ficha, 15/12/2026), com nomes trocados: o cartório escreve "R.-1",
 * com ponto E hífen, e o banco que retomou o imóvel aparece no último ato só como "anteriormente qualificada".
 */
function leituraMatRetomada(array $sobrepor = []): array
{
    return leituraMatValida($sobrepor + [
        'proprietarios_atuais' => [
            ['nome' => 'BANCO EXEMPLO', 'documento' => '', 'fracao' => 'totalidade', 'forma_aquisicao' => 'outra', 'data_aquisicao' => '04/08/2026', 'ato' => 'R.-7/12.345',
                'trecho' => 'CONSOLIDAÇÃO DA PROPRIEDADE FIDUCIÁRIA do imóvel em favor do BANCO EXEMPLO, anteriormente qualificado.'],
        ],
        'cadeia' => [
            ['ato' => 'R.-5/12.345', 'data' => '14/11/2024', 'forma' => 'compra_e_venda',
                'transmitentes' => [['nome' => 'JOANA PRADO', 'documento' => '529.982.247-25']],
                'adquirentes' => [['nome' => 'BRUNA ALVES', 'documento' => '111.444.777-35']],
                'trecho' => 'R.-5/12.345 JOANA PRADO, CPF 529.982.247-25, VENDEU a BRUNA ALVES, CPF 111.444.777-35'],
            ['ato' => 'R.-7/12.345', 'data' => '04/08/2026', 'forma' => 'outra',
                'transmitentes' => [['nome' => 'BRUNA ALVES', 'documento' => '']],
                'adquirentes' => [['nome' => 'BANCO EXEMPLO', 'documento' => '']],
                'trecho' => 'R.-7/12.345 devedora BRUNA ALVES, anteriormente qualificada, consolidação em favor do BANCO EXEMPLO, anteriormente qualificado'],
        ],
        'onus_cancelados' => [
            ['ato' => 'R.-6/12.345', 'tipo' => 'alienacao_fiduciaria', 'data' => '14/11/2024', 'credor' => 'BANCO EXEMPLO', 'credor_documento' => '11.222.333/0001-81',
                'ato_cancelamento' => 'R.-7/12.345', 'trecho' => 'R.-6/12.345 ALIENAÇÃO FIDUCIÁRIA ao BANCO EXEMPLO, CNPJ 11.222.333/0001-81'],
        ],
    ]);
}

it('ato escrito com ponto e hífen ("R.-5") entra na cadeia e nos ônus', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatRetomada()))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect(array_column($saida['leitura']['cadeia'], 'ato'))->toBe(['R.-5/12.345', 'R.-7/12.345'])
        ->and(array_column($saida['leitura']['onus_cancelados'], 'ato'))->toBe(['R.-6/12.345'])
        ->and($saida['medicao']['sem_ato'])->toBe(0);
});

it('parte "anteriormente qualificada" recebe o documento que a própria matrícula deu a ela em outro ato', function () {
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatRetomada()))]);

    $l = app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura'];

    expect($l['proprietarios_atuais'][0]['documento'])->toBe('11222333000181')
        ->and($l['cadeia'][1]['transmitentes'][0]['documento'])->toBe('11144477735')
        ->and($l['cadeia'][1]['adquirentes'][0]['documento'])->toBe('11222333000181');
});

it('sem o "qualificado" no ato, ou com dois documentos para o mesmo nome, o documento continua vazio', function () {
    $semFrase = leituraMatRetomada();
    $semFrase['proprietarios_atuais'][0]['trecho'] = 'CONSOLIDAÇÃO DA PROPRIEDADE FIDUCIÁRIA em favor do BANCO EXEMPLO';
    $semFrase['cadeia'] = [$semFrase['cadeia'][0]];
    $doisDocs = leituraMatRetomada();
    $doisDocs['onus_cancelados'][] = ['ato' => 'R.-2/12.345', 'tipo' => 'hipoteca', 'credor' => 'BANCO EXEMPLO', 'credor_documento' => '00.360.305/0001-04', 'ato_cancelamento' => 'Av.-3/12.345',
        'trecho' => 'R.-2/12.345 hipoteca ao BANCO EXEMPLO, CNPJ 00.360.305/0001-04'];

    foreach ([$semFrase, $doisDocs] as $dados) {
        Http::swap(new Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(leituraMatResposta($dados))]);
        expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['proprietarios_atuais'][0]['documento'])->toBeNull();
    }
});

it('alerta de consolidação fiduciária quando só o trecho do dono conta a retomada', function () {
    $alertas = app(LeituraMatricula::class)->alertas(['cadeia' => [], 'onus_vigentes' => [], 'onus_cancelados' => [],
        'proprietarios_atuais' => [['nome' => 'BANCO EXEMPLO', 'documento' => null, 'ato' => 'R.-7/12.345', 'forma_aquisicao' => 'outra',
            'trecho' => 'CONSOLIDAÇÃO DA PROPRIEDADE FIDUCIÁRIA do imóvel objeto desta matrícula em favor do BANCO EXEMPLO']]]);

    expect(array_column($alertas, 'codigo'))->toContain('consolidacao_fiduciaria');
});

it('quem vende sem documento herda o que a matrícula deu a ele quando comprou, mesmo sem "qualificada" no trecho', function () {
    $dados = leituraMatRetomada();
    $dados['cadeia'][1]['trecho'] = 'R.-7/12.345 devedora BRUNA ALVES [...] consolidação em favor do BANCO EXEMPLO';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $l = app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura'];

    expect($l['cadeia'][1]['transmitentes'][0]['documento'])->toBe('11144477735');
});

it('quem vende sem documento e sem compra registrada antes continua vazio', function () {
    $dados = leituraMatRetomada();
    $dados['cadeia'][1]['trecho'] = 'R.-7/12.345 devedora BRUNA ALVES [...] consolidação em favor do BANCO EXEMPLO';
    $dados['cadeia'][0]['adquirentes'][0]['nome'] = 'OUTRA PESSOA';
    $dados['cadeia'][0]['trecho'] = 'R.-5/12.345 JOANA PRADO, CPF 529.982.247-25, VENDEU a OUTRA PESSOA, CPF 111.444.777-35';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    expect(app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['cadeia'][1]['transmitentes'][0]['documento'])->toBeNull();
});

it('a fiduciária do banco que consolidou a propriedade sai de em vigor; a de outro credor fica', function () {
    $dados = leituraMatRetomada();
    $fiduciaria = $dados['onus_cancelados'][0];
    unset($fiduciaria['ato_cancelamento']);
    $outra = ['ato' => 'R.-3/12.345', 'tipo' => 'alienacao_fiduciaria', 'data' => '10/01/2020', 'credor' => 'FUNDO FAR', 'trecho' => 'R.-3/12.345 ALIENAÇÃO FIDUCIÁRIA ao FUNDO FAR'];
    $dados['onus_cancelados'] = [];
    $dados['onus_vigentes'] = [$fiduciaria, $outra];
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    $leitor = app(LeituraMatricula::class);
    $l = $leitor->ler(leituraMatArquivo())['leitura'];
    $codigos = array_column($leitor->alertas($l), 'codigo');

    expect(array_column($l['onus_vigentes'], 'ato'))->toBe(['R.-3/12.345'])
        ->and($l['onus_cancelados'][0])->toMatchArray(['ato' => 'R.-6/12.345', 'ato_cancelamento' => 'R.-7/12.345', 'data_cancelamento' => '04/08/2026'])
        ->and($l['onus_cancelados'][0]['observacao'])->toContain('consolidação')
        ->and($codigos)->toContain('consolidacao_fiduciaria');
});

it('sem consolidação, a fiduciária do mesmo banco que é dono continua em vigor', function () {
    $dados = leituraMatRetomada();
    $fiduciaria = $dados['onus_cancelados'][0];
    unset($fiduciaria['ato_cancelamento']);
    $dados['onus_cancelados'] = [];
    $dados['onus_vigentes'] = [$fiduciaria];
    $dados['proprietarios_atuais'][0]['trecho'] = 'R.-7/12.345 VENDA ao BANCO EXEMPLO, anteriormente qualificado.';
    $dados['proprietarios_atuais'][0]['forma_aquisicao'] = 'compra_e_venda';
    Http::fake(['*' => Http::response(leituraMatResposta($dados))]);

    expect(array_column(app(LeituraMatricula::class)->ler(leituraMatArquivo())['leitura']['onus_vigentes'], 'ato'))->toBe(['R.-6/12.345']);
});

it('confere os campos da certidão escaneada com o trecho da leitura', function () {
    $this->travelTo(now()->setDate(2026, 12, 18));
    $doc = ['emitido_em' => '19/10/2026', 'validade_dias' => '15', 'trecho' => 'Emitida em 19/10/2026. Certidão válida por 15 dias.'];
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida(['documento' => $doc])))]);
    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());
    expect($saida['leitura']['documento'])->toBe(['emitido_em' => '2026-10-19', 'validade_dias' => 15]);
});

it('esquema 3: área do terreno, área construída da averbação e tipo saem conferidos', function () {
    $imovel = ['matricula' => '12.345', 'cartorio' => '1º RI', 'descricao' => 'Casa no lote 14', 'area' => '360,00 m²',
        'area_terreno' => '360,00 m²', 'area_construida' => '120,50 m²', 'tipo' => 'casa', 'endereco' => 'Rua A, 10',
        'trecho' => 'MATRÍCULA Nº 12.345. Lote 14 da quadra M, com 360,00 m²',
        'trecho_construcao' => 'Av.5/12.345 averba-se a construção de uma casa com 120,50 m² de área construída'];
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida(['imovel' => $imovel])))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['recusados'])->toBe(0)
        ->and($saida['leitura']['versao_esquema'])->toBe(3)
        ->and($saida['leitura']['imovel']['area_terreno'])->toBe('360,00 m²')
        ->and($saida['leitura']['imovel']['area_construida'])->toBe('120,50 m²')
        ->and($saida['leitura']['imovel']['tipo'])->toBe('casa')
        ->and($saida['leitura']['imovel'])->not->toHaveKey('trecho_construcao');
});

it('esquema 3: área construída sem prova no documento some SEM contar como recusa; tipo fora da lista vira null', function () {
    $imovel = ['matricula' => '12.345', 'cartorio' => '1º RI', 'descricao' => 'Lote 14', 'area' => '360,00 m²',
        'area_terreno' => '360,00 m²', 'area_construida' => '210,00 m²', 'tipo' => 'mansão', 'endereco' => 'Rua A, 10',
        'trecho' => 'MATRÍCULA Nº 12.345. Lote 14 da quadra M, com 360,00 m²'];
    Http::fake(['*' => Http::response(leituraMatResposta(leituraMatValida(['imovel' => $imovel])))]);

    $saida = app(LeituraMatricula::class)->ler(leituraMatArquivo());

    expect($saida['recusados'])->toBe(0)
        ->and($saida['leitura']['imovel']['area_terreno'])->toBe('360,00 m²')
        ->and($saida['leitura']['imovel']['area_construida'])->toBeNull()
        ->and($saida['leitura']['imovel']['tipo'])->toBeNull();
});
