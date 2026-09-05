<?php

use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Roda contra o HTML REAL da página de taxas, capturado em 2026-08-11 e guardado em
 * `tests/Fixtures/ridigital/`. Fixture em vez de mock artesanal porque a cascata WebForms é o que
 * ela é — `__VIEWSTATE` de verdade, `<option>` com entidade HTML, dropdown que só aparece depois do
 * postback anterior. Um mock inventado passaria em cima de suposições e quebraria na origem.
 *
 * A cotação vale 23,08 para o 1º RI de Taquaritinga/SP — o MESMO valor que o portal debitou do
 * nosso saldo no pedido real `VM030132758`. É esse casamento que torna a cotação confiável para
 * precificar antes de protocolar.
 */
beforeEach(function () {
    Cache::flush();
});

function fixtureRi(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/ridigital/{$nome}.html"));
}

/**
 * Encadeia as respostas na ordem exata da cascata: GET, serviço, estado, cidade, cartório, botão.
 *
 * Semeia junto a lista de municípios da UF. `emolumento()` a consulta ANTES de gastar os 5
 * postbacks — município fora do cadastro é recusado na hora, em vez de custar ~4,6 s para falhar
 * no 3º passo. Sem o seed, essa consulta comeria os dois primeiros itens da sequência e a cascata
 * receberia o HTML errado em cada passo.
 */
function fakeCascataRiDigital(string $uf = 'SP', array $municipios = ['TAQUARITINGA', 'SÃO PAULO']): void
{
    // Os DOIS serviços: a lista é cacheada por serviço (as coberturas são diferentes de verdade),
    // e o fluxo sob teste pode entrar por qualquer um dos dois documentos.
    foreach (CotacaoRiDigital::SERVICOS_MEDIDOS as $servico) {
        Cache::put(CotacaoRiDigital::chaveCacheMunicipios($uf, $servico), $municipios, now()->addHour());
    }

    Http::fake(['ridigital.org.br/*' => Http::sequence()
        ->push(fixtureRi('taxas'), 200)         // GET inicial
        ->push(fixtureRi('taxas3'), 200)        // ddlServicos = Visualização
        ->push(fixtureRi('taxas_sp'), 200)      // ddlEstado = São Paulo
        ->push(fixtureRi('taxas_taq'), 200)     // ddlCidade = Taquaritinga
        ->push(fixtureRi('taxas_preco'), 200)   // ddlCartorio = 01º RI
        ->push(fixtureRi('taxas_result'), 200), // btnConsultar
    ]);
}

it('cota o emolumento real do cartório pela cascata da página pública', function () {
    fakeCascataRiDigital();

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquaritinga', 1))->toBe(23.08);
});

it('casa o município ignorando acento e caixa — a página grita em maiúscula', function () {
    fakeCascataRiDigital();

    // A página lista "TAQUARITINGA"; o usuário digita como quiser.
    expect(app(CotacaoRiDigital::class)->emolumento('sp', 'taquaritinga', 1))->toBe(23.08);
});

/**
 * O cartório vem como "01º RI - TAQUARITINGA - SP" e o contrato do `matric/pedido` manda inteiro.
 * Casar pelo texto inteiro exigiria adivinhar a grafia da serventia; casa-se pelo ordinal.
 */
it('encontra o cartório pelo ordinal, com o zero à esquerda da página', function () {
    fakeCascataRiDigital();

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquaritinga', 1))->toBe(23.08);
});

it('devolve null para cartório que não existe no município — sem chutar preço', function () {
    fakeCascataRiDigital();

    // Taquaritinga tem 1 RI só; o 9º não existe.
    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquaritinga', 9))->toBeNull();
});

/**
 * As capitais aparecem como "SÃO PAULO - CAPITAL" / "RIO DE JANEIRO - CAPITAL". Casar só por
 * igualdade exata deixava de fora justamente os municípios de maior volume — pego em 2026-08-11 ao
 * cotar as capitais de verdade, depois que Campinas e Taquaritinga já funcionavam.
 */
it('casa a capital, que a página lista com sufixo " - CAPITAL"', function () {
    fakeCascataRiDigital();

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'São Paulo', 1))->toBe(23.08);
});

it('não confunde a capital com município homônimo de outro estado', function () {
    // "SÃO PAULO - CAPITAL" não pode ser casada por quem pediu "São Paulo do Potengi".
    fakeCascataRiDigital();

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'São Paulo do Potengi', 1))->toBeNull();
});

it('devolve null para município fora da lista', function () {
    fakeCascataRiDigital();

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Cidade Que Não Existe', 1))->toBeNull();
});

it('devolve null quando a origem cai, em vez de inventar valor', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 500)]);

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquaritinga', 1))->toBeNull();
});

/**
 * Página de resultado com mais de um valor monetário significa que não dá para saber qual é o
 * emolumento do serviço pedido. Adivinhar aqui é cobrar errado ou pagar do próprio bolso.
 */
it('recusa resultado ambíguo com vários valores', function () {
    Http::fake(['ridigital.org.br/*' => Http::sequence()
        ->push(fixtureRi('taxas'), 200)
        ->push(fixtureRi('taxas3'), 200)
        ->push(fixtureRi('taxas_sp'), 200)
        ->push(fixtureRi('taxas_taq'), 200)
        ->push(fixtureRi('taxas_preco'), 200)
        ->push('<html><body><table><tr><td>Visualização</td><td>23,08</td></tr>'
            .'<tr><td>Outro serviço</td><td>76,54</td></tr></table></body></html>', 200),
    ]);

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquaritinga', 1))->toBeNull();
});

it('cacheia a cotação — a tabela é fixada por lei, não muda entre dois pedidos', function () {
    fakeCascataRiDigital();

    $cotacao = app(CotacaoRiDigital::class);
    expect($cotacao->emolumento('SP', 'Taquaritinga', 1))->toBe(23.08);
    // A sequence acabou: se houvesse segunda cascata, o fake estouraria ou devolveria vazio.
    expect($cotacao->emolumento('SP', 'Taquaritinga', 1))->toBe(23.08);

    Http::assertSentCount(6);
});

/**
 * O ganho que este teste guarda é de TEMPO, não de correção: a cascata falharia igual, só que
 * ~4,6 s depois, com o usuário esperando um erro cujo desfecho já era conhecido antes de sair a
 * primeira requisição.
 */
it('recusa município fora do cadastro sem gastar a cascata', function () {
    Cache::put(CotacaoRiDigital::chaveCacheMunicipios('SP'), ['TAQUARITINGA'], now()->addHour());
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquatiringa', 1))->toBeNull();

    Http::assertNothingSent();
});

it('ainda tenta cotar quando a lista de municípios não pôde ser carregada', function () {
    // Lista vazia = portal fora do ar, não "município inexistente". Afirmar o contrário deixaria a
    // fonte indisponível para TODO cartório sempre que a listagem falhasse.
    //
    // 🔴 A semeadura vem DEPOIS do `fakeCascataRiDigital()`: o helper também escreve nessa chave
    // (com a lista cheia), então semear antes fazia o teste passar pelo caminho NORMAL — e ele
    // seguiria verde mesmo se o guard `$conhecidos !== []` fosse removido, que é justamente o que
    // impede uma listagem fora do ar de marcar todo município como inexistente.
    fakeCascataRiDigital();
    Cache::put(CotacaoRiDigital::chaveCacheMunicipios('SP'), [], now()->addHour());

    expect(app(CotacaoRiDigital::class)->emolumento('SP', 'Taquaritinga', 1))->toBe(23.08);
});

/**
 * Guarda o TTL curto da lista vazia: com `Cache::remember` + `put` incondicional, o `put` rodava
 * também nos HITS e empurrava a expiração a cada chamada. Como o autocomplete dispara a cada tecla,
 * a entrada vazia se renovava para sempre e o portal nunca voltava a ser consultado — o
 * autocomplete e a dica de "município não existe" ficavam mortos muito depois de o portal voltar.
 *
 * Mede o contrato da correção: leitura que ACERTA o cache não regrava nada.
 */
it('não estica o cache da lista vazia a cada consulta', function () {
    Cache::shouldReceive('get')->once()->with(CotacaoRiDigital::chaveCacheMunicipios('SP'))->andReturn([]);
    Cache::shouldReceive('put')->never();

    expect(app(CotacaoRiDigital::class)->municipios('SP'))->toBe([]);
});

/**
 * Regressão do curto-circuito: ele conferia o município contra a lista da VISUALIZAÇÃO mesmo
 * cotando a CERTIDÃO. Como as coberturas são diferentes de verdade (o Amapá tem 1 município na
 * visualização e 15 na certidão), o inteiro teor era recusado antes de qualquer requisição nos 257
 * municípios que só ele atende — sem preço, o gate deixava a fonte insendável onde ela é a única
 * que funciona.
 */
it('não recusa a certidão pelo cadastro da visualização', function () {
    Cache::put(CotacaoRiDigital::chaveCacheMunicipios('AP', CotacaoRiDigital::SERVICO_VISUALIZACAO), ['LARANJAL DO JARI'], now()->addHour());
    Cache::put(CotacaoRiDigital::chaveCacheMunicipios('AP', CotacaoRiDigital::SERVICO_CERTIDAO), ['LARANJAL DO JARI', 'MACAPÁ'], now()->addHour());
    Http::fake(['ridigital.org.br/*' => Http::response(fixtureRi('taxas'), 200)]);

    app(CotacaoRiDigital::class)->emolumento('AP', 'Macapá', 1, CotacaoRiDigital::SERVICO_CERTIDAO);

    // O que importa é ter SAÍDO do curto-circuito: a cotação em si falha aqui porque a fixture é
    // de São Paulo, e falhar cotando é o desfecho seguro (nunca chuta preço).
    Http::assertSent(fn () => true);
});

it('continua recusando sem cascata o município que o serviço pedido não atende', function () {
    Cache::put(CotacaoRiDigital::chaveCacheMunicipios('AP', CotacaoRiDigital::SERVICO_VISUALIZACAO), ['LARANJAL DO JARI'], now()->addHour());
    Http::fake(['ridigital.org.br/*' => Http::response('', 200)]);

    expect(app(CotacaoRiDigital::class)->emolumento('AP', 'Macapá', 1))->toBeNull();

    Http::assertNothingSent();
});

/**
 * ── O rol de cartórios do município (2026-08-30) ────────────────────────────────────────────────
 *
 * Existe para o campo "Cartório (nº do RI)" parar de ser caixa de número às cegas. Errar o ordinal
 * não devolve erro: devolve a matrícula de OUTRO cartório, paga com emolumento que não estorna.
 *
 * A cascata é de 3 postbacks (serviço → estado → cidade), não 5 — não há `btnConsultar`, não há
 * preço, não há custo. É leitura do mesmo dropdown que a cotação já lê no 4º passo.
 */
function fakeDropdownCartorios(): void
{
    Http::fake(['ridigital.org.br/*' => Http::sequence()
        ->push(fixtureRi('taxas'), 200)      // GET inicial
        ->push(fixtureRi('taxas3'), 200)     // ddlServicos
        ->push(fixtureRi('taxas_sp'), 200)   // ddlEstado
        ->push(fixtureRi('taxas_taq'), 200), // ddlCidade → traz o ddlCartorio
    ]);
}

it('lista os cartórios do município com o ordinal que o pedido recebe', function () {
    fakeDropdownCartorios();

    expect(app(CotacaoRiDigital::class)->cartorios('SP', 'Taquaritinga'))
        ->toBe([['numero' => 1, 'rotulo' => '01º RI - TAQUARITINGA - SP']]);
});

/**
 * O `numero` é o que vai no `cartorio` do `matric/pedido`; o `rotulo` é só o que a tela mostra.
 * Se o ordinal saísse com o zero da página ("01"), o pedido levaria uma string que a origem
 * recusa com 607 FATURADO — o mesmo motivo pelo qual `opcaoCartorio()` já normaliza.
 */
it('tira o zero à esquerda do ordinal, que a página escreve e o contrato não aceita', function () {
    fakeDropdownCartorios();

    $cartorios = app(CotacaoRiDigital::class)->cartorios('SP', 'Taquaritinga');

    expect($cartorios[0]['numero'])->toBeInt()->toBe(1)
        ->and($cartorios[0]['rotulo'])->toStartWith('01º');
});

it('não devolve a opção "Selecione..." como se fosse cartório', function () {
    fakeDropdownCartorios();

    expect(app(CotacaoRiDigital::class)->cartorios('SP', 'Taquaritinga'))->toHaveCount(1);
});

it('cacheia o rol — o dropdown do ONR não muda entre dois preenchimentos', function () {
    fakeDropdownCartorios();

    $servico = app(CotacaoRiDigital::class);
    $servico->cartorios('SP', 'Taquaritinga');
    $servico->cartorios('SP', 'Taquaritinga');

    // 4 requisições, não 8: a segunda chamada sai do cache.
    Http::assertSentCount(4);
});

/**
 * Município fora da UF não existe no `ddlCidade`, então a cascata para no 3º passo. Devolver lista
 * vazia (e não erro) é o que mantém o campo em texto livre — travar a venda porque o autocomplete
 * não respondeu seria pior que a adivinhação que ele substitui.
 */
it('devolve lista vazia quando o município não está no dropdown', function () {
    fakeDropdownCartorios();

    expect(app(CotacaoRiDigital::class)->cartorios('SP', 'Macapá'))->toBe([]);
});

it('devolve lista vazia quando a origem cai, sem propagar exceção', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 500)]);

    expect(app(CotacaoRiDigital::class)->cartorios('SP', 'Taquaritinga'))->toBe([]);
});

/**
 * Mesma regra da lista de municípios: portal mudo por minutos não pode deixar o campo sem lista
 * até a semana que vem. Vazio vive 15 minutos, lista boa vive a semana.
 */
it('não guarda a lista vazia pela semana inteira', function () {
    Http::fake(['ridigital.org.br/*' => Http::response('', 500)]);

    // Mesma técnica do teste irmão da lista de municípios: a expiração é verificada no `put`, não
    // por viagem no tempo — o store de teste não expira sozinho e o assert viraria falso-negativo.
    Cache::shouldReceive('get')->once()->andReturn(null);
    Cache::shouldReceive('put')->once()->withArgs(function ($chave, $valor, $expira) {
        return $valor === [] && $expira->lessThanOrEqualTo(now()->addMinutes(16));
    });

    expect(app(CotacaoRiDigital::class)->cartorios('SP', 'Taquaritinga'))->toBe([]);
});

it('guarda o rol bom pela semana, que é o que torna o campo instantâneo', function () {
    fakeDropdownCartorios();

    Cache::shouldReceive('get')->once()->andReturn(null);
    Cache::shouldReceive('put')->once()->withArgs(function ($chave, $valor, $expira) {
        return $valor !== [] && $expira->greaterThan(now()->addHours(24));
    });

    expect(app(CotacaoRiDigital::class)->cartorios('SP', 'Taquaritinga'))->toHaveCount(1);
});

/**
 * O serviço entra na CHAVE do cache pelo mesmo motivo da lista de municípios: a cobertura da
 * certidão de inteiro teor não é a da visualização, e servir uma pela outra esconde cartório que
 * atende — foi o defeito dos 257 municípios do inteiro teor.
 */
it('separa o cache por serviço, para uma cobertura não servir a outra', function () {
    expect(CotacaoRiDigital::chaveCacheCartorios('SP', 'Taquaritinga', CotacaoRiDigital::SERVICO_VISUALIZACAO))
        ->not->toBe(CotacaoRiDigital::chaveCacheCartorios('SP', 'Taquaritinga', CotacaoRiDigital::SERVICO_CERTIDAO));
});

it('normaliza UF e município na chave, para caixa e espaço não criarem duas entradas', function () {
    expect(CotacaoRiDigital::chaveCacheCartorios('sp', ' taquaritinga '))
        ->toBe(CotacaoRiDigital::chaveCacheCartorios('SP', 'TAQUARITINGA'));
});
