<?php

use App\Models\FonteSaudeEvento;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Saude\FonteSaudeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    $this->admin = User::factory()->create(['is_admin' => true]);

    $this->integracao = IntegracaoStatus::create([
        'chave' => 'cnd_federal',
        'nome' => 'CND Federal',
        'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'ordem' => 1,
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO,
    ]);
});

function falhaOrigem(int $codigo = 600): RespostaProvider
{
    return new RespostaProvider('retry', $codigo, [], 'instável', billable: false);
}

it('renderiza o console com procedência, evidência e trilha', function () {
    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaOrigem(615), $cnpj);
    }

    $resp = $this->actingAs($this->admin)->get('/app/admin/fontes');

    $resp->assertOk()
        ->assertSee('Indisponível no momento')
        ->assertSee('Controle automático')
        ->assertSee('Por quê:', false)
        ->assertSee('Limiares desta fonte')
        ->assertSee('Trilha (7 dias)');
});

it('mostra falha faturada como não-votante na trilha', function () {
    app(FonteSaudeService::class)->registrar(
        'cnd_federal',
        new RespostaProvider('erro_participante', 608, [], null, billable: true),
        '11111111000191',
    );

    // Falha faturada não vira evento de voto — a origem respondeu, não é problema de saúde.
    expect(FonteSaudeEvento::falhas()->count())->toBe(0);
});

it('grava a trilha de falhas com código, faturamento e alvo mascarado', function () {
    app(FonteSaudeService::class)->registrar('cnd_federal', falhaOrigem(605), '11222333000181');

    $evento = FonteSaudeEvento::falhas()->first();

    expect($evento->codigo)->toBe(605)
        ->and($evento->billable)->toBeFalse()
        ->and($evento->alvo_mascarado)->toBe('112•••81');
});

it('máscara distingue alvos diferentes — sufixo de CNPJ sozinho não distingue', function () {
    $saude = app(FonteSaudeService::class);

    // Três empresas distintas com o mesmo sufixo `0001-91`: mascarar só o fim mostraria três
    // linhas idênticas e o operador leria como spam do mesmo alvo (o oposto do que abriu o breaker).
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaOrigem(), $cnpj);
    }

    $mascaras = FonteSaudeEvento::falhas()->pluck('alvo_mascarado')->unique();

    expect($mascaras)->toHaveCount(3);
});

it('grava transição quando o breaker muda o status', function () {
    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaOrigem(), $cnpj);
    }

    $t = FonteSaudeEvento::transicoes()->first();

    expect($t->status_de)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and($t->status_para)->toBe(IntegracaoStatus::STATUS_FORA)
        ->and($t->motivo)->toContain('alvos distintos');
});

it('admin fixa a fonte e o breaker para de escrever', function () {
    $this->actingAs($this->admin)->put("/app/admin/integracoes/{$this->integracao->id}", [
        'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'fixar_minutos' => 60,
    ])->assertRedirect();

    $saude = app(FonteSaudeService::class);
    foreach (['11111111000191', '22222222000191', '33333333000191'] as $cnpj) {
        $saude->registrar('cnd_federal', falhaOrigem(), $cnpj);
    }

    expect($this->integracao->fresh()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('devolver ao automático solta o pin, reabre e zera os votos', function () {
    $saude = app(FonteSaudeService::class);

    // Dois votos acumulados: faltava um para fechar.
    $saude->registrar('cnd_federal', falhaOrigem(), '11111111000191');
    $saude->registrar('cnd_federal', falhaOrigem(), '22222222000191');

    $this->integracao->update([
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL,
        'fixado_ate' => now()->addHour(),
    ]);

    $this->actingAs($this->admin)
        ->post("/app/admin/integracoes/{$this->integracao->id}/automatizar")
        ->assertRedirect();

    $fresco = $this->integracao->fresh();
    expect($fresco->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL)
        ->and($fresco->origem)->toBe(IntegracaoStatus::ORIGEM_AUTO)
        ->and($fresco->fixado_ate)->toBeNull();

    // Votos zerados: um único alvo novo não pode fechar de novo com evidência velha.
    $saude->registrar('cnd_federal', falhaOrigem(), '33333333000191');
    expect($this->integracao->fresh()->status)->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('limiar por fonte sobrepõe o global', function () {
    $this->actingAs($this->admin)->put("/app/admin/integracoes/{$this->integracao->id}/limiares", [
        'alvos_para_fora' => 2,
    ])->assertRedirect();

    expect($this->integracao->fresh()->limiares)->toBe(['alvos_para_fora' => 2]);

    $saude = app(FonteSaudeService::class);
    // Com o global (3) isto não fecharia; com o override (2), fecha.
    $saude->registrar('cnd_federal', falhaOrigem(), '11111111000191');
    $saude->registrar('cnd_federal', falhaOrigem(), '22222222000191');

    expect($this->integracao->fresh()->status)->toBe(IntegracaoStatus::STATUS_FORA);
});

it('limiar vazio volta ao global', function () {
    $this->integracao->update(['limiares' => ['alvos_para_fora' => 2]]);

    $this->actingAs($this->admin)->put("/app/admin/integracoes/{$this->integracao->id}/limiares", [
        'alvos_para_fora' => null,
    ])->assertRedirect();

    expect($this->integracao->fresh()->limiares)->toBeNull();
});

it('limiar de outra fonte não vaza para esta', function () {
    IntegracaoStatus::create([
        'chave' => 'cndt', 'nome' => 'CNDT', 'grupo' => IntegracaoStatus::GRUPO_CONSULTAS,
        'ordem' => 2, 'status' => IntegracaoStatus::STATUS_OPERACIONAL,
        'origem' => IntegracaoStatus::ORIGEM_AUTO, 'limiares' => ['alvos_para_fora' => 2],
    ]);

    $saude = app(FonteSaudeService::class);
    $saude->registrar('cnd_federal', falhaOrigem(), '11111111000191');
    $saude->registrar('cnd_federal', falhaOrigem(), '22222222000191');

    // cnd_federal continua no global (3): 2 alvos não bastam.
    expect($this->integracao->fresh()->status)->not->toBe(IntegracaoStatus::STATUS_FORA);
});

it('edição manual registra transição na trilha', function () {
    $this->actingAs($this->admin)->put("/app/admin/integracoes/{$this->integracao->id}", [
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
    ])->assertRedirect();

    $t = FonteSaudeEvento::transicoes()->first();
    expect($t->status_para)->toBe(IntegracaoStatus::STATUS_MANUTENCAO)
        ->and($t->motivo)->toContain('admin');
});

it('não-admin não acessa o console', function () {
    $comum = User::factory()->create(['is_admin' => false]);

    $this->actingAs($comum)->get('/app/admin/fontes')->assertForbidden();
    $this->actingAs($comum)
        ->post("/app/admin/integracoes/{$this->integracao->id}/automatizar")
        ->assertForbidden();
    $this->actingAs($comum)
        ->put("/app/admin/integracoes/{$this->integracao->id}/limiares", ['alvos_para_fora' => 1])
        ->assertForbidden();
});

it('usa rótulo suave também no seletor do admin', function () {
    $resp = $this->actingAs($this->admin)->get('/app/admin/fontes');

    $resp->assertOk()->assertDontSee('>Degradado<', false)->assertDontSee('>Fora<', false);
});

it('só acusa "sem medição de saúde" em fonte que roda — card sem classe não está à venda', function () {
    // `tjmt_processos` está no catálogo em manutenção e não tem classe `Fonte`: nada roda nem
    // cobra, e o seeder nunca lhe dá linha. Acusar "continua à venda" ali era alarme falso.
    // `tjgo_projudi_processos` é registrada e está sem linha neste banco: esse é o buraco real.
    $resp = $this->actingAs($this->admin)->get('/app/admin/fontes')->assertOk();

    $fontes = collect($resp->viewData('grupos'))->flatMap(fn ($g) => $g['fontes'])->keyBy('chave');

    expect($fontes['tjmt_processos']['sem_saude'])->toBeFalse()
        ->and($fontes['tjmt_processos']['tem_problema'])->toBeFalse()
        ->and($fontes['tjgo_projudi_processos']['sem_saude'])->toBeTrue();
});
