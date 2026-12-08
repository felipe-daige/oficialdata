<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Notifications\CotaDiariaUsoAnormalAdmin;
use Illuminate\Support\Facades\Notification;

/*
 * Alarme da cota diária (spec 2026-12-08, seção Alarme): conta de cota diária que gasta mais de
 * N unidades caras (custo > R$ 0,01) no dia, ou bate a cota cheia 5 dias seguidos, vira aviso ao
 * admin. Não bloqueia nada.
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config(['planos.cota_diaria.ativa' => true, 'advocacia.custo_proprio.fonte_cara_teste' => 0.04]);
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
});

function contaVigiada(string $codigo = 'escritorio'): Account
{
    $user = usuarioNoPlano($codigo);

    return Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
}

function consumir(Account $conta, int $n, string $fonte = 'fonte_cara_teste', $quando = null): void
{
    for ($i = 0; $i < $n; $i++) {
        FranquiaConsumoRegistro::create(['account_id' => $conta->id, 'eixo' => 'consultas', 'unidades' => 1,
            'fonte_chave' => $fonte, 'alvo_chave' => $fonte.'-'.($quando?->timestamp ?? 0).'-'.$i, 'created_at' => $quando ?? now()]);
    }
}

test('51 unidades caras no dia geram um aviso; 50 não', function () {
    $acima = contaVigiada();
    $limite = contaVigiada();
    consumir($acima, 51);
    consumir($limite, 50);
    // Fonte sem custo não conta, por mais que se use.
    consumir($limite, 70, 'cadastro');

    $this->artisan('planos:vigiar-cota-diaria')->assertExitCode(1);

    Notification::assertSentTimes(CotaDiariaUsoAnormalAdmin::class, 1);
    Notification::assertSentTo(User::where('is_admin', true)->first(), CotaDiariaUsoAnormalAdmin::class,
        fn ($n) => array_column($n->contas, 'account_id') === [$acima->id]);
});

test('cota cheia 5 dias seguidos gera aviso; 4 dias não', function () {
    $cinco = contaVigiada('essencial');
    $quatro = contaVigiada('essencial');
    for ($d = 0; $d < 5; $d++) {
        $quando = now('America/Sao_Paulo')->subDays($d)->setTime(12, 0)->utc();
        consumir($cinco, 10, 'cadastro', $quando);
        if ($d < 4) {
            consumir($quatro, 10, 'cadastro', $quando);
        }
    }

    $this->artisan('planos:vigiar-cota-diaria')->assertExitCode(1);

    Notification::assertSentTo(User::where('is_admin', true)->first(), CotaDiariaUsoAnormalAdmin::class,
        fn ($n) => array_column($n->contas, 'account_id') === [$cinco->id]);
});

test('com a flag desligada não roda', function () {
    config(['planos.cota_diaria.ativa' => false]);
    consumir(contaVigiada(), 80);

    $this->artisan('planos:vigiar-cota-diaria')->assertExitCode(0);

    Notification::assertNothingSent();
});

test('o aviso monta e-mail e Telegram sem travessão', function () {
    $n = new CotaDiariaUsoAnormalAdmin([['account_id' => 7, 'nome' => 'Escritório X', 'plano' => 'escritorio', 'cota_dia' => 75, 'usadas_hoje' => 75, 'caras_hoje' => 60, 'dias_cota_cheia' => 5]], 50, 5);
    $admin = User::where('is_admin', true)->first();
    $mail = implode(' ', array_merge($n->toMail($admin)->introLines, $n->toMail($admin)->outroLines));

    expect($mail)->toContain('Conta 7')->toContain('60 em fontes pagas')->not->toContain('—')
        ->and($n->toTelegram($admin))->toBeInstanceOf(\App\Support\Telegram\Mensagem::class);
});
