<?php

use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\ProgressoVarredura;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * A primeira consulta ao tribunal FALHOU e o usuário dá F5: o desfecho não pode sumir. Antes só o
 * polling ao vivo mostrava "o tribunal não respondeu"; recarregada, a tela ficava muda — parecia
 * que nada tinha acontecido (processo 12159, 2026-09-30).
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    donoTeste($this->user->id);
    $this->p = Processo::create(['user_id' => $this->user->id, 'numero_cnj' => '14201709020268120000',
        'numero_formatado' => '1420170-90.2026.8.12.0000', 'tribunal' => '8.12', 'monitorado' => true,
        'ultima_verificacao_em' => now(), 'cliente_id' => \App\Models\Cliente::where('user_id', $this->user->id)->value('id')]);
    ProcessoMovimentacao::create(['processo_id' => $this->p->id, 'data' => now()->subDay(), 'texto' => 'Intimação publicada no DJEN',
        'rotulo' => 'djen', 'historica' => true, 'hash' => sha1('djen'), 'tier' => ProcessoMovimentacao::TIER_CRITICO]);
});

it('depois do F5, a falha da primeira consulta continua na tela', function () {
    app(ProgressoVarredura::class)->falhar([$this->p], 'O tribunal não respondeu a esta consulta.');

    $this->actingAs($this->user)->get('/app/processos/'.$this->p->id, ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->assertSee('data-progresso-card', false)->assertSee('data-ids="'.$this->p->id.'"', false);
});

it('com histórico do tribunal já coletado, uma falha posterior não abre cartão de espera', function () {
    ProcessoMovimentacao::create(['processo_id' => $this->p->id, 'data' => now()->subDays(2), 'texto' => 'Conclusos',
        'hash' => sha1('trib'), 'tier' => ProcessoMovimentacao::TIER_RUIDO]);
    app(ProgressoVarredura::class)->falhar([$this->p], 'O tribunal não respondeu a esta consulta.');

    $html = $this->actingAs($this->user)->get('/app/processos/'.$this->p->id, ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->not->toContain('data-ids="'.$this->p->id.'"');
});
