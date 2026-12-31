<?php

use App\Models\ConsultaLote;
use App\Services\Consultas\Cartorio\ServentiaPorCns;
use App\Services\Relatorios\ComposicaoImovel;
use App\Services\Relatorios\ConferenciaVendedor;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\SemaforoImovel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

require_once __DIR__.'/../../Support/RelatorioRuralHelpers.php';

beforeEach(fn () => prepararRelatorioRural());

it('compõe mapa, consultas por proprietário, CPR registrada e CCIR quando informado', function (bool $registrada, bool $ccir) {
    if ($registrada) {
        registrarFonteRuralFalsa(ComposicaoImovel::CPR);
    }
    $pedido = abrirRelatorioRural('garantia', $ccir);
    $composicao = $pedido->composicao;
    $alvos = $composicao['terra_lotes'];
    $lotePessoa = data_get($composicao, 'pessoas.0.lotes.0');

    expect(array_keys($alvos))->toEqualCanonicalizing([ComposicaoImovel::MAPA_TERRA, ...($ccir ? [ComposicaoImovel::CCIR] : [])])
        ->and(ConsultaLote::findOrFail($lotePessoa)->fontes_selecionadas)->toBe([
            ...ComposicaoImovel::PROPRIETARIO_GARANTIA, ...($registrada ? [ComposicaoImovel::CPR] : []),
        ]);
    if ($registrada) {
        gravarResultadoRural($lotePessoa, [ComposicaoImovel::CPR => [
            'status_consulta' => 'SUCESSO', 'cedulas' => [['situacao' => 'Em aberto', 'imovel' => ['car' => RURAL_CAR]]],
        ]]);
    }
    if ($ccir) {
        $cartorios = Mockery::mock(ServentiaPorCns::class);
        $cartorios->shouldReceive('resolver')->with('012345')->andReturn(['nome' => '1º RI de Campo Grande', 'cidade' => 'Campo Grande', 'uf' => 'MS', 'cartorio' => 1]);
        app()->instance(ServentiaPorCns::class, $cartorios);
        gravarResultadoRural($alvos[ComposicaoImovel::CCIR], ['sncr_ccir_direta' => [
            'status_consulta' => 'SUCESSO',
            'dados' => ['situacao_ccir' => 'CCIR Quitado', 'situacao_pagamento' => 'Quitado', 'registros' => [
                ['matricula' => '555', 'cns_oficio' => '12345'],
                ['matricula' => '1234', 'cns_oficio' => '12345'],
            ]],
        ]]);
    }
    $dados = app(MontarRelatorioImovel::class)->dados($pedido);
    $cores = array_column($dados['terra']['perguntas'], 'cor', 'chave');
    expect($cores['outra_cpr'])->toBe($registrada ? 'vermelho' : 'cinza')
        ->and($cores['ccir'])->toBe($ccir ? 'verde' : 'cinza')
        ->and(in_array('O CCIR cita outras matrículas: confira se a garantia cobre todas', $dados['terra']['antes_de_assinar'], true))->toBe($ccir);
    Http::assertNothingSent();
})->with([[false, false], [true, false], [false, true], [true, true]]);

it('avalia as seis perguntas de garantia rural', function (array $fatos, string $pergunta, string $cor, string $semaforo) {
    $parecer = (new SemaforoImovel)->avaliar(array_replace_recursive(ruralSemApontamentos('garantia'), $fatos));
    expect(array_column($parecer['perguntas'], 'chave'))->toBe(['dono', 'onus', 'outra_cpr', 'impedimentos', 'indisponibilidade', 'ccir'])
        ->and(array_column($parecer['perguntas'], 'cor', 'chave')[$pergunta])->toBe($cor)
        ->and($parecer['cor'])->toBe($semaforo);
})->with([
    'matrícula confere' => [[], 'dono', 'verde', 'verde'],
    'matrícula diverge' => [['conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_CONFERE]]]], 'dono', 'vermelho', 'vermelho'],
    'hipoteca' => [['onus_vigentes' => [['tipo' => 'hipoteca']]], 'onus', 'amarelo', 'amarelo'],
    'alienação fiduciária' => [['onus_vigentes' => [['tipo' => 'alienacao_fiduciaria']]], 'onus', 'amarelo', 'amarelo'],
    'cédula registrada' => [['onus_vigentes' => [['tipo' => 'cedula']]], 'onus', 'amarelo', 'amarelo'],
    'CPRs vazias' => [[], 'outra_cpr', 'verde', 'verde'],
    'CPR quitada' => [['vendedores' => [['cpr' => ['cedulas' => [['situacao' => 'Quitada', 'imovel' => RURAL_IMOVEL]]]]]], 'outra_cpr', 'verde', 'verde'],
    'CPR em aberto na matrícula e cartório' => [['vendedores' => [['cpr' => ['cedulas' => [['situacao' => 'Em aberto', 'imovel' => RURAL_IMOVEL]]]]]], 'outra_cpr', 'vermelho', 'vermelho'],
    'CPR em aberto no mesmo CAR' => [['vendedores' => [['cpr' => ['cedulas' => [['situacao' => 'Em aberto', 'imovel' => ['car' => strtolower(RURAL_CAR)]]]]]]], 'outra_cpr', 'vermelho', 'vermelho'],
    'matrícula com mesmo número em outro cartório' => [['vendedores' => [['cpr' => ['cedulas' => [['situacao' => 'Em aberto', 'imovel' => ['cartorio' => '2'] + RURAL_IMOVEL]]]]]], 'outra_cpr', 'verde', 'verde'],
    'CPR em aberto sem imóvel identificado' => [['vendedores' => [['cpr' => ['cedulas' => [['situacao' => 'Em aberto']]]]]], 'outra_cpr', 'amarelo', 'amarelo'],
    'CPR sem situação' => [['vendedores' => [['cpr' => ['cedulas' => [['imovel' => RURAL_IMOVEL]]]]]], 'outra_cpr', 'cinza', 'amarelo'],
    'embargo no mapa' => [['mapa_bruto' => ['temas' => ['embargos' => ['total' => 1]]]], 'impedimentos', 'vermelho', 'vermelho'],
    'embargo por documento sem confirmação de área' => [['vendedores' => [['ambiental' => ['resumo' => ['embargos' => 1]]]]], 'impedimentos', 'amarelo', 'amarelo'],
    'terra indígena' => [['mapa_bruto' => ['temas' => ['terras_indigenas' => ['total' => 1]]]], 'impedimentos', 'vermelho', 'vermelho'],
    'UC de proteção integral' => [['mapa_bruto' => ['temas' => ['ucs' => ['feicoes' => [['categoria' => 'Parque Estadual']]]]]], 'impedimentos', 'vermelho', 'vermelho'],
    'UC de uso sustentável' => [['mapa_bruto' => ['temas' => ['ucs' => ['feicoes' => [['categoria' => 'Área de Proteção Ambiental']]]]]], 'impedimentos', 'verde', 'verde'],
    'trabalho escravo' => [['vendedores' => [['linhas' => ['sit_trabalho_escravo' => ['situacao' => LeitorResultados::POSITIVA]]]]], 'impedimentos', 'vermelho', 'vermelho'],
    'CAR cancelado' => [['mapa_bruto' => ['imovel' => ['situacao_car' => 'CA']]], 'impedimentos', 'vermelho', 'vermelho'],
    'fonte de sanção não consultada' => [['vendedores' => [['linhas' => ['sit_trabalho_escravo' => ['situacao' => LeitorResultados::NAO_CONSULTADA]]]]], 'impedimentos', 'cinza', 'amarelo'],
    'indisponibilidade' => [['onus_vigentes' => [['tipo' => 'indisponibilidade']]], 'indisponibilidade', 'vermelho', 'vermelho'],
    'penhora vigente' => [['onus_vigentes' => [['tipo' => 'penhora']]], 'indisponibilidade', 'vermelho', 'vermelho'],
    'CCIR quitado' => [[], 'ccir', 'verde', 'verde'],
    'CCIR emitido sem quitação' => [['ccir_resultado' => ['situacao_pagamento' => 'Pendente']], 'ccir', 'amarelo', 'amarelo'],
    'CCIR recusado pelo Incra' => [['ccir_resultado' => ['divergente' => true]], 'ccir', 'amarelo', 'amarelo'],
    'CCIR informado sem resposta' => [['ccir_resultado' => ['encontrado' => false]], 'ccir', 'cinza', 'amarelo'],
]);

it('deixa CPR sem fonte e CCIR sem entrada em cinza sem acender o semáforo', function () {
    $fatos = array_replace_recursive(ruralSemApontamentos('garantia'), [
        'cpr_registrada' => false, 'vendedores' => [['cpr' => null]],
        'ccir_resultado' => ['encontrado' => false], 'papeis' => ['ccir' => ['informado' => false]],
    ]);
    $motor = new SemaforoImovel;
    $parecer = $motor->avaliar($fatos);
    expect(array_column($parecer['perguntas'], 'cor', 'chave'))->toMatchArray(['outra_cpr' => 'cinza', 'ccir' => 'cinza'])
        ->and($parecer['cor'])->toBe('verde')
        ->and($parecer['gatilhos'])->toBe([])
        ->and($motor->avaliar(array_replace($fatos, ['cpr_registrada' => true]))['cor'])->toBe('amarelo');
});

it('publica os gatilhos como lista quando duas CPRs geram o mesmo alerta', function () {
    $cedula = ['situacao' => 'Em aberto', 'imovel' => RURAL_IMOVEL];
    $fatos = array_replace_recursive(ruralSemApontamentos('garantia'), [
        'vendedores' => [['cpr' => ['cedulas' => [$cedula, $cedula]]]],
        'mapa_bruto' => ['imovel' => ['situacao_car' => 'CA']],
    ]);
    $parecer = (new SemaforoImovel)->avaliar($fatos);
    expect($parecer['gatilhos'])->toBe([
        ['cor' => 'vermelho', 'texto' => 'O CAR está cancelado.'],
        ['cor' => 'vermelho', 'texto' => 'Uma CPR em aberto cita este imóvel.'],
    ])->and($parecer['antes_de_assinar'])->toHaveCount(2);
});
