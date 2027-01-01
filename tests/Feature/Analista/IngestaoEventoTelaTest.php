<?php

use App\Models\EventoUso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

it('aceita um lote de telas vistas', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/app/eventos-uso', ['eventos' => [
        ['tela' => '/app/consultas', 'duracao_ms' => 4200, 'sessao_id' => 'aba-1'],
    ]])->assertNoContent();

    $evento = EventoUso::where('tipo', EventoUso::TELA_VISTA)->first();
    expect(EventoUso::where('tipo', EventoUso::TELA_VISTA)->count())->toBe(1)
        ->and($evento->tela)->toBe('/app/consultas')
        ->and($evento->duracao_ms)->toBe(4200)
        ->and($evento->sessao_id)->toBe('aba-1')
        ->and($evento->user_id)->toBe($user->id);
});

it('recusa mais de 20 eventos numa chamada', function () {
    $user = User::factory()->create();
    $eventos = array_fill(0, 21, ['tela' => '/app/x', 'duracao_ms' => 1, 'sessao_id' => 'a']);

    $this->actingAs($user)->postJson('/app/eventos-uso', ['eventos' => $eventos])->assertStatus(422);
    expect(EventoUso::count())->toBe(0);
});

it('recusa tela fora de /app', function () {
    $user = User::factory()->create();

    foreach (['https://evil.example/app', '/login', 'app/consultas', '/apple', '/app/x?termo=02.457.884%2F0001-33', '/app/x#cpf'] as $tela) {
        $this->actingAs($user)->postJson('/app/eventos-uso', ['eventos' => [
            ['tela' => $tela, 'duracao_ms' => 1, 'sessao_id' => 'a'],
        ]])->assertStatus(422);
    }
    expect(EventoUso::count())->toBe(0);
});

it('recusa duracao fora da faixa', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/app/eventos-uso', ['eventos' => [
        ['tela' => '/app/x', 'duracao_ms' => 3600001, 'sessao_id' => 'a'],
    ]])->assertStatus(422);
});

it('exige login', function () {
    $this->postJson('/app/eventos-uso', ['eventos' => []])->assertUnauthorized();
});

it('nao e excecao de CSRF e o coletor manda o token no corpo', function () {
    // O VerifyCsrfToken se desliga sozinho em teste, então prova-se pela configuração: a rota não
    // pode casar com nenhuma exceção, e o coletor tem de levar `_token` (o sendBeacon não tem cabeçalho).
    $mw = app(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    $excecao = fn ($request) => $this->inExceptArray($request);
    $request = Request::create('/app/eventos-uso', 'POST');
    expect($excecao->call($mw, $request))->toBeFalse();

    expect(file_get_contents(public_path('js/analista-eventos.js')))->toContain('_token');
});

it('nao deixa documento da query chegar a tabela', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/app/eventos-uso', ['eventos' => [
        ['tela' => '/app/consultas/alvos/ja-consultados?termo=02.457.884%2F0001-33', 'duracao_ms' => 5, 'sessao_id' => 'a'],
    ]])->assertStatus(422);
    expect(EventoUso::where('tela', 'like', '%0001-33%')->count())->toBe(0)
        ->and(EventoUso::count())->toBe(0);
});

it('mede a sugestão e lembra a dispensa por 30 dias, só de quem clicou', function () {
    $user = User::factory()->create();
    $evento = ['tela' => '/app/investigacao/estudio', 'sugestao' => 'avisar:mudancas', 'alvo' => 'p:12'];

    foreach (EventoUso::SUGESTOES as $tipo) {
        $this->actingAs($user)->postJson('/app/eventos-uso', ['eventos' => [$evento + ['tipo' => $tipo]]])->assertNoContent();
    }
    expect(EventoUso::whereIn('tipo', EventoUso::SUGESTOES)->count())->toBe(4)
        ->and(EventoUso::sugestoesDispensadas($user->id))->toBe(['avisar:mudancas|p:12'])
        ->and(EventoUso::sugestoesDispensadas(User::factory()->create()->id))->toBe([]);

    $this->travel(31)->days();
    expect(EventoUso::sugestoesDispensadas($user->id))->toBe([]);
});

it('recusa sugestão com documento, alvo livre ou tipo desconhecido', function (array $troca) {
    $evento = ['tela' => '/app/investigacao/estudio', 'tipo' => 'sugestao_vista', 'sugestao' => 'avisar:mudancas', 'alvo' => 'p:12'];
    $this->actingAs(User::factory()->create())->postJson('/app/eventos-uso', ['eventos' => [array_merge($evento, $troca)]])->assertStatus(422);
    expect(EventoUso::count())->toBe(0);
})->with([[['alvo' => '529.982.247-25']], [['alvo' => null]], [['sugestao' => 'Marina Teles']], [['tipo' => 'outro']]]);
