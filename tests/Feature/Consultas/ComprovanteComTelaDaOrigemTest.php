<?php

use App\Jobs\CapturarTelaOrigemJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\Providers\SiamProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Origem que não emite documento (CETESB, SIAM/MG): a TELA é toda a evidência que existe.
 *
 * O que estes casos travam:
 *   1. a página crua fica arquivada COMO VEIO — converter para PDF quebraria o SHA-256 que o
 *      comprovante imprime, e o hash é o que amarra o arquivo à captura;
 *   2. a procedência (URL, params, HTTP, hash) fica no arquivo interno; desde 2026-10-08
 *      requisições técnicas não saem no PDF, e relatórios não anexam evidências sintéticas;
 *   3. o job da imagem NUNCA sobrescreve comprovante que não seja o nosso sintético, e o arquivo
 *      trocado continua rastreável (senão vira arquivo sem dono na cota do cliente).
 */
beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.comprovantes.arquivar', true);
    config()->set('consultas.comprovantes.html_para_pdf', true);
    config()->set('consultas.providers.siam.base_url', 'https://siam.test/siam/processo');
    config()->set('consultas.providers.siam.pausa_ms', 0);
    config()->set('rpa.token', 'token-de-teste');
});

function telaSiam(int $total, string $miolo = ''): string
{
    return mb_convert_encoding(
        '<html><body><span class="UptInputHeader"> Total de Registros: '.$total.'</span>'
        .'<table class="OraTable"><tbody>'.$miolo.'</tbody></table></body></html>',
        'ISO-8859-1',
        'UTF-8',
    );
}

it('guarda a página de cada requisição com a procedência dela', function () {
    Http::fake(fn () => Http::response(telaSiam(0)));

    $resposta = app(SiamProvider::class)->consultar('siam/processos', ['documento' => '33592510000154']);

    // Os dois caminhos da fonte: empreendedor (POST) e empreendimento (GET).
    expect($resposta->paginas)->toHaveCount(2);

    $busca = collect($resposta->paginas)->firstWhere('metodo', 'POST');
    expect($busca['url'])->toBe('https://siam.test/siam/processo/index.jsp')
        ->and($busca['http'])->toBe(200)
        ->and($busca['params']['cpf_cnpj'])->toBe('33592510000154')
        // O hash é dos bytes RECEBIDOS: é ele que o papel imprime e o que permite conferir depois.
        ->and($busca['sha256'])->toBe(hash('sha256', telaSiam(0)))
        ->and($busca['bytes'])->toBe(strlen(telaSiam(0)))
        ->and($busca['html'])->toBe(telaSiam(0));
});

it('põe a tela de RESULTADO na frente e a de busca por último', function () {
    Http::fake(fn () => Http::response(telaSiam(0)));

    $paginas = app(SiamProvider::class)->consultar('siam/processos', ['documento' => '33592510000154'])->paginas;

    // 🔴 A ordem do documento é a de LEITURA, não a de download: o comprovante que abre no
    // formulário de busca — tela quase vazia — parece não ter achado nada.
    expect($paginas[0]['principal'])->toBeTrue()
        ->and($paginas[0]['metodo'])->toBe('GET')
        ->and(end($paginas)['principal'])->toBeFalse()
        ->and(end($paginas)['titulo'])->toBe('Pesquisa por empreendedor');
});

it('página acima do teto entra na procedência sem o corpo', function () {
    config()->set('consultas.comprovantes.paginas_origem.max_bytes_pagina', 10);
    Http::fake(fn () => Http::response(telaSiam(0)));

    $resposta = app(SiamProvider::class)->consultar('siam/processos', ['documento' => '33592510000154']);

    expect($resposta->paginas[0]['html'])->toBeNull()
        // Tamanho e hash continuam VERDADEIROS: o papel declara os bytes que a origem devolveu,
        // não os que couberam no arquivo.
        ->and($resposta->paginas[0]['sha256'])->toBe(hash('sha256', telaSiam(0)));
});

it('página além do teto de ARQUIVO mantém a procedência — nenhuma linha do papel fica sem origem', function () {
    // 🔴 O teto era um só, e quem passava dele SUMIA: a CETESB abre 1 busca + até 12 fichas = 13
    // páginas contra um teto de 8, e as unidades 9 a 13 continuavam impressas na tabela do
    // comprovante sem endereço, sem hash e fora da `assinaturaDaOrigem()` — o documento afirmava
    // linhas que a seção "de onde o dado veio" não cobria. Hoje o teto de arquivo limita o PESO
    // (o HTML guardado, que conta na cota) e a procedência continua saindo para todas.
    config()->set('consultas.comprovantes.paginas_origem.max_paginas', 1);
    Http::fake(fn () => Http::response(telaSiam(0)));

    $paginas = app(SiamProvider::class)->consultar('siam/processos', ['documento' => '33592510000154'])->paginas;

    expect($paginas)->toHaveCount(2);

    $comCorpo = collect($paginas)->filter(fn (array $p) => $p['html'] !== null);
    expect($comCorpo)->toHaveCount(1);

    // A que ficou sem corpo continua dizendo de onde veio, com hash e tamanho dos bytes RECEBIDOS.
    foreach ($paginas as $pagina) {
        expect($pagina['url'])->toStartWith('https://siam.test/')
            ->and($pagina['http'])->toBe(200)
            ->and($pagina['bytes'])->toBe(strlen(telaSiam(0)))
            ->and($pagina['sha256'])->toBe(hash('sha256', telaSiam(0)));
    }
});

it('o teto de PROCEDÊNCIA é que corta a coleta, e nunca fica abaixo do de arquivo', function () {
    // Quem para a coleta é o teto de procedência; o de arquivo só decide quem leva corpo. E ele
    // NUNCA fica abaixo do de arquivo (`max()` dos dois): configuração desatenta não pode fazer o
    // sistema arquivar página que não tem linha de procedência no papel.
    config()->set('consultas.comprovantes.paginas_origem.max_paginas', 1);
    config()->set('consultas.comprovantes.paginas_origem.max_procedencia', 1);
    Http::fake(fn () => Http::response(telaSiam(0)));

    $paginas = app(SiamProvider::class)->consultar('siam/processos', ['documento' => '33592510000154'])->paginas;

    expect($paginas)->toHaveCount(1)
        ->and($paginas[0]['html'])->not->toBeNull();

    // Teto de procedência menor que o de arquivo é ignorado: vence o maior dos dois.
    config()->set('consultas.comprovantes.paginas_origem.max_paginas', 2);
    config()->set('consultas.comprovantes.paginas_origem.max_procedencia', 1);

    $paginas = app(SiamProvider::class)->consultar('siam/processos', ['documento' => '33592510000154'])->paginas;

    expect($paginas)->toHaveCount(2);
});

it('arquiva a página crua como html, sem passar pelo dompdf', function () {
    $html = '<html><body>tela da origem</body></html>';

    $arquivo = app(ComprovanteArquivador::class)->arquivarPaginaOrigem($html, 42, 'SIAM pagina 1');

    expect($arquivo['path'])->toEndWith('.html');
    // 🔴 Byte a byte: é o que o SHA-256 do comprovante aponta.
    expect(Storage::disk('local')->get($arquivo['path']))->toBe($html);
});

it('preserva a imagem da tela e omite requisições técnicas no comprovante', function () {
    $pdf = app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(42, 'siam_processos', 'SIAM', [
        'documento' => '33592510000154',
        'registros' => [['processo' => '10807/2012']],
        'colunas' => ['processo' => 'Processo'],
        'procedencia' => [[
            'titulo' => 'Pesquisa por empreendedor',
            'url' => 'https://siam.test/siam/processo/index.jsp',
            'metodo' => 'POST',
            'params' => ['cpf_cnpj' => '33592510000154'],
            'http' => 200,
            'bytes' => 27866,
            'sha256' => str_repeat('a', 64),
        ]],
        'capturas' => [[
            'titulo' => 'Pesquisa por empreendedor',
            // 1x1 PNG: o que se afirma aqui é que a imagem ENTRA no documento.
            'imagens' => ['data:image/png;base64,'.base64_encode(base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            ))],
            'cortado' => false,
        ]],
    ]);

    expect($pdf)->not->toBeNull();

    $textoPdf = new \Symfony\Component\Process\Process(['pdftotext', Storage::disk('local')->path($pdf['path']), '-']);
    $textoPdf->mustRun();
    expect($textoPdf->getOutput())->not->toContain('https://siam.test/siam/processo/index.jsp')
        ->not->toContain('cpf_cnpj=')->not->toContain('HTTP 200')
        ->not->toContain(str_repeat('a', 64));

    $conteudo = Storage::disk('local')->get($pdf['path']);
    // Imagem embutida faz o PDF crescer e nasce uma 2ª página (a tela abre em folha nova).
    expect($conteudo)->toStartWith('%PDF')
        ->and(substr_count($conteudo, '/Type /Page'))->toBeGreaterThan(1);
});

/** Cenário mínimo: um resultado já com comprovante sintético e uma página arquivada. */
function cenarioTelaDaOrigem(): array
{
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => '33592510000154', 'razao_social' => 'VALE S.A.', 'origem_tipo' => 'MANUAL',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => ['siam_processos'],
    ]);

    Storage::disk('local')->put('comprovantes/'.$user->id.'/2026/08/pagina.html', '<html>tela</html>');
    Storage::disk('local')->put('comprovantes/'.$user->id.'/2026/08/sintetico.pdf', '%PDF-velho');

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => [
            'siam_processos' => [
                'status_consulta' => 'SUCESSO',
                'registros' => [['processo' => '10807/2012']],
                'comprovante_arquivo' => 'comprovantes/'.$user->id.'/2026/08/sintetico.pdf',
                'comprovante_sintetico' => true,
                'origem_paginas' => [[
                    'titulo' => 'Pesquisa por empreendedor',
                    'url' => 'https://siam.test/siam/processo/index.jsp',
                    'metodo' => 'POST', 'http' => 200, 'bytes' => 15, 'sha256' => str_repeat('b', 64),
                    'arquivo' => 'comprovantes/'.$user->id.'/2026/08/pagina.html',
                ]],
            ],
        ],
    ]);

    return [$user, $participante, $resultado];
}

/**
 * Dublê do container: grava o PNG no destino que o job escolheu, como o chromium faria, e devolve
 * o caminho relativo a `storage/` — sem subir browser nenhum.
 */
function rpaComCaptura(): void
{
    app()->instance(RpaClient::class, new class extends RpaClient
    {
        public function configurado(): bool
        {
            return true;
        }

        public function capturarTelas(array $paginas, string $destino): array
        {
            // O que o container RECEBE é metade do que se prova aqui: carimbo e destaque saem do
            // Laravel, e é só neste ponto que dá para afirmar o que foi mandado.
            app()->instance('teste.captura.paginas', $paginas);

            $relativo = Illuminate\Support\Str::after($destino, 'app/private/').'/captura-0-0.png';

            Storage::disk('local')->put($relativo, base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            ));

            return ['estado' => 'SUCESSO', 'capturas' => [[
                'titulo' => 'Pesquisa por empreendedor',
                'arquivos' => ['app/private/'.$relativo],
                'cortado' => false,
            ]]];
        }
    });
}

it('troca o comprovante pelo que tem a imagem e mantém o anterior rastreável', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();

    (new CapturarTelaOrigemJob(
        $resultado->consulta_lote_id, 'participante', $participante->id,
        'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
    ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));

    $bloco = (array) $resultado->fresh()->resultado_dados['siam_processos'];

    expect($bloco['comprovante_com_tela'])->toBeTrue()
        ->and($bloco['comprovante_arquivo'])->not->toBe('comprovantes/'.$user->id.'/2026/08/sintetico.pdf')
        // 🔴 O PDF sem imagem continua no disco e conta na cota: sem ponteiro ele vira arquivo
        // órfão na central do cliente.
        ->and($bloco['comprovantes_anteriores'])->toContain('comprovantes/'.$user->id.'/2026/08/sintetico.pdf');

    // PNG é insumo: virou bytes dentro do PDF e não fica ocupando o volume.
    expect(Storage::disk('local')->allFiles('rpa-captura'))->toBe([]);
});

it('não toca em comprovante que não seja o nosso sintético', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();

    $dados = (array) $resultado->resultado_dados;
    // A fonte passou a entregar documento próprio: ele vence a nossa imagem.
    unset($dados['siam_processos']['comprovante_sintetico']);
    $resultado->resultado_dados = $dados;
    $resultado->save();

    (new CapturarTelaOrigemJob(
        $resultado->consulta_lote_id, 'participante', $participante->id,
        'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
    ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));

    expect($resultado->fresh()->resultado_dados['siam_processos']['comprovante_arquivo'])
        ->toBe('comprovantes/'.$user->id.'/2026/08/sintetico.pdf');
});

it('manda o carimbo e o alvo a destacar junto de cada página', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();

    (new CapturarTelaOrigemJob(
        $resultado->consulta_lote_id, 'participante', $participante->id,
        'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
    ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));

    $pagina = app('teste.captura.paginas')[0];

    // 🔴 O carimbo existe para a imagem sobreviver ao RECORTE: print colado num e-mail sai do PDF
    // e perde a tabela de procedência. Endereço, hora, alvo e hash têm de estar DENTRO dela.
    expect($pagina['carimbo']['url'])->toBe('https://siam.test/siam/processo/index.jsp')
        ->and($pagina['carimbo']['sha256'])->toBe(str_repeat('b', 64))
        ->and($pagina['carimbo']['documento'])->toBe('33.592.510/0001-54')
        ->and($pagina['carimbo']['alvo'])->toBe('VALE S.A.');

    // As duas grafias do documento (portal mostra ora com pontuação, ora só dígitos) e o NOME —
    // a tela de resultado do SIAM traz a razão social e nenhum CNPJ, e sem o nome ela sairia sem
    // destaque nenhum.
    expect($pagina['destacar'])->toBe(['33592510000154', '33.592.510/0001-54', 'VALE S.A.']);
});

it('a hora do carimbo é a do recebimento dos bytes, no fuso de quem lê', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();

    $dados = $resultado->resultado_dados;
    // 01h30 UTC do dia 26 é 22h30 do dia 25 em São Paulo. Carimbar a hora do servidor dataria a
    // consulta de amanhã — num documento de prova isso é defeito, não detalhe.
    $dados['siam_processos']['origem_paginas'][0]['arquivado_em'] = '2026-08-26T01:30:00+00:00';
    $resultado->resultado_dados = $dados;
    $resultado->save();

    (new CapturarTelaOrigemJob(
        $resultado->consulta_lote_id, 'participante', $participante->id,
        'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
    ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));

    expect(app('teste.captura.paginas')[0]['carimbo']['recebido_em'])->toBe('25/08/2026 22:30');
});

it('o código de conferência muda quando os bytes da origem mudam', function () {
    $comHash = fn (string $sha) => app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(
        42, 'siam_processos', 'SIAM', [
            'documento' => '33592510000154',
            'registros' => [['processo' => '10807/2012']],
            'colunas' => ['processo' => 'Processo'],
            'procedencia' => [['titulo' => 'Resultado', 'url' => 'https://siam.test/x', 'sha256' => $sha]],
        ],
    );

    $codigo = function (?array $arquivo): string {
        // O código impresso no rodapé: 12 hex maiúsculos, gerados pelo `hashDocumento`.
        preg_match('/Doc([0-9A-F]{12})/', tudoQueOPdfDiz($arquivo['path'] ?? ''), $m);

        return $m[1] ?? '';
    };

    $a = $codigo($comHash(str_repeat('a', 64)));
    $b = $codigo($comHash(str_repeat('b', 64)));
    $a2 = $codigo($comHash(str_repeat('a', 64)));

    // 🔴 Sem os bytes da origem no código, duas consultas do MESMO alvo no mesmo dia sairiam com o
    // mesmo número — a conferência provaria só "saiu da OficialData", nunca "é esta consulta".
    expect($a)->not->toBe('')->and($a)->not->toBe($b)
        // E ele é estável: reemitir a MESMA evidência (o job que anexa a imagem reemite) não pode
        // trocar o código no papel que o cliente já guardou.
        ->and($a2)->toBe($a);
});

it('o comando de recaptura acha o comprovante que ficou sem imagem e despacha', function () {
    Illuminate\Support\Facades\Queue::fake();
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();

    // 🔴 A captura falha em SILÊNCIO de propósito (chromium ocupado não pode derrubar consulta já
    // entregue). Sem este comando o comprovante ficaria mais fraco para sempre, sem ninguém saber.
    $this->artisan('consulta:recapturar-tela --pendentes')
        ->expectsOutputToContain('pendente resultado '.$resultado->id.' · siam_processos')
        ->assertSuccessful();

    // Ensaio não despacha nada: reemitir comprovante é troca de arquivo do cliente.
    Illuminate\Support\Facades\Queue::assertNothingPushed();

    $this->artisan('consulta:recapturar-tela --pendentes --executar')->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertPushedOn('rpa', CapturarTelaOrigemJob::class, function ($job) use ($participante) {
        // Rótulo, documento e nome vêm do cadastro — é o que carimba a imagem e nomeia o arquivo.
        return $job->chaveFonte === 'siam_processos'
            && $job->alvoId === $participante->id
            && $job->documento === '33592510000154'
            && $job->rotulo === App\Services\Consultas\ComprovanteArquivador::rotuloFonte('siam_processos', '33592510000154');
    });
});

it('o comando ignora o comprovante que já tem imagem', function () {
    Illuminate\Support\Facades\Queue::fake();
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();

    $dados = $resultado->resultado_dados;
    $dados['siam_processos']['comprovante_com_tela'] = true;
    $resultado->resultado_dados = $dados;
    $resultado->save();

    $this->artisan('consulta:recapturar-tela --pendentes --executar')
        ->expectsOutputToContain('Nada a recapturar')
        ->assertSuccessful();

    Illuminate\Support\Facades\Queue::assertNothingPushed();
});

/**
 * Texto impresso no PDF, sem depender de ferramenta externa (o container de teste não tem
 * `pdftotext`).
 *
 * Os fluxos de conteúdo vêm comprimidos, e o dompdf embute a fonte com codificação de 2 bytes por
 * caractere (`Identity-H`) — cada letra do texto vira `\x00` + o byte ASCII. Por isso o NUL e o
 * espaço saem no fim: o que sai daqui serve para PROCURAR uma sequência, nunca para conferir
 * espaçamento.
 */
function tudoQueOPdfDiz(string $path): string
{
    $bruto = $path === '' ? '' : Storage::disk('local')->get($path);
    $texto = '';

    if (preg_match_all('/stream\r?\n(.*?)endstream/s', (string) $bruto, $m)) {
        foreach ($m[1] as $fluxo) {
            $texto .= (string) @gzuncompress($fluxo);
        }
    }

    preg_match_all('/\((?:\\.|[^\\()])*\)/', $texto, $literais);

    $junto = implode('', array_map(fn (string $l) => substr($l, 1, -1), $literais[0]));

    return preg_replace('/[\s\x00]+/', '', str_replace(['\\(', '\\)'], ['(', ')'], $junto)) ?? '';
}

/**
 * 🔴 Lote 814 (2026-09-30): a SPU devolveu 5 imóveis do BB, o 1º PDF saiu com a ficha, e o PDF
 * REGERADO com a imagem da tela saiu "Nada consta" — este job não repassava as `fichas`, e fonte-
 * ficha não tem `registros`. Nem a hora da consulta: o documento datava pela hora da emissão.
 */
it('ao regerar com a tela, mantém a ficha da fonte e a hora da consulta', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();

    $dados = (array) $resultado->resultado_dados;
    $dados['spu_dados_imoveis'] = [
        'status_consulta' => 'SUCESSO',
        'identificadores' => ['rip' => '0077 0100193-06'],
        'dados' => ['total_imoveis' => 5],
        'imoveis' => [['rip' => '0077 0100193-06', 'endereco' => 'RUA X,1,CENTRO']],
        'mensagem' => 'A SPU registra 5 imóveis da União vinculados a este documento.',
        'consultado_em' => '2026-09-30T19:58:48+00:00',
        'comprovante_arquivo' => 'comprovantes/'.$user->id.'/2026/08/sintetico.pdf',
        'comprovante_sintetico' => true,
        'origem_paginas' => $dados['siam_processos']['origem_paginas'],
    ];
    $resultado->resultado_dados = $dados;
    $resultado->save();

    $espiao = new class extends ComprovanteArquivador
    {
        public array $contexto = [];

        public function arquivarEvidenciaNadaConsta(int $userId, string $chaveFonte, string $rotulo, array $contexto = []): ?array
        {
            $this->contexto = $contexto;

            return ['path' => 'comprovantes/x.pdf', 'arquivado_em' => now()->toIso8601String()];
        }
    };

    (new CapturarTelaOrigemJob(
        $resultado->consulta_lote_id, 'participante', $participante->id,
        'spu_dados_imoveis', $user->id, 'SPU', '00000000000191', 'BANCO DO BRASIL SA',
    ))->handle(app(RpaClient::class), $espiao, app(App\Services\Consultas\FonteRegistry::class));

    expect($espiao->contexto['fichas'] ?? [])->not->toBeEmpty()
        ->and($espiao->contexto['fichas'][0]['listas'][0]['linhas'])->toBe(['0077 0100193-06 - RUA X,1,CENTRO'])
        ->and($espiao->contexto['consultado_em'] ?? null)->toBe('2026-09-30T19:58:48+00:00');
});

it('anexar a tela não apaga o que outra fonte gravou na linha enquanto a imagem era feita', function () {
    // 🔴 Lote #1161 (22/11/2026): o TJRO PJe 2º rodou e sumiu da linha no mesmo segundo em que
    // este job anexava a tela do TJCE. A releitura antes de gravar não bastava: entre ela e o
    // `save()` do JSON inteiro, outra fatia gravava e era apagada.
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();

    $outro = Tests\Support\EscritorConcorrente::na($resultado->id);
    (new CapturarTelaOrigemJob(
        $resultado->consulta_lote_id, 'participante', $participante->id,
        'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
    ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));
    $outro->terminar();

    $dados = (array) $resultado->fresh()->resultado_dados;

    expect($dados['siam_processos']['comprovante_com_tela'] ?? null)->toBeTrue();
    foreach ($outro->gravadas as $chave) {
        expect($dados)->toHaveKey($chave);
    }
});

// Lote 1170 (24/11/2026): o PDF inteiro com a foto cabia em 76 MB, mas o worker chegou ao job com memória
// de jobs anteriores e estourou os 256 MB no meio da imagem. Estouro de memória é fatal e derruba o worker.
it('sem memória para a foto, desiste e mantém o comprovante, sem estourar', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();
    $antes = ini_get('memory_limit');
    ini_set('memory_limit', (string) (memory_get_usage(true) + 32 * 1048576));
    config(['consultas.comprovantes.paginas_origem.captura.memoria_mb' => 1]);
    try {
        (new CapturarTelaOrigemJob(
            $resultado->consulta_lote_id, 'participante', $participante->id,
            'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
        ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));
    } finally {
        ini_set('memory_limit', $antes);
    }

    $bloco = (array) $resultado->fresh()->resultado_dados['siam_processos'];
    expect($bloco['comprovante_arquivo'])->toBe('comprovantes/'.$user->id.'/2026/08/sintetico.pdf')
        ->and($bloco)->not->toHaveKey('comprovante_com_tela')
        ->and(Storage::disk('local')->allFiles('rpa-captura'))->toBe([]);
});

it('dá folga de memória só enquanto monta o PDF com a foto e devolve o limite do worker', function () {
    [$user, $participante, $resultado] = cenarioTelaDaOrigem();
    rpaComCaptura();
    app()->instance(ComprovanteArquivador::class, new class extends ComprovanteArquivador
    {
        public function arquivarEvidenciaNadaConsta(int $userId, string $chaveFonte, string $rotulo, array $contexto = []): ?array
        {
            app()->instance('teste.limite.no.pdf', ini_get('memory_limit'));

            return parent::arquivarEvidenciaNadaConsta($userId, $chaveFonte, $rotulo, $contexto);
        }
    });
    $antes = ini_get('memory_limit');
    $doWorker = (string) (memory_get_usage(true) + 32 * 1048576);
    ini_set('memory_limit', $doWorker);
    config(['consultas.comprovantes.paginas_origem.captura.memoria_mb' => 1024]);
    try {
        (new CapturarTelaOrigemJob(
            $resultado->consulta_lote_id, 'participante', $participante->id,
            'siam_processos', $user->id, 'SIAM', '33592510000154', 'VALE S.A.',
        ))->handle(app(RpaClient::class), app(ComprovanteArquivador::class), app(App\Services\Consultas\FonteRegistry::class));
        $depois = ini_get('memory_limit');
    } finally {
        ini_set('memory_limit', $antes);
    }

    expect(app('teste.limite.no.pdf'))->toBe((string) (1024 * 1048576))
        ->and($depois)->toBe($doWorker)
        ->and($resultado->fresh()->resultado_dados['siam_processos']['comprovante_com_tela'])->toBeTrue();
});
