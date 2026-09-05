<?php

use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Escada de aviso de certidão em `/app/perfil/configuracoes`.
 *
 * A coluna guarda as FAIXAS (CSV), não o nome do preset: trocar os dois selects por chips de faixa
 * avulsa um dia é mudança de view + relaxar a validação, sem migration nem traduzir enum em prod.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
});

it('a tela oferece as escadas do config e marca a do usuario', function () {
    $this->user->update(['alertas_certidao_antecedencia' => '7,1', 'alertas_certidao_pos_vencimento' => '']);

    $html = $this->actingAs($this->user)->get('/app/perfil/configuracoes')->assertOk()->getContent();

    expect($html)->toContain('data-campo="alertas_certidao_antecedencia"')
        ->toContain('data-campo="alertas_certidao_pos_vencimento"')
        ->toContain('7 e 1 dia antes')
        ->toContain('Não lembrar depois de vencida')
        ->toContain('value="7,1" selected');
});

it('grava a escada escolhida', function () {
    $this->actingAs($this->user)
        ->patchJson('/app/configuracoes/notificacoes', ['campo' => 'alertas_certidao_antecedencia', 'valor' => '30,15,7,1'])
        ->assertOk()->assertJson(['success' => true]);

    expect($this->user->fresh()->faixasCertidaoAntes())->toBe([30, 15, 7, 1]);
});

it('aceita a string VAZIA — e o "nao lembrar depois" e uma escolha, nao um campo faltando', function () {
    $this->actingAs($this->user)
        ->patchJson('/app/configuracoes/notificacoes', ['campo' => 'alertas_certidao_pos_vencimento', 'valor' => ''])
        ->assertOk()->assertJson(['success' => true]);

    $fresh = $this->user->fresh();
    expect($fresh->alertas_certidao_pos_vencimento)->toBe('')
        ->and($fresh->faixasCertidaoPosVencimento())->toBe([]);
});

it('recusa escada fora do catalogo', function () {
    $this->actingAs($this->user)
        ->patchJson('/app/configuracoes/notificacoes', ['campo' => 'alertas_certidao_antecedencia', 'valor' => '90,60'])
        ->assertStatus(422);

    expect($this->user->fresh()->alertas_certidao_antecedencia)->toBeNull();
});

it('nao permite pedir lembrete alem do piso do produto', function () {
    $teto = (int) config('certidoes.alerta_vencida_ate_dias');

    foreach (array_keys((array) config('certidoes.alerta_escadas_pos')) as $escada) {
        foreach (array_filter(explode(',', (string) $escada)) as $faixa) {
            expect((int) $faixa)->toBeLessThanOrEqual($teto, "escada {$escada} pede lembrete alem do piso");
        }
    }
});

it('o vazio so vale onde a escada vazia existe — nao vira brecha nos outros enums', function () {
    $this->actingAs($this->user)
        ->patchJson('/app/configuracoes/notificacoes', ['campo' => 'resumo_frequencia', 'valor' => ''])
        ->assertStatus(422);

    expect($this->user->fresh()->resumo_frequencia)->toBe('semanal');
});
