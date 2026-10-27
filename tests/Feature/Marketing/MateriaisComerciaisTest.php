<?php

use App\Models\User;
use App\Services\Api\PropostaApiPdf;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;

/*
 * PDFs comerciais (Felipe, 2026-10-27): propostas da API, portfólio e catálogo gerados no servidor,
 * num lugar só para admin e marketing abrirem, baixarem e gerarem proposta sem terminal.
 * A raiz é configurável para o teste NUNCA tocar o storage real.
 */

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->raiz = sys_get_temp_dir().'/materiais-'.uniqid();
    config()->set('marketing.materiais.raiz', $this->raiz);
    File::ensureDirectoryExists($this->raiz.'/propostas-api');
    File::ensureDirectoryExists($this->raiz.'/portfolio-comercial/20261021');
    File::put($this->raiz.'/propostas-api/Proposta-API-cliente-2026-10-27.pdf', '%PDF-proposta');
    File::put($this->raiz.'/portfolio-comercial/20261021/GERAL__Portfolio.pdf', '%PDF-portfolio');
    File::put($this->raiz.'/propostas-api/anotacao.txt', 'não é PDF');
    File::put($this->raiz.'/segredo.pdf', '%PDF-fora-das-pastas');

    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->marketing = User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING]);
    $this->cliente = User::factory()->create(['is_admin' => false]);
});

afterEach(function () {
    File::deleteDirectory($this->raiz);
});

it('admin e marketing veem os PDFs por pasta; o resto fica de fora', function (string $quem) {
    actingAs($this->{$quem})->get('/app/marketing/materiais')
        ->assertOk()
        ->assertSee('Propostas da API')
        ->assertSee('Proposta-API-cliente-2026-10-27.pdf')
        ->assertSee('Portfólio comercial')
        ->assertSee('GERAL__Portfolio.pdf')
        ->assertDontSee('anotacao.txt')
        ->assertDontSee('segredo.pdf');
})->with(['admin', 'marketing']);

it('cliente comum não entra', function () {
    actingAs($this->cliente)->get('/app/marketing/materiais')->assertForbidden();
    actingAs($this->cliente)->get('/app/marketing/materiais/baixar?arquivo=propostas-api/Proposta-API-cliente-2026-10-27.pdf')->assertForbidden();
});

it('abre no navegador e baixa como anexo', function () {
    $abrir = actingAs($this->marketing)->get('/app/marketing/materiais/abrir?arquivo=propostas-api/Proposta-API-cliente-2026-10-27.pdf')->assertOk();
    expect($abrir->headers->get('content-type'))->toBe('application/pdf')
        ->and($abrir->headers->get('content-disposition'))->toContain('inline');

    $baixar = actingAs($this->marketing)->get('/app/marketing/materiais/baixar?arquivo=portfolio-comercial/20261021/GERAL__Portfolio.pdf')->assertOk();
    expect($baixar->headers->get('content-disposition'))->toContain('attachment')->toContain('GERAL__Portfolio.pdf');
});

it('recusa caminho fora das pastas, subida de diretório e arquivo que não é PDF', function (string $arquivo) {
    actingAs($this->admin)->get('/app/marketing/materiais/baixar?arquivo='.urlencode($arquivo))->assertNotFound();
})->with([
    'fora das pastas' => 'segredo.pdf',
    'subida' => 'propostas-api/../segredo.pdf',
    'absoluto' => '/etc/passwd',
    'não é PDF' => 'propostas-api/anotacao.txt',
    'inexistente' => 'propostas-api/nada.pdf',
    'vazio' => '',
]);

it('gera a proposta da API pela tela, sem terminal', function () {
    // `PropostaApiPdf` é final: o PDF sai de verdade, com o catálogo de APIs e fontes vazio.
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $catalogo = Mockery::mock(\App\Services\Api\CatalogoApisProprias::class);
    $catalogo->shouldReceive('porSlug')->andReturnNull();
    $fontes = Mockery::mock(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $fontes->shouldReceive('grupos')->andReturn([]);
    $this->app->instance(PropostaApiPdf::class, new PropostaApiPdf($catalogo, $fontes));

    actingAs($this->marketing)->post('/app/marketing/materiais/proposta-api', ['para' => 'Maria Souza', 'teste_ate' => '2026-11-10'])
        ->assertRedirect('/app/marketing/materiais')
        ->assertSessionHas('material_gerado');

    $gerados = File::glob($this->raiz.'/propostas-api/Proposta-API-maria-souza-*.pdf');
    expect($gerados)->toHaveCount(1)
        ->and(substr(File::get($gerados[0]), 0, 4))->toBe('%PDF')
        ->and(File::exists($gerados[0].'.tmp'))->toBeFalse();
});

it('valida o destinatário e a data da proposta', function () {
    actingAs($this->admin)->post('/app/marketing/materiais/proposta-api', ['para' => '', 'teste_ate' => '10/11/2026'])
        ->assertSessionHasErrors(['para', 'teste_ate']);
});

it('só admin exclui', function () {
    $arquivo = 'propostas-api/Proposta-API-cliente-2026-10-27.pdf';

    actingAs($this->marketing)->delete('/app/marketing/materiais?arquivo='.urlencode($arquivo))->assertForbidden();
    expect(File::exists($this->raiz.'/'.$arquivo))->toBeTrue();

    actingAs($this->admin)->delete('/app/marketing/materiais?arquivo='.urlencode($arquivo))->assertRedirect('/app/marketing/materiais');
    expect(File::exists($this->raiz.'/'.$arquivo))->toBeFalse();
});

it('a aba aparece na Comunicação de admin e marketing', function () {
    expect(AdminNav::gruposPara($this->marketing)['mensageria']['filhos'])->toHaveKey('materiais')
        ->and(AdminNav::gruposPara($this->admin)['mensageria']['filhos'])->toHaveKey('materiais')
        ->and(AdminNav::gruposPara($this->cliente))->toBe([]);
});

it('a Central do admin tem o atalho para os PDFs', function () {
    actingAs($this->admin)->get('/app/admin')
        ->assertOk()
        ->assertSee('href="/app/marketing/materiais"', false);
});
