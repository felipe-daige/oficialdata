<?php

use App\Models\Alerta;
use App\Models\User;
use App\Services\AlertaCentralService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O auto-resolve do `alertas:recalcular` só pode apagar o que ELE detecta.
 *
 * 🔴 Medido em produção 2026-09-04: o alerta 1030 (monitoramento) estava há quatro dias num
 * vai-e-vem — `auto_resolvido` às 06:00 pelo recálculo diário, `reativado` horas depois por quem
 * de fato o produz. Cada volta escrevia uma transição na auditoria, e o card do usuário aparecia
 * e sumia sozinho.
 *
 * A causa é o passo 4 de `executarRecalculo()`: ele resolve TODO alerta ativo cujo hash não está
 * na lista dos detectores dele, sem olhar categoria. Alerta de outra origem nunca vai estar nessa
 * lista — não porque deixou de ser verdade, mas porque quem o produz nem foi consultado.
 */
it('nao resolve alerta de categoria que o recalculo nao produz', function () {
    $user = User::factory()->create();

    foreach (['monitoramento', 'rede'] as $categoria) {
        Alerta::create([
            'user_id' => $user->id,
            'tipo' => 'teste_'.$categoria,
            'categoria' => $categoria,
            'severidade' => 'media',
            'titulo' => 'Alerta de '.$categoria,
            'descricao' => 'Produzido fora do recálculo.',
            'status' => 'ativo',
            'hash' => hash('sha256', $categoria),
        ]);
    }

    app(AlertaCentralService::class)->recalcular($user->id);

    // Por CATEGORIA, não por contagem total: o recálculo pode legitimamente criar alertas
    // próprios para este usuário, e contar tudo tornaria o teste refém dos detectores.
    foreach (['monitoramento', 'rede'] as $categoria) {
        expect(Alerta::where('user_id', $user->id)->where('categoria', $categoria)->first()->status)
            ->toBe('ativo');
    }
});

it('continua resolvendo o que ele mesmo detecta e nao achou mais', function () {
    $user = User::factory()->create();

    // Categoria que o recálculo produz, com hash que nenhum detector vai devolver: some, como deve.
    Alerta::create([
        'user_id' => $user->id,
        'tipo' => 'fornecedor_irregular',
        'categoria' => 'compliance',
        'severidade' => 'media',
        'titulo' => 'Problema que já não existe',
        'descricao' => 'O detector não acha mais.',
        'status' => 'ativo',
        'hash' => hash('sha256', 'compliance-fantasma'),
    ]);

    app(AlertaCentralService::class)->recalcular($user->id);

    // Pelo hash, não pelo primeiro da conta: o recálculo também cria alertas próprios do usuário.
    expect(Alerta::where('user_id', $user->id)->where('hash', hash('sha256', 'compliance-fantasma'))->first()->status)
        ->toBe('resolvido');
});
