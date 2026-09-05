<?php

use App\Models\Alerta;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Notifications\AlertaImediatoNotification;
use App\Notifications\ResumoSemanalNotification;
use App\Services\AlertaCentralService;
use App\Support\Alertas\CatalogoAlertas;
use Illuminate\Support\Facades\Notification;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

function usuarioComVisao(string $visao, array $extra = []): User
{
    return User::factory()->create(array_merge([
        'dashboard_prefs' => ['visao' => $visao],
        'alertas_operacionais' => true,
        'alertas_monitoramento' => true,
        'resumo_periodico' => true,
    ], $extra));
}

/**
 * Alerta OPERACIONAL pelo choke point real.
 *
 * `upsertAlerta` é privado e não tem entrada pública fora do `recalcular` (que exigiria montar
 * EFD, notas e consultas só para provar um gate de e-mail). A reflexão bate no MESMO método que o
 * `recalcular` usa — é o gate de verdade, não uma cópia dele.
 */
function alertaOperacional(User $user, string $tipo, string $severidade = 'alta'): Alerta
{
    $service = app(AlertaCentralService::class);
    $metodo = new ReflectionMethod($service, 'upsertAlerta');
    $metodo->setAccessible(true);

    return $metodo->invoke($service, $user->id, hash('sha256', uniqid('', true)), [
        'tipo' => $tipo,
        'categoria' => 'compliance',
        'severidade' => $severidade,
        'titulo' => CatalogoAlertas::labelDe($tipo),
        'descricao' => 'Alerta de teste.',
        'valor_risco' => 1000,
    ]);
}

// ------------------------------------------------------- o catálogo decide a vertical

it('o catalogo barra tipo fiscal para o advogado e libera para o contador', function () {
    $alerta = new Alerta(['tipo' => 'certidao_positiva', 'categoria' => 'compliance']);

    expect(CatalogoAlertas::serveAVisao($alerta, 'advogado'))->toBeFalse()
        ->and(CatalogoAlertas::serveAVisao($alerta, 'contador'))->toBeTrue()
        ->and(CatalogoAlertas::serveAVisao($alerta, 'imobiliaria'))->toBeTrue();
});

it('o catalogo barra tipo processual para o contador', function () {
    $alerta = new Alerta(['tipo' => 'processo_novo_contra_parte', 'categoria' => 'compliance']);

    expect(CatalogoAlertas::serveAVisao($alerta, 'contador'))->toBeFalse()
        ->and(CatalogoAlertas::serveAVisao($alerta, 'advogado'))->toBeTrue();
});

it('monitoramento fura o filtro em qualquer visao — e servico contratado, nao inferencia', function () {
    // Tipo marcado no catálogo como contador+imobiliária, mas de categoria `monitoramento`:
    // o advogado que assinou o monitoramento pagou para receber isto.
    $alerta = new Alerta(['tipo' => 'monitoramento_certidao_vencendo', 'categoria' => 'monitoramento']);

    expect(CatalogoAlertas::serveAVisao($alerta, 'advogado'))->toBeTrue();
});

it('tipo fora do catalogo chega a todas as visoes (balde de menor dano)', function () {
    $alerta = new Alerta(['tipo' => 'tipo_que_ninguem_registrou', 'categoria' => 'compliance']);

    foreach (User::VISOES as $visao) {
        expect(CatalogoAlertas::serveAVisao($alerta, $visao))->toBeTrue();
    }
});

// ------------------------------------------------------- gate do e-mail imediato

it('advogado NAO recebe e-mail de alerta fiscal', function () {
    $user = usuarioComVisao('advogado');

    alertaOperacional($user, 'certidao_positiva');

    Notification::assertNotSentTo($user, AlertaImediatoNotification::class);
});

it('contador recebe o MESMO alerta fiscal', function () {
    $user = usuarioComVisao('contador');

    $alerta = alertaOperacional($user, 'certidao_positiva');

    Notification::assertSentTo($user, AlertaImediatoNotification::class,
        fn ($n) => $n->alertaId === $alerta->id);
});

it('contador NAO recebe e-mail de alerta processual solto', function () {
    $user = usuarioComVisao('contador');

    alertaOperacional($user, 'processo_novo_contra_parte');

    Notification::assertNotSentTo($user, AlertaImediatoNotification::class);
});

it('alerta barrado pela vertical NAO marca notificado_em', function () {
    // A marca é o que fecha a fila dos OUTROS canais. Marcá-la aqui faria o alerta sumir também
    // da Central e do resumo — a vertical decide o E-MAIL, não a existência do alerta.
    $user = usuarioComVisao('advogado');

    $alerta = alertaOperacional($user, 'certidao_positiva');

    expect($alerta->fresh()->notificado_em)->toBeNull()
        ->and(Alerta::where('user_id', $user->id)->count())->toBe(1);
});

// ------------------------------------------------------- resumo periodico

it('resumo do advogado NAO sai por alerta fiscal sozinho', function () {
    $user = usuarioComVisao('advogado');
    alertaOperacional($user, 'certidao_positiva');

    $this->artisan('alertas:enviar-resumo-semanal')->assertSuccessful();

    Notification::assertNotSentTo($user, ResumoSemanalNotification::class);
});

it('resumo do advogado fala do contencioso e conta movimentacao, nao SEFAZ', function () {
    $user = usuarioComVisao('advogado');

    $processo = Processo::create([
        'user_id' => $user->id,
        'numero_cnj' => '10000000120258260100',
        'tribunal' => 'TJSP',
        'monitorado' => true,
    ]);

    $texto = 'Petição Juntada';
    ProcessoMovimentacao::create([
        'processo_id' => $processo->id,
        'data' => now()->subDay(),
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe(now()->subDay()->toDateString(), $texto),
        'tier' => ProcessoMovimentacao::TIER_RELEVANTE,
        'detectada_em' => now()->subDay(),
    ]);

    $this->artisan('alertas:enviar-resumo-semanal')->assertSuccessful();

    Notification::assertSentTo($user, ResumoSemanalNotification::class, function ($n) {
        expect($n->resumo['vertical'])->toBe('advogado')
            ->and($n->resumo['placar'])->toHaveKey('Movimentações captadas')
            ->and($n->resumo['placar']['Movimentações captadas'])->toBe(1)
            ->and($n->resumo['placar'])->not->toHaveKey('Documentos na SEFAZ');

        return true;
    });
});

it('resumo NAO reconta alerta de monitoramento ja entregue pelo canal proprio', function () {
    // O caso da segunda de manhã: `monitoramento:resumo-semanal` às 07h entrega e marca; às 08h o
    // resumo da conta não pode repetir a mesma novidade.
    $user = usuarioComVisao('advogado');

    Alerta::create([
        'user_id' => $user->id,
        'hash' => hash('sha256', uniqid('', true)),
        'tipo' => 'processo_movimentado',
        'categoria' => 'monitoramento',
        'severidade' => 'alta',
        'titulo' => 'Processo movimentado',
        'descricao' => 'Sentença publicada.',
        'status' => 'ativo',
        'notificado_em' => now(),
    ]);

    $this->artisan('alertas:enviar-resumo-semanal')->assertSuccessful();

    Notification::assertNotSentTo($user, ResumoSemanalNotification::class);
});

it('resumo AINDA conta monitoramento que nao saiu por canal nenhum', function () {
    $user = usuarioComVisao('advogado');

    Alerta::create([
        'user_id' => $user->id,
        'hash' => hash('sha256', uniqid('', true)),
        'tipo' => 'processo_movimentado',
        'categoria' => 'monitoramento',
        'severidade' => 'alta',
        'titulo' => 'Processo movimentado',
        'descricao' => 'Sentença publicada.',
        'status' => 'ativo',
        'notificado_em' => null,
    ]);

    $this->artisan('alertas:enviar-resumo-semanal')->assertSuccessful();

    Notification::assertSentTo($user, ResumoSemanalNotification::class,
        fn ($n) => $n->resumo['por_severidade']['alta'] === 1);
});
