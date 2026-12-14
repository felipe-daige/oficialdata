<?php

use App\Models\Participante;
use App\Models\User;
use App\Support\ParticipanteOrigem;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// A importação saiu com a área fiscal (10/12/2026): a origem segue rotulada pelo campo
// declarado e pelo arquivo guardado no participante, sem link.
it('rotula a origem EFD pelo tipo declarado e o arquivo guardado, sem link', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '12345678901',
        'importacao_efd_id' => 999,
        'origem_tipo' => 'SPED_EFD_CONTRIB',
        'origem_ref' => ['arquivo' => 'sped-contribuicoes.txt'],
    ]);

    expect(ParticipanteOrigem::dados($participante))
        ->toMatchArray([
            'label' => 'EFD PIS/COFINS',
            'hex' => '#7c3aed',
            'arquivo' => 'sped-contribuicoes.txt',
            'url' => null,
        ]);
});

it('só classifica como manual quando o campo declara cadastro manual sem importação', function () {
    $user = User::factory()->create();
    $participante = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id,
        'documento' => '12345678901',
        'origem_tipo' => 'MANUAL',
    ]);

    expect(ParticipanteOrigem::dados($participante))
        ->toMatchArray(['label' => 'Manual', 'url' => null]);
});

it('leva de volta ao quadro o participante guardado numa investigação', function () {
    $participante = new Participante([
        'user_id' => 1,
        'origem_tipo' => 'INVESTIGACAO',
        'origem_ref' => ['investigacao_id' => 7, 'investigacao_nome' => 'Rede da Lucia'],
    ]);

    $origem = ParticipanteOrigem::dados($participante);

    expect($origem['label'])->toBe('Investigação')
        ->and($origem['arquivo'])->toBe('Rede da Lucia')
        ->and($origem['url'])->toBe('/app/investigacao/7');
});

it('não inventa link de investigação quando origem_ref não traz o id', function () {
    $participante = new Participante(['user_id' => 1, 'origem_tipo' => 'INVESTIGACAO', 'origem_ref' => []]);

    expect(ParticipanteOrigem::dados($participante)['url'])->toBeNull();
});
