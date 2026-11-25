<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EscritorConcorrente;

uses(RefreshDatabase::class);

/**
 * 🔴 Escrita perdida no `resultado_dados` (campanha da busca nacional, 22/11/2026).
 *
 * O TJRO PJe 2º do lote #1161 rodou e não deixou rastro, nem `_fontes_meta`: no mesmo segundo o
 * job da imagem da tela regravou a linha. Cada escritor lia a linha, mexia na cópia e regravava o JSON INTEIRO, então quem
 * gravou no meio sumia, e o cliente via "falhou" num tribunal que respondeu.
 */
function linhaDeAlvoParaCorrida(): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);
    $linha = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_PENDENTE,
        'resultado_dados' => [
            '_fontes_erro' => ['fonte_x' => ['origem' => 'integracao', 'status' => 'retry', 'codigo' => 600, 'tentativas' => 0]],
        ],
    ]);

    return [$lote->id, $cliente->id, $linha->id];
}

dataset('escritores da linha do alvo', [
    'gravar' => [
        fn (PersistenciaCnpj $p, int $lote, int $alvo) => $p->gravar($lote, 'cliente', $alvo, new ResultadoFonte(
            'tjro_pje_segundo_grau', ['tjro_pje_segundo_grau' => ['status_consulta' => 'NADA_CONSTA']], 'sucesso',
        )),
        'tjro_pje_segundo_grau',
    ],
    'marcarErroFonte' => [
        fn (PersistenciaCnpj $p, int $lote, int $alvo) => $p->marcarErroFonte($lote, 'cliente', $alvo, 'tjro_pje_segundo_grau', 'integracao', 'retry', 600),
        '_fontes_erro',
    ],
    'gravarContextoAlvo' => [
        fn (PersistenciaCnpj $p, int $lote, int $alvo) => $p->gravarContextoAlvo($lote, 'cliente', $alvo, ['documento' => '11444777000161', 'tipo_pessoa' => 'PJ']),
        '_alvo_contexto',
    ],
    'gravarFontesExcluidas' => [
        fn (PersistenciaCnpj $p, int $lote, int $alvo) => $p->gravarFontesExcluidas($lote, 'cliente', $alvo, [
            'fonte_y' => ['motivo' => 'nao_aplicavel', 'detalhe' => 'só PF', 'campos' => []],
        ]),
        '_fontes_excluidas',
    ],
    'incrementarTentativaFonte' => [
        fn (PersistenciaCnpj $p, int $lote, int $alvo) => $p->incrementarTentativaFonte($lote, 'cliente', $alvo, 'fonte_x'),
        '_fontes_erro',
    ],
]);

it('nenhum escritor da linha apaga o que outro gravou no meio', function (Closure $escrever, string $chavePropria) {
    [$lote, $alvo, $linhaId] = linhaDeAlvoParaCorrida();

    $outro = EscritorConcorrente::na($linhaId);
    $escrever(app(PersistenciaCnpj::class), $lote, $alvo);
    $outro->terminar();

    $dados = (array) ConsultaResultado::find($linhaId)->resultado_dados;

    // O que o escritor em teste gravou E tudo que o outro gravou no meio.
    expect($dados)->toHaveKey($chavePropria);
    foreach ($outro->gravadas as $chave) {
        expect($dados)->toHaveKey($chave);
    }
})->with('escritores da linha do alvo');
