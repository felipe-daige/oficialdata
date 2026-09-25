<?php

use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Ficha PJ vazia na etapa 2 de /app/consultas: o botão "Consultar cadastro · Grátis" só marcava a
 * fonte `cadastro` no seletor e, na prática, não fazia nada visível. Agora a ficha busca o
 * cadastro na Receita (mesma origem gratuita da fonte) e grava no alvo, sem lote nem cobrança.
 */
function fichaPublicaDubleCadastroAlvo(array $resposta): void
{
    app()->instance(FichaCadastralPublica::class, new class($resposta) extends FichaCadastralPublica
    {
        public function __construct(private array $resposta) {}

        public function consultar(string $cnpj): array
        {
            return $this->resposta + ['cnpj' => $cnpj, 'consultado_em' => null, 'do_cache' => false];
        }
    });
}

function alvoPjSemCadastro(User $user): Participante
{
    return Participante::create([
        'user_id' => $user->id,
        'cliente_id' => donoTeste($user->id),
        'documento' => '11222333000181',
        'razao_social' => null,
    ]);
}

it('consulta o cadastro na Receita e devolve a ficha preenchida', function () {
    fichaPublicaDubleCadastroAlvo([
        'status' => 'sucesso',
        'dados' => [
            'razao_social' => 'EMPRESA TESTE LTDA',
            'situacao_cadastral' => 'ATIVA',
            'porte' => 'MICRO EMPRESA',
            'endereco' => ['uf' => 'SP', 'municipio' => 'SAO PAULO'],
            'cnaes' => [['codigo' => '6201501', 'descricao' => 'Desenvolvimento de software', 'principal' => true]],
        ],
    ]);

    $user = User::factory()->create();
    $p = alvoPjSemCadastro($user);

    $resposta = $this->actingAs($user)
        ->postJson(route('app.consulta.alvo.cadastro', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertOk()
        ->assertJson(['success' => true]);

    expect($resposta->json('ficha_html'))->toContain('EMPRESA TESTE LTDA')
        ->and($resposta->json('ficha_html'))->not->toContain('data-ficha-consultar-cadastro');

    $p->refresh();
    expect($p->razao_social)->toBe('EMPRESA TESTE LTDA')
        ->and($p->situacao_cadastral)->toBe('ATIVA')
        ->and($p->municipio)->toBe('SAO PAULO');
});

it('Receita fora do ar devolve aviso sem mexer no cadastro', function () {
    fichaPublicaDubleCadastroAlvo(['status' => 'indisponivel', 'dados' => []]);

    $user = User::factory()->create();
    $p = alvoPjSemCadastro($user);

    $this->actingAs($user)
        ->postJson(route('app.consulta.alvo.cadastro', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertOk()
        ->assertJson(['success' => false, 'status' => 'indisponivel']);

    expect($p->fresh()->razao_social)->toBeNull();
});

it('não consulta alvo de outro usuário nem CPF', function () {
    fichaPublicaDubleCadastroAlvo(['status' => 'sucesso', 'dados' => ['razao_social' => 'X']]);

    $dono = User::factory()->create();
    $outro = User::factory()->create();
    $p = alvoPjSemCadastro($dono);

    $this->actingAs($outro)
        ->postJson(route('app.consulta.alvo.cadastro', ['tipo' => 'participante', 'id' => $p->id]))
        ->assertNotFound();

    $pf = Participante::create([
        'user_id' => $dono->id,
        'cliente_id' => donoTeste($dono->id),
        'documento' => '44227304873',
        'razao_social' => 'MARIA',
    ]);

    $this->actingAs($dono)
        ->postJson(route('app.consulta.alvo.cadastro', ['tipo' => 'participante', 'id' => $pf->id]))
        ->assertStatus(422);
});
