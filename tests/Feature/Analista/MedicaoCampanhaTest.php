<?php

use App\Models\EventoUso;
use App\Models\ParecerUso;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function parecerCreditado(User $u, $quando): ParecerUso
{
    return ParecerUso::create([
        'user_id' => $u->id, 'estado' => 'nunca_rodou', 'texto' => 't', 'acao_proposta' => 'credito',
        'valor_proposto' => 20, 'decisao' => 'aprovado', 'creditado_em' => $quando,
    ]);
}

function lancamento(User $u, float $amount, float $campanha, $quando): void
{
    $t = SaldoTransacao::create(['user_id' => $u->id, 'amount' => $amount, 'balance_after' => 0, 'type' => 'consulta', 'valor_campanha' => $campanha ?: null]);
    $t->forceFill(['created_at' => $quando])->save();
}

it('mede quanto do credito foi gasto em 14 dias', function () {
    $u = User::factory()->create();
    $p = parecerCreditado($u, now()->subDays(15));
    lancamento($u, -8, 8, now()->subDays(14)->addHour());
    lancamento($u, -6, 6, now()->subDays(5));
    lancamento($u, -3, 0, now()->subDays(5));          // saldo próprio: não conta
    lancamento($u, 2, 2, now()->subDays(4));            // estorno que voltou ao balde: subtrai
    lancamento($u, -9, 9, now());  // depois da janela: não conta

    Artisan::call('analista:medir');

    expect($p->fresh()->gasto_em_14d)->toBe(12.0);
});

it('e idempotente e congela depois da carencia', function () {
    $u = User::factory()->create();
    $p = parecerCreditado($u, now()->subDays(15));
    lancamento($u, -5, 5, now()->subDays(10));
    Artisan::call('analista:medir');
    Artisan::call('analista:medir');
    expect($p->fresh()->gasto_em_14d)->toBe(5.0);

    $velho = parecerCreditado($u, now()->subDays(40));
    $velho->forceFill(['gasto_em_14d' => 1.0])->save();
    lancamento($u, -7, 7, now()->subDays(35));
    Artisan::call('analista:medir');
    expect($velho->fresh()->gasto_em_14d)->toBe(1.0);
});

it('conta desistencia por fonte, uma por sessao', function () {
    foreach ([['a', 's1'], ['a', 's1'], ['a', 's2'], ['b', 's3']] as [$_, $sessao]) {
        $u = $sessao === 's3' ? User::factory()->create() : ($u ?? User::factory()->create());
        EventoUso::create(['user_id' => $u->id, 'sessao_id' => $sessao.$u->id, 'tipo' => EventoUso::CUSTO_SEM_EXECUTAR,
            'contexto' => ['fontes' => ['pesquisa_previa_bens']], 'criado_em' => now()->subDay()]);
    }
    $admin = User::factory()->create(['is_admin' => true]);

    $r = \App\Services\Analista\DesistenciaPorFonte::agregar();
    expect($r)->toHaveCount(1)->and($r[0])->toMatchArray(['fonte' => 'pesquisa_previa_bens', 'sessoes' => 3, 'pessoas' => 2]);

    $this->actingAs($admin)->get('/app/admin/analista')->assertOk()->assertSee('pesquisa_previa_bens');
});
