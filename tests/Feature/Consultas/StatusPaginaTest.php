<?php

use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    $this->user = User::factory()->create();
    $this->seed(\Database\Seeders\IntegracaoStatusSeeder::class);
});

it('o seeder cobre TODA fonte registrada — sem linha, o breaker é cego', function () {
    $registradas = array_keys(app(FonteRegistry::class)->todas());
    $comLinha = IntegracaoStatus::pluck('chave')->all();

    expect(array_diff($registradas, $comLinha))->toBe([]);
});

it('toda linha de consulta tem família (senão some do agrupamento da tela)', function () {
    $semFamilia = IntegracaoStatus::whereNull('familia')->pluck('chave');

    expect($semFamilia)->toBeEmpty();
});

it('é idempotente e não sobrescreve decisão do operador', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
        'origem' => IntegracaoStatus::ORIGEM_MANUAL,
        'mensagem' => 'desligada de propósito',
    ]);
    $antes = IntegracaoStatus::count();

    $this->seed(\Database\Seeders\IntegracaoStatusSeeder::class);

    $linha = IntegracaoStatus::where('chave', 'cnd_federal')->first();
    expect(IntegracaoStatus::count())->toBe($antes)
        ->and($linha->status)->toBe(IntegracaoStatus::STATUS_MANUTENCAO)
        ->and($linha->origem)->toBe(IntegracaoStatus::ORIGEM_MANUAL)
        ->and($linha->mensagem)->toBe('desligada de propósito');
});

it('renderiza a página agrupada por família com resumo', function () {
    $resp = $this->actingAs($this->user)->get('/app/status');

    $resp->assertOk()
        ->assertSee('Status dos serviços')
        ->assertSee('Certidões judiciais')
        ->assertSee('serviços disponíveis');
});

it('problema fica visível sem interação e os grupos nascem recolhidos', function () {
    // Este teste isola um incidente persistido. Os gates do catálogo têm cobertura própria
    // abaixo e, no ambiente real, acrescentam fontes legitimamente em manutenção ao resumo.
    config()->set('advocacia.grupos', []);
    // As camadas do mapa ONR entram em manutenção pelo próprio interruptor (`onr_mapa.ativo`, que
    // nasce desligado no phpunit, e o seeder já as gravou assim); ficam fora deste incidente.
    config()->set('onr_mapa.observacoes.onr_mapa', []);
    IntegracaoStatus::where('chave', 'like', 'onr_mapa_%')->delete();
    IntegracaoStatus::where('chave', 'cnd_federal')
        ->update(['status' => IntegracaoStatus::STATUS_FORA, 'origem' => IntegracaoStatus::ORIGEM_AUTO]);

    $html = $this->actingAs($this->user)->get('/app/status')->getContent();

    // O incidente aparece no bloco de atenção, acima da tabela — é ele que garante "sem
    // interação", e é por isso que nenhum grupo do catálogo precisa nascer aberto.
    expect($html)->toContain('1 integração precisa de atenção');
    expect($html)->toContain('CND Federal (Receita/PGFN)');
    expect($html)->toMatch('/data-familia="fiscal"[^>]*data-aberto="0"/');
    // Casa só a tag: `data-aberto="1"` também aparece nos seletores do <style> da view.
    expect($html)->not->toMatch('/<tbody[^>]*data-aberto="1"/');
});

it('explica ao usuário que a consulta suspensa não é cobrada', function () {
    config()->set('advocacia.grupos', []);
    IntegracaoStatus::where('chave', 'cnd_federal')
        ->update(['status' => IntegracaoStatus::STATUS_FORA, 'origem' => IntegracaoStatus::ORIGEM_AUTO]);

    $this->actingAs($this->user)->get('/app/status')
        ->assertSee('não é cobrada', false);
});

it('fonte pausada por env aparece como indisponível, não como operacional', function () {
    // A pausa por env já bloqueia a venda mas não escreve no banco: sem o overlay a tela mentiria.
    config()->set('consultas.fontes_pausadas', ['cnd_federal']);

    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);

    $html = $this->actingAs($this->user)->get('/app/status')->getContent();

    expect($html)->toContain('Indisponível no momento');
    // E não pode ter persistido o overlay.
    expect(IntegracaoStatus::where('chave', 'cnd_federal')->value('status'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('fonte não pronta fica na aba de desenvolvimento sem alterar o banco', function () {
    // O exemplo era a `certidao_tjsp`, que saiu do catálogo em 2026-08-30 quando as 5 certidões de
    // DISTRIBUIÇÃO do TJSP entraram no lugar dela (família que a origem realmente entrega). Uma
    // fonte aposentada some da página de status junto com a vitrine — o que este teste guarda é o
    // comportamento, não aquela fonte.
    $chave = 'anvisa_empresa';
    expect(IntegracaoStatus::where('chave', $chave)->value('status'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);

    $resposta = $this->actingAs($this->user)->get('/app/status');
    $html = $resposta->getContent();

    expect($html)
        ->toContain('data-status-tab="desenvolvimento"')
        ->toMatch('/data-nome="[^"]*anvisa_empresa"\s+data-status="desenvolvimento"/')
        ->toContain('Integrações que estamos implementando e ficarão disponíveis em breve.')
        ->toContain('Integração em desenvolvimento.');
    expect($resposta->viewData('problemas')->pluck('chave'))
        ->not->toContain($chave);
    expect($resposta->viewData('totalIntegracoes') + $resposta->viewData('totalEmDesenvolvimento'))
        ->toBe($resposta->viewData('totalCatalogo'));
    expect(IntegracaoStatus::where('chave', $chave)->value('status'))
        ->toBe(IntegracaoStatus::STATUS_OPERACIONAL);
});

it('fonte que só conta liberada usa não aparece como em desenvolvimento para as outras contas', function () {
    config(['telegram.ponte.ativa' => true, 'telegram.skynet.comandos.cpf' => true]);
    $status = fn () => $this->actingAs($this->user)->get('/app/status')->getContent();

    expect($status())->toMatch('/data-nome="[^"]*investigativa_cpf"\s+data-status="operacional"/');

    // Desligada de verdade, volta para a aba de desenvolvimento: a conta não é o motivo.
    config(['telegram.skynet.comandos.cpf' => false]);
    expect($status())->toMatch('/data-nome="[^"]*investigativa_cpf"\s+data-status="desenvolvimento"/');
});

it('fonte futura do catálogo aparece na aba de desenvolvimento mesmo sem linha semeada', function () {
    config()->set('advocacia.grupos.status_teste', [
        'label' => 'Fontes futuras',
        'fontes' => ['fonte_futura_status'],
    ]);
    config()->set('advocacia.catalogo_fontes.fonte_futura_status', [
        'tipos_pessoa' => ['PJ'],
        'motivo_manutencao' => 'Aguardando integração da fonte futura.',
    ]);
    config()->set('consultas.fonte_nome.fonte_futura_status', 'Fonte futura de teste');

    expect(IntegracaoStatus::where('chave', 'fonte_futura_status')->exists())->toBeFalse();

    $html = $this->actingAs($this->user)->get('/app/status')->getContent();

    expect($html)
        ->toMatch('/data-nome="[^"]*fonte_futura_status"\s+data-status="desenvolvimento"/')
        ->toContain('Aguardando integração da fonte futura.');
    expect(IntegracaoStatus::where('chave', 'fonte_futura_status')->exists())->toBeFalse();
});

it('mostra previsão futura e omite previsão vazia ou vencida', function () {
    // Relógio fixo: com datas absolutas a previsão "futura" venceu em 15/09/2026 e o teste caiu.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-01 10:00:00', 'America/Sao_Paulo'));
    IntegracaoStatus::where('chave', 'anvisa_empresa')->update([
        'previsao_disponibilidade_em' => '2026-09-15',
    ]);
    IntegracaoStatus::where('chave', 'cnd_federal')->update([
        'status' => IntegracaoStatus::STATUS_MANUTENCAO,
        'previsao_disponibilidade_em' => '2026-08-01',
    ]);

    $html = $this->actingAs($this->user)->get('/app/status')->getContent();

    expect($html)
        ->toContain('Previsão de disponibilidade: 15/09/2026.')
        ->not->toContain('Previsão de disponibilidade: 01/08/2026.')
        ->not->toContain('prazo desconhecido');
});

it('usa os rótulos suaves, nunca "Fora do ar" nem "Degradado"', function () {
    IntegracaoStatus::where('chave', 'cnd_federal')->update(['status' => IntegracaoStatus::STATUS_FORA]);
    IntegracaoStatus::where('chave', 'cndt')->update(['status' => IntegracaoStatus::STATUS_DEGRADADO]);

    $resp = $this->actingAs($this->user)->get('/app/status');

    $resp->assertSee('Indisponível no momento')
        ->assertSee('Instável no momento')
        ->assertDontSee('Fora do ar')
        ->assertDontSee('Degradado');
});

it('exige autenticação', function () {
    $this->get('/app/status')->assertRedirect();
});
