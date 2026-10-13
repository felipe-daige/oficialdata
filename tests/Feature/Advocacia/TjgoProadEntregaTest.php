<?php

use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Tjgo\ProadPublicoTjgoParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware();
    config(['egresso.sobrepor' => '']);
    Http::preventStrayRequests();
    $this->dono = User::factory()->create();
});

it('exige autenticação antes de consultar metadados administrativos', function () {
    $this->get('/app/processos/proad-tjgo?numero_proad=202402000485357&resultado=1')->assertUnauthorized();
    Http::assertNothingSent();
});

it('abre a ferramenta e o layout completo sem consultar a origem', function () {
    $this->actingAs($this->dono)->get('/app/processos/proad-tjgo')
        ->assertOk()->assertSee('Consultar gratuitamente')->assertSee('data-theme-toggle', false);
    $this->get('/app/processos/proad-tjgo', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('Consultar gratuitamente')->assertDontSee('data-theme-toggle', false);
    Http::assertNothingSent();
});

it('recusa CNJ e resultado sem número antes de qualquer chamada', function () {
    $this->actingAs($this->dono)->getJson('/app/processos/proad-tjgo?numero_proad=52552793320218090035&resultado=1')->assertUnprocessable();
    $this->getJson('/app/processos/proad-tjgo?resultado=1')->assertUnprocessable();
    Http::assertNothingSent();
});

it('entrega metadados com código vazio sem débito ou persistência judicial', function () {
    Http::fake(['*detalhesProcessoCodigoNumero*' => Http::response(file_get_contents(base_path('tests/Fixtures/TjgoProad/publico-arquivado.html')))]);
    $saldo = $this->dono->fresh()->credits;
    $processos = Processo::comArquivados()->count();
    $transacoes = DB::table('credit_transactions')->count();
    $this->actingAs($this->dono)->get('/app/processos/proad-tjgo?numero_proad=202402000485357&resultado=1&codigoAcesso=privado')
        ->assertOk()->assertSee('21 andamentos com data')->assertSee('PORTARIA (CGJ)')
        ->assertSee('Documentos mencionados abaixo não foram obtidos')->assertDontSee('evidencia')
        ->assertDontSee('privado')->assertHeader('Cache-Control', 'no-store, private');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->method() === 'GET' && $r['numeroProcesso'] === '202402000485357' && $r['codigoAcesso'] === '');
    expect($this->dono->fresh()->credits)->toBe($saldo)
        ->and(Processo::comArquivados()->count())->toBe($processos)
        ->and(DB::table('credit_transactions')->count())->toBe($transacoes);
});

it('não apresenta indisponibilidade como inexistência administrativa', function () {
    Http::fake(['*' => Http::response('formulário', 403)]);
    $this->actingAs($this->dono)->get('/app/processos/proad-tjgo?numero_proad=202402000485357&resultado=1')
        ->assertOk()->assertSee('Isso não comprova ausência do processo')->assertDontSee('andamentos com data');
});

it('escapa os textos administrativos e não expõe a prova bruta', function () {
    $resultado = app(ProadPublicoTjgoParser::class)->parse(file_get_contents(base_path('tests/Fixtures/TjgoProad/publico-arquivado.html')), '202402000485357');
    $resultado['assunto'] = '<script>alert(1)</script>';
    $resultado['evidencia'] = ['html' => 'PROVA_BRUTA'];
    $html = view('autenticado.processos._proad-tjgo-resultado', compact('resultado'))->render();
    expect($html)->toContain('&lt;script&gt;')->not->toContain('<script>alert')->not->toContain('PROVA_BRUTA');
});
