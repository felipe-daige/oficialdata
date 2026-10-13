<?php

use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware();
    Http::preventStrayRequests();
    config(['egresso.sobrepor' => '']);
    $this->dono = User::factory()->create();
    $this->processo = Processo::create(['user_id' => $this->dono->id,
        'numero_cnj' => '51197389220128090051', 'tribunal' => 'TJGO', 'grau' => 1,
        'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now(), 'ativo' => true]);
    $this->url = '/app/processos/'.$this->processo->id.'/documento-tjgo?movimento=12345&arquivo=45678&formato=pdf';
});

it('exige autenticação e propriedade antes de abrir arquivo na origem', function () {
    $this->get($this->url)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->get($this->url)->assertNotFound();
    Http::assertNothingSent();
});

it('entrega documento como anexo privado sem debitar saldo ou alterar o processo', function () {
    $html = file_get_contents(base_path('tests/Fixtures/Consultas/tjgo_projudi_ficha_1grau.html'))
        ."<a href=\"javascript:buscarArquivosMovimentacaoJSON('12345', 'BuscaProcesso', 'Id_MovimentacaoArquivo', 6, 'false')\">Documento</a>";
    Http::fakeSequence()->push($html)->push(json_encode([['id' => '45678', 'hash' => 'hash-origem',
        'AcessoArquivo' => '1', 'AcessoUsuario' => '2', 'valido' => 'true', 'recibo' => 'true', 'codigo_temp' => '']]))
        ->push('%PDF-1.7 teste', 200, ['Content-Type' => 'application/pdf']);
    $this->processo->update(['arquivado_em' => now()]);
    $antes = $this->processo->fresh()->getAttributes();
    $saldo = $this->dono->fresh()->credits;
    $this->actingAs($this->dono)->get($this->url)->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Disposition', 'attachment; filename="tjgo-51197389220128090051-45678.pdf"')
        ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
    expect($this->processo->fresh()->getAttributes())->toBe($antes)
        ->and($this->dono->fresh()->credits)->toBe($saldo);
    Http::assertSentCount(3);
});

it('valida identificadores e formato sem chamar origem', function () {
    $this->actingAs($this->dono)->getJson('/app/processos/'.$this->processo->id.'/documento-tjgo?movimento=https://outro&arquivo=1&formato=svg')->assertUnprocessable();
    Http::assertNothingSent();
});

it('devolve indisponibilidade sem falsa negativa quando origem bloqueia', function () {
    Http::fakeSequence()->push('WAF', 403);
    $this->actingAs($this->dono)->get($this->url)->assertStatus(503);
    Http::assertSentCount(1);
});

it('protege a listagem por propriedade e escapa os nomes da origem', function () {
    $url = '/app/processos/'.$this->processo->id.'/documentos-tjgo';
    $this->get($url)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    Http::assertNothingSent();
    $html = view('autenticado.processos._tjgo-documentos-resultados', ['processo' => $this->processo,
        'movimento' => '12345', 'resultado' => ['documentos' => [['id' => '45678',
            'nome' => '<script>alert(1)</script>', 'tipo' => '<img onerror=alert(1)>', 'formatos' => ['pdf', 'html', 'recibo']]]]])->render();
    expect($html)->toContain('&lt;script&gt;')->not->toContain('<script>alert(1)')
        ->toContain('PDF com selo')->toContain('Original HTML')->toContain('Recibo de assinatura');
});
