<?php

use App\Models\Certidao;
use App\Models\Participante;
use App\Models\User;
use App\Support\Monitoramento\RenovacaoCertidao;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('certidoes.renovacao.habilitada', true);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');
});

/** Bloco mínimo de certidão no shape do `ResultadoDetalhePresenter::blocos`. */
function rnBloco(string $chave, string $titulo): array
{
    return [
        'chave' => $chave, 'titulo' => $titulo, 'badge' => ['label' => 'Negativa', 'hex' => '#047857'],
        'itens' => [['label' => 'Validade', 'valor' => '23/11/2026']], 'status_consulta' => 'SUCESSO',
    ];
}

it('o card da fonte mostra o controle da renovação quando o estado chega', function () {
    $html = view('autenticado.consulta.partials.detalhe-blocos', [
        'blocos' => [rnBloco('certidao_stj', 'Certidão STJ')],
        'renovacao' => ['certidao_stj' => [
            'certidao_id' => 7, 'elegivel' => true, 'motivo' => null, 'ativa' => false,
            'pausada' => false, 'assinatura_id' => null, 'proxima' => null,
        ]],
    ])->render();

    expect($html)->toContain('Renovar automaticamente')->toContain("renovacaoCertidao.abrir(this, '7')");
});

it('inelegível não aparece no card do resultado', function () {
    $html = view('autenticado.consulta.partials.detalhe-blocos', [
        'blocos' => [rnBloco('registradores_certidao', 'Inteiro teor')],
        'renovacao' => ['registradores_certidao' => [
            'certidao_id' => 8, 'elegivel' => false, 'motivo' => 'Esta certidão é pedida por matrícula e cartório.',
            'ativa' => false, 'pausada' => false, 'assinatura_id' => null, 'proxima' => null,
        ]],
    ])->render();

    expect($html)->not->toContain('renovacaoCertidao')->not->toContain('matrícula e cartório');
});

it('sem estado (perfil, clearance, EFD) o card não ganha botão', function () {
    $html = view('autenticado.consulta.partials.detalhe-blocos', [
        'blocos' => [rnBloco('certidao_stj', 'Certidão STJ')],
    ])->render();

    expect($html)->not->toContain('renovacaoCertidao');
});

it('o painel do monitoramento rotula a renovação e não oferece troca de frequência', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '11222333000181', 'uf' => 'SP', 'razao_social' => 'ACME LTDA']);
    $c = Certidao::create([
        'user_id' => $user->id, 'participante_id' => $p->id, 'alvo_tipo' => 'participante',
        'alvo_documento' => $p->documento, 'tipo' => 'certidao_stj', 'status' => 'Negativa',
        'emitida_em' => '2026-05-27', 'valida_ate' => now()->addMonths(2)->toDateString(),
    ]);
    app(RenovacaoCertidao::class)->ligar($c);

    $html = actingAs($user)->get('/app/monitoramento')->assertOk()->getContent();

    // O seletor `[data-freq-editar]` mora no JS da página; o que não pode existir é o CONTROLE.
    expect($html)->toContain('Renova antes de vencer')
        ->not->toContain('<button type="button" data-freq-editar')
        ->not->toContain('>Alterar frequência</button>')
        // A renovação mora na ficha "Certidões que renovamos", uma linha por certidão.
        ->toContain('Certidões que renovamos')
        ->not->toContain('intervalo mais curto que este monitoramento');
});

it('o controle mostra a data prevista, a faixa de ligada e o motivo da pausa', function () {
    $base = ['certidao_id' => 9, 'elegivel' => true, 'motivo' => null, 'assinatura_id' => 3, 'proxima' => '07/01/2027', 'prevista' => '07/04/2027', 'pausa_motivo' => null];
    $render = fn (array $e) => view('autenticado.consulta.partials._renovacao-controle', ['estado' => $e + $base])->render();

    expect($render(['ativa' => false, 'pausada' => false]))->toContain('Renovar automaticamente')->toContain('Renovaria em 07/04/2027')
        ->and($render(['ativa' => true, 'pausada' => false]))->toContain('Renovação automática ligada')->toContain('próxima em 07/01/2027')->toContain('Desligar')
        ->and($render(['ativa' => false, 'pausada' => true, 'pausa_motivo' => 'faltou saldo']))->toContain('Renovação pausada: faltou saldo')->toContain('Religar');
});
