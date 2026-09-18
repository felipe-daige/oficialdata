<?php

use App\Models\Cliente;
use App\Models\User;
use App\Support\VinculoParticipante;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

it('expõe os três vínculos na ordem em que as telas devem exibir', function () {
    expect(VinculoParticipante::valores())
        ->toBe(['novo_cliente', 'propria', 'cliente']);
});

it('as opções seguem a mesma ordem dos valores, com o padrão em primeiro', function () {
    // Decisão de produto (2026-09-17): em TODA tela que pergunta o vínculo, "Salvar como Cliente"
    // vem primeiro e já marcado. Ordem e padrão moram aqui para nenhuma tela divergir.
    expect(array_column(VinculoParticipante::opcoes(), 'valor'))->toBe(VinculoParticipante::valores())
        ->and(VinculoParticipante::padrao())->toBe('novo_cliente')
        ->and(VinculoParticipante::opcoes()[0]['valor'])->toBe(VinculoParticipante::padrao());
});

it('cada opção tem título e ajuda preenchidos — tela sem texto vira caixa muda', function () {
    $opcoes = VinculoParticipante::opcoes();

    expect($opcoes)->toHaveCount(3);

    foreach ($opcoes as $opcao) {
        expect($opcao['valor'])->toBeIn(VinculoParticipante::valores())
            ->and(trim($opcao['titulo']))->not->toBe('')
            ->and(trim($opcao['ajuda']))->not->toBe('');
    }
});

it('a regra de validação aceita exatamente os três vínculos', function () {
    expect(VinculoParticipante::regraValidacao())
        ->toBe('in:novo_cliente,propria,cliente');
});

it('o dono padrão é a empresa própria do usuário', function () {
    $user = User::factory()->create();

    $empresa = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44373108000600',
        'razao_social' => 'Minha empresa',
        'is_empresa_propria' => true,
    ]);

    expect(VinculoParticipante::donoPadrao($user))->toBe($empresa->id);
});

it('sem empresa própria o dono padrão é nulo, nunca um cliente qualquer', function () {
    $user = User::factory()->create();

    Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '97551165000193',
        'razao_social' => 'Cliente comum',
        'is_empresa_propria' => false,
    ]);

    expect(VinculoParticipante::donoPadrao($user))->toBeNull();
});
