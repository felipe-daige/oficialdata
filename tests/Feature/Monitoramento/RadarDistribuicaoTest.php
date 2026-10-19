<?php

use App\Models\Alerta;
use App\Models\EprocDistribuicao;
use App\Models\RadarDistribuicao;
use App\Models\User;
use App\Notifications\RadarDistribuicaoNotification;
use App\Services\Monitoramento\RadarDistribuicaoService;
use App\Support\NomeParte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * Radar de distribuição (2026-10-19): processo NOVO do eproc do TJSP por tema (classe/assunto) e
 * região (localidade/órgão), lido do índice da Lista de Distribuição. Só admin na fase de teste.
 * Doc: docs/produtos/monitoramento-processos/radar-distribuicao.md
 */
function radarDist(array $campos = []): EprocDistribuicao
{
    $d = EprocDistribuicao::create(array_merge([
        'tribunal' => '8.26', 'grau' => 1, 'numero_cnj' => (string) random_int(10_000_000, 99_999_999).'320268260100',
        'classe' => 'Recuperação Judicial', 'assunto' => 'Concurso de Credores',
        'localidade' => 'São Paulo - Central Cível', 'orgao' => '1ª Vara de Falências e Recuperações Judiciais - Foro Central Cível',
        'distribuido_em' => now()->addHour(), 'dia_lista' => now('America/Sao_Paulo')->toDateString(),
    ], $campos));
    $d->partes()->create(['polo' => 'ativo', 'papel' => 'AUTOR', 'nome' => 'ACME INDUSTRIA LTDA', 'nome_normalizado' => NomeParte::normalizar('ACME INDUSTRIA LTDA')]);

    return $d;
}

function radarCriar(User $user, array $campos = []): RadarDistribuicao
{
    return RadarDistribuicao::create(array_merge([
        'user_id' => $user->id, 'nome' => 'RJ em SP', 'tribunal' => '8.26',
        'classes' => ['Recuperação Judicial'], 'graus' => [1], 'ativo' => true, 'desde' => now(),
    ], $campos));
}

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('acha processo novo do tema e da região e ignora o resto', function () {
    $radar = radarCriar($this->admin, ['localidades' => ['São Paulo - Central Cível']]);
    $certo = radarDist();
    radarDist(['classe' => 'Falência de Empresários, Sociedades Empresáriais, Microempresas e Empresas de Pequeno Porte']);
    radarDist(['localidade' => 'Campinas']);
    radarDist(['distribuido_em' => now()->subDay()]); // antes de o radar existir

    $novos = app(RadarDistribuicaoService::class)->varrer();

    expect($novos)->toBe(1)
        ->and($radar->achados()->pluck('eproc_distribuicao_id')->all())->toBe([$certo->id]);
});

it('não duplica o achado nem reavisa na varredura seguinte', function () {
    $radar = radarCriar($this->admin);
    radarDist();

    $servico = app(RadarDistribuicaoService::class);
    expect($servico->varrer())->toBe(1)->and($servico->varrer())->toBe(0)
        ->and($radar->achados()->count())->toBe(1);

    Notification::assertSentToTimes($this->admin, RadarDistribuicaoNotification::class, 1);
});

it('avisa uma vez por varredura com todos os processos novos e registra o alerta', function () {
    $radar = radarCriar($this->admin);
    radarDist();
    radarDist();

    app(RadarDistribuicaoService::class)->varrer();

    Notification::assertSentTo($this->admin, RadarDistribuicaoNotification::class,
        fn (RadarDistribuicaoNotification $n) => count($n->itens) === 2 && $n->radarId === $radar->id);

    $alerta = Alerta::where('user_id', $this->admin->id)->where('tipo', 'radar_distribuicao')->sole();
    expect($alerta->titulo)->toContain('2 processos novos')
        ->and($alerta->severidade)->toBe('baixa')
        ->and($radar->achados()->whereNull('notificado_em')->count())->toBe(0);
});

it('aplica assunto, órgão e grau quando informados', function () {
    radarCriar($this->admin, ['assuntos' => ['Concurso de Credores'], 'orgao_contem' => 'falências', 'graus' => [2]]);
    $certo = radarDist(['grau' => 2]);
    radarDist(['grau' => 1]);
    radarDist(['grau' => 2, 'assunto' => 'Administração judicial']);
    radarDist(['grau' => 2, 'orgao' => 'Vara Reg. Comp. Empresarial']);

    app(RadarDistribuicaoService::class)->varrer();

    expect(RadarDistribuicao::sole()->achados()->pluck('eproc_distribuicao_id')->all())->toBe([$certo->id]);
});

it('não varre radar de quem não é admin enquanto o teste for só de admin', function () {
    $cliente = User::factory()->create(['is_admin' => false]);
    radarCriar($cliente);
    radarDist();

    expect(app(RadarDistribuicaoService::class)->varrer())->toBe(0);
    Notification::assertNothingSent();
});

it('radar pausado não varre', function () {
    radarCriar($this->admin, ['ativo' => false]);
    radarDist();

    expect(app(RadarDistribuicaoService::class)->varrer())->toBe(0);
});

it('a prévia conta os últimos 30 dias mesmo antes da criação do radar', function () {
    radarDist(['distribuido_em' => now()->subDays(5), 'dia_lista' => now()->subDays(5)->toDateString()]);
    radarDist(['distribuido_em' => now()->subDays(40), 'dia_lista' => now()->subDays(40)->toDateString()]);
    radarDist(['classe' => 'Despejo']);
    radarDist();

    $previa = app(RadarDistribuicaoService::class)->previa(['classes' => ['Recuperação Judicial'], 'graus' => [1]]);

    expect($previa['total'])->toBe(2)->and($previa['itens'])->toHaveCount(2);
});

it('a tela é só de admin', function () {
    $cliente = User::factory()->create(['is_admin' => false]);

    $this->actingAs($cliente)->get('/app/processos/radar')->assertNotFound();
    $this->actingAs($cliente)->post('/app/processos/radar', ['nome' => 'x', 'classes' => ['Recuperação Judicial']])->assertNotFound();
});

it('admin cria o radar com tema obrigatório e região opcional', function () {
    radarDist();

    $this->actingAs($this->admin)->get('/app/processos/radar')->assertOk()->assertSee('Radar de distribuição');

    $this->actingAs($this->admin)->post('/app/processos/radar', ['nome' => 'Sem tema'])
        ->assertSessionHasErrors('classes');

    $this->actingAs($this->admin)->post('/app/processos/radar', [
        'nome' => 'RJ na capital', 'classes' => ['Recuperação Judicial'],
        'localidades' => ['São Paulo - Central Cível'], 'graus' => [1],
    ])->assertRedirect();

    $radar = RadarDistribuicao::sole();
    expect($radar->user_id)->toBe($this->admin->id)
        ->and($radar->classes)->toBe(['Recuperação Judicial'])
        ->and($radar->localidades)->toBe(['São Paulo - Central Cível'])
        ->and($radar->desde)->not->toBeNull();
});

it('a ficha do radar mostra achados e prévia, e só para o dono', function () {
    $radar = radarCriar($this->admin);
    $d = radarDist();
    app(RadarDistribuicaoService::class)->varrer();

    $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}")
        ->assertOk()->assertSee($d->numeroFormatado())->assertSee('ACME INDUSTRIA LTDA');

    $outroAdmin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($outroAdmin)->get("/app/processos/radar/{$radar->id}")->assertNotFound();
});

it('exporta os achados em CSV', function () {
    $radar = radarCriar($this->admin);
    $d = radarDist();
    app(RadarDistribuicaoService::class)->varrer();

    $csv = $this->actingAs($this->admin)->get("/app/processos/radar/{$radar->id}/csv")->assertOk()->streamedContent();

    expect($csv)->toContain($d->numeroFormatado())->toContain('Recuperação Judicial')->toContain('ACME INDUSTRIA LTDA');
});

it('pausa e exclui o radar', function () {
    $radar = radarCriar($this->admin);

    $this->actingAs($this->admin)->post("/app/processos/radar/{$radar->id}/alternar")->assertRedirect();
    expect($radar->fresh()->ativo)->toBeFalse();

    $this->actingAs($this->admin)->delete("/app/processos/radar/{$radar->id}")->assertRedirect();
    expect(RadarDistribuicao::count())->toBe(0);
});

it('o e-mail renderiza com a lista, as partes e o link do radar', function () {
    $radar = radarCriar($this->admin);
    $d = radarDist();
    $d->load('partes');

    $html = (string) (new RadarDistribuicaoNotification($radar->id, 'RJ em SP', 3, [RadarDistribuicaoService::linha($d)]))
        ->toMail($this->admin)->render();

    expect($html)->toContain($d->numeroFormatado())
        ->toContain('ACME INDUSTRIA LTDA')
        ->toContain(route('app.processos.radar.show', $radar->id))
        ->toContain('mostra os 1 primeiros');
});
