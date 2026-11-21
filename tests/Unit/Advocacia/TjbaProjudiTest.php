<?php

use App\Services\Captcha\TencentCaptcha;
use App\Services\Consultas\Fontes\Advocacia\TjbaProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Providers\TjbaProjudiProvider;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['consultas.providers.tjba_projudi.localizar_ficha_api' => false]);
    config(['consultas.providers.tjba_projudi.habilitado' => true, 'consultas.providers.tjba_projudi.max_fichas' => 0,
        'services.twocaptcha.key' => 'teste', 'advocacia.fontes_publicas_liberadas' => ['tjba_projudi_primeiro_grau']]);
    // Sessão e solver pela MESMA saída residencial (16/11/2026): ticket de outro IP derruba a sessão.
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321,
        'usuario' => 'usuario', 'senha' => 'segredo', 'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m']);
    Http::preventStrayRequests();
    $this->mock(TencentCaptcha::class)->shouldReceive('resolver')->andReturn(['ret' => 0, 'appid' => '189907471', 'ticket' => 'teste', 'randstr' => 'teste']);
});

function projudiFormTeste(): string
{
    return '<html><body><form name="busca"><input name="numeroProcesso"><input name="cpfCnpj"><input name="nome"><input name="oab"><input name="estadoOAB"><input name="complementoOAB"><div data-captcha-id="189907471"></div></form></body></html>';
}

it('localiza ficha Projudi pela API e lê eventos sem captcha nem misturar registro recursal', function () {
    config(['consultas.providers.tjba_projudi.localizar_ficha_api' => true]);
    $this->mock(TencentCaptcha::class)->shouldNotReceive('resolver');
    Http::fakeSequence()->push([
        ['numProcessoCnj' => '00112610720248050001', 'sistemaOrigem' => 'PROJUDI', 'id' => '3300000001559606229710'],
        ['numProcessoCnj' => '00112610720248050001', 'sistemaOrigem' => 'PROJUDI', 'id' => '3400000003220240220130'],
        ['numProcessoCnj' => '00112610720248050001', 'sistemaOrigem' => 'PROJUDI', 'id' => '3400000003220240220130'],
    ])->push('<html></html>')->push(projudiFormTeste())->push(projudiFichaTeste());
    $r = app(TjbaProjudiProvider::class)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and(count($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes']))->toBe(3);
    Http::assertSent(fn ($req) => str_contains($req->url(), 'DadosProcesso?numeroProcesso=3220240220130'));
});

it('rejeita localização de outro CNJ antes de abrir ficha ou pagar captcha', function () {
    config(['consultas.providers.tjba_projudi.localizar_ficha_api' => true]);
    $this->mock(TencentCaptcha::class)->shouldNotReceive('resolver');
    Http::fakeSequence()->push([['numProcessoCnj' => '00367753520198050001', 'sistemaOrigem' => 'PROJUDI', 'id' => '3400000003220190827942']]);
    $r = app(TjbaProjudiProvider::class)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
    Http::assertSentCount(1);
});

function projudiListaTeste(int $pagina = 1, string $numero = '0011261-07.2024.8.05.0001', int $total = 2): string
{
    return '<html><body>'.$total.' resultados encontrados - página '.$pagina.' de 2 '
        .'<table id="tbCriteriosBuscaProcessos"><tr><td>CPF/CNPJ:</td><td>29979036000140</td></tr><tr><td>Status do Processo:</td><td>ATIVO</td></tr><tr><td>Segredo de Justiça:</td><td>NÃO</td></tr></table>'
        .'<form id="formEnvia"><input name="cpfCnpj" value="29979036000140"><input name="oab" value=""><input name="estadoOAB" value=""><input name="complementoOAB" value=""></form>'
        .'<a href="/projudi/listagens/DadosProcesso?numeroProcesso=123">'.$numero.'</a></body></html>';
}

function projudiFichaTeste(array $eventos = [3, 2, 1]): string
{
    $html = '<html><body><a href="/projudi/listagens/DadosProcesso?numeroProcesso=123">0011261-07.2024.8.05.0001</a>'
        .'<table><tr><td>Terceiro</td><td><table id="tabelaPartes4"><tr id="tr123"><td></td><td>INSTITUIÇÃO PÚBLICA</td><td>Não disponível</td><td>Não disponível</td></tr></table></td></tr></table>'
        .'<span>Eventos do Processo</span><table>';
    foreach ($eventos as $i) {
        $html .= '<tr><td>'.$i.'</td><td>Evento '.$i.'<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td></td></tr>';
    }

    return $html.'</table></body></html>';
}

it('percorre todas as páginas mantendo documento e sem cobrar captcha por página', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiListaTeste())
        ->push(projudiListaTeste(2, '0033877-73.2024.8.05.0001'));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->mensagem)->toBeNull();
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(2)
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeFalse();
    Http::assertSent(fn ($req) => $req->method() === 'POST' && ($req['pagina'] ?? null) === '2' && $req['cpfCnpj'] === '29979036000140');
    Http::assertNotSent(fn ($req) => str_contains($req->url(), '/acoes/'));
});

it('teto de tempo PARA a paginação e declara o recorte, em vez de matar o job com o captcha pago', function () {
    // 🔴 Medido em 07/11/2026: a EMBASA (`13504675000110`) tem 12.478 processos ativos em 446
    // páginas e a corrida levou ~620 s — o job desta fonte dava 600 s, então o cliente pagava o
    // captcha e não recebia nada. `tempo_max_s = 0` força o corte na 1ª página.
    config(['consultas.providers.tjba_projudi.tempo_max_s' => 0]);
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiListaTeste());
    $f = new TjbaProjudiPrimeiroGrauFonte;
    $r = (new TjbaProjudiProvider)->consultar($f->slug(), ['documento' => '29979036000140', 'somente_relacao' => true]);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($d['processos'])->toHaveCount(1)
        ->and($d['total_encontrado'])->toBe(2)
        ->and($d['relacao_truncada'])->toBeTrue()
        ->and($d['paginas_lidas'])->toBe(1)
        ->and($d['paginas'])->toBe(2);
    // A 2ª página NÃO foi pedida: 3 requisições (acesso público, formulário, página 1).
    Http::assertSentCount(3);

    $bloco = $f->normalizar($r->raw)['tjba_projudi_primeiro_grau'];
    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['relacao_limitada'])->toBeTrue()
        ->and($bloco['mensagem'])->toContain('a origem declara 2 processo(s) ativo(s) e esta leitura trouxe 1 (1 de 2 páginas)')
        ->and($bloco['mensagem'])->toContain('Faltam 1 processo(s), que NÃO são ausência');
});

it('relação completa continua exigindo que a soma feche o total da origem', function () {
    // A guarda antiga (filtro ignorado pela origem) não pode ter sido afrouxada pelo recorte:
    // sem `relacao_truncada` a soma tem de fechar, e aqui a 2ª página some do caminho.
    config(['consultas.providers.tjba_projudi.tempo_max_s' => 700]);
    Http::fakeSequence()->push('público')->push(projudiFormTeste())
        ->push(str_replace('página 1 de 2', 'página 1 de 1', projudiListaTeste()));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('não corresponde ao total');
});

it('rejeita paginação repetida sem devolver carteira parcial', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiListaTeste())->push(projudiListaTeste(2));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '29979036000140']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
});

it('rejeita total alterado entre páginas', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiListaTeste())->push(projudiListaTeste(2, total: 3));
    expect((new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '29979036000140'])->status)->toBe('retry');
});

it('preserva terceiros e todos os eventos com ano completo', function () {
    $p = (new TjbaProjudiProvider)->ficha(projudiFichaTeste(range(112, 1)), '00112610720248050001');
    expect($p['Terceiro'])->toBe('INSTITUIÇÃO PÚBLICA')->and($p['ultimas_movimentacoes'])->toHaveCount(112)
        ->and($p['ultimas_movimentacoes'][0]['data'])->toBe('25/08/2026')
        ->and($p['ultimas_movimentacoes'][0]['movimento'])->toBe('Evento 112 Complemento');
    expect((new TjbaProjudiPrimeiroGrauFonte)->dadosProcessoDe($p)['polos']['Terceiro'])->toBe('INSTITUIÇÃO PÚBLICA');
});

it('rejeita lacuna no meio do histórico', function () {
    expect(fn () => (new TjbaProjudiProvider)->ficha(projudiFichaTeste([3, 1]), '00112610720248050001'))->toThrow(RuntimeException::class, 'sequência');
});

it('pagina busca nominal mantendo filtro e candidatos sem identidade confirmada', function () {
    $nominal = fn ($pagina, $cnj) => str_replace(
        ['<tr><td>CPF/CNPJ:</td><td>29979036000140</td></tr>', 'name="cpfCnpj" value="29979036000140"'],
        ['<tr><td>Nomes-Chave:</td><td>INSTITUIÇÃO PÚBLICA</td></tr>', 'name="nome" value="INSTITUIÇÃO PÚBLICA"><input name="cpfCnpj" value=""'],
        projudiListaTeste($pagina, $cnj)
    );
    Http::fakeSequence()->push('público')->push(projudiFormTeste())
        ->push($nominal(1, '0011261-07.2024.8.05.0001'))->push($nominal(2, '0033877-73.2024.8.05.0001'));
    $fonte = new TjbaProjudiPrimeiroGrauFonte;
    $params = $fonte->params(['nome' => 'INSTITUIÇÃO PÚBLICA']) + ['somente_relacao' => true];
    $r = (new TjbaProjudiProvider)->consultar($fonte->slug(), $params);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(2);
    foreach ($r->raw['data'][0]['processos'] as $p) {
        expect($p['busca_nominal'])->toBeTrue()->and($p['identidade_confirmada'])->toBeFalse();
    }
    expect($fonte->normalizar($r->raw)[$fonte->chave()]['mensagem'])->toContain('homônimos');
    Http::assertSent(fn ($req) => ($req['pagina'] ?? '') === '2' && $req['nome'] === 'INSTITUIÇÃO PÚBLICA');
});

it('não aceita busca nominal com critérios de outro nome', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiListaTeste());
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['nome_parte' => 'INSTITUIÇÃO PÚBLICA']);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
});

it('abre retorno direto por número mesmo com limite zero de fichas', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiFichaTeste());
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['fichas_truncadas'])->toBe(0);
});

it('rejeita ficha de outro processo', function () {
    expect(fn () => (new TjbaProjudiProvider)->ficha(projudiFichaTeste(), '00338777320248050001'))->toThrow(RuntimeException::class, 'CNJ');
});

it('completa ficha pública pelo endereço oficial sem captcha e recusa outros hosts', function () {
    $this->mock(TencentCaptcha::class)->shouldNotReceive('resolver');
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiFichaTeste());
    $url = 'https://projudi.tjba.jus.br/projudi/listagens/DadosProcesso?numeroProcesso=123';
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001', 'ficha_url' => $url]);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and((new TjbaProjudiPrimeiroGrauFonte)->enderecoDaFicha(['ficha_url' => $url]))->toBe($url)
        ->and((new TjbaProjudiPrimeiroGrauFonte)->enderecoDaFicha(['ficha_url' => 'https://outro.local/']))->toBeNull();
    Http::assertSentCount(3);
});

it('rejeita critério público divergente apesar de campo oculto correto', function () {
    $html = str_replace('<td>29979036000140</td>', '<td>11111111000191</td>', projudiListaTeste());
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push($html);
    expect((new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '29979036000140'])->status)->toBe('retry');
});

it('normalizador não oferece compra de páginas já coletadas e distingue fichas abertas', function () {
    $f = new TjbaProjudiPrimeiroGrauFonte;
    $raw = ['data' => [['processos' => [['processo' => '0011261-07.2024.8.05.0001']], 'total_encontrado' => 1, 'paginas' => 21, 'pagina_atual' => 1, 'fichas_truncadas' => 1]]];
    $out = $f->normalizar($raw)[$f->chave()];
    expect($out['tem_mais_paginas'])->toBeFalse()->and($out['total_detalhados'])->toBe(0)
        ->and($f->normalizar([], 'retry'))->toBe([]);
});

it('oferece pesquisa nominal e mantém grau recursal fora da descoberta', function () {
    $f = new TjbaProjudiPrimeiroGrauFonte;
    expect($f->grausAtendidos())->toBe([1])->and($f->tetoDaRelacao())->toBeNull()
        ->and($f->aplicavelPara(['nome' => 'NOME COMPLETO']))->toBeTrue()
        ->and($f->aplicavelPara(['oab' => 'BA60205']))->toBeTrue();
    expect((new TjbaProjudiProvider)->consultar('tjba-projudi/segundo-grau', ['oab' => 'BA60205'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('roteia Projudi explicitamente e oferece os dois outros acervos atuais sem SAJ histórico', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true,
        'consultas.providers.eproc.portais.tjba.primeiro-grau' => ['habilitado' => true, 'url' => 'https://eproc1g.tjba.jus.br', 'app' => 'eproc'],
        'advocacia.fontes_publicas_liberadas' => ['tjba_projudi_primeiro_grau', 'tjba_eproc_primeiro_grau', 'tjba_pje_primeiro_grau', 'tjba_saj_primeiro_grau']]);
    $e = new App\Services\Consultas\Fontes\Advocacia\TjbaEprocPrimeiroGrauFonte;
    $p = new App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte;
    $j = new TjbaProjudiPrimeiroGrauFonte;
    $router = new App\Services\Monitoramento\TribunalRouter(new App\Services\Consultas\FonteRegistry([$e, $p, $j, new App\Services\Consultas\Fontes\Advocacia\TjbaSajPrimeiroGrauFonte]));
    expect($router->resolver('00112610720248050001', 1, 'projudi')->chave())->toBe($j->chave())
        ->and(array_map(fn ($f) => $f->chave(), $router->outrosSistemas($e, '00112610720248050001', 1)))->toBe([$p->chave(), $j->chave()]);
    app()->instance(App\Services\Monitoramento\TribunalRouter::class, $router);
    $processo = new App\Models\Processo(['numero_cnj' => '00112610720248050001', 'grau' => 1, 'tribunal' => '8.05', 'user_id' => 1, 'extras' => ['sistema_origem' => 'projudi']]);
    expect($processo->chaveDeVarredura())->toEndWith('|projudi');
});

it('procura PJe de ambos os graus quando a Militância não informa grau sem repetir a fonte usada', function () {
    config(['consultas.providers.tjba_pje.habilitado' => true,
        'advocacia.fontes_publicas_liberadas' => ['tjba_pje_primeiro_grau', 'tjba_pje_segundo_grau', 'tjba_projudi_primeiro_grau']]);
    $p1 = new App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte;
    $p2 = new App\Services\Consultas\Fontes\Advocacia\TjbaPjeSegundoGrauFonte;
    $j = new TjbaProjudiPrimeiroGrauFonte;
    $router = new App\Services\Monitoramento\TribunalRouter(new App\Services\Consultas\FonteRegistry([$p1, $p2, $j]));
    expect(array_map(fn ($f) => $f->chave(), $router->outrosSistemas($p1, '00112610720248050001')))
        ->toBe([$p2->chave(), $j->chave()])
        ->and(array_map(fn ($f) => $f->chave(), $router->outrosSistemas($p1, '00112610720248050001', 1)))
        ->toBe([$j->chave()]);
});

it('lê observação pública embutida como teor sem alterar a descrição do evento', function () {
    $html = str_replace('<td>Evento 3<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td></td>',
        '<td>Evento 3<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td><a href="javascript: mostra(\'obs123\')">Mostrar</a></td>', projudiFichaTeste());
    $html = str_replace('</body>', '<span id="obs123"><div>Intime-se o INSS.<br>Prazo de 10 dias.</div></span></body>', $html);
    $ficha = (new TjbaProjudiProvider)->ficha($html, '00112610720248050001');
    $mov = $ficha['ultimas_movimentacoes'][0];
    expect($mov['movimento'])->toBe('Evento 3 Complemento')->and($mov['teor'])->toBe('Intime-se o INSS. Prazo de 10 dias.');
    $normalizada = (new TjbaProjudiPrimeiroGrauFonte)->movimentacoesDe($ficha);
    expect($normalizada[0]['texto'])->toBe('Evento 3 Complemento')->and($normalizada[0]['teor'])->toBe($mov['teor']);
    $semBloco = str_replace('id="obs123"', 'id="outro"', $html);
    expect(fn () => (new TjbaProjudiProvider)->ficha($semBloco, '00112610720248050001'))->toThrow(RuntimeException::class);
});

it('lê documento HTML oferecido no evento e rejeita texto de outro processo sem perder eventos', function (string $cnj, string $estado) {
    config(['consultas.providers.tjba_projudi.documentos_html' => true]);
    $html = str_replace('<td>Evento 3<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td></td>',
        '<td>Evento 3<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td><a href="javascript: mostra(\'sub123\')">Arquivos</a></td>', projudiFichaTeste());
    $html = str_replace('</body>', '<span id="sub123"><a href="/projudi/listagens/DownloadArquivo?arquivo=987">online.html</a></span></body>', $html);
    Http::fakeSequence()->push('<html></html>')->push(projudiFormTeste())->push($html)
        ->push('<html><body>Processo Nº: '.$cnj.' Decisão pública: intime-se.</body></html>');
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001',
        'ficha_url' => 'https://projudi.tjba.jus.br/projudi/listagens/DadosProcesso?numeroProcesso=123']);
    $p = $r->raw['data'][0]['processos'][0];
    expect($r->status)->toBe('sucesso')->and(count($p['ultimas_movimentacoes']))->toBe(3)
        ->and($p['documentos_publicos'][0]['estado'])->toBe($estado)
        ->and($p['documentos_publicos_pendentes'])->toBe($estado === 'lido' ? 0 : 1);
    if ($estado === 'lido') {
        expect($p['ultimas_movimentacoes'][0]['teor'])->toContain('Decisão pública: intime-se.');
    } else {
        expect($p['ultimas_movimentacoes'][0])->not->toHaveKey('teor');
    }
    Http::assertSentCount(4);
})->with([['0011261-07.2024.8.05.0001', 'lido'], ['0036775-35.2019.8.05.0001', 'pendente']]);

it('lê ata PDF real oferecida na ficha pública pelo conector final', function () {
    config(['consultas.providers.tjba_projudi.documentos_html' => true]);
    $html = str_replace('<td>Evento 3<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td></td>',
        '<td>Evento 3<br>Complemento</td><td>25/08/26</td><td>SISTEMA CNJ</td><td><a href="javascript: mostra(\'sub123\')">Arquivos</a></td>', projudiFichaTeste());
    $html = str_replace('</body>', '<span id="sub123"><a href="/projudi/listagens/DownloadArquivo?arquivo=161063680">ata.pdf</a></span></body>', $html);
    Http::fakeSequence()->push('<html></html>')->push(projudiFormTeste())->push($html)
        ->push(file_get_contents(getenv('TJBA_SMOKE_ATA_PDF_FILE')));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001',
        'ficha_url' => 'https://projudi.tjba.jus.br/projudi/listagens/DadosProcesso?numeroProcesso=123']);
    $p = $r->raw['data'][0]['processos'][0];
    expect($r->status)->toBe('sucesso')->and($p['documentos_publicos'][0]['estado'])->toBe('lido')
        ->and($p['documentos_publicos_pendentes'])->toBe(0)
        ->and($p['ultimas_movimentacoes'][0]['teor'])->toContain('0011261-07.2024.8.05.0001');
})->skip(! getenv('TJBA_SMOKE_ATA_PDF_FILE'), 'Ata real privada fornecida somente na homologação.');

it('aceita ficha contígua que começa acima de 1 e declara o recorte da origem', function () {
    // Medido em 06/11/2026 no `0241834-44.2024.8.05.0001`: 130 eventos CONTÍNUOS do 14 ao 143,
    // zero linhas com sequencial 1..13 e nenhuma paginação a seguir. A origem não publica os 13
    // primeiros; descartar a ficha jogava fora um positivo íntegro.
    $p = (new TjbaProjudiProvider)->ficha(projudiFichaTeste(range(143, 14)), '00112610720248050001');
    expect($p['ultimas_movimentacoes'])->toHaveCount(130)
        ->and($p['ultimas_movimentacoes'][0]['evento'])->toBe(143)
        ->and($p['eventos_nao_publicados'])->toBe(['de' => 1, 'ate' => 13])
        ->and($p['janela_movimentacoes'])->toBe('eventos_publicos_parciais')
        ->and($p['eventos_janela'])->toBe(['menor' => 14, 'maior' => 143, 'visiveis' => 130])
        ->and($p['movimentacoes_nao_servidas'])->toBeFalse();
    // 🔴 Sem `total` de propósito: a frase do horizonte que ele liga afirma "o tribunal só os
    // entrega mediante login", verdade no eproc e falsa aqui — o Projudi simplesmente não publica.
    expect($p['eventos_janela'])->not->toHaveKey('total');
});

it('não declara recorte em ficha que começa no evento 1', function () {
    $p = (new TjbaProjudiProvider)->ficha(projudiFichaTeste(range(112, 1)), '00112610720248050001');
    expect($p['ultimas_movimentacoes'])->toHaveCount(112)
        ->and($p)->not->toHaveKey('eventos_nao_publicados')
        ->and($p)->not->toHaveKey('janela_movimentacoes')
        ->and($p)->not->toHaveKey('eventos_janela');
});

it('rejeita lacuna no meio mesmo quando a ficha começa acima de 1', function () {
    expect(fn () => (new TjbaProjudiProvider)->ficha(projudiFichaTeste([20, 18, 17]), '00112610720248050001'))
        ->toThrow(RuntimeException::class, 'sequência');
});

it('persiste e declara o recorte pelo caminho vendido da fonte', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiFichaTeste(range(143, 14)));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['processo' => '00112610720248050001']);
    $fonte = new TjbaProjudiPrimeiroGrauFonte;
    $registro = $r->raw['data'][0]['processos'][0];
    expect($r->status)->toBe('sucesso')
        ->and($registro['eventos_nao_publicados'])->toBe(['de' => 1, 'ate' => 13])
        ->and($fonte->dadosProcessoDe($registro)['extras']['eventos_nao_publicados'])->toBe(['de' => 1, 'ate' => 13])
        ->and($fonte->dadosProcessoDe($registro)['extras']['janela_movimentacoes'])->toBe('eventos_publicos_parciais');
    expect($fonte->normalizar($r->raw)[$fonte->chave()]['mensagem'])->toContain('não publica os eventos 1 a 13');
});

/*
 * 16/11/2026 — as 30 falhas da busca nacional (#1128–#1130) eram duas coisas, medidas na origem com o
 * CNPJ da casa (docs/provedores/tjba/smokes.md): o vazio da origem não traz a linha "N resultados
 * encontrados" (o parser lançava "Contagem pública ausente"), e o ticket resolvido pelo 2Captcha
 * noutro IP fazia a origem encerrar a sessão ("A sessão expirou").
 */
function projudiVazioTeste(string $documento = '63112970000107'): string
{
    $html = file_get_contents(base_path('tests/Fixtures/TjbaProjudi/relacao-vazia-cnpj.html'));

    return str_replace('<td>63112970000107</td>', '<td>'.$documento.'</td>', $html);
}

it('vazio da origem, com os critérios conferidos, é nada consta — não retry', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiVazioTeste());
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->mensagem)->toBeNull()
        ->and($r->status)->toBe('nao_encontrado')
        ->and($r->price)->toBe(0.04)
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(0)
        ->and($r->raw['data'][0]['processos'])->toBe([]);
});

it('vazio com critério de outro documento não vira nada consta', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiVazioTeste('00000000000191'));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('Critérios públicos');
});

it('página sem critérios nem contagem segue retry', function () {
    $semCriterios = preg_replace('~<table id="tbCriteriosBuscaProcessos".*?</table>~s', '', projudiVazioTeste());
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push($semCriterios);
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('Contagem pública ausente');
});

it('sessão encerrada pela origem depois do captcha diz o motivo no retry', function () {
    Http::fakeSequence()->push('público')->push(projudiFormTeste())
        ->push(file_get_contents(base_path('tests/Fixtures/TjbaProjudi/sessao-expirada.html')));
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('encerrou a sessão')->and($r->price)->toBe(0.04);
});

it('o captcha é resolvido pela mesma saída residencial pegajosa da consulta', function () {
    $this->mock(TencentCaptcha::class)->shouldReceive('resolver')->once()
        ->with('189907471', 'https://projudi.tjba.jus.br/projudi/buscas/ProcessosParte',
            Mockery::on(fn ($p) => is_array($p) && $p['host'] === 'geo.iproyal.com' && $p['porta'] === 12321
                && str_contains($p['senha'], 'session-')))
        ->andReturn(['ret' => 0, 'appid' => '189907471', 'ticket' => 'teste', 'randstr' => 'teste']);
    Http::fakeSequence()->push('público')->push(projudiFormTeste())->push(projudiVazioTeste());

    expect((new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '63112970000107'])->status)
        ->toBe('nao_encontrado');
});

it('sem saída residencial não compra captcha nem toca a origem, e a fonte não fica pronta', function () {
    config()->set('rpa.proxy_residencial.ativo', false);
    $this->mock(TencentCaptcha::class)->shouldNotReceive('resolver');
    Http::fake();
    $r = (new TjbaProjudiProvider)->consultar('tjba-projudi/primeiro-grau', ['documento' => '63112970000107']);

    expect($r->status)->toBe('fatal')->and($r->price)->toBe(0.0)
        ->and((new TjbaProjudiPrimeiroGrauFonte)->pronta())->toBeFalse();
    Http::assertNothingSent();
});
