<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\RedeOficialPresenter;
use App\Services\Relatorios\TrilhaRelatorio;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * A trilha do passo 4 (docs/produtos/relatorios/trilha-processamento.md). O presenter é simulado
 * na maioria dos casos: o que se testa é a leitura da trilha — etapa, UF, agregado, achados —
 * sobre o estado que o motor já classificou. Um caso usa o presenter real.
 */
function trilhaPedido(array $extra = []): RelatorioPedido
{
    $user = User::factory()->create(['is_admin' => true]);

    return RelatorioPedido::create(array_merge([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ', 'tipo' => 'essencial',
        'ufs' => ['SP', 'MS'], 'finalidade' => 'Análise de risco.', 'status' => RelatorioPedido::STATUS_PROCESSANDO,
        'etapa' => RelatorioPedido::ETAPA_PRINCIPAL, 'preco_cobrado' => 39,
    ], $extra));
}

/** Lote do pedido; com UF, ganha a linha de resultado que o motor gravaria no início do job. */
function trilhaLote(RelatorioPedido $pedido, string $etapa, ?string $uf, array $dados = []): ConsultaLote
{
    $lote = ConsultaLote::create([
        'user_id' => $pedido->user_id, 'status' => ConsultaLote::STATUS_PROCESSANDO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => [],
    ]);
    if ($uf !== null) {
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id,
            'resultado_dados' => array_merge(['_alvo_contexto' => ['uf' => $uf]], $dados),
            'status' => ConsultaResultado::STATUS_PENDENTE,
        ]);
    }
    $lotes = (array) $pedido->lotes;
    $lotes[$etapa][] = $lote->id;
    $pedido->update(['lotes' => $lotes]);

    return $lote;
}

/** Uma fonte como o `RedeOficialPresenter` devolve. */
function trilhaFonte(string $chave, string $estado, ?string $em = null): array
{
    return [
        'chave' => $chave, 'executada' => $chave, 'nome' => strtoupper($chave), 'sigla' => strtoupper($chave),
        'estado' => $estado, 'desfecho' => $estado === 'recebida' ? 'sucesso' : null,
        'label' => 'rótulo '.$estado, 'em' => $em,
    ];
}

/**
 * Presenter simulado: devolve as fontes roteadas por lote e conta as chamadas. Lote sem roteiro
 * lança exceção — é assim que o teste de lote quebrado é montado.
 */
function trilhaPresenter(array $porLote): ArrayObject
{
    $contagem = new ArrayObject(['chamadas' => 0]);
    $presenter = Mockery::mock(RedeOficialPresenter::class);
    $presenter->shouldReceive('snapshot')->andReturnUsing(function (ConsultaLote $lote) use ($porLote, $contagem) {
        $contagem['chamadas']++;
        if (! array_key_exists($lote->id, $porLote)) {
            throw new RuntimeException('lote sem roteiro no teste');
        }

        return ['alvos' => [['fontes' => $porLote[$lote->id]]]];
    });
    app()->instance(RedeOficialPresenter::class, $presenter);

    return $contagem;
}

function trilhaCalcular(RelatorioPedido $pedido): array
{
    return app(TrilhaRelatorio::class)->calcular($pedido->fresh());
}

it('entrega detalhes da dívida e separa a certidão inconclusiva dos achados positivos', function () {
    $pedido = trilhaPedido(['status' => 'pronto']);
    $lote = trilhaLote($pedido, 'principal', 'MS', [
        'cadin_nacional' => ['status' => 'Positiva', 'valor_total' => 'R$ 6.011,53',
            'registros' => [['inscricao' => '1322400449884', 'situacao' => 'Em cobrança']]],
        'certidao_trf' => ['status' => 'INDETERMINADO', 'mensagem' => 'TRF4 não emitiu a certidão.'],
    ]);
    trilhaPresenter([$lote->id => [trilhaFonte('cadin_nacional', 'recebida'), trilhaFonte('certidao_trf', 'recebida')]]);
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $t = trilhaCalcular($pedido);

    expect($t['achados'])->toHaveCount(1)
        ->and($t['achados'][0]['lote'])->toBe($lote->id)
        ->and($t['achados'][0]['detalhe']['valor'])->toBe('R$ 6.011,53')
        ->and($t['achados'][0]['detalhe']['fatos'][0])->toContain('1322400449884', 'Em cobrança')
        ->and($t['pendencias'])->toHaveCount(1)
        ->and($t['pendencias'][0]['mensagem'])->toBe('TRF4 não emitiu a certidão.');
});

it('agrupa as origens por etapa e só dá UF às estaduais', function () {
    $pedido = trilhaPedido();
    $ident = trilhaLote($pedido, 'identificacao', 'SP');
    $sp = trilhaLote($pedido, 'principal', 'SP', ['certidao_tjsp_civel' => ['status' => 'Positiva']]);
    $ms = trilhaLote($pedido, 'principal', 'MS');
    trilhaPresenter([
        $ident->id => [trilhaFonte('cadastro', 'recebida', '2026-10-13T17:00:00+00:00')],
        $sp->id => [
            trilhaFonte('certidao_tjsp_civel', 'recebida', '2026-10-13T17:02:00+00:00'),
            trilhaFonte('cndt', 'recebida', '2026-10-13T17:01:00+00:00'),
        ],
        $ms->id => [trilhaFonte('certidao_tjms', 'processando')],
    ]);

    $t = trilhaCalcular($pedido);
    $principal = collect($t['etapas'][1]['origens'])->keyBy('chave');

    expect(array_column($t['etapas'], 'estado'))->toBe(['feita', 'atual', 'pendente', 'pendente'])
        ->and($t['etapas'][0]['origens'][0])->toMatchArray(['chave' => 'cadastro', 'uf' => null, 'nacional' => true])
        ->and($principal['certidao_tjsp_civel'])->toMatchArray(['uf' => 'SP', 'nacional' => false, 'situacao' => 'positiva', 'apontamento' => true, 'lote' => $sp->id, 'etapa' => 'principal'])
        ->and($principal['cndt'])->toMatchArray(['uf' => null, 'nacional' => true])
        ->and($principal['certidao_tjms'])->toMatchArray(['uf' => 'MS', 'estado' => 'processando', 'situacao' => null])
        ->and($t['ufs']['SP'])->toBe(['estado' => 'atencao', 'respondidas' => 1, 'total' => 1])
        ->and($t['ufs']['MS'])->toBe(['estado' => 'consultando', 'respondidas' => 0, 'total' => 1])
        ->and($t['nacional'])->toBe(['estado' => 'ok', 'respondidas' => 2, 'total' => 2])
        ->and($t['totais'])->toBe(['origens' => 4, 'respondidas' => 3, 'atencao' => 1, 'problemas' => 0])
        ->and(array_column($t['achados'], 'chave'))->toBe(['certidao_tjsp_civel'])
        ->and(array_column($t['agora'], 'chave'))->toBe(['certidao_tjsp_civel', 'cndt', 'cadastro']);
});

it('lote sem linha de resultado fica sem UF e fora do Nacional', function () {
    $pedido = trilhaPedido();
    $lote = trilhaLote($pedido, 'principal', null);
    trilhaPresenter([$lote->id => [trilhaFonte('certidao_tjsp_civel', 'espera'), trilhaFonte('cndt', 'espera')]]);

    $t = trilhaCalcular($pedido);
    $origens = collect($t['etapas'][1]['origens'])->keyBy('chave');

    expect($origens['certidao_tjsp_civel'])->toMatchArray(['uf' => null, 'nacional' => false])
        ->and($origens['cndt'])->toMatchArray(['uf' => null, 'nacional' => true])
        ->and($t['nacional']['total'])->toBe(1)
        ->and($t['ufs']['SP'])->toBe(['estado' => 'aguardando', 'respondidas' => 0, 'total' => 0]);
});

it('na Busca de bens a UF vem do lote por UF antes de a linha existir', function () {
    $pedido = trilhaPedido(['tipo' => 'bens', 'ufs' => ['RJ']]);
    $lote = trilhaLote($pedido, 'principal', null);
    $pedido->update(['composicao' => ['lotes_ufs' => ['RJ' => $lote->id]]]);
    trilhaPresenter([$lote->id => [trilhaFonte('pesquisa_previa_bens', 'processando')]]);

    $t = trilhaCalcular($pedido);

    expect($t['etapas'][1]['rotulo'])->toBe('Patrimônio')
        ->and($t['etapas'][1]['origens'][0])->toMatchArray(['uf' => 'RJ', 'nacional' => false]);
});

it('páginas extras aparecem como origem própria, lidas do lote de expansão', function (string $status, int $concluidas, string $estado, string $rotulo) {
    $pedido = trilhaPedido(['etapa' => RelatorioPedido::ETAPA_PROCESSOS]);
    $proc = trilhaLote($pedido, 'processos', 'SP');
    $origem = ConsultaResultado::where('consulta_lote_id', $proc->id)->firstOrFail();
    // Como o LoteRelatorio::expandir grava: sem linha de resultado, com o roteiro no resumo.
    $exp = ConsultaLote::create([
        'user_id' => $pedido->user_id, 'status' => $status, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'origem' => ConsultaLote::ORIGEM_RELATORIO, 'fontes_selecionadas' => ['tjsp_esaj_primeiro_grau'],
        'resultado_resumo' => ['modo' => 'expansao_paginas', 'fonte' => 'tjsp_esaj_primeiro_grau', 'paginas' => range(2, 20),
            'paginas_concluidas' => $concluidas, 'resultado_origem_id' => $origem->id, 'relatorio_pedido_id' => $pedido->id],
    ]);
    $pedido->update(['lotes' => array_merge((array) $pedido->lotes, ['expansao' => [$exp->id]])]);
    // Só o lote de processos tem roteiro: se a trilha pedir o lote de expansão ao presenter, a etapa quebra.
    trilhaPresenter([$proc->id => [trilhaFonte('tjsp_esaj_primeiro_grau', 'recebida')]]);

    $etapa = trilhaCalcular($pedido)['etapas'][2];

    expect($etapa['erro'])->toBeFalse()
        ->and($etapa['origens'])->toHaveCount(2)
        ->and($etapa['origens'][1])->toMatchArray([
            'lote' => $exp->id, 'chave' => 'tjsp_esaj_primeiro_grau', 'uf' => 'SP', 'nacional' => false,
            'estado' => $estado, 'rotulo' => $rotulo, 'situacao' => null, 'apontamento' => false,
        ]);
})->with([
    'buscando' => ['processando', 3, 'processando', 'Buscando páginas extras · 3 de 19'],
    'entregue' => ['concluido', 19, 'recebida', 'Páginas extras recebidas · 19 de 19'],
]);

it('base privada, identificação e crédito não viram achado nem atenção', function () {
    $pedido = trilhaPedido(['tipo_pessoa' => 'PF', 'documento' => '52998224725', 'ufs' => ['SP']]);
    $lote = trilhaLote($pedido, 'identificacao', 'SP', [
        'investigativa_cpf' => ['status' => 'Positiva', 'nome' => 'FULANO DE TAL'],
        'participacao_societaria' => ['status' => 'Positiva', 'total_registros' => 2],
        'credito_score_pf' => ['score' => 712, 'faixa' => 'B'],
    ]);
    trilhaPresenter([$lote->id => [
        trilhaFonte('investigativa_cpf', 'recebida', '2026-10-13T17:00:00+00:00'),
        trilhaFonte('participacao_societaria', 'recebida', '2026-10-13T17:01:00+00:00'),
        trilhaFonte('credito_score_pf', 'recebida', '2026-10-13T17:02:00+00:00'),
    ]]);

    $t = trilhaCalcular($pedido);

    expect($t['achados'])->toBe([])
        ->and($t['totais']['atencao'])->toBe(0)
        ->and($t['nacional']['estado'])->toBe('ok')
        ->and(array_column($t['etapas'][0]['origens'], 'apontamento'))->toBe([false, false, false]);
});

it('na Busca de bens o patrimônio encontrado é achado', function () {
    $pedido = trilhaPedido(['tipo' => 'bens', 'ufs' => ['RJ']]);
    $lote = trilhaLote($pedido, 'principal', 'RJ', ['pesquisa_previa_bens' => ['status' => 'Positiva', 'total_registros' => 2]]);
    trilhaPresenter([$lote->id => [trilhaFonte('pesquisa_previa_bens', 'recebida', '2026-10-13T17:00:00+00:00')]]);

    $t = trilhaCalcular($pedido);

    expect(array_column($t['achados'], 'chave'))->toBe(['pesquisa_previa_bens'])
        ->and($t['etapas'][1]['origens'][0]['apontamento'])->toBeTrue();
});

it('rótulos das etapas seguem o tipo do relatório', function (string $tipo) {
    $pedido = trilhaPedido(['tipo' => $tipo]);

    expect(array_column(trilhaCalcular($pedido)['etapas'], 'rotulo'))->toBe(array_values($pedido->rotulosEtapas()));
})->with(['essencial', 'bens', 'inquilino', 'imovel']);

it('estado agregado da UF segue a ordem da spec', function (array $estados, string $civel, string $esperado) {
    $pedido = trilhaPedido(['ufs' => ['SP']]);
    $lote = trilhaLote($pedido, 'principal', 'SP', [
        'certidao_tjsp_civel' => ['status' => $civel],
        'certidao_tjsp_falencias' => ['status' => 'Negativa'],
    ]);
    trilhaPresenter([$lote->id => [
        trilhaFonte('certidao_tjsp_civel', $estados[0]),
        trilhaFonte('certidao_tjsp_falencias', $estados[1]),
    ]]);

    expect(trilhaCalcular($pedido)['ufs']['SP']['estado'])->toBe($esperado);
})->with([
    'alguma consultando' => [['processando', 'falha'], 'Negativa', 'consultando'],
    'em emissão conta como consultando' => [['em_emissao', 'recebida'], 'Negativa', 'consultando'],
    'falha vence positiva' => [['recebida', 'falha'], 'Positiva', 'problema'],
    'positiva' => [['recebida', 'recebida'], 'Positiva', 'atencao'],
    'tudo limpo' => [['recebida', 'recebida'], 'Negativa', 'ok'],
    'na fila' => [['espera', 'recebida'], 'Negativa', 'aguardando'],
]);

it('agora mostra só as 8 respostas mais recentes', function () {
    $pedido = trilhaPedido();
    $lote = trilhaLote($pedido, 'principal', 'SP');
    $fontes = [];
    foreach (range(1, 10) as $i) {
        $fontes[] = trilhaFonte('fonte_'.$i, 'recebida', sprintf('2026-10-13T17:%02d:00+00:00', $i));
    }
    trilhaPresenter([$lote->id => $fontes]);

    $agora = trilhaCalcular($pedido)['agora'];

    expect($agora)->toHaveCount(TrilhaRelatorio::MAX_AGORA)
        ->and($agora[0]['chave'])->toBe('fonte_10')
        ->and($agora[7]['chave'])->toBe('fonte_3');
});

it('origem que não terminou antes de a etapa avançar passou do prazo', function () {
    $pedido = trilhaPedido(['etapa' => RelatorioPedido::ETAPA_PROCESSOS]);
    $principal = trilhaLote($pedido, 'principal', 'SP');
    $processos = trilhaLote($pedido, 'processos', 'SP');
    trilhaPresenter([
        $principal->id => [trilhaFonte('certidao_tjsp_civel', 'processando')],
        $processos->id => [trilhaFonte('tjsp_esaj_primeiro_grau', 'processando')],
    ]);

    $t = trilhaCalcular($pedido);

    expect($t['etapas'][1]['origens'][0]['passou_do_prazo'])->toBeTrue()
        ->and($t['etapas'][2]['origens'][0]['passou_do_prazo'])->toBeFalse();
});

it('pedido que falhou congela: nenhuma etapa atual e o que rodava passou do prazo', function () {
    $pedido = trilhaPedido(['status' => RelatorioPedido::STATUS_FALHOU]);
    $lote = trilhaLote($pedido, 'principal', 'SP');
    trilhaPresenter([$lote->id => [trilhaFonte('certidao_tjsp_civel', 'processando')]]);

    $t = app(TrilhaRelatorio::class)->montar($pedido->fresh());

    expect(array_column($t['etapas'], 'estado'))->not->toContain('atual')
        ->and($t['etapas'][1]['origens'][0]['passou_do_prazo'])->toBeTrue();
});

it('lote que quebra marca só a etapa dele', function () {
    $pedido = trilhaPedido();
    $ok = trilhaLote($pedido, 'identificacao', 'SP');
    trilhaLote($pedido, 'principal', 'SP');
    trilhaPresenter([$ok->id => [trilhaFonte('cadastro', 'recebida')]]);

    $t = trilhaCalcular($pedido);

    expect($t['etapas'][0]['erro'])->toBeFalse()
        ->and($t['etapas'][0]['origens'])->toHaveCount(1)
        ->and($t['etapas'][1]['erro'])->toBeTrue()
        ->and($t['etapas'][1]['origens'])->toBe([]);
});

it('motivo de processos vem da composição e falta em pedido antigo', function () {
    $motivo = [['uf' => 'SP', 'tipo' => 'certidao', 'fontes' => ['certidao_tjsp_civel'], 'situacoes' => ['positiva']]];
    $novo = trilhaPedido(['composicao' => ['processos_motivo' => $motivo]]);
    $antigo = trilhaPedido(['composicao' => null, 'lotes' => []]);

    $tNovo = trilhaCalcular($novo);
    $tAntigo = trilhaCalcular($antigo);

    expect($tNovo['etapas'][2]['motivo'])->toBe($motivo)
        ->and($tNovo['etapas'][1]['motivo'])->toBeNull()
        ->and($tAntigo['etapas'][2]['motivo'])->toBeNull()
        ->and($tAntigo['totais']['origens'])->toBe(0);
});

it('UF em minúscula no pedido ou no lote vira a mesma chave', function () {
    $pedido = trilhaPedido(['ufs' => ['sp']]);
    $lote = trilhaLote($pedido, 'principal', 'sp');
    trilhaPresenter([$lote->id => [trilhaFonte('certidao_tjsp_civel', 'recebida')]]);

    $t = trilhaCalcular($pedido);

    expect(array_keys($t['ufs']))->toBe(['SP'])
        ->and($t['ufs']['SP']['total'])->toBe(1);
});

it('pedido sem UF devolve mapa vazio e tudo no Nacional', function () {
    $pedido = trilhaPedido(['ufs' => []]);
    $lote = trilhaLote($pedido, 'principal', null);
    trilhaPresenter([$lote->id => [trilhaFonte('cndt', 'recebida')]]);

    $t = trilhaCalcular($pedido);

    expect($t['ufs'])->toBe([])
        ->and($t['nacional'])->toBe(['estado' => 'ok', 'respondidas' => 1, 'total' => 1]);
});

it('pedido aberto reaproveita a trilha por 3 segundos', function () {
    $pedido = trilhaPedido();
    $lote = trilhaLote($pedido, 'principal', 'SP');
    $contagem = trilhaPresenter([$lote->id => [trilhaFonte('cndt', 'processando')]]);
    $trilha = app(TrilhaRelatorio::class);

    $trilha->montar($pedido->fresh());
    $trilha->montar($pedido->fresh());
    expect($contagem['chamadas'])->toBe(1);

    $this->travel(4)->seconds();
    $trilha->montar($pedido->fresh());
    expect($contagem['chamadas'])->toBe(2);
});

it('lê o estado da origem pelo RedeOficialPresenter de verdade', function () {
    $pedido = trilhaPedido(['ufs' => ['SP']]);
    $atributo = app(FonteRegistry::class)->get('cndt')->fornece()[0];
    $lote = trilhaLote($pedido, 'principal', 'SP', [
        $atributo => ['status' => 'Negativa'],
        '_fontes_meta' => ['cndt' => ['status' => 'sucesso', 'em' => '2026-10-13T17:00:00+00:00']],
    ]);
    $lote->update(['fontes_selecionadas' => ['cndt']]);

    $origem = trilhaCalcular($pedido)['etapas'][1]['origens'][0];

    expect($origem)->toMatchArray([
        'chave' => 'cndt', 'estado' => 'recebida', 'uf' => null, 'nacional' => true,
        'em' => '2026-10-13T17:00:00+00:00',
    ]);
});
