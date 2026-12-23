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

    // XLSX e CSV precisam se apresentar como PLANILHAS, agrupadas sob a legenda.
    expect($html)->toContain('Planilha Excel (.xlsx)');
    expect($html)->toContain('Planilha CSV (.csv)');
    expect($html)->toContain('Planilhas');

    // Ícone próprio por formato (tinta inline — nunca classe Tailwind de cor).
    expect($html)->toContain('stroke="#047857"');  // xlsx
    expect($html)->toContain('stroke="#1d4ed8"');  // csv
})->with('telas de export');

it('explica a diferença entre XLSX e CSV', function () {
    $html = $this->actingAs($this->user)->get('/app/clientes')->getContent();

    expect($html)->toContain('Abre no Excel/Google Sheets já formatado');
    expect($html)->toContain('somar, filtrar e pivotar');
    expect($html)->toContain('Texto puro, uma tabela só');
    expect($html)->toContain('abre em qualquer sistema');
});

it('clientes e participantes expõem a função de ids da seleção e o overlay', function () {
    $clientes = $this->actingAs($this->user)->get('/app/clientes')->getContent();
    expect($clientes)->toContain('window.exportClientesIds');
    expect($clientes)->toContain('download-overlay-clientes');
    expect($clientes)->toContain('/app/clientes/exportar-xlsx');

    $participantes = $this->actingAs($this->user)->get('/app/participantes')->getContent();
    expect($participantes)->toContain('window.exportParticipantesIds');
    expect($participantes)->toContain('download-overlay-participantes');
    expect($participantes)->toContain('/app/participantes/exportar-csv');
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
