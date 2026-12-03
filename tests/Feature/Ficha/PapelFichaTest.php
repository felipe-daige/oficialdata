<?php

use App\Models\FichaPedido;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Hash;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/* APP_PAPEL=ficha: a instalação independente da Ficha (docs/produtos/ficha-do-imovel.md). */

beforeEach(function () {
    config(['app.ficha_compra' => true, 'app.papel' => 'ficha', 'services.asaas.webhook_token' => str_repeat('t', 40)]);
    $this->h = 'https://fichadoimovel.com.br';
});

function papelConta(array $s = []): User
{
    return User::factory()->create($s + ['origem_cadastro' => 'ficha', 'password' => Hash::make('segredo123')]);
}

it('no papel ficha só o endereço da Ficha responde, e só os caminhos dela', function () {
    $this->get($this->h.'/')->assertOk();
    foreach (['/login', '/app/dashboard', '/v1/token', '/api/health/x'] as $caminho) {
        $this->get($this->h.$caminho)->assertNotFound();
    }
    foreach (['https://oficialdata.com.br/', 'https://oficialdata.com.br/login', 'http://localhost/precos'] as $fora) {
        $this->get($fora)->assertNotFound();
    }
    $this->get('http://localhost/up')->assertOk();
});

it('o aviso do Asaas entra pelo endereço da Ficha só no papel ficha', function () {
    $this->postJson($this->h.'/api/asaas/webhook')->assertStatus(401);
    config(['app.papel' => 'oficialdata']);
    $this->postJson($this->h.'/api/asaas/webhook')->assertNotFound();
});

it('no papel oficialdata nada muda: o site abre e admin não entra na Ficha', function () {
    config(['app.papel' => 'oficialdata']);
    $this->get('https://oficialdata.com.br/login')->assertOk();
    papelConta(['email' => 'chefe@exemplo.com', 'is_admin' => true]);
    $this->post($this->h.'/entrar', ['email' => 'chefe@exemplo.com', 'password' => 'segredo123'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('no papel ficha o admin entra e vê os pedidos de todos; o cliente não vê essa página', function () {
    $cliente = papelConta(['name' => 'Ana', 'email' => 'ana@exemplo.com']);
    $admin = papelConta(['email' => 'chefe@exemplo.com', 'is_admin' => true]);
    FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $cliente->id, 'autor_user_id' => $cliente->id,
        'status' => FichaPedido::ATENCAO, 'motivo_atencao' => 'O relatório falhou.', 'valor' => 173.10,
        'dados' => ['imovel' => ['matricula' => '777', 'municipio' => 'Campinas', 'uf' => 'SP']]]);

    $this->get($this->h.'/conta/admin/pedidos')->assertRedirect($this->h.'/entrar');
    $this->actingAs($cliente)->get($this->h.'/conta/admin/pedidos')->assertNotFound();
    $this->get($this->h.'/conta/pedidos')->assertDontSee('/conta/admin/pedidos', false);
    auth()->logout();

    $this->post($this->h.'/entrar', ['email' => 'chefe@exemplo.com', 'password' => 'segredo123'])->assertRedirect($this->h.'/conta/pedidos');
    $this->assertAuthenticatedAs($admin);
    $this->get($this->h.'/conta/pedidos')->assertSee('href="'.$this->h.'/conta/admin/pedidos"', false);
    $r = $this->get($this->h.'/conta/admin/pedidos')->assertOk()->assertSee('Matrícula 777')->assertSee('ana@exemplo.com')->assertSee('O relatório falhou.');
    expect($r->getContent())->not->toContain('—');

    config(['app.papel' => 'oficialdata']);
    $this->get($this->h.'/conta/admin/pedidos')->assertRedirect($this->h.'/entrar');
});

it('a agenda do papel ficha é exatamente a lista dela', function () {
    $agenda = function (string $papel) {
        $_ENV['APP_PAPEL'] = $_SERVER['APP_PAPEL'] = $papel;
        $app = require base_path('bootstrap/app.php');
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $lista = collect($app->make(Schedule::class)->events())
            ->map(fn ($e) => trim((string) preg_replace("/^.*artisan'?\s*/", '', (string) $e->command)))->sort()->values()->all();
        unset($_ENV['APP_PAPEL'], $_SERVER['APP_PAPEL']);
        // O 2º app vira o global ao subir: devolve o do teste.
        Illuminate\Container\Container::setInstance($this->app);
        Illuminate\Support\Facades\Facade::setFacadeApplication($this->app);

        return $lista;
    };

    expect($agenda('ficha'))->toBe(['asaas:conciliar-assinaturas', 'assinatura:conceder-saldo', 'assinatura:encerrar-canceladas',
        'ficha:apagar-dados-vencidos', 'ficha:conferir-pedidos', 'saude:batimento-scheduler', 'trial:expirar-saldo'])
        ->and(count($agenda('oficialdata')))->toBeGreaterThan(60);
});
