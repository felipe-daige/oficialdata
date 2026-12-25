<?php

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

it('monta só o pacote de anunciar, o mapa, os vínculos registrados e o CCIR informado', function (bool $registrada, bool $ccir) {
    if ($registrada) {
        registrarFonteRuralFalsa(ComposicaoImovel::VINCULOS_RURAIS);
    }
    $pedido = abrirRelatorioRural('arrendar', $ccir, $ccir ? R2_CNPJ : R2_CPF);
    $composicao = $pedido->composicao;
    $alvos = $composicao['terra_lotes'];

    expect(array_keys($alvos))->toEqualCanonicalizing([
        ComposicaoImovel::MAPA_TERRA,
        ...($registrada ? [ComposicaoImovel::VINCULOS_RURAIS] : []),
        ...($ccir ? [ComposicaoImovel::CCIR] : []),
    ])->and(data_get($composicao, 'pessoas.0.fontes'))
        ->toBe(app(ComposicaoImovel::class)->pessoa('anunciar', $pedido->tipo_pessoa, 'MS'));

    if ($ccir) {
        expect(\App\Models\ConsultaLote::findOrFail($alvos[ComposicaoImovel::CCIR])->fontes_selecionadas)->toBe(['cadastro', ComposicaoImovel::CCIR]);
        gravarResultadoRural($alvos[ComposicaoImovel::CCIR], ['_fontes_erro' => ['sncr_ccir_direta' => [
            'mensagem' => 'O Incra não emitiu o CCIR: Dados informados divergentes com o cadastro.',
        ]]]);
        $dados = app(MontarRelatorioImovel::class)->dados($pedido);
        expect($dados['terra']['perguntas'][0]['cor'])->toBe('amarelo')
            ->and($dados['terra']['papeis']['ccir']['texto'])->toContain('dados divergentes');
    }
    if ($registrada && ! $ccir) {
        gravarResultadoRural($alvos[ComposicaoImovel::VINCULOS_RURAIS], [ComposicaoImovel::VINCULOS_RURAIS => [
            'status_consulta' => 'SUCESSO', 'vinculos' => [['documento' => R2_CPF, 'tipo' => 'proprietario_atual']],
        ]]);
        $composicao['conferencia']['vendedores'][0]['resultado'] = ConferenciaVendedor::NAO_VERIFICAVEL;
        $pedido->update(['composicao' => $composicao]);
        $dados = app(MontarRelatorioImovel::class)->dados($pedido);
        expect($dados['terra']['perguntas'][0]['cor'])->toBe('verde')
            ->and($dados['terra']['perguntas'][0]['fonte'])->toBe('Vínculos do CAR');
    }
    Http::assertNothingSent();
})->with([[false, false], [true, false], [false, true], [true, true]]);

it('avalia as seis perguntas de arrendamento', function (array $fatos, string $pergunta, string $cor, string $semaforo) {
    $parecer = (new SemaforoImovel)->avaliar(array_replace_recursive(ruralSemApontamentos('arrendar'), $fatos));
    expect(array_column($parecer['perguntas'], 'chave'))->toBe(['dono', 'bloqueio', 'car', 'onus', 'processos', 'divisa'])
        ->and(array_column($parecer['perguntas'], 'cor', 'chave')[$pergunta])->toBe($cor)
        ->and($parecer['cor'])->toBe($semaforo);
})->with([
    'matrícula confere' => [[], 'dono', 'verde', 'verde'],
    'proprietário atual vinculado' => [[
        'conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_VERIFICAVEL]]],
        'vinculos' => [['documento' => R2_CPF, 'tipo' => 'Proprietário atual']],
    ], 'dono', 'verde', 'amarelo'],
    'titular cadastral do CCIR' => [[
        'conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_VERIFICAVEL]]],
        'ccir_resultado' => ['titulares' => [['nome' => 'MARIA DA SILVA', 'condicao' => 'Proprietária']]],
    ], 'dono', 'verde', 'amarelo'],
    'documento do CCIR prevalece sobre nome igual' => [[
        'conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_VERIFICAVEL]]],
        'ccir_resultado' => ['titulares' => [['nome' => 'MARIA DA SILVA', 'cpf_cnpj' => R2_CPF2]]],
    ], 'dono', 'cinza', 'amarelo'],
    'CCIR não supera divergência com a matrícula' => [[
        'conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_CONFERE]]],
        'ccir_resultado' => ['titulares' => [['cpf_cnpj' => R2_CPF, 'condicao' => 'Proprietária']]],
    ], 'dono', 'vermelho', 'vermelho'],
    'somente condômino' => [[
        'conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_VERIFICAVEL]]],
        'ccir_resultado' => ['titulares' => [['cpf_cnpj' => R2_CPF, 'condicao' => 'Condômino']]],
    ], 'dono', 'amarelo', 'amarelo'],
    'somente operador' => [[
        'conferencia' => ['vendedores' => [['resultado' => ConferenciaVendedor::NAO_VERIFICAVEL]]],
        'vinculos' => [['documento' => R2_CPF, 'tipo' => 'operador']],
    ], 'dono', 'amarelo', 'amarelo'],
    'Incra recusou o titular' => [['ccir_resultado' => ['divergente' => true]], 'dono', 'amarelo', 'amarelo'],
    'embargo' => [['mapa_bruto' => ['temas' => ['embargos' => ['total' => 1]]]], 'bloqueio', 'vermelho', 'vermelho'],
    'terra indígena' => [['mapa_bruto' => ['temas' => ['terras_indigenas' => ['total' => 1]]]], 'bloqueio', 'vermelho', 'vermelho'],
    'unidade de conservação' => [['mapa_bruto' => ['temas' => ['ucs' => ['feicoes' => [['grupo' => 'Proteção Integral']]]]]], 'bloqueio', 'vermelho', 'vermelho'],
    'camada ausente' => [['mapa_bruto' => ['temas' => ['ucs' => null]]], 'bloqueio', 'cinza', 'amarelo'],
    'CAR ativo' => [[], 'car', 'verde', 'verde'],
    'CAR pendente' => [['mapa_bruto' => ['imovel' => ['situacao_car' => 'PE']]], 'car', 'amarelo', 'amarelo'],
    'CAR cancelado' => [['mapa_bruto' => ['imovel' => ['situacao_car' => 'CA']]], 'car', 'amarelo', 'amarelo'],
    'CAR sem situação' => [['mapa_bruto' => ['imovel' => ['situacao_car' => null]]], 'car', 'cinza', 'amarelo'],
    'penhora' => [['onus_vigentes' => [['tipo' => 'penhora']]], 'onus', 'vermelho', 'vermelho'],
    'bloqueio' => [['onus_vigentes' => [['tipo' => 'indisponibilidade']]], 'onus', 'vermelho', 'vermelho'],
    'processo encontrado' => [['vendedores' => [['linhas' => ['tribunal' => ['situacao' => LeitorResultados::POSITIVA]]]]], 'processos', 'amarelo', 'amarelo'],
    'protesto encontrado' => [['vendedores' => [['linhas' => ['protestos' => ['situacao' => LeitorResultados::POSITIVA]]]]], 'processos', 'amarelo', 'amarelo'],
    'tribunal sem resposta' => [['vendedores' => [['linhas' => ['tribunal' => ['situacao' => LeitorResultados::NAO_RESPONDEU]]]]], 'processos', 'cinza', 'amarelo'],
    'outro CAR na área' => [['mapa_bruto' => ['temas' => ['cars' => ['total' => 1]]]], 'divisa', 'amarelo', 'amarelo'],
    'outra parcela na área' => [['mapa' => ['temas' => ['sigef' => ['itens' => [['matricula' => '1234', 'cartorio' => ['cartorio' => 1, 'uf' => 'MS', 'cidade' => 'Campo Grande']]]]]]], 'divisa', 'amarelo', 'amarelo'],
]);

it('só exige confirmação do dono por vínculos quando a fonte está registrada', function () {
    $fatos = array_replace(ruralSemApontamentos('arrendar'), ['conferencia' => [], 'vinculos_registrados' => false]);
    $semaforo = new SemaforoImovel;
    $resultado = $semaforo->avaliar($fatos);
    expect($resultado['perguntas'][0]['cor'])->toBe('cinza')
        ->and($resultado['perguntas'][0]['resposta'])->toBe('Ainda não deu para confirmar.')
        ->and($resultado['cor'])->toBe('verde')
        ->and($resultado['gatilhos'])->toBe([])
        ->and($semaforo->avaliar(array_replace($fatos, ['vinculos_registrados' => true]))['cor'])->toBe('amarelo');
});

it('apresenta uma penhora uma vez ao combinar as duas réguas', function () {
    $parecer = (new SemaforoImovel)->avaliar(ruralSemApontamentos('arrendar') + ['onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'R.5']]]);
    expect($parecer['gatilhos'])->toBe([['cor' => 'vermelho', 'texto' => 'Penhora em vigor (R.5).']])
        ->and($parecer['antes_de_assinar'])->toHaveCount(1);
});
