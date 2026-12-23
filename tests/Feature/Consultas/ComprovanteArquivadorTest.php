<?php

use App\Services\Consultas\ComprovanteArquivador;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.comprovantes.arquivar', true);
});

it('arquiva o comprovante usando a extensão do content-type', function () {
    Http::fake([
        'arquivos.example/*' => Http::response('%PDF-1.7', 200, [
            'Content-Type' => 'application/pdf',
        ]),
    ]);

    $arquivo = app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/comprovante.bin',
        42,
    );

    expect($arquivo)->not->toBeNull();
    expect($arquivo['path'])->toStartWith('comprovantes/42/')
        ->and($arquivo['path'])->toEndWith('.pdf')
        ->and($arquivo['arquivado_em'])->not->toBeEmpty();
    Storage::disk('local')->assertExists($arquivo['path']);
});

it('retorna null sem lançar em HTTP 500', function () {
    Http::fake(['arquivos.example/*' => Http::response('erro', 500)]);

    expect(app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/comprovante.pdf',
        42,
    ))->toBeNull();
});

/*
 * 🔴 O teto é medido nos BYTES GRAVADOS, não no `Content-Length` que a origem declara.
 *
 * A versão anterior deste teste passava um corpo de 7 bytes com o header dizendo 10 MB + 1, e por
 * isso continuava verde mesmo depois de o gate mudar de lugar. O header hoje é só atalho de banda
 * (aborta a transferência cedo); quem recusa é o tamanho real no disco — origem nenhuma é obrigada
 * a declarar tamanho, e a que declara pode mentir.
 */
it('rejeita arquivo acima do teto pelo tamanho REAL, não pelo Content-Length declarado', function () {
    Http::fake([
        'arquivos.example/*' => Http::response(str_repeat('A', 4096), 200, [
            'Content-Type' => 'application/pdf',
            // Declara caber. O gate tem que reprovar assim mesmo, pelos bytes que chegaram.
            'Content-Length' => '10',
        ]),
    ]);

    expect(app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/grande.pdf',
        42,
        null,
        1024,
    ))->toBeNull();
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

/*
 * O caso que motivou o teto por fonte: matrícula de imóvel digitalizada página a página, sem camada
 * de texto. Em 2026-08-22 (lote 355) voltou com 47.585.908 bytes, o teto de comprovante recusou, e o
 * cliente ficou com um card apontando para a URL da InfoSimples — que expira em 7 dias. Ele havia
 * pago R$ 44,00 de emolumento, e ato registral não se refaz sem cobrar de novo.
 */
it('arquiva documento de cartório acima do teto de comprovante', function () {
    Http::fake([
        'arquivos.example/*' => Http::response(str_repeat('A', 4096), 200, ['Content-Type' => 'application/pdf']),
    ]);

    $arquivo = app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/matricula.pdf',
        42,
        'Registradores Matricula 01540022838',
        ComprovanteArquivador::tamanhoMaximoDe('registradores_matricula'),
    );

    expect($arquivo)->not->toBeNull();
    Storage::disk('local')->assertExists($arquivo['path']);
    expect(Storage::disk('local')->size($arquivo['path']))->toBe(4096);
});

it('separa o teto do DOCUMENTO entregue do teto do COMPROVANTE de consulta', function () {
    expect(ComprovanteArquivador::tamanhoMaximoDe('registradores_matricula'))->toBe(64 * 1024 * 1024)
        ->and(ComprovanteArquivador::tamanhoMaximoDe('registradores_certidao'))->toBe(64 * 1024 * 1024)
        ->and(ComprovanteArquivador::tamanhoMaximoDe('pesquisa_previa_bens'))->toBe(64 * 1024 * 1024)
        ->and(ComprovanteArquivador::tamanhoMaximoDe('cnd_federal'))->toBe(10 * 1024 * 1024)
        // Chave que não existe no catálogo (lote antigo, fonte removida) cai no teto conservador,
        // não estoura disco do cliente por engano.
        ->and(ComprovanteArquivador::tamanhoMaximoDe('fonte_que_nunca_existiu'))->toBe(10 * 1024 * 1024)
        ->and(ComprovanteArquivador::tamanhoMaximoDe(null))->toBe(10 * 1024 * 1024);
});

/*
 * 🔴 TESTE-GUARDA contra o retorno da lista de chaves.
 *
 * Quem decide o teto é a fonte, declarando `FonteDocumentoEntrega`. Se alguém reintroduzir um array
 * de chaves dentro do arquivador, uma fonte de cartório nova nasce com teto de comprovante e o bug
 * do lote 355 volta calado. Varrer o catálogo inteiro é o que impede isso: fonte nova que implemente
 * o contrato já entra coberta, sem ninguém lembrar de editar coisa nenhuma.
 */
it('todo FonteDocumentoEntrega do catálogo recebe o teto de documento', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);
    $entregas = [];

    foreach ($registry->todas() as $chave => $fonte) {
        $eEntrega = $fonte instanceof \App\Services\Consultas\Contracts\FonteDocumentoEntrega;

        expect(ComprovanteArquivador::ehDocumentoEntrega($chave))->toBe($eEntrega);
        expect(ComprovanteArquivador::tamanhoMaximoDe($chave))
            ->toBe($eEntrega ? 64 * 1024 * 1024 : 10 * 1024 * 1024);

        if ($eEntrega) {
            $entregas[] = $chave;
        }
    }

    // Se esta asserção cair, o catálogo perdeu as fontes de cartório — e o teste acima passaria
    // vazio, sem testar nada.
    expect($entregas)->toContain('registradores_matricula', 'registradores_certidao', 'pesquisa_previa_bens');
});

it('respeita o kill-switch sem fazer chamada HTTP', function () {
    config()->set('consultas.comprovantes.arquivar', false);
    Http::fake();

    expect(app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/comprovante.pdf',
        42,
    ))->toBeNull();
    Http::assertNothingSent();
});

it('inclui o rótulo descritivo no nome do arquivo', function () {
    config()->set('consultas.comprovantes.html_para_pdf', false); // testa o passthrough + rótulo
    Http::fake([
        'arquivos.example/*' => Http::response('<html></html>', 200, [
            'Content-Type' => 'text/html',
        ]),
    ]);

    $arquivo = app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/comprovante',
        42,
        'CND Federal 04252011000110',
    );

    expect($arquivo)->not->toBeNull();
    expect(basename($arquivo['path']))->toStartWith('CND Federal 04252011000110__')
        ->and($arquivo['path'])->toEndWith('.html');
    Storage::disk('local')->assertExists($arquivo['path']);
});

it('converte comprovante HTML em PDF ao arquivar (download vem sempre PDF)', function () {
    // Fontes tipo SEFAZ-SP/FGTS entregam o comprovante em HTML — arquivamos como PDF.
    Http::fake([
        'arquivos.example/*' => Http::response(
            '<html><head><title>CND</title></head><body><h1>Certidão Negativa de Débitos</h1>'
            .'<p>Nada consta para o CNPJ consultado.</p></body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    $arquivo = app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/cnd-estadual',
        42,
        'CND Estadual 04252011000110',
    );

    expect($arquivo)->not->toBeNull()
        ->and($arquivo['path'])->toEndWith('.pdf')
        ->and(basename($arquivo['path']))->toStartWith('CND Estadual 04252011000110__');
    Storage::disk('local')->assertExists($arquivo['path']);
    expect(Storage::disk('local')->get($arquivo['path']))->toStartWith('%PDF');
});

/*
 * 🔴 Comprovante em BRANCO por causa do CSS do próprio órgão (lote 357, 2026-08-22).
 *
 * O Comprovante de Situação Cadastral no CPF traz um `<link>` para o tema institucional do portal
 * da Receita (`www.receita.fazenda.gov.br/tema/`, 9 arquivos, ~200 KB de CSS de site Plone). O
 * dompdf o aplicou a um documento que não é página do portal e produziu um A4 totalmente branco de
 * 1.247 bytes — entregue ao cliente que pagou, com a mesma cara de um comprovante válido no card e
 * em Meus Arquivos. Medido no HTML real: 0 operadores de desenho com o tema, 35 sem ele.
 *
 * O gate é o RESULTADO, não uma lista de órgãos: se nada foi desenhado, refaz sem CSS externo.
 */
it('detecta o PDF em que nada foi desenhado', function () {
    $arq = app(ComprovanteArquivador::class);
    $render = new ReflectionMethod($arq, 'renderizarPdf');
    $temConteudo = new ReflectionMethod($arq, 'pdfTemConteudo');

    $pdfDe = fn (string $html) => (string) $render->invoke($arq, $html, 42);
    $corpo = '<body><h1>Comprovante</h1><p>Nada consta.</p></body>';

    // Página vazia e página apagada por CSS não desenham nada — é isso que o detector precisa ver.
    expect($temConteudo->invoke($arq, $pdfDe('<html><head></head><body></body></html>')))->toBeFalse()
        ->and($temConteudo->invoke($arq, $pdfDe(
            '<html><head><style>body{display:none!important}</style></head>'.$corpo.'</html>'
        )))->toBeFalse()
        ->and($temConteudo->invoke($arq, $pdfDe('<html><head></head>'.$corpo.'</html>')))->toBeTrue();
});

it('na dúvida considera que o PDF tem conteúdo — o fallback exige prova de página vazia', function () {
    $arq = app(ComprovanteArquivador::class);
    $temConteudo = new ReflectionMethod($arq, 'pdfTemConteudo');

    // Sem stream legível não há como afirmar que a página está vazia; trocar o documento do órgão
    // por um sem CSS com base num palpite seria pior que não mexer.
    expect($temConteudo->invoke($arq, '%PDF-1.7 sem stream nenhum'))->toBeTrue()
        ->and($temConteudo->invoke($arq, "%PDF-1.7\nstream\n\x00binario ilegivel\nendstream"))->toBeTrue();
});

it('descarta a folha de estilo de OUTRO host e preserva a do próprio comprovante', function () {
    $arq = app(ComprovanteArquivador::class);
    $semOutroHost = new ReflectionMethod($arq, 'semFolhasDeOutroHost');

    $html = '<base href="https://servicos.receita.fazenda.gov.br/servicos/cpf/consultasituacao/">'
        .'<html><head>'
        .'<link href="./css/ComprovanteCPF01.css" rel="stylesheet" type="text/css" />'
        .'<link rel="stylesheet" href="//www.receita.fazenda.gov.br/tema/css/rfb.css"/>'
        .'<link rel="stylesheet" href="https://servicos.receita.fazenda.gov.br/x/mesmo-host.css"/>'
        .'<link rel="icon" href="https://cdn.example/favicon.ico"/>'
        .'</head><body>ok</body></html>';

    $saida = $semOutroHost->invoke($arq, $html);

    // O tema do portal sai (host diferente, e a grafia `//host` precisa ser reconhecida como
    // absoluta); a folha relativa e a do mesmo host ficam. `<link>` que não é folha de estilo
    // não é assunto desta poda.
    expect($saida)->not->toContain('/tema/css/rfb.css')
        ->and($saida)->toContain('ComprovanteCPF01.css')
        ->and($saida)->toContain('mesmo-host.css')
        ->and($saida)->toContain('favicon.ico');
});

it('sem <base href>, toda folha de estilo absoluta conta como de fora', function () {
    $arq = app(ComprovanteArquivador::class);
    $semOutroHost = new ReflectionMethod($arq, 'semFolhasDeOutroHost');

    $saida = $semOutroHost->invoke(
        $arq,
        '<html><head><link rel="stylesheet" href="https://cdn.example/tema.css">'
        .'<link rel="stylesheet" href="./local.css"></head><body>ok</body></html>',
    );

    expect($saida)->not->toContain('tema.css')
        ->and($saida)->toContain('local.css');
});

it('o último degrau tira toda folha externa e mantém o estilo inline', function () {
    $arq = app(ComprovanteArquivador::class);
    $semExternas = new ReflectionMethod($arq, 'semFolhasExternas');

    $saida = $semExternas->invoke(
        $arq,
        '<html><head><link rel="stylesheet" href="./a.css">'
        .'<link type="text/css" href="./b.css">'          // grafia antiga, sem rel
        .'<link rel="icon" href="./favicon.ico">'
        .'<style>p{color:#000}</style></head><body>ok</body></html>',
    );

    expect($saida)->not->toContain('a.css')
        ->and($saida)->not->toContain('b.css')
        ->and($saida)->toContain('favicon.ico')
        ->and($saida)->toContain('<style>p{color:#000}</style>');
});

it('cai pro HTML original quando a conversão está desligada por config', function () {
    config()->set('consultas.comprovantes.html_para_pdf', false);
    Http::fake([
        'arquivos.example/*' => Http::response('<html><body>x</body></html>', 200, [
            'Content-Type' => 'text/html',
        ]),
    ]);

    $arquivo = app(ComprovanteArquivador::class)->arquivar('https://arquivos.example/cnd', 42);

    expect($arquivo['path'])->toEndWith('.html');
    Storage::disk('local')->assertExists($arquivo['path']);
});

it('sanitiza rótulo com caracteres perigosos sem quebrar o path', function () {
    Http::fake([
        'arquivos.example/*' => Http::response('%PDF-1.7', 200, [
            'Content-Type' => 'application/pdf',
        ]),
    ]);

    $arquivo = app(ComprovanteArquivador::class)->arquivar(
        'https://arquivos.example/comprovante.pdf',
        42,
        "../etc/rot__ulo\\perigoso <>:*?|\0",
    );

    expect($arquivo)->not->toBeNull();
    expect($arquivo['path'])->toStartWith('comprovantes/42/')
        ->and(basename($arquivo['path']))->not->toContain('..')
        ->and(substr_count($arquivo['path'], '/'))->toBe(4);
    Storage::disk('local')->assertExists($arquivo['path']);
});

it('monta rótulos canônicos por fonte e por documento fiscal', function () {
    expect(ComprovanteArquivador::rotuloFonte('cnd_federal', '04.252.011/0001-10'))
        ->toBe('CND Federal 04252011000110')
        ->and(ComprovanteArquivador::rotuloFonte('crf_fgts', null))->toBe('CRF FGTS')
        ->and(ComprovanteArquivador::rotuloFonte('fonte_nova', '123'))->toBe('Fonte Nova 123')
        ->and(ComprovanteArquivador::rotuloDocumento('NFE', 'CHAVE44', 'html'))->toBe('NF-e CHAVE44 - espelho')
        ->and(ComprovanteArquivador::rotuloDocumento('CTE', 'CHAVE44', 'xml'))->toBe('CT-e CHAVE44 - XML')
        ->and(ComprovanteArquivador::rotuloDocumento('NFE', 'CHAVE44', 'site_receipt'))->toBe('NF-e CHAVE44 - recibo');
});

it('extrai o rótulo de um path arquivado e ignora paths legados', function () {
    expect(ComprovanteArquivador::rotuloDePath('comprovantes/42/2026/07/CND Federal 04252011000110__01JABCDEF.html'))
        ->toBe('CND Federal 04252011000110')
        ->and(ComprovanteArquivador::rotuloDePath('comprovantes/42/2026/07/01JABCDEF.html'))->toBeNull();
});

it('gera evidência sintética de nada consta quando a fonte não devolve comprovante próprio', function () {
    // 612 billable sem site_receipt (CEIS/CNEP/PGFN/INPI/mandado): o usuário pagou e ficaria sem
    // documento algum de arquivo. Geramos um PDF de comprovante da consulta ("nada consta").
    $arquivo = app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(
        42,
        'ceis',
        'CEIS 08403652178',
        ['documento' => '08403652178', 'alvo_nome' => 'Felipe Daige', 'mensagem' => 'Nada consta.', 'codigo' => 612],
    );

    expect($arquivo)->not->toBeNull()
        ->and($arquivo['path'])->toStartWith('comprovantes/42/')
        ->and($arquivo['path'])->toEndWith('.pdf')
        ->and($arquivo['path'])->toContain('CEIS 08403652178__');
    Storage::disk('local')->assertExists($arquivo['path']);
    expect(strlen(Storage::disk('local')->get($arquivo['path'])))->toBeGreaterThan(1000);
});

it('a evidência das origens sem documento leva a TABELA do que a origem devolveu', function () {
    // 🔴 Lote 372: CETESB e SIAM respondem uma TELA e nada mais — sem `site_receipt`, sem certidão,
    // sem protocolo. Sem a tabela, o cliente pagava, via 54 linhas no card e ficava sem nada para
    // arquivar, enquanto um "nada consta" saía com PDF: quanto mais a consulta entregava, menos
    // papel sobrava.
    $registros = array_map(fn ($i) => [
        'processo' => "1080{$i}/2012",
        'papel' => 'Empreendedor',
        'empreendedor' => 'VALE S.A',
        'empreendimento' => 'VALE S.A',
        'municipio' => 'NOVA LIMA',
        // Coluna declarada pela fonte e VAZIA em todos os registros: não vira coluna no papel.
        'situacao' => '',
    ], range(1, 3));

    $arquivo = app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(
        42,
        'siam_processos',
        'SIAM-MG 33592510000154',
        [
            'documento' => '33592510000154',
            'alvo_nome' => 'VALE S.A.',
            'mensagem' => '3 processos ambientais no SIAM/MG.',
            'registros' => $registros,
            'colunas' => (new App\Services\Consultas\Fontes\Advocacia\SiamProcessosFonte)->colunasComprovante(),
        ],
    );

    expect($arquivo)->not->toBeNull()
        ->and($arquivo['path'])->toEndWith('.pdf');
    Storage::disk('local')->assertExists($arquivo['path']);

    // O PDF com a relação tem de ser maior que a evidência vazia — é a tabela que o cliente audita.
    $comTabela = strlen(Storage::disk('local')->get($arquivo['path']));
    $vazio = app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(
        42, 'siam_processos', 'SIAM-MG vazio', ['documento' => '33592510000154'],
    );

    expect($comTabela)->toBeGreaterThan(strlen(Storage::disk('local')->get($vazio['path'])));
});

it('a evidência identifica o corte da própria fonte sem descartar os itens disponíveis', function () {
    $arquivo = app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(
        42,
        'siam_processos',
        'SIAM-MG teto',
        [
            'total_registros' => 8,
            'documento' => '33592510000154',
            'registros' => array_map(fn ($i) => ['processo' => "{$i}/2012"], range(1, 5)),
            'colunas' => ['processo' => 'Processo técnico'],
        ],
    );

    expect($arquivo)->not->toBeNull();
    $texto = (new \Symfony\Component\Process\Process(['pdftotext', '-raw', Storage::disk('local')->path($arquivo['path']), '-']))->mustRun()->getOutput();
    expect($texto)->toContain('Exibindo 5 de 8 registros', '1/2012', '5/2012');
});

it('não gera evidência sintética quando o arquivamento está desligado', function () {
    config()->set('consultas.comprovantes.arquivar', false);

    expect(app(ComprovanteArquivador::class)->arquivarEvidenciaNadaConsta(42, 'ceis', 'CEIS 1', []))
        ->toBeNull();
});

it('extrai a expiração da URL assinada da InfoSimples', function () {
    $epoch = now()->addDays(7)->timestamp;
    $url = "https://host/infosimples-storage/assinatura/{$epoch}/salt/arquivo.pdf";

    expect(app(ComprovanteArquivador::class)->expiraEm($url))->toBe($epoch)
        ->and(app(ComprovanteArquivador::class)->expiraEm('https://host/arquivo.pdf'))->toBeNull();
});

/**
 * Participação societária: o comprovante existe nos DOIS desfechos.
 *
 * A origem é um CSV mensal da Receita e não emite documento nenhum — não há `site_receipt`,
 * protocolo nem certidão de participações societárias. Enquanto o gate era o `nada_consta` genérico
 * do job, o negativo saía com PDF e o positivo — a empresa cujas cotas se penhora — saía sem peça
 * alguma. Medido nos lotes 346 (negativo, com PDF) e 347 (positivo, sem nada) em 2026-08-20.
 */
it('gera comprovante de participação societária no achado, não só no nada consta', function () {
    $arquivo = app(ComprovanteArquivador::class)->arquivarParticipacaoSocietaria(
        42,
        'Participacao Societaria 08403652178',
        [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 1,
            'competencia' => '2026-07',
            'confianca' => 'INDICIO',
            'mensagem' => '1 participação(ões) no quadro atual (competência 2026-07).',
            'detalhadas' => 1,
            'participacoes' => [[
                'cnpj' => '63112970000107',
                'razao_social' => 'F. D. D. SERVICOS LTDA',
                'nome_fantasia' => 'AIVRA',
                'qualificacao_descricao' => 'Sócio-Administrador',
                'data_entrada' => '2025-10-09',
                'situacao_cadastral' => 'ATIVA',
                'capital_social' => 1000,
                'socios' => [['nome' => 'FELIPE DEVECCHI DAIGE', 'qualificacao' => 'Sócio-Administrador']],
                'total_socios' => 1,
            ]],
            'encerradas' => [],
        ],
        ['documento' => '08403652178', 'alvo_nome' => 'FELIPE DEVECCHI DAIGE'],
    );

    expect($arquivo)->not->toBeNull()
        ->and($arquivo['path'])->toStartWith('comprovantes/42/')
        ->and($arquivo['path'])->toEndWith('.pdf')
        ->and($arquivo['path'])->toContain('Participacao Societaria 08403652178__');
    Storage::disk('local')->assertExists($arquivo['path']);
    expect(strlen(Storage::disk('local')->get($arquivo['path'])))->toBeGreaterThan(1000);
});

it('gera comprovante de participação societária também quando nada consta', function () {
    $arquivo = app(ComprovanteArquivador::class)->arquivarParticipacaoSocietaria(
        42,
        'Participacao Societaria 44227304873',
        [
            'status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0,
            'competencia' => '2026-07', 'confianca' => 'INDICIO', 'detalhadas' => 0,
            'mensagem' => 'Nenhuma participação societária encontrada no quadro da Receita Federal.',
            'participacoes' => [], 'encerradas' => [],
        ],
        ['documento' => '44227304873', 'alvo_nome' => 'João Salomão'],
    );

    expect($arquivo)->not->toBeNull();
    Storage::disk('local')->assertExists($arquivo['path']);
});

it('mantém o código de verificação estável entre reemissões da mesma competência', function () {
    // O hash sai da COMPETÊNCIA da carga, não da data de emissão: reemitir o comprovante da mesma
    // consulta sobre a mesma carga mensal tem de devolver o mesmo Doc no rodapé.
    $primeiro = \App\Support\PdfReport::hashDocumento(42, 'participacao-societaria', '2026-07', '08403652178');
    $segundo = \App\Support\PdfReport::hashDocumento(42, 'participacao-societaria', '2026-07', '08403652178');
    $outraCarga = \App\Support\PdfReport::hashDocumento(42, 'participacao-societaria', '2026-08', '08403652178');

    expect($primeiro)->toBe($segundo)->and($primeiro)->not->toBe($outraCarga);
});

it('não gera comprovante de participação societária com o arquivamento desligado', function () {
    config()->set('consultas.comprovantes.arquivar', false);

    expect(app(ComprovanteArquivador::class)->arquivarParticipacaoSocietaria(42, 'X', [], []))
        ->toBeNull();
});

it('preserva também as páginas de origem da passada anterior', function () {
    // 🔴 Uma passada que refaz a fonte re-arquiva TUDO: o comprovante e as páginas cruas da
    // origem. `comprovante_arquivo` já era preservado; as páginas não, e cada retentativa
    // deixava um jogo inteiro de arquivos no disco sem ponteiro nenhum — pesando na cota e
    // aparecendo na central sem dizer de que consulta vieram (51 arquivos em 2026-09-09).
    $antigo = [
        'comprovante_arquivo' => 'comprovantes/7/2026/09/Tjsp A__PASSADA1.pdf',
        'origem_paginas' => [
            ['url' => 'https://esaj/1', 'arquivo' => 'comprovantes/7/2026/09/Tjsp A pagina 1__PASSADA1.html'],
            ['url' => 'https://esaj/2', 'arquivo' => 'comprovantes/7/2026/09/Tjsp A pagina 2__PASSADA1.html'],
        ],
    ];
    $novo = [
        'comprovante_arquivo' => 'comprovantes/7/2026/09/Tjsp A__PASSADA2.pdf',
        'origem_paginas' => [
            ['url' => 'https://esaj/1', 'arquivo' => 'comprovantes/7/2026/09/Tjsp A pagina 1__PASSADA2.html'],
        ],
    ];

    $bloco = ComprovanteArquivador::preservarComprovanteAnterior($antigo, $novo);

    expect($bloco['comprovantes_anteriores'])->toContain('comprovantes/7/2026/09/Tjsp A__PASSADA1.pdf')
        ->and($bloco['comprovantes_anteriores'])->toContain('comprovantes/7/2026/09/Tjsp A pagina 1__PASSADA1.html')
        ->and($bloco['comprovantes_anteriores'])->toContain('comprovantes/7/2026/09/Tjsp A pagina 2__PASSADA1.html')
        // O jogo vigente continua endereçado por `origem_paginas` — não vira "versão anterior".
        ->and($bloco['comprovantes_anteriores'])->not->toContain('comprovantes/7/2026/09/Tjsp A pagina 1__PASSADA2.html')
        ->and($bloco['origem_paginas'])->toBe($novo['origem_paginas']);
});

it('não repete no histórico a página que a passada nova reaproveitou', function () {
    $path = 'comprovantes/7/2026/09/Tjsp A pagina 1__MESMO.html';

    $bloco = ComprovanteArquivador::preservarComprovanteAnterior(
        ['origem_paginas' => [['arquivo' => $path]]],
        ['origem_paginas' => [['arquivo' => $path]]],
    );

    expect($bloco)->not->toHaveKey('comprovantes_anteriores');
});

it('preserva as letras do CNPJ e os nomes dos sócios da participação arquivada', function () {
    $arquivo = app(ComprovanteArquivador::class)->arquivarParticipacaoSocietaria(42, 'Participações', [
        'competencia' => '2026-12',
        'participacoes' => [[
            'cnpj' => '00ABCDEF000195',
            'razao_social' => 'SERRARIA DO VALE LTDA',
            'socios' => [['nome' => 'ELISA DA COSTA', 'qualificacao' => 'Administradora']],
        ]],
    ], ['documento' => '12345678909', 'alvo_nome' => 'ELISA DA COSTA']);

    expect($arquivo)->not->toBeNull();
    $path = Storage::disk('local')->path($arquivo['path']);
    $texto = (new \Symfony\Component\Process\Process(['pdftotext', '-raw', $path, '-']))->mustRun()->getOutput();
    expect(preg_replace('/\s+/u', ' ', $texto))->toContain('00.ABC.DEF/0001-95', 'Serraria do Vale LTDA', 'Elisa da Costa (Administradora)');
});

it('mantém a cópia com anexo anterior no histórico uma só vez e exclui a atual do histórico', function () {
    $anterior = 'comprovantes/7/2026/12/copia-1.pdf';
    $atual = 'comprovantes/7/2026/12/copia-2.pdf';
    $bloco = ComprovanteArquivador::preservarComprovanteAnterior(
        ['comprovante_consulta_arquivo' => $anterior, 'comprovantes_anteriores' => [$anterior, $atual]],
        ['comprovante_consulta_arquivo' => $atual],
    );

    expect($bloco['comprovante_consulta_arquivo'])->toBe($atual)
        ->and($bloco['comprovantes_anteriores'])->toBe([$anterior]);
});
