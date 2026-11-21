<?php

use App\Models\AssistenteConversa;
use App\Models\User;
use App\Services\Assistente\PoliticaUso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

uses(DatabaseTransactions::class);

function gestaoAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function gestaoConversa(User $ator, string $titulo = 'Conversa', array $extra = []): AssistenteConversa
{
    return AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $ator->id, 'titulo' => $titulo] + $extra);
}

beforeEach(function () {
    config(['cache.default' => 'array']);
    Http::preventStrayRequests();
    RateLimiter::clear(PoliticaUso::chaveMensagens(1));
});

it('renomeia a conversa', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator);

    $this->actingAs($ator)->postJson("/app/assistente/conversas/{$c->id}/titulo", ['titulo' => 'Custo da apelação'])
        ->assertOk()->assertJsonPath('titulo', 'Custo da apelação');

    expect($c->fresh()->titulo)->toBe('Custo da apelação');
});

it('recusa titulo vazio, so de espacos ou longo demais', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator, 'Original');

    foreach (['', '   ', str_repeat('a', 500)] as $ruim) {
        $this->actingAs($ator)->postJson("/app/assistente/conversas/{$c->id}/titulo", ['titulo' => $ruim])
            ->assertStatus(422);
    }

    expect($c->fresh()->titulo)->toBe('Original');
});

it('arquiva, esconde da lista e abre conversa vazia na visita seguinte', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator, 'Para arquivar');

    $this->actingAs($ator)->postJson("/app/assistente/conversas/{$c->id}/arquivar")->assertOk();

    $arquivada = $c->fresh();
    expect($arquivada->arquivada_em)->not->toBeNull()
        ->and($arquivada->encerrada_em)->not->toBeNull();

    $itens = $this->actingAs($ator)->getJson('/app/assistente/conversas')->assertOk()->json('itens');
    expect(array_column($itens, 'id'))->not->toContain($c->id);

    // A visita seguinte não retoma a arquivada: abre outra, vazia.
    $this->actingAs($ator)->get('/app/assistente')->assertOk();
    expect(AssistenteConversa::doAtor($ator->id)->naoArquivada()->whereNull('encerrada_em')->count())->toBe(1);
});

it('recusa arquivar com 409 enquanto ha turno em voo na conversa', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator, 'Em voo');
    app(PoliticaUso::class)->abrirTurno($ator, 'turno-em-voo', $c->id);

    $this->actingAs($ator)->postJson("/app/assistente/conversas/{$c->id}/arquivar")->assertStatus(409);

    expect($c->fresh()->arquivada_em)->toBeNull();
});

it('nega renomear e arquivar conversa de outro ator', function () {
    $ator = gestaoAtor();
    $outro = User::factory()->create();
    $alheia = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $outro->id, 'titulo' => 'Alheia']);

    $this->actingAs($ator)->postJson("/app/assistente/conversas/{$alheia->id}/titulo", ['titulo' => 'Roubada'])
        ->assertForbidden();
    $this->actingAs($ator)->postJson("/app/assistente/conversas/{$alheia->id}/arquivar")->assertForbidden();

    expect($alheia->fresh()->titulo)->toBe('Alheia')
        ->and($alheia->fresh()->arquivada_em)->toBeNull();
});

it('nega renomear conversa ja arquivada', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator, 'Arquivada', ['arquivada_em' => now()]);

    $this->actingAs($ator)->postJson("/app/assistente/conversas/{$c->id}/titulo", ['titulo' => 'Outro nome'])
        ->assertForbidden();
});

it('entrega as 60 anteriores em ordem e sinaliza quando ainda ha mais', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator);
    foreach (range(1, 130) as $i) {
        $c->mensagens()->create(['papel' => $i % 2 === 1 ? 'usuario' : 'assistente', 'texto' => "msg {$i}"]);
    }
    $maisAntigaDaTela = $c->mensagens()->orderByDesc('id')->limit(60)->get()->last();

    $r = $this->actingAs($ator)->getJson("/app/assistente/conversas/{$c->id}/mensagens?antes_de={$maisAntigaDaTela->id}")
        ->assertOk();

    expect($r->json('itens'))->toHaveCount(60)
        ->and($r->json('itens.0.texto'))->toBe('msg 11')
        ->and($r->json('itens.59.texto'))->toBe('msg 70')
        ->and($r->json('tem_mais'))->toBeTrue();

    $primeiras = $this->actingAs($ator)->getJson("/app/assistente/conversas/{$c->id}/mensagens?antes_de=".$c->mensagens()->orderBy('id')->first()->id + 10)
        ->assertOk();
    expect($primeiras->json('tem_mais'))->toBeFalse();
});

it('nega mensagens de conversa alheia ou arquivada', function () {
    $ator = gestaoAtor();
    $outro = User::factory()->create();
    $alheia = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $outro->id]);
    $arquivada = gestaoConversa($ator, 'Arquivada', ['arquivada_em' => now()]);

    $this->actingAs($ator)->getJson("/app/assistente/conversas/{$alheia->id}/mensagens")->assertForbidden();
    $this->actingAs($ator)->getJson("/app/assistente/conversas/{$arquivada->id}/mensagens")->assertForbidden();
});

it('abre a conversa pedida na query e nega id alheio, arquivado ou invalido', function () {
    Queue::fake();
    $ator = gestaoAtor();
    $outro = User::factory()->create();
    $minha = gestaoConversa($ator, 'Minha antiga', ['encerrada_em' => now()]);
    $alheia = AssistenteConversa::create(['user_id' => $ator->id, 'ator_id' => $outro->id]);
    $arquivada = gestaoConversa($ator, 'Arquivada', ['arquivada_em' => now()]);

    $this->actingAs($ator)->get("/app/assistente?conversa={$minha->id}")->assertOk()
        ->assertSee('data-conversa-id="'.$minha->id.'"', false);

    $this->actingAs($ator)->get("/app/assistente?conversa={$alheia->id}")->assertForbidden();
    $this->actingAs($ator)->get("/app/assistente?conversa={$arquivada->id}")->assertForbidden();
    $this->actingAs($ator)->get('/app/assistente?conversa=abc')->assertForbidden();
});

it('a tela traz a barra, a gaveta e o rotulo da conversa', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator, 'Custo da apelacao');
    $c->mensagens()->create(['papel' => 'usuario', 'texto' => 'oi']);

    $this->actingAs($ator)->get("/app/assistente?conversa={$c->id}")->assertOk()
        ->assertSee('data-gaveta-abrir', false)
        ->assertSee('id="assistente-gaveta"', false)
        ->assertSee('Custo da apelacao', false)
        ->assertSee('assistente-gaveta.js', false)
        // O texto do excluir nunca promete apagar as mensagens: elas ficam, e o caminho real e o Centro de Privacidade.
        ->assertSee('para apagar', false)
        ->assertSee('Centro de Privacidade', false);
});

it('a conversa sem titulo aparece como Nova conversa na barra', function () {
    $ator = gestaoAtor();
    $c = gestaoConversa($ator, '');
    AssistenteConversa::whereKey($c->id)->update(['titulo' => null]);

    $this->actingAs($ator)->get("/app/assistente?conversa={$c->id}")->assertOk()->assertSee('Nova conversa');
});

it('a resposta do envio carrega o titulo recem-dado, para a barra nao recortar de novo', function () {
    Queue::fake();
    $ator = gestaoAtor();

    $this->actingAs($ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'Resuma meu acervo e os calculos recentes.'])
        ->assertOk()->assertJsonPath('titulo', 'Resuma meu acervo e os calculos recentes.');
});

it('nova conversa encerra TODAS as abertas, nao so a de atividade mais recente', function () {
    $ator = gestaoAtor();
    $antiga = gestaoConversa($ator, 'Antiga aberta');
    AssistenteConversa::whereKey($antiga->id)->update(['updated_at' => now()->subDay()]);
    $recente = gestaoConversa($ator, 'Recente');

    $this->actingAs($ator)->postJson('/app/assistente/reiniciar')->assertOk();

    // Com varias conversas abertas ao mesmo tempo, encerrar so a corrente deixava a outra viva: a
    // mensagem seguinte (conversa_id null) caia nela e o modelo recebia um historico que a tela apagou.
    expect($antiga->fresh()->encerrada_em)->not->toBeNull()
        ->and($recente->fresh()->encerrada_em)->not->toBeNull();
});

it('a mensagem depois de nova conversa nao herda historico de conversa aberta antiga', function () {
    Queue::fake();
    $ator = gestaoAtor();
    $antiga = gestaoConversa($ator, 'Antiga aberta');
    $antiga->mensagens()->create(['papel' => 'usuario', 'texto' => 'segredo da conversa antiga']);
    AssistenteConversa::whereKey($antiga->id)->update(['updated_at' => now()->subDay()]);

    $this->actingAs($ator)->postJson('/app/assistente/reiniciar')->assertOk();
    $r = $this->actingAs($ator)->postJson('/app/assistente/mensagem', ['mensagem' => 'pedido novo'])->assertOk();

    expect($r->json('conversa_id'))->not->toBe($antiga->id);
});

it('nova conversa nao cria linha orfa quando nao ha nenhuma aberta', function () {
    $ator = gestaoAtor();
    gestaoConversa($ator, 'Encerrada', ['encerrada_em' => now()]);
    $antes = AssistenteConversa::doAtor($ator->id)->count();

    $this->actingAs($ator)->postJson('/app/assistente/reiniciar')->assertOk();

    expect(AssistenteConversa::doAtor($ator->id)->count())->toBe($antes);
});
