<?php

use App\Models\ConsultaPauta;
use App\Models\ConsultaPergunta;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Advocacia\CatalogoPerguntas;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->comum = User::factory()->create(['is_admin' => false]);
});

/** @return array{0: string, 1: string} uma fonte disponível e uma que não entrega */
function fontesParaTeste(): array
{
    $disp = null;
    $indisp = null;
    foreach (app(CatalogoFontesAvulsas::class)->grupos() as $g) {
        foreach ($g['fontes'] as $f) {
            if ($f['estado'] === 'disponivel') {
                $disp ??= $f['chave'];
            } elseif ($f['estado'] !== 'orcamento') {
                $indisp ??= $f['chave'];
            }
        }
    }

    return [$disp, $indisp];
}

it('recusa fonte inexistente ao salvar a pergunta', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste', 'rotulo' => 'Teste', 'texto' => 'Teste?', 'eixo' => 'dinheiro',
        'cobertura' => 'nacional', 'fontes' => ['fonte_que_nao_existe'],
    ])->assertSessionHasErrors('fontes.0');

    expect(ConsultaPergunta::where('chave', 'teste')->exists())->toBeFalse();
});

it('recusa padrao com fonte indisponivel', function () {
    [$disp, $indisp] = fontesParaTeste();
    expect($indisp)->not->toBeNull();

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_padrao', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'nacional',
        'fontes' => [$disp, $indisp], 'padrao' => [$indisp],
    ])->assertSessionHasErrors('padrao.0');

    expect(ConsultaPergunta::where('chave', 'teste_padrao')->exists())->toBeFalse();
});

it('recusa padrao fora das fontes', function () {
    [$disp] = fontesParaTeste();
    $outra = collect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->first(fn ($c) => $c !== $disp);

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_sub', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'nacional',
        'fontes' => [$disp], 'padrao' => [$outra],
    ])->assertSessionHasErrors('padrao.0');
});

it('aceita fonte indisponivel nas fontes quando fora do padrao, e grava', function () {
    [$disp, $indisp] = fontesParaTeste();

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_ok', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'nacional',
        'fontes' => [$disp, $indisp], 'padrao' => [$disp], 'ativo' => '1', 'ordem' => 5,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $p = ConsultaPergunta::where('chave', 'teste_ok')->first();
    expect($p->fontes)->toBe([$disp, $indisp])->and($p->padrao)->toBe([$disp]);
});

it('recusa cobertura fora do vocabulario', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_voc', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'qualquer',
    ])->assertSessionHasErrors('cobertura');
});

it('recusa tipo de pessoa fora do vocabulario', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_voc', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'nacional', 'tipo_pessoa' => 'XX',
    ])->assertSessionHasErrors('tipo_pessoa');
});

it('recusa uf inexistente', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_voc', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'nacional', 'uf' => 'ZZ',
    ])->assertSessionHasErrors('uf');
});

it('recusa resposta com emoji', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_emoji', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'sem_entrega',
        'resposta' => 'Ainda não entregamos 😀',
    ])->assertSessionHasErrors('resposta');
});

it('recusa chave nova que colide com pergunta do banco', function () {
    ConsultaPergunta::create([
        'chave' => 'ja_existe', 'rotulo' => 'A', 'texto' => 'A?', 'eixo' => 'outros', 'cobertura' => 'sem_entrega', 'fontes' => [], 'padrao' => [],
    ]);

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'ja_existe', 'rotulo' => 'B', 'texto' => 'B?', 'eixo' => 'dinheiro', 'cobertura' => 'sem_entrega',
    ])->assertSessionHasErrors('chave');
});

it('editar o texto de pergunta derivada vale em CatalogoPerguntas sem deploy', function () {
    $derivada = collect(app(CatalogoPerguntas::class)->todas())
        ->first(fn ($p) => str_starts_with($p->chave, 'certidoes_tjgo_'));
    expect($derivada)->not->toBeNull();

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => $derivada->chave, 'eixo' => 'reputacao', 'rotulo' => 'Rotulo corrigido', 'texto' => 'Texto corrigido?',
        'cobertura' => 'nacional', 'fontes' => $derivada->fontes, 'padrao' => [], 'ativo' => '1',
    ])->assertSessionHasNoErrors();

    $nova = app(CatalogoPerguntas::class)->de($derivada->chave);
    expect($nova->rotulo)->toBe('Rotulo corrigido')->and($nova->texto)->toBe('Texto corrigido?');
});

it('avisa na tela de criacao que a chave sobrescreve derivada', function () {
    $this->actingAs($this->admin)->get('/app/admin/ofertas?pergunta=novo')
        ->assertOk()->assertSee('sobrescreve');
});

it('recusa pauta que aponta para pergunta inexistente', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas/pautas', [
        'chave' => 'p', 'rotulo' => 'P', 'perguntas' => ['nao_existe'],
    ])->assertSessionHasErrors('perguntas.0');

    expect(ConsultaPauta::where('chave', 'p')->exists())->toBeFalse();
});

it('aceita o token {uf} como pergunta de pauta e grava na ordem', function () {
    $this->seed(ConsultaPerguntaSeeder::class);

    $this->actingAs($this->admin)->post('/app/admin/perguntas/pautas', [
        'chave' => 'p2', 'rotulo' => 'P2', 'perguntas' => ['quem_e', 'processos_{uf}'], 'ativo' => '1',
    ])->assertSessionHasNoErrors();

    $pauta = ConsultaPauta::where('chave', 'p2')->first();
    expect($pauta->perguntas->pluck('pergunta_chave')->all())->toBe(['quem_e', 'processos_{uf}']);
});

it('lista perguntas e pautas e abre a edicao', function () {
    $this->seed(ConsultaPerguntaSeeder::class);

    $this->actingAs($this->admin)->get('/app/admin/ofertas?gaveta=perguntas')->assertOk()->assertSee('Perguntas');
    $id = ConsultaPergunta::first()->id;
    $this->actingAs($this->admin)->get("/app/admin/perguntas/{$id}/editar")->assertRedirect(route('app.admin.ofertas', ['pergunta' => $id]));
    $pid = ConsultaPauta::first()->id;
    $this->actingAs($this->admin)->get("/app/admin/perguntas/pautas/{$pid}/editar")->assertRedirect(route('app.admin.ofertas', ['pauta' => $pid]));
});

it('nega acesso a quem nao e admin', function () {
    $this->actingAs($this->comum)->get('/app/admin/perguntas')->assertForbidden();
    $this->actingAs($this->comum)->post('/app/admin/perguntas', [])->assertForbidden();
    $this->actingAs($this->comum)->post('/app/admin/perguntas/pautas', [])->assertForbidden();
});

it('recusa eixo fora do vocabulario fechado', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_eixo', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'outros', 'cobertura' => 'nacional',
    ])->assertSessionHasErrors('eixo');
});

it('recusa token de pauta fora do formato prefixo_{uf}', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas/pautas', [
        'chave' => 'p3', 'rotulo' => 'P3', 'perguntas' => ['algo{uf}algo'],
    ])->assertSessionHasErrors('perguntas.0');

    $this->actingAs($this->admin)->post('/app/admin/perguntas/pautas', [
        'chave' => 'p4', 'rotulo' => 'P4', 'perguntas' => ['certidoes_{uf}_civel'],
    ])->assertSessionHasNoErrors();
});

it('lista as derivadas, pre-enche o corrigir esta e a gravacao vale no catalogo', function () {
    $this->actingAs($this->admin)->get('/app/admin/ofertas?gaveta=perguntas')
        ->assertOk()->assertSee('Derivadas do catálogo')->assertSee('certidoes_tjgo_outras')
        ->assertSee('corrigir=certidoes_tjgo_outras', false);

    $d = app(CatalogoPerguntas::class)->de('certidoes_tjgo_outras');
    $this->actingAs($this->admin)->get('/app/admin/ofertas?pergunta=novo&corrigir=certidoes_tjgo_outras')
        ->assertOk()
        ->assertSee('value="certidoes_tjgo_outras"', false)
        ->assertSee($d->rotulo)
        ->assertSee($d->texto)
        ->assertSee('sobrescreve');

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'certidoes_tjgo_outras', 'eixo' => 'reputacao', 'rotulo' => 'Outras certidões do TJGO',
        'texto' => 'Texto novo do TJGO?', 'cobertura' => 'nacional', 'fontes' => $d->fontes, 'padrao' => [], 'ativo' => '1',
    ])->assertSessionHasNoErrors();

    expect(app(CatalogoPerguntas::class)->de('certidoes_tjgo_outras')->texto)->toBe('Texto novo do TJGO?');
    // Corrigida, deixa de ser listada como derivada sem linha.
    $this->actingAs($this->admin)->get('/app/admin/ofertas?gaveta=perguntas')->assertDontSee('corrigir=certidoes_tjgo_outras', false);
});

it('corrigir derivada de tribunal pre-seleciona o eixo justica e grava', function () {
    $resp = $this->actingAs($this->admin)->get('/app/admin/ofertas?pergunta=novo&corrigir=certidoes_tjgo_outras')->assertOk();
    expect($resp->getContent())->toMatch('/<option value="justica"\s+selected/');

    $d = app(CatalogoPerguntas::class)->de('certidoes_tjgo_outras');
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'certidoes_tjgo_outras', 'eixo' => 'justica', 'rotulo' => 'R', 'texto' => 'T?',
        'cobertura' => 'nacional', 'fontes' => $d->fontes, 'padrao' => [], 'ativo' => '1',
    ])->assertSessionHasNoErrors();
    expect(ConsultaPergunta::where('chave', 'certidoes_tjgo_outras')->value('eixo'))->toBe('justica');
});

it('recusa emoji de setas e simbolos que a faixa antiga deixava passar', function () {
    foreach (["Veja \u{2B50}", "Siga \u{27A1}", "Casal \u{1F469}\u{200D}\u{1F469}", "Volta \u{21A9}"] as $texto) {
        $this->actingAs($this->admin)->post('/app/admin/perguntas', [
            'chave' => 'teste_emoji2', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro', 'cobertura' => 'sem_entrega', 'resposta' => $texto,
        ])->assertSessionHasErrors('resposta');
    }
});

it('aceita fonte por orcamento disponivel no padrao', function () {
    $orc = null;
    foreach (app(CatalogoFontesAvulsas::class)->grupos() as $g) {
        foreach ($g['fontes'] as $f) {
            if ($f['estado'] === 'orcamento' && ($f['orcamento_disponivel'] ?? false)) {
                $orc ??= $f['chave'];
            }
        }
    }
    expect($orc)->not->toBeNull();

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_orc', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'justica', 'cobertura' => 'nacional',
        'fontes' => [$orc], 'padrao' => [$orc],
    ])->assertSessionHasNoErrors();
});

it('regrava a derivada com o padrao pre-enchido', function () {
    $entregam = collect(app(CatalogoFontesAvulsas::class)->chavesDisponiveis());
    $d = collect(app(CatalogoPerguntas::class)->indexadas())
        ->first(fn ($p) => $p->padrao !== [] && $entregam->intersect($p->padrao)->isNotEmpty() && $p->declaraNaoEntregar() === false);
    expect($d)->not->toBeNull();
    $padrao = $entregam->intersect($d->padrao)->values()->all();

    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => $d->chave, 'rotulo' => $d->rotulo, 'texto' => $d->texto, 'eixo' => 'justica', 'cobertura' => 'nacional',
        'fontes' => $d->fontes, 'padrao' => $padrao, 'ativo' => '1',
    ])->assertSessionHasNoErrors();
    expect(ConsultaPergunta::where('chave', $d->chave)->first()->padrao)->toBe($padrao);
});

it('preserva em silencio-zero a fonte da derivada que o catalogo nao lista', function () {
    // Desativada no admin de preços: sai do catálogo, mas continua na derivada (caso real: tjsp 2º grau).
    \App\Models\FontePreco::create(['chave' => 'certidao_tjsp_criminal_2grau', 'preco' => 1, 'ativo' => false]);
    app()->forgetInstance(CatalogoFontesAvulsas::class);
    app()->forgetInstance(CatalogoPerguntas::class);
    $catalogo = [];
    foreach (app(CatalogoFontesAvulsas::class)->grupos() as $g) {
        foreach ($g['fontes'] as $f) {
            $catalogo[$f['chave']] = true;
        }
    }
    $d = collect(app(CatalogoPerguntas::class)->indexadas())
        ->first(fn ($p) => collect($p->fontes)->contains(fn ($f) => ! isset($catalogo[$f])));
    expect($d)->not->toBeNull();
    $orfas = array_values(array_filter($d->fontes, fn ($f) => ! isset($catalogo[$f])));

    $this->actingAs($this->admin)->get('/app/admin/ofertas?pergunta=novo&corrigir='.$d->chave)
        ->assertOk()->assertSee($orfas[0])->assertSee('Fontes fora do catálogo, somente leitura. Fazem parte da pergunta e são preservadas ao salvar.');

    // O formulário só envia as fontes listadas; a órfã tem de sobreviver no override.
    $visiveis = array_values(array_filter($d->fontes, fn ($f) => isset($catalogo[$f])));
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => $d->chave, 'rotulo' => 'R', 'texto' => 'T?', 'eixo' => 'justica', 'cobertura' => 'nacional',
        'fontes' => $visiveis, 'padrao' => [], 'ativo' => '1',
    ])->assertSessionHasNoErrors();

    $salvas = ConsultaPergunta::where('chave', $d->chave)->first()->fontes;
    foreach ($orfas as $o) {
        expect($salvas)->toContain($o);
    }
});

it('nao deixa renomear a chave de uma pergunta existente', function () {
    $p = ConsultaPergunta::create([
        'chave' => 'fixa', 'rotulo' => 'A', 'texto' => 'A?', 'eixo' => 'dinheiro', 'cobertura' => 'sem_entrega', 'fontes' => [], 'padrao' => [],
    ]);

    $this->actingAs($this->admin)->post("/app/admin/perguntas/{$p->id}", [
        'chave' => 'renomeada', 'rotulo' => 'B', 'texto' => 'B?', 'eixo' => 'dinheiro', 'cobertura' => 'sem_entrega',
        // Cobertura que declara não entregar exige a frase ao cliente (validação de 10/11/2026).
        'resposta' => 'Hoje não entregamos isso.',
    ])->assertSessionHasNoErrors();

    expect($p->fresh()->chave)->toBe('fixa')->and($p->fresh()->rotulo)->toBe('B');
});

it('avisa qual fonte saiu do padrao por nao entregar', function () {
    $indisp = fontesParaTeste()[1];
    $p = ConsultaPergunta::create([
        'chave' => 'caiu', 'rotulo' => 'A', 'texto' => 'A?', 'eixo' => 'dinheiro', 'cobertura' => 'nacional',
        'fontes' => [$indisp], 'padrao' => [$indisp],
    ]);

    $this->actingAs($this->admin)->get(route('app.admin.ofertas', ['pergunta' => $p->id]))
        ->assertOk()->assertSee('saiu do padrão')->assertSee($indisp);
});

it('a busca das derivadas esconde por style.display, nao por hidden', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/ofertas?gaveta=perguntas')->getContent();
    expect($html)->toContain('style.display')->and($html)->not->toContain('r.hidden');
});

it('recusa cobertura nacional sem nenhuma fonte: ela não apareceria em lista alguma', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_sem_fonte', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro',
        'cobertura' => 'nacional', 'fontes' => [],
    ])->assertSessionHasErrors('fontes');

    expect(ConsultaPergunta::where('chave', 'teste_sem_fonte')->exists())->toBeFalse();
});

it('recusa cobertura por_uf sem nenhuma fonte', function () {
    $this->actingAs($this->admin)->post('/app/admin/perguntas', [
        'chave' => 'teste_sem_fonte_uf', 'rotulo' => 'T', 'texto' => 'T?', 'eixo' => 'dinheiro',
        'cobertura' => 'por_uf', 'uf' => 'SP',
    ])->assertSessionHasErrors('fontes');

    expect(ConsultaPergunta::where('chave', 'teste_sem_fonte_uf')->exists())->toBeFalse();
});

it('recusa sem_entrega e fora_do_catalogo sem resposta: é a frase que o cliente ouve', function () {
    foreach (['sem_entrega', 'fora_do_catalogo'] as $cobertura) {
        $this->actingAs($this->admin)->post('/app/admin/perguntas', [
            'chave' => 'teste_sem_resposta_'.$cobertura, 'rotulo' => 'T', 'texto' => 'T?',
            'eixo' => 'dinheiro', 'cobertura' => $cobertura,
        ])->assertSessionHasErrors('resposta');

        expect(ConsultaPergunta::where('chave', 'teste_sem_resposta_'.$cobertura)->exists())->toBeFalse();
    }
});
