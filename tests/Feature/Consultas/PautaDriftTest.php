<?php

use App\Models\ConsultaKit;
use App\Models\ConsultaPauta;
use App\Models\ConsultaPautaPergunta;
use App\Models\ConsultaPergunta;
use App\Models\User;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    $this->seed(ConsultaPerguntaSeeder::class);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->pauta = ConsultaPauta::where('chave', 'socio_futuro')->firstOrFail();
});

function kitDePauta(ConsultaPauta $pauta, array $fontes, string $slug = 'k'): ConsultaKit
{
    return ConsultaKit::create([
        'nome' => 'Kit '.$slug, 'slug' => $slug, 'pauta_id' => $pauta->id,
        'fontes' => $fontes, 'ativo' => true, 'fontes_em' => now(),
    ]);
}

it('acusa kit que ficou atrás da pauta, sem mudar o kit', function () {
    $kit = kitDePauta($this->pauta, ['cadastro_pf']);
    $kit->forceFill(['desconto_percentual' => 12.5, 'preco_fixo' => 9.9])->save();
    $antes = $kit->fresh()->only(['desconto_percentual', 'preco_fixo', 'fontes_em']);

    $this->artisan('pauta:drift')
        ->expectsOutputToContain('pauta socio_futuro')
        ->assertSuccessful();

    expect($kit->fresh()->fontes)->toBe(['cadastro_pf'])
        ->and($kit->fresh()->only(['desconto_percentual', 'preco_fixo', 'fontes_em']))->toEqual($antes);
});

it('monta as fontes do kit a partir da pauta quando o admin salva', function () {
    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Sócio', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
    ])->assertSessionHasNoErrors();

    $kit = ConsultaKit::where('nome', 'Sócio')->firstOrFail();
    expect($kit->pauta_id)->toBe($this->pauta->id)
        ->and($kit->fontes)->not->toBeEmpty()
        ->and($kit->fontes_em)->not->toBeNull();
});

it('grava só fontes de perguntas que entregam, nunca de sem_entrega', function () {
    $pauta = ConsultaPauta::create(['chave' => 'mista', 'rotulo' => 'M', 'texto' => 't', 'ordem' => 90, 'ativo' => true]);
    $entrega = ConsultaPergunta::where('cobertura', 'nacional')->where('ativo', true)->whereNull('tipo_pessoa')->firstOrFail();
    $sem = ConsultaPergunta::where('cobertura', 'sem_entrega')->firstOrFail();
    $sem->update(['fontes' => ['fonte_fantasma_sem_entrega']]);
    ConsultaPautaPergunta::create(['pauta_id' => $pauta->id, 'pergunta_chave' => $entrega->chave, 'ordem' => 1]);
    ConsultaPautaPergunta::create(['pauta_id' => $pauta->id, 'pergunta_chave' => $sem->chave, 'ordem' => 2]);

    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Mista', 'pauta_id' => $pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
    ])->assertSessionHasNoErrors();

    $fontes = ConsultaKit::where('nome', 'Mista')->firstOrFail()->fontes;
    // O kit é de UM tipo de alvo (PF aqui), então o padrão da pergunta entra filtrado pelo que
    // entrega para PF — fonte de CNPJ no mesmo conjunto tornaria a seleção impossível de casar.
    $paraPf = array_intersect($entrega->padrao, app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis('PF', null));
    expect($fontes)->not->toContain('fonte_fantasma_sem_entrega')
        ->and($paraPf)->not->toBeEmpty()
        ->and(array_diff($paraPf, $fontes))->toBe([]);
});

it('kit sem pauta não aparece no drift nem muda', function () {
    $kit = ConsultaKit::create(['nome' => 'Solto', 'slug' => 'solto', 'fontes' => ['cadastro_pf'], 'ativo' => true]);

    $this->artisan('pauta:drift')->doesntExpectOutputToContain('Solto')->assertSuccessful();

    expect($kit->fresh()->fontes)->toBe(['cadastro_pf'])->and($kit->fresh()->pauta_id)->toBeNull();
});

it('kit igual à pauta não gera aviso', function () {
    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Em dia', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
    ])->assertSessionHasNoErrors();

    $this->artisan('pauta:drift')->doesntExpectOutputToContain('Em dia')->assertSuccessful();
});

it('acusa as duas direções do drift', function () {
    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Duplo', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
    ])->assertSessionHasNoErrors();
    $kit = ConsultaKit::where('nome', 'Duplo')->firstOrFail();
    $fontes = $kit->fontes;
    $falta = array_pop($fontes);          // a pauta tem, o snapshot não
    $fontes[] = 'fonte_que_saiu';          // o snapshot tem, a pauta não
    $kit->forceFill(['fontes' => $fontes])->save();

    $this->artisan('pauta:drift')
        ->expectsOutputToContain("a pauta tem e o kit não: {$falta} | o kit tem e a pauta não: fonte_que_saiu")
        ->assertSuccessful();
});

it('reedição com pauta e sem recongelar ignora fontes[] do formulário e mantém o snapshot', function () {
    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Fixo', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
    ])->assertSessionHasNoErrors();
    $kit = ConsultaKit::where('nome', 'Fixo')->firstOrFail();
    $kit->forceFill(['fontes_em' => now()->subDays(10)->startOfSecond()])->save();
    $antes = $kit->fresh();

    $this->actingAs($this->admin)->post("/app/admin/kits/{$kit->id}", [
        'nome' => 'Fixo', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
        'desconto_percentual' => 0, 'publico' => 'todos', 'ordem' => 0,
        'fontes' => ['cnd_federal'],
    ])->assertSessionHasNoErrors();

    $depois = $kit->fresh();
    expect($depois->fontes)->toBe($antes->fontes)
        ->and($depois->fontes_em->equalTo($antes->fontes_em))->toBeTrue();
});

it('recongelar explícito atualiza o snapshot e avança fontes_em', function () {
    $kit = kitDePauta($this->pauta, ['cadastro_pf']);
    $kit->forceFill(['fontes_em' => now()->subDays(10)])->save();
    $antes = $kit->fresh()->fontes_em;

    $this->actingAs($this->admin)->post("/app/admin/kits/{$kit->id}", [
        'nome' => 'Kit k', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1, 'recongelar' => 1,
        'desconto_percentual' => 0, 'publico' => 'todos', 'ordem' => 0,
    ])->assertSessionHasNoErrors();

    $depois = $kit->fresh();
    expect($depois->fontes)->not->toBe(['cadastro_pf'])
        ->and($depois->fontes_em->greaterThan($antes))->toBeTrue();
});

it('fontesDoKit herda o padrao das perguntas que entregam, sem o caro', function () {
    $catalogo = app(\App\Services\Advocacia\CatalogoPautas::class);
    $pauta = $catalogo->de('socio_futuro');
    $fontes = $catalogo->fontesDoKit($pauta, 'PF');
    $disponiveis = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis('PF', null);

    $padrao = [];
    foreach ($catalogo->resolver($pauta, 'PF', null, null)['perguntas'] as $p) {
        $padrao = array_merge($padrao, array_intersect($p->padrao, $disponiveis));
    }

    expect($fontes)->not->toContain('pesquisa_previa_bens')
        ->and($fontes)->toEqualCanonicalizing(array_values(array_unique($padrao)));
});

it('kit de pauta sem tipo de pessoa exige a escolha de PF ou PJ', function () {
    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Sem tipo', 'pauta_id' => $this->pauta->id, 'ativo' => 1,
    ])->assertSessionHasErrors('pauta_tipo_pessoa');

    expect(ConsultaKit::where('nome', 'Sem tipo')->exists())->toBeFalse();
});

it('o conjunto congelado é selecionável por um alvo só, senão o desconto nunca casa', function () {
    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Do tipo', 'pauta_id' => $this->pauta->id, 'pauta_tipo_pessoa' => 'PJ', 'ativo' => 1,
    ])->assertSessionHasNoErrors();

    $fontes = ConsultaKit::where('nome', 'Do tipo')->firstOrFail()->fontes;
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

    expect($fontes)->not->toBeEmpty()
        ->and($catalogo->fontesIncompativeis($fontes, 'PJ'))->toBe([])
        ->and(array_diff($fontes, $catalogo->chavesDisponiveis('PJ', null)))->toBe([]);
});

it('recusa o kit cuja pauta traz fonte que a seleção avulsa não aceita', function () {
    $orcamento = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos('PF', null))
        ->flatMap(fn ($g) => $g['fontes'])
        ->first(fn ($f) => $f['estado'] === 'orcamento' && ($f['orcamento_disponivel'] ?? false) && ! $f['selecionavel']);
    expect($orcamento)->not->toBeNull();

    $pauta = ConsultaPauta::create(['chave' => 'so_orcamento', 'rotulo' => 'O', 'texto' => 't', 'ordem' => 95, 'ativo' => true]);
    ConsultaPergunta::create([
        'chave' => 'pergunta_so_orcamento', 'rotulo' => 'P', 'texto' => 'P?', 'eixo' => 'justica',
        'fontes' => [$orcamento['chave']], 'padrao' => [$orcamento['chave']],
        'cobertura' => 'nacional', 'ordem' => 995, 'ativo' => true,
    ]);
    ConsultaPautaPergunta::create(['pauta_id' => $pauta->id, 'pergunta_chave' => 'pergunta_so_orcamento', 'ordem' => 1]);

    $this->actingAs($this->admin)->post('/app/admin/kits', [
        'nome' => 'Orçada', 'pauta_id' => $pauta->id, 'pauta_tipo_pessoa' => 'PF', 'ativo' => 1,
    ])->assertSessionHasErrors('pauta_id');

    expect(ConsultaKit::where('nome', 'Orçada')->exists())->toBeFalse();
});

it('pauta desativada continua na lista da tela do kit, marcada como inativa', function () {
    $kit = kitDePauta($this->pauta, ['cadastro_pf'], 'inativa');
    ConsultaPauta::where('id', $this->pauta->id)->update(['ativo' => false]);

    $this->actingAs($this->admin)->get(route('app.admin.ofertas', ['kit' => $kit->id]))
        ->assertOk()->assertSee('inativa', false);
});

it('a grade de fontes é desabilitada e avisada quando o kit tem pauta', function () {
    $kit = kitDePauta($this->pauta, ['cadastro_pf'], 'grade');

    $this->actingAs($this->admin)->get(route('app.admin.ofertas', ['kit' => $kit->id]))
        ->assertOk()
        ->assertSee('as fontes vêm da pauta', false)
        ->assertSee('id="kit-grade" class="adm-grade-fontes" disabled', false);
});

it('pauta:drift avisa a pergunta cuja cobertura declarada já não vale', function () {
    $disponivel = collect(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos('PF', null))
        ->flatMap(fn ($g) => $g['fontes'])->firstWhere('estado', 'disponivel')['chave'];
    ConsultaPergunta::where('chave', 'marcas')->update(['fontes' => [$disponivel], 'padrao' => []]);

    $this->artisan('pauta:drift')
        ->expectsOutputToContain('marcas')
        ->assertSuccessful();
});
