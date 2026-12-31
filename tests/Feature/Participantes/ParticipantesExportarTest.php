<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->trialAtivo()->create();
    $this->participanteId = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id, 'razao_social' => 'ACME PARTICIPANTE LTDA',
        'documento' => '19131243000197', 'uf' => 'SP', 'situacao_cadastral' => 'ATIVA',
        'regime_tributario' => 'Simples Nacional', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('ignora ids de outro usuário e redireciona quando nada é válido', function () {
    $outro = User::factory()->trialAtivo()->create();
    $alheio = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($outro->id),
        'user_id' => $outro->id, 'razao_social' => 'ALHEIO', 'documento' => '99888777000166',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->user)->post('/app/participantes/exportar-xlsx', ['ids' => [$alheio]])
        ->assertRedirect(route('app.participantes'));
});

it('baixa o XLSX dos participantes selecionados', function () {
    $resp = $this->actingAs($this->user)->post('/app/participantes/exportar-xlsx', ['ids' => [$this->participanteId]]);

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('spreadsheetml');
    // BinaryFileResponse não tem conteúdo em memória — lê o arquivo temporário.
    $bytes = file_get_contents($resp->baseResponse->getFile()->getPathname());
    expect(substr($bytes, 0, 2))->toBe('PK');
});

it('baixa o CSV dos participantes selecionados (BOM + ";")', function () {
    $resp = $this->actingAs($this->user)->post('/app/participantes/exportar-csv', ['ids' => [$this->participanteId]]);

    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('text/csv');

    $csv = $resp->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    expect($csv)->toContain('ACME PARTICIPANTE LTDA')
        ->not->toContain('Relação fiscal');
});

it('planilhas exigem ids', function () {
    $this->actingAs($this->user)->post('/app/participantes/exportar-xlsx', [])->assertSessionHasErrors('ids');
    $this->actingAs($this->user)->post('/app/participantes/exportar-csv', [])->assertSessionHasErrors('ids');
});

// Sem actingAs: `actingAs` autentica pelo resto do teste, então a checagem de auth vive isolada.
it('planilhas exigem autenticação', function () {
    $this->post('/app/participantes/exportar-xlsx', ['ids' => [$this->participanteId]])->assertRedirect('/login');
    $this->post('/app/participantes/exportar-csv', ['ids' => [$this->participanteId]])->assertRedirect('/login');
});
