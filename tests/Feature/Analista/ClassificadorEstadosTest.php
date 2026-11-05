<?php

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Models\UsuarioEstado;
use App\Services\Analista\ClassificadorEstados;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function usuarioComIdade(int $dias, float $saldo = 0): User
{
    $user = User::factory()->create();
    $user->forceFill(['created_at' => now()->subDays($dias), 'credits' => $saldo])->saveQuietly();
    \App\Models\Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function loteHa(User $user, int $dias, array $extra = []): ConsultaLote
{
    $lote = ConsultaLote::create($extra + [
        'user_id' => $user->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0,
    ]);
    $lote->forceFill(['created_at' => now()->subDays($dias)])->saveQuietly();

    return $lote;
}

function transacaoHa(User $user, string $tipo, float $valor, int $dias): SaldoTransacao
{
    $t = SaldoTransacao::create([
        'user_id' => $user->id, 'amount' => $valor, 'balance_after' => 0, 'type' => $tipo,
    ]);
    $t->forceFill(['created_at' => now()->subDays($dias)])->saveQuietly();

    return $t;
}

function estado(User $user): string
{
    return app(ClassificadorEstados::class)->estadoDe($user);
}

it('classifica cada estado pelo gabarito medido em 04/11', function (string $cenario, string $esperado) {
    $user = match ($cenario) {
        'lote hoje' => tap(usuarioComIdade(60), fn ($u) => loteHa($u, 0)),
        'estorno de consulta sem lote depois' => tap(usuarioComIdade(60), function ($u) {
            loteHa($u, 20);
            transacaoHa($u, 'consulta_refund', 5, 19);
        }),
        'purchase, saldo 960, 27 dias sem lote' => tap(usuarioComIdade(90, 960), function ($u) {
            transacaoHa($u, 'purchase', 1000, 40);
            loteHa($u, 27);
            loteHa($u, 30);
        }),
        '1 lote sem falha, 65 dias' => tap(usuarioComIdade(80), fn ($u) => loteHa($u, 65)),
        'conta de 4 dias, nenhum lote' => usuarioComIdade(4),
    };

    expect(estado($user))->toBe($esperado);
})->with([
    ['lote hoje', UsuarioEstado::ATIVO],
    ['estorno de consulta sem lote depois', UsuarioEstado::PAROU_POS_FALHA],
    ['purchase, saldo 960, 27 dias sem lote', UsuarioEstado::PAGOU_SALDO_PARADO],
    ['1 lote sem falha, 65 dias', UsuarioEstado::UMA_VEZ_E_SUMIU],
    ['conta de 4 dias, nenhum lote', UsuarioEstado::NUNCA_RODOU],
]);

it('prefere ativo a uma_vez_e_sumiu', function () {
    $user = usuarioComIdade(5);
    loteHa($user, 0);

    expect(estado($user))->toBe(UsuarioEstado::ATIVO);
});

it('prefere ativo a pagou_saldo_parado e a parou_pos_falha', function () {
    $user = usuarioComIdade(60, 500);
    transacaoHa($user, 'purchase', 500, 30);
    loteHa($user, 2);
    transacaoHa($user, 'consulta_refund', 5, 1);

    expect(estado($user))->toBe(UsuarioEstado::ATIVO);
});

it('prefere parou_pos_falha a pagou_saldo_parado', function () {
    $user = usuarioComIdade(90, 960);
    transacaoHa($user, 'purchase', 1000, 40);
    loteHa($user, 30);
    transacaoHa($user, 'consulta_refund', 5, 29);

    expect(estado($user))->toBe(UsuarioEstado::PAROU_POS_FALHA);
});

it('nao trata busca_processual_abatida como falha nossa', function () {
    $user = usuarioComIdade(80);
    loteHa($user, 65);
    transacaoHa($user, 'busca_processual_abatida', 3, 64);
    transacaoHa($user, 'purchase_refund', 3, 63);

    expect(estado($user))->toBe(UsuarioEstado::UMA_VEZ_E_SUMIU);
});

it('volta a ser ativo quando roda lote depois da falha', function () {
    $user = usuarioComIdade(60);
    loteHa($user, 20);
    transacaoHa($user, 'consulta_refund', 5, 19);
    loteHa($user, 2);

    expect(estado($user))->toBe(UsuarioEstado::ATIVO);
});

it('nao classifica como uma_vez_e_sumiu o unico lote que falhou', function () {
    $user = usuarioComIdade(80);
    loteHa($user, 65, ['status' => ConsultaLote::STATUS_ERRO]);

    expect(estado($user))->not->toBe(UsuarioEstado::UMA_VEZ_E_SUMIU);
});

it('nao classifica quem tem saldo mas rodou ha menos de 14 dias como parado', function () {
    $user = usuarioComIdade(90, 960);
    transacaoHa($user, 'purchase', 1000, 40);
    loteHa($user, 10);

    expect(estado($user))->not->toBe(UsuarioEstado::PAGOU_SALDO_PARADO);
});

it('ignora conta com menos de 3 dias em nunca_rodou', function () {
    $user = usuarioComIdade(2);

    expect(estado($user))->toBe(ClassificadorEstados::FORA_DA_CAMPANHA);

    Artisan::call('analista:classificar');
    expect(UsuarioEstado::where('user_id', $user->id)->count())->toBe(0);
});

it('nao abre linha nova quando o estado nao mudou', function () {
    $user = usuarioComIdade(4);

    Artisan::call('analista:classificar');
    Artisan::call('analista:classificar');

    expect(UsuarioEstado::where('user_id', $user->id)->count())->toBe(1);
});

it('fecha a linha anterior ao mudar de estado', function () {
    $user = usuarioComIdade(4);
    Artisan::call('analista:classificar');

    loteHa($user, 0);
    Artisan::call('analista:classificar');

    $linhas = UsuarioEstado::where('user_id', $user->id)->orderBy('id')->get();
    expect($linhas)->toHaveCount(2)
        ->and($linhas[0]->estado)->toBe(UsuarioEstado::NUNCA_RODOU)
        ->and($linhas[0]->saiu_em)->not->toBeNull()
        ->and($linhas[1]->estado)->toBe(UsuarioEstado::ATIVO)
        ->and($linhas[1]->saiu_em)->toBeNull();
});

it('ordena a prioridade por valor em jogo e frescor, entre 0 e 100', function () {
    $rico = usuarioComIdade(90, 960);
    transacaoHa($rico, 'purchase', 1000, 40);
    loteHa($rico, 27);

    $pobre = usuarioComIdade(80);
    loteHa($pobre, 65);

    Artisan::call('analista:classificar');

    $pr = fn ($u) => UsuarioEstado::where('user_id', $u->id)->whereNull('saiu_em')->value('prioridade');
    expect($pr($rico))->toBeGreaterThan($pr($pobre))
        ->and($pr($rico))->toBeLessThanOrEqual(100)
        ->and($pr($pobre))->toBeGreaterThanOrEqual(0);
});

it('exclui da campanha quem nao e alvo', function (string $motivo) {
    $user = usuarioComIdade(10);
    match ($motivo) {
        'marketing' => $user->forceFill(['perfil' => User::PERFIL_MARKETING])->saveQuietly(),
        'admin' => $user->forceFill(['is_admin' => true])->saveQuietly(),
        'bloqueado' => $user->forceFill(['bloqueado_em' => now()])->saveQuietly(),
        'anonimizado' => $user->forceFill(['anonimizado_em' => now()])->saveQuietly(),
        'membro' => (function () use ($user) {
            \App\Models\Account::where('owner_user_id', $user->id)->delete();
            $dono = usuarioComIdade(30);
            \App\Models\AccountMember::create([
                'account_id' => \App\Models\Account::where('owner_user_id', $dono->id)->value('id'),
                'user_id' => $user->id, 'papel' => \App\Models\AccountMember::PAPEL_OPERADOR, 'entrou_em' => now(),
            ]);
        })(),
    };

    Artisan::call('analista:classificar');

    expect(UsuarioEstado::where('user_id', $user->id)->count())->toBe(0);
})->with(['marketing', 'admin', 'bloqueado', 'anonimizado', 'membro']);

it('conta como ativo o dono cuja equipe rodou lote', function () {
    $dono = usuarioComIdade(60);
    $membro = User::factory()->create();
    \App\Models\AccountMember::create([
        'account_id' => \App\Models\Account::where('owner_user_id', $dono->id)->value('id'),
        'user_id' => $membro->id, 'papel' => \App\Models\AccountMember::PAPEL_OPERADOR, 'entrou_em' => now(),
    ]);
    loteHa($membro, 1);

    expect(estado($dono))->toBe(UsuarioEstado::ATIVO);
});

it('so classifica parou_pos_falha depois de 24 horas do estorno', function () {
    $recente = usuarioComIdade(60);
    loteHa($recente, 20);
    $t = transacaoHa($recente, 'consulta_refund', 5, 0);
    $t->forceFill(['created_at' => now()->subHours(2)])->saveQuietly();

    $velho = usuarioComIdade(60);
    loteHa($velho, 20);
    $t = transacaoHa($velho, 'consulta_refund', 5, 0);
    $t->forceFill(['created_at' => now()->subHours(30)])->saveQuietly();

    expect(estado($recente))->not->toBe(UsuarioEstado::PAROU_POS_FALHA)
        ->and(estado($velho))->toBe(UsuarioEstado::PAROU_POS_FALHA);
});

it('prefere pagou_saldo_parado a uma_vez_e_sumiu', function () {
    $user = usuarioComIdade(90, 500);
    transacaoHa($user, 'purchase', 500, 40);
    loteHa($user, 30);

    expect(estado($user))->toBe(UsuarioEstado::PAGOU_SALDO_PARADO);
});

it('o banco impede dois estados abertos para o mesmo usuario, mas aceita fechados', function () {
    $user = usuarioComIdade(10);
    $linha = fn (?\Illuminate\Support\Carbon $saiu) => UsuarioEstado::create([
        'user_id' => $user->id, 'estado' => UsuarioEstado::NUNCA_RODOU, 'entrou_em' => now(), 'saiu_em' => $saiu,
    ]);

    $linha(null);
    $linha(now());
    $linha(now());

    expect(fn () => $linha(null))->toThrow(\Illuminate\Database\QueryException::class);
});
