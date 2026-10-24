<?php

use App\Services\Consultas\PjeLegado\RichFacesPje;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Http;

if (! function_exists('trf1Fixture')) {
    function trf1Fixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/Trf1Pje/'.$nome));
    }
}

if (! function_exists('trf1Nucleo')) {
    function trf1Nucleo(string $host = 'https://pje1g-consultapublica.trf1.jus.br'): RichFacesPje
    {
        return new RichFacesPje($host, '/consultapublica', new CookieJar, 'TRF1 — PJe');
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

beforeEach(fn () => Http::preventStrayRequests());

it('decodifica o escape JS do actionUrl do A4J, simples e duplo', function () {
    expect(RichFacesPje::decodificarUrlJs('/l.seam;jsessionid=Ab\x2DCd.no1'))->toBe('/l.seam;jsessionid=Ab-Cd.no1')
        ->and(RichFacesPje::decodificarUrlJs('/l.seam;jsessionid=Ab\\\\x2DCd.no1'))->toBe('/l.seam;jsessionid=Ab-Cd.no1')
        ->and(RichFacesPje::decodificarUrlJs('/pagina'))->toBe('/pagina');
});

it('lê o formulário real do TRF1: campos do fPP, botão e POST no action sem escape', function () {
    expect(trf1Fixture('formulario.html'))->toContain('\x2D');
    Http::fake(['*' => Http::response(trf1Fixture('formulario.html'))]);

    $f = trf1Nucleo()->formulario();

    expect($f['botao'])->toBe('fPP:j_id248')
        ->and($f['acao'])->toStartWith('https://pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam;jsessionid=')
        ->and($f['acao'])->not->toContain('\\')
        ->and($f['campos'])->toHaveKeys(['fPP:dpDec:documentoParte', 'fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate',
            'fPP:numProcesso-inputNumeroProcessoDecoration:numProcesso-inputNumeroProcesso', 'javax.faces.ViewState'])
        ->and($f['campos'])->not->toHaveKey('fPP:searchProcessos');
    Http::assertSent(fn ($r) => $r->url() === 'https://pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/listView.seam');
});

it('lê a relação no teto: 30 linhas, total declarado 30, ficha absoluta', function () {
    $x = RichFacesPje::dom(trf1Fixture('relacao-30.html'));
    $lista = trf1Nucleo()->relacao($x, '/\d{7}-\d{2}\.\d{4}\.4\.01\.\d{4}/');

    expect($lista)->toHaveCount(30)
        ->and(RichFacesPje::totalDeclarado($x, $lista))->toBe(30)
        ->and($lista[0]['processo'])->toBe('1001773-88.2025.4.01.3600')
        ->and($lista[0]['url'])->toStartWith('https://pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=')
        ->and($lista[0]['movimentacoes_nao_servidas'])->toBeTrue();
});

it('rótulo sem número com tabela vazia é zero; sem rótulo é erro', function () {
    expect(RichFacesPje::totalDeclarado(RichFacesPje::dom(trf1Fixture('relacao-vazia.html')), []))->toBe(0)
        ->and(fn () => RichFacesPje::totalDeclarado(RichFacesPje::dom('<html><body><table id="fPP:processosTable"></table></body></html>'), []))
        ->toThrow(RuntimeException::class, 'não confirmou');
});

it('a mensagem da origem fica legível: vazio e falha do banco', function () {
    expect(RichFacesPje::mensagens(RichFacesPje::dom(trf1Fixture('relacao-vazia.html'))))->toContain('não encontrou nenhum processo')
        ->and(RichFacesPje::mensagens(RichFacesPje::dom(trf1Fixture('relacao-falha.html'))))->toContain('Falha na transação')
        ->and(RichFacesPje::mensagens(RichFacesPje::dom(trf1Fixture('relacao-30.html'))))->toBe('');
});

it('o extra da linha entra no item da relação', function () {
    $lista = trf1Nucleo()->relacao(RichFacesPje::dom(trf1Fixture('relacao-2g-15.html')),
        '/\d{7}-\d{2}\.\d{4}\.4\.01\.\d{4}/', fn (DOMElement $row, DOMXPath $x) => ['marcado' => true]);

    expect($lista)->toHaveCount(15)->and($lista[14]['marcado'])->toBeTrue();
});

it('abre a ficha do TRF1: cabeçalho, partes por coleção e movimentações pelo slider sem escape', function () {
    Http::fakeSequence()->push(trf1Fixture('ficha-2g.html'))->push(trf1PaginaEventos(16, 21, 21));

    $p = trf1Nucleo('https://pje2g-consultapublica.trf1.jus.br')->ficha(
        'https://pje2g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=112c2538137b0e40',
        '1004895-11.2026.4.01.0000',
        ['processoPartesPoloAtivoResumidoTableBinding', 'processoPartesPoloPassivoResumidoTableBinding'],
        ['processoParteOutrosInteressadosResumidoTableBinding'],
    );

    expect($p['processo'])->toBe('1004895-11.2026.4.01.0000')
        ->and($p['classe'])->toBe('AGRAVO DE INSTRUMENTO (202)')
        ->and($p['distribuicao'])->toBe('11/02/2026')
        ->and($p['vara'])->not->toBe('')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(21)
        ->and($p['total_movimentacoes'])->toBe(21)
        ->and($p['movimentacoes_nao_servidas'])->toBeFalse()
        ->and($p['partes_colecoes']['processoPartesPoloAtivoResumidoTableBinding'])->toHaveCount(2)
        ->and($p['partes_colecoes']['processoPartesPoloPassivoResumidoTableBinding'])->toHaveCount(1)
        ->and($p['partes_colecoes']['processoParteOutrosInteressadosResumidoTableBinding'])->toBe([]);
    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && str_starts_with($r->url(), 'https://pje2g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam;jsessionid=')
        && ! str_contains($r->url(), '\\') && (string) ($r['j_id150:j_id568:j_id569'] ?? '') === '2');
});

it('pagina partes pelo Datascroller do TRF1, embrulhado em if (function(event){…})', function () {
    $tabela = fn (int $de, int $ate) => '<table class="rich-table clearfix" id="j_id150:processoPartesPoloAtivoResumidoTableBinding"><tbody>'
        .implode('', array_map(fn ($i) => '<tr><td>PARTE '.$i.' (AUTOR)</td></tr>', range($de, $ate))).'</tbody></table>'
        .'<span class="pull-right text-muted">12 resultados encontrados</span>';
    // Script copiado da ficha real (1080004-50.2025.4.01.3400, 2026-10-16), sessão trocada.
    $scroller = '<form id="j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341"><input type="hidden" name="javax.faces.ViewState" value="j_id9">'
        ."<script>new Richfaces.Datascroller('j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341:j_id342', function(event){if (function(event){A4J.AJAX.Submit('j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341',event,{'similarityGroupingId':'j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341:j_id343','actionUrl':'/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam;jsessionid=Ab\\x2DCd.no1','parameters':{} } ); return true;}(event)) {A4J.AJAX.Submit('j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341',event,{'parameters':{'ajaxSingle':'j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341:j_id342'} } ); return false;}});</script></form>";
    $pagina1 = '<html><body><div class="grid">'.$tabela(1, 10).$scroller.'</div></body></html>';
    Http::fakeSequence()->push('<html><body><span id="ajax-view-state"><input name="javax.faces.ViewState" value="j_id10"></span><div class="grid">'.$tabela(11, 12).'</div></body></html>');

    $partes = trf1Nucleo()->colecao($pagina1, 'processoPartesPoloAtivoResumidoTableBinding', false);

    expect($partes)->toHaveCount(12)->and($partes[11])->toBe('PARTE 12 (AUTOR)');
    Http::assertSent(fn ($r) => $r->url() === 'https://pje1g-consultapublica.trf1.jus.br/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam'
        && $r['ajaxSingle'] === 'j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341:j_id342'
        && (string) $r['j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341:j_id342'] === '2');
});

it('página do Datascroller que volta só com a tabela (sem o total) mantém o total da 1ª página', function () {
    // Medido em 2026-10-16 (ficha 1080004-50.2025.4.01.3400): a resposta AJAX re-renderiza a tabela
    // e o scroller, mas não o <span> irmão com "N resultados encontrados".
    $tabela = fn (int $de, int $ate) => '<table class="rich-table clearfix" id="j_id150:processoPartesPoloAtivoResumidoTableBinding"><tbody>'
        .implode('', array_map(fn ($i) => '<tr><td>PARTE '.$i.' (AUTOR)</td></tr>', range($de, $ate))).'</tbody></table>';
    $scroller = '<form id="j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341"><input type="hidden" name="javax.faces.ViewState" value="j_id9">'
        ."<script>new Richfaces.Datascroller('j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341:j_id342', function(event){if (function(event){A4J.AJAX.Submit('j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341',event,{'parameters':{} } ); return true;}(event)) {A4J.AJAX.Submit('j_id150:processoPartesPoloAtivoResumidoTableBinding:j_id341',event,{} ); return false;}});</script></form>";
    $pagina1 = '<html><body><div class="grid">'.$tabela(1, 10).'<span class="pull-right text-muted">12 resultados encontrados</span>'.$scroller.'</div></body></html>';
    Http::fakeSequence()->push('<html><body><span id="ajax-view-state"><input name="javax.faces.ViewState" value="j_id10"></span>'.$tabela(11, 12).'</body></html>');

    expect(trf1Nucleo()->colecao($pagina1, 'processoPartesPoloAtivoResumidoTableBinding', false))->toHaveCount(12);
});

it('registra a evidência de cada página, menos a do formulário', function () {
    $evidencias = [];
    $pje = new RichFacesPje('https://pje1g-consultapublica.trf1.jus.br', '/consultapublica', new CookieJar, 'TRF1 — PJe',
        function (array $e) use (&$evidencias) {
            $evidencias[] = $e;
        });
    Http::fakeSequence()->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-vazia.html'));

    $f = $pje->formulario();
    $pje->request($f['acao'], $f['campos']);

    expect($evidencias)->toHaveCount(1)
        ->and($evidencias[0])->toMatchArray(['titulo' => 'TRF1 — PJe', 'metodo' => 'POST', 'http' => 200]);
});

it('espaça as requisições quando o portal pede (TJCE corta o TLS em rajada); sem pedido, não espera', function () {
    Http::fake(['*' => Http::response('<html><body>ok</body></html>')]);
    $cronometro = function (int $pausaMs): float {
        $nucleo = new RichFacesPje('https://pje.test', '/pje', new CookieJar, 'Teste', pausaEntreRequisicoesMs: $pausaMs);
        $inicio = microtime(true);
        foreach (range(1, 3) as $_) {
            $nucleo->request('https://pje.test/pje/ConsultaPublica/listView.seam');
        }

        return microtime(true) - $inicio;
    };

    // Três requisições, duas esperas: a primeira sai na hora.
    expect($cronometro(150))->toBeGreaterThanOrEqual(0.3)
        ->and($cronometro(0))->toBeLessThan(0.15);
});
