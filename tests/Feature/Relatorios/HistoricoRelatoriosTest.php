<?php

use App\Models\RelatorioPedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function pedidoHistoricoRelatorio(User $user, array $dados = []): RelatorioPedido
{
    $pedido = (new RelatorioPedido)->forceFill(array_merge([
        'user_id' => $user->id, 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ',
        'tipo' => 'essencial', 'ufs' => ['DF'], 'finalidade' => 'Análise de risco do fornecedor.',
        'status' => 'fila', 'preco_cobrado' => 39, 'nome_informado' => 'Empresa da conta',
    ], $dados));
    $pedido->save();

    return $pedido;
}

it('pagina o histórico da conta e oferece acesso ao pedido por rota própria', function () {
    $user = User::factory()->create(['is_admin' => true]);
    foreach (range(1, 31) as $i) {
        $pedido = pedidoHistoricoRelatorio($user, ['nome_informado' => 'Empresa '.$i]);
    }
    pedidoHistoricoRelatorio(User::factory()->create(), ['nome_informado' => 'Outra conta']);

    $this->actingAs($user)->get('/app/relatorios/historico')
        ->assertOk()->assertSee('Histórico de Relatórios')
        ->assertSee(route('app.relatorios.index', ['pedido' => $pedido->id]), false)
        ->assertDontSee('Outra conta')->assertViewHas('paginacao', fn ($p) => $p->total() === 31 && $p->count() === 20);
    $this->get('/app/relatorios/historico?page=2')->assertOk()
        ->assertViewHas('paginacao', fn ($p) => $p->count() === 11);
});

it('filtra nome, tipo, situação e datas usando o dia de São Paulo', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $pedido = pedidoHistoricoRelatorio($user, [
        'dados_identificacao' => ['nome' => 'Empresa buscada'], 'tipo' => 'completo', 'status' => 'pronto',
        'created_at' => '2026-10-11 01:30:00',
    ]);
    pedidoHistoricoRelatorio($user, ['nome_informado' => 'Empresa buscada', 'created_at' => '2026-10-11 10:00:00']);

    $this->actingAs($user)->get('/app/relatorios/historico?busca=buscada&tipo=completo&status=pronto&data_inicio=2026-10-10&data_fim=2026-10-10')
        ->assertOk()->assertViewHas('historico', fn ($h) => array_column($h, 'id') === [$pedido->id]);
    $this->get('/app/relatorios/historico?busca=00.000.000%2F0001-91&data_fim=2026-10-10')
        ->assertOk()->assertViewHas('historico', fn ($h) => array_column($h, 'id') === [$pedido->id]);
    $this->get('/app/relatorios/historico?busca=inexistente')->assertOk()->assertSee('Nenhum relatório encontrado');
});

it('retorna a view parcial no SPA', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/relatorios/historico', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Histórico de Relatórios')->assertDontSee('<!DOCTYPE html>', false);
});

it('preserva o gate de produto no histórico', function () {
    config(['relatorios.liberado_para' => 'admin']);
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/relatorios/historico')->assertForbidden();
    $this->get('/app/relatorios')->assertOk()->assertDontSee('data-abas-produto="relatorios"', false);
});

it('retoma pedido antigo fora dos 30 recentes e impede acesso a outra conta', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $antigo = pedidoHistoricoRelatorio($user);
    foreach (range(1, 31) as $i) {
        pedidoHistoricoRelatorio($user);
    }
    $alheio = pedidoHistoricoRelatorio(User::factory()->create());

    $this->actingAs($user)->get('/app/relatorios?pedido='.$antigo->id)->assertOk()
        ->assertViewHas('pedidoSelecionado', fn ($p) => $p['id'] === $antigo->id);
    $this->get('/app/relatorios?pedido='.$alheio->id)->assertNotFound();
});

it('recusa filtros inválidos antes de consultar o histórico', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->getJson('/app/relatorios/historico?tipo=invalido&status=invalido&data_inicio=2026-10-11&data_fim=2026-10-10')
        ->assertUnprocessable()->assertJsonValidationErrors(['tipo', 'status', 'data_fim']);
});

it('abre Relatórios no Estúdio só para o titular administrador, com os pedidos e a paginação dos filtros', function () {
    config(['relatorios.liberado_para' => 'todos', 'relatorios.conhecer.liberado_para' => 'ninguem']);
    $url = '/app/relatorios/historico?estudio=1';
    $outro = User::factory()->create();
    pedidoHistoricoRelatorio($outro, ['nome_informado' => 'Empresa de outra conta']);
    $this->actingAs($outro)->get($url)->assertForbidden();

    $admin = User::factory()->create(['is_admin' => true]);
    foreach (range(1, 21) as $i) {
        $pedido = pedidoHistoricoRelatorio($admin, ['nome_informado' => 'Empresa de Serviços e Participações '.$i]);
    }
    $pagina = $this->actingAs($admin)->get($url)->assertOk();
    $pagina->assertSeeInOrder(['id="studioHeader"', '<h1>Relatórios</h1>', 'href="#pedidos"', 'Meus Pedidos (21)', '</header>',
        'Pedir um Relatório', 'Pedir Essencial', 'id="pedidos"', 'Todos', 'Em Andamento', 'Prontos', 'Com Apontamentos'], false)
        ->assertSee(route('app.relatorios.index', ['tipo' => 'essencial']), false)
        ->assertDontSee('Judicial');
    $this->get($url.'&situacao=andamento')->assertOk()
        ->assertViewIs('autenticado.investigacao.relatorios')
        ->assertSee('id="rail"', false)->assertSee('od-paginacao')
        ->assertSee('estudio=1&situacao=andamento&page=2#pedidos')
        ->assertSee(route('app.relatorios.index', ['pedido' => $pedido->id]), false)
        ->assertSee('Na Fila')
        ->assertDontSee('Empresa de outra conta');
    $this->get($url.'&situacao=prontos')->assertOk()->assertSee('Nenhum Pedido Encontrado');
    $this->getJson($url.'&situacao=outra')->assertUnprocessable()->assertJsonValidationErrors(['situacao']);
});

/** Resultado de uma empresa no KYC: tudo consultado, com ou sem um processo no TJSP. */
function dadosChecagemTela(string $nome, bool $processo = false): array
{
    $dados = [
        'razao_social' => $nome, 'situacao_cadastral' => 'ATIVA',
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []],
        'quod_restritivo_acoes' => ['status' => 'Negativa', 'nada_consta' => true],
        'cndt' => ['status' => 'Negativa', 'data_validade' => '20/06/2027'],
    ];
    foreach (\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::chaves() as $chave) {
        $dados[$chave] = ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []];
    }
    if ($processo) {
        $dados['pdpj_processos_tjsp'] = ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
            'registros' => [['processo' => '0000001-00.2026.8.26.0001', 'classe' => 'EXECUÇÃO DE TÍTULO EXTRAJUDICIAL']]];
    }

    return $dados;
}

function loteChecagemTela(User $user, array $empresas, string $status = 'concluido', ?string $origem = null): \App\Models\ConsultaLote
{
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id, 'status' => $status, 'total_participantes' => count($empresas),
        'creditos_cobrados' => 2.90 * count($empresas), 'tab_id' => (string) \Illuminate\Support\Str::uuid(), 'origem' => $origem,
        'resultado_resumo' => ['kyc' => ['partes' => ['dividas', 'cobrancas', 'trabalhista', 'processos'], 'pacotes' => count($empresas)]],
    ]);
    $cliente = \App\Models\Cliente::firstOrCreate(['user_id' => $user->id, 'documento' => '11444777000161'], ['razao_social' => 'CLIENTE', 'ativo' => true]);
    foreach ($empresas as $documento => [$nome, $processo]) {
        $participante = \App\Models\Participante::create(['user_id' => $user->id, 'cliente_id' => $cliente->id,
            'documento' => (string) $documento, 'razao_social' => $nome]);
        $lote->participantes()->attach($participante->id);
        \App\Models\ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'participante_id' => $participante->id,
            'alvo_documento' => (string) $documento, 'status' => 'sucesso', 'resultado_dados' => dadosChecagemTela($nome, $processo)]);
    }

    return $lote;
}

it('Meus Pedidos junta relatórios e Checagens de Empresa, com busca e situação', function () {
    config(['relatorios.liberado_para' => 'todos', 'relatorios.conhecer.liberado_para' => 'ninguem']);
    $admin = User::factory()->create(['is_admin' => true]);
    app(\App\Services\Accounts\AccountService::class)->ensureForOwner($admin);
    $relatorio = pedidoHistoricoRelatorio($admin, ['nome_informado' => 'Mariana Costa Prado', 'status' => 'pronto',
        'semaforo' => 'vermelho', 'created_at' => now()->subDays(2)]);
    pedidoHistoricoRelatorio($admin, ['nome_informado' => 'Bruno Teixeira Lima', 'status' => 'pronto', 'semaforo' => 'verde',
        'created_at' => now()->subDays(3)]);
    $varias = loteChecagemTela($admin, ['11222333000181' => ['ATLAS COMERCIO LTDA', true], '11444777000161' => ['LIMA DISTRIBUIDORA LTDA', false]]);
    $limpa = loteChecagemTela($admin, ['33555777000171' => ['SOL VAREJO ME', false]]);
    loteChecagemTela($admin, ['22444666000171' => ['NORTE PAGAMENTOS LTDA', false]], origem: \App\Models\ConsultaLote::ORIGEM_API);
    $url = '/app/relatorios/historico?estudio=1';

    $this->actingAs($admin)->get($url)->assertOk()
        ->assertSeeInOrder(['Checagem de Empresa', 'Novo', 'Por Empresa', "R$\u{A0}2,90", 'Pronto em', 'Até 5 Min', 'data-checagem'], false)
        ->assertSeeInOrder(['Sol Varejo ME', 'Sem Apontamentos', 'Checagem de 2 Empresas', 'Com Apontamentos',
            'Mariana Costa Prado', 'Alto Risco', 'Bruno Teixeira Lima', 'Pronto'])
        ->assertSee(route('app.consulta.kyc.resultado', ['lote' => $varias->id]), false)
        ->assertDontSee('Norte Pagamentos');
    $this->get($url.'&situacao=apontamentos')->assertOk()
        ->assertViewHas('pedidos', fn ($p) => array_column($p, 'nome') === ['Checagem de 2 Empresas', 'Mariana Costa Prado']);
    $this->get($url.'&busca=11.444.777/0001-61')->assertOk()
        ->assertViewHas('pedidos', fn ($p) => array_column($p, 'href') === [route('app.consulta.kyc.resultado', ['lote' => $varias->id])]);
    $this->get($url.'&busca=sol varejo')->assertOk()
        ->assertViewHas('pedidos', fn ($p) => array_column($p, 'href') === [route('app.consulta.kyc.resultado', ['lote' => $limpa->id])]);
    $this->get($url.'&busca=mariana')->assertOk()
        ->assertViewHas('pedidos', fn ($p) => array_column($p, 'href') === [route('app.relatorios.index', ['pedido' => $relatorio->id, 'estudio' => 1])]);

    $this->get(route('app.consulta.kyc.resultado', ['lote' => $varias->id, 'empresa' => 'p'.$varias->participantes()->orderBy('participantes.id')->value('participantes.id')]))
        ->assertOk()
        ->assertViewHas('contagem', ['com' => 1, 'sem' => 1, 'incompleta' => 0, 'checando' => 0])
        ->assertSeeInOrder(['Atlas Comercio LTDA', 'Com Apontamentos', 'Resultado', '1 Processo', 'Cadastro na Receita Federal',
            'Ativa', 'Dívida Ativa da União', 'Nada Consta', 'Processos em', 'Execução de Título Extrajudicial', 'TJSP']);
});
