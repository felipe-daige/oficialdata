<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create([
        'trial_used' => true,
        'trial_expires_at' => now()->addDays(30),
        'trial_credits_remaining' => 50,
    ]);
    DB::table('clientes')->insert([
        'user_id' => $this->user->id, 'razao_social' => 'EMPRESA PROPRIA', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
});

dataset('telas de export', [
    'clientes' => ['/app/clientes', 'modal-exportar-clientes'],
    'participantes' => ['/app/participantes', 'modal-exportar-participantes'],
    'alertas' => ['/app/alertas', 'modal-exportar-alertas'],
]);

it('renderiza o botão único Gerar relatório e o modal de formato', function (string $url, string $modalId) {
    $resp = $this->actingAs($this->user)->get($url);

    $resp->assertOk();
    $html = $resp->getContent();

    expect($html)->toContain('id="app" class="auth-ui flex-1"');
    expect($html)->toContain('data-export-menu="'.$modalId.'"');
    expect($html)->toContain('Gerar relatório');
    expect($html)->toContain('auth-control');
    if ($url === '/app/alertas') {
        expect($html)->toContain('data-export-option="pdf"', 'stroke="#b91c1c"');
    } else {
        expect($html)->not->toContain('data-export-option="pdf"', 'modal-dossie-lote', 'btn-dossie-lote');
    }
    expect($html)->toContain('data-export-option="xlsx"');
    expect($html)->toContain('data-export-option="csv"');

    // Não sobrou nenhum botão inline do componente antigo.
    expect($html)->not->toContain('title="Em breve"');

    // Modal canônico (faixa azul) com os formatos como cartões; quem baixa é o botão do rodapé.
    expect($html)->toContain('data-mp-corpo', 'data-xm-opcao', 'data-xm-principal', 'window.ExportMenu');
    expect($html)->toContain('data-chip="Planilha Excel"', 'data-chip="Planilha CSV"');
    expect($html)->not->toContain('Planilhas</p>', 'download-overlay');

    // Ícone próprio por formato (tinta inline — nunca classe Tailwind de cor).
    expect($html)->toContain('stroke="#047857"');  // xlsx
    expect($html)->toContain('stroke="#1d4ed8"');  // csv
})->with('telas de export');

it('a senha é um interruptor do modal, com o documento da empresa e só no PDF', function () {
    $html = $this->actingAs($this->user)->get('/app/alertas')->getContent();

    expect($html)->toContain('id="modal-exportar-alertas-senha" class="xm-switch" role="switch" aria-checked="false"');
    expect($html)->toContain('data-senha-documento="00000000000100"', 'Copiar', 'od-export-senha');
    expect($html)->toMatch('/data-export-option="pdf"[^>]*data-senha="1"/');
    expect($html)->toMatch('/data-export-option="xlsx"[^>]*data-senha="0"/');
    expect($html)->not->toContain('exp-senha-', 'Sem CNPJ da empresa');
});

it('sem documento da empresa o interruptor fica desligado e aponta o cadastro', function () {
    DB::table('clientes')->where('user_id', $this->user->id)->update(['documento' => '']);

    $html = $this->actingAs($this->user)->get('/app/alertas')->getContent();

    expect($html)->toMatch('/id="modal-exportar-alertas-senha"[^>]*disabled/');
    expect($html)->toContain('Sem CNPJ da empresa, sai sem senha.', 'href="/app/minha-empresa"');
    expect($html)->not->toContain('data-senha-documento=');
});

it('clientes e participantes expõem a função de ids da seleção', function () {
    $clientes = $this->actingAs($this->user)->get('/app/clientes')->getContent();
    expect($clientes)->toContain('window.exportClientesIds');
    expect($clientes)->toContain('/app/clientes/exportar-xlsx');

    $participantes = $this->actingAs($this->user)->get('/app/participantes')->getContent();
    expect($participantes)->toContain('window.exportParticipantesIds');
    expect($participantes)->toContain('/app/participantes/exportar-csv');
});

it('privacidade usa o mesmo modal, com PDF, JSON e CSV', function () {
    $html = $this->actingAs($this->user)->get('/app/perfil/privacidade')->getContent();

    expect($html)->toContain('data-export-menu="modal-exportar-privacidade"');
    expect($html)->toContain('data-export-option="pdf"', 'data-export-option="json"', 'data-export-option="csv"');
    expect($html)->toContain('/app/privacidade/exportar');
});

it('POST de export anexa o cookie bi_download para o overlay fechar', function () {
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $this->user->id, 'razao_social' => 'ACME', 'documento' => '11222333000181',
        'is_empresa_propria' => false, 'ativo' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->user)
        ->post('/app/clientes/exportar-csv', ['ids' => [$clienteId], 'download_token' => 'tok123'])
        ->assertOk()
        ->assertCookie('bi_download', 'tok123');
});

it('oferece o XLSX direto nas ações do cliente', function () {
    $cliente = \App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '11222333000181',
        'tipo_pessoa' => 'PJ', 'razao_social' => 'ACME LTDA', 'ativo' => true,
    ]);

    $html = $this->actingAs($this->user)->get('/app/cliente/'.$cliente->id)->assertOk()->getContent();

    expect($html)->toContain('data-proximos-passos');
    expect($html)->toContain('data-proximos-passos-acoes');
    expect($html)->toContain('data-proximos-passos-perigo');
    expect($html)->toContain('Ações do cliente');
    expect($html)->toContain('Excluir cliente');
    expect($html)->not->toContain('Visão Geral');
    expect($html)->not->toContain('Base vinculada ao cadastro');
    expect($html)->not->toContain('Notas unificadas EFD e XML');
    expect(substr_count($html, 'Gerar relatório (.xlsx)'))->toBe(1);
    expect($html)->not->toContain('aria-controls="modal-exportar-');
    expect($html)->toContain('data-download', '/app/cliente/'.$cliente->id.'/exportar-xlsx')
        ->not->toContain('/app/cliente/'.$cliente->id.'/dossie');
});

it('oferece o XLSX direto nas ações do participante', function () {
    $participante = \App\Models\Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '44555666000177',
        'razao_social' => 'FORNECEDOR SA', 'latitude' => -15.0, 'longitude' => -47.0,
    ]);

    $html = $this->actingAs($this->user)->get('/app/participante/'.$participante->id)->assertOk()->getContent();

    expect($html)->toContain('data-proximos-passos');
    expect($html)->toContain('data-proximos-passos-acoes');
    expect($html)->toContain('Ações do participante');
    expect($html)->toContain('Nova consulta');
    expect(substr_count($html, 'Gerar relatório (.xlsx)'))->toBe(1);
    expect($html)->not->toContain('aria-controls="modal-exportar-');
    expect($html)->toContain('data-download', '/app/participante/'.$participante->id.'/exportar-xlsx')
        ->not->toContain('/app/participante/'.$participante->id.'/dossie');
});

it('planilha individual anexa o cookie bi_download quando vem download_token', function () {
    $cliente = \App\Models\Cliente::create([
        'user_id' => $this->user->id, 'documento' => '11222333000182',
        'tipo_pessoa' => 'PJ', 'razao_social' => 'ACME 2', 'ativo' => true,
    ]);
    $participante = \App\Models\Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'documento' => '44555666000178',
        'razao_social' => 'FORNECEDOR 2', 'latitude' => -15.0, 'longitude' => -47.0,
    ]);

    $this->actingAs($this->user)
        ->get('/app/cliente/'.$cliente->id.'/exportar-xlsx?download_token=tokcli')
        ->assertOk()
        ->assertCookie('bi_download', 'tokcli');

    $this->actingAs($this->user)
        ->get('/app/participante/'.$participante->id.'/exportar-xlsx?download_token=tokpar')
        ->assertOk()
        ->assertCookie('bi_download', 'tokpar');
});

it('a situação do ZIP do lote conta o andamento e só para o dono', function () {
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $this->user->id, 'status' => 'concluido', 'total_participantes' => 11,
        'resultado_resumo' => json_encode(['relatorio' => [
            'status' => 'gerando', 'versao' => '2026-12-23 10:00:00:senha', 'pedido_em' => now()->toIso8601String(), 'feitos' => 4, 'total' => 11,
        ]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->user)->getJson("/app/consulta/lote/{$loteId}/baixar/situacao")
        ->assertOk()->assertExactJson(['status' => 'gerando', 'feitos' => 4, 'total' => 11, 'senha' => true]);

    DB::table('consulta_lotes')->where('id', $loteId)->update(['resultado_resumo' => json_encode(['relatorio' => [
        'status' => 'gerando', 'versao' => 'v', 'pedido_em' => now()->subHour()->toIso8601String(),
    ]])]);
    $this->actingAs($this->user)->getJson("/app/consulta/lote/{$loteId}/baixar/situacao")->assertJsonPath('status', null);

    $this->actingAs(User::factory()->create())->getJson("/app/consulta/lote/{$loteId}/baixar/situacao")->assertNotFound();
});

it('o ZIP marca cada PDF gravado no pedido em curso', function () {
    $loteId = DB::table('consulta_lotes')->insertGetId([
        'user_id' => $this->user->id, 'status' => 'concluido', 'total_participantes' => 3,
        'resultado_resumo' => json_encode(['outro' => 1, 'relatorio' => ['status' => 'gerando', 'versao' => 'atual', 'feitos' => 0, 'total' => 3]]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $avancar = new ReflectionMethod(\App\Support\Pdf\Resultado::class, 'avancar');

    $avancar->invoke(null, $loteId, 'atual', 2);
    $avancar->invoke(null, $loteId, 'antiga', 3);

    $resumo = json_decode(DB::table('consulta_lotes')->where('id', $loteId)->value('resultado_resumo'), true);
    expect($resumo['relatorio']['feitos'])->toBe(2)->and($resumo['outro'])->toBe(1);
});
