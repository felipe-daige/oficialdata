<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\AlvoRelatorio;
use App\Services\Relatorios\MontarRelatorio;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Protesto no R1 (2026-10-07): resumo sem datas sempre; com datas só se positivo. Quando as duas
 * respondem, o PDF mostra UMA linha (a com datas) e o semáforo conta UM gatilho.
 */
function relProtestoPedido(array $dados, array $processos): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true, 'cnpj' => '11222333000181', 'empresa' => 'Escritório Teste']);
    $alvo = app(AlvoRelatorio::class)->resolver($user, '06007841000107', 'PJ', null, 'Análise de risco de contrato.');
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0, 'origem' => 'relatorio', 'fontes_selecionadas' => []]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $alvo['tipo'] === 'participante' ? $alvo['id'] : null,
        'cliente_id' => $alvo['tipo'] === 'cliente' ? $alvo['id'] : null,
        'resultado_dados' => $dados + ['razao_social' => 'EMPRESA TESTE', 'situacao_cadastral' => 'ATIVA'],
        'status' => 'sucesso', 'consultado_em' => now(),
    ]);

    return RelatorioPedido::create([
        'user_id' => $user->id, 'documento' => '06007841000107', 'tipo_pessoa' => 'PJ', 'ufs' => ['AL'],
        'finalidade' => 'Análise de risco de contrato.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_MONTAGEM, 'preco_cobrado' => 39,
        'alvo_tipo' => $alvo['tipo'], 'alvo_id' => $alvo['id'],
        'dados_identificacao' => ['nome' => 'EMPRESA TESTE', 'uf' => 'AL', 'situacao' => 'ATIVA'],
        'composicao' => ['principal' => ['AL' => ['protestos_resumo']], 'processos' => $processos],
        'lotes' => ['principal' => [$lote->id]],
    ]);
}

beforeEach(fn () => config()->set('services.gemini.key', ''));

it('com as duas respostas, mostra só a com datas e conta um gatilho', function () {
    $pedido = relProtestoPedido([
        'protestos_resumo' => ['status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => 7],
        'protestos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => 7, 'com_datas' => true,
            'registros' => [['data_protesto' => '25/09/2026', 'valor_protestado' => 'R$ 1.800,00', 'cartorio' => '2º TABELIONATO']]],
    ], ['AL' => ['protestos']]);

    $dados = app(MontarRelatorio::class)->dados($pedido);
    $chaves = array_column($dados['dividas'], 'chave');

    expect($chaves)->toContain('protestos')->not->toContain('protestos_resumo')
        ->and(array_count_values(array_column($dados['semaforo']['gatilhos'], 'texto'))['Protesto em cartório: '.\App\Support\NomeFonte::de('protestos')] ?? 0)->toBe(1)
        ->and(collect($dados['semaforo']['gatilhos'])->pluck('chave')->filter(fn ($c) => str_starts_with($c, 'protestos'))->count())->toBe(1);
});

it('nada consta no resumo: fica só o resumo, sem a consulta com datas', function () {
    $pedido = relProtestoPedido(['protestos_resumo' => ['status' => 'Negativa', 'nada_consta' => true, 'total_titulos' => 0]], []);

    $dados = app(MontarRelatorio::class)->dados($pedido);

    expect(array_column($dados['dividas'], 'chave'))->toBe(['protestos_resumo'])
        ->and(collect($dados['dividas'])->firstWhere('chave', 'protestos_resumo')['situacao'])->toBe('negativa');
});

/*
 * 🔴 O desenho de 2026-11-11: o lote principal leva a consulta COM datas e o resumo nunca roda.
 * Era o que faltava provar — a montagem antes dependia do par, e um laudo com só a de datas tinha
 * de render UMA linha e UM gatilho, sem buraco no tema "protesto".
 */
it('só a consulta com datas no lote: uma linha, um gatilho, com as datas no PDF', function () {
    $pedido = relProtestoPedido([
        'protestos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => 2, 'com_datas' => true,
            'registros' => [['data_protesto' => '03/11/2026', 'valor_protestado' => 'R$ 940,00', 'cartorio' => '1º TABELIONATO']]],
    ], []);
    $comp = $pedido->composicao;
    $comp['principal'] = ['AL' => ['protestos']];
    $pedido->update(['composicao' => $comp]);

    $dados = app(MontarRelatorio::class)->dados($pedido);

    expect(array_column($dados['dividas'], 'chave'))->toContain('protestos')->not->toContain('protestos_resumo')
        ->and(collect($dados['semaforo']['gatilhos'])->pluck('chave')->filter(fn ($c) => str_starts_with($c, 'protestos'))->count())->toBe(1);
});
