<?php

use App\Models\BemEncontrado;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\GrafoService;
use App\Support\Bem;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Profundidade limita DESCOBRIR gente nova; nunca limita um nó já desenhado a mostrar o que a
 * conta já pagou.
 *
 * O defeito medido (investigação 20, 2026-08-27): LUIS HENRIQUE TOBARU KANASHIRO nasceu no nível 4
 * a partir do QSA de uma empresa do nível 3, o usuário pagou a participação societária, as 8
 * empresas foram gravadas em `bens_encontrados` — e o canvas abriu sem nenhuma delas. O nó existia
 * no quadro, mas nunca entrou na fila da caminhada, então `bensPorDocumento()` nunca foi
 * perguntado por ele. Na tela isso lia como consulta que não devolveu nada.
 */

/** Uma empresa levantada NO NOME de um documento — o elo que a caminhada segue. */
function bemEmpresaNaCadeia(User $user, string $alvo, string $cnpj, string $razaoSocial): void
{
    $participante = Participante::firstOrCreate(
        ['user_id' => $user->id, 'documento' => $alvo],
        ['cliente_id' => donoTeste($user->id), 'razao_social' => 'ALVO '.$alvo],
    );

    BemEncontrado::create([
        'user_id' => $user->id,
        'participante_id' => $participante->id,
        'alvo_tipo' => BemEncontrado::ALVO_PARTICIPANTE,
        'alvo_documento' => $alvo,
        'tipo' => Bem::TIPO_EMPRESA,
        'identificador' => $cnpj,
        'vinculo' => Bem::VINCULO_SOCIO,
        'confianca' => Bem::CONFIANCA_INDICIO,
        'descricao' => $razaoSocial,
        'fonte' => 'participacao_societaria',
        'consultado_em' => now(),
        'detalhes' => ['qualificacao_descricao' => 'Sócio-Administrador'],
    ]);
}

it('mostra o patrimônio do nó que nasceu além da profundidade da caminhada', function () {
    $user = User::factory()->create();

    // Uma cadeia mais longa que `MAX_PROFUNDIDADE`: cada elo é uma empresa levantada no nome do
    // anterior. A caminhada expande do nível 0 ao 3 — o quinto elo é DESENHADO no nível 4 e nunca
    // chega a ser um documento da fila.
    bemEmpresaNaCadeia($user, '08403652178', '19131243000197', 'NIVEL UM LTDA');
    bemEmpresaNaCadeia($user, '19131243000197', '22222222000122', 'NIVEL DOIS LTDA');
    bemEmpresaNaCadeia($user, '22222222000122', '33333333000133', 'NIVEL TRES LTDA');
    bemEmpresaNaCadeia($user, '33333333000133', '44444444000144', 'NIVEL QUATRO LTDA');

    // O que o usuário pagou para saber do nó do nível 4, e que sumia da tela.
    bemEmpresaNaCadeia($user, '44444444000144', '55555555000155', 'SOCIEDADE DO NIVEL QUATRO LTDA');

    // Um elo a mais, para provar que o passe final NÃO reabre a caminhada: ele pendura o que já
    // está no acervo e para aí.
    bemEmpresaNaCadeia($user, '55555555000155', '66666666000166', 'NAO DEVE APARECER LTDA');

    // Profundidade explícita: o teste protege o PASSE FINAL, não o valor de `MAX_PROFUNDIDADE`.
    // Amarrar na constante faria o caso desaparecer no dia em que ela subisse.
    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178', 3);
    $ids = collect($grafo['nos'])->pluck('id')->all();

    expect($ids)->toContain('pj_44444444000144')
        ->and($ids)->toContain('pj_55555555000155')
        ->and($ids)->not->toContain('pj_66666666000166');

    $aresta = collect($grafo['arestas'])
        ->firstWhere('id', 'e_pj_44444444000144__pj_55555555000155__'.Bem::VINCULO_SOCIO);

    expect($aresta)->not->toBeNull()
        ->and($aresta['rotulo'])->toBe('Sócio-Administrador');
});

it('não duplica a linha quando a empresa já chegou pela caminhada', function () {
    $user = User::factory()->create();

    bemEmpresaNaCadeia($user, '08403652178', '19131243000197', 'NIVEL UM LTDA');
    bemEmpresaNaCadeia($user, '19131243000197', '22222222000122', 'NIVEL DOIS LTDA');
    bemEmpresaNaCadeia($user, '22222222000122', '33333333000133', 'NIVEL TRES LTDA');
    bemEmpresaNaCadeia($user, '33333333000133', '44444444000144', 'NIVEL QUATRO LTDA');

    // A mesma sociedade que o nível 1 já desenhou. O passe final a reencontra pelo nó do nível 4:
    // o nó tem de continuar único, e a linha nova é a do outro sócio, não uma segunda cópia.
    bemEmpresaNaCadeia($user, '44444444000144', '19131243000197', 'NIVEL UM LTDA');

    $grafo = app(GrafoService::class)->derivar($user->id, '08403652178', 3);

    expect(collect($grafo['nos'])->where('id', 'pj_19131243000197'))->toHaveCount(1)
        ->and(collect($grafo['arestas'])->pluck('id')->duplicates())->toBeEmpty()
        ->and(collect($grafo['arestas'])->pluck('id'))
        ->toContain('e_pj_44444444000144__pj_19131243000197__'.Bem::VINCULO_SOCIO);
});
