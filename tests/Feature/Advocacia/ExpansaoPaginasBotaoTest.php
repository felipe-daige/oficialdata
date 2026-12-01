<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // A página extra custa o mesmo que a página 1 no plano; a conta dos testes é R$ 1,00 por página.
    \App\Models\FontePreco::updateOrCreate(['chave' => 'tjsp_primeiro_grau'], ['preco' => 1.00, 'ativo' => true]);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.paginacao.preco_pagina_adicional', 0.50);
    config()->set('advocacia.paginacao.max_paginas', 40);
});

/** Lote avulso concluído com o bloco do TJSP paginado pela metade. */
function loteComPaginasPendentes(User $user, bool $temMais = true): array
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '02558157000162',
        'razao_social' => 'ALVO TESTE',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['tjsp_primeiro_grau'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 't',
    ]);
    $lote->participantes()->attach($participante->id);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'ALVO TESTE',
            '_alvo_contexto' => ['documento' => '02558157000162', 'tipo_pessoa' => 'PJ'],
            'tjsp_primeiro_grau' => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 25,
                'registros' => [['processo' => '1000001-11.2024.8.26.0100', 'classe' => 'Execução Fiscal']],
                'pagina_atual' => 1, 'total_paginas' => 40, 'tem_mais_paginas' => $temMais,
                'mensagem' => 'Constam pelo menos 25 processo(s)...',
            ],
            'consultas_realizadas' => ['tjsp_primeiro_grau'],
        ],
    ]);

    return [$lote, $resultado];
}

/** Lote SIGEF truncado: informa páginas, mas a fonte não tem expansão homologada. */
function loteSigefTruncado(User $user): array
{
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '52998224725',
        'razao_social' => 'PROPRIETÁRIO TESTE',
    ]);

    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null,
        'fontes_selecionadas' => ['sigef_parcelas'],
        'status' => ConsultaLote::STATUS_CONCLUIDO,
        'total_participantes' => 1, 'creditos_cobrados' => 1.00, 'tab_id' => 'sigef',
    ]);
    $lote->participantes()->attach($participante->id);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $participante->id,
        'user_id' => $user->id,
        'status' => 'sucesso',
        'consultado_em' => now(),
        'resultado_dados' => [
            'razao_social' => 'PROPRIETÁRIO TESTE',
            '_alvo_contexto' => ['documento' => '52998224725', 'tipo_pessoa' => 'PF'],
            'sigef_parcelas' => [
                'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 94,
                'comprovante_arquivo' => "comprovantes/{$user->id}/2026/08/sigef-parcelas.pdf",
                'parcelas' => [[
                    'nome' => 'Fazenda Rio Corrente - GLEBA A',
                    'codigo_parcela' => 'dca4a53a-236c-439e-aaa6-d2bb66a5e179',
                    'matricula' => '4528 (1 de 12)', 'cns' => '06.354-5',
                    'area_ha' => '175.6627', 'detentor' => 'PROPRIETÁRIO TESTE',
                ]],
                'pagina_atual' => 1, 'total_paginas' => 10, 'tem_mais_paginas' => true,
                'mensagem' => '94 parcelas certificadas encontradas. Esta consulta trouxe 10 parcelas.',
            ],
            'consultas_realizadas' => ['sigef_parcelas'],
        ],
    ]);

    return [$lote, $resultado];
}

it('mostra o seletor de paginas com o preco exato no detalhe do lote', function () {
    $user = User::factory()->create();
    [$lote, $resultado] = loteComPaginasPendentes($user);

    // 39 páginas restantes × o preço que o serviço COBRA (`orcamento`, o mesmo que `iniciar()`
    // debita). 🔴 Até 2026-09-23 este teste exigia o fixo `preco_pagina_adicional` (R$ 0,50) — o
    // card anunciava um valor e o débito era outro; o lote 739 mostrou "R$ 20,00" na tela e R$ 0,00
    // na cobrança.
    $orc = app(App\Services\Consultas\ExpansaoPaginasService::class)->orcamento($resultado, 'tjsp_primeiro_grau');
    $total = 'R$ '.number_format($orc['preco'], 2, ',', '.');
    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('39 páginas disponíveis')
        ->assertSee('até 25 processos por página')
        ->assertSee('Quantidade de páginas')
        ->assertSee('Carregar 39 páginas: '.$total)
        // Campo e botão na MESMA linha e com a mesma altura (h-11); o rótulo fica sozinho em cima.
        // A versão em grade desalinhava: o rótulo quebrava em 2 linhas na coluna de 9rem.
        ->assertSee('mt-1 flex flex-col gap-3 sm:flex-row', false)
        ->assertSee('auth-control h-11 w-full shrink-0', false)
        ->assertSee('auth-control inline-flex h-11 w-full', false)
        // Modal de confirmação: é uma COBRANÇA, então a conta fechada precisa estar na página.
        ->assertSee('id="expandir-paginas-modal"', false)
        ->assertSee('Carregar páginas adicionais')
        ->assertSee('estornada automaticamente');
});

it('oferece somente as paginas seguras do SIGEF e estrutura cada registro para leitura', function () {
    $user = User::factory()->create();
    [$lote, $resultado] = loteSigefTruncado($user);
    $orc = app(App\Services\Consultas\ExpansaoPaginasService::class)->orcamento($resultado, 'sigef_parcelas');

    $html = $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertSee('94 parcelas certificadas encontradas. Esta consulta trouxe 10 parcelas.')
        ->assertSee('4 páginas disponíveis')
        ->assertSee('até 10 parcelas por página')
        ->assertSee('Carregar 4 páginas: R$ '.number_format($orc['preco'], 2, ',', '.'))
        ->assertSee('A origem informou 10 páginas no total')
        ->assertSee('coletar somente as 5 primeiras')
        ->assertSee('Fazenda Rio Corrente - GLEBA A')
        ->assertSee('dca4a53a-236c-439e-aaa6-d2bb66a5e179')
        ->assertSee('mt-2.5 grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2', false)
        ->assertDontSee('25 processos por página')
        ->assertDontSee('página(s)')
        ->getContent();

    expect(substr_count($html, 'Ver comprovante oficial'))->toBe(1)
        ->and($html)->toContain('data-comprovante-posicao="expansao"')
        ->and($html)->toContain('Comprovante dos resultados exibidos')
        ->and(strpos($html, 'Ver comprovante oficial'))->toBeLessThan(strpos($html, 'Carregar mais resultados'));
});

it('respeita a quantidade escolhida pelo usuario e nunca cobra alem do que falta', function () {
    // Sem o fake, a fila `sync` executaria o ExpandirPaginasJob dentro da request: ele tentaria a
    // chamada externa, falharia e ESTORNARIA tudo — o débito sumiria e o teste mediria outra coisa.
    // (A cadeia job+estorno tem cobertura própria em ExpandirPaginasJobTest.)
    Illuminate\Support\Facades\Queue::fake();

    $user = User::factory()->create();
    app(App\Services\SaldoService::class)->add($user, 50.0, 'manual_add', 'saldo de teste');
    [, $resultado] = loteComPaginasPendentes($user);

    // Escolha explícita de 3 páginas: R$ 1,50, não os R$ 19,50 do total.
    $this->actingAs($user)
        ->getJson("/app/consulta/resultado/{$resultado->id}/paginas/tjsp_primeiro_grau?paginas=3")
        ->assertOk()
        ->assertJson(['paginas_restantes' => 3, 'preco' => 3.0, 'paginas_disponiveis' => 39]);

    // Pedido absurdo é reduzido ao que existe — o número da tela é pedido, não autoridade.
    $this->actingAs($user)
        ->getJson("/app/consulta/resultado/{$resultado->id}/paginas/tjsp_primeiro_grau?paginas=9999")
        ->assertOk()
        ->assertJson(['paginas_restantes' => 39, 'preco' => 39.0]);

    $this->actingAs($user)
        ->postJson("/app/consulta/resultado/{$resultado->id}/paginas/tjsp_primeiro_grau", ['paginas' => 2])
        ->assertOk()
        ->assertJson(['success' => true, 'creditos_cobrados' => 2.0, 'paginas' => 2]);

    // Recarrega do banco: o débito ocorreu noutra instância do User (a da request).
    expect(app(App\Services\SaldoService::class)->getBalance(User::find($user->id)))->toBe(48.0);
});

it('nao mostra o botao quando a relacao ja esta completa', function () {
    $user = User::factory()->create();
    [$lote] = loteComPaginasPendentes($user, temMais: false);

    $this->actingAs($user)->get("/app/consulta/lote/{$lote->id}")
        ->assertOk()
        ->assertDontSee('páginas restantes');
});

it('orcamento nao cobra e expandir exige saldo', function () {
    $user = User::factory()->create();
    [, $resultado] = loteComPaginasPendentes($user);

    $this->actingAs($user)
        ->getJson("/app/consulta/resultado/{$resultado->id}/paginas/tjsp_primeiro_grau")
        ->assertOk()
        ->assertJson(['success' => true, 'paginas_restantes' => 39, 'preco' => 39.0]);

    // Sem saldo não roda nada — nenhuma chamada externa é feita.
    $this->actingAs($user)
        ->postJson("/app/consulta/resultado/{$resultado->id}/paginas/tjsp_primeiro_grau")
        ->assertStatus(422)
        ->assertJson(['success' => false, 'error' => 'Saldo insuficiente para buscar as páginas restantes.']);
});

it('resultado de outro usuario devolve 404 na expansao', function () {
    $dono = User::factory()->create();
    $intruso = User::factory()->create();
    [, $resultado] = loteComPaginasPendentes($dono);

    $this->actingAs($intruso)
        ->postJson("/app/consulta/resultado/{$resultado->id}/paginas/tjsp_primeiro_grau")
        ->assertStatus(404);
});

it('a vitrine mostra o botão de cobertura da CND Municipal com a contagem real', function () {
    $user = User::factory()->create();
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');

    $html = $this->actingAs($user)->get('/app/consultas')->assertOk()->getContent();

    // ⚠️ O teste quebrou sem que nada tivesse quebrado: o painel virou
    // `cobertura-cnd-municipal-*` (irmão do `cobertura-onr-*` e do `cobertura-previa-*`) e a
    // contagem passou a `App\Services\Consultas\Cobertura\CoberturaCndMunicipal::resumo()`.
    // Asserção sobre id de HTML é frágil por construção; o que ela precisa provar é que o gatilho
    // existe, anuncia o número VIVO e abre um painel com busca.
    $total = \App\Services\Consultas\Cobertura\CoberturaCndMunicipal::resumo()['municipios'];

    // O painel vem sob demanda (`/app/consultas/cobertura/municipal`), não embutido na página.
    $painel = $this->get('/app/consultas/cobertura/municipal')->assertOk()->getContent();

    expect($painel)->toContain('cobertura-cnd-municipal-modal')
        // O gatilho vive no card da fonte e anuncia quantos municípios existem. O rótulo é CURTO
        // ("3.347 mun.") de propósito: a palavra inteira estoura a linha do rodapé do card e sai
        // truncada, escondendo justamente o número que ele existe para mostrar.
        ->and($html)->toContain(number_format($total, 0, ',', '.').' mun.')
        // Busca dentro do painel.
        ->and($painel)->toContain('cobertura-cnd-municipal-busca')
        // O clique não pode fechar o modal de fontes que está atrás.
        ->and($html)->toContain('event.stopPropagation()');
});
