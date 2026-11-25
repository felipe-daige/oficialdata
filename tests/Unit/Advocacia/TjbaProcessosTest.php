<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjbaEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaSajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjbaSajSegundoGrauFonte;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Consultas\Providers\TjbaSajProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['consultas.providers.tjba_saj.habilitado' => true,
        'consultas.providers.eproc.portais.tjba.primeiro-grau' => ['habilitado' => true,
            'url' => 'https://eproc1g.tjba.jus.br', 'app' => 'eproc', 'busca_nome' => true],
        'consultas.providers.eproc.pausa_ms' => 0, 'consultas.providers.eproc.max_fichas' => 1,
        'advocacia.fontes_publicas_liberadas' => ['tjba_eproc_primeiro_grau', 'tjba_saj_primeiro_grau', 'tjba_saj_segundo_grau']]);
    Http::preventStrayRequests();
});

// Estrutura observada na API real; partes e IDs sanitizados, sem depender do CPF de terceiros.
function tjbaListaTeste(): array
{
    return array_map(fn ($s) => ['id' => $s.'123', 'numProcessoCnj' => '03078646220178050080',
        'sistemaOrigem' => $s, 'classe' => 'Classe pública', 'assunto' => 'Assunto',
        'distribuicao' => 'Vara pública', 'descComarca' => 'FEIRA DE SANTANA', 'dataDistribuicao' => '09/10/2017',
        'valorCausa' => 0.0, 'partes' => [['nomeParte' => 'PESSOA EXEMPLO', 'tipoParte' => 'AUTOR', 'nomeAdvogado' => 'ADVOGADO EXEMPLO']],
        'nivelSigilo' => 0, 'segredoJustica' => 'N'], ['SAJPG', 'SAJSG', 'PJE1G']);
}

it('SAJ separa sistemas e graus, mantém identidade da origem e traduz partes e datas BR', function () {
    Http::fakeSequence()->push(tjbaListaTeste())->push(['partes' => tjbaListaTeste()[0]['partes'],
        'movimentacoes' => [['dataMovimento' => '09/10/2017', 'descricao' => 'Distribuição'],
            ['dataMovimento' => '24/04/2020', 'descricao' => 'Movimento legado']]]);
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['processo' => '0307864-62.2017.8.05.0080']);
    $p = $r->raw['data'][0]['processos'];
    $fonte = new TjbaSajPrimeiroGrauFonte;
    expect($r->status)->toBe('sucesso')->and($p)->toHaveCount(1)
        ->and($p[0]['codigo'])->toBe('SAJPG123')->and($p[0]['acervo_historico'])->toBeTrue()
        ->and($p[0]['partes'][0]['nome'])->toBe('PESSOA EXEMPLO')
        ->and($fonte->movimentacoesDe($p[0])[0]['data'])->toBe('2020-04-24')
        ->and($r->paginas)->toHaveCount(2)->and($r->paginas[0]['formato'])->toBe('json');
    expect($fonte->normalizar($r->raw)['tjba_saj_primeiro_grau']['mensagem'])->toContain('Acervo histórico');
    Http::assertSentCount(2);
});

it('SAJ segundo grau só abre os detalhes SAJSG', function () {
    Http::fakeSequence()->push(tjbaListaTeste())->push(['partes' => [], 'movimentacoes' => []]);
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/segundo-grau', ['nome_parte' => 'PESSOA EXEMPLO']);
    expect($r->raw['data'][0]['processos'][0]['grau'])->toBe(2)
        ->and($r->raw['data'][0]['processos'][0]['identidade_confirmada'])->toBeFalse();
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/SAJSG123/detalhes'));
});

it('SAJ 204 é vazio, falha de transporte ou envelope não são nada consta', function ($http, $body, $status) {
    Http::fake(['*' => Http::response($body, $http)]);
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['documento' => '01234567890']);
    expect($r->status)->toBe($status);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), '/cpfCnpj/01234567890'));
})->with([[204, '', 'nao_encontrado'], [503, '', 'retry'], [200, ['erro' => 'outro formato'], 'retry'], [200, [['id' => 'incompleto']], 'retry']]);

it('SAJ com relação só de outro sistema devolve INDETERMINADO, nunca nada consta', function () {
    // 🔴 Medido ao vivo em 06/11/2026: o MESMO CNPJ devolveu 4 processos e, minutos depois,
    // `nao_encontrado`. Dois caminhos chegavam ao mesmo veredito "Negativa / nada consta": o 204,
    // em que a ORIGEM declara vazio, e o 200 cuja relação esvazia no filtro `sistemaOrigem`. O
    // segundo afirma ausência de processo sobre uma resposta em que o tribunal LISTOU o documento
    // — só que em outro sistema dele. É o mesmo defeito que `documento_nao_indexado` já barra.
    $lista = array_values(array_filter(tjbaListaTeste(), fn ($r) => $r['sistemaOrigem'] !== 'SAJPG'));
    Http::fake(['*' => Http::response($lista, 200)]);

    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['documento' => '01234567890']);
    $bloco = (new TjbaSajPrimeiroGrauFonte)->normalizar($r->raw)['tjba_saj_primeiro_grau'];

    expect($r->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(0)
        ->and($bloco['mensagem'])->toContain('outro sistema');
});

it('SAJ positivo DECLARA quantas linhas da mesma relação ficaram fora deste acervo', function () {
    // 🔴 Medido em 2026-11-07: `cpfCnpj/{doc}` é o MESMO path nos dois graus — uma resposta da
    // origem carrega SAJPG e SAJSG, e cada fonte descarta as linhas da outra. O CNPJ de controle
    // devolveu 24 no 1º grau e 3 no 2º, da mesma relação. Antes disso o número descartado só
    // aparecia quando a lista filtrada ficava VAZIA; com lista cheia ele era perdido em silêncio e
    // o recorte passava por acervo inteiro.
    Http::fakeSequence()->push(tjbaListaTeste())->push(['partes' => [], 'movimentacoes' => []]);

    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['documento' => '01234567890']);
    $bloco = (new TjbaSajPrimeiroGrauFonte)->normalizar($r->raw)['tjba_saj_primeiro_grau'];

    // Dos três registros da relação (SAJPG, SAJSG, PJE1G) só o SAJPG é desta fonte.
    expect($r->raw['data'][0]['relacao_outro_sistema'])->toBe(2)
        ->and($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['relacao_outro_sistema'])->toBe(2)
        ->and($bloco['mensagem'])->toContain('ainda 2 processo(s) deste documento fora do acervo desta fonte');
});

it('SAJ sem sobra na relação não inventa aviso de outro acervo', function () {
    $lista = array_values(array_filter(tjbaListaTeste(), fn ($r) => $r['sistemaOrigem'] === 'SAJPG'));
    Http::fakeSequence()->push($lista)->push(['partes' => [], 'movimentacoes' => []]);

    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['documento' => '01234567890']);
    $bloco = (new TjbaSajPrimeiroGrauFonte)->normalizar($r->raw)['tjba_saj_primeiro_grau'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['relacao_outro_sistema'])->toBe(0)
        ->and($bloco['mensagem'])->not->toContain('fora do acervo desta fonte');
});

it('SAJ 204 continua sendo Negativa de verdade — a origem é quem declara o vazio', function () {
    Http::fake(['*' => Http::response('', 204)]);

    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['documento' => '01234567890']);
    $bloco = (new TjbaSajPrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjba_saj_primeiro_grau'];

    expect($bloco['status'])->toBe('Negativa')->and($bloco['nada_consta'])->toBeTrue();
});

it('SAJ preserva a UF depois do número da OAB e escapa o nome na URL', function ($params, $suffix) {
    Http::fake(['*' => Http::response('', 204)]);
    app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', $params);
    Http::assertSent(fn ($req) => str_ends_with($req->url(), $suffix));
})->with([[['oab' => 'BA040895'], '/numOab/40895BA'], [['nome_parte' => 'MARIA DA SILVA'], '/nomeParte/MARIA%20DA%20SILVA']]);

it('SAJ recusa filtros inválidos antes do HTTP', function ($params) {
    Http::fake();
    expect(app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', $params)->status)->toBe('fatal');
    Http::assertNothingSent();
})->with([[['processo' => '123']], [['documento' => 'abc']], [['nome_parte' => 'MARIA']], [['oab' => '123']]]);

it('SAJ ficha inválida por número exige retry, sem declarar zero eventos', function () {
    Http::fakeSequence()->push(tjbaListaTeste())->push('', 502);
    expect(app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['processo' => '03078646220178050080'])->status)->toBe('retry');
});

it('SAJ não consulta detalhes protegidos e não usa CNJ diferente do solicitado', function ($sigilo, $numero, $status) {
    $lista = tjbaListaTeste();
    $lista[0]['segredoJustica'] = $sigilo;
    $lista[0]['numProcessoCnj'] = $numero;
    Http::fakeSequence()->push($lista);
    expect(app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['processo' => '03078646220178050080'])->status)->toBe($status);
    Http::assertSentCount(1);
})->with([['S', '03078646220178050080', 'indeterminado'], ['N', '00001331920108050247', 'retry']]);

it('SAJ limita a abertura de fichas e marca a relação cortada', function () {
    config(['consultas.providers.tjba_saj.max_processos' => 1]);
    $lista = tjbaListaTeste();
    $lista[] = $lista[0] + [];
    Http::fakeSequence()->push($lista);
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['nome_parte' => 'PESSOA EXEMPLO', 'somente_relacao' => true]);
    expect($r->raw['data'][0]['relacao_truncada'])->toBeTrue()
        ->and($r->raw['data'][0]['fichas_truncadas'])->toBe(1)
        ->and($r->raw['data'][0]['processos'][0]['movimentacoes_nao_servidas'])->toBeTrue();
    Http::assertSentCount(1);
});

function tjbaEprocNomeProvider(int $vezes = 1): EprocProvider
{
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverImagem')->times($vezes)->andReturn('abc12');

    return new EprocProvider(solver: $solver);
}

it('eproc nome seleciona pessoa, marca hipótese e mantém limite de fichas', function () {
    Http::fakeSequence()->push('<div id="divInfraCaptcha"><img src="data:image/png;base64,YWJj"></div>')
        ->push('<table><a href="externo_controlador.php?acao=processo_consulta_nome_parte_publica&amp;id_pessoa=123">MARIA EXEMPLO</a></table>')
        ->push('<dd id="txtNumProcesso">5000001-03.2025.8.05.0229</dd><dd id="txtClasse">Procedimento</dd>');
    $r = tjbaEprocNomeProvider()->consultar('eproc/tjba/primeiro-grau', ['nome_parte' => 'MARIA EXEMPLO']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'][0]['identidade_confirmada'])->toBeFalse();
    Http::assertSent(fn ($req) => $req->method() === 'POST' && $req['txtStrParte'] === 'MARIA EXEMPLO' && $req['txtInfraCaptcha'] === 'abc12');
    Http::assertSentCount(3);
});

it('eproc nome não escolhe um homônimo ao acaso nem paga captcha em porta não homologada', function () {
    config(['consultas.providers.eproc.max_pessoas_nome' => 1]);
    Http::fakeSequence()->push('<div id="divInfraCaptcha"><img src="data:image/png;base64,YWJj"></div>')
        ->push('<a href="externo_controlador.php?acao=processo_consulta_nome_parte_publica&amp;id_pessoa=1">MARIA EXEMPLO</a><a href="externo_controlador.php?acao=processo_consulta_nome_parte_publica&amp;id_pessoa=2">MARIA EXEMPLO</a>');
    expect(tjbaEprocNomeProvider()->consultar('eproc/tjba/primeiro-grau', ['nome_parte' => 'MARIA EXEMPLO'])->status)->toBe('retry');
    Http::assertSentCount(2);
    config(['consultas.providers.eproc.portais.tjba.primeiro-grau.busca_nome' => false]);
    Http::fake();
    expect(tjbaEprocNomeProvider(0)->consultar('eproc/tjba/primeiro-grau', ['nome_parte' => 'MARIA EXEMPLO'])->status)->toBe('retry');
    Http::assertNothingSent();
});

it('as fontes passam nome como eixo separado e documento vence nome', function () {
    foreach ([new TjbaEprocPrimeiroGrauFonte, new TjbaSajPrimeiroGrauFonte] as $fonte) {
        expect($fonte->params(['nome' => 'MARIA EXEMPLO'])['nome_parte'])->toBe('MARIA EXEMPLO')
            ->and($fonte->aplicavelPara(['nome' => 'MARIA EXEMPLO']))->toBeTrue()
            ->and($fonte->params(['documento' => '29979036000140', 'nome' => 'INSS']))->not->toHaveKey('nome_parte');
    }
});

it('o roteador não vende SAJ histórico como monitoramento ou vigilância de novos processos', function () {
    $historico = new TribunalRouter(new FonteRegistry([new TjbaSajPrimeiroGrauFonte, new TjbaSajSegundoGrauFonte]));
    expect($historico->motivoNaoCobre('03078646220178050080'))->toContain('histórico legado')
        ->and($historico->coberturaDetalhada())->toBe([])->and($historico->fontesPorDocumento())->toBe([])
        ->and($historico->cobreDestino('8.05', 2))->toBeFalse();
    $router = new TribunalRouter(new FonteRegistry([new TjbaEprocPrimeiroGrauFonte, new TjbaSajPrimeiroGrauFonte, new TjbaSajSegundoGrauFonte]));
    expect($router->resolver('50000010320258050229'))->toBeInstanceOf(TjbaEprocPrimeiroGrauFonte::class)
        ->and($router->coberturaDetalhada()[0]['graus'])->toBe([1])
        ->and($router->cobreDestino('8.05', 1))->toBeTrue()
        ->and($router->cobreDestino('8.05', 2))->toBeFalse()
        ->and($router->outroSistema(new TjbaEprocPrimeiroGrauFonte, '03078646220178050080'))->toBeNull();
});

it('histórico SAJ não sobrescreve o acervo operacional nem dispara notificações', function () {
    \Illuminate\Support\Facades\DB::shouldReceive('transaction')->never();
    $resumo = app(\App\Services\Consultas\Persistencia\PersistenciaProcessos::class)->gravar(
        new TjbaSajPrimeiroGrauFonte,
        ['data' => [['processos' => [['processo' => '03078646220178050080']]]]], 1,
    );
    expect($resumo['processos'])->toBe(0)->and($resumo['notificadas'])->toBe(0);
});

it('as três fontes aparecem no resultado e usam a marca correta do TJBA', function () {
    $chaves = ['tjba_eproc_primeiro_grau', 'tjba_saj_primeiro_grau', 'tjba_saj_segundo_grau'];
    $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
    expect($presenter->esperadasDoPlano($chaves))->toBe($chaves);
    foreach ($chaves as $chave) {
        expect(config('orgaos.por_fonte.'.$chave))->toBe('tjba')
            ->and($presenter->ehPesquisaProcessual($chave))->toBeTrue();
    }
});

// 🔴 Medido em 06/11/2026: a ficha da SAJ (`{id}/detalhes`) publica, por parte, `cpfCnpj`, `rg`,
// `nomeMae`, `endereco`, `cep`, `bairro`, `cidade` e `uf`. Era o documento que faltava para
// homologar o eixo por documento — e o parser o descartava. Decisão do Felipe em 06/11: conservar
// SOMENTE o `cpfCnpj`, sob a mesma regra de mascaramento das outras fontes.
function tjbaFichaComDocumentosTeste(): array
{
    return ['movimentacoes' => [['dataMovimento' => '09/10/2017', 'descricao' => 'Distribuição']],
        'partes' => [
            ['nomeParte' => 'EMPRESA EXEMPLO LTDA', 'tipoParte' => 'AUTOR', 'nomeAdvogado' => 'ADVOGADO EXEMPLO',
                'cpfCnpj' => '63.112.970/0001-07', 'rg' => '1234567', 'nomeMae' => 'MAE EXEMPLO',
                'endereco' => 'RUA EXEMPLO, 100', 'cep' => '79000000', 'bairro' => 'CENTRO',
                'cidade' => 'CAMPO GRANDE', 'uf' => 'MS'],
            ['nomeParte' => 'PESSOA EXEMPLO', 'tipoParte' => 'RÉU', 'nomeAdvogado' => '',
                'cpfCnpj' => '012.345.678-90', 'rg' => '7654321', 'nomeMae' => 'OUTRA MAE',
                'endereco' => 'RUA OUTRA, 200', 'cep' => '40000000', 'cidade' => 'SALVADOR', 'uf' => 'BA'],
        ]];
}

it('SAJ conserva o documento da parte que a origem publica, com CPF mascarado', function () {
    Http::fakeSequence()->push(tjbaListaTeste())->push(tjbaFichaComDocumentosTeste());
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['processo' => '0307864-62.2017.8.05.0080']);
    $p = $r->raw['data'][0]['processos'][0];
    expect($r->status)->toBe('sucesso')->and($p['partes_documentos'])->toHaveCount(2);

    // CNPJ sai INTEIRO: é o que deixa `ConferenciaParteDistribuicao` dizer "confirmado".
    expect($p['partes_documentos'][0])->toMatchArray(['nome' => 'EMPRESA EXEMPLO LTDA', 'polo' => 'AUTOR',
        'documento' => '63112970000107', 'prefixo' => '631'])
        ->and($p['partes_documentos'][0]['advogados'])->toBe(['ADVOGADO EXEMPLO']);

    // CPF de pessoa física sai MASCARADO, como no TJMT — com o prefixo que serve ao homônimo.
    expect($p['partes_documentos'][1])->toMatchArray(['nome' => 'PESSOA EXEMPLO', 'polo' => 'RÉU',
        'documento_mascarado' => '***.345.678-**', 'prefixo' => '012'])
        ->and($p['partes_documentos'][1])->not->toHaveKey('documento')
        ->and($p['partes_documentos'][1]['advogados'])->toBe([]);
});

it('SAJ nunca carrega RG, nome da mãe nem endereço da parte', function () {
    Http::fakeSequence()->push(tjbaListaTeste())->push(tjbaFichaComDocumentosTeste());
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['processo' => '0307864-62.2017.8.05.0080']);
    $registro = json_encode($r->raw['data'][0]['processos'][0], JSON_UNESCAPED_UNICODE);
    foreach (['1234567', '7654321', 'MAE EXEMPLO', 'OUTRA MAE', 'RUA EXEMPLO', 'RUA OUTRA', '79000000', '40000000'] as $vazamento) {
        expect($registro)->not->toContain($vazamento);
    }
    // E o que o cliente persiste é o registro, não a evidência: a prova crua pode ter o campo.
    $fonte = new TjbaSajPrimeiroGrauFonte;
    $extras = $fonte->dadosProcessoDe($r->raw['data'][0]['processos'][0])['extras'];
    expect($extras['partes_documentos'])->toHaveCount(2)
        ->and(json_encode($extras, JSON_UNESCAPED_UNICODE))->not->toContain('MAE EXEMPLO');
});

it('SAJ traz documento da parte já na RELAÇÃO, sem abrir ficha', function () {
    // 🔴 Medido em 06/11/2026: o item da relação traz `partes[]` com o MESMO conjunto de campos da
    // ficha, `cpfCnpj` incluído. Logo a conferência de homônimo não custa chamada extra — e a
    // relação por OAB de 133 processos chega com documento em todas as linhas.
    $lista = tjbaListaTeste();
    $lista[0]['partes'] = tjbaFichaComDocumentosTeste()['partes'];
    Http::fakeSequence()->push($lista);
    $r = app(TjbaSajProvider::class)->consultar('tjba-saj/primeiro-grau', ['oab' => 'SP173477', 'somente_relacao' => true]);
    $p = $r->raw['data'][0]['processos'][0];
    expect($r->status)->toBe('sucesso')->and($p['partes_documentos'])->toHaveCount(2)
        ->and($p['partes_documentos'][0]['documento'])->toBe('63112970000107')
        ->and($p['partes_documentos'][1]['documento_mascarado'])->toBe('***.345.678-**')
        ->and($p['movimentacoes_nao_servidas'])->toBeTrue();
    expect(json_encode($p, JSON_UNESCAPED_UNICODE))->not->toContain('MAE EXEMPLO');
    Http::assertSentCount(1);
});

// Campanha da busca nacional (22/11/2026): sem resposta, o SAJ gastava até 241 s por busca — 3
// tentativas de 45 s no 1º grau e outras 3 no 2º, com a MESMA URL (`cpfCnpj/{doc}`). Em 14 falhas
// medidas, nenhuma tentativa extra resgatou nada.
it('SAJ 2º grau não chama a API quando o 1º acabou de ficar sem resposta no mesmo documento', function () {
    Http::fake(['*' => Http::response('', 503)]);
    $provider = app(TjbaSajProvider::class);
    $primeiro = $provider->consultar('tjba-saj/primeiro-grau', ['documento' => '63112970000107']);
    $segundo = $provider->consultar('tjba-saj/segundo-grau', ['documento' => '63112970000107']);
    expect($primeiro->status)->toBe('retry')->and($segundo->status)->toBe('retry')
        ->and($segundo->mensagem)->toContain('não respondeu');
    Http::assertSentCount(1);
});

it('SAJ: o atalho vale só para o OUTRO grau e só para o mesmo documento', function () {
    Http::fake(['*' => Http::response('', 503)]);
    $provider = app(TjbaSajProvider::class);
    $provider->consultar('tjba-saj/primeiro-grau', ['documento' => '63112970000107']);
    $provider->consultar('tjba-saj/primeiro-grau', ['documento' => '63112970000107']);
    $provider->consultar('tjba-saj/segundo-grau', ['documento' => '44230464000160']);
    Http::assertSentCount(3);
});

it('SAJ: resposta do tribunal desfaz o atalho do outro grau', function () {
    Http::fakeSequence()->push('', 503)->push('', 204)->push('', 204);
    $provider = app(TjbaSajProvider::class);
    $provider->consultar('tjba-saj/primeiro-grau', ['documento' => '63112970000107']);
    expect($provider->consultar('tjba-saj/primeiro-grau', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado')
        ->and($provider->consultar('tjba-saj/segundo-grau', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado');
    Http::assertSentCount(3);
});

it('SAJ não entra no auto-retry: nenhuma tentativa extra resgatou a origem na campanha', function () {
    expect(config('consultas.retry.auto.por_fonte.tjba_saj_primeiro_grau'))->toBe(0)
        ->and(config('consultas.retry.auto.por_fonte.tjba_saj_segundo_grau'))->toBe(0);
});
