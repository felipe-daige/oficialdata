<?php

use App\Services\Consultas\Providers\Trf1PjeProvider;
use Illuminate\Support\Facades\Http;

if (! function_exists('trf1Fixture')) {
    function trf1Fixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/Trf1Pje/'.$nome));
    }
}

if (! function_exists('trf1PaginaEventos')) {
    /** Resposta AJAX sintética com uma página de movimentações (o formato real da tabela e do total). */
    function trf1PaginaEventos(int $de, int $ate, int $total): string
    {
        $linhas = '';
        foreach (range($de, $ate) as $i) {
            $linhas .= '<tr><td>'.sprintf('%02d', $i % 28 + 1).'/09/2026 10:00:00 - Movimento '.$i.'</td></tr>';
        }

        return '<?xml version="1.0"?><html><body><div><table id="j_id150:processoEvento" class="rich-table"><tbody>'
            .$linhas.'</tbody></table><span class="pull-right text-muted">'.$total.' resultados encontrados</span></div></body></html>';
    }
}

if (! function_exists('trf1Relacao')) {
    /**
     * Relação sintética no formato real do TRF1 (célula do processo com <b>, célula da movimentação
     * com a data entre parênteses). `$total` = rótulo; 0 = vazio legítimo, com a frase da origem.
     */
    function trf1Relacao(int $de, int $ate, int $total, bool $limite = false, string $movimento = '(14/10/2026 11:51:42)'): string
    {
        $linhas = '';
        foreach ($de <= $ate ? range($de, $ate) : [] as $i) {
            $n = str_pad((string) $i, 7, '0', STR_PAD_LEFT).'-00.2025.4.01.3600';
            $link = "openPopUp('Consulta pública','/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=ab".$i."')";
            $linhas .= '<tr class="rich-table-row"><td class="rich-table-cell" id="fPP:processosTable:'.$i.':j_id259"><a onclick="'.$link.'"></a></td>'
                .'<td class="rich-table-cell" id="fPP:processosTable:'.$i.':j_id261">PROCEDIMENTO COMUM CÍVEL <a onclick="'.$link.'"><b class="btn-block">ProceComCiv '.$n.' - Tarifa</b></a> AUTOR '.$i.' X ENERGISA MATO GROSSO</td>'
                .'<td class="rich-table-cell" id="fPP:processosTable:'.$i.':j_id267">Conclusos para decisão '.$movimento.'</td></tr>';
        }
        $mensagem = $total === 0 ? '<dt class="alert alert-danger"><span class="rich-messages-label">Sua pesquisa não encontrou nenhum processo disponível.</span></dt>' : '<dt></dt>';

        return '<?xml version="1.0"?><html><body><dl id="fPP:j_id252" class="rich-messages">'.$mensagem.'</dl>'
            .($limite ? '<div class="alert alert-danger">Sua consulta retornou muitos processos e somente os 30 primeiros serão exibidos. Por favor, refine sua pesquisa.</div>' : '')
            .'<table class="rich-table" id="fPP:processosTable"><tfoot><tr><td><span class="text-muted">'.($total > 0 ? $total.' ' : '').'resultados encontrados</span></td></tr></tfoot>'
            .'<tbody id="fPP:processosTable:tb">'.$linhas.'</tbody></table></body></html>';
    }
}

if (! function_exists('trf1Posts')) {
    function trf1Posts(): Illuminate\Support\Collection
    {
        return collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn ($r) => $r->method() === 'POST')->values();
    }
}

beforeEach(function () {
    config(['consultas.providers.trf1_pje.habilitado' => true, 'consultas.providers.trf1_pje.pausa_retentativa_ms' => 0,
        'consultas.providers.trf1_pje.max_fichas' => 0, 'consultas.providers.trf1_pje.max_buscas' => 40,
        'consultas.providers.trf1_pje.buscas_reservadas_2g' => 8]);
    Http::preventStrayRequests();
});

it('abaixo do teto é folha: uma busca por grau, documento com máscara, janela inteira', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Relacao(1, 12, 12))->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(12)
        ->and($d['relacao_truncada'])->toBeFalse()->and($d['periodos_pendentes'])->toBe([])
        ->and($d['buscas_realizadas'])->toBe(2)->and($r->price)->toBe(0.0);
    $posts = trf1Posts();
    expect($posts[0]['fPP:dpDec:documentoParte'])->toBe('03.467.321/0001-99')
        ->and($posts[0]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->toBe('01/01/1960')
        ->and($posts[0]['fPP:dataAutuacaoDecoration:dataAutuacaoFimInputDate'])->toBe(now('America/Sao_Paulo')->format('d/m/Y'))
        ->and($posts[0]['fPP:j_id248'])->toBe('fPP:j_id248')
        ->and($posts[0]->url())->toStartWith('https://pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam;jsessionid=')
        ->and($posts[1]->url())->toStartWith('https://pje2g-consultapublica.trf1.jus.br/');
});

it('janela no teto divide ao meio, mais recente primeiro, e soma sem repetir', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()
        ->push($form)->push(trf1Relacao(1, 30, 30, true))   // [1960, hoje]
        ->push($form)->push(trf1Relacao(31, 40, 10))        // metade recente
        ->push($form)->push(trf1Relacao(1, 29, 29))         // metade antiga
        ->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $posts = trf1Posts();

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(40)
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeFalse()
        ->and($posts[1]['fPP:dataAutuacaoDecoration:dataAutuacaoFimInputDate'])->toBe(now('America/Sao_Paulo')->format('d/m/Y'))
        ->and($posts[1]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->not->toBe('01/01/1960')
        ->and($posts[2]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->toBe('01/01/1960');
});

it('dia único no teto vira período pendente; os 30 achados são reais', function () {
    $hoje = now('America/Sao_Paulo')->toDateString();
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Relacao(1, 30, 30, true))->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199', 'autuacao_desde' => $hoje]);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(30)
        ->and($d['relacao_truncada'])->toBeTrue()
        ->and($d['periodos_pendentes'])->toBe([['grau' => 1, 'de' => $hoje, 'ate' => $hoje]]);
});

it('orçamento esgotado deixa pendente o acervo antigo, e o 2º grau usa a reserva', function () {
    config(['consultas.providers.trf1_pje.max_buscas' => 3, 'consultas.providers.trf1_pje.buscas_reservadas_2g' => 1]);
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Relacao(1, 30, 30, true))->push($form)->push(trf1Relacao(31, 60, 30, true))
        ->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(60)->and($d['buscas_realizadas'])->toBe(3)
        ->and($d['periodos_pendentes'])->toBe([['grau' => 1, 'de' => '1960-01-01', 'ate' => now('America/Sao_Paulo')->toDateString()]]);
});

it('"Falha na transação" com tabela vazia nunca é ausência: três tentativas e pendente', function () {
    $form = trf1Fixture('formulario.html');
    $falha = trf1Fixture('relacao-falha.html');
    Http::fakeSequence()->push($form)->push($falha)->push($form)->push($falha)->push($form)->push($falha)
        ->push($form)->push(trf1Relacao(1, 5, 5));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(5)
        ->and(array_values(array_unique(array_column($d['processos'], 'grau'))))->toBe([2])
        ->and($d['periodos_pendentes'][0]['grau'])->toBe(1)
        ->and($r->mensagem ?? '')->not->toContain('jsessionid');
});

it('1º grau falhando e 2º grau vazio não afirmam ausência: retry', function () {
    $form = trf1Fixture('formulario.html');
    $falha = trf1Fixture('relacao-falha.html');
    Http::fakeSequence()->push($form)->push($falha)->push($form)->push($falha)->push($form)->push($falha)
        ->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])->and($r->mensagem)->toContain('pesquisa completa')
        ->and($r->mensagem)->not->toContain('jsessionid')->and(trf1Posts())->toHaveCount(4);
});

it('nenhuma janela respondida nos dois graus é retry', function () {
    $form = trf1Fixture('formulario.html');
    $falha = trf1Fixture('relacao-falha.html');
    Http::fakeSequence()->push($form)->push($falha)->push($form)->push($falha)->push($form)->push($falha)
        ->push($form)->push($falha)->push($form)->push($falha)->push($form)->push($falha);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('nenhuma janela')->and(trf1Posts())->toHaveCount(6);
});

it('vazio só com a frase da origem nos dois graus é não encontrado', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Fixture('relacao-vazia.html'))->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '01234567890']);

    expect($r->status)->toBe('nao_encontrado')->and($r->raw['data'][0]['total_encontrado'])->toBe(0)
        ->and(trf1Posts()[0]['fPP:dpDec:documentoParte'])->toBe('012.345.678-90');
});

it('tabela vazia sem a frase de vazio não afirma nada: janela pendente, retry', function () {
    $form = trf1Fixture('formulario.html');
    $muda = str_replace('Sua pesquisa não encontrou nenhum processo disponível.', '', trf1Relacao(0, -1, 0));
    Http::fakeSequence()->push($form)->push($muda)->push($form)->push($muda)->push($form)->push($muda)
        ->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '01234567890']);

    expect($r->status)->toBe('retry')->and(trf1Posts())->toHaveCount(4);
});

it('captcha religado na origem é falha da janela, sem POST', function () {
    $form = str_replace('if (false)', 'if (true)', trf1Fixture('formulario.html'));
    Http::fakeSequence()->push($form)->push($form)->push($form)->push($form)->push($form)->push($form);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);

    expect($r->status)->toBe('retry')->and(trf1Posts())->toHaveCount(0);
});

it('linha da relação: classe, assunto, partes, última movimentação e grau por processo', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Fixture('relacao-vazia.html'))->push($form)->push(trf1Fixture('relacao-2g-15.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199']);
    $p = collect($r->raw['data'][0]['processos'])->firstWhere('processo', '0007700-04.2015.4.01.3600');

    expect($p['grau'])->toBe(2)->and($p['sistema_origem'])->toBe('PJe')->and($p['identidade_confirmada'])->toBeTrue()
        ->and($p['classe'])->not->toBe('')->and($p['assunto'])->toBe('Gestão de Florestas Públicas')
        // Por polo, como a ficha: a chave `partes` sairia no card como "Partes: Partes: …".
        ->and($p['ativo'])->toBe('AUTOR EXEMPLO 1')->and($p['passivo'])->toBe('ENERGISA MATO GROSSO - DISTRIBUIDORA DE ENERGIA S.A.')
        ->and($p['partes_rotulos'])->toBe(['ativo', 'passivo'])->and($p)->not->toHaveKey('partes')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(1)
        ->and($p['ultimas_movimentacoes'][0]['data'])->toMatch('#^\d{2}/\d{2}/\d{4}( \d{2}:\d{2}:\d{2})?$#')
        ->and($p['ultimo_evento_em'])->toMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/')
        ->and($p['movimentacoes_nao_servidas'])->toBeTrue();
});

it('mesmo número nos dois graus: a instância de movimentação mais recente vai por último', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Relacao(7, 7, 1, false, '(01/01/2025 10:00:00)'))
        ->push($form)->push(trf1Relacao(7, 7, 1, false, '(01/02/2026 10:00:00)'));

    $p = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199'])->raw['data'][0]['processos'];

    expect(array_column($p, 'grau'))->toBe([1, 2])->and(array_unique(array_column($p, 'processo')))->toHaveCount(1);
});

it('vigilância: autuacao_desde é o início da janela', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Relacao(1, 2, 2))->push($form)->push(trf1Fixture('relacao-vazia.html'));

    app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['documento' => '03467321000199', 'autuacao_desde' => '2026-09-28']);

    expect(trf1Posts()[0]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->toBe('28/09/2026')
        ->and(trf1Posts()[0]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputCurrentDate'])->toBe('09/2026');
});

it('número originário do tribunal (.0000) vai direto ao 2º grau e abre a ficha com polos', function () {
    Http::fakeSequence()->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-numero-2g.html'))
        ->push(trf1Fixture('ficha-2g.html'))->push(trf1PaginaEventos(16, 21, 21))
        ->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000']);
    $p = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(1)
        ->and($p['grau'])->toBe(2)->and($p['processo'])->toBe('1004895-11.2026.4.01.0000')
        ->and($p['partes_rotulos'])->toBe(['ativo', 'passivo'])->and($p['ativo'])->not->toBe('')
        ->and($p)->not->toHaveKey('partes')->and($p['ultimas_movimentacoes'])->toHaveCount(21)
        ->and($p['movimentacoes_nao_servidas'])->toBeFalse();
    expect(trf1Posts()[0]['fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso'])->toBe('1004895-11.2026.4.01.0000')
        ->and(trf1Posts()[0]->url())->toStartWith('https://pje2g-consultapublica.trf1.jus.br/')
        // O outro grau também é lido: no monitoramento, a apelação mora no 2º grau com o MESMO número.
        ->and(trf1Posts()->last()->url())->toStartWith('https://pje1g-consultapublica.trf1.jus.br/')
        ->and(trf1Posts()->last()['fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso'])->toBe('1004895-11.2026.4.01.0000');
});

it('número presente nos dois graus traz as duas instâncias, a de movimentação mais recente por último', function () {
    $ficha = fn (string $n) => str_replace('1004895-11.2026.4.01.0000', $n, trf1Fixture('ficha-2g.html'));
    $relacao = fn (string $n) => str_replace('1004895-11.2026.4.01.0000', $n, trf1Fixture('relacao-numero-2g.html'));
    Http::fakeSequence()
        ->push(trf1Fixture('formulario.html'))->push($relacao('1002368-87.2025.4.01.3600'))
        ->push($ficha('1002368-87.2025.4.01.3600'))->push(trf1PaginaEventos(16, 21, 21))
        ->push(trf1Fixture('formulario.html'))->push($relacao('1002368-87.2025.4.01.3600'))
        ->push($ficha('1002368-87.2025.4.01.3600'))->push(trf1PaginaEventos(16, 21, 21));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10023688720254013600']);

    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'grau'))->toEqualCanonicalizing([1, 2])
        ->and(array_unique(array_column($r->raw['data'][0]['processos'], 'processo')))->toBe(['1002368-87.2025.4.01.3600']);
});

it('número de 1º grau ausente nos dois graus é não encontrado', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Fixture('relacao-vazia.html'))->push($form)->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10800045020254013400']);

    expect($r->status)->toBe('nao_encontrado')->and(trf1Posts()[0]->url())->toStartWith('https://pje1g-consultapublica.trf1.jus.br/')
        ->and(trf1Posts()[1]->url())->toStartWith('https://pje2g-consultapublica.trf1.jus.br/');
});

it('número que a origem não confirma é retry', function () {
    Http::fakeSequence()->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-numero-2g.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10800045020254013400']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('não confirmou o número')->and(trf1Posts())->toHaveCount(1);
});

it('ficha que falha uma vez na busca por número é aberta de novo', function () {
    Http::fakeSequence()->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-numero-2g.html'))
        ->push('erro', 502)->push(trf1Fixture('ficha-2g.html'))->push(trf1PaginaEventos(16, 21, 21))
        ->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-vazia.html'));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000']);

    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(21);
});

it('ficha que não abre na busca por número é retry', function () {
    Http::fakeSequence()->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-numero-2g.html'))->push('erro', 502);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/processos', ['processo' => '10048951120264010000']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('ficha');
});

it('entrada inválida e gate desligado não chamam a origem', function () {
    $p = app(Trf1PjeProvider::class);
    expect($p->consultar('trf1-pje/processos', ['processo' => '123'])->status)->toBe('fatal')
        ->and($p->consultar('trf1-pje/processos', ['processo' => '10341240420268110000'])->status)->toBe('fatal')
        ->and($p->consultar('trf1-pje/processos', [])->status)->toBe('fatal')
        ->and($p->consultar('outro/slug', ['documento' => '03467321000199'])->status)->toBe('fatal');
    config(['consultas.providers.trf1_pje.habilitado' => false]);
    expect($p->consultar('trf1-pje/processos', ['documento' => '03467321000199'])->status)->toBe('fatal');
    Http::assertNothingSent();
});
