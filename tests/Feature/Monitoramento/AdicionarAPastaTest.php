<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\ProcessoPasta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Pôr processos do acervo numa pasta a partir do "Sem pasta" (27/10/2026): um a um, os marcados ou
 * o recorte inteiro da tela, numa pasta existente ou nova. O Desfazer tira só o que entrou agora.
 *
 * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
 */
beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $this->user = User::factory()->create();
});

function processoParaPasta(User $user, string $numero, array $extra = []): Processo
{
    return Processo::create(array_replace([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ], $extra));
}

test('adiciona os marcados a uma pasta existente e devolve só os que entraram agora', function () {
    $a = processoParaPasta($this->user, '10083157920198260019');
    $b = processoParaPasta($this->user, '50012345620208130024', ['monitorado' => true]);
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Trabalhista 2026', null);
    $pasta->processos()->attach($b->id, ['created_at' => now()]);
    $alheio = processoParaPasta(User::factory()->create(), '10007440420268260022');

    $this->actingAs($this->user)->postJson('/app/processos/pastas/adicionar', [
        'ids' => [$a->id, $b->id, $alheio->id], 'pasta_id' => $pasta->id,
    ])->assertOk()->assertJson([
        'ok' => true, 'adicionados' => 1, 'ja_estavam' => 1, 'criada' => false,
        'ids' => [$a->id], 'pasta' => ['id' => $pasta->id, 'nome' => 'Trabalhista 2026'],
    ]);

    expect($pasta->processos()->pluck('processos.id')->sort()->values()->all())->toBe([$a->id, $b->id])
        ->and($alheio->pastas()->count())->toBe(0);
});

test('nome novo cria a pasta; nome existente reaproveita a mesma', function () {
    $a = processoParaPasta($this->user, '10083157920198260019');
    $b = processoParaPasta($this->user, '50012345620208130024');

    $r = $this->actingAs($this->user)->postJson('/app/processos/pastas/adicionar', [
        'ids' => [$a->id], 'pasta_nome' => '  Cível Aurora ',
    ])->assertOk()->assertJson(['criada' => true, 'adicionados' => 1, 'pasta' => ['nome' => 'Cível Aurora']]);
    $pastaId = $r->json('pasta.id');
    expect(ProcessoPasta::find($pastaId)->criado_por)->toBe($this->user->id);

    $this->postJson('/app/processos/pastas/adicionar', ['ids' => [$b->id], 'pasta_nome' => 'Cível Aurora'])
        ->assertOk()->assertJson(['criada' => false, 'pasta' => ['id' => $pastaId]]);
    expect(ProcessoPasta::where('user_id', $this->user->id)->count())->toBe(1);
});

test('o recorte do Sem pasta adiciona só os sem pasta que casam com os filtros', function () {
    $execucao = processoParaPasta($this->user, '10083157920198260019', ['classe' => 'Execução fiscal']);
    $cobranca = processoParaPasta($this->user, '10007440420268260022', ['classe' => 'Ação de cobrança']);
    $guardado = processoParaPasta($this->user, '50012345620208130024', ['classe' => 'Execução fiscal']);
    ProcessoPasta::paraNome($this->user->id, 'Antiga', null)->processos()->attach($guardado->id, ['created_at' => now()]);
    processoParaPasta(User::factory()->create(), '10098761220234036100', ['classe' => 'Execução fiscal']);

    $r = $this->actingAs($this->user)->postJson('/app/processos/pastas/adicionar', [
        'recorte' => ['pasta' => 'sem-pasta', 'busca' => 'Execução'], 'pasta_nome' => 'Fiscal',
    ])->assertOk()->assertJson(['adicionados' => 1, 'ids' => [$execucao->id]]);

    expect($cobranca->pastas()->count())->toBe(0)
        ->and($guardado->pastas()->pluck('nome')->all())->toBe(['Antiga'])
        ->and($r->json('pasta.url'))->toContain('pasta='.$r->json('pasta.id'));
});

test('pasta de outra conta é 404 e nada entra', function () {
    $a = processoParaPasta($this->user, '10083157920198260019');
    $alheia = ProcessoPasta::paraNome(User::factory()->create()->id, 'Segredo', null);

    $this->actingAs($this->user)->postJson('/app/processos/pastas/adicionar', ['ids' => [$a->id], 'pasta_id' => $alheia->id])
        ->assertNotFound();
    expect($alheia->processos()->count())->toBe(0);
});

test('sem processo ou sem pasta é 422 e não cria pasta vazia', function () {
    $alheio = processoParaPasta(User::factory()->create(), '10083157920198260019');

    $this->actingAs($this->user)->postJson('/app/processos/pastas/adicionar', ['ids' => [$alheio->id], 'pasta_nome' => 'Nova'])
        ->assertStatus(422)->assertJson(['codigo' => 'sem_processos']);
    $this->postJson('/app/processos/pastas/adicionar', ['pasta_nome' => 'Nova'])
        ->assertStatus(422)->assertJson(['codigo' => 'sem_processos']);
    $meu = processoParaPasta($this->user, '50012345620208130024');
    $this->postJson('/app/processos/pastas/adicionar', ['ids' => [$meu->id], 'pasta_nome' => '   '])
        ->assertStatus(422)->assertJson(['codigo' => 'sem_pasta']);

    expect(ProcessoPasta::where('user_id', $this->user->id)->count())->toBe(0);
});

test('desfazer tira só os ids devolvidos e apaga a pasta criada que ficou vazia', function () {
    $a = processoParaPasta($this->user, '10083157920198260019');
    $r = $this->actingAs($this->user)->postJson('/app/processos/pastas/adicionar', ['ids' => [$a->id], 'pasta_nome' => 'Rascunho'])->assertOk();

    $this->postJson('/app/processos/pastas/'.$r->json('pasta.id').'/remover', ['ids' => $r->json('ids'), 'apagar_se_vazia' => true])
        ->assertOk()->assertJson(['removidos' => 1, 'pasta_apagada' => true]);
    expect(ProcessoPasta::find($r->json('pasta.id')))->toBeNull()->and($a->pastas()->count())->toBe(0);
});

test('desfazer não apaga pasta que ainda tem outros processos, nem mexe em pasta alheia', function () {
    $a = processoParaPasta($this->user, '10083157920198260019');
    $b = processoParaPasta($this->user, '50012345620208130024');
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Viva', null);
    $pasta->processos()->attach($b->id, ['created_at' => now()]);
    $pasta->processos()->attach($a->id, ['created_at' => now()]);

    $this->actingAs($this->user)->postJson('/app/processos/pastas/'.$pasta->id.'/remover', ['ids' => [$a->id], 'apagar_se_vazia' => true])
        ->assertOk()->assertJson(['removidos' => 1, 'pasta_apagada' => false]);
    expect($pasta->fresh())->not->toBeNull()->and($pasta->processos()->pluck('processos.id')->all())->toBe([$b->id]);

    $alheia = ProcessoPasta::paraNome(User::factory()->create()->id, 'Alheia', null);
    $this->postJson('/app/processos/pastas/'.$alheia->id.'/remover', ['ids' => [$a->id]])->assertNotFound();
});

test('a tela Sem pasta oferece os três atalhos e marca também os monitorados', function () {
    $solto = processoParaPasta($this->user, '10083157920198260019');
    $monitorado = processoParaPasta($this->user, '50012345620208130024', ['monitorado' => true]);
    $guardado = processoParaPasta($this->user, '10007440420268260022');
    ProcessoPasta::paraNome($this->user->id, 'Trabalhista 2026', null)->processos()->attach($guardado->id, ['created_at' => now()]);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=pastas&pasta=sem-pasta')->assertOk()
        ->assertSee('2 processos ainda sem pasta')
        ->assertSee('Adicionar os 2 a uma pasta')
        ->assertSee('data-pasta-adicionar-recorte="2"', false)
        ->assertSee('data-pasta-adicionar="'.$solto->id.'"', false)
        ->assertSee('data-pasta-adicionar="'.$monitorado->id.'"', false)
        ->assertSee('id="barra-lote-pasta"', false)
        ->assertSee('data-organizar="1"', false)
        ->assertSee('Selecionar todos')
        ->assertSee('processos-pasta-seletor.js', false)
        ->assertDontSee('data-pasta-adicionar="'.$guardado->id.'"', false)
        ->getContent();

    // O monitorado entra na seleção marcado como tal: o preço da barra não o conta.
    expect($html)->toMatch('/data-processo-id="'.$monitorado->id.'"\s+data-monitorado="1"/');
    expect(preg_match('/data-pastas="([^"]*)"/', $html, $m))->toBe(1);
    expect(json_decode(html_entity_decode($m[1], ENT_QUOTES), true))->toBe([['id' => ProcessoPasta::first()->id, 'nome' => 'Trabalhista 2026', 'processos' => 1]]);
    expect(preg_match('/data-recorte="([^"]*)"/', $html, $r))->toBe(1);
    expect(json_decode(html_entity_decode($r[1], ENT_QUOTES), true))->toBe(['pasta' => 'sem-pasta']);
});

test('os atalhos Pasta e Cliente são canônicos: lista, pasta aberta e painel', function () {
    $solto = processoParaPasta($this->user, '10083157920198260019');
    $monitorado = processoParaPasta($this->user, '50012345620208130024', ['monitorado' => true]);
    $pasta = ProcessoPasta::paraNome($this->user->id, 'Trabalhista 2026', null);
    $pasta->processos()->attach($monitorado->id, ['created_at' => now()]);

    // Por processo: Pasta em toda linha, Cliente em quem não tem cliente, seleção com monitorado.
    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')->assertOk()
        ->assertSee('data-pasta-adicionar="'.$solto->id.'"', false)
        ->assertSee('data-pasta-adicionar="'.$monitorado->id.'"', false)
        ->assertSee('aria-label="Vincular '.$solto->numero_formatado.' a um cliente"', false)
        ->assertSee('id="barra-lote-pasta"', false)
        ->assertSee('data-pasta-seletor', false)
        ->assertSee('Selecionar todos')
        ->assertDontSee('data-pasta-adicionar-recorte', false)
        ->getContent();
    expect($html)->toMatch('/data-processo-id="'.$monitorado->id.'"\s+data-monitorado="1"/')
        ->and($html)->toContain('data-pastas-do-processo="['.$pasta->id.']"')
        ->and(substr_count($html, 'class="acervo-linha__atalho acervo-linha__cliente"'))->toBe(2);

    // Pasta aberta: o botão segue lá e diz em qual pasta ele já está.
    $this->get('/app/processos/acervo?modo=pastas&pasta='.$pasta->id)->assertOk()
        ->assertSee('data-pasta-adicionar="'.$monitorado->id.'"', false)
        ->assertSee('data-pastas-do-processo="['.$pasta->id.']"', false);

    // Painel (carteira monitorada): mesma tabela, mesmos atalhos e o seletor.
    $this->get('/app/processos')->assertOk()
        ->assertSee('data-pasta-adicionar="'.$monitorado->id.'"', false)
        ->assertSee('processos-pasta-seletor.css', false)
        ->assertSee('id="modal-vincular-parte"', false)
        ->assertSee('data-pasta-seletor', false);
});
