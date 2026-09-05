<?php

use App\Models\CartorioDocumentoPedido;
use App\Services\Consultas\Cartorio\ReconciliacaoMatriculaOnr;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\InfoSimplesProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * O casamento que decide se o cliente é estornado ou se o documento é entregue.
 *
 * Cada teste aqui vale dinheiro: casar frouxo entrega a matrícula de um cliente a outro e retém
 * valor por um ato que este lote não pagou; casar de menos joga fora um emolumento já gasto.
 */
// Um único caso toca o banco (o registro que já tem dono). O resto é puro; o custo de migrar aqui
// é menor que o de espalhar a mesma regra por dois arquivos.
uses(RefreshDatabase::class);

beforeEach(function () {
    $this->credencial = ['email' => 'conta@exemplo.com', 'senha' => 'x'];

    $this->imovel = [
        'matricula' => '10142',
        'cartorio' => '1',
        'municipio' => 'Dourados',
        'uf' => 'MS',
    ];

    // A forma real, medida em 2026-08-21: a lista vem ANINHADA em `data[0].pedidos[]`, ao lado de
    // `informacoes_conta`. Ler `data[]` direto devolve um item sem campo nenhum.
    $this->resposta = function (array $pedidos, int $code = 200) {
        return new RespostaProvider('sucesso', 200, [
            'code' => $code,
            'data' => [['informacoes_conta' => ['normalizado_creditos' => 152.26], 'pedidos' => $pedidos]],
        ]);
    };

    $this->pedido = fn (array $over = []) => array_merge([
        'protocolo' => 'VM030158741',
        'data' => now('America/Sao_Paulo')->format('d/m/Y'),
        'matricula' => '10142',
        'cartorio' => '01º - DOURADOS - MS',
        'valor_total' => 'R$ 23,08',
    ], $over);
});

function reconciliador(RespostaProvider $resposta): ReconciliacaoMatriculaOnr
{
    $provider = Mockery::mock(InfoSimplesProvider::class);
    $provider->shouldReceive('consultar')
        ->with('registradores/matric/lista', Mockery::any())
        ->andReturn($resposta);

    return new ReconciliacaoMatriculaOnr($provider);
}

it('acha o protocolo do imóvel pedido hoje', function () {
    $r = reconciliador(($this->resposta)([($this->pedido)()]))
        ->protocoloDe($this->imovel, $this->credencial);

    expect($r)->toBe(['respondeu' => true, 'protocolo' => 'VM030158741']);
});

it('separa "conferi e não tinha" de "não consegui conferir"', function () {
    // Lista vazia É resposta: a conta não tem pedido, logo este não foi protocolado.
    expect(reconciliador(($this->resposta)([]))->protocoloDe($this->imovel, $this->credencial))
        ->toBe(['respondeu' => true, 'protocolo' => null]);

    // Código != 200 é SILÊNCIO. Dizer "nenhum emolumento foi cobrado" em cima disso seria inventar
    // um fato sobre o dinheiro do cliente.
    expect(reconciliador(($this->resposta)([($this->pedido)()], code: 608))->protocoloDe($this->imovel, $this->credencial))
        ->toBe(['respondeu' => false, 'protocolo' => null]);
});

it('não casa pedido de outro imóvel, outro cartório ou outra UF', function (array $over) {
    $r = reconciliador(($this->resposta)([($this->pedido)($over)]))
        ->protocoloDe($this->imovel, $this->credencial);

    expect($r['protocolo'])->toBeNull();
})->with([
    'outra matrícula' => [['matricula' => '11216']],
    'outro cartório' => [['cartorio' => '02º - DOURADOS - MS']],
    'outra UF' => [['cartorio' => '01º - DOURADOS - SP']],
    'outro município' => [['cartorio' => '01º - TAQUARITINGA - SP']],
    'rótulo ilegível' => [['cartorio' => 'Cartório do Centro']],
]);

it('normaliza zeros à esquerda dos dois lados', function () {
    $r = reconciliador(($this->resposta)([($this->pedido)(['matricula' => '010142', 'cartorio' => '1º - DOURADOS - MS'])]))
        ->protocoloDe(['matricula' => '10142', 'cartorio' => '01', 'municipio' => 'Dourados', 'uf' => 'MS'], $this->credencial);

    expect($r['protocolo'])->toBe('VM030158741');
});

it('ignora pedido fora da janela do dia', function () {
    // O bloqueio do ONR dura ~7 dias: um pedido antigo do MESMO imóvel continua listado. Casar com
    // ele reteria o dinheiro desta consulta por um documento que outro lote já pagou.
    $antigo = ($this->pedido)(['data' => now('America/Sao_Paulo')->subDays(4)->format('d/m/Y')]);

    expect(reconciliador(($this->resposta)([$antigo]))->protocoloDe($this->imovel, $this->credencial))
        ->toBe(['respondeu' => true, 'protocolo' => null]);
});

it('ignora protocolo que já tem dono no nosso registro', function () {
    $user = \App\Models\User::factory()->create();

    CartorioDocumentoPedido::create([
        'documento' => 'registradores_matricula',
        'user_id' => $user->id,
        'uf' => 'MS',
        'municipio' => 'Dourados',
        'municipio_slug' => 'dourados',
        'cartorio' => 1,
        'matricula' => '10142',
        'origem' => CartorioDocumentoPedido::ORIGEM_PROTOCOLO,
        'numero_pedido' => 'VM030158741',
        'observado_em' => now(),
    ]);

    expect(reconciliador(($this->resposta)([($this->pedido)()]))->protocoloDe($this->imovel, $this->credencial))
        ->toBe(['respondeu' => true, 'protocolo' => null]);
});

it('recusa quando há mais de um candidato', function () {
    // Dois pedidos do mesmo imóvel na janela, nenhum registrado: escolher um seria sortear de quem
    // é o documento. E a ambiguidade também derruba o `respondeu` — a origem falou, mas não sobre
    // um pedido atribuível.
    $r = reconciliador(($this->resposta)([
        ($this->pedido)(),
        ($this->pedido)(['protocolo' => 'VM030132758']),
    ]))->protocoloDe($this->imovel, $this->credencial);

    expect($r)->toBe(['respondeu' => false, 'protocolo' => null]);
});

it('não pergunta sem matrícula, sem cartório ou sem credencial', function () {
    $provider = Mockery::mock(InfoSimplesProvider::class);
    $provider->shouldNotReceive('consultar');
    $svc = new ReconciliacaoMatriculaOnr($provider);

    expect($svc->protocoloDe(['cartorio' => '1'], $this->credencial)['protocolo'])->toBeNull();
    expect($svc->protocoloDe(['matricula' => '10142'], $this->credencial)['protocolo'])->toBeNull();
    expect($svc->protocoloDe($this->imovel, [])['protocolo'])->toBeNull();
});
