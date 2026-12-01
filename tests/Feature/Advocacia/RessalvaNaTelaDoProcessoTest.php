<?php

use App\Models\Processo;
use App\Models\User;

// Este arquivo grava no banco (usuário, processo, pedido de certidão) e não tinha transação: a
// linha sobrevivia ao teste e aparecia nos testes seguintes da mesma rodada.
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * A ressalva de leitura da fonte na TELA DO PROCESSO (`/app/processos/{id}`).
 *
 * 🔴 Existe porque esta tela ficou de fora quando a ressalva foi ligada. Ela já saía na vitrine
 * (antes da compra), no resultado da consulta e no e-mail de entrega — mas o processo persistido é
 * onde o cliente volta depois, e lá o KPI "Valor da ação" saía "—" com cara de defeito nosso.
 * O TJDFT não publica esse dado em canal nenhum (medido em 4 frentes, 2026-09-19).
 *
 * Achado pelo usuário em produção, no processo 11265.
 */
it('a tela do processo declara o que a ORIGEM não publica', function () {
    $user = User::factory()->create();

    $processo = Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => '07105561720258070020',
        'numero_formatado' => '0710556-17.2025.8.07.0020',
        'tribunal' => '8.07',
        'grau' => 1,
        'fonte_chave' => 'tjdft_pje_primeiro_grau',
        'classe' => 'CUMPRIMENTO DE SENTENÇA',
        // O caso real: sem valor da causa, porque a origem não o publica.
        'valor_acao' => null,
    ]);

    $html = $this->actingAs($user)->get('/app/processos/'.$processo->id)->assertOk()->getContent();

    // A frase é a MESMA do chip da vitrine (`especificidades[].leitura`): um lugar só para editar.
    expect($html)->toContain('Sem valor da causa: o TJDFT não publica esse dado em nenhum canal.')
        // E o grau: "nada consta" num acervo não afirma ausência no tribunal inteiro.
        ->and($html)->toContain('Só a 1ª instância');
});

it('fonte sem ressalva não ganha bloco vazio na tela', function () {
    $user = User::factory()->create();

    $processo = Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => '10000000120258260100',
        'numero_formatado' => '1000000-01.2025.8.26.0100',
        'tribunal' => '8.26',
        'grau' => 1,
        // O e-SAJ publica valor e cobre o que promete: nada a ressalvar.
        'fonte_chave' => 'tjsp_esaj_primeiro_grau',
    ]);

    $html = $this->actingAs($user)->get('/app/processos/'.$processo->id)->assertOk()->getContent();

    expect($html)->not->toContain('Sem valor da causa');
});
