<?php

use App\Models\FontePreco;
use App\Models\IntegracaoStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->actingAs(User::factory()->create(['is_admin' => true]));
});

it('reúne sessões, problemas, tempos e catálogo no admin de fontes', function () {
    $this->get(route('app.admin.fontes'))->assertOk()
        ->assertSeeInOrder(['Sessões dos robôs', 'Catálogo', 'Com problema', 'Tempo por fonte'])
        ->assertSee('data-abrir="inventario"', false)
        ->assertSee('data-abrir="tempos-fontes"', false)
        ->assertDontSee('data-gaveta-aberta=', false)
        ->assertDontSee('admin-console.css');

    $this->get(route('app.admin.fontes', ['ver' => 'tempos', 'dias' => 7]))
        ->assertOk()->assertSee('data-gaveta-aberta="tempos-fontes"', false)
        ->assertSee('Matrículas por UF');
    $this->get(route('app.admin.fontes', ['ver' => 'proprias']))
        ->assertOk()->assertSee('data-gaveta-aberta="fontes-proprias"', false)
        ->assertSee('Precisam de atenção');
    Http::assertNothingSent();
});

it('protege as fontes e as gavetas administrativas', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get(route('app.admin.fontes', ['fonte' => 'cnd_federal']))->assertForbidden();
});

it('abre uma fonte por chave, mesmo fora dos filtros, e volta ao editor depois de salvar', function () {
    $url = route('app.admin.fontes', ['fonte' => 'cnd_federal', 'q' => 'sem-resultado-aqui', 'estado' => 'login', 'page' => 1]);
    $this->get($url)->assertOk()->assertSee('data-gaveta-aberta="editar-fonte"', false)
        ->assertSee('name="preco"', false)
        ->assertSee('name="ativo"', false)
        ->assertSee('name="previsao_disponibilidade_em"', false)
        ->assertSee('action="'.route('app.admin.fontes.salvar', 'cnd_federal').'"', false)
        ->assertSee('Nenhuma fonte com esses filtros.');

    $this->from($url)->post(route('app.admin.fontes.salvar', 'cnd_federal'), [
        '_gaveta' => 'editar-fonte',
        '_console' => '1',
        '_retorno_q' => 'sem-resultado-aqui',
        '_retorno_estado' => 'login',
        '_retorno_page' => 1,
        'preco' => '5.50',
        'ativo' => '1',
    ])->assertRedirect($url);

    expect((float) FontePreco::where('chave', 'cnd_federal')->firstOrFail()->preco)->toBe(5.5);
    $this->get(route('app.admin.fontes', ['fonte' => 'sem_registro_teste']))->assertNotFound();
});

it('filtra pelo estado de saúde e permite ajustar os limiares na gaveta larga', function () {
    IntegracaoStatus::create([
        'chave' => 'cnd_federal',
        'nome' => 'Receita em manutenção',
        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'familia' => 'federais',
        'ordem' => 1,
        'status' => IntegracaoStatus::STATUS_DEGRADADO,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);

    $this->get(route('app.admin.fontes', ['estado' => 'instavel', 'fonte' => 'cnd_federal']))
        ->assertOk()->assertViewHas('fontesPagina', fn ($lista) => $lista->total() === 1 && $lista->first()['chave'] === 'cnd_federal')
        ->assertSee('name="status"', false)->assertSee('name="mensagem"', false)
        ->assertSee('name="limiares[', false);
});
