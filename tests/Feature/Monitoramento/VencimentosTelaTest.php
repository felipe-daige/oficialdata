<?php

use App\Models\Certidao;
use App\Models\MonitoramentoAssinatura;
use App\Models\Participante;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('certidoes.renovacao.habilitada', true);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
    $this->travelTo(CarbonImmutable::parse('2026-10-14 13:00:00', 'UTC'));
});

function vtCertidao(User $user, string $razao, string $doc, string $valida, string $tipo = 'certidao_stj'): Certidao
{
    $p = Participante::create([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id,
        'documento' => $doc, 'uf' => 'SP', 'razao_social' => $razao,
    ]);

    return Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $doc, 'tipo' => $tipo, 'status' => 'Negativa',
        'emitida_em' => '2026-05-01', 'valida_ate' => $valida,
    ]);
}

it('lista as certidões da conta por vencimento, sem as de outra conta', function () {
    $user = User::factory()->create();
    vtCertidao($user, 'BETA SA', '11222333000181', '2026-12-30');
    vtCertidao($user, 'ALFA SA', '11444777000161', '2026-10-20');
    vtCertidao(User::factory()->create(), 'INTRUSA SA', '19131243000197', '2026-10-15');

    $html = actingAs($user)->get('/app/consultas/vencimentos')->assertOk()->getContent();

    expect($html)->toContain('ALFA SA')->toContain('BETA SA')->not->toContain('INTRUSA SA')
        ->and(strpos($html, 'ALFA SA'))->toBeLessThan(strpos($html, 'BETA SA'));
});

it('filtro "vencem em 15 dias" e "vencidas"', function () {
    $user = User::factory()->create();
    vtCertidao($user, 'PERTO SA', '11222333000181', '2026-10-20');
    vtCertidao($user, 'LONGE SA', '11444777000161', '2027-03-01');
    vtCertidao($user, 'VENCIDA SA', '19131243000197', '2026-10-01');

    $quinze = actingAs($user)->get('/app/consultas/vencimentos?filtro=15')->getContent();
    $vencidas = actingAs($user)->get('/app/consultas/vencimentos?filtro=vencidas')->getContent();

    expect($quinze)->toContain('PERTO SA')->not->toContain('LONGE SA')->not->toContain('VENCIDA SA')
        ->and($vencidas)->toContain('VENCIDA SA')->not->toContain('PERTO SA');
});

it('inelegível mostra o motivo escrito', function () {
    $user = User::factory()->create();
    vtCertidao($user, 'IMOVEL SA', '11222333000181', '2026-12-01', 'registradores_certidao');

    actingAs($user)->get('/app/consultas/vencimentos')->assertSee('matrícula e cartório');
});

it('prévia, ligar e desligar pelo endpoint', function () {
    $user = User::factory()->create();
    $c = vtCertidao($user, 'ALFA SA', '11222333000181', '2026-11-23');

    actingAs($user)->getJson('/app/consultas/renovacao/previa?certidao_id='.$c->id)
        ->assertOk()->assertJsonPath('previa.data_prevista', '17/11/2026');

    $ligar = actingAs($user)->postJson('/app/consultas/renovacao', ['certidao_id' => $c->id])
        ->assertOk()->assertJsonPath('estado.ativa', true);
    $id = $ligar->json('estado.assinatura_id');

    actingAs($user)->deleteJson("/app/consultas/renovacao/{$id}")->assertOk()->assertJsonPath('estado.ativa', false);
    expect(MonitoramentoAssinatura::find($id)->status)->toBe('cancelado');
});

it('não liga certidão de outra conta nem desliga assinatura alheia', function () {
    $user = User::factory()->create();
    $dono = User::factory()->create();
    $c = vtCertidao($dono, 'ALHEIA SA', '11222333000181', '2026-11-23');
    $a = app(App\Support\Monitoramento\RenovacaoCertidao::class)->ligar($c);

    actingAs($user)->postJson('/app/consultas/renovacao', ['certidao_id' => $c->id])->assertNotFound();
    actingAs($user)->deleteJson("/app/consultas/renovacao/{$a->id}")->assertNotFound();
    expect($a->fresh()->status)->toBe('ativo');
});

it('inelegível no ligar devolve 422 com o motivo', function () {
    $user = User::factory()->create();
    $c = vtCertidao($user, 'IMOVEL SA', '11222333000181', '2026-12-01', 'registradores_certidao');

    actingAs($user)->postJson('/app/consultas/renovacao', ['certidao_id' => $c->id])
        ->assertStatus(422)->assertJsonPath('success', false);
});

it('flag desligada: rotas 404', function () {
    config()->set('certidoes.renovacao.habilitada', false);
    $user = User::factory()->create();

    actingAs($user)->get('/app/consultas/vencimentos')->assertNotFound();
    actingAs($user)->postJson('/app/consultas/renovacao', ['certidao_id' => 1])->assertNotFound();
});

it('reativar pelo painel agenda a renovação pela validade, não pela frequência', function () {
    $user = User::factory()->create();
    $c = vtCertidao($user, 'ALFA SA', '11222333000181', '2026-11-23');
    $a = app(App\Support\Monitoramento\RenovacaoCertidao::class)->ligar($c);
    $a->pausar('saldo');

    actingAs($user)->postJson("/app/monitoramento/assinatura/{$a->id}/reativar")->assertOk();

    expect($a->fresh()->status)->toBe('ativo')
        ->and($a->fresh()->proxima_execucao_em->toIso8601String())->toBe('2026-11-17T13:00:00+00:00');
});

it('flag desligada: admin já vê a aba e liga a renovação (piloto); cliente segue em 404', function () {
    config()->set('certidoes.renovacao.habilitada', false);
    $admin = User::factory()->create(['is_admin' => true]);
    $c = vtCertidao($admin, 'ALFA SA', '11222333000181', '2026-11-23');

    actingAs($admin)->get('/app/consultas/vencimentos')->assertOk()->assertSee('ALFA SA');
    actingAs($admin)->postJson('/app/consultas/renovacao', ['certidao_id' => $c->id])->assertOk();
    expect(\App\Support\Monitoramento\RenovacaoCertidao::liberadaPara($admin))->toBeTrue()
        ->and(\App\Support\Monitoramento\RenovacaoCertidao::liberadaPara(User::factory()->create()))->toBeFalse();
});

it('no celular a lista vira cartões: alvo, certidão e o controle juntos', function () {
    $user = User::factory()->create();
    vtCertidao($user, 'ALFA SA', '11222333000181', '2026-11-23');

    $html = actingAs($user)->get('/app/consultas/vencimentos')->getContent();

    $inicio = strpos($html, 'data-vencimentos-cartoes');
    expect($inicio)->not->toBeFalse();
    $cartoes = substr($html, $inicio, 4000);
    expect($cartoes)->toContain('ALFA SA')->toContain('Renovar automaticamente')->toContain('23/11/2026');
});

it('ligar e desligar devolvem o HTML do controle pronto, o mesmo da tela', function () {
    $user = User::factory()->create();
    $c = vtCertidao($user, 'ALFA SA', '11222333000181', '2026-11-23');

    $ligar = actingAs($user)->postJson('/app/consultas/renovacao', ['certidao_id' => $c->id])->assertOk();
    expect($ligar->json('html'))->toContain('Renovação automática ligada')->toContain('data-renovacao-controle="'.$c->id.'"');

    $desligar = actingAs($user)->deleteJson('/app/consultas/renovacao/'.$ligar->json('estado.assinatura_id'))->assertOk();
    expect($desligar->json('html'))->toContain('Renovar automaticamente');
});

