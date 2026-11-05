<?php

use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\User;
use App\Models\UsuarioEstado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function eventoEm(?User $u, $quando, string $tipo = EventoUso::TELA_VISTA): EventoUso
{
    return EventoUso::create([
        'user_id' => $u?->id, 'tipo' => $tipo, 'contexto' => ['tela' => '/app'], 'criado_em' => $quando,
    ]);
}

it('apaga evento mais velho que a retencao e preserva o recente', function () {
    config(['analista.eventos_retencao_dias' => 180]);
    $u = User::factory()->create();
    $velho = eventoEm($u, now()->subDays(181));
    $naBorda = eventoEm($u, now()->subDays(179));
    $visitanteVelho = eventoEm(null, now()->subDays(400));

    Artisan::call('analista:podar-eventos');

    expect(EventoUso::find($velho->id))->toBeNull()
        ->and(EventoUso::find($visitanteVelho->id))->toBeNull()
        ->and(EventoUso::find($naBorda->id))->not->toBeNull();
});

it('nao toca em estado nem em parecer, que sao memoria com dinheiro atras', function () {
    config(['analista.eventos_retencao_dias' => 30]);
    $u = User::factory()->create();
    $estado = UsuarioEstado::create([
        'user_id' => $u->id, 'estado' => UsuarioEstado::NUNCA_RODOU, 'prioridade' => 1,
        'entrou_em' => now()->subDays(400), 'motivo' => [],
    ]);
    $parecer = ParecerUso::create([
        'user_id' => $u->id, 'estado' => UsuarioEstado::NUNCA_RODOU, 'texto' => 't',
        'acao_proposta' => ParecerUso::ACAO_CREDITO, 'valor_proposto' => 20, 'decisao' => ParecerUso::PENDENTE,
    ]);
    $parecer->forceFill(['created_at' => now()->subDays(400)])->save();
    eventoEm($u, now()->subDays(400));

    Artisan::call('analista:podar-eventos');

    expect(EventoUso::count())->toBe(0)
        ->and(UsuarioEstado::find($estado->id))->not->toBeNull()
        ->and(ParecerUso::find($parecer->id))->not->toBeNull();
});

it('recusa retencao de zero dias em vez de apagar tudo', function () {
    $u = User::factory()->create();
    eventoEm($u, now()->subDays(400));

    expect(Artisan::call('analista:podar-eventos', ['--dias' => '0']))->toBe(1)
        ->and(EventoUso::count())->toBe(1);
});
