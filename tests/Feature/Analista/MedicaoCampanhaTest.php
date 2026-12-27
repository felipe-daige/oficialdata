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
    lancamento($u, 2, 2, now()->subDays(4));            // estorno que voltou ao balde: subtrai
    lancamento($u, -9, 9, now());                       // depois da janela: não conta
    lancamento($u, -4, 4, now()->subDays(16));          // ANTES da concessão: não conta
    lancamento(User::factory()->create(), -7, 7, now()->subDays(5)); // de outra pessoa: não conta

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

    $this->actingAs($admin)->get(route('app.admin.clientes', ['gaveta' => 'analista']))->assertOk()->assertSee('pesquisa_previa_bens');
});

it('o extrato lido e o do DONO da conta, nao o do membro', function () {
    // `debitar`, `adicionar` e `concederCreditoCampanha` abrem todos com `accountOwner()`, então o
    // lançamento nasce no dono. Lendo o `user_id` cru do parecer, a conta daria R$ 0,00 gastos e a
    // tela diria "ninguém usa a campanha" sobre alguém que gastou tudo.
    $dono = User::factory()->create();
    $membro = User::factory()->create();
    $contas = app(\App\Services\Accounts\AccountService::class);
    $conta = $contas->ensureForOwner($dono)->account;
    $contas->ensureForOwner($membro)->update(['account_id' => $conta->id, 'papel' => 'operador']);

    $p = parecerCreditado($membro, now()->subDays(15));
    lancamento($dono, -13, 13, now()->subDays(10));

    Artisan::call('analista:medir');

    expect($p->fresh()->gasto_em_14d)->toBe(13.0);
});

it('o placar mostra o concedido do EXTRATO, nunca o valor que a IA propos', function () {
    // `valor_proposto` é o palpite do modelo, limitado a [0, credito_valor] e sem exigência de ser
    // positivo. Somá-lo como dinheiro imprimia razão acima de 100% e contradizia o cabeçalho.
    $dono = User::factory()->create();
    $p = parecerCreditado($dono, now()->subDays(20));
    $p->forceFill(['valor_proposto' => 5, 'gasto_em_14d' => 18])->save();

    $concessao = SaldoTransacao::create([
        'user_id' => $dono->id, 'amount' => 20, 'balance_after' => 20, 'type' => 'credito_campanha',
        'source_type' => ParecerUso::class, 'source_id' => $p->id,
    ]);
    $concessao->forceFill(['created_at' => now()->subDays(20)])->save();

    $admin = User::factory()->create(['is_admin' => true]);
    $html = $this->actingAs($admin)->get(route('app.admin.clientes', ['gaveta' => 'analista']))->assertOk()->getContent();

    expect($html)->toContain('R$ 18,00 gastos em 14 dias de R$ 20,00 concedidos')
        ->and($html)->not->toContain('de R$ 5,00 concedidos');
});
