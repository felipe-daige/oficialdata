<?php

use App\Models\DjenComunicacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\User;
use App\Services\Djen\ProgressoOab;
use App\Services\Djen\VarreduraOab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Cartão de espera do monitoramento por OAB (`<x-progresso-card>`): o servidor entrega o conteúdo
 * no formato do `ProgressoCard.atualizar()`, com números REAIS — publicações gravadas contra o total
 * do DJEN, tribunais feitos contra os marcados. Barra fingida é o que o padrão proíbe.
 */
beforeEach(function () {
    config()->set('monitoramento_oab.publico', false);
    Cache::flush();
    config()->set('djen.pausa_ms', 0);
    // Plano pago: no Gratuito a OAB é só de alertas e não busca carteira (2026-10-08).
    $this->admin = tap(usuarioNoPlano('essencial'), fn ($u) => $u->forceFill(['is_admin' => true])->save());
    $this->oab = OabMonitorada::create(['user_id' => $this->admin->id, 'numero' => '9223', 'uf' => 'MS', 'estados' => ['MS']]);
});

function comunicacoesDe(OabMonitorada $oab, int $n): void
{
    for ($i = 1; $i <= $n; $i++) {
        DjenComunicacao::create(['oab_monitorada_id' => $oab->id, 'djen_id' => $i, 'data_disponibilizacao' => '2026-09-01', 'status' => 'P']);
    }
}

it('fase 1: publicações gravadas contra o total do DJEN', function () {
    comunicacoesDe($this->oab, 12);
    app(ProgressoOab::class)->historicoTotal($this->oab, 269);

    $p = app(ProgressoOab::class)->estado($this->oab->fresh());

    expect($p['concluido'])->toBeFalse()
        ->and($p['cartao']['estado'])->toBe('Em andamento')
        ->and($p['cartao']['contador'])->toMatchArray(['feitos' => 12, 'total' => 269, 'unidade' => 'publicações'])
        ->and($p['cartao']['frase'])->toContain('DJEN')
        ->and($p['cartao']['fracao'])->toBeGreaterThan(0)->toBeLessThan(0.5);
});

it('fase 1 sem o total ainda: barra indeterminada, nunca inventada', function () {
    $p = app(ProgressoOab::class)->estado($this->oab);

    expect($p['cartao']['fracao'])->toBeNull()->and($p['cartao']['contador'])->toBeNull();
});

it('fase 2: tribunais feitos contra os marcados, com o que está rodando e os chips', function () {
    $this->oab->update(['backfill_concluido_em' => now()]);
    $prog = app(ProgressoOab::class);
    $prog->carteiraInicio($this->oab, [['sigla' => 'TJSP-1', 'nome' => 'TJSP 1º grau'], ['sigla' => 'TJSP-2', 'nome' => 'TJSP 2º grau']]);
    $prog->carteiraFonte($this->oab, 1, 'TJSP 2º grau');

    $c = $prog->estado($this->oab->fresh())['cartao'];

    expect($c['contador'])->toMatchArray(['feitos' => 1, 'total' => 2, 'unidade' => 'tribunais'])
        ->and($c['frase'])->toContain('TJSP 2º grau')
        ->and(array_column($c['unidades'], 'sigla'))->toBe(['TJSP-1', 'TJSP-2'])
        ->and($c['fracao'])->toBe(0.75);
});

it('concluído: tarja de desfecho e o achado em processos', function () {
    $this->oab->update(['backfill_concluido_em' => now(), 'carteira_buscada_em' => now()]);
    $p = Processo::create(['user_id' => $this->admin->id, 'numero_cnj' => '08000000020258120001', 'numero_formatado' => '0800000-00.2025.8.12.0001', 'tribunal' => '8.12', 'monitorado' => false]);
    $this->oab->vincular($p->id, 'djen');

    $r = app(ProgressoOab::class)->estado($this->oab->fresh());

    expect($r['concluido'])->toBeTrue()
        ->and($r['cartao']['estado'])->toBe('Concluído')
        ->and($r['cartao']['achados'])->toBe('1 processo encontrado');
});

it('o primeiro passo do histórico grava o total do DJEN', function () {
    $itens = array_map(fn ($i) => ['id' => $i, 'data_disponibilizacao' => '2026-09-01', 'siglaTribunal' => 'TJMS',
        'tipoComunicacao' => 'Intimação', 'numero_processo' => '0800000002025812'.sprintf('%04d', $i), 'status' => 'P'], range(1, 50));
    Http::fake(['comunicaapi.pje.jus.br/*' => Http::response(['count' => 120, 'items' => $itens])]);

    app(VarreduraOab::class)->passo($this->oab, null, maxPaginas: 1);

    expect(app(ProgressoOab::class)->estado($this->oab->fresh())['cartao']['contador']['total'])->toBe(120);
});

it('salvar estados põe a carteira em andamento na hora — o cartão não espera o job começar', function () {
    Bus::fake();
    $this->oab->update(['backfill_concluido_em' => now(), 'carteira_buscada_em' => now()]);

    $this->actingAs($this->admin)->patchJson("/app/oab/{$this->oab->id}/estados", ['estados' => ['MS', 'SP']])->assertOk();

    expect(app(ProgressoOab::class)->estado($this->oab->fresh())['concluido'])->toBeFalse();
});

it('a rota de progresso responde ao dono admin, 404 para OAB alheia, 403 fora da janela', function () {
    $this->actingAs($this->admin)->getJson("/app/oab/{$this->oab->id}/progresso")
        ->assertOk()->assertJsonStructure(['concluido', 'cartao' => ['estado', 'frase']]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))->getJson("/app/oab/{$this->oab->id}/progresso")->assertNotFound();
    $this->actingAs(User::factory()->create())->getJson("/app/oab/{$this->oab->id}/progresso")->assertForbidden();
});

it('a tela mostra o cartão só para a OAB que ainda está trabalhando', function () {
    $pronta = OabMonitorada::create(['user_id' => $this->admin->id, 'numero' => '1', 'uf' => 'SP',
        'backfill_concluido_em' => now(), 'carteira_buscada_em' => now()]);

    $html = $this->actingAs($this->admin)->get('/app/oab', ['X-Requested-With' => 'XMLHttpRequest'])->getContent();

    expect($html)->toContain('data-oab-progresso="'.$this->oab->id.'"')
        ->not->toContain('data-oab-progresso="'.$pronta->id.'"')
        ->toContain('id="oab-'.$this->oab->id.'-card"');
});
