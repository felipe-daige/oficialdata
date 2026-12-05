<?php

use App\Services\Djen\DjenTexto;

it('tira HTML, decodifica entidades e colapsa espaços', function () {
    expect(DjenTexto::limpar("<p>Intima&ccedil;&atilde;o</p>\n<b>prazo</b>  de 15 dias"))
        ->toBe("Intimação\n\nprazo de 15 dias");
});

it('corta no teto', function () {
    expect(mb_strlen(DjenTexto::limpar(str_repeat('a', 30000))))->toBe(DjenTexto::TETO);
});

it('nulo vira vazio', fn () => expect(DjenTexto::limpar(null))->toBe(''));

it('remove CSS e scripts sem colar título, partes e parágrafos', function () {
    $html = '<style>body{padding:10px} #divHeader{line-height:25px}</style><h1>CUMPRIMENTO DE SENTENÇA</h1><div>EXEQUENTE: SIGEYUKI ISHII</div><p>Intime-se.</p><script>alert(1)</script>';
    expect(DjenTexto::limpar($html))->toBe("CUMPRIMENTO DE SENTENÇA\n\nEXEQUENTE: SIGEYUKI ISHII\n\nIntime-se.");
});

it('limpa o prefixo CSS legado sem apagar o conteúdo jurídico', function () {
    $texto = 'body{ padding: 10px; font-family: Times New Roman; font-size:13pt }; #divHeader{ line-height:25px; margin-bottom:30px }; #divBody{ max-width:90%; text-align:justify }CUMPRIMENTO DE SENTENÇA Nº 0010403-03.2024.8.26.0482/SP';
    expect(DjenTexto::limpar($texto))->toBe('CUMPRIMENTO DE SENTENÇA Nº 0010403-03.2024.8.26.0482/SP');
    expect(DjenTexto::limpar('Decisão: preservar {documento} e prazo de 15 dias.'))->toBe('Decisão: preservar {documento} e prazo de 15 dias.');
});

it('é idempotente e remove HTML codificado', function () {
    $texto = DjenTexto::limpar('&lt;style&gt;body{padding:10px}&lt;/style&gt;&lt;p&gt;Decisão&lt;/p&gt;&lt;p&gt;Intime-se.&lt;/p&gt;');
    expect($texto)->toBe("Decisão\n\nIntime-se.")->and(DjenTexto::limpar($texto))->toBe($texto);
});

it('separa os campos de identificação colados no legado', function () {
    expect(DjenTexto::limpar('0010403-03.2024.8.26.0482/SPRELATOR: FABIOEXEQUENTE: SIGEYUKIADVOGADO(A): SANDRO'))
        ->toBe("0010403-03.2024.8.26.0482/SP\n\nRELATOR: FABIO\n\nEXEQUENTE: SIGEYUKI\n\nADVOGADO(A): SANDRO");
});

it('separa o cabeçalho do agravo e mostra apenas uma prévia curta do teor', function () {
    $texto = 'Agravo de Instrumento nº 1420170-90.2026.8.12.0000 Comarca de Campo Grande - 15ª Vara Cível Relator(a): Juíza Eliane de Freitas Lima Vicente Agravante: Silva Construções e Hidráulica de Incêndio Eireli Advogado: Rodrigo Fretta Meneghel (OAB: 9117/MS) Agravado: Angélica Alves Farina Advogada: Valeska Maria Alves Pires (OAB: 8754/MS) Interessado: Gustavo Guimarães da Silva Pelo exposto, considerando o que estabelecem os artigos 1.007, §4° e 101, §2...';
    $p = DjenTexto::apresentar($texto);
    expect($p['titulo'])->toStartWith('Agravo de Instrumento')
        ->and($p['campos'])->toHaveCount(6)
        ->and($p['campos'][5]['valor'])->toBe('Gustavo Guimarães da Silva')
        ->and($p['previa'])->toStartWith('Pelo exposto,')->not->toContain('Advogado')
        ->and($p['integral'])->toStartWith('Pelo exposto,')
        ->and($p['expansivel'])->toBeTrue();
});

it('preserva o texto sem inventar campos quando a fronteira do cabeçalho é incerta', function () {
    $texto = 'Advogado: Fulano. Este documento não tem um início de decisão reconhecível.'.str_repeat(' Conteúdo original.', 30);
    $p = DjenTexto::apresentar($texto);
    expect($p['campos'])->toBe([])->and($p['titulo'])->toBe('')
        ->and($p['integral'])->toBe($texto)
        ->and(mb_strlen($p['previa']))->toBeLessThanOrEqual(223)
        ->and($p['expansivel'])->toBeTrue();
});

it('resume a decisão explícita sem transformar fundamento legal em prazo', function () {
    $p = DjenTexto::apresentar('Pelo exposto, considerando o que estabelecem os artigos 1.007, §4° e 101, §2°, ambos do CPC, não conheço do Agravo de Instrumento interposto por Silva Construções e Hidráulica de Incêndio Eireli em razão da deserção, o que determino.');
    expect($p['resumo'])->toBe([
        ['rotulo' => 'Decisão', 'valor' => 'Recurso não conhecido'],
        ['rotulo' => 'Recurso', 'valor' => 'Agravo de Instrumento'],
        ['rotulo' => 'Motivo', 'valor' => 'Deserção'],
    ]);
});

it('não resume citações nem motivos que não foram explicitados', function () {
    expect(DjenTexto::apresentar('O advogado cita: "Pelo exposto, não conheço do recurso por deserção".')['resumo'])->toBe([]);
    expect(DjenTexto::apresentar('Pelo exposto, conheço do recurso, afastada a deserção.')['resumo'])->toBe([]);
    expect(DjenTexto::apresentar('Pelo exposto, não conheço do recurso por intempestividade.')['resumo'])
        ->toHaveCount(2);
});

it('estrutura a execução paulista e deduplica apenas advogados idênticos', function () {
    $texto = 'Processo 1078488-74.2022.8.26.0100 - Execução de Título Extrajudicial - Contratos Bancários - Sav Nexoos Fundo de Investimento Em Direitos Creditórios - Veneza Gold Comércio de Produtos Alimentícios Eireli - - Paulo Sergio Orsi - - Debora Foltran Ishiyama Orsi - Manifeste-se a parte autora em termos de regular prosseguimento do feito. - ADV: RODRIGO FRETTA MENEGHEL (OAB 9117/MS), MONICA PAULA MARGARIDA (OAB 119904/SP), ROBERTO ALVES DE ASSUMPÇÃO JUNIOR (OAB 287682/SP), RODRIGO FRETTA MENEGHEL (OAB 9117/MS), RODRIGO FRETTA MENEGHEL (OAB 9117/MS)';
    $p = DjenTexto::apresentar($texto);
    expect($p['titulo'])->toBe('Processo 1078488-74.2022.8.26.0100')
        ->and($p['campos'][0]['valor'])->toBe('Execução de Título Extrajudicial')
        ->and(explode("\n", $p['campos'][2]['valor']))->toHaveCount(4)
        ->and(explode("\n", $p['campos'][3]['valor']))->toHaveCount(3)
        ->and($p['integral'])->toBe('Manifeste-se a parte autora em termos de regular prosseguimento do feito.')
        ->and($p['resumo'])->toBe([
            ['rotulo' => 'Providência', 'valor' => 'Manifestar-se sobre o prosseguimento do processo'],
            ['rotulo' => 'Destinatário', 'valor' => 'Parte autora'],
        ]);
});

it('preserva publicações separadas por hífen quando não identifica o início do ato', function () {
    $texto = 'Processo 1078488-74.2022.8.26.0100 - Execução - Contratos - Parte A - conteúdo sem marcador conhecido - ADV: nome incompleto';
    expect(DjenTexto::apresentar($texto)['integral'])->toBe($texto);
});

it('renderiza o resumo em campos e mantém a leitura completa sem preview cortado', function () {
    $c = (object) [
        'texto' => 'Pelo exposto, não conheço do Agravo de Instrumento em razão da deserção.',
        'djen_id' => 1, 'status' => 'P', 'data_disponibilizacao' => now(), 'tipo' => 'Intimação',
        'sigla_tribunal' => 'TJMS', 'orgao' => '15ª Vara Cível', 'processo' => null, 'link' => null,
    ];
    $html = view('autenticado.processos.oab', ['intimacoes' => collect([$c])])->render();
    expect($html)->toContain('aria-label="Resumo da publicação"', 'Recurso não conhecido', 'Deserção', 'Ler publicação completa', 'data-logo-tribunal="TJMS"')
        ->not->toContain('class="oab-previa');
});

it('oferece checagem de consulta para publicação sem resumo e com processo associado', function () {
    $c = (object) [
        'id' => 1, 'djen_id' => 1, 'texto' => 'Publicação sem padrão de resumo.', 'status' => 'P',
        'data_disponibilizacao' => now(), 'tipo' => 'Intimação', 'sigla_tribunal' => 'TJSP',
        'orgao' => null, 'link' => null, 'processo_id' => 42,
        'processo' => (object) ['numero_cnj' => '10784887420228260100', 'numero_formatado' => '1078488-74.2022.8.26.0100'],
    ];
    $html = view('autenticado.processos.oab', ['intimacoes' => collect([$c])])->render();
    expect($html)->toContain('Consultar no tribunal', 'data-numero="10784887420228260100"', 'data-processo="42"')
        ->not->toContain('Consulte o conteúdo na publicação completa');
    $c->processo = null;
    expect(view('autenticado.processos.oab', ['intimacoes' => collect([$c])])->render())
        ->not->toContain('data-verificar-processo-oab');
});
