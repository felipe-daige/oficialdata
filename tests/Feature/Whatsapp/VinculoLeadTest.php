<?php

// tests/Feature/Whatsapp/VinculoLeadTest.php
use App\Models\User;
use App\Support\Whatsapp\ResolvedorContato;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('vincula o lead pelo telefone canônico', function () {
    $lead = User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '(67) 99123-4567',
    ]);

    [$clienteId, $participanteId, $leadId] = ResolvedorContato::porTelefone('67991234567');

    expect($clienteId)->toBeNull();
    expect($participanteId)->toBeNull();
    expect($leadId)->toBe($lead->id);
});

it('não vincula quando dois cadastros têm o mesmo telefone', function () {
    // Vincular ao cadastro errado é pior que não vincular: o atendimento inteiro ficaria
    // pendurado na ficha de outra pessoa, e nada na tela denunciaria a troca.
    User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'telefone' => '67991234567']);
    User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'telefone' => '(67) 99123-4567']);

    [, , $leadId] = ResolvedorContato::porTelefone('67991234567');

    expect($leadId)->toBeNull();
});

it('não vincula funcionário nem conta anonimizada', function () {
    User::factory()->create(['is_admin' => true, 'telefone' => '67991234567']);
    User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_MARKETING, 'telefone' => '11988881111']);
    User::factory()->create([
        'is_admin' => false,
        'perfil' => User::PERFIL_CLIENTE,
        'telefone' => '11977772222',
        'anonimizado_em' => now(),
    ]);

    expect(ResolvedorContato::porTelefone('67991234567')[2])->toBeNull();
    expect(ResolvedorContato::porTelefone('11988881111')[2])->toBeNull();
    expect(ResolvedorContato::porTelefone('11977772222')[2])->toBeNull();
});

it('não confunde sufixo coincidente com o mesmo número', function () {
    // O LIKE pega os 8 últimos dígitos; quem decide é o canônico completo.
    User::factory()->create(['is_admin' => false, 'perfil' => User::PERFIL_CLIENTE, 'telefone' => '1191234567']);

    expect(ResolvedorContato::porTelefone('67991234567')[2])->toBeNull();
});

it('telefone nulo ou curto demais não resolve nada', function () {
    expect(ResolvedorContato::porTelefone(null))->toBe([null, null, null]);
    expect(ResolvedorContato::porTelefone('123'))->toBe([null, null, null]);
});
