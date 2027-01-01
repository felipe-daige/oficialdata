<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Nenhuma origem pode ser chamada pela prévia de CPF; a Receita "fora do ar" prova isso.
    Http::fake(fn () => Http::response([], 503));
});

function payloadConsultaPretendida(array $overrides = []): array
{
    return array_merge([
        'form_versao' => '2',
        'nome' => 'Joana Prado Lima',
        'email' => 'joana.pretendida@escritorio.com.br',
        'telefone' => '67991234567',
        'senha' => 'Xk9382mZqp01',
        'senha_confirmation' => 'Xk9382mZqp01',
        'cpf' => '11144477735',
        'documento' => '11222333000181',
        'perfil_conta' => 'advogado',
        'oab_numero' => '12345',
        'oab_uf' => 'MS',
        'origem_cadastro' => 'instagram',
        'terms_aceitos' => '1',
    ], $overrides);
}

it('guarda o CPF na sessao e mostra a previa sem o documento na URL', function () {
    $this->post('/consultar', ['documento' => '529.982.247-25'])
        ->assertRedirect('/consultar')
        ->assertSessionHas('consulta_pretendida', ['tipo' => 'documento', 'valor' => '52998224725']);

    $this->get('/consultar')
        ->assertOk()
        ->assertSee('***.982.247-**')
        ->assertDontSee('529.982.247-25')
        ->assertDontSee('52998224725')
        ->assertSee('Criar conta e consultar este CPF');

    Http::assertNothingSent();
});

it('recusa documento invalido sem guardar nada', function () {
    $this->post('/consultar', ['documento' => '529.982.247-26'])
        ->assertRedirect('/consulta')
        ->assertSessionMissing('consulta_pretendida');
});

it('sem documento guardado a previa volta para a consulta publica', function () {
    $this->get('/consultar')->assertRedirect('/consulta');
});

it('CNPJ vai para o dossie gratis', function () {
    $this->post('/consultar', ['documento' => '11.222.333/0001-81'])
        ->assertRedirect('/consulta/11222333000181');
});

it('o cadastro abre a consulta com o CPF digitado na home', function () {
    $this->post('/consultar', ['documento' => '52998224725']);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro', payloadConsultaPretendida())
        ->assertOk()
        ->assertJsonPath('redirect', '/app/consultas?documento=52998224725');

    // Vale uma vez: não persegue a pessoa no próximo login.
    expect(session('consulta_pretendida'))->toBeNull();
    expect(session('url.intended'))->toBeNull();
});

it('sem documento pretendido o cadastro segue o destino da persona', function () {
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro', payloadConsultaPretendida())
        ->assertOk()
        ->assertJsonPath('redirect', fn ($r) => ! str_contains((string) $r, 'documento='));
});

it('quem ja tem conta e faz login volta para a consulta do CPF', function () {
    $user = User::factory()->create(['password' => bcrypt('Xk9382mZqp01')]);

    $this->post('/consultar', ['documento' => '52998224725']);

    $this->post('/login', ['email' => $user->email, 'password' => 'Xk9382mZqp01'])
        ->assertRedirect('/app/consultas?documento=52998224725');
});

it('logado vai direto para a consulta', function () {
    $this->actingAs(User::factory()->create());

    $this->post('/consultar', ['documento' => '52998224725'])
        ->assertRedirect('/app/consultas?documento=52998224725');
});

it('matricula com prefixo vira previa de cartorio sem pedir CPF', function () {
    $this->post('/consultar', ['documento' => 'matrícula nº 12.345'])
        ->assertRedirect('/consultar')
        ->assertSessionHas('consulta_pretendida', ['tipo' => 'matricula', 'valor' => '12.345']);

    $this->get('/consultar')
        ->assertOk()
        ->assertSee('Consultar a matrícula 12.345')
        ->assertSee('deposite saldo')
        ->assertDontSee('sem depósito')
        ->assertSee('Criar conta e consultar esta matrícula');

    Http::assertNothingSent();
});

it('o JS pode marcar a matricula sem prefixo e o CNM de 16 digitos e reconhecido', function () {
    $this->post('/consultar', ['documento' => '21916', 'tipo' => 'matricula'])
        ->assertSessionHas('consulta_pretendida', ['tipo' => 'matricula', 'valor' => '21916']);

    $this->post('/consultar', ['documento' => '123456.2.0012345-67'])
        ->assertSessionHas('consulta_pretendida', ['tipo' => 'matricula', 'valor' => '123456.2.0012345-67']);
});

it('nome que comeca com mat nao vira matricula', function () {
    $this->post('/consultar', ['documento' => 'Mateus Silva'])
        ->assertRedirect('/consulta')
        ->assertSessionMissing('consulta_pretendida');
});

it('o cadastro abre a consulta com a matricula digitada', function () {
    $this->post('/consultar', ['documento' => 'mat. 21916']);

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson('/cadastro', payloadConsultaPretendida())
        ->assertOk()
        ->assertJsonPath('redirect', '/app/consultas?matricula=21916');
});

it('a etapa de alvos recebe a matricula para abrir o modal', function () {
    config(['consulta_alvo.publico' => true]);
    $this->actingAs(User::factory()->create());

    $this->get('/app/consultas?matricula=21916')
        ->assertOk()
        ->assertSee('data-matricula-inicial="21916"', false);

    $this->get('/app/consultas?matricula=%3Cscript%3E')
        ->assertOk()
        ->assertSee('data-matricula-inicial=""', false);
});
