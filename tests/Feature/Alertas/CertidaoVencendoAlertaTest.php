<?php

use App\Models\Alerta;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Services\AlertaCentralService;
use App\Support\Alertas\CatalogoAlertas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Alerta `certidao_vencendo`: certidão REGULAR cuja data_validade já venceu ou vence dentro da
 * janela de aviso do usuário. Avisa antes de virar problema (renovar a tempo). Popula vence_em.
 *
 * ⚠️ A janela é a escada de `/app/perfil/configuracoes` (default do produto `15/7/1`), não os 30
 * dias fixos que este detector usava antes de a escada existir. Os casos daqui rodam com a coluna
 * NULL = default, então a fronteira é 15.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->cliente = DB::table('clientes')->insertGetId([
        'user_id' => $this->user->id, 'razao_social' => 'MINHA EMPRESA', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->svc = app(AlertaCentralService::class);

    $this->mkParticipante = fn (string $razao, string $doc) => DB::table('participantes')->insertGetId([
        'user_id' => $this->user->id, 'cliente_id' => $this->cliente, 'razao_social' => $razao, 'documento' => $doc,
        'origem_tipo' => 'MANUAL', 'created_at' => now(), 'updated_at' => now(),
    ]);

    // Score com certidão FGTS regular (subscore 0) e a validade que o teste definir.
    $this->scoreComValidade = function (int $pid, string $validade) {
        ParticipanteScore::create([
            'user_id' => $this->user->id,
            'participante_id' => $pid,
            'score_cnd_federal' => 0,
            'score_fgts' => 0,
            'dados_consultados' => ['crf_fgts' => ['status' => 'REGULAR', 'data_validade' => $validade]],
        ]);
    };
});

it('cria alerta quando a certidão regular vence dentro da janela, com vence_em', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR A', '11111111000111');
    $venc = now()->addDays(10);
    ($this->scoreComValidade)($pid, $venc->format('d/m/Y'));

    $this->svc->recalcular($this->user->id);

    $alerta = Alerta::where('tipo', 'certidao_vencendo')->where('participante_id', $pid)->first();
    expect($alerta)->not->toBeNull()
        ->and($alerta->severidade)->toBe('media')      // 10 dias > 7 → média
        ->and($alerta->vence_em->toDateString())->toBe($venc->toDateString())
        ->and($alerta->cliente_id)->toBe($this->cliente)
        ->and($alerta->descricao)->toContain('FGTS')
        ->and($alerta->descricao)->toContain('vence em 10 dias')
        ->and($alerta->descricao)->not->toContain('dia(s)');
});

it('severidade alta quando vence em ≤7 dias', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR B', '22222222000122');
    ($this->scoreComValidade)($pid, now()->addDays(3)->format('d/m/Y'));

    $this->svc->recalcular($this->user->id);

    expect(Alerta::where('tipo', 'certidao_vencendo')->where('participante_id', $pid)->value('severidade'))->toBe('alta');
});

it('usa o singular quando a certidão vence em um dia', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR SINGULAR', '77777777000177');
    ($this->scoreComValidade)($pid, now()->addDay()->format('d/m/Y'));

    $this->svc->recalcular($this->user->id);

    $descricao = Alerta::where('tipo', 'certidao_vencendo')
        ->where('participante_id', $pid)
        ->value('descricao');

    expect($descricao)->toContain('vence em 1 dia')
        ->not->toContain('1 dias')
        ->not->toContain('dia(s)');
});

it('a central usa um expansível próprio e português correto para certidões vencendo', function () {
    $html = view('autenticado.alertas.central', [
        'clientes' => collect(),
        'resumo' => [],
    ])->render();

    // O rótulo deixou de ser literal no blade e vem do catálogo (`mapaTipoLabel`), serializado
    // pelo `@json`. O que se cobra continua sendo o mesmo: "Certidão vencendo", não a chave
    // capitalizada pelo fallback ("Certidao Vencendo"), que é o que o usuário via.
    expect(CatalogoAlertas::labelDe('certidao_vencendo'))->toBe('Certidão vencendo');

    expect($html)
        ->toContain("tipo === 'certidao_vencendo'")
        ->toContain('renderCertidaoVencendo(detalhes, alerta)')
        ->toContain('Prazos das certidões')
        ->toContain(json_encode('certidao_vencendo').':'.json_encode('Certidão vencendo'))
        ->not->toContain(json_encode('Certidão Vencendo'))
        ->not->toContain("displayVal = escapeHtml(val.join(', '))");
});

it('certidão já vencida gera alerta alta', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR C', '33333333000133');
    ($this->scoreComValidade)($pid, now()->subDays(5)->format('d/m/Y'));

    $this->svc->recalcular($this->user->id);

    $alerta = Alerta::where('tipo', 'certidao_vencendo')->where('participante_id', $pid)->first();
    expect($alerta->severidade)->toBe('alta')
        ->and($alerta->descricao)->toContain('venceu');
});

it('NÃO cria alerta quando a certidão vence além da janela', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR D', '44444444000144');
    ($this->scoreComValidade)($pid, now()->addDays(90)->format('d/m/Y'));

    $this->svc->recalcular($this->user->id);

    expect(Alerta::where('tipo', 'certidao_vencendo')->where('participante_id', $pid)->count())->toBe(0);
});

/**
 * 🔴 FRONTEIRA da janela do detector fiscal, que MUDOU quando a escada virou preferência: eram 30
 * dias fixos, hoje é a faixa mais larga do usuário (default 15). O intervalo 16–30 dias, que antes
 * alertava com severidade média, deixou de alertar de propósito — a escada é o único botão, e quem
 * quer 30 dias de antecedência escolhe `30,15,7,1` no perfil.
 *
 * Sem este caso a mudança passava despercebida: os outros testes usam 10 e 90 dias, um de cada
 * lado do intervalo que se moveu.
 */
it('a janela do detector fiscal é a escada do usuário, não os 30 dias fixos de antes', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR 16D', '66666666000166');
    ($this->scoreComValidade)($pid, now()->addDays(16)->format('d/m/Y'));

    $this->svc->recalcular($this->user->id);
    $alertas = fn () => Alerta::where('tipo', 'certidao_vencendo')->where('participante_id', $pid);

    // Coluna NULL = default do produto (15,7,1): 16 dias está fora.
    expect($alertas()->count())->toBe(0);

    // A MESMA certidão passa a alertar quando o usuário pede a escada larga — nada de código muda.
    $this->user->update(['alertas_certidao_antecedencia' => '30,15,7,1']);
    $this->svc->recalcular($this->user->id);

    expect($alertas()->count())->toBe(1)
        ->and($alertas()->first()->severidade)->toBe('media');  // faixa mais larga = menos urgente
});

it('certidão POSITIVA não vira certidao_vencendo (é certidao_positiva)', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR E', '55555555000155');
    // FGTS positiva (subscore > 0) mesmo com validade próxima → não é "vencendo".
    ParticipanteScore::create([
        'user_id' => $this->user->id,
        'participante_id' => $pid,
        'score_fgts' => 50,
        'dados_consultados' => ['crf_fgts' => ['status' => 'IRREGULAR', 'data_validade' => now()->addDays(5)->format('d/m/Y')]],
    ]);

    $this->svc->recalcular($this->user->id);

    expect(Alerta::where('tipo', 'certidao_vencendo')->where('participante_id', $pid)->count())->toBe(0);
});

it('resolve o alerta quando a certidão é renovada (validade longe) no recalcular', function () {
    $pid = ($this->mkParticipante)('FORNECEDOR F', '66666666000166');
    $score = ParticipanteScore::create([
        'user_id' => $this->user->id, 'participante_id' => $pid, 'score_fgts' => 0,
        'dados_consultados' => ['crf_fgts' => ['status' => 'REGULAR', 'data_validade' => now()->addDays(5)->format('d/m/Y')]],
    ]);

    $this->svc->recalcular($this->user->id);
    expect(Alerta::where('tipo', 'certidao_vencendo')->where('status', 'ativo')->count())->toBe(1);

    // Renovada: nova validade daqui a 6 meses → detector não acha → auto-resolve.
    $score->update(['dados_consultados' => ['crf_fgts' => ['status' => 'REGULAR', 'data_validade' => now()->addMonths(6)->format('d/m/Y')]]]);
    $this->svc->recalcular($this->user->id);

    expect(Alerta::where('tipo', 'certidao_vencendo')->first()->status)->toBe('resolvido');
});
