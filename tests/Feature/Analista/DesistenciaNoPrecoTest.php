<?php

use App\Models\ConsultaLote;
use App\Models\EventoUso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function calculos(User $user, string $sessao, int $quantos, int $minutosAtras, array $fontesFinais = ['cndt']): void
{
    foreach (range(1, $quantos) as $i) {
        EventoUso::create([
            'user_id' => $user->id, 'sessao_id' => $sessao, 'tipo' => EventoUso::CUSTO_CALCULADO,
            'contexto' => ['fontes' => $i === $quantos ? $fontesFinais : ['cnd_federal'], 'quantidade' => 1],
            'criado_em' => now()->subMinutes($minutosAtras)->addSeconds($i),
        ]);
    }
}

function derivar(): void
{
    Artisan::call('analista:derivar-desistencias');
}

it('conta uma desistencia por sessao, nao por recalculo', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-1', 12, 31, ['cndt', 'cnd_federal']);

    derivar();

    $evento = EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->sole();
    expect($evento->user_id)->toBe($user->id)
        ->and($evento->sessao_id)->toBe('aba-1')
        ->and($evento->contexto['fontes'])->toBe(['cndt', 'cnd_federal']);
});

it('nao marca desistencia quando o lote saiu depois do calculo', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-2', 1, 31);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'aba-2',
    ]);
    $lote->forceFill(['created_at' => now()->subMinutes(26)])->saveQuietly();

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(0);
});

it('nao marca sessao ainda dentro da janela de 30 minutos', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-3', 2, 10);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(0);
});

it('lote anterior ao calculo nao conta como execucao', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'velha',
    ]);
    $lote->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();
    calculos($user, 'aba-4', 1, 40);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(1);
});

it('separa sessoes e usuarios', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    calculos($a, 'aba-1', 3, 40);
    calculos($a, 'aba-2', 3, 40);
    calculos($b, 'aba-1', 3, 40);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(3);
});

it('nao duplica na segunda passada', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-1', 5, 31);

    derivar();
    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(1);
});

it('mantem a desistencia da aba A quando o lote saiu na aba B', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-A', 3, 40, ['cnd_federal', 'cndt']);
    ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'aba-B',
    ]);

    derivar();

    $evento = EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->sole();
    expect($evento->sessao_id)->toBe('aba-A');
});

it('lote da mesma aba cancela a desistencia mesmo com outra aba ativa', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-A', 2, 40);
    ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => 'aba-A',
    ]);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(0);
});

it('lote sem tab_id depois do calculo cancela a desistencia (fallback)', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-A', 2, 40);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => null,
    ]);
    $lote->forceFill(['created_at' => now()->subMinutes(20)])->saveQuietly();

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(0);
});

function loteEm(User $user, ?string $tab, int $minutosAtras): void
{
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'tab_id' => $tab,
    ]);
    $lote->forceFill(['created_at' => now()->subMinutes($minutosAtras)])->saveQuietly();
}

it('lote da mesma aba anterior ao calculo nao cancela a desistencia', function () {
    $user = User::factory()->create();
    loteEm($user, 'aba-A', 120);
    calculos($user, 'aba-A', 2, 40);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(1);
});

it('lote sem tab_id anterior ao calculo nao cancela a desistencia', function () {
    $user = User::factory()->create();
    loteEm($user, null, 120);
    calculos($user, 'aba-A', 2, 40);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(1);
});

it('aba B que calcula e executa nao desiste, aba A sim', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-A', 2, 40);
    calculos($user, 'aba-B', 2, 38);
    loteEm($user, 'aba-B', 35);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->sole()->sessao_id)->toBe('aba-A');
});

it('ignora sessao mais velha que a janela de varredura', function () {
    $user = User::factory()->create();
    calculos($user, 'aba-velha', 2, 60 * 24 * 8);

    derivar();

    expect(EventoUso::where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)->count())->toBe(0);
});
