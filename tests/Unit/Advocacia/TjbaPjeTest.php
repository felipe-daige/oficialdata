<?php

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaPjeSegundoGrauFonte;
use App\Services\Consultas\Providers\PjeConsultaPublicaProvider;
use App\Services\Consultas\Providers\TjbaPjeProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config(['consultas.providers.tjba_pje.habilitado' => true, 'consultas.providers.tjba_pje.busca_partes_habilitada' => true, 'services.twocaptcha.key' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjba_eproc_primeiro_grau'],
        'consultas.providers.tjba_pje.max_fichas' => 0, 'consultas.providers.tjba_pje.pausa_retentativa_ms' => 0]);
    Http::preventStrayRequests();
    $solucao = ['ret' => 0, 'ticket' => 'ticket-teste', 'randstr' => '@teste'];
    $this->mock(TencentCaptcha::class, function ($m) use ($solucao) {
        $m->shouldReceive('resolver')->andReturn($solucao);
        $m->shouldReceive('resolverVarios')->andReturnUsing(fn ($app, $url, int $n) => array_fill(0, $n, $solucao));
    });
});

it('PJe lê coleção com mais de mil movimentos sem truncar o histórico público', function () {
    $rows = '';
    foreach (range(1, 1001) as $i) {
        $rows .= '<tr><td>01/10/2026 12:00:00 - Movimento '.$i.'</td></tr>';
    }
    $html = '<html><body><table id="ficha:processoEvento" class="rich-table"><tbody>'.$rows
        .'</tbody></table><span>1001 resultados encontrados</span></body></html>';
    $movimentos = (new ReflectionMethod(TjbaPjeProvider::class, 'colecao'))
        ->invoke(new TjbaPjeProvider, $html, 'processoEvento', true);
    expect($movimentos)->toHaveCount(1001)->and($movimentos[1000]['movimento'])->toBe('Movimento 1001');
    Http::assertNothingSent();
});

it('PJe rejeita ficha cujo total muda entre páginas em vez de declarar histórico completo', function () {
    $p = new TjbaPjeProvider;
    foreach (['base' => 'https://consultapublicapje.tjba.jus.br', 'cookies' => new GuzzleHttp\Cookie\CookieJar] as $key => $value) {
        (new ReflectionProperty($p, $key))->setValue($p, $value);
    }
    $table = fn (int $total) => '<table id="ficha:processoEvento" class="rich-table"><tbody><tr><td>01/10/2026 - Movimento</td></tr></tbody></table><span>'.$total.' resultados encontrados</span>';
    $html = '<html><body>'.$table(2).'<div><form id="paginador"><input class="rich-inslider-field" name="pagina">'
        ."<script>var slider={'similarityGroupingId':'avancar','actionUrl':'/pagina','containerId':'painel'};</script></form></div></body></html>";
    Http::fakeSequence()->push('<html><body>'.$table(3).'</body></html>');
    expect(fn () => (new ReflectionMethod(TjbaPjeProvider::class, 'colecao'))
        ->invoke($p, $html, 'processoEvento', true))->toThrow(RuntimeException::class, 'total da ficha mudou');
});

function tjbaPjeFormTeste(): string
{
    // IDs, botão e ação observados no formulário real; sessão e alvo sanitizados.
    return '<html><body><form id="fPP" action="/pje/ConsultaPublica/listView.seam">'
        .'<input name="fPP" value="fPP"><input name="javax.faces.ViewState" value="j_id1">'
        .'<select name="fPP:Decoration:estadoComboOAB"><option value="4">BA</option></select></form>'
        ."<script>new TencentCaptcha('189956587',callback);executarPesquisa=function(){A4J.AJAX.Submit('fPP',null,{'similarityGroupingId':'fPP:j_id246'});}</script></body></html>";
}

function tjbaPjeListaTeste(string $mensagem = '', ?int $total = 1, string $numero = '8000001-00.2026.8.05.0001'): string
{
    return '<html><body><dl class="rich-messages">'.$mensagem.'</dl><table id="fPP:processosTable">'
        .'<tbody>'.($total === 0 || $total === -1 ? '' : '<tr><td><a onclick="openPopUp(\'Consulta\',\'/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=abcdef\');">'.$numero.'</a></td></tr>')
        .'</tbody></table>'.($total === null ? '' : ($total === -1 ? 'resultados encontrados' : $total.' resultados encontrados')).'</body></html>';
}

it('consulta por número abre a ficha mesmo com teto zero e não a marca como truncada', function () {
    $numero = '8000001-00.2026.8.05.0001';
    $ficha = '<html><body>'.$numero;
    foreach (['processoEvento', 'processoPartesPoloAtivoResumidoList', 'processoPartesPoloPassivoResumidoList'] as $id) {
        $ficha .= '<table class="rich-table" id="ficha:'.$id.'"><tbody></tbody></table><span>0 resultados encontrados</span>';
    }
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeListaTeste())->push($ficha.'</body></html>');
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['processo' => $numero]);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['fichas_truncadas'])->toBe(0)
        ->and($r->raw['data'][0]['processos'][0]['movimentacoes_nao_servidas'])->toBeFalse();
});

it('PJe rejeita captcha com listagem geral e nunca confunde a lista com pesquisa válida', function () {
    $recusa = tjbaPjeListaTeste('A verificação de captcha não está correta.', 9985339);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push($recusa)->push(tjbaPjeFormTeste())->push($recusa)
        ->push(tjbaPjeFormTeste())->push($recusa);
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])->and($r->mensagem)->toContain('nenhuma fatia');
    Http::assertSentCount(6);
});

it('PJe afirma vazio só com tabela e rótulo de resultado; sem rótulo é retry', function ($total, $status) {
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeListaTeste('', $total));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '01234567890']);
    expect($r->status)->toBe($status);
})->with([[0, 'nao_encontrado'], [-1, 'nao_encontrado'], [null, 'retry']]);

it('PJe busca OAB pelo nome do advogado; confirma pela Militância ou pela ficha e descarta homônimo', function () {
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()
        ->with('BA40895', '01/01/1900', Mockery::type('string'))
        ->andReturn(['nome' => 'ADVOGADA EXEMPLO', 'processos' => [['processo' => '00000010020268050001']]]);
    $ficha = fn (string $n, string $oab) => '<html><body>'.$n.' ADVOGADA EXEMPLO - OAB '.$oab.' - CPF: 000.000.000-00 (ADVOGADO)</body></html>';
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 3, 3))
        ->push($ficha('0000002-00.2026.8.05.0001', 'BA40895'))->push($ficha('0000003-00.2026.8.05.0001', 'BA408950'));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['oab' => 'BA40895', 'somente_relacao' => true]);
    $p = $r->raw['data'][0]['processos'];
    expect($r->status)->toBe('sucesso')->and(array_column($p, 'processo'))->toBe(['0000001-00.2026.8.05.0001', '0000002-00.2026.8.05.0001'])
        ->and($p[0]['identidade_confirmada'])->toBeTrue()->and($p[1]['identidade_confirmada'])->toBeTrue()
        ->and($r->raw['data'][0]['homonimos_descartados'])->toBe(1)->and($r->price)->toBe(0.04);
    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['AJAX:EVENTS_COUNT'] === '1'
        && $req['fPP:j_id182:nomeAdv'] === 'ADVOGADA EXEMPLO' && ($req['fPP:Decoration:numeroOAB'] ?? '') === '');
});

it('ficha que não abre mantém o processo como candidato, nunca confirmado', function () {
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()
        ->andReturn(['nome' => 'ADVOGADA EXEMPLO', 'processos' => []]);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 1, 1))->push('erro', 502);
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['oab' => 'BA40895', 'somente_relacao' => true]);
    $p = $r->raw['data'][0]['processos'];
    expect($p)->toHaveCount(1)->and($p[0]['identidade_confirmada'])->toBeFalse()->and($p[0]['busca_nominal'])->toBeTrue();
});

it('partição consulta o período mais recente primeiro', function () {
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 50, true))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 20, 20))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(21, 45, 25));
    app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $posts = collect(Http::recorded())->map(fn ($par) => $par[0])->filter(fn ($req) => $req->method() === 'POST')->values();
    expect($posts[1]['fPP:dataAutuacaoDecoration:dataAutuacaoFimInputDate'])->toBe(now('America/Sao_Paulo')->format('d/m/Y'))
        ->and($posts[2]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->toBe('01/01/1900');
});

it('OAB sem atuação na Militância é ausência sem gastar captcha', function () {
    $this->mock(App\Services\Djen\TjbaMilitanciaCarteira::class)->shouldReceive('consultar')->once()
        ->andReturn(['nome' => '', 'processos' => []]);
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['oab' => 'BA40895']);
    expect($r->status)->toBe('nao_encontrado')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('PJe não aceita processo divergente como confirmação do número consultado', function () {
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeListaTeste());
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['processo' => '8000002-00.2026.8.05.0001']);
    expect($r->status)->toBe('retry');
    Http::assertSentCount(2);
});

it('PJe mantém hipóteses nominais e avisa homônimos no normalizador', function () {
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeListaTeste());
    $f = new TjbaPjePrimeiroGrauFonte;
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['nome_parte' => 'PESSOA EXEMPLO', 'somente_relacao' => true]);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'][0]['identidade_confirmada'])->toBeFalse()
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeFalse()
        ->and($f->normalizar($r->raw)['tjba_pje_primeiro_grau']['mensagem'])->toContain('homônimos');
});

it('PJe integra cobertura por grau e respeita sistema explícito', function () {
    $router = app(TribunalRouter::class);
    expect((new TjbaPjeSegundoGrauFonte)->grausAtendidos())->toBe([2])
        ->and($router->resolver('80000010020268050001', 2, 'pje')?->chave())->toBe('tjba_pje_segundo_grau')
        ->and((new TjbaPjePrimeiroGrauFonte)->reconheceNumero('80000010020268050001', 'eproc'))->toBeFalse();
});

it('PJe fora do gate e parâmetro inválido não geram chamadas externas', function () {
    $p = app(TjbaPjeProvider::class);
    expect($p->consultar('tjba-pje/primeiro-grau', ['processo' => '123'])->status)->toBe('fatal');
    config(['consultas.providers.tjba_pje.habilitado' => false]);
    expect($p->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('PJe em produção oferece acompanhamento mas bloqueia descoberta incompleta sem custo', function () {
    config(['consultas.providers.tjba_pje.busca_partes_habilitada' => false]);
    $f = new TjbaPjePrimeiroGrauFonte;
    expect($f->aceitaNumeroProcesso())->toBeTrue()->and($f->aceitaBuscaPorDocumento())->toBeFalse()
        ->and($f->aceitaBuscaPorOab())->toBeFalse()->and($f->aplicavelPara(['cpf' => '01234567890']))->toBeFalse()
        ->and($f->aplicavelPara(['processo' => '80000010020268050001']))->toBeTrue();
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140']);
    expect($r->status)->toBe('fatal')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

/** `$internos`: números repetidos na relação em autuação própria (agravo interno no mesmo CNJ). */
function tjbaPjeRelacaoTeste(int $inicio, int $fim, int $total, bool $limitada = false, array $internos = []): string
{
    $rows = '';
    // Como na origem (medido em 23/11/2026): a ficha (`ca=`) é uma por autuação e não muda entre buscas.
    foreach ([...array_map(fn ($i) => [$i, ''], $inicio <= $fim ? range($inicio, $fim) : []),
        ...array_map(fn ($i) => [$i, 'interno'], $internos)] as [$i, $autuacao]) {
        $n = str_pad((string) $i, 7, '0', STR_PAD_LEFT).'-00.2026.8.05.0001';
        $rows .= '<tr><td><a onclick="openPopUp(\'Consulta\',\'/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca='.md5($n.$autuacao).'\');">'.$n.'</a></td></tr>';
    }

    return '<html><body><table id="fPP:processosTable"><tbody>'.$rows.'</tbody></table>'
        .($total > 0 ? $total.' resultados encontrados' : 'resultados encontrados')
        .($limitada ? ' Sua consulta retornou muitos processos e somente os 50 primeiros serão exibidos.' : '').'</body></html>';
}

it('PJe divide o período de autuação até cada fatia caber na 1ª página, sem paginar', function () {
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 50, true))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 20, 20))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(21, 45, 25));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $d = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(45)
        ->and($d['relacao_truncada'])->toBeFalse()->and($d['buscas_realizadas'])->toBe(3)
        ->and($r->price)->toBe(0.12);
    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['fPP:dpDec:documentoParte'] === '29.979.036/0001-40'
        && $req['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'] === '01/01/1900');
    Http::assertNotSent(fn ($req) => isset($req['ajaxSingle']));
});

it('PJe recusa partição cuja soma não fecha o total exato do pai', function () {
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 42))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 14, 14))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(15, 41, 27));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([])->and($r->mensagem)->toContain('não fecharam')
        // Lote 1170: seis repetições do mesmo erro, R$ 1,50 cada. Repetir na hora não muda a conta.
        ->and($r->semRetentativa)->toBeTrue();

    // Falha de outra natureza no mesmo provider segue retentável.
    Http::fakeSequence()->push('portal mudou')->push('portal mudou')->push('portal mudou');
    expect(app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['processo' => '8000001-00.2026.8.05.0001'])->semRetentativa)->toBeFalse();
});

it('PJe fecha a soma quando o recurso interno repete o CNJ do principal', function (array $fatias, int $processos) {
    // Lote 1170, 2º grau: cada fatia era conferida por linha e o pai por CNJ único, então um CNJ em
    // duas autuações nunca fechava. Embargos de declaração e agravo interno levam o mesmo número
    // (medido em 24/11/2026: 484 autuações em 432 CNJs).
    $http = Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 44));
    foreach ($fatias as $fatia) {
        $http->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(...$fatia));
    }
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $numeros = array_column($r->raw['data'][0]['processos'] ?? [], 'processo');
    expect($r->status)->toBe('sucesso')->and($numeros)->toHaveCount($processos)
        ->and(array_unique($numeros))->toHaveCount($processos)
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeFalse();
})->with([
    'na mesma fatia' => [[[1, 23, 25, false, [1, 2]], [24, 42, 19]], 42],
    'em fatias diferentes' => [[[1, 24, 25, false, [30]], [25, 43, 19]], 43],
]);

it('PJe recusa fatias sobrepostas mesmo quando a soma das linhas coincide', function () {
    // Filtro de data ignorado: as duas fatias devolvem as mesmas 22 fichas e 22 + 22 = 44.
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 44))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 22, 22))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 22, 22));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->status)->toBe('retry')->and($r->semRetentativa)->toBeTrue()->and($r->mensagem)->toContain('não fecharam');
});

it('dia único acima de 30 ou orçamento esgotado vira período pendente, nunca ausência', function () {
    config(['consultas.providers.tjba_pje.max_buscas_particao' => 1]);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 50, true));
    $f = new TjbaPjePrimeiroGrauFonte;
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $d = $r->raw['data'][0];
    // 🔴 O buraco sai com TAMANHO, não como "pode faltar período": a origem declarou 50 (com corte,
    // logo piso) e entregou 30, então faltam ao menos 20. As duas fatias filhas nem foram buscadas,
    // e isso vem declarado em vez de somado como zero.
    $bloco = $f->normalizar($r->raw)['tjba_pje_primeiro_grau'];
    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(30)
        ->and($d['relacao_truncada'])->toBeTrue()->and($d['periodos_pendentes'])->toHaveCount(2)
        ->and($d['periodos_pendentes'][0]['declarados'])->toBeNull()
        ->and($d['relacao_raiz'])->toBe(['declarados' => 50, 'limitada' => true])
        ->and($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('Lista incompleta')
        ->and($d['periodos_pendentes'][0]['motivo'])->toBe('nao_pesquisado')
        ->and($bloco['mensagem'])->toContain('Faltam ao menos 20 processo(s) em 2 período(s) de autuação')
        // 🔴 "não chegaram a ser pesquisados", NUNCA "não responderam": o limite é nosso
        // (orçamento de captchas), e culpar a origem por ele é afirmação falsa sobre o tribunal.
        ->and($bloco['mensagem'])->toContain('2 período(s) de autuação não chegaram a ser pesquisados por limite desta consulta')
        ->and($bloco['mensagem'])->not->toContain('não responderam');
});

it('PJe não inventa tamanho quando a origem corta toda contagem em 50', function () {
    // 🔴 Forma MEDIDA em 07/11/2026 no Bradesco (`60746948000112`), R$ 1,56 em 39 captchas: a
    // relação entregou 514 processos, 32 janelas de autuação (1987 a 2026) nunca foram pesquisadas,
    // e a raiz declarou `50, limitada` — porque o PJe BA corta TODA contagem em "somente os 50
    // primeiros". Logo `50 - 514` é negativo e a frase "Faltam N" não pode aparecer: para litigante
    // massivo o tamanho do buraco é indeclarável pela origem, e o que se declara é quantas janelas
    // ficaram de fora e qual intervalo elas cobrem.
    $pendentes = [];
    foreach ([['1987-03-20', '1989-03-12'], ['2024-11-14', '2025-11-10'], ['2025-11-11', '2026-11-06']] as [$de, $ate]) {
        $pendentes[] = ['de' => $de, 'ate' => $ate, 'declarados' => null, 'entregues' => 0,
            'limitada' => null, 'motivo' => 'nao_pesquisado'];
    }
    $raw = ['data' => [['processos' => [['processo' => '8000001-00.2024.8.05.0001']], 'pagina_atual' => 1,
        'paginas' => 1, 'total_encontrado' => 514, 'relacao_truncada' => true,
        'periodos_pendentes' => $pendentes, 'relacao_raiz' => ['declarados' => 50, 'limitada' => true]]]];

    $bloco = (new TjbaPjePrimeiroGrauFonte)->normalizar($raw)['tjba_pje_primeiro_grau'];

    expect($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['mensagem'])->not->toContain('Faltam')
        ->and($bloco['mensagem'])->toContain('3 período(s) de autuação não chegaram a ser pesquisados')
        ->and($bloco['mensagem'])->toContain('cobrindo 20/03/1987 a 06/11/2026')
        ->and($bloco['mensagem'])->toContain('a origem não publica quantos processos há neles');
});

it('PJe declara o tamanho do buraco pela fatia que a origem contou', function () {
    // Fatia pendente que RESPONDEU: dia único com 42 declarados e 30 entregues — o buraco é exato
    // (12), não piso, e é o número que a frase genérica anterior escondia.
    $hoje = now('America/Sao_Paulo')->toDateString();
    config(['consultas.providers.tjba_pje.max_buscas_particao' => 1]);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 42));
    $f = new TjbaPjePrimeiroGrauFonte;
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', [
        'documento' => '29979036000140', 'somente_relacao' => true, 'autuacao_desde' => $hoje,
    ]);
    $d = $r->raw['data'][0];

    expect($d['periodos_pendentes'])->toHaveCount(1)
        ->and($d['periodos_pendentes'][0]['declarados'])->toBe(42)
        ->and($d['periodos_pendentes'][0]['entregues'])->toBe(30)
        ->and($d['periodos_pendentes'][0]['limitada'])->toBeFalse()
        ->and($f->normalizar($r->raw)['tjba_pje_primeiro_grau']['mensagem'])
        ->toContain('Faltam 12 processo(s) em 1 período(s) de autuação');
});

it('falha passageira da origem é retentada; fatia que falha três vezes fica pendente', function () {
    $redirect = '<?xml version="1.0"?><html><head><meta name="Ajax-Response" content="redirect" /></head></html>';
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push($redirect)
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 2, 2));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(2)
        ->and($r->raw['data'][0]['buscas_realizadas'])->toBe(2)->and($r->price)->toBe(0.08);

    Http::fakeSequence()->push(tjbaPjeFormTeste())->push($redirect)->push(tjbaPjeFormTeste())->push($redirect)
        ->push(tjbaPjeFormTeste())->push($redirect);
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('nenhuma fatia');
});

it('vigilância pede só a autuação recente', function () {
    $f = new TjbaPjePrimeiroGrauFonte;
    expect($f->params(['cnpj' => '29979036000140', 'autuacao_desde' => '2026-09-28'])['autuacao_desde'])->toBe('2026-09-28')
        ->and($f->params(['processo' => '80000010020268050001', 'autuacao_desde' => '2026-09-28']))->not->toHaveKey('autuacao_desde');
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 2, 2));
    app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', $f->params(['cnpj' => '29979036000140', 'autuacao_desde' => '2026-09-28', 'somente_relacao' => true]));
    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'] === '28/09/2026');
});

/** Ficha pública mínima, com as três coleções que o PJe sempre serve. */
function tjbaPjeFichaTeste(string $numero): string
{
    $ficha = '<html><body>'.$numero;
    foreach (['processoEvento', 'processoPartesPoloAtivoResumidoList', 'processoPartesPoloPassivoResumidoList'] as $id) {
        $ficha .= '<table class="rich-table" id="ficha:'.$id.'"><tbody></tbody></table><span>0 resultados encontrados</span>';
    }

    return $ficha.'</body></html>';
}

// Lote 1170, 24/11/2026 04:06:06 UTC: o TLS caiu (cURL 35) na página de uma ficha, depois de a relação
// inteira estar pronta e paga (R$ 1,48 de captcha), e a consulta toda voltou `retry`.
it('ficha que cai não derruba a relação já paga nem abre as seguintes', function () {
    config(['consultas.providers.tjba_pje.max_fichas' => 3]);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 3, 3))
        ->push(tjbaPjeFichaTeste('0000001-00.2026.8.05.0001'))
        ->pushFailedConnection('cURL error 35: TLS')->pushFailedConnection('cURL error 35: TLS');
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140']);
    $d = $r->raw['data'][0] ?? [];
    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(3)
        ->and(array_column($d['processos'], 'movimentacoes_nao_servidas'))->toBe([false, true, true])
        ->and($d['fichas_truncadas'])->toBe(2);
    Http::assertSentCount(5);
});

it('ficha com resposta ruim fica sem movimentos e as seguintes continuam', function () {
    config(['consultas.providers.tjba_pje.max_fichas' => 3]);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 2, 2))
        ->push('erro', 502)->push(tjbaPjeFichaTeste('0000002-00.2026.8.05.0001'));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140']);
    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'movimentacoes_nao_servidas'))->toBe([true, false]);
});

it('página da ficha que cai uma vez é repetida sem novo captcha', function () {
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeListaTeste())
        ->pushFailedConnection('cURL error 35: TLS')->push(tjbaPjeFichaTeste('8000001-00.2026.8.05.0001'));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['processo' => '8000001-00.2026.8.05.0001']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.04)
        ->and($r->raw['data'][0]['processos'][0]['movimentacoes_nao_servidas'])->toBeFalse();
});

it('busca por número sem a ficha segue falha, com o motivo e sem o endereço da sessão', function () {
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeListaTeste())
        ->pushFailedConnection('cURL error 35: TLS em https://x/y?ca=segredo')->pushFailedConnection('cURL error 35: TLS em https://x/y?ca=segredo');
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['processo' => '8000001-00.2026.8.05.0001']);
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('conexão com a origem caiu (cURL 35)')
        ->and($r->mensagem)->not->toContain('segredo');
});

/** Relação com os números pedidos (fora de ordem ou com buracos), a mesma ficha por número que `tjbaPjeRelacaoTeste`. */
function tjbaPjeRelacaoNumerosTeste(array $numeros, int $total): string
{
    $rows = '';
    foreach ($numeros as $i) {
        $n = str_pad((string) $i, 7, '0', STR_PAD_LEFT).'-00.2026.8.05.0001';
        $rows .= '<tr><td><a onclick="openPopUp(\'Consulta\',\'/pje/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca='.md5($n).'\');">'.$n.'</a></td></tr>';
    }

    return '<html><body><table id="fPP:processosTable"><tbody>'.$rows.'</tbody></table>'.$total.' resultados encontrados</body></html>';
}

/** @return list<Illuminate\Http\Client\Request> */
function tjbaPjePesquisasFeitas(): array
{
    return collect(Http::recorded())->map(fn ($par) => $par[0])
        ->filter(fn ($req) => $req->method() === 'POST' && isset($req['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate']))->values()->all();
}

// Lote 1170 (24/11/2026): nas 3 janelas de total exato em que as duas metades foram buscadas, a antiga já
// estava inteira nos 30 que a página da janela mostrou. Basta a metade recente fechar a conta.
it('janela de total exato busca só a metade recente quando ela fecha a conta', function () {
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 31))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(25, 31, 7));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $d = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(31)
        ->and($d['relacao_truncada'])->toBeFalse()->and($d['buscas_realizadas'])->toBe(2)->and($r->price)->toBe(0.08);
    Http::assertSentCount(4);
});

it('metade recente que não fecha a conta faz buscar a antiga', function () {
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoNumerosTeste([...range(1, 26), ...range(31, 34)], 34))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(31, 34, 4))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 30));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $d = $r->raw['data'][0];
    $pesquisas = tjbaPjePesquisasFeitas();
    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(34)->and($d['buscas_realizadas'])->toBe(3)
        ->and($d['relacao_truncada'])->toBeFalse()
        ->and($pesquisas[2]['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'])->toBe('01/01/1900');
});

it('busca só as janelas pedidas, a mais recente primeiro', function () {
    Http::fakeSequence()
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 3, 3))
        ->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(4, 5, 2));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true,
        'periodos' => [['de' => '2021-01-01', 'ate' => '2021-06-30'], ['de' => '2024-06-02', 'ate' => '2024-08-31']]]);
    $d = $r->raw['data'][0];
    $datas = array_map(fn ($req) => $req['fPP:dataAutuacaoDecoration:dataAutuacaoInicioInputDate'].'-'
        .$req['fPP:dataAutuacaoDecoration:dataAutuacaoFimInputDate'], tjbaPjePesquisasFeitas());
    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(5)->and($d['relacao_raiz'])->toBeNull()
        ->and($d['relacao_truncada'])->toBeFalse()
        ->and($datas)->toBe(['02/06/2024-31/08/2024', '01/01/2021-30/06/2021']);
});

it('período pedido inválido não gasta captcha', function (array $periodos) {
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'periodos' => $periodos]);
    expect($r->status)->toBe('fatal')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
})->with([
    'fim antes do início' => [[['de' => '2024-02-01', 'ate' => '2024-01-01']]],
    'data mal escrita' => [[['de' => '01/01/2024', 'ate' => '2024-01-31']]],
    'lista vazia' => [[]],
]);

it('teto de buscas do chamador só reduz o da config', function (int $config, int $pedido) {
    config(['consultas.providers.tjba_pje.max_buscas_particao' => $config]);
    Http::fakeSequence()->push(tjbaPjeFormTeste())->push(tjbaPjeRelacaoTeste(1, 30, 50, true));
    $r = app(TjbaPjeProvider::class)->consultar('tjba-pje/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true, 'max_buscas' => $pedido]);
    $d = $r->raw['data'][0];
    expect($d['buscas_realizadas'])->toBe(1)->and($r->price)->toBe(0.04)->and($d['relacao_truncada'])->toBeTrue()
        ->and(array_column($d['periodos_pendentes'], 'motivo'))->toBe(['nao_pesquisado', 'nao_pesquisado']);
})->with(['pedido menor' => [40, 1], 'pedido maior não sobe' => [1, 40]]);

it('publica os dois graus do TJBA no provider 2.x sem mudar as chaves comerciais', function () {
    foreach ([new TjbaPjePrimeiroGrauFonte, new TjbaPjeSegundoGrauFonte] as $fonte) {
        expect($fonte->provider())->toBe('pje_consulta_publica')
            ->and($fonte->slug())->toBe('pje-consulta-publica/tjba/'.str_replace('_', '-', substr($fonte->chave(), 9)))
            ->and($fonte->pronta())->toBeTrue()
            ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
            ->and($fonte->aceitaBuscaPorOab())->toBeFalse()
            ->and($fonte->aplicavelPara(['oab' => 'BA1234']))->toBeFalse()
            ->and($fonte->custoCreditos())->toBe(0.04);
    }
});

function respostaTjba2x(array $numeros, int $pagina = 1, int $ultima = 1, ?int $total = null, array $mensagens = []): array
{
    return [
        'result' => array_map(fn ($numero) => ['numeroProcesso' => $numero, 'idProcesso' => 'ficha-'.$numero,
            'classe' => 'Procedimento Comum', 'ultimaMovimentacao' => 'Conclusos (15/12/2026 09:15:00)'], $numeros),
        'pageInfo' => ['current' => $pagina, 'last' => $ultima, 'count' => $total ?? count($numeros)],
        'messages' => $mensagens,
    ];
}

it('usa a chave dinâmica e reaproveita o ticket entre páginas pelo egresso do grau', function (int $grau) {
    $this->app->forgetInstance(TencentCaptcha::class);
    config([
        'services.twocaptcha.intervalo_segundos' => 1,
        'rpa.proxy_isp' => ['ativo' => true, 'host' => 'isp.test', 'porta' => 8080, 'usuario' => 'usuario', 'senha' => 'senha'],
    ]);
    $host = 'pje'.$grau.'g-consulta-api.tjba.jus.br';
    $fonte = $grau === 1 ? new TjbaPjePrimeiroGrauFonte : new TjbaPjeSegundoGrauFonte;
    Http::fake(function ($request, $options) use ($grau, $host) {
        $uri = parse_url($request->url());
        if ($uri['host'] === '2captcha.com') {
            if ($uri['path'] === '/in.php') {
                expect($request['app_id'])->toBe('123456789')
                    ->and($request['pageurl'])->toBe('https://pje'.$grau.'g-consulta.tjba.jus.br')
                    // O solver nunca usa a nossa saída: com ela o 2º grau falhou duas vezes (15/12/2026).
                    ->and($request['proxy'] ?? null)->toBeNull();

                return Http::response(['status' => 1, 'request' => 'tarefa']);
            }

            return Http::response(['status' => 1, 'request' => [
                'ret' => 0, 'appid' => '123456789', 'ticket' => 'ticket-2x', 'randstr' => '@teste',
            ]]);
        }

        expect($uri['host'])->toBe($host)
            ->and($request->header('Origin'))->toBe(['https://pje'.$grau.'g-consulta.tjba.jus.br']);
        if ($grau === 2) {
            expect($options['proxy'])->toBe('http://usuario:senha@isp.test:8080');
        } else {
            expect($options['proxy'] ?? null)->not->toBe('http://usuario:senha@isp.test:8080');
        }

        if ($uri['path'] === '/v1/captcha/configuracao') {
            return Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']]);
        }

        parse_str($uri['query'], $query);
        expect($uri['path'])->toBe('/v1/processos')
            ->and($query['documento'])->toBe('63112970000107')
            ->and($query['tencentTicket'])->toBe('ticket-2x')
            ->and($query['tencentRandstr'])->toBe('@teste');
        $pagina = (int) $query['page'] + 1;

        return Http::response(respostaTjba2x(['800000'.$pagina.'-00.2026.8.05.0001'], $pagina, 2, 2));
    });

    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '63.112.970/0001-07']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.04)
        ->and($r->paginas)->toHaveCount(2)
        ->and($r->paginas[0]['params'])->not->toHaveKeys(['tencentTicket', 'tencentRandstr'])
        ->and($fonte->normalizar($r->raw)[$fonte->chave()]['registros'])->toHaveCount(2);
    Http::assertSentCount(5);
})->with([1, 2]);

it('devolve lista parcial se a próxima página recusar o ticket e não compra outro', function () {
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x(['8000001-00.2026.8.05.0001'], 1, 2, 2))
        ->push(['messages' => ['A verificação de segurança (captcha) não foi validada']], 400);

    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '63112970000107', 'max_paginas' => 10]);
    $normalizado = $fonte->normalizar($r->raw)[$fonte->chave()];
    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.04)
        ->and($normalizado['relacao_limitada'])->toBeTrue()
        ->and($normalizado['nada_consta'])->toBeFalse()
        ->and($normalizado['total_registros'])->toBe(2);
    Http::assertSentCount(3);
});

it('relação no corte do portal sai como parcial mesmo sem aviso da origem', function (int $linhas, bool $parcial) {
    // 15/12/2026: a Coelba, com acervo de milhares, voltou com 50 processos. O portal já cortava
    // em 50 na versão antiga (07/11/2026). Lista cortada calada viraria relação completa.
    $numeros = array_map(fn (int $i) => sprintf('%07d-00.2026.8.05.0001', $i), range(1, $linhas));
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x($numeros, 1, 1, $linhas));

    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '15139629000194', 'somente_relacao' => true, 'max_buscas' => 1]);

    expect($r->status)->toBe('sucesso')
        ->and($fonte->normalizar($r->raw)[$fonte->chave()]['relacao_limitada'])->toBe($parcial);
})->with([[49, false], [50, true]]);

it('queda de conexão na busca registra o motivo sem o ticket do captcha', function () {
    Log::spy();
    Http::fake(fn ($request) => str_contains($request->url(), '/v1/captcha/')
        ? Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        : throw new Illuminate\Http\Client\ConnectionException('cURL error 56: Recv failure for '.$request->url()));

    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->not->toContain('tencentTicket');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $evento, array $dados) => $evento === 'pje_consulta_publica.transporte'
        && $dados['curl'] === 56 && $dados['host'] === 'pje1g-consulta-api.tjba.jus.br'
        && ! str_contains(json_encode($dados), 'icket'))->once();
});

it('não compra captcha de provedor desconhecido e não sai direto se o ISP estiver indisponível', function () {
    $this->app->forgetInstance(TencentCaptcha::class);
    config(['rpa.proxy_isp.ativo' => false]);
    Http::fakeSequence()->push(['result' => ['provedor' => 'RECAPTCHA', 'chave' => 'nova']]);
    $provider = app(PjeConsultaPublicaProvider::class);
    $alvo = ['documento' => '63112970000107'];

    expect($provider->consultar((new TjbaPjeSegundoGrauFonte)->slug(), $alvo)->status)->toBe('retry');
    Http::assertNothingSent();
    $r = $provider->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), $alvo);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertSentCount(1);
});

it('por número abre a ficha genérica do TJBA e mantém o contrato do monitoramento', function () {
    $numero = '8000001-00.2026.8.05.0001';
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x([$numero]))
        ->push(['result' => ['jurisdicao' => 'Salvador', 'orgaoJulgador' => '1ª Vara', 'dataDistribuicao' => '2026-12-14']])
        ->push(['result' => [['dataAtualizacao' => '15/12/2026 09:15:00', 'movimento' => 'Conclusos']]])
        ->push(['result' => []])
        ->push(['result' => []])
        ->push(['result' => []]);

    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), $fonte->params(['processo' => $numero]));
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.04);
    $registro = $r->raw['data'][0]['processos'][0];
    expect($registro)->toMatchArray(['grau' => 1, 'sistema_origem' => 'PJE1G', 'foro' => 'Salvador', 'vara' => '1ª Vara'])
        ->and($fonte->movimentacoesDe($registro))->toBe([['data' => '2026-12-15', 'texto' => 'Conclusos']])
        ->and($fonte->normalizar($r->raw)[$fonte->chave()]['status'])->toBe('Positiva');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'numeroProcesso='.$numero)
        && str_contains($request->url(), 'tencentTicket=ticket-teste'));
    Http::assertSentCount(7);
});

it('consulta apenas as janelas de complemento que o orçamento cobre', function () {
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x(['8000001-00.2026.8.05.0001']));
    $periodos = [['de' => '2026-01-01', 'ate' => '2026-06-30'], ['de' => '2025-01-01', 'ate' => '2025-06-30']];
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(),
        ['documento' => '63112970000107', 'periodos' => $periodos, 'max_buscas' => 1, 'somente_relacao' => true]);

    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.04)
        ->and($r->raw['data'][0]['periodos_pendentes'])->toBe([$periodos[1] + ['declarados' => null, 'entregues' => 0, 'limitada' => null, 'motivo' => 'nao_pesquisado']]);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'dataAutuacaoInicio=2026-01-01')
        && str_contains($request->url(), 'dataAutuacaoFim=2026-06-30'));
    Http::assertSentCount(2);
});

it('a sonda de uma página cobra um captcha e entrega apenas a primeira relação', function () {
    config(['consultas.providers.tjba_pje.max_fichas' => 3]);
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x(['8000001-00.2026.8.05.0001'], 1, 2, 2));
    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(),
        ['documento' => '63112970000107', 'max_paginas' => 1, 'max_buscas' => 1, 'somente_relacao' => true]);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.04)
        ->and($r->paginas)->toHaveCount(1)
        ->and($fonte->normalizar($r->raw)[$fonte->chave()]['relacao_limitada'])->toBeTrue();
    Http::assertSentCount(2);
});

it('a sonda de uma página exige autorização antes de fazer qualquer chamada', function () {
    $this->artisan('tjba:processos --sistema=pje --grau=1 --cnpj=63112970000107 --uma-pagina')
        ->assertFailed();
    Http::assertNothingSent();
});

/**
 * A API simulada devolve os 50 mais antigos e recusa um ticket repetido com outro filtro.
 * Acervo com a forma esperada de um alvo real: 10% de 1980 a 2011 e 90% de 2012 em diante.
 */
function simularCorteTjba2x(int $quantidade, array &$faixas, ?Closure $interceptar = null): void
{
    $acervo = [];
    $antigos = intdiv($quantidade, 10);
    foreach ([[$antigos, '1980-01-01', '2011-12-31'], [$quantidade - $antigos, '2012-01-01', '2026-12-15']] as [$total, $de, $ate]) {
        $inicio = new DateTimeImmutable($de);
        $dias = (int) $inicio->diff(new DateTimeImmutable($ate))->days + 1;
        for ($i = 0; $i < $total; $i++) {
            $acervo[sprintf('%07d-00.2026.8.05.0001', count($acervo) + 1)] = $inicio
                ->modify('+'.(int) floor(($i + 0.5) * $dias / $total).' days')->format('Y-m-d');
        }
    }
    $tickets = [];
    Http::fake(function ($request) use ($acervo, &$faixas, &$tickets, $interceptar) {
        $uri = parse_url($request->url());
        if ($uri['path'] === '/v1/captcha/configuracao') {
            return Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']]);
        }

        expect($uri['path'])->toBe('/v1/processos');
        parse_str($uri['query'], $query);
        $de = $query['dataAutuacaoInicio'] ?? '1900-01-01';
        $ate = $query['dataAutuacaoFim'] ?? '2026-12-15';
        $ticket = $query['tencentTicket'];
        expect($tickets[$ticket] ?? [$de, $ate])->toBe([$de, $ate]);
        $tickets[$ticket] = [$de, $ate];
        $faixas[] = [$de, $ate];
        if ($interceptar !== null && ($especial = $interceptar($de, $ate, count($faixas))) !== null) {
            return $especial;
        }

        $numeros = array_keys(array_filter($acervo, fn (string $data) => $data >= $de && $data <= $ate));
        $cortada = count($numeros) > 50;
        $servidos = array_slice($numeros, 0, 50);

        return Http::response(respostaTjba2x($servidos, 1, $servidos === [] ? 0 : 1, null,
            $cortada ? ['Somente os 50 primeiros serão exibidos.'] : []));
    });
}

function ticketsEmLotesTjba2x(array &$lotes): void
{
    $emitidos = 0;
    \Pest\Laravel\mock(TencentCaptcha::class)
        ->shouldReceive('resolverVarios')
        ->andReturnUsing(function ($appId, $url, int $quantidade, $proxy, $prazo) use (&$lotes, &$emitidos) {
            expect($appId)->toBe('123456789')->and($proxy)->toBeNull()->and($prazo)->toBeFloat();
            $lotes[] = $quantidade;

            $solucoes = [];
            for ($i = 0; $i < $quantidade; $i++) {
                $solucoes[] = ['ticket' => 'teste-'.++$emitidos, 'randstr' => '@teste'];
            }

            return $solucoes;
        });
}

it('mede o custo da partição em acervo distribuído por data', function (int $acervo, array $lotesEsperados, int $entregues, int $pendentes = 0) {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $faixas = $lotes = [];
    ticketsEmLotesTjba2x($lotes);
    simularCorteTjba2x($acervo, $faixas);
    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '63112970000107']);

    $data = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')
        ->and($lotes)->toBe($lotesEsperados)
        ->and($r->price)->toEqualWithDelta(array_sum($lotesEsperados) * 0.04, 0.00001)
        ->and($data['faixas_pesquisadas'])->toHaveCount(array_sum($lotesEsperados))
        ->and($data['relacao_raiz'])->toBe(['declarados' => min(50, $acervo), 'limitada' => $acervo >= 50]);
    expect($data['processos'])->toHaveCount($entregues)
        ->and($data['periodos_pendentes'])->toHaveCount($pendentes)
        ->and($data['relacao_truncada'])->toBe($pendentes > 0);
})->with([
    '49 processos' => [49, [1], 49],
    '50 sem aviso também divide' => [50, [1, 2], 50],
    '60 processos' => [60, [1, 2], 60],
    '200 processos' => [200, [1, 2, 4, 4, 2], 200],
    '1000 processos' => [1000, [1, 2, 4, 8, 8, 8, 8, 1], 818, 7],
]);

it('com orçamento curto entrega primeiro o último ano', function () {
    // A origem mostra os 50 mais antigos. Dividir 1900 a 2026 ao meio gastava os primeiros captchas
    // em décadas quase vazias, e com dez nada do último ano chegava.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $faixas = $lotes = [];
    ticketsEmLotesTjba2x($lotes);
    simularCorteTjba2x(300, $faixas);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(),
        ['documento' => '63112970000107', 'max_buscas' => 10]);

    // 270 processos de 2012 em diante: 18 por ano, os últimos da numeração simulada.
    $numeros = array_column($r->raw['data'][0]['processos'], 'processo');
    expect(array_sum($lotes))->toBe(10)
        ->and($faixas[1])->toBe(['2021-12-16', '2026-12-15'])
        ->and($numeros)->toContain(...array_map(fn (int $i) => sprintf('%07d-00.2026.8.05.0001', $i), range(283, 300)));
});

it('respeita o teto da config e deixa a faixa antiga para o botão Completar', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    config(['consultas.providers.tjba_pje.max_buscas_particao' => 2, 'consultas.providers.tjba_pje.buscas_paralelas' => 1]);
    $faixas = $lotes = [];
    ticketsEmLotesTjba2x($lotes);
    simularCorteTjba2x(60, $faixas);
    $fonte = new TjbaPjePrimeiroGrauFonte;
    $provider = app(PjeConsultaPublicaProvider::class);
    $r = $provider->consultar($fonte->slug(), ['documento' => '63112970000107', 'max_buscas' => 9]);

    $bloco = $fonte->normalizar($r->raw, $r->status)[$fonte->chave()];
    expect($r->price)->toBe(0.08)->and($lotes)->toBe([1, 1])
        ->and($faixas[1][1])->toBe('2026-12-15')
        ->and($bloco['total_registros'])->toBe(60)
        ->and($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['periodos_pendentes'])->toHaveCount(1);
    $pendente = $bloco['periodos_pendentes'][0];
    expect($pendente)->toMatchArray(['de' => '1900-01-01', 'motivo' => 'nao_pesquisado']);

    $novo = $provider->consultar($fonte->slug(), ['documento' => '63112970000107', 'max_buscas' => 1, 'periodos' => [$pendente]]);
    $mesclado = $fonte->mesclarComplemento($bloco, $novo->raw, [$pendente]);
    expect($novo->price)->toBe(0.04)->and($mesclado['total_registros'])->toBe(60)
        ->and($mesclado['periodos_pendentes'])->toBe([])
        ->and($mesclado['relacao_limitada'])->toBeFalse();
});

it('preserva a entrega quando uma faixa falha, cobra o ticket dela e pesquisa a irmã', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $faixas = $lotes = [];
    ticketsEmLotesTjba2x($lotes);
    simularCorteTjba2x(60, $faixas, fn ($de, $ate, $ordem) => $ordem === 2 ? Http::response([], 502) : null);
    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '63112970000107']);

    $data = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.12)
        ->and($data['processos'])->toHaveCount(50)->and($data['periodos_pendentes'])->toHaveCount(1)
        ->and($data['periodos_pendentes'][0])->toMatchArray(['ate' => '2026-12-15', 'motivo' => 'falhou'])
        ->and(array_column($data['faixas_pesquisadas'], 'status'))->toBe(['parcial', 'retry', 'completa']);
});

it('dispensa a metade antiga quando a recente completa o total exato da primeira pesquisa', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00', 'America/Sao_Paulo'));
    $faixas = $lotes = [];
    ticketsEmLotesTjba2x($lotes);
    simularCorteTjba2x(40, $faixas, function ($de, $ate, $ordem) {
        if ($ordem === 1) {
            $numeros = array_map(fn ($i) => sprintf('%07d-00.2026.8.05.0001', $i), range(1, 30));

            return Http::response(respostaTjba2x($numeros, 1, 2, 40));
        }

        return $ordem === 2 ? Http::response([], 502) : null;
    });
    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '63112970000107']);

    expect($lotes)->toBe([1, 1])->and($r->price)->toBe(0.08)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(40)
        ->and($r->raw['data'][0]['periodos_pendentes'])->toBe([]);
});

it('interrompe antes de gastar quando o tempo máximo já esgotou', function () {
    config(['consultas.providers.tjba_pje.tempo_max_s' => 0]);
    Http::fake();
    $fonte = new TjbaPjePrimeiroGrauFonte;
    $r = app(PjeConsultaPublicaProvider::class)->consultar($fonte->slug(), ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0)
        ->and($r->raw['data'][0]['periodos_pendentes'][0]['motivo'])->toBe('nao_pesquisado');
    Http::assertNothingSent();
});

it('smoke por data exige autorização e aceita apenas teto positivo', function () {
    $this->artisan('tjba:processos --sistema=pje --cnpj=63112970000107 --max-captchas=3')->assertFailed();
    $this->artisan('tjba:processos --sistema=pje --cnpj=63112970000107 --max-captchas=0 --permitir-paga')->assertFailed();
    Http::assertNothingSent();
});

it('recusa a sonda TJBA por número antes do provider pago sem --permitir-paga', function (string $sistema) {
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldNotReceive('resolver');
    $this->artisan('tjba:processos --sistema='.$sistema.' --processo=8000001-00.2026.8.05.0001')
        ->expectsOutputToContain('--permitir-paga')->assertFailed();
    Http::assertNothingSent();
})->with(['pje', 'eproc', 'projudi']);

it('reserva a busca por advogado à carteira TJBA com nome completo e OAB sem complemento', function (array $params, string $portal) {
    $r = app(PjeConsultaPublicaProvider::class)->consultar('pje-consulta-publica/'.$portal.'/primeiro-grau', $params + [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510',
    ]);
    expect($r->status)->toBe('fatal')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
})->with([
    'sem nome completo' => [['nome_advogado' => 'EXEMPLO'], 'tjba'],
    'inscrição com letra' => [['oab' => 'BA25510A'], 'tjba'],
    'sem OAB' => [['oab' => ''], 'tjba'],
    'fora da carteira' => [['carteira_oab' => false], 'tjba'],
    'outro tribunal' => [[], 'tjdft'],
    'sem orçamento' => [['max_buscas' => 0], 'tjba'],
]);

it('particiona por nomeAdvogado e só devolve os CNJs da OAB exata lida nos polos da ficha', function () {
    $lotes = $consultas = $fichas = [];
    ticketsEmLotesTjba2x($lotes);
    $numero = fn (int $i) => '800000'.$i.'-00.2026.8.05.0001';
    Http::fake(function ($request) use ($numero, &$consultas, &$fichas) {
        $uri = parse_url($request->url());
        if ($uri['path'] === '/v1/captcha/configuracao') {
            return Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']]);
        }
        if ($uri['path'] === '/v1/processos') {
            parse_str($uri['query'], $q);
            expect($uri['query'])->toContain('nomeAdvogado='.rawurlencode('ADVOGADA EXEMPLO DA CONCEIÇÃO'));
            $consultas[] = $q;
            $i = count($consultas);

            return Http::response(respostaTjba2x(array_map($numero, match ($i) {
                1 => [1, 2], 2 => [2, 3, 4], 3 => [1, 5, 6],
            }), mensagens: $i === 1 ? ['Somente os 50 primeiros.'] : []));
        }

        if (! preg_match('~/ficha-800000(\d)-[^/]+/(poloAtivo|poloPassivo)$~', $uri['path'], $m)) {
            throw new RuntimeException('A carteira deve ler somente os polos da ficha.');
        }
        $fichas[] = $m[1];
        $oab = match ($m[1].$m[2]) {
            '1poloAtivo' => 'BA025510', '2poloPassivo' => 'BA 25510',
            '3poloAtivo' => 'BA255100', '4poloAtivo' => 'SP25510',
            '5poloAtivo' => 'BA25510A', '6poloAtivo' => 'BA25510-A',
            default => null,
        };

        return Http::response(['result' => $oab === null ? [] : [[
            'tipo' => 'ADVOGADO', 'nome' => 'ADVOGADA EXEMPLO DA CONCEIÇÃO', 'participante' => 'ADVOGADA EXEMPLO DA CONCEIÇÃO - OAB '.$oab.' - CPF: ...',
        ]]]);
    });

    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO DA CONCEIÇÃO', 'oab' => 'BA25510', 'max_buscas' => 3,
    ]);
    expect($r->status)->toBe('sucesso')->and($lotes)->toBe([1, 2])
        ->and($r->price)->toBe(0.12)->and(array_unique($fichas))->toHaveCount(6);
    $d = $r->raw['data'][0];
    expect(collect($d['processos'])->pluck('processo')->sort()->values()->all())->toBe([$numero(1), $numero(2)])
        ->and(array_column($d['processos'], 'oab_na_ficha'))->toBe([true, true])
        ->and(array_column($d['processos'], 'identidade_confirmada'))->toBe([true, true])
        ->and($d['homonimos_descartados'])->toBe(4)->and($d['fichas_truncadas'])->toBe(0)
        ->and($d['relacao_truncada'])->toBeFalse()->and($d['total_encontrado'])->toBe(2);
    foreach ($consultas as $q) {
        expect($q['nomeAdvogado'])->toBe('ADVOGADA EXEMPLO DA CONCEIÇÃO')
            ->and($q)->not->toHaveKeys(['OAB', 'estadoOAB', 'documento']);
    }
    expect($consultas[0]['dataAutuacaoInicio'])->toBe(now('America/Sao_Paulo')->subYearNoOverflow()->toDateString())
        ->and($consultas[0]['dataAutuacaoFim'])->toBe(now('America/Sao_Paulo')->toDateString())
        ->and($consultas[1]['dataAutuacaoFim'])->toBe(now('America/Sao_Paulo')->toDateString())
        ->and($consultas[2]['dataAutuacaoFim'])->toBeLessThan($consultas[1]['dataAutuacaoInicio']);
});

it('falha ao ler a ficha não confirma a OAB, não conta homônimo e não afirma ausência', function () {
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x(['8000001-00.2026.8.05.0001']))
        ->push([], 503)->push(['result' => []]);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510', 'max_buscas' => 1,
    ]);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.04)
        ->and($r->raw['data'][0])->toMatchArray(['processos' => [], 'homonimos_descartados' => 0, 'fichas_truncadas' => 1]);
});

it('marca o último dia como pendente quando nem um único dia de autuação cabe na busca nominal', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2026-12-20 12:00:00', 'America/Sao_Paulo'));
    $lotes = [];
    ticketsEmLotesTjba2x($lotes);
    Http::fake(function ($request) {
        $uri = parse_url($request->url());
        if ($uri['path'] === '/v1/captcha/configuracao') {
            return Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']]);
        }
        if ($uri['path'] === '/v1/processos') {
            parse_str($uri['query'], $q);
            $numeros = $q['dataAutuacaoFim'] === '2026-12-20'
                ? array_map(fn ($i) => sprintf('%07d-00.2026.8.05.0001', $i), range(1, 50)) : [];

            return Http::response(respostaTjba2x($numeros));
        }

        return Http::response(['result' => [['tipo' => 'ADVOGADO', 'participante' => 'ADVOGADA EXEMPLO - OAB BA25510']]]);
    });

    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510', 'max_buscas' => 40,
    ]);
    $dados = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($dados['processos'])->toHaveCount(50)
        ->and(array_sum($lotes))->toBeLessThan(40)->and($dados['relacao_truncada'])->toBeTrue()
        ->and($dados['periodos_pendentes'])->toHaveCount(1)
        ->and($dados['periodos_pendentes'][0])->toMatchArray([
            'de' => '2026-12-20', 'ate' => '2026-12-20', 'limitada' => true, 'motivo' => 'contado',
        ]);
});

it('não gasta captcha da carteira depois do prazo ou sem orçamento de fichas', function (string $limite) {
    config(['consultas.providers.tjba_pje.'.$limite => 0]);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510', 'max_buscas' => 1,
    ]);
    expect($r->status)->not->toBe('sucesso')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
})->with(['tempo_max_s', 'max_conferencias_ficha']);

it('preserva as confirmações sem contar polo parcial ou ilegível como homônimo', function (array $polo) {
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x(['8000001-00.2026.8.05.0001R1', '8000002-00.2026.8.05.0001']))
        ->push(['result' => [['tipo' => 'ADVOGADO', 'participante' => 'ADVOGADA EXEMPLO - OAB BA25510']]])
        ->push($polo)->push(['result' => []]);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510', 'max_buscas' => 1,
    ]);
    $d = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.04)
        ->and(array_column($d['processos'], 'processo'))->toBe(['8000001-00.2026.8.05.0001'])
        ->and($d)->toMatchArray(['homonimos_descartados' => 0, 'fichas_truncadas' => 1, 'relacao_truncada' => true]);
})->with([
    'erro na origem' => [['status' => 'error', 'result' => []]],
    'só parte da lista' => [['result' => [], 'pageInfo' => ['count' => 1, 'last' => 2]]],
    'advogado sem campo de identificação' => [['result' => [['tipo' => 'ADVOGADO']]]],
]);

it('mantém a consulta gratuita à SAJ e permite número no PJe somente com aceite explícito', function (string $sistema, string $flag) {
    config(['consultas.providers.tjba_saj.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjba_saj_primeiro_grau', 'tjba_pje_primeiro_grau']]);
    $provider = Mockery::mock(App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->once()->andReturn(new App\Services\Consultas\Dto\RespostaProvider('nao_encontrado', 200, []));
    $this->mock(App\Services\Consultas\ProviderResolver::class)->shouldReceive('resolver')->once()->andReturn($provider);
    $this->artisan("tjba:processos --sistema=$sistema --processo=8000001-00.2026.8.05.0001 $flag")->assertSuccessful();
    Http::assertNothingSent();
})->with([['saj', ''], ['pje', '--permitir-paga']]);

it('compara a inscrição inteira da ficha inclusive ponto e complemento separado', function (string $inscricao, string $alvo, string $status) {
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x(['8000001-00.2026.8.05.0001']))
        ->push(['result' => [['tipo' => 'ADVOGADO', 'participante' => 'ADVOGADA EXEMPLO - OAB '.$inscricao.' - CPF: ...']]])
        ->push(['result' => []]);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => $alvo,
    ]);
    expect($r->status)->toBe($status);
})->with([
    ['BA25.510', 'BA25', 'nao_encontrado'],
    ['BA25.510', 'BA25510', 'sucesso'],
    ['BA25510 A', 'BA25510', 'nao_encontrado'],
]);

it('não envia tarefa paga quando já não cabe a primeira verificação do solver', function () {
    config(['services.twocaptcha.intervalo_segundos' => 5]);
    $this->mock(TencentCaptcha::class)->shouldNotReceive('resolverVarios');
    Http::fake(['*/v1/captcha/configuracao' => Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])]);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510', 'tempo_max_s' => 2,
    ]);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
});

it('recupera mais de cem CNJs no segundo grau sem ultrapassar sete buscas da carteira', function () {
    $this->travelTo(Illuminate\Support\Carbon::parse('2026-12-20 12:00:00', 'America/Sao_Paulo'));
    config(['rpa.proxy_isp' => ['ativo' => true, 'host' => 'isp.test', 'porta' => 8080, 'usuario' => 'usuario', 'senha' => 'senha']]);
    $lotes = $acervo = [];
    ticketsEmLotesTjba2x($lotes);
    foreach (range(1, 120) as $i) {
        $acervo[sprintf('%07d-00.2026.8.05.0001', $i)] = now('America/Sao_Paulo')->subDays(3 * $i)->toDateString();
    }
    Http::fake(function ($request) use ($acervo) {
        $uri = parse_url($request->url());
        if ($uri['path'] === '/v1/captcha/configuracao') {
            return Http::response(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']]);
        }
        if ($uri['path'] === '/v1/processos') {
            parse_str($uri['query'], $q);
            $cnjs = array_keys(array_filter($acervo, fn ($d) => $d >= $q['dataAutuacaoInicio'] && $d <= $q['dataAutuacaoFim']));

            return Http::response(respostaTjba2x(array_slice($cnjs, 0, 50)));
        }

        return Http::response(['result' => [['tipo' => 'ADVOGADO', 'participante' => 'ADVOGADA EXEMPLO - OAB BA25510']]]);
    });

    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjeSegundoGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510', 'max_buscas' => 7,
    ]);
    expect($r->status)->toBe('sucesso')->and($lotes)->toBe([1, 2, 4])->and($r->price)->toBe(0.28)
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeFalse()
        ->and(array_unique(array_column($r->raw['data'][0]['processos'], 'processo')))->toHaveCount(120);
});

it('isola a resposta nominal da carteira e não vincula ficha sem identificador válido', function () {
    $relacao = respostaTjba2x(['8000001-00.2026.8.05.0001']);
    $relacao['result'][0]['idProcesso'] = ['invalido'];
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push($relacao)
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(['status' => 'error', 'result' => 'indisponível']);
    $provider = app(PjeConsultaPublicaProvider::class);
    foreach ([1, 2] as $i) {
        $r = $provider->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
            'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510',
        ]);
        expect($r->status)->toBe('retry')->and($r->price)->toBe(0.04)->and($r->paginas)->toBe([])
            ->and(json_encode($r->raw))->not->toContain('ADVOGADA EXEMPLO', 'idProcesso');
    }
    Http::assertSentCount(4);
});

it('confere individualmente recursos R2 e R3 no PJe e conserva apenas um vínculo pelo CNJ base', function () {
    $cnj = '8000001-00.2026.8.05.0001';
    $polo = ['result' => [['tipo' => 'ADVOGADO', 'participante' => 'ADVOGADA EXEMPLO - OAB BA25510']]];
    Http::fakeSequence()
        ->push(['result' => ['provedor' => 'TENCENT', 'chave' => '123456789']])
        ->push(respostaTjba2x([$cnj.'R2', $cnj.'R3', '8000001-00.2026.8.26.0001R2']))
        ->push($polo)->push($polo);
    $r = app(PjeConsultaPublicaProvider::class)->consultar((new TjbaPjePrimeiroGrauFonte)->slug(), [
        'carteira_oab' => true, 'nome_advogado' => 'ADVOGADA EXEMPLO', 'oab' => 'BA25510',
    ]);
    $d = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.04)
        ->and(array_column($d['processos'], 'processo'))->toBe([$cnj])
        ->and($d)->toMatchArray(['homonimos_descartados' => 0, 'fichas_truncadas' => 1, 'relacao_truncada' => true]);
    Http::assertSentCount(4);
});
