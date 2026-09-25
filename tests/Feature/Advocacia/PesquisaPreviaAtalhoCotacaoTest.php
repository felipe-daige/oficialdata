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
 * Cotação do RI Digital sem rede: a lista de cartórios e a taxa "em cache" são as que o teste
 * declara. `emolumento`/`prazoTexto` passam pelo `cotacao()` stubado (mock parcial).
 *
 * @param  array<string, list<int>>  $cartoriosPorMunicipio  "UF|MUNICÍPIO" => ordinais
 */
function atalhoPreviaCotacaoFalsa(array $cartoriosPorMunicipio, bool $cotado = true, float $emolumento = 57.00): void
{
    $mock = Mockery::mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)->makePartial();
    $mock->shouldReceive('cartoriosEmCache')->andReturnUsing(function ($uf, $municipio) use ($cartoriosPorMunicipio) {
        $numeros = $cartoriosPorMunicipio[mb_strtoupper($uf.'|'.$municipio)] ?? null;

        return $numeros === null ? null : array_map(fn ($n) => ['numero' => $n, 'rotulo' => $n.'º RI'], $numeros);
    });
    $mock->shouldReceive('jaCotado')->andReturn($cotado);
    $mock->shouldReceive('cotacao')->andReturn(['valor' => $emolumento, 'prazo' => null]);
    app()->instance(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class, $mock);
}

it('com o cartório identificado, o botão mostra o preço REAL daquele cartório — nunca o piso', function () {
    atalhoPreviaCotacaoFalsa(['MS|DOURADOS' => [1, 2], 'MS|MARACAJU' => [1]]);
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
            ->and($real)->toBeGreaterThan(57.0)
            ->and($acoes[$fonte]['preco_label'])->not->toContain('a partir de');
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

    \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\CotarMatriculasPreviaJob::class);
});

it('cotação fora do cache: sem número na tela e o job de cotação na fila', function () {
    atalhoPreviaCotacaoFalsa(['MS|DOURADOS' => [1, 2]], cotado: false);
    ['resultado' => $resultado] = atalhoPreviaCenario();

    $acao = collect(atalhoPreviaLista($resultado)['acoes'][0])->firstWhere('fonte', 'registradores_certidao');

    expect($acao['preco_label'])->toBeNull()
        ->and($acao['preco_nota'])->toBe('calculando o preço deste cartório');
    \Illuminate\Support\Facades\Queue::assertPushed(
        \App\Jobs\CotarMatriculasPreviaJob::class,
        fn ($job) => $job->resultadoId === $resultado->id,
    );
});

it('ordinal que não existe no município não vira pedido: sem número, sem cartório no link', function () {
    // O nome diz "1º", mas Dourados, nesta lista, só tem o 2º: chutar protocolaria no errado.
    atalhoPreviaCotacaoFalsa(['MS|DOURADOS' => [2]]);
    ['resultado' => $resultado] = atalhoPreviaCenario();

    $acao = collect(atalhoPreviaLista($resultado)['acoes'][0])->firstWhere('fonte', 'registradores_certidao');
    parse_str((string) parse_url($acao['url'], PHP_URL_QUERY), $q);

    expect($acao['preco_label'])->toBeNull()
        ->and($acao['preco_nota'])->toBe('preço conforme o cartório')
        ->and($q)->not->toHaveKey('imovel_municipio');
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
