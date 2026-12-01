<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Eproc\FichaParser;
use App\Services\Consultas\Esaj\ProcessoParser;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;

/**
 * COBERTURA do TJSP pelas origens gratuitas — o que faltava para a fonte paga poder sair.
 *
 * ## O censo que originou este arquivo (2026-09-01)
 *
 * 99 processos REAIS do TJSP com movimentação recente, números tirados do DJEN, consultados um a
 * um no `cpopg` público:
 *
 * | desfecho | quantos | quem cobre |
 * |---|---|---|
 * | ficha principal | 27 | e-SAJ, ficha inteira |
 * | **ficha de INCIDENTE** (sem `numeroProcesso`) | 16 | e-SAJ, layout diferente |
 * | **segredo de justiça** (exige senha) | 21 | ninguém — nem a paga |
 * | **nativo do eproc** (`4xxxxxx`) | 34 | só a consulta unificada |
 * | formulário devolvido | 1 | — |
 *
 * 🔴 **Antes deste trabalho, 3 dos 5 desfechos estavam errados**: o incidente virava registro
 * meio-vazio (sem número, sem classe, sem juiz), o segredo virava "página irreconhecível" e o
 * eproc virava "nada consta". Nenhum deles levantava erro — é a família de defeito que ensina o
 * cliente a confiar num acervo que está mentindo.
 *
 * ## E a comparação com a fonte paga, medida com chamada real
 *
 * - `4001147-48.2025.8.26.0347` (eproc): InfoSimples devolve `code 612` e **cobra R$ 0,20**; a
 *   unificada devolve a capa completa por ~R$ 0,01.
 * - `1008102-66.2025.8.26.0309` (segredo): InfoSimples devolve `code 200` com **todos os campos em
 *   branco** e cobra R$ 0,20 — um registro vazio que se lê como "processo sem movimentação".
 *
 * As fixtures são HTML REAL das duas portas. Num parser de portal, teste com recorte sintético só
 * prova que o recorte foi bem feito.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

function esajFicha(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Esaj/{$nome}.html"));
}

function eprocFicha(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Eproc/{$nome}.html"));
}

// ------------------------------------------------- paridade com a fonte paga

/**
 * 🔴 `apensos` não é enfeite: `VinculosProcesso` o converte em `ProcessoVinculo`, que é o que
 * alimenta a tela de "apensos descobertos". A primeira versão desta fonte não o extraía — trocar a
 * origem paga pela gratuita teria apagado a feature inteira sem um erro aparecer.
 */
it('extrai os cinco blocos que a fonte paga entrega e a primeira versão perdia', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_blocos'));

    expect($ficha['peticoes_diversas'][0])->toBe(['data' => '14/12/2012', 'tipo' => 'Petições Diversas'])
        ->and($ficha['historico_classes'][0])->toBe([
            'data' => '04/05/2012',
            'tipo' => 'Inicial',
            'classe' => 'Procedimento Ordinário (em geral)',
            'area' => 'Cível',
            'motivo' => '-',
        ])
        ->and($ficha['audiencias'][0])->toBe([
            'data' => '30/08/2010',
            'audiencia' => 'Conciliação Art. 334 CPC',
            'situacao' => 'Pendente',
            'quantidade_pessoas' => '0',
        ])
        // O bloco de incidentes junta classe e número no texto da âncora; separá-los é o que
        // permite ao acervo ligar o cumprimento de sentença ao feito principal.
        ->and($ficha['incidentes'][0])->toBe([
            'recebido_em' => '14/05/2026',
            'classe' => 'Cumprimento de sentença',
            'numero' => '0018563-28.2026.8.26.0100',
        ]);
});

it('lê apensos no shape exato que VinculosProcesso consome', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_apensos'));

    // Conferido contra a resposta PAGA do MESMO processo em
    // `tests/Fixtures/Consultas/tjsp_primeiro_grau_p3.json`.
    expect($ficha['apensos'])->toBe([[
        'numero' => '1016759-92.2023.8.26.0009',
        'classe' => 'Procedimento Comum Cível',
        'apensamento' => '15/03/2024',
        'motivo' => 'Conforme item 1 da r. decisão de fls. 63.',
    ]]);
});

it('lê a ponta INVERSA do apenso, que é uma string e não uma lista', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_apensado'));

    expect($ficha['apensado'])->toBe('1016759-92.2023.8.26.0009')
        ->and($ficha)->not->toHaveKey('apensos');
});

/**
 * ⚠️ Divergência DELIBERADA do shape pago. A InfoSimples devolve a linha de placeholder do portal
 * como se fosse dado (`{"data": "Não há petições diversas vinculadas a este processo.",
 * "tipo": null}`). Repetir o defeito só para "ficar igual" poria uma frase de aviso dentro de uma
 * lista de datas.
 */
it('descarta a linha de placeholder dos blocos vazios', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_apensado'));

    expect($ficha)->not->toHaveKey('peticoes_diversas')
        ->and($ficha)->not->toHaveKey('audiencias');
});

// ------------------------------------------------- os desfechos que faltavam

/**
 * 🔴 16 dos 99 processos ativos medidos. A ficha de incidente NÃO tem `id="numeroProcesso"`,
 * `classeProcesso` nem `juizProcesso`: classe e número vêm juntos dentro de um `unj-larger`.
 * Antes, este processo virava um registro sem número — e registro sem número não casa com nada no
 * acervo.
 */
it('lê a ficha de INCIDENTE, que não tem numeroProcesso', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_incidente'));

    expect($ficha['processo'])->toBe('0002344-37.2025.8.26.0564')
        ->and($ficha['classe'])->toBe('Cumprimento de sentença')
        ->and($ficha['situacao'])->toBe('Cancelado')
        ->and($ficha['tipo_incidente'])->toBe('Execução de Sentença')
        ->and($ficha['ultimas_movimentacoes'])->not->toBeEmpty();
});

/**
 * ⚠️ O feito de onde o incidente saiu NÃO é apenso. Mapeá-lo para `apensado` faria
 * `VinculosProcesso` criar um vínculo `apensado_a` e a linha do tempo afirmar "Este processo foi
 * apensado a outro" sobre um cumprimento de sentença — afirmação falsa sobre o feito do cliente.
 */
it('separa processo principal de apenso, que são relações diferentes', function () {
    $incidente = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_incidente'));

    expect($incidente)->toHaveKey('processo_principal')
        ->and($incidente)->not->toHaveKey('apensado');
});

/**
 * 🔴 21 dos 99. O processo EXISTE e está atrás da senha. `retry` com motivo, nunca
 * `nao_encontrado` (apagaria do acervo um processo que existe) e nunca `sucesso` (gravaria ficha
 * vazia por cima de uma cheia — que é exatamente o que a InfoSimples entrega aqui, cobrando).
 */
it('declara o segredo de justiça em vez de afirmar ausência', function () {
    $parser = new ProcessoParser;
    $html = esajFicha('tjsp_cpopg_segredo');

    expect($parser->acessoRestrito($html))->toBeTrue()
        ->and($parser->semResultado($html))->toBeFalse()
        ->and($parser->reconhecida($html))->toBeTrue();

    Http::fake(['esaj.test/*' => Http::response($html)]);

    $resposta = (new EsajProvider)->consultar('esaj/tjsp/primeiro-grau', ['processo' => '10081026620258260309']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->mensagem)->toContain('segredo de justiça')
        ->and($resposta->mensagem)->toContain('1008102-66.2025.8.26.0309');
});

it('não confunde ficha cheia com acesso restrito', function () {
    expect((new ProcessoParser)->acessoRestrito(esajFicha('tjsp_cpopg_ficha_blocos')))->toBeFalse();
});

// ------------------------------------------------- polos de rótulo aberto

/**
 * 🔴 O e-SAJ nomeia o polo pela CLASSE processual, e o universo é aberto: no censo de 43 fichas
 * apareceram 12 rótulos, 8 deles fora da lista fixa de `ProcessosDeRelacaoSimples`. No
 * `1001136-51.2024.8.26.0009` a ré é `Telefonica Brasil S.A.` sob o rótulo `reqda` — o parser lia
 * e a fonte descartava, gravando o processo SEM polo passivo.
 */
it('preserva polo cujo rótulo não está na lista fixa do trait', function () {
    $registro = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_apensos'));

    expect($registro['partes_rotulos'])->toContain('reqda');

    $polos = (new TjspEsajPrimeiroGrauFonte)->dadosProcessoDe($registro)['polos'];

    expect($polos)->toHaveKey('reqda')
        ->and($polos['reqda'])->toContain('Telefonica Brasil');
});

// ------------------------------------------------- busca por documento (CPF/CNPJ)

/**
 * 🔴 O e-SAJ NÃO devolve lista de um: com um resultado só, o `search.do` redireciona para a ficha.
 *
 * A ficha carrega âncoras `processo.codigo=` próprias — as de apenso e de incidente. Lê-las como
 * se fossem a relação devolvia o processo ERRADO (o incidente linkado) ou nenhum. Medido em
 * 2026-09-01 com dois CPFs reais: um caiu em cada desfecho. "Nenhum processo" falso é a pior
 * resposta possível num produto de prazo, e esta saía com `status=sucesso`.
 */
it('distingue a relação paginada da ficha que o e-SAJ devolve quando o documento tem 1 processo', function () {
    $parser = new ProcessoParser;

    expect($parser->relacaoDeProcessos(esajFicha('tjsp_cpopg_relacao')))->toBeTrue()
        ->and($parser->relacaoDeProcessos(esajFicha('tjsp_cpopg_ficha_apensos')))->toBeFalse();
});

/**
 * A guarda que dá sentido à anterior: a ficha de apensos TEM âncoras de processo, então o parser
 * de relação acha itens nela. Sem o discriminador, esses itens virariam "os processos da parte".
 */
it('mostra que a ficha tem âncoras de processo — é por isso que contar âncoras não basta', function () {
    expect((new ProcessoParser)->itensDaRelacao(esajFicha('tjsp_cpopg_ficha_apensos')))->not->toBeEmpty();
});

// ------------------------------------------------- 2º grau (cposg)

it('lê a ficha do 2º grau, que chama relator de juiz e câmara de vara', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cposg_ficha'));

    expect($ficha['processo'])->toBe('2210819-07.2025.8.26.0000')
        ->and($ficha['classe'])->toBe('Agravo de Instrumento')
        ->and($ficha['vara'])->toBe('31ª Câmara de Direito Privado')
        ->and($ficha['juiz'])->toBe('PAULO AYROSA')
        ->and($ficha['partes_rotulos'])->toBe(['agravante', 'agravado']);
});

/**
 * 🔴 O `cposg` escreve `Advogado:&nbsp Fulano` — entidade sem o `;` final. O navegador aceita,
 * `html_entity_decode()` não: o `&nbsp` literal vazava para dentro do nome da parte e ia gravado
 * assim no acervo do cliente.
 */
it('fecha a entidade &nbsp sem ponto-e-vírgula que o 2º grau escreve nas partes', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cposg_ficha'));

    expect($ficha['agravante'])->not->toContain('&nbsp')
        ->and($ficha['agravante'])->toContain('Advogado: Luiz Felipe de Lima Butori');
});

/**
 * 🔴 A ficha do 2º grau vem SEM movimentação: o portal as carrega por AJAX, de 5 em 5, e **só a
 * primeira página traz o `<tbody>`** — da segunda em diante vêm `<tr>` soltos. Recortar pelo tbody
 * entregava 5 atos de um recurso com 19, ou seja, exatamente a janela da fonte paga que esta
 * origem existe para superar.
 */
it('junta TODAS as páginas de movimentação do 2º grau, não só a primeira', function () {
    $parser = new ProcessoParser;

    expect($parser->ficha(esajFicha('tjsp_cposg_ficha')))->not->toHaveKey('ultimas_movimentacoes')
        ->and($parser->codigoDasMovimentacoes(esajFicha('tjsp_cposg_ficha')))->toBe('RI008WEVI0000');

    $movimentacoes = $parser->ficha(esajFicha('tjsp_cposg_movimentacoes'))['ultimas_movimentacoes'];

    expect($movimentacoes)->toHaveCount(19)
        ->and($movimentacoes[0]['data'])->toBe('22/09/2025');
});

it('para de paginar quando a origem não devolve mais cursor', function () {
    $parser = new ProcessoParser;

    expect($parser->cursorDasMovimentacoes(esajFicha('tjsp_cposg_movimentacoes')))->not->toBeNull()
        ->and($parser->cursorDasMovimentacoes('<div>fim</div>'))->toBeNull();
});

/**
 * 🔴 Este teste cravava `toBeFalse()` até 2026-09-06, apoiado numa medição real e numa conclusão
 * errada: `cbPesquisa=DOCPARTE` devolveu "Não existem informações" para o `02558157000162`, que
 * tem 1.000 processos no 1º grau — e daí se concluiu que o `cposg` não indexa por documento.
 *
 * O alvo é que estava errado. Ter mil processos em 1ª instância não implica ter um único recurso
 * em 2ª. Refeito com o `29979036000140` — escolhido por ser um alvo que a fonte PAGA já havia
 * encontrado — o mesmo `cposg` devolveu **493 processos encontrados**. O índice sempre existiu;
 * quem não lia era o `ProcessoParser`, que exigia `processo.foro` na âncora (2ª instância não tem
 * foro) e buscava o total num `id` que só o 1º grau publica.
 *
 * ⚠️ Fica a regra no lugar da antiga: **um alvo negativo não mede um índice.** Só declara "a
 * origem não indexa por X" o teste cujo alvo comprovadamente tem acervo naquele grau.
 */
it('declara busca por documento no 2º grau — o cposg indexa, e foi medido de novo', function () {
    $fonte = new TjspEsajSegundoGrauFonte;

    expect($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->aceitaNumeroProcesso())->toBeTrue()
        ->and($fonte->grausAtendidos())->toBe([2])
        ->and($fonte->slug())->toBe('esaj/tjsp/segundo-grau')
        ->and($fonte->custoCreditos())->toBe(0.0);
});

// ------------------------------------------------- a porta do eproc

it('lê a capa completa do eproc pela consulta unificada', function () {
    $ficha = (new FichaParser)->ficha(eprocFicha('tjsp_unificada_ficha'));

    expect($ficha['processo'])->toBe('4001147-48.2025.8.26.0347')
        ->and($ficha['classe'])->toBe('Procedimento Comum Cível')
        ->and($ficha['vara'])->toBe('Juízo Titular I - 1ª Vara Cível da Comarca de Matão')
        ->and($ficha['juiz'])->toBe('MARCOS THEREZENO MARTINS')
        ->and($ficha['situacao'])->toBe('MOVIMENTO')
        ->and($ficha['normalizado_valor_acao'])->toBe(73613.0)
        // A data de autuação do eproc vem com segundos; normalizada para o formato do e-SAJ.
        ->and($ficha['distribuicao'])->toBe('23/10/2025 às 11:15')
        ->and($ficha['autor'])->toContain('WILLIAN RICARDO FERREIRA')
        ->and($ficha['reu'])->toContain('MATEUS COSTA SOUZA');
});

/**
 * ⚠️ A janela do eproc público é RASA — 10 eventos, e o link "listar todos" leva à tela de login.
 * Aqui NÃO vale a frase que vale para o e-SAJ ("a janela é o processo inteiro"), e o registro
 * declara isso para ninguém acima assumir histórico completo.
 */
it('declara que a janela do eproc público é de 10 eventos', function () {
    $ficha = (new FichaParser)->ficha(eprocFicha('tjsp_unificada_ficha'));

    expect($ficha['ultimas_movimentacoes'])->toHaveCount(10)
        ->and($ficha['janela_movimentacoes'])->toBe('ultimos_10_eventos_publicos');
});

/**
 * 🔴 O eproc esconde o erro num `<textarea style="display:none">`. Sem lê-lo, "Instância inválida"
 * e "captcha incorreto" passariam por "não achei nada" — e os dois são falha NOSSA, que não
 * autoriza afirmar coisa alguma sobre o acervo.
 */
it('lê o erro que o eproc esconde no textarea invisível', function () {
    $parser = new FichaParser;

    expect($parser->erroDeclarado(eprocFicha('tjsp_unificada_captcha_recusado')))
        ->toBe('Código da imagem (captcha) incorreto.')
        ->and($parser->reconhecida(eprocFicha('tjsp_unificada_captcha_recusado')))->toBeFalse()
        ->and($parser->erroDeclarado(eprocFicha('tjsp_unificada_ficha')))->toBeNull();
});

/**
 * 🔴 O caso que justifica a porta existir. A InfoSimples devolve `code 612` (nada) e COBRA
 * R$ 0,20 por este número; a unificada devolve a ficha.
 */
it('vai ao eproc quando o e-SAJ diz que não existe, e declara o custo do captcha', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(eprocFicha('tjsp_unificada_ficha')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['data'][0]['processos'][0]['processo'])->toBe('4001147-48.2025.8.26.0347')
        // Não há fatura de provedor de consulta, mas HOUVE custo. Declarar `price: 0.0` aqui seria
        // mentira — e a regra da casa é que `billable`/`price` são declaração, não omissão.
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.01);
});

/**
 * ⚠️ Sem proxy o token do Turnstile é recusado EM SILÊNCIO (o portal responde `200` com o
 * formulário). Melhor não abrir a porta do que gastar captcha para receber uma página que parece
 * resposta. "Sem proxy" agora é sem os DOIS: o da Oracle e o residencial.
 */
it('não gasta captcha quando nenhuma saída por proxy está ligada', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => false]);
    config()->set('rpa.proxy_residencial.ativo', false);

    Http::fake(['esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado'))]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldNotReceive('resolverTurnstile');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    // A porta existe e não foi perguntada: "não localizado" aqui apagou nativos do eproc por 19 dias.
    expect($resposta->status)->toBe('retry')
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->mensagem)->toContain('eproc');
});

/**
 * 🔴 Porta do eproc que existe e não respondeu não autoriza afirmar ausência: o e-SAJ não enxerga o
 * acervo dela. Vale para captcha sem solução, POST que falha e página que ninguém reconhece.
 */
it('não afirma ausência quando a porta do eproc não respondeu', function (?string $token, array $eproc, float $custo) {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => fn ($r) => $r->method() === 'GET' ? Http::response('<form></form>') : Http::response(...$eproc),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn($token);

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe($custo);
})->with([
    'captcha sem solução' => [null, ['nunca chamado'], 0.0],
    'POST com erro do portal' => ['token', ['erro', 503], 0.01],
    'página que ninguém reconhece' => ['token', ['<html>manutenção</html>'], 0.01],
]);

/**
 * 🔴 O defeito de 2026-09-06 a 2026-09-25: a porta só aceitava o proxy da Oracle, desligado e morto
 * desde a migração. O `4001147-48.2025.8.26.0347` (processo 215) parou de ser relido e ficou sem
 * foro, e todo nativo do eproc virava "não localizado neste tribunal". Sem a Oracle, a porta sai
 * pelo residencial — e o captcha tem de ser resolvido pela MESMA sessão pegajosa do POST.
 */
it('abre a porta do eproc pelo proxy residencial quando o da Oracle está desligado', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => false]);
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'residencial.test', 'porta' => 12321, 'usuario' => 'u', 'senha' => 's',
        'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(eprocFicha('tjsp_unificada_ficha')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()
        ->withArgs(fn ($sitekey, $url, $proxy) => $proxy['host'] === 'residencial.test'
            && $proxy['porta'] === 12321
            // Sessão pegajosa na senha: sem ela o IPRoyal sorteia nó, e o token do Turnstile
            // resolvido num IP é gasto em outro.
            && preg_match('/^s_country-br_session-[A-Za-z0-9]{10}_lifetime-30m$/', $proxy['senha']) === 1)
        ->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['data'][0]['processos'][0]['processo'])->toBe('4001147-48.2025.8.26.0347')
        ->and($resposta->price)->toBe(0.01);
});

it('prefere o proxy da Oracle ao residencial quando os dois estão ligados', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'residencial.test', 'porta' => 12321]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(eprocFicha('tjsp_unificada_ficha')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()
        ->withArgs(fn ($sitekey, $url, $proxy) => $proxy['host'] === '10.0.0.1' && $proxy['porta'] === 3128)
        ->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('sucesso');
});

/**
 * ⚠️ `instancia` sem código MEDIDO não tenta adivinhar: valor errado devolve o formulário com
 * `200`, e o retry seguinte repetiria o gasto de captcha para receber a mesma página.
 */
it('não abre a porta do eproc para caderno sem instância medida', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake(['esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado'))]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldNotReceive('resolverTurnstile');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/segundo-grau', ['processo' => '22108190720258260000']);

    expect($resposta->status)->toBe('nao_encontrado');
});

/**
 * 🔴 O 2º grau do eproc mora em OUTRO host (`eproc2g-consulta`). Medido em 2026-10-20: postar
 * `instancia=TJSP` no host do 1º grau gasta o captcha e devolve "não localizado" para agravo que
 * existe; no host próprio a mesma consulta traz a ficha. O formulário público declara o host de
 * cada instância no `data-url` da opção.
 */
it('consulta o 2º grau do eproc no host próprio dele', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'urls' => ['segundo-grau' => 'https://eproc2g.test/consultar'],
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP', 'segundo-grau' => 'TJSP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc2g.test/*' => Http::response(eprocFicha('tjsp_unificada_ficha')),
        'eproc.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()
        ->withArgs(fn ($sitekey, $url) => $url === 'https://eproc2g.test/consultar')
        ->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/segundo-grau', ['processo' => '40113807820258260000']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->price)->toBe(0.01);
    Http::assertSent(fn ($r) => $r->method() === 'POST'
        && str_starts_with($r->url(), 'https://eproc2g.test/')
        && ($r->data()['instancia'] ?? null) === 'TJSP');
    Http::assertNotSent(fn ($r) => str_starts_with($r->url(), 'https://eproc.test/'));
});

/**
 * 🔴 Medido em 01/12/2026: `eproc-consulta.tjsp.jus.br` corta a conexão (`cURL 52`) com User-Agent de
 * Chrome ou Firefox e responde 200 ao do cliente HTTP. O e-SAJ continua com o dele.
 */
it('a porta do eproc não se declara navegador, e o e-SAJ mantém o agente dele', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(eprocFicha('tjsp_unificada_ficha')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    $agentes = fn (string $host) => Http::recorded(fn ($r) => str_starts_with($r->url(), $host))
        ->map(fn ($par) => $par[0]->method().' '.($par[0]->header('User-Agent')[0] ?? ''))->unique()->values()->all();

    expect($agentes('https://eproc.test/'))->toBe(['GET GuzzleHttp/7', 'POST GuzzleHttp/7'])
        ->and(implode('', $agentes('https://esaj.test/')))->toContain('Mozilla/5.0');
});

/**
 * 🔴 A unificada roteia de volta para o e-SAJ quando o processo é do SAJ. Só então "não existe" é
 * afirmável — e a frase precisa dizer que as DUAS portas foram consultadas.
 */
it('só afirma ausência depois de perguntar às duas portas', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->mensagem)->toContain('nem no e-SAJ nem no eproc');
});

// ------------------------------------------------- encoding

/**
 * 🔴 As duas portas não falam o mesmo idioma de bytes, e o cabeçalho mente nas duas direções.
 * Ler latin-1 como UTF-8 não estoura nada: os padrões do parser usam `/u` e o PCRE devolve `null`
 * em silêncio sobre bytes inválidos. Medido: a ficha do eproc voltou com juiz e valor preenchidos
 * (sem acento) e **sem classe, sem órgão julgador e com 1 movimentação em vez de 10**. Dado a
 * menos com cara de dado completo — o defeito mais caro possível num produto de prazo.
 */
it('converte a ficha latin-1 do eproc antes de ler, e não perde campo acentuado', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    $latin1 = mb_convert_encoding(eprocFicha('tjsp_unificada_ficha'), 'ISO-8859-1', 'UTF-8');

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response($latin1, 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->andReturn('token-de-teste');

    $processo = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347'])
        ->raw['data'][0]['processos'][0];

    expect($processo['classe'])->toBe('Procedimento Comum Cível')
        ->and($processo['vara'])->toBe('Juízo Titular I - 1ª Vara Cível da Comarca de Matão')
        ->and($processo['ultimas_movimentacoes'])->toHaveCount(10);
});

/**
 * 🔴 O DESFECHO MAIS COMUM da segunda porta é "não achei" — e ele custa o mesmo captcha que o
 * sucesso.
 *
 * Bug medido em 2026-09-01, num smoke de número inexistente: 8,4 s (contra 1,4–2,2 s dos caminhos
 * que fecham no e-SAJ), Turnstile resolvido, e a resposta declarando `price: 0.00`. O preço era
 * argumento do construtor da resposta e só o ramo do sucesso o passava.
 *
 * Custo que não se declara não aparece em relatório nenhum: some exatamente onde deveria acusar
 * que a porta cara foi aberta por nada.
 */
it('declara o custo do captcha quando a segunda porta também não acha o processo', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.01);
});

/**
 * Segredo de justiça repassado pela unificada: o processo existe, o captcha foi queimado, e a
 * resposta é `retry`. As três coisas são verdade ao mesmo tempo — a última não apaga a segunda.
 */
it('declara o custo do captcha quando a segunda porta devolve segredo de justiça', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(esajFicha('tjsp_cpopg_segredo')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->price)->toBe(0.01);
});

/**
 * ⚠️ A recusa da porta é o caso em que declarar o custo MAIS importa: token recusado gasta
 * captcha, não entrega nada, e o desfecho é `retry` — ou seja, a próxima tentativa vai gastar de
 * novo. Um custo que se repete e não se declara é o que faz a fatura do CapSolver não bater com
 * relatório nenhum.
 */
it('declara o custo do captcha quando a segunda porta recusa a chamada', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc.test/*' => Http::response(eprocFicha('tjsp_unificada_captcha_recusado')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);

    expect($resposta->status)->toBe('retry')
        ->and($resposta->price)->toBe(0.01);
});

/**
 * 🔴 O host do 2º grau (`eproc2g-consulta`) não roteia o inexistente de volta para o e-SAJ, como o
 * do 1º grau faz: ele devolve o formulário com a ausência escrita no MESMO textarea das recusas.
 * Lida como recusa, toda busca por número inexistente saía `retry`: 30 de 30 entre 21/10 e
 * 23/11/2026. Fixture real de 24/11/2026.
 *
 * A frase é "na base PÚBLICA" e oferece chave/senha: processo sob segredo também cai aqui, e a
 * mensagem precisa dizer isso.
 */
it('lê a ausência que o eproc do 2º grau declara no textarea, sem tratá-la como recusa', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'urls' => ['segundo-grau' => 'https://eproc2g.test/consultar'],
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP', 'segundo-grau' => 'TJSP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128, 'tipo' => 'http']);

    $latin1 = mb_convert_encoding(eprocFicha('tjsp_unificada_nao_localizado'), 'ISO-8859-1', 'UTF-8');

    Http::fake([
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'eproc2g.test/*' => Http::response($latin1, 200, ['Content-Type' => 'text/html; charset=ISO-8859-1']),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))
        ->consultar('esaj/tjsp/segundo-grau', ['processo' => '99999900920258260000']);

    expect($resposta->status)->toBe('nao_encontrado')
        ->and($resposta->price)->toBe(0.01)
        ->and($resposta->mensagem)->toContain('base pública')->toContain('segredo de justiça');

    $bloco = json_encode(
        (new TjspEsajSegundoGrauFonte)->normalizar($resposta->raw, $resposta->status),
        JSON_UNESCAPED_UNICODE,
    );

    expect($bloco)->toContain('"status":"Negativa"')->toContain('segredo de justiça');
});

it('só a frase de ausência do eproc vira não localizado; qualquer outra do textarea segue recusa', function () {
    $parser = new FichaParser;

    expect($parser->naoLocalizado($parser->erroDeclarado(eprocFicha('tjsp_unificada_nao_localizado'))))->toBeTrue()
        ->and($parser->naoLocalizado($parser->erroDeclarado(eprocFicha('tjsp_unificada_captcha_recusado'))))->toBeFalse()
        ->and($parser->naoLocalizado('Instância inválida'))->toBeFalse()
        ->and($parser->naoLocalizado('Não foi possível afirmar se o processo não localizado na base pública existe.'))->toBeFalse();
});

/**
 * ⚠️ O contrapeso dos três acima: consulta que fecha no e-SAJ NÃO pode declarar custo. O
 * acumulador precisa nascer zerado a cada `consultar()` — se vazasse entre consultas do mesmo
 * provider, o caminho gratuito passaria a cobrar sozinho.
 */
it('não declara custo quando a consulta fecha no e-SAJ, mesmo depois de uma que abriu o eproc', function () {
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        'esaj.test/*' => Http::sequence()
            ->push(esajFicha('tjsp_cpopg_sem_resultado'))
            ->push(esajFicha('tjsp_cpopg_ficha')),
        'eproc.test/*' => Http::response(eprocFicha('tjsp_unificada_ficha')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $provider = new EsajProvider(capsolver: $capsolver);

    $comEproc = $provider->consultar('esaj/tjsp/primeiro-grau', ['processo' => '40011474820258260347']);
    $soEsaj = $provider->consultar('esaj/tjsp/primeiro-grau', ['processo' => '00419136220068260224']);

    expect($comEproc->price)->toBe(0.01)
        ->and($soEsaj->status)->toBe('sucesso')
        ->and($soEsaj->price)->toBe(0.0);
});

// ─────────────────────────────────────────────────────────────────────────────────────────────
// eproc: números de evento, teor do documento e a chave de acesso

/**
 * 🔴 O eproc NUMERA os eventos, e o número já era lido — só servia de guarda de validação e ia
 * para o lixo. Guardá-lo troca "não sei o que falta" por uma conta: o maior número É o total do
 * processo, então "10 de 71" vira afirmação verificável.
 */
it('guarda o número do evento do eproc e declara quantos ficaram de fora', function () {
    $ficha = (new FichaParser)->ficha(eprocFicha('tjsp_unificada_ficha'));

    expect($ficha['eventos_janela'])->toBe([
        'maior' => 71,
        'menor' => 62,
        'visiveis' => 10,
        'total' => 71,
    ])
        ->and($ficha['ultimas_movimentacoes'][0]['evento'])->toBe(71);
});

/**
 * ⚠️ Só o evento que gerou documento tem link — os outros trazem "Evento não gerou documento(s)".
 * Colher link de todos faria o provider gastar duas requisições por ato para receber nada.
 */
it('colhe o endereço do documento apenas do evento que publicou um', function () {
    $eventos = (new FichaParser)->ficha(eprocFicha('tjsp_unificada_ficha'))['ultimas_movimentacoes'];

    $comDocumento = array_values(array_filter($eventos, fn ($e) => isset($e['documento_url'])));

    expect($comDocumento)->toHaveCount(1)
        ->and($comDocumento[0]['evento'])->toBe(65)
        ->and($comDocumento[0]['documento_url'])->toContain('acessar_documento_publico');
});

/**
 * 🔴 O teor NÃO pode entrar no `texto`: `ProcessoMovimentacao::hashDe($data, $texto)` é a
 * identidade do ato, e a busca do documento pode falhar. Concatenar faria o mesmo ato nascer com
 * hash diferente conforme a busca tivesse dado certo — e o processo ganharia linha duplicada, uma
 * com teor e outra sem, sem erro nenhum.
 */
it('mantém o teor FORA do texto para o hash do ato não depender da busca do documento', function () {
    $fonte = new TjspEsajPrimeiroGrauFonte;

    $comTeor = $fonte->movimentacoesDe(['ultimas_movimentacoes' => [
        ['data' => '25/08/2026', 'movimento' => 'Despacho', 'evento' => 65, 'teor' => 'Vistos. Retifico a decisão…'],
    ]]);
    $semTeor = $fonte->movimentacoesDe(['ultimas_movimentacoes' => [
        ['data' => '25/08/2026', 'movimento' => 'Despacho', 'evento' => 65],
    ]]);

    expect($comTeor[0]['texto'])->toBe('Despacho')
        ->and($comTeor[0]['teor'])->toBe('Vistos. Retifico a decisão…')
        ->and($semTeor[0])->not->toHaveKey('teor')
        // A identidade é a MESMA com e sem teor — é isso que impede a linha duplicada.
        ->and(\App\Models\ProcessoMovimentacao::hashDe($comTeor[0]['data'], $comTeor[0]['texto']))
        ->toBe(\App\Models\ProcessoMovimentacao::hashDe($semTeor[0]['data'], $semTeor[0]['texto']));
});

/**
 * ⚠️ A consulta por chave NASCE DESLIGADA: o contrato da requisição está mapeado, mas o caminho de
 * SUCESSO nunca foi visto (sem chave válida, o POST devolve o formulário com `200`). Ligar sem
 * smoke é o defeito que `trf2_processos` já custou.
 */
it('não abre a porta da chave enquanto o gate estiver desligado', function () {
    config()->set('consultas.providers.esaj.chave_eproc_habilitada', false);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'chave_url' => 'https://eproc.test/chave',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake(['esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_ficha'))]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldNotReceive('resolverTurnstile');

    $resposta = (new EsajProvider(capsolver: $capsolver))->consultar('esaj/tjsp/primeiro-grau', [
        'processo' => '00419136220068260224',
        'eproc_chave' => '123456789',
    ]);

    // Seguiu para a porta pública normalmente, sem gastar captcha na porta desligada.
    expect($resposta->status)->toBe('sucesso');
});

/**
 * 🔴 Chave recusada devolve o FORMULÁRIO com `200` — indistinguível de "faltou campo". O desfecho
 * tem de ser cair para as portas públicas, JAMAIS afirmar ausência: "nada consta" falso é a pior
 * resposta possível num produto de prazo.
 */
it('cai para as portas públicas quando a chave não abre a ficha', function () {
    config()->set('consultas.providers.esaj.chave_eproc_habilitada', true);
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test',
        'consulta_unificada' => [
            'url' => 'https://eproc.test/consultar',
            'chave_url' => 'https://eproc.test/chave',
            'sitekey' => '0xTESTE',
            'instancias' => ['primeiro-grau' => 'SP'],
            'custo_captcha' => 0.01,
        ],
    ]);
    config()->set('rpa.proxy', ['ativo' => true, 'host' => '10.0.0.1', 'porta' => 3128]);

    Http::fake([
        // O formulário de volta: o que o portal devolve para chave inválida.
        'eproc.test/chave*' => Http::response(esajFicha('tjsp_cpopg_sem_resultado')),
        'esaj.test/*' => Http::response(esajFicha('tjsp_cpopg_ficha')),
    ]);

    $capsolver = Mockery::mock(CapSolver::class);
    $capsolver->shouldReceive('resolverTurnstile')->once()->andReturn('token-de-teste');

    $resposta = (new EsajProvider(capsolver: $capsolver))->consultar('esaj/tjsp/primeiro-grau', [
        'processo' => '00419136220068260224',
        'eproc_chave' => 'chave-que-nao-abre',
    ]);

    expect($resposta->status)->toBe('sucesso')
        // O captcha da porta da chave FOI gasto e é declarado, mesmo com a ficha vindo do e-SAJ.
        ->and($resposta->price)->toBe(0.01);
});

// ------------------------------------ a trilha que a origem NÃO serviu ≠ trilha que não existe

/**
 * 🔴 Medido em produção no lote 618 (2026-09-10): o MESMO processo que na véspera veio com 92
 * movimentações voltou numa ficha de 59 KB (contra 163 KB) **sem nenhuma tabela de movimentação** —
 * a seção "Movimentações" no HTML, e nenhuma linha dentro. O parser devolvia lista vazia e a fonte
 * gravava `total_movimentacoes: 0`, afirmando ao cliente que nada aconteceu num feito com 92 atos.
 *
 * É a mesma cegueira que o eproc já declara em `janela_movimentacoes` ("os 10 últimos eventos
 * públicos"): no banco, uma trilha COMPLETA e uma trilha que a origem não serviu têm exatamente o
 * mesmo formato. A diferença tem de ser DECLARADA, nunca deduzida do vazio.
 */
it('declara que a origem não serviu a trilha, em vez de afirmar zero movimentações', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha_sem_movimentacoes'));

    // A ficha é boa no resto — é justamente o que torna o vazio traiçoeiro.
    expect($ficha['processo'])->toBe('1008315-79.2019.8.26.0019')
        ->and($ficha['apensos'])->toHaveCount(3)
        ->and($ficha['ultimas_movimentacoes'] ?? [])->toBe([])
        ->and($ficha['movimentacoes_nao_servidas'])->toBeTrue()
        // 🔴 NUNCA o campo do eproc: ele liga a oferta da chave do eproc, que num e-SAJ não compra nada.
        ->and($ficha)->not->toHaveKey('janela_movimentacoes');
});

/**
 * ⚠️ A contrapartida: ficha COM a tabela não pode ganhar a declaração. No e-SAJ a janela é o
 * processo inteiro — declarar rasura onde não há faria o cliente desconfiar de dado íntegro.
 */
it('não declara janela rasa na ficha que veio com a tabela de movimentações', function () {
    $ficha = (new ProcessoParser)->ficha(esajFicha('tjsp_cpopg_ficha'));

    expect($ficha['ultimas_movimentacoes'])->not->toBeEmpty()
        ->and($ficha)->not->toHaveKey('movimentacoes_nao_servidas');
});
