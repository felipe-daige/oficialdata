<?php

use App\Models\User;
use App\Notifications\ApiFilaParadaAdmin;
use App\Notifications\VerifyEmailQueued;
use Illuminate\Support\Facades\Notification;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    // Telegram fora do caminho: aqui só importa a caixa de entrada.
    config()->set('telegram.bot.chat_id', '');
});

// Nome próprio: helper do Pest é global e colide entre arquivos.
function destinatariosAvisosAdmin(): array
{
    return collect(app('mailer')->getSymfonyTransport()->messages())
        ->flatMap(fn ($m) => $m->getEnvelope()->getRecipients())
        ->map(fn ($a) => $a->getAddress())
        ->values()
        ->all();
}

it('admin que dispensou os avisos não recebe o e-mail de aviso de operação', function () {
    $plantao = User::factory()->create(['is_admin' => true, 'email' => 'plantao@exemplo.com']);
    $dispensado = User::factory()->create(['is_admin' => true, 'email' => 'dispensado@exemplo.com']);
    $dispensado->forceFill(['avisos_admin_email' => false])->save();

    Notification::sendNow([$plantao, $dispensado->fresh()], new ApiFilaParadaAdmin(3, 12));

    expect(destinatariosAvisosAdmin())->toBe(['plantao@exemplo.com']);
});

// A dispensa é dos AVISOS DE OPERAÇÃO, não da pessoa: e-mail de produto continua chegando.
it('a dispensa não alcança e-mail que não é aviso de operação', function () {
    $dispensado = User::factory()->create(['is_admin' => true, 'email' => 'dispensado@exemplo.com']);
    $dispensado->forceFill(['avisos_admin_email' => false])->save();

    $dispensado->fresh()->notifyNow(new VerifyEmailQueued);

    expect(destinatariosAvisosAdmin())->toBe(['dispensado@exemplo.com']);
});

it('admin nasce recebendo os avisos', function () {
    $admin = User::factory()->create(['is_admin' => true]);

    expect($admin->fresh()->avisos_admin_email)->toBeTrue();
});

it('o console grava a dispensa pela edição do usuário', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $operador = User::factory()->create(['is_admin' => true]);
    $socio = User::factory()->create(['is_admin' => true, 'sobrenome' => 'Sócio']);

    $this->actingAs($operador)->put(route('app.admin.usuarios.update', $socio->id), [
        'name' => $socio->name,
        'sobrenome' => 'Sócio',
        'email' => $socio->email,
        'telefone' => '(21) 97777-6666',
        'is_admin' => '1',
        'avisos_admin_email' => '0',
        'motivo' => 'sócio fora do plantão',
    ])->assertRedirect();

    expect($socio->fresh()->avisos_admin_email)->toBeFalse()
        ->and($socio->fresh()->is_admin)->toBeTrue();
});

it('a edição do usuário mostra a chave do plantão', function () {
    $this->seed(\Database\Seeders\SubscriptionPlanSeeder::class);
    $operador = User::factory()->create(['is_admin' => true]);
    $socio = User::factory()->create(['is_admin' => true]);

    $this->actingAs($operador)->get(route('app.admin.cliente', ['user' => $socio->id, 'editar' => $socio->id]))
        ->assertOk()
        ->assertSee('E-mails de Aviso do Admin (Plantão)')
        ->assertSee('name="avisos_admin_email"', false);
});
