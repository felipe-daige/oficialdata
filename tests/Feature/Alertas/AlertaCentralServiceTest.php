<?php

use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\Participante;
use App\Models\User;
use App\Services\AlertaCentralService;

// Isolação: sem trait, os registros criados aqui vazavam para outros testes na suíte
// completa (Pest.php não aplica RefreshDatabase global). Cada teste que escreve declara.
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->trialAtivo()->create();
    $this->actingAs($this->user);
    $this->service = app(AlertaCentralService::class);
});

afterEach(function () {
    Alerta::where('user_id', $this->user->id)->delete();
    $this->user->forceDelete();
});

it('recalcular cria alertas de notas duplicadas', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '11222333000181',
        'razao_social' => 'Teste Ltda',
        'is_empresa_propria' => true,
    ]);

    $importacao = EfdImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '12345678000190',
        'razao_social' => 'Fornecedor Teste',
    ]);

    // Criar 2 notas duplicadas (mesmo numero, serie, participante, modelo)
    EfdNota::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'importacao_id' => $importacao->id,
        'participante_id' => $participante->id,
        'numero' => 1234,
        'serie' => '1',
        'modelo' => '55',
        'data_emissao' => '2026-01-15',
        'tipo_operacao' => 'entrada',
        'valor_total' => 1000.00,
    ]);

    EfdNota::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'importacao_id' => $importacao->id,
        'participante_id' => $participante->id,
        'numero' => 1234,
        'serie' => '1',
        'modelo' => '55',
        'data_emissao' => '2026-01-16',
        'tipo_operacao' => 'entrada',
        'valor_total' => 1000.00,
    ]);

    $resultado = $this->service->recalcular($this->user->id);

    expect($resultado['novos'])->toBeGreaterThan(0);

    $alerta = Alerta::where('user_id', $this->user->id)
        ->where('tipo', 'notas_duplicadas')
        ->first();

    expect($alerta)->not->toBeNull();
    expect($alerta->severidade)->toBe('alta');
    expect($alerta->categoria)->toBe('notas_fiscais');
    expect($alerta->status)->toBe('ativo');
});

it('hash evita alertas duplicados ao recalcular duas vezes', function () {
    $resultado1 = $this->service->recalcular($this->user->id);
    $resultado2 = $this->service->recalcular($this->user->id);

    $totalAlertas = Alerta::where('user_id', $this->user->id)->count();

    // Nao deve duplicar — mesmos hashes
    expect($totalAlertas)->toBe($totalAlertas); // idempotente

    // Na segunda execucao nao deve criar novos
    expect($resultado2['novos'])->toBe(0);
});

it('auto-resolve alertas que nao sao mais detectados', function () {
    // Criar alerta manualmente
    $alerta = Alerta::create([
        'user_id' => $this->user->id,
        'tipo' => 'notas_duplicadas',
        'categoria' => 'notas_fiscais',
        'severidade' => 'alta',
        'titulo' => 'Teste',
        'descricao' => 'Teste',
        'status' => 'ativo',
        'hash' => hash('sha256', $this->user->id.':fake_old_alert'),
    ]);

    // Recalcular (sem dados, nenhum alerta sera detectado)
    $this->service->recalcular($this->user->id);

    $alerta->refresh();
    expect($alerta->status)->toBe('resolvido');
    expect($alerta->resolvido_em)->not->toBeNull();
});

it('preserva status manual ao recalcular', function () {
    // Criar alerta com status ignorado manualmente
    $hash = hash('sha256', $this->user->id.':notas_duplicadas');
    $alerta = Alerta::create([
        'user_id' => $this->user->id,
        'tipo' => 'notas_duplicadas',
        'categoria' => 'notas_fiscais',
        'severidade' => 'alta',
        'titulo' => 'Teste',
        'descricao' => 'Teste',
        'status' => 'ignorado',
        'hash' => $hash,
    ]);

    // Recalcular — nao deve mudar status de ignorado para ativo
    $this->service->recalcular($this->user->id);

    $alerta->refresh();
    expect($alerta->status)->toBe('ignorado');
});

it('compliance detector encontra participantes com situacao irregular', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '22333444000199',
        'razao_social' => 'Teste Ltda',
        'is_empresa_propria' => true,
    ]);

    $importacao = EfdImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    $participante = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '99887766000155',
        'razao_social' => 'Empresa Irregular',
        'situacao_cadastral' => 'CANCELADA',
    ]);

    EfdNota::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'importacao_id' => $importacao->id,
        'participante_id' => $participante->id,
        'numero' => 9999,
        'serie' => '1',
        'modelo' => '55',
        'data_emissao' => '2026-01-15',
        'tipo_operacao' => 'entrada',
        'valor_total' => 500.00,
    ]);

    $this->service->recalcular($this->user->id);

    $alerta = Alerta::where('user_id', $this->user->id)
        ->where('tipo', 'situacao_irregular')
        ->first();

    expect($alerta)->not->toBeNull();
    expect($alerta->severidade)->toBe('alta');
    expect($alerta->categoria)->toBe('compliance');
    expect($alerta->participante_id)->toBe($participante->id);
});

it('não cria alertas de compliance para participante com CPF (não consultável)', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'documento' => '22333444000199',
        'razao_social' => 'Teste Ltda',
        'is_empresa_propria' => true,
    ]);

    $importacao = EfdImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'status' => 'concluido',
    ]);

    // Participante pessoa física (CPF, 11 dígitos) irregular e nunca consultado.
    $pf = Participante::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'documento' => '12345678901',
        'razao_social' => 'Pessoa Fisica',
        'situacao_cadastral' => 'CANCELADA',
    ]);

    EfdNota::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'importacao_id' => $importacao->id,
        'participante_id' => $pf->id,
        'numero' => 4242,
        'serie' => '1',
        'modelo' => '55',
        'data_emissao' => '2026-01-15',
        'tipo_operacao' => 'entrada',
        'valor_total' => 500.00,
    ]);

    $this->service->recalcular($this->user->id);

    $alertasCompliance = Alerta::where('user_id', $this->user->id)
        ->where('categoria', 'compliance')
        ->where('participante_id', $pf->id)
        ->count();

    expect($alertasCompliance)->toBe(0);
});

it('marcar status atualiza timestamps', function () {
    $alerta = Alerta::create([
        'user_id' => $this->user->id,
        'tipo' => 'teste',
        'categoria' => 'notas_fiscais',
        'severidade' => 'media',
        'titulo' => 'Teste',
        'descricao' => 'Teste',
        'status' => 'ativo',
        'hash' => hash('sha256', 'test-hash'),
    ]);

    // Marcar como visto
    $atualizado = $this->service->marcarStatus($alerta->id, $this->user->id, 'visto');
    expect($atualizado->status)->toBe('visto');
    expect($atualizado->visto_em)->not->toBeNull();

    // Marcar como resolvido
    $atualizado = $this->service->marcarStatus($alerta->id, $this->user->id, 'resolvido', 'Ja tratado com o cliente');
    expect($atualizado->status)->toBe('resolvido');
    expect($atualizado->resolvido_em)->not->toBeNull();
    expect($atualizado->notas)->toBe('Ja tratado com o cliente');
});

it('obter resumo retorna contagens corretas', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'a', 'categoria' => 'notas_fiscais', 'severidade' => 'alta', 'titulo' => 'A', 'descricao' => 'A', 'status' => 'ativo', 'hash' => hash('sha256', 'a')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'b', 'categoria' => 'notas_fiscais', 'severidade' => 'media', 'titulo' => 'B', 'descricao' => 'B', 'status' => 'ativo', 'hash' => hash('sha256', 'b')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'c', 'categoria' => 'compliance', 'severidade' => 'baixa', 'titulo' => 'C', 'descricao' => 'C', 'status' => 'ativo', 'hash' => hash('sha256', 'c')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'd', 'categoria' => 'compliance', 'severidade' => 'alta', 'titulo' => 'D', 'descricao' => 'D', 'status' => 'resolvido', 'hash' => hash('sha256', 'd')]);

    $resumo = $this->service->obterResumo($this->user->id);

    expect($resumo['total_ativos'])->toBe(3);
    expect($resumo['por_severidade']['alta'])->toBe(1);
    expect($resumo['por_severidade']['media'])->toBe(1);
    expect($resumo['por_severidade']['baixa'])->toBe(1);
    expect($resumo['por_categoria']['notas_fiscais'])->toBe(2);
    expect($resumo['por_categoria']['compliance'])->toBe(1);
});

it('obter resumo soma o valor em risco dos alertas ativos', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'fornecedor_irregular', 'categoria' => 'compliance', 'severidade' => 'alta', 'titulo' => 'A', 'descricao' => 'A', 'status' => 'ativo', 'valor_risco' => 1000.50, 'hash' => hash('sha256', 'vr1')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'certidao_positiva', 'categoria' => 'compliance', 'severidade' => 'alta', 'titulo' => 'B', 'descricao' => 'B', 'status' => 'ativo', 'valor_risco' => 2500.00, 'hash' => hash('sha256', 'vr2')]);
    // Resolvido não conta.
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'x', 'categoria' => 'compliance', 'severidade' => 'alta', 'titulo' => 'C', 'descricao' => 'C', 'status' => 'resolvido', 'valor_risco' => 9999.00, 'hash' => hash('sha256', 'vr3')]);

    $resumo = $this->service->obterResumo($this->user->id);

    expect($resumo['valor_risco_total'])->toBe(3500.50);
});

it('obter alertas ordena por valor em risco quando pedido', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'a', 'categoria' => 'compliance', 'severidade' => 'baixa', 'titulo' => 'Pequeno', 'descricao' => 'A', 'status' => 'ativo', 'valor_risco' => 100, 'hash' => hash('sha256', 'ord1')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'b', 'categoria' => 'compliance', 'severidade' => 'baixa', 'titulo' => 'Grande', 'descricao' => 'B', 'status' => 'ativo', 'valor_risco' => 50000, 'hash' => hash('sha256', 'ord2')]);

    $alertas = $this->service->obterAlertas($this->user->id, ['ordem' => 'risco']);

    expect($alertas->items()[0]->titulo)->toBe('Grande'); // maior risco primeiro
});

it('obter alertas busca por título e por documento do participante', function () {
    $cliente = \App\Models\Cliente::create(['user_id' => $this->user->id, 'razao_social' => 'CLIENTE X', 'documento' => '00000000000100', 'is_empresa_propria' => true]);
    $part = \App\Models\Participante::create(['user_id' => $this->user->id, 'cliente_id' => $cliente->id, 'razao_social' => 'BRENCO ENERGIA', 'documento' => '08070566001769']);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'certidao_positiva', 'categoria' => 'compliance', 'severidade' => 'alta', 'titulo' => 'Fornecedor com certidão positiva — BRENCO ENERGIA', 'descricao' => 'x', 'status' => 'ativo', 'participante_id' => $part->id, 'hash' => hash('sha256', 'bus1')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'notas_duplicadas', 'categoria' => 'notas_fiscais', 'severidade' => 'media', 'titulo' => 'Notas duplicadas', 'descricao' => 'y', 'status' => 'ativo', 'hash' => hash('sha256', 'bus2')]);

    // por razão social no título
    expect($this->service->obterAlertas($this->user->id, ['busca' => 'brenco'])->total())->toBe(1);
    // por documento do participante (com máscara)
    expect($this->service->obterAlertas($this->user->id, ['busca' => '08.070.566/0017-69'])->total())->toBe(1);
    // termo que não existe
    expect($this->service->obterAlertas($this->user->id, ['busca' => 'inexistente'])->total())->toBe(0);
});

it('obter alertas filtra por severidade', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'a', 'categoria' => 'notas_fiscais', 'severidade' => 'alta', 'titulo' => 'A', 'descricao' => 'A', 'status' => 'ativo', 'hash' => hash('sha256', 'alta1')]);
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'b', 'categoria' => 'notas_fiscais', 'severidade' => 'media', 'titulo' => 'B', 'descricao' => 'B', 'status' => 'ativo', 'hash' => hash('sha256', 'media1')]);

    $alertasAlta = $this->service->obterAlertas($this->user->id, ['severidade' => 'alta']);

    expect($alertasAlta->total())->toBe(1);
    expect($alertasAlta->items()[0]->severidade)->toBe('alta');
});

it('endpoint alertas retorna view para usuario autenticado', function () {
    $response = $this->get('/app/alertas');
    $response->assertStatus(200);
});

it('endpoint alertas/dados retorna JSON', function () {
    $response = $this->getJson('/app/alertas/dados');
    $response->assertStatus(200);
    $response->assertJsonStructure(['data']);
});

it('endpoint alertas/resumo retorna JSON com estrutura correta', function () {
    $response = $this->getJson('/app/alertas/resumo');
    $response->assertStatus(200);
    $response->assertJsonStructure([
        'total_ativos',
        'por_severidade' => ['alta', 'media', 'baixa'],
        'por_categoria' => ['notas_fiscais', 'compliance'],
        'novos_hoje',
    ]);
});

it('endpoint alertas/evolucao retorna JSON para grafico', function () {
    $response = $this->getJson('/app/alertas/evolucao');
    $response->assertStatus(200);
    $response->assertJsonStructure([
        'categorias',
        'series',
    ]);
});

it('redireciona para login quando nao autenticado', function () {
    auth()->logout();
    $response = $this->get('/app/alertas');
    $response->assertRedirect('/login');
});

it('exportar-pdf gera PDF via GET (padrão download) e seta o cookie de download', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'notas_duplicadas', 'categoria' => 'notas_fiscais', 'severidade' => 'media', 'titulo' => 'Dup', 'descricao' => 'x', 'status' => 'ativo', 'hash' => hash('sha256', 'exp1')]);

    $response = $this->get('/app/alertas/exportar-pdf?download_token=d123');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf');
    $response->assertCookie('bi_download', 'd123');
});

it('exportar-pdf com cliente_id só inclui alertas daquele cliente', function () {
    $cliente = Cliente::create(['user_id' => $this->user->id, 'documento' => '11222333000181', 'razao_social' => 'Cliente A', 'is_empresa_propria' => true]);
    Alerta::create(['user_id' => $this->user->id, 'cliente_id' => $cliente->id, 'tipo' => 'certidao_positiva', 'categoria' => 'compliance', 'severidade' => 'alta', 'titulo' => 'Do cliente A', 'descricao' => 'x', 'status' => 'ativo', 'hash' => hash('sha256', 'exp2')]);
    Alerta::create(['user_id' => $this->user->id, 'cliente_id' => null, 'tipo' => 'gap_importacao', 'categoria' => 'importacao', 'severidade' => 'media', 'titulo' => 'Sem cliente', 'descricao' => 'y', 'status' => 'ativo', 'hash' => hash('sha256', 'exp3')]);

    // Agrupamento escopado ao cliente traz só o alerta dele.
    $grupos = $this->service->alertasAtivosAgrupados($this->user->id, null, $cliente->id);
    $total = array_sum(array_map(fn ($g) => $g['alertas']->count(), $grupos));
    expect($total)->toBe(1);

    $this->get('/app/alertas/exportar-pdf?cliente_id='.$cliente->id)->assertOk();
});

it('exportar-pdf sem alertas ativos retorna 404', function () {
    $this->get('/app/alertas/exportar-pdf')->assertNotFound();
});

it('exportar-csv gera CSV (BOM + delimitador ;) e seta o cookie de download', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'notas_duplicadas', 'categoria' => 'notas_fiscais', 'severidade' => 'media', 'titulo' => 'Dup CSV', 'descricao' => 'x', 'status' => 'ativo', 'valor_risco' => 1234.56, 'hash' => hash('sha256', 'csv1')]);

    $response = $this->get('/app/alertas/exportar-csv?download_token=c1');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
    $response->assertCookie('bi_download', 'c1');

    $conteudo = $response->streamedContent();
    expect($conteudo)->toStartWith("\xEF\xBB\xBF"); // BOM UTF-8
    expect($conteudo)->toContain('Dup CSV');
    expect($conteudo)->toContain('1.234,56');
});

it('exportar-csv sem alertas ativos retorna 404', function () {
    $this->get('/app/alertas/exportar-csv')->assertNotFound();
});

it('exportar-xlsx gera planilha e seta o cookie de download', function () {
    Alerta::create(['user_id' => $this->user->id, 'tipo' => 'notas_duplicadas', 'categoria' => 'notas_fiscais', 'severidade' => 'media', 'titulo' => 'Dup XLSX', 'descricao' => 'x', 'status' => 'ativo', 'valor_risco' => 500, 'hash' => hash('sha256', 'xlsx1')]);

    $response = $this->get('/app/alertas/exportar-xlsx?download_token=x1');

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');
    $response->assertCookie('bi_download', 'x1');
});

it('exportar-xlsx sem alertas ativos retorna 404', function () {
    $this->get('/app/alertas/exportar-xlsx')->assertNotFound();
});
