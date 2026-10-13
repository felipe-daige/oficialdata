<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ExpansaoPaginasService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    // ⚠️ Desde 2026-09-06 este config NÃO decide mais o preço da página adicional — ele sobrou
    // como fallback para quando o resultado não tem lote (logo, não tem usuário). O preço real
    // sai de `CatalogoFontesAvulsas::precoDe` no plano do usuário; os valores abaixo são os do
    // plano padrão de um usuário de fábrica. Ver o teste da regra no fim do arquivo.
    config()->set('advocacia.paginacao.preco_pagina_adicional', 0.50);
    config()->set('advocacia.paginacao.max_paginas', 40);
});

/** Resultado com o bloco do TJSP no shape que a fonte grava. */
function resultadoComBloco(array $bloco, ?User $user = null, string $chave = 'tjsp_primeiro_grau'): ConsultaResultado
{
    $user ??= User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => null,
        'status' => 'concluido',
        'total_participantes' => 1,
        'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => [$chave],
    ]);

    return ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null,
        'cliente_id' => null,
        'status' => 'sucesso',
        'resultado_dados' => [$chave => $bloco, '_alvo_contexto' => ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ']],
    ]);
}

test('orcamento cobra so as paginas que faltam, ao preco configurado', function () {
    $r = resultadoComBloco([
        'total_paginas' => 40, 'pagina_atual' => 1, 'tem_mais_paginas' => true, 'registros' => [],
    ]);

    $o = app(ExpansaoPaginasService::class)->orcamento($r, 'tjsp_primeiro_grau');

    expect($o['paginas_restantes'])->toBe(39)
        // Página = preço da fonte no Gratuito: processos, R$ 3,90 (2026-10-06).
        ->and($o['preco'])->toBe(152.1)
        ->and($o['preco_pagina'])->toBe(3.90)
        ->and($o['paginas'][0])->toBe(2)
        ->and($o['limitado'])->toBeFalse();
});

test('paginas ja coletadas nao sao recobradas', function () {
    // Segunda expansão do mesmo resultado: só o que ainda falta entra na conta.
    $r = resultadoComBloco([
        'total_paginas' => 10, 'pagina_atual' => 1, 'paginas_coletadas' => [1, 2, 3, 4],
        'tem_mais_paginas' => true, 'registros' => [],
    ]);

    $o = app(ExpansaoPaginasService::class)->orcamento($r, 'tjsp_primeiro_grau');

    expect($o['paginas'])->toBe([5, 6, 7, 8, 9, 10])
        ->and($o['preco'])->toBe(23.4);
});

test('usuario escolhe quantas paginas quer e o preco acompanha', function () {
    $r = resultadoComBloco(['total_paginas' => 40, 'pagina_atual' => 1, 'tem_mais_paginas' => true]);
    $svc = app(ExpansaoPaginasService::class);

    $tres = $svc->orcamento($r, 'tjsp_primeiro_grau', 3);
    expect($tres['paginas'])->toBe([2, 3, 4])
        ->and($tres['preco'])->toBe(11.7)
        // Quanto AINDA falta não muda com a escolha — é o que a tela mostra como contexto.
        ->and($tres['paginas_disponiveis'])->toBe(39)
        ->and($tres['limitado'])->toBeTrue();

    // Pedido maior que o disponível/teto é reduzido; pedido inválido vira 1. Nunca cobra além.
    expect($svc->orcamento($r, 'tjsp_primeiro_grau', 999)['paginas_restantes'])->toBe(39)
        ->and($svc->orcamento($r, 'tjsp_primeiro_grau', 0)['paginas_restantes'])->toBe(1)
        ->and($svc->orcamento($r, 'tjsp_primeiro_grau', -5)['preco'])->toBe(3.9)
        // Sem escolha = tudo o que cabe no teto (comportamento anterior preservado).
        ->and($svc->orcamento($r, 'tjsp_primeiro_grau')['paginas_restantes'])->toBe(39);
});

test('iniciar cobra so a quantidade escolhida', function () {
    Illuminate\Support\Facades\Queue::fake();

    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 50.0, 'manual_add', 'saldo de teste');
    $r = resultadoComBloco(['total_paginas' => 40, 'pagina_atual' => 1, 'tem_mais_paginas' => true], $user);

    $lote = app(ExpansaoPaginasService::class)->iniciar($user, $r, 'tjsp_primeiro_grau', 4);

    expect((float) $lote->creditos_cobrados)->toBe(15.6)
        ->and($lote->resultado_resumo['paginas'])->toBe([2, 3, 4, 5])
        ->and(app(App\Services\SaldoService::class)->getBalance($user->refresh()))->toBe(34.4);
});

test('teto de paginas limita o gasto de uma expansao', function () {
    config()->set('advocacia.paginacao.max_paginas', 5);
    $r = resultadoComBloco(['total_paginas' => 100, 'pagina_atual' => 1, 'tem_mais_paginas' => true]);

    $o = app(ExpansaoPaginasService::class)->orcamento($r, 'tjsp_primeiro_grau');

    expect($o['paginas_restantes'])->toBe(5)
        ->and($o['preco'])->toBe(19.5)
        ->and($o['limitado'])->toBeTrue();
});

test('SIGEF cobra somente as paginas 2 a 5 que a API oficial permite', function () {
    $r = resultadoComBloco([
        'total_paginas' => 10, 'pagina_atual' => 1, 'tem_mais_paginas' => true,
        'parcelas' => [['codigo_parcela' => 'uuid-1']],
    ], chave: 'sigef_parcelas');

    $servico = app(ExpansaoPaginasService::class);
    $orcamento = $servico->orcamento($r, 'sigef_parcelas');

    expect($orcamento['paginas'])->toBe([2, 3, 4, 5])
        ->and($orcamento['paginas_restantes'])->toBe(4)
        ->and($orcamento['paginas_disponiveis'])->toBe(4)
        ->and($orcamento['total_paginas'])->toBe(10)
        ->and($orcamento['total_paginas_consultaveis'])->toBe(5)
        ->and($orcamento['paginas_fora_limite'])->toBe(5)
        ->and($orcamento['preco'])->toBe(11.96);

    $r->resultado_dados = [
        'sigef_parcelas' => [
            'total_paginas' => 10, 'pagina_atual' => 1, 'paginas_coletadas' => [1, 2, 3, 4, 5],
            'tem_mais_paginas' => true,
        ],
        '_alvo_contexto' => ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ'],
    ];
    $r->save();

    expect($servico->orcamento($r->fresh(), 'sigef_parcelas'))->toBeNull();
});

test('sem paginacao, relacao completa ou fonte nao paginada nao ha orcamento', function () {
    $svc = app(ExpansaoPaginasService::class);

    $umaPagina = resultadoComBloco(['total_paginas' => 1, 'pagina_atual' => 1, 'tem_mais_paginas' => false]);
    $completa = resultadoComBloco(['total_paginas' => 3, 'pagina_atual' => 1, 'paginas_coletadas' => [1, 2, 3]]);

    expect($svc->orcamento($umaPagina, 'tjsp_primeiro_grau'))->toBeNull()
        ->and($svc->orcamento($completa, 'tjsp_primeiro_grau'))->toBeNull()
        // Fonte que não implementa FontePaginada nunca oferece expansão, mesmo com o campo no bloco.
        ->and($svc->orcamento(resultadoComBloco(['total_paginas' => 9]), 'ceis'))->toBeNull()
        ->and($svc->orcamento(resultadoComBloco(['total_paginas' => 9]), 'fonte_inexistente'))->toBeNull();
});

test('iniciar debita o valor exato, cria o lote de expansao e trava a segunda chamada', function () {
    Illuminate\Support\Facades\Queue::fake();

    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 50.0, 'manual_add', 'saldo de teste');

    $r = resultadoComBloco(['total_paginas' => 4, 'pagina_atual' => 1, 'tem_mais_paginas' => true], $user);
    $svc = app(ExpansaoPaginasService::class);

    $lote = $svc->iniciar($user, $r, 'tjsp_primeiro_grau');

    expect((float) $lote->creditos_cobrados)->toBe(11.7)
        ->and($lote->resultado_resumo['modo'])->toBe('expansao_paginas')
        ->and($lote->resultado_resumo['paginas'])->toBe([2, 3, 4])
        ->and($lote->resultado_resumo['resultado_origem_id'])->toBe($r->id)
        ->and(app(App\Services\SaldoService::class)->getBalance($user))->toBe(38.3);

    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\ExpandirPaginasJob::class);

    // Clique duplo não debita duas vezes.
    expect(fn () => $svc->iniciar($user, $r, 'tjsp_primeiro_grau'))
        ->toThrow(RuntimeException::class, 'Já existe uma busca de páginas em andamento para esta consulta.');
});

test('saldo insuficiente nao debita nem enfileira', function () {
    Illuminate\Support\Facades\Queue::fake();

    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 1.0, 'manual_add', 'saldo curto');
    $r = resultadoComBloco(['total_paginas' => 20, 'pagina_atual' => 1, 'tem_mais_paginas' => true], $user);

    expect(fn () => app(ExpansaoPaginasService::class)->iniciar($user, $r, 'tjsp_primeiro_grau'))
        ->toThrow(RuntimeException::class, 'Saldo insuficiente para buscar as páginas restantes.');

    expect(app(App\Services\SaldoService::class)->getBalance($user))->toBe(1.0);
    Illuminate\Support\Facades\Queue::assertNothingPushed();
});

// ── O preço da página adicional segue o PLANO, não uma tabela própria ────────────

/*
 * 🔴 Página adicional é a MESMA chamada da página 1. Enquanto o preço vinha de
 * `advocacia.paginacao.preco_pagina_adicional`, ele mentia nas duas pontas: cobrava de quem tem
 * a fonte inclusa no plano, e cobrava igual por uma origem que nos custa R$ 0,20 e por uma que
 * nos custa R$ 0,00 (as e-SAJ próprias, desde 2026-09-06).
 *
 * Este teste crava a REGRA, não um número: o preço da página é o que `precoDe` devolve para
 * aquele usuário. O `beforeEach` deixa o config antigo em 0,50 justamente para que um valor
 * diferente prove que ele deixou de ser a fonte da verdade.
 */
test('o preco da pagina e o preco da fonte no plano do usuario, nao o config fixo', function () {
    $user = User::factory()->create();
    $r = resultadoComBloco([
        'total_paginas' => 3, 'pagina_atual' => 1, 'tem_mais_paginas' => true, 'registros' => [],
    ], $user);

    $esperado = app(App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe(
        'tjsp_primeiro_grau',
        ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ', 'user_id' => $user->id],
        $user->id,
    );

    $o = app(ExpansaoPaginasService::class)->orcamento($r, 'tjsp_primeiro_grau');

    expect($o['preco_pagina'])->toBe(round($esperado, 2))
        ->and($o['preco'])->toBe(round(2 * $esperado, 2))
        // A trava do teste: o número fixo do config NÃO decide mais.
        ->and($o['preco_pagina'])->not->toBe(0.50);
});

test('teto por CONSULTA: acima dele não se vende página, e a oferta diz até onde vai', function () {
    // Decisão de 2026-09-23: o Estado de Goiás tem 7.989 páginas no TJGO — ~65 h de fila a ~30 s
    // por página, horas de um worker que todos os clientes dividem. Pela tela vai até o teto; o
    // resto é pedido ao suporte.
    config()->set('advocacia.paginacao.teto_paginas_por_consulta', 200);
    config()->set('advocacia.paginacao.max_paginas', 50);
    $r = resultadoComBloco(['total_paginas' => 7989, 'pagina_atual' => 1, 'tem_mais_paginas' => true, 'registros' => []]);

    $servico = app(ExpansaoPaginasService::class);
    $o = $servico->orcamento($r, 'tjsp_primeiro_grau');
    $oferta = $servico->oferta($r, 'tjsp_primeiro_grau');

    expect($o['paginas_disponiveis'])->toBe(199)
        ->and($o['paginas_restantes'])->toBe(50)
        ->and($o['total_paginas_consultaveis'])->toBe(200)
        ->and($o['paginas_fora_limite'])->toBe(7789)
        ->and($oferta['teto_da_conta'])->toBe(200)
        ->and($oferta['contato_url'])->toContain('/app/suporte');
});

test('teto atingido: nada a vender, mas a oferta vira AVISO com o caminho do suporte', function () {
    config()->set('advocacia.paginacao.teto_paginas_por_consulta', 200);
    $r = resultadoComBloco([
        'total_paginas' => 7989, 'pagina_atual' => 1, 'tem_mais_paginas' => true, 'registros' => [],
        'paginas_coletadas' => range(1, 200),
    ]);

    $servico = app(ExpansaoPaginasService::class);

    expect($servico->orcamento($r, 'tjsp_primeiro_grau'))->toBeNull();

    $aviso = $servico->oferta($r, 'tjsp_primeiro_grau');
    expect($aviso['teto_atingido'])->toBeTrue()
        ->and($aviso['total_paginas_origem'])->toBe(7989)
        ->and($aviso['teto_da_conta'])->toBe(200)
        ->and($aviso['contato_url'])->toContain('/app/suporte')
        ->and(urldecode($aviso['contato_url']))->toContain('7.989 páginas');
});

test('relação que cabe no teto não gera aviso de teto', function () {
    config()->set('advocacia.paginacao.teto_paginas_por_consulta', 200);
    $r = resultadoComBloco(['total_paginas' => 10, 'pagina_atual' => 1, 'tem_mais_paginas' => true, 'registros' => [], 'paginas_coletadas' => range(1, 10)]);

    expect(app(ExpansaoPaginasService::class)->oferta($r, 'tjsp_primeiro_grau'))->toBeNull();
});
