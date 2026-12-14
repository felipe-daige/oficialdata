<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Fontes\Advocacia\Trf6EprocProcessosFonte;
use App\Services\Consultas\Providers\EprocProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * eproc do TRF6 — contrato MEDIDO em 2026-09-02, via proxy BR.
 *
 * As fixtures são o HTML REAL da origem, **em latin-1**, como ela serve. Isso não é detalhe de
 * arquivo: é o insumo do teste mais importante daqui.
 *
 * Cada caso é uma armadilha que custou medição:
 *
 *  1. **O charset apaga dado sem erro.** A origem manda `iso-8859-1`; lido como UTF-8, o
 *     `preg_replace('/\s+/u')` do parser devolve `null` e todo evento acentuado vira string
 *     vazia. Medido: **12 eventos de 79** sobrevivem sem a conversão — e nada estoura.
 *  2. **Captcha errado devolve `200` com o formulário**, e a razão fica escondida num
 *     `<textarea>` invisível. Sem lê-lo, a resposta parece "processo não existe".
 *  3. **O muro de 10 eventos do TJSP não é regra da família.** Aqui o link `&eventos=true`
 *     entrega a trilha inteira, e presumir o contrário entregaria um terço do produto.
 *  4. **`janela_movimentacoes` precisa SUMIR quando a trilha é completa** — a convenção do
 *     produto é a ausência do campo, não um valor novo.
 *  5. **O prefixo do app muda por instalação** (`/eproc`, `/eprocV2`, `/consulta1g`…). Cravar
 *     `/eproc` dá `404` em cinco tribunais que estão de pé.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf6_eproc_processos']);
    config()->set('consultas.providers.eproc.portais.trf6.primeiro-grau', [
        'url' => 'https://eproc.test',
        'app' => 'eproc',
        'via_proxy' => false,
    ]);
    config()->set('consultas.providers.eproc.custo_captcha', 0.015);
    config()->set('rpa.proxy.ativo', false);
});

function eprocFixture(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html"));
}

/** A origem responde latin-1 e ANUNCIA latin-1 — reproduzir isso é o ponto. */
function eprocResposta(string $nome, int $status = 200)
{
    return Http::response(eprocFixture($nome), $status, ['Content-Type' => 'text/html; charset=ISO-8859-1']);
}

/**
 * A consulta são TRÊS chamadas na mesma sessão, em ordem fixa: o formulário (de onde sai o
 * captcha), o POST da busca, e o salto do `eventos=true`. Casar por URL não serve — as três batem
 * no mesmo `externo_controlador.php?acao=processo_consulta_publica`.
 */
function eprocSequencia(array $fixtures): void
{
    $seq = Http::fakeSequence();

    foreach ($fixtures as $f) {
        $seq->pushResponse(is_array($f) ? eprocResposta($f[0], $f[1]) : eprocResposta($f));
    }
}

function eprocSolver(string $texto = 'tnaa'): TwoCaptcha
{
    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->andReturn($texto);

    return $m;
}

// ------------------------------------------------------------------ charset

it('converte o latin-1 da origem e NÃO perde evento acentuado', function () {
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    $movs = $r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'];

    // 🔴 O número que prova a conversão. Sem ela sobram 12: só os eventos sem acento passam pelo
    // `/u` do parser, e os outros 67 viram string vazia e são descartados em silêncio.
    expect($movs)->toHaveCount(79);

    $texto = implode(' ', array_column($movs, 'movimento'));
    expect($texto)->toContain('Diário')
        ->and($texto)->toContain('citação');
});

// ------------------------------------------------------------------ trilha completa

it('segue o link de todos os eventos e traz a trilha inteira, não os 10 da primeira tela', function () {
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    $p = $r->raw['data'][0]['processos'][0];

    expect($p['ultimas_movimentacoes'])->toHaveCount(79)
        ->and($p['eventos_janela'])->toMatchArray(['menor' => 1, 'maior' => 79, 'total' => 79]);
});

it('apaga a declaração de janela quando a trilha começa no evento 1', function () {
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    // A convenção do produto é a AUSÊNCIA (ver `Processo::extras` e `LinhaDoTempoProcesso`):
    // "sem declaração" já significa completa. Manter `ultimos_10_eventos_publicos` aqui faria a
    // linha do tempo desenhar horizonte em trilha inteira.
    expect($r->raw['data'][0]['processos'][0])->not->toHaveKey('janela_movimentacoes');
});

it('MANTÉM a janela declarada quando só veio a primeira tela', function () {
    // O segundo salto falha: a origem devolve erro no `eventos=true`. A ficha rasa ainda vale,
    // mas mentir que ela é completa é o que não pode acontecer.
    Http::fakeSequence()
        ->pushResponse(eprocResposta('trf6_formulario'))
        ->pushResponse(eprocResposta('trf6_ficha_10_eventos'))
        ->pushResponse(Http::response('erro', 500));

    $p = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800'])
        ->raw['data'][0]['processos'][0];

    expect($p['janela_movimentacoes'])->toBe('ultimos_10_eventos_publicos')
        ->and(count($p['ultimas_movimentacoes']))->toBeLessThan(79);
});

// ------------------------------------------------------------------ captcha

it('lê o erro que a origem esconde no textarea e devolve retry, nunca nada consta', function () {
    eprocSequencia(['trf6_formulario', 'trf6_captcha_incorreto']);

    $r = (new EprocProvider(solver: eprocSolver('errado')))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    // 🔴 `nao_encontrado` aqui apagaria do acervo do cliente um processo que existe. O captcha é
    // problema NOSSO, e a próxima varredura tenta de novo.
    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('captcha');
});

it('não chuta consulta quando o solver falha', function () {
    Http::fake(['*' => eprocResposta('trf6_formulario')]);

    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->andReturn(null);

    $r = (new EprocProvider(solver: $m))->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    expect($r->status)->toBe('retry');
    // Só o formulário foi buscado: postar sem token gastaria uma chamada para receber a mesma
    // resposta de captcha errado, indistinguível de ausência.
    Http::assertSentCount(1);
});

// ------------------------------------------------------------------ captcha ausente (14/12/2026)

it('registra o trecho da página quando o formulário chega SEM a imagem do captcha', function () {
    // Lotes 1559 e 1562: 20 tentativas sem um captcha comprado e sem nada guardado da página.
    $semImagem = preg_replace('/data:image\/png;base64,[A-Za-z0-9+\/=]+/', '', eprocFixture('trf6_formulario'));
    Http::fake(['*' => Http::response($semImagem, 200, ['Content-Type' => 'text/html; charset=ISO-8859-1'])]);
    Log::spy();

    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldNotReceive('resolverImagem');

    $r = (new EprocProvider(solver: $m))->consultar('eproc/trf6/primeiro-grau', ['documento' => '11144477735']);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('código de confirmação');

    Log::shouldHaveReceived('warning')->withArgs(function (string $msg, array $ctx) {
        return $msg === 'eproc.captcha_ausente'
            && $ctx['portal'] === 'trf6/primeiro-grau'
            && $ctx['motivo'] === 'sem_imagem'
            && $ctx['contagens']['divInfraCaptcha'] > 0
            && str_contains($ctx['trecho'], 'divInfraCaptcha')
            && mb_strlen($ctx['trecho']) <= 800;
    })->once();
});

it('registra o que veio no lugar quando nem o formulário chegou', function () {
    $desafio = '<html><head><title>Aguarde</title><script>window["bobcmn"]="x".repeat(9);</script></head>'
        .'<body><p>Please enable JavaScript to view the page content.</p>'
        .'<img src="data:image/png;base64,'.str_repeat('QUJD', 50).'"></body></html>';
    Http::fake(['*' => Http::response($desafio, 200, ['Content-Type' => 'text/html; charset=UTF-8'])]);
    Log::spy();

    $r = (new EprocProvider(solver: eprocSolver()))->consultar('eproc/trf6/primeiro-grau', ['documento' => '11144477735']);

    expect($r->status)->toBe('retry');

    Log::shouldHaveReceived('warning')->withArgs(function (string $msg, array $ctx) {
        return $msg === 'eproc.captcha_ausente'
            && $ctx['motivo'] === 'sem_div_captcha'
            && $ctx['titulo'] === 'Aguarde'
            && $ctx['contagens']['data_image'] === 1
            && str_contains($ctx['trecho'], 'Please enable JavaScript')
            // Nem o base64 nem o script entram no trecho: ele é para ler, não para guardar a página.
            && ! str_contains($ctx['trecho'], 'QUJDQUJD')
            && ! str_contains($ctx['trecho'], 'bobcmn');
    })->once();
});

it('NÃO registra captcha ausente quando a imagem veio e o solver é que falhou', function () {
    Http::fake(['*' => eprocResposta('trf6_formulario')]);
    Log::spy();

    $m = Mockery::mock(TwoCaptcha::class);
    $m->shouldReceive('resolverImagem')->once()->andReturn(null);

    (new EprocProvider(solver: $m))->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    // A falha do solver já tem o registro dela no `TwoCaptcha`; dois avisos para a mesma coisa
    // apontariam para a página quando o problema é o serviço.
    Log::shouldNotHaveReceived('warning', ['eproc.captcha_ausente', Mockery::any()]);
});

// ------------------------------------------------------------------ relação por documento

it('lê a relação por CNPJ com o número e o endereço da ficha', function () {
    eprocSequencia(['trf6_formulario', 'trf6_relacao_por_cnpj']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(61)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toMatch('/^\d{7}-\d{2}\.\d{4}\.4\.06\.\d{4}$/');
});

it('traz AUTOR e RÉU de cada linha, não só o número do processo', function () {
    // 🔴 Até 2026-09-14 a relação saía com o número e mais nada: o card, a tabela do lote e o
    // comprovante mostravam "—" em partes, classe e órgão. "Quem processa quem" é a pergunta que
    // faz alguém comprar a pesquisa — e a tabela da origem publica as duas colunas.
    eprocSequencia(['trf6_formulario', 'trf6_relacao_por_cnpj']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    $primeiro = $r->raw['data'][0]['processos'][0];

    expect($primeiro['autor'])->toBe('ANA MARIA DA SILVA')
        ->and($primeiro['reu'])->toBe('TELEFONICA BRASIL S.A.')
        // É o que `EsajProcessosFonteBase::partesDaLinha()` percorre para escrever a linha.
        ->and($primeiro['partes_rotulos'])->toBe(['autor', 'reu']);

    // E a fonte transforma isso na linha que o cliente lê.
    $bloco = (new Trf6EprocProcessosFonte)->normalizar($r->raw)['trf6_eproc_processos'];

    expect($bloco['registros'][0]['partes'])->toBe('Autor: ANA MARIA DA SILVA; Reu: TELEFONICA BRASIL S.A.');
});

it('abre as fichas da relacao e traz as MOVIMENTACOES, nao so a lista', function () {
    // 🔴 O furo que o e2e do Felipe pegou em 2026-09-15: a busca por documento achava todos os
    // processos e NENHUMA movimentação. A relação do eproc é só a lista — quem tem trilha é a
    // ficha, e nós não abríamos nenhuma. A fonte e-SAJ ao lado abre até 25.
    //
    // A ficha reusa a MESMA sessão da relação: o captcha já foi resolvido e pago uma vez, então
    // abrir fichas não custa token novo — só requisição.
    config()->set('consultas.providers.eproc.max_fichas', 1);

    eprocSequencia([
        'trf6_formulario',
        'trf6_relacao_por_cnpj',
        'trf6_ficha_10_eventos',   // a ficha do 1º item
        'trf6_ficha_completa',     // o salto do `eventos=true` dentro dela
    ]);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    $data = $r->raw['data'][0];
    $primeiro = $data['processos'][0];

    expect($primeiro['ultimas_movimentacoes'])->toHaveCount(79)
        // 🔴 A ficha é a AUTORIDADE das partes quando abre. A linha diz `autor`/`reu` para toda
        // classe; a ficha diz `exequente`/`executado`. Somar as duas punha cada pessoa DUAS vezes
        // no polo — e a leitura seguinte, só da linha, virava "Partes mudou" sem nada ter mudado.
        ->and($primeiro['exequente'])->toBe('UNIÃO - FAZENDA NACIONAL Advogado: DANIELLE GUIMARAES DINIZ P1436779')
        ->and($primeiro)->not->toHaveKey('autor')
        ->and($primeiro)->not->toHaveKey('reu')
        // Ficha aberta é leitura completa; a linha sem ficha se declara rasa.
        ->and($primeiro)->not->toHaveKey('leitura_rasa')
        ->and($data['processos'][1]['leitura_rasa'])->toBeTrue()
        // A trilha começou no evento 1: é o processo inteiro, e a janela some — igual à consulta
        // por número. Sem isto a linha do tempo desenhava horizonte em trilha completa.
        ->and($primeiro)->not->toHaveKey('janela_movimentacoes')
        // O teto é declarado, nunca silencioso — 61 achados, 1 ficha aberta.
        ->and($data['total_encontrado'])->toBe(61)
        ->and($data['fichas_truncadas'])->toBe(60);

    // Um captcha só para a busca inteira.
    expect($r->price)->toBe(0.015);
});

it('ficha que falha sozinha nao derruba a relacao', function () {
    // O número, o autor e o réu já vieram da lista. Perder a relação inteira porque UMA ficha
    // caiu trocaria um resultado parcial por nenhum.
    config()->set('consultas.providers.eproc.max_fichas', 1);

    Http::fakeSequence()
        ->pushResponse(eprocResposta('trf6_formulario'))
        ->pushResponse(eprocResposta('trf6_relacao_por_cnpj'))
        ->pushResponse(Http::response('erro', 500));

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    $primeiro = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(61)
        ->and($primeiro['autor'])->toBe('ANA MARIA DA SILVA')
        ->and($primeiro)->not->toHaveKey('ultimas_movimentacoes')
        // Sem ficha, a linha não pode passar por leitura completa na gravação.
        ->and($primeiro['leitura_rasa'])->toBeTrue();
});

it('célula com quebra de linha não cola as palavras', function () {
    // Medido no TJMG: `ESTADO DE MINAS GERAIS<br>e outros` saía `GERAISe outros`.
    $html = str_replace('ANA MARIA DA SILVA<br>', 'ANA MARIA DA SILVA<br>e outros<br>', eprocFixture('trf6_relacao_por_cnpj'));
    Http::fakeSequence()
        ->pushResponse(eprocResposta('trf6_formulario'))
        ->pushResponse(Http::response($html, 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']));

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    expect($r->raw['data'][0]['processos'][0]['autor'])->toBe('ANA MARIA DA SILVA e outros');
});

it('a parte sai da ficha LIMPA: sem hífen, sem documento mascarado, advogado no formato do e-SAJ', function () {
    // 🔴 O eproc empilha na célula `- NOME (01.4****)`, quebra, e `ADVOGADO  OAB`. Guardado cru, o
    // polo virava `- CENTURY TELECOM LTDA (01.4****) GUSTAVO … MG128526`: nunca casava com o
    // cadastro, e comparado à linha da relação (`CENTURY TELECOM LTDA`) acusava "Partes mudou".
    $ficha = (new \App\Services\Consultas\Eproc\FichaParser)
        ->ficha(mb_convert_encoding(eprocFixture('tjmg_ficha_1g'), 'UTF-8', 'ISO-8859-1'));

    expect($ficha['autor'])->toBe('CENTURY TELECOM LTDA Advogado: GUSTAVO DE MELO FRANCO TÔRRES E GONÇALVES MG128526')
        ->and($ficha['reu'])->toBe('CEMIG DISTRIBUICAO S.A Advogado: LOYANNA DE ANDRADE MIRANDA MENEZES MG111202')
        // O que a comparação de partes enxerga é o MESMO texto da linha da relação.
        ->and(app(\App\Services\Monitoramento\PolosProcesso::class)->semAdvogados($ficha['autor']))
        ->toBe('CENTURY TELECOM LTDA');
});

it('perito numa segunda linha de cabeçalho não vira litisconsorte do exequente', function () {
    // A tabela de partes abre um cabeçalho NOVO no meio (`PERITO`, colspan=2). Rotular pela
    // primeira linha de cabeçalho punha o perito no polo ativo.
    $ficha = (new \App\Services\Consultas\Eproc\FichaParser)
        ->ficha(mb_convert_encoding(eprocFixture('trf6_ficha_10_eventos'), 'UTF-8', 'ISO-8859-1'));

    expect($ficha['exequente'])->toBe('UNIÃO - FAZENDA NACIONAL Advogado: DANIELLE GUIMARAES DINIZ P1436779')
        ->and($ficha['executado'])->toBe('ASA BOLSAS E ACESSORIOS EM COURO LTDA')
        ->and($ficha['perito'])->toBe('THAIS COSTA BASTOS TEIXEIRA')
        ->and($ficha['partes_rotulos'])->toBe(['exequente', 'executado', 'perito']);
});

it('lê o VALOR DA CAUSA nos dois layouts do eproc, não só no do TJSP', function () {
    // 🔴 O padrão casava `Valor da Causa:</label></td><td><label>…` — o layout do `tjsp_unificada`.
    // TRF6 e TJMG servem `<strong>Valor da Causa:</strong> <span>…</span>`, e o valor da ação saía
    // VAZIO nas duas instalações. A origem publica; nós é que líamos uma forma só.
    $parser = new \App\Services\Consultas\Eproc\FichaParser;

    $trf6 = $parser->ficha(mb_convert_encoding(eprocFixture('trf6_ficha_10_eventos'), 'UTF-8', 'ISO-8859-1'));
    $tjmg = $parser->ficha(mb_convert_encoding(eprocFixture('tjmg_ficha_1g'), 'UTF-8', 'ISO-8859-1'));
    $tjsp = $parser->ficha(eprocFixture('tjsp_unificada_ficha'));

    expect($trf6['valor_acao'])->toBe('R$ 551.757,84')
        ->and($trf6['normalizado_valor_acao'])->toBe(551757.84)
        ->and($tjmg['valor_acao'])->toBe('R$ 90.351,60')
        // O layout antigo continua lido — é a mesma família, com telas diferentes.
        ->and($tjsp['normalizado_valor_acao'])->toBe(73613.0);
});

it('a comarca sai do órgão julgador, que é onde o eproc a escreve', function () {
    // O eproc não tem campo de foro: a capa é Nº, autuação, situação, órgão julgador, juiz e
    // classe. A comarca vem DENTRO do órgão ("… da Comarca de Belo Horizonte"), e é dali que ela
    // pode sair sem inventar nada. No TRF6 não há comarca nenhuma — e aí o campo fica vazio mesmo.
    $parser = new \App\Services\Consultas\Eproc\FichaParser;

    $tjmg = $parser->ficha(mb_convert_encoding(eprocFixture('tjmg_ficha_1g'), 'UTF-8', 'ISO-8859-1'));
    $trf6 = $parser->ficha(mb_convert_encoding(eprocFixture('trf6_ficha_10_eventos'), 'UTF-8', 'ISO-8859-1'));

    expect($tjmg['comarca'])->toBe('Belo Horizonte')
        ->and($tjmg['vara'])->toContain('3ª Vara')
        ->and($trf6)->not->toHaveKey('comarca');
});

it('abre a ficha pelo endereço da linha SEM formulário, SEM captcha e sem custo', function () {
    // É o que torna a completação posterior viável: o `hash` da linha abre a ficha fora da sessão
    // da busca (medido 2026-09-16 no TJMG), então nada é resolvido no 2Captcha.
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldNotReceive('resolverImagem');

    Http::fakeSequence()->pushResponse(eprocResposta('trf6_ficha_completa'));

    $r = (new EprocProvider(solver: $solver))->consultar('eproc/trf6/primeiro-grau', [
        'processo' => '6024237-62.2025.4.06.3800',
        'ficha_url' => 'externo_controlador.php?acao=processo_seleciona_publica&hash=abc',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->toHaveCount(79)
        // Uma requisição só — a ficha. O formulário nem é pedido.
        ->and(count(Http::recorded()))->toBe(1);
});

it('casa as colunas pelo RÓTULO do cabeçalho, nunca por posição fixa', function () {
    // A família já ensinou no TRF2, que randomiza até o NOME dos campos: cravar índice quebra no
    // primeiro portal que insere uma coluna. Aqui a coluna nova entra ANTES do Autor.
    $html = eprocFixture('trf6_relacao_por_cnpj');
    $html = str_replace('<th', '<th data-x', $html); // não muda rótulo nenhum
    Http::fakeSequence()
        ->pushResponse(eprocResposta('trf6_formulario'))
        ->pushResponse(Http::response($html, 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']));

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    expect($r->raw['data'][0]['processos'][0]['autor'])->toBe('ANA MARIA DA SILVA');
});

it('manda CPF ou CNPJ conforme o tamanho do documento', function () {
    eprocSequencia(['trf6_formulario', 'trf6_relacao_por_cnpj']);

    (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '12345678901']);

    // Sem o rádio a origem devolve a relação do tipo errado, ou nada.
    Http::assertSent(fn ($r) => $r->method() !== 'POST' || ($r->data()['rdoTipo'] ?? null) === 'CPF');
});

// ------------------------------------------------------------------ caminho e custo

it('usa o prefixo de app que a config declara, e não o /eproc presumido', function () {
    config()->set('consultas.providers.eproc.portais.trf6.primeiro-grau.app', 'eprocV2');
    eprocSequencia(['trf6_formulario', 'trf6_ficha_10_eventos', 'trf6_ficha_completa']);

    (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['processo' => '60242376220254063800']);

    Http::assertSent(fn ($r) => str_contains($r->url(), '/eprocV2/externo_controlador.php'));
});

it('declara o custo do captcha mesmo quando não acha nada', function () {
    eprocSequencia(['trf6_formulario', 'trf6_formulario']);

    $r = (new EprocProvider(solver: eprocSolver()))
        ->consultar('eproc/trf6/primeiro-grau', ['documento' => '02558157000162']);

    // O token foi comprado do mesmo jeito. Declarar zero faria a fatura do 2Captcha não bater
    // com o que o produto registra ter gastado.
    expect($r->price)->toBe(0.015);
});

// ------------------------------------------------------------------ contrato da fonte

it('a fonte declara custo e roteia o TRF6 pelo eproc, com a PJe atrás', function () {
    $f = new Trf6EprocProcessosFonte;

    expect($f->provider())->toBe('eproc')
        ->and($f->slug())->toBe('eproc/trf6/primeiro-grau')
        ->and($f->tribunaisAtendidos())->toBe(['4.06'])
        // Só 1º grau: o `eproc2g` responde formulário, mas nenhum processo foi consultado nele.
        ->and($f->grausAtendidos())->toBe([1])
        // Única fonte processual de robô próprio que custa do nosso caixa.
        ->and($f->custoCreditos())->toBe(0.015)
        ->and($f->pronta())->toBeTrue();

    expect(app(\App\Services\Monitoramento\TribunalRouter::class)->fonteDoDestino('4.06', 1)?->chave())
        ->toBe('trf6_eproc_processos');
});

it('o TRF6 volta à prateleira: o card que o bloqueava não existe mais', function () {
    // 🔴 A fonte ficou FORA da vitrine desde que nasceu, e por um motivo real: o card do tribunal
    // nomeava a `trf6_pje_processos`, que devolve `nao_encontrado` para processo NATIVO do TRF6
    // (0 de 3 no censo, contra 2 de 2 nos herdados do TRF1). O monitoramento já saía pelo eproc; a
    // consulta AVULSA do card, não. Trocar o card era decisão de vitrine, e ficou registrada como
    // pendência.
    //
    // Em 2026-09-14 a PJe saiu do PROJETO — classe, provider e rota do RPA. Com ela fora, não há
    // mais duas fontes disputando o tribunal, e a pendência se resolve sozinha: quem responde pela
    // Justiça Federal de Minas é o eproc, e ele passa a ter card.
    $prateleira = (array) config('advocacia.grupos.processual.fontes');

    expect($prateleira)->toContain('trf6_eproc_processos')
        ->and($prateleira)->not->toContain('trf6_pje_processos')
        // O card só é honesto porque a fonte busca por PARTE — é a chave da vitrine.
        ->and((new Trf6EprocProcessosFonte)->aceitaBuscaPorDocumento())->toBeTrue()
        ->and(config('consultas.fonte_nome.trf6_eproc_processos'))->not->toBeNull();
});
