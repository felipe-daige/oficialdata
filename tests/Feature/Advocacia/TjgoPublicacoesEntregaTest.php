<?php

use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware();
    config(['egresso.fontes.tjgo_publicacoes_cnj' => 'direto']);
    Http::preventStrayRequests();
    $this->dono = User::factory()->create();
    $this->processo = Processo::create(['user_id' => $this->dono->id,
        'numero_cnj' => '70858581220118090051', 'tribunal' => 'TJGO', 'grau' => 2,
        'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now(), 'ativo' => true]);
});

it('exige autenticação e impede consultar o processo de outro dono', function () {
    $this->get('/app/processos/'.$this->processo->id.'/publicacoes-tjgo')->assertUnauthorized();
    $this->actingAs(User::factory()->create())
        ->get('/app/processos/'.$this->processo->id.'/publicacoes-tjgo')->assertNotFound();
    Http::assertNothingSent();
});

it('entrega somente a página solicitada do CNJ armazenado e preserva saldo e ficha', function () {
    Http::fake(['*ConsultaPublicacao*' => Http::response(file_get_contents(base_path('tests/Fixtures/TjgoPublicacoes/pagina2.html')))]);
    $antes = $this->processo->fresh()->getAttributes();
    $saldo = $this->dono->fresh()->credits;
    $this->actingAs($this->dono)->get('/app/processos/'.$this->processo->id.'/publicacoes-tjgo?pagina=2&numero=outro')
        ->assertOk()->assertSee('Página 2 de 2')->assertSee('Texto público da relação')
        ->assertSee('Página anterior')->assertDontSee('Próxima página')->assertDontSee('evidencia');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['ProcessoNumero'] === '7085858-12.2011.8.09.0051' && $r['PosicaoPaginaAtual'] === '1');
    expect($this->processo->fresh()->getAttributes())->toBe($antes)
        ->and($this->dono->fresh()->credits)->toBe($saldo);
});

it('continua disponível no endereço de processo arquivado', function () {
    $this->processo->update(['arquivado_em' => now()]);
    Http::fake(['*' => Http::response(file_get_contents(base_path('tests/Fixtures/TjgoPublicacoes/pagina1.html')))]);
    $this->actingAs($this->dono)->get('/app/processos/'.$this->processo->id.'/publicacoes-tjgo')
        ->assertOk()->assertSee('Página 1 de 2')->assertSee('Próxima página');
});

it('recusa outro tribunal e página inválida antes de consultar a origem', function () {
    $this->actingAs($this->dono)->getJson('/app/processos/'.$this->processo->id.'/publicacoes-tjgo?pagina=0')->assertUnprocessable();
    $this->processo->update(['numero_cnj' => '70858581220118010051']);
    $this->get('/app/processos/'.$this->processo->id.'/publicacoes-tjgo')->assertNotFound();
    Http::assertNothingSent();
});

it('não transforma formulário ou indisponibilidade em ausência de atos', function () {
    Http::fake(['*' => Http::response('formulário', 403)]);
    $this->actingAs($this->dono)->get('/app/processos/'.$this->processo->id.'/publicacoes-tjgo')
        ->assertOk()->assertSee('Isso não comprova ausência de atos')->assertDontSee('Página 1 de');
});

it('escapa texto e metadados da origem antes de inserir o resultado na página', function () {
    $r = app(App\Services\Consultas\Tjgo\PublicacoesTjgoParser::class)->parse(
        file_get_contents(base_path('tests/Fixtures/TjgoPublicacoes/pagina2.html')), '7085858-12.2011.8.09.0051', 2);
    $r['publicacoes'][0]['texto_relacao'] = '<script>alert(1)</script>';
    $html = view('autenticado.processos._tjgo-publicacoes-resultados', ['publicacoes' => $r['publicacoes'],
        'confirmado' => true, 'pagina' => 2, 'paginas' => 2])->render();
    expect($html)->toContain('&lt;script&gt;')->not->toContain('<script>alert');
});
