<?php

use App\Models\EventoUso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Http::fake(fn () => Http::response([], 503));
});

// Nome próprio: helper Pest é GLOBAL e colide entre arquivos.
function cadastroDoVisitante(array $cabecalhos = []): void
{
    test()->withHeaders($cabecalhos + ['X-Requested-With' => 'XMLHttpRequest'])->postJson('/cadastro', [
        'form_versao' => '2', 'nome' => 'Maria Souza', 'email' => 'maria.visitante@escritorio.com.br',
        'telefone' => '67991234567', 'senha' => 'Xk9382mZqp01', 'senha_confirmation' => 'Xk9382mZqp01',
        'cpf' => '11144477735', 'documento' => '11222333000181', 'perfil_conta' => 'advogado',
        'oab_numero' => '12345', 'oab_uf' => 'MS', 'origem_cadastro' => 'instagram', 'terms_aceitos' => '1',
    ])->assertOk();
}

it('cola os eventos do visitante na pessoa ao cadastrar', function () {
    $v = '7f0c2d9e-1b3a-4c55-9a10-0123456789ab';
    $antes = EventoUso::create(['visitante_id' => $v, 'tipo' => 'pdf_baixado', 'criado_em' => now()->subMinutes(17)]);
    $alheio = EventoUso::create(['visitante_id' => 'outro-visitante', 'tipo' => 'pdf_baixado', 'criado_em' => now()]);

    // Cookie escrito por JS chega CRU: o EncryptCookies o descartaria, então o servidor lê o cabeçalho.
    cadastroDoVisitante(['Cookie' => "x=1; od_visitante=$v"]);

    $user = User::where('email', 'maria.visitante@escritorio.com.br')->firstOrFail();
    expect($antes->fresh()->user_id)->toBe($user->id)
        ->and($alheio->fresh()->user_id)->toBeNull();

    $colado = EventoUso::where('tipo', EventoUso::VISITANTE_COLADO)->first();
    expect($colado)->not->toBeNull()
        ->and($colado->user_id)->toBe($user->id)
        ->and($colado->visitante_id)->toBe($v)
        ->and($colado->contexto['eventos'])->toBe(1);
});

it('nao cola nada sem o cookie do visitante', function () {
    $solto = EventoUso::create(['visitante_id' => 'abc', 'tipo' => 'pdf_baixado', 'criado_em' => now()]);

    cadastroDoVisitante();

    expect($solto->fresh()->user_id)->toBeNull()
        ->and(EventoUso::where('tipo', EventoUso::VISITANTE_COLADO)->count())->toBe(0);
});

it('ignora cookie de visitante com formato invalido', function () {
    $solto = EventoUso::create(['visitante_id' => "x' or 1=1", 'tipo' => 'pdf_baixado', 'criado_em' => now()]);

    cadastroDoVisitante(['Cookie' => "od_visitante=x' or 1=1"]);

    expect($solto->fresh()->user_id)->toBeNull();
});

it('cola so eventos dos ultimos 7 dias, apaga o cookie e nao registra colagem vazia', function () {
    $v = '7f0c2d9e-1b3a-4c55-9a10-0123456789ab';
    $velho = EventoUso::create(['visitante_id' => $v, 'tipo' => 'pdf_baixado', 'criado_em' => now()->subDays(8)]);

    test()->withHeaders(['Cookie' => "od_visitante=$v", 'X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro', [
            'form_versao' => '2', 'nome' => 'Maria Souza', 'email' => 'maria.janela@escritorio.com.br',
            'telefone' => '67991234567', 'senha' => 'Xk9382mZqp01', 'senha_confirmation' => 'Xk9382mZqp01',
            'cpf' => '11144477735', 'documento' => '11222333000181', 'perfil_conta' => 'advogado',
            'oab_numero' => '12345', 'oab_uf' => 'MS', 'origem_cadastro' => 'instagram', 'terms_aceitos' => '1',
        ])->assertOk()->assertCookieExpired('od_visitante');

    expect($velho->fresh()->user_id)->toBeNull()
        ->and(EventoUso::where('tipo', EventoUso::VISITANTE_COLADO)->count())->toBe(0);
});

it('rejeita valor com quebra de linha escondida em %0A', function () {
    $solto = EventoUso::create(['visitante_id' => "abcdefgh\n", 'tipo' => 'pdf_baixado', 'criado_em' => now()]);

    cadastroDoVisitante(['Cookie' => 'od_visitante=abcdefgh%0A']);

    expect($solto->fresh()->user_id)->toBeNull();
});

// LACUNA: nenhum teste PHP executa o JS do navegador. Este confere a ORDEM no texto do partial
// (a escrita do cookie só dentro do aceite ou da carga já aceita, nunca na recusa); que o navegador
// realmente cumpre isso não é provado aqui.
it('o texto do partial amarra a escrita do cookie ao aceite e nao a recusa', function () {
    $js = view('landing_page.partials.cookie-consent')->render();

    $aceite = substr($js, strpos($js, 'if (ok) ok.addEventListener'));
    $aceite = substr($aceite, 0, strpos($aceite, 'if (no)'));
    $recusa = substr($js, strpos($js, 'if (no) no.addEventListener'));

    expect($aceite)->toContain("registrar('accepted')")->toContain('garantirVisitante()')
        ->and($recusa)->not->toContain('garantirVisitante')
        ->and($js)->toContain("if (decidido === 'accepted') garantirVisitante();")
        ->and(substr_count($js, 'garantirVisitante()'))->toBe(3); // definição + carga aceita + clique
});
