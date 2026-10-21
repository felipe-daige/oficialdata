<?php

use App\Jobs\VarrerProcessosJob;
use App\Models\Processo;
use App\Models\ProcessoGaveta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * Gaveta como filtro do acervo: faixa de gavetas, recorte `?gaveta=` e posse por conta.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
beforeEach(function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $this->user = User::factory()->create();
});

function processoDaGavetaAcervo(User $user, string $numero): Processo
{
    return Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => $numero,
        'numero_formatado' => Processo::formatarNumero($numero),
        'tribunal' => Processo::tribunalDoNumero($numero),
        'monitorado' => false,
    ]);
}

test('gaveta restringe a listagem aos processos dela', function () {
    $dentro = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $fora = processoDaGavetaAcervo($this->user, '50012345620208130024');
    $gaveta = ProcessoGaveta::paraNome($this->user->id, 'Carteira out/26', null);
    $gaveta->processos()->attach($dentro->id);

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$gaveta->id)
        ->assertOk()
        ->assertSee($dentro->numero_formatado)
        ->assertDontSee($fora->numero_formatado)
        ->assertSee('Gaveta: Carteira out/26', false)
        ->assertSee('btn-renomear-gaveta', false)
        ->assertSee('btn-excluir-gaveta', false);
});

test('gaveta de outra conta nao filtra nem vaza o nome', function () {
    $outro = User::factory()->create();
    $alheia = ProcessoGaveta::paraNome($outro->id, 'Segredo do vizinho', null);
    $meu = processoDaGavetaAcervo($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$alheia->id)
        ->assertOk()
        ->assertSee($meu->numero_formatado)
        ->assertDontSee('Segredo do vizinho')
        ->assertDontSee('btn-renomear-gaveta', false);
});

test('sem gavetas a faixa nao aparece', function () {
    processoDaGavetaAcervo($this->user, '10083157920198260019');

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertDontSee('data-faixa-gavetas', false)
        ->assertDontSee('name="gaveta"', false);
});

test('a faixa lista cada gaveta com nome e contagem', function () {
    $p = processoDaGavetaAcervo($this->user, '10083157920198260019');
    $g = ProcessoGaveta::paraNome($this->user->id, 'Zeta', null);
    $g->processos()->attach($p->id);
    ProcessoGaveta::paraNome($this->user->id, 'Alfa', null);

    $html = $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista')
        ->assertOk()
        ->assertSee('data-faixa-gavetas', false)
        ->assertSee('name="gaveta"', false)
        ->assertSee('gaveta='.$g->id.'&amp;modo=lista', false)
        ->getContent();

    expect(strpos($html, 'Alfa'))->toBeLessThan(strpos($html, 'Zeta'));
});

test('a paginacao conserva a gaveta', function () {
    $g = ProcessoGaveta::paraNome($this->user->id, 'Grande', null);
    for ($i = 0; $i < 26; $i++) {
        $n = '1008315'.str_pad((string) $i, 2, '0', STR_PAD_LEFT).'20198260019';
        $g->processos()->attach(processoDaGavetaAcervo($this->user, $n)->id);
    }

    $this->actingAs($this->user)->get('/app/processos/acervo?modo=lista&gaveta='.$g->id)
        ->assertOk()
        ->assertSee('gaveta='.$g->id.'&amp;modo=lista&amp;page=2', false);
});
