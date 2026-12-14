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

    $this->get($this->h.'/app/admin/pedidos')->assertRedirect($this->h.'/entrar');
    $this->actingAs($cliente)->get($this->h.'/app/admin/pedidos')->assertNotFound();
    $this->get($this->h.'/app/relatorios')->assertDontSee('/app/admin', false);
    auth()->logout();

    $this->post($this->h.'/entrar', ['email' => 'chefe@exemplo.com', 'password' => 'segredo123'])->assertRedirect($this->h.'/app/relatorios');
    $this->assertAuthenticatedAs($admin);
    $this->get($this->h.'/app/relatorios')->assertSee('href="'.$this->h.'/app/admin"', false);
    $r = $this->get($this->h.'/app/admin/pedidos')->assertOk()->assertSee('Matrícula 777')->assertSee('ana@exemplo.com')->assertSee('O relatório falhou.');
    expect($r->getContent())->not->toContain('—');

    config(['app.papel' => 'oficialdata']);
    $this->get($this->h.'/app/admin/pedidos')->assertNotFound();
});

it('a agenda do papel ficha é exatamente a lista dela', function () {
    $agenda = function (string $papel) {
        $_ENV['APP_PAPEL'] = $_SERVER['APP_PAPEL'] = $papel;
        $app = require base_path('bootstrap/app.php');
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $eventos = collect($app->make(Schedule::class)->events());
        $resumo = $eventos->first(fn ($e) => str_ends_with((string) $e->command, ' ficha:resumo-admin'));
        if ($papel === 'ficha') {
            expect($resumo?->expression)->toBe('0 8 * * *')->and($resumo?->timezone)->toBe('America/Sao_Paulo');
        } else {
            expect($resumo)->toBeNull();
        }
        $lista = $eventos
            ->map(fn ($e) => trim((string) preg_replace("/^.*artisan'?\s*/", '', (string) $e->command)))->sort()->values()->all();
        unset($_ENV['APP_PAPEL'], $_SERVER['APP_PAPEL']);
        // O 2º app vira o global ao subir: devolve o do teste.
        Illuminate\Container\Container::setInstance($this->app);
        Illuminate\Support\Facades\Facade::setFacadeApplication($this->app);

        return $lista;
    };

    expect($agenda('ficha'))->toBe(['asaas:conciliar-assinaturas', 'assinatura:conceder-saldo', 'assinatura:encerrar-canceladas',
        'ficha:apagar-dados-vencidos', 'ficha:conferir-pedidos', 'ficha:resumo-admin', 'saude:batimento-scheduler', 'trial:expirar-saldo'])
        ->and(count($agenda('oficialdata')))->toBeGreaterThan(60);
});

it('o perfil altera apenas o nome da pessoa autenticada e mostra saldo mesmo zerado', function () {
    $url = $this->h.'/app/perfil';
    $u = papelConta(['name' => 'Ana', 'sobrenome' => 'Melo', 'credits' => 0, 'credito_campanha_restante' => 0]);
    $outro = papelConta(['name' => 'Pedro']);
    $this->get($url)->assertRedirect($this->h.'/entrar');
    $this->post($url, ['nome' => 'Outro'])->assertRedirect($this->h.'/entrar');
    $this->actingAs($u)->get($url)->assertOk()->assertSee('Meu perfil')->assertSee($u->email)
        ->assertSeeInOrder(['Saldo da conta', 'R$ 0,00', 'Meu perfil,', 'Sem assinatura'])->assertSee('Trocar senha');
    $this->from($url)->post($url, ['nome' => ' '])->assertSessionHasErrors('nome');
    $this->post($url, ['nome' => 'Marina', 'sobrenome' => 'Costa', 'user_id' => $outro->id, 'email' => $outro->email, 'credits' => 400, 'is_admin' => true])
        ->assertRedirect($url)->assertSessionHas('status');
    expect($u->fresh()->only(['name', 'sobrenome', 'email']))->toBe(['name' => 'Marina', 'sobrenome' => 'Costa', 'email' => $u->email])
        ->and((float) $u->fresh()->credits)->toBe(0.0)->and((bool) $u->fresh()->is_admin)->toBeFalse()
        ->and($outro->fresh()->name)->toBe('Pedro');
    $this->post($url, ['nome' => 'Marina', 'sobrenome' => null])->assertRedirect($url);
    expect($u->fresh()->sobrenome)->toBe('');
});

it('o admin filtra por número, matrícula e situação e pagina os resultados', function () {
    $u = papelConta(['is_admin' => true]);
    $url = $this->h.'/app/admin/pedidos';
    foreach (range(1, 27) as $n) {
        $pedido = FichaPedido::create(['token' => Illuminate\Support\Str::random(40), 'produto' => 'posso-comprar', 'user_id' => $u->id,
            'status' => $n === 27 ? FichaPedido::ATENCAO : FichaPedido::PRONTO, 'valor' => 99,
            'dados' => ['imovel' => ['matricula' => $n === 27 ? '099' : 'L-07', 'municipio' => 'Campinas', 'uf' => 'SP']]]);
    }
    $this->actingAs($u)->get($url.'?busca='.$pedido->id)->assertOk()->assertViewHas('pedidos', fn ($p) => $p->total() === 1 && $p->first()->is($pedido));
    $this->get($url.'?busca=099&situacao=atencao')->assertOk()->assertSee('Matrícula 099')->assertDontSee('Matrícula L-07');
    $this->get($url.'?busca=099&situacao=pronto')->assertOk()->assertSee('Nenhum pedido encontrado');
    $this->get($url.'?busca=L-07&situacao=pronto&page=2')->assertOk()->assertSee('Página 2 de 2')
        ->assertViewHas('pedidos', fn ($p) => $p->total() === 26 && $p->count() === 1 && str_contains($p->previousPageUrl(), 'busca=L-07&situacao=pronto'));
});
