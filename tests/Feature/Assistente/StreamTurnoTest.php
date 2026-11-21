<?php

use App\Models\User;
use App\Services\Assistente\CanalTurno;
use App\Services\Assistente\HistoricoConversa;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

function streamAtor(): User
{
    return User::find(1) ?? User::factory()->create(['id' => 1, 'is_admin' => true]);
}

function streamCorpo($teste, int $conversa, string $turno, string $query = ''): string
{
    return $teste->get("/app/assistente/stream/{$conversa}/{$turno}{$query}")->streamedContent();
}

beforeEach(function () {
    config(['cache.default' => 'array', 'assistente.stream_intervalo_ms' => 1, 'assistente.stream_segundos' => 1]);
    $this->ator = streamAtor();
    $this->conversa = app(HistoricoConversa::class)->abrir($this->ator);
    $this->turno = 'turno-teste';
    $this->canal = new CanalTurno($this->conversa->id, $this->turno);
});

it('recusa o stream de ator que nao e o do piloto', function () {
    $outro = User::factory()->create();
    $this->actingAs($outro)->get("/app/assistente/stream/{$this->conversa->id}/{$this->turno}")->assertForbidden();
});

it('recusa o stream de conversa alheia mesmo para o ator do piloto', function () {
    $alheia = \App\Models\AssistenteConversa::create(['user_id' => $this->ator->id, 'ator_id' => User::factory()->create()->id, 'nonce' => 'x']);
    $this->actingAs($this->ator)->get("/app/assistente/stream/{$alheia->id}/{$this->turno}")->assertForbidden();
});

it('retoma do offset sem repetir texto', function () {
    $this->canal->anexarTexto('ola ');
    $this->canal->anexarTexto('mundo');
    $this->canal->encerrar(['mensagem' => 'fechou', 'resultados' => []]);
    $this->actingAs($this->ator);

    $corpo = streamCorpo($this, $this->conversa->id, $this->turno, '?offset=4');

    expect($corpo)->toContain('mundo')->not->toContain('ola');
    expect($corpo)->toContain('"offset":9');
});

it('fecha de imediato com fim quando o turno ja esta encerrado', function () {
    $this->canal->registrarEtapa(['ferramenta' => 'buscar_processos', 'status' => 'ok']);
    $this->canal->encerrar(['mensagem' => 'pronto', 'resultados' => [['ferramenta' => 'abrir_tela', 'resultado' => ['url' => '/app/x']]], 'incompleta' => true]);
    $this->actingAs($this->ator);

    $t0 = microtime(true);
    $corpo = streamCorpo($this, $this->conversa->id, $this->turno);

    expect(microtime(true) - $t0)->toBeLessThan(0.5);
    expect($corpo)->toContain('event: etapa')->toContain('"chave":"buscar_processos"')->toContain('"estado":"ok"')
        ->toContain('event: fim')->toContain('"incompleta":true')->toContain('/app/x')->toContain('pronto');
});

it('emite erro quando o turno falhou', function () {
    $this->canal->falhar('O assistente nao concluiu o turno.');
    $this->actingAs($this->ator);

    $corpo = streamCorpo($this, $this->conversa->id, $this->turno);

    expect($corpo)->toContain('event: erro')->toContain('nao concluiu')->not->toContain('event: fim');
});

it('encerra no teto de segundos quando o turno nunca termina', function () {
    $this->canal->anexarTexto('parcial');
    $this->actingAs($this->ator);

    $corpo = streamCorpo($this, $this->conversa->id, $this->turno);

    expect($corpo)->toContain('parcial')->not->toContain('event: fim')->not->toContain('event: erro');
});

it('abre a tela retomando a conversa aberta e mostrando as mensagens', function () {
    $h = app(HistoricoConversa::class);
    $h->registrarUsuario($this->conversa, 'qual meu acervo?');
    $h->registrarAssistente($this->conversa, 'voce tem 3 processos', [['ferramenta' => 'contexto_conta', 'resultado' => ['processos' => 3]]]);

    $r = $this->actingAs($this->ator)->get('/app/assistente', ['X-Requested-With' => 'XMLHttpRequest']);

    $r->assertOk()->assertSee('qual meu acervo?', false)->assertSee('voce tem 3 processos', false)
        ->assertSee('data-conversa-id="'.$this->conversa->id.'"', false);
    expect($this->conversa->fresh()->encerrada_em)->toBeNull();
    expect(\App\Models\AssistenteConversa::doAtor($this->ator->id)->count())->toBe(1);
});

it('nao deixa o historico fechar a tag script da tela', function () {
    app(HistoricoConversa::class)->registrarUsuario($this->conversa, '</script><b>x</b>');

    $r = $this->actingAs($this->ator)->get('/app/assistente', ['X-Requested-With' => 'XMLHttpRequest']);

    $r->assertDontSee('</script><b>', false);
});

it('escreve um batimento a cada volta para o PHP perceber o cliente que saiu', function () {
    $this->canal->anexarTexto('parcial');
    $this->actingAs($this->ator);

    $corpo = streamCorpo($this, $this->conversa->id, $this->turno);

    expect(substr_count($corpo, ': hb'))->toBeGreaterThan(1);
});
