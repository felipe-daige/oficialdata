<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * O resultado da Pesquisa Prévia é o início da cadeia (achar → ler a matrícula → certidão), e até
 * 2026-09-24 ele entregava as matrículas como texto: quem acabou de pagar a prévia precisava ir ao
 * dossiê de `/app/bens` ou redigitar matrícula, UF e cartório no painel para dar o passo seguinte.
 *
 * Cada linha com matrícula passa a trazer as MESMAS ofertas do dossiê (`OfertasPatrimonio`) — link
 * para o painel à la carte com o imóvel preenchido; nada aqui cobra.
 */
uses(RefreshDatabase::class);

// A fila dos testes é síncrona: sem o fake, o job de cotação iria ao portal do RI Digital.
beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

function atalhoPreviaCenario(): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'processado_em' => now(), 'creditos_cobrados' => 27.04, 'fontes_selecionadas' => ['pesquisa_previa_bens'],
    ]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'tipo_pessoa' => 'PF', 'documento' => '01540022838',
        'nome' => 'Lucia', 'ativo' => true,
    ]);

    $itens = [
        // Grafias REAIS da base (2026-09-24) — o nome é tudo o que a prévia diz sobre o local.
        ['uf' => 'MS', 'cartorio' => 'DOURADOS - REGISTRO DE IMÓVEIS DA 1° CIRCUNSCRIÇÃO', 'cns' => '062661', 'matricula' => '9732', 'gerou_ocorrencias' => true],
        ['uf' => 'MS', 'cartorio' => 'DOURADOS - REGISTRO DE IMÓVEIS DA 1° CIRCUNSCRIÇÃO', 'cns' => '062661', 'matricula' => '10142', 'gerou_ocorrencias' => true],
        // Serventia que acusou ocorrência sem devolver o número: há o que ler, não o que pedir.
        ['uf' => 'MS', 'cartorio' => 'RI MARACAJU', 'cns' => '062700', 'matricula' => '', 'gerou_ocorrencias' => true],
    ];

    $bloco = (new PesquisaPreviaBensFonte)->normalizar([
        'protocolo' => 'PB260800071888',
        'cpf_cnpj_pesquisado' => '01540022838',
        'nome_pesquisado' => 'Lucia',
        'total_itens' => count($itens),
        'itens' => $itens,
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'resultado_dados' => $bloco,
        'consultado_em' => now(),
    ]);

    return compact('user', 'lote', 'cliente', 'resultado');
}

function atalhoPreviaLista(ConsultaResultado $resultado): array
{
    $presenter = app(ResultadoDetalhePresenter::class);
    $card = $presenter->blocos($resultado->fresh(), $presenter->esperadasDoPlano(['pesquisa_previa_bens']))[0];

    return collect($card['listas'])->firstWhere('titulo', 'Matrículas encontradas');
}

/**
 * Cotação do RI Digital sem rede: `jaCotado` diz se a taxa está "em cache" e `cotacao` devolve o
 * emolumento (mock parcial — `emolumento`/`prazoTexto` passam por ele). O nº do RI é conferido no
 * snapshot versionado de cartórios (Dourados/MS: 1º e 2º RI).
 */
function atalhoPreviaCotacaoFalsa(bool $cotado = true, float $emolumento = 57.00): void
{
    $mock = Mockery::mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)->makePartial();
    $mock->shouldReceive('cartoriosEmCache')->andReturn(null);
    $mock->shouldReceive('jaCotado')->andReturn($cotado);
    $mock->shouldReceive('cotacao')->andReturn(['valor' => $emolumento, 'prazo' => null]);
    app()->instance(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class, $mock);
}

it('com o cartório identificado e cotado, o botão mostra o preço REAL daquele cartório', function () {
    atalhoPreviaCotacaoFalsa();
    ['user' => $user, 'resultado' => $resultado] = atalhoPreviaCenario();
    $lista = atalhoPreviaLista($resultado);

    expect($lista['linhas'])->toHaveCount(3)
        ->and($lista['acoes'])->toHaveCount(3);

    $acoes = collect($lista['acoes'][0])->keyBy('fonte');
    expect($acoes->keys()->all())->toBe(['registradores_matricula', 'registradores_certidao'])
        ->and($acoes['registradores_matricula']['rotulo'])->toBe('Cotar visualização')
        ->and($acoes['registradores_certidao']['rotulo'])->toBe('Cotar certidão');

    $alvo = ['documento' => '01540022838', 'imovel_uf' => 'MS', 'imovel_municipio' => 'DOURADOS',
        'imovel_cartorio' => 1, 'imovel_matricula' => '9732'];
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    foreach (['registradores_matricula', 'registradores_certidao'] as $fonte) {
        $real = $catalogo->precificar([$fonte], $user->id, $alvo)['precos'][$fonte];

        // O preço da tela É o do checkout, e carrega o emolumento cotado (R$ 57) — não o piso.
        expect($acoes[$fonte]['preco_label'])->toBe(\App\Support\Dinheiro::brl($real))
            ->and($real)->toBeGreaterThan(57.0);
    }

    parse_str((string) parse_url($acoes['registradores_matricula']['url'], PHP_URL_QUERY), $q);
    expect(parse_url($acoes['registradores_matricula']['url'], PHP_URL_PATH))->toBe('/app/consultas')
        ->and($q['fonte'])->toBe('registradores_matricula')
        ->and($q['documento'])->toBe('01540022838')
        ->and($q['imovel_matricula'])->toBe('9732')
        ->and($q['imovel_uf'])->toBe('MS')
        ->and($q['imovel_municipio'])->toBe('DOURADOS')
        ->and($q['imovel_cartorio'])->toBe('1');

    parse_str((string) parse_url($lista['acoes'][1][0]['url'], PHP_URL_QUERY), $q2);
    expect($q2['imovel_matricula'])->toBe('10142');

    \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\CotarCartoriosRiJob::class);
});

it('cotação fora do cache: o piso MEDIDO com "a partir de", e a cotação na fila', function () {
    atalhoPreviaCotacaoFalsa(cotado: false);
    ['resultado' => $resultado] = atalhoPreviaCenario();

    $acao = collect(atalhoPreviaLista($resultado)['acoes'][0])->firstWhere('fonte', 'registradores_certidao');
    $piso = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe('registradores_certidao', ['documento' => '01540022838']);

    expect($acao['preco_label'])->toBe('a partir de '.\App\Support\Dinheiro::brl($piso));
    \Illuminate\Support\Facades\Queue::assertPushed(
        \App\Jobs\CotarCartoriosRiJob::class,
        fn ($job) => $job->locais === [['uf' => 'MS', 'municipio' => 'DOURADOS', 'numero' => 1]],
    );
});

it('ordinal que não existe no município não vira pedido: piso, sem cartório no link', function () {
    atalhoPreviaCotacaoFalsa();
    ['resultado' => $resultado] = atalhoPreviaCenario();
    // O nome diz "7º", e Dourados só tem o 1º e o 2º RI: chutar protocolaria no errado.
    $dados = $resultado->resultado_dados;
    $dados['pesquisa_previa_bens']['imoveis'][0]['cartorio'] = 'DOURADOS - REGISTRO DE IMÓVEIS DA 7° CIRCUNSCRIÇÃO';
    $resultado->update(['resultado_dados' => $dados]);

    $acao = collect(atalhoPreviaLista($resultado)['acoes'][0])->firstWhere('fonte', 'registradores_certidao');
    parse_str((string) parse_url($acao['url'], PHP_URL_QUERY), $q);

    expect($acao['preco_label'])->toStartWith('a partir de ')
        ->and($q)->not->toHaveKey('imovel_municipio')
        ->and($q)->not->toHaveKey('imovel_cartorio');
});

it('o "a partir de" das duas fontes é o MENOR emolumento medido no país, não uma praça escolhida', function () {
    $preco = app(\App\Services\Consultas\Cartorio\PrecoDocumentoCartorio::class);
    $padrao = \App\Support\Consultas\MargemOnrResolver::PADRAO_PCT;

    foreach ([
        'visualizacao' => \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte::class,
        'certidao' => \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte::class,
    ] as $servico => $classe) {
        $medidos = collect(\App\Services\Consultas\Cartorio\EmolumentosOnr::ufs())
            ->flatMap(fn ($uf) => array_column((array) $uf['municipios'], $servico))
            ->filter(fn ($v) => is_numeric($v) && $v > 0);

        expect($medidos)->not->toBeEmpty()
            ->and(app($classe)->precoReferencia())->toBe(\App\Support\Consultas\PrecoOnr::detalhar($servico === 'visualizacao' ? 'registradores_matricula' : 'registradores_certidao', (float) $medidos->min(), 0.48)['total']);
    }
});

it('linha sem matrícula não oferece pedido — não há o que protocolar', function () {
    ['resultado' => $resultado] = atalhoPreviaCenario();

    expect(atalhoPreviaLista($resultado)['acoes'][2])->toBe([]);
});

it('documento já comprado vira atalho para abrir, e o outro produto continua à venda', function () {
    ['lote' => $lote, 'cliente' => $cliente, 'resultado' => $resultado] = atalhoPreviaCenario();

    $loteCompra = ConsultaLote::create([
        'user_id' => $lote->user_id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 60, 'fontes_selecionadas' => ['registradores_matricula'],
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $loteCompra->id,
        'cliente_id' => $cliente->id,
        'status' => 'sucesso',
        'resultado_dados' => [
            'registradores_matricula' => [
                'status_consulta' => 'SUCESSO',
                'identificadores' => ['matricula' => '9732'],
                'comprovante_arquivo' => 'comprovantes/1/matricula-9732.pdf',
            ],
        ],
        'consultado_em' => now(),
    ]);

    $acoes = collect(atalhoPreviaLista($resultado)['acoes'][0])->keyBy('fonte');

    expect($acoes['registradores_matricula']['estado'])->toBe('comprado')
        ->and($acoes['registradores_matricula']['rotulo'])->toBe('Abrir visualização')
        ->and($acoes['registradores_matricula']['url'])->toContain('preview=1')
        ->and($acoes['registradores_certidao']['estado'])->toBe('cotar');

    // A matrícula vizinha não herda a compra da 9732.
    $vizinha = collect(atalhoPreviaLista($resultado)['acoes'][1])->keyBy('fonte');
    expect($vizinha['registradores_matricula']['estado'])->toBe('cotar');
});

it('a tela do lote desenha os botões dentro da linha da matrícula', function () {
    ['user' => $user, 'lote' => $lote] = atalhoPreviaCenario();

    $html = $this->actingAs($user)->get('/app/consulta/lote/'.$lote->id)->assertOk()->getContent();

    expect($html)->toContain('data-previa-atalho')
        ->and($html)->toContain('Cotar visualização')
        ->and($html)->toContain('Cotar certidão')
        ->and($html)->toContain('imovel_matricula=9732');
});

/** Resultado da prévia com N matrículas de um cartório só (lote 1174: 1.810 linhas, 13,8 s de tela). */
function previaComMatriculas(int $n): array
{
    ['user' => $user, 'resultado' => $resultado] = atalhoPreviaCenario();
    $resultado->update(['resultado_dados' => (new PesquisaPreviaBensFonte)->normalizar([
        'protocolo' => 'PB-TESTE', 'cpf_cnpj_pesquisado' => '01540022838', 'nome_pesquisado' => 'Lucia',
        'total_itens' => $n,
        'itens' => array_map(fn (int $i) => [
            'uf' => 'MS', 'cartorio' => '=SOMA(1) RI DOURADOS', 'cns' => '062661',
            'matricula' => (string) (500000 + $i), 'gerou_ocorrencias' => true,
        ], range(1, $n)),
    ])]);

    return [$user, $resultado->fresh()];
}

it('lista longa: a tela escreve 300 matrículas, diz o total e oferece a planilha inteira', function () {
    atalhoPreviaCotacaoFalsa();
    [$user, $resultado] = previaComMatriculas(350);
    $presenter = app(ResultadoDetalhePresenter::class);
    $card = $presenter->blocos($resultado, $presenter->esperadasDoPlano(['pesquisa_previa_bens']))[0];
    $lista = collect($card['listas'])->first(fn ($l) => str_starts_with($l['titulo'], 'Matrículas encontradas'));

    expect($lista['titulo'])->toBe('Matrículas encontradas: primeiras 300 de 350')
        ->and($lista['linhas'])->toHaveCount(300)
        ->and($lista['acoes'])->toHaveCount(300)
        ->and($lista['planilha']['total'])->toBe(350);

    $this->actingAs($user)->get('/app/consulta/lote/'.$resultado->consulta_lote_id)->assertOk()
        ->assertSee('data-planilha-completa', false)
        ->assertSee('Baixar planilha com as 350 matrículas');

    $csv = $this->actingAs($user)->get($lista['planilha']['url'])->assertOk()->streamedContent();
    expect(substr_count($csv, "\n"))->toBe(351)
        ->and($csv)->toContain('500350')
        // Texto iniciado por operador não pode virar fórmula ao abrir.
        ->and($csv)->toContain("'=SOMA(1)");
});

it('a planilha é só do dono e só da Pesquisa Prévia', function () {
    atalhoPreviaCotacaoFalsa();
    [$user, $resultado] = previaComMatriculas(301);
    $url = fn (string $fonte) => route('app.consulta.comprovante', ['resultado' => $resultado->id, 'fonte' => $fonte, 'planilha' => 1], false);

    $this->actingAs(User::factory()->create())->get($url('pesquisa_previa_bens'))->assertNotFound();
    $resultado->update(['resultado_dados' => $resultado->resultado_dados + ['cndt' => ['imoveis' => [['matricula' => '1']]]]]);
    $this->actingAs($user)->get($url('cndt'))->assertNotFound();
});

it('lista de até 300 matrículas segue inteira e sem planilha', function () {
    atalhoPreviaCotacaoFalsa();
    [, $resultado] = previaComMatriculas(300);

    expect(atalhoPreviaLista($resultado)['linhas'])->toHaveCount(300)
        ->and(atalhoPreviaLista($resultado))->not->toHaveKey('planilha');
});
