<?php

use App\Models\Alerta;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;
use App\Services\Consultas\Persistencia\PersistenciaProcessos;
use App\Services\Monitoramento\NotificadorMovimentacoes;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Regras de notificação — docs/produtos/monitoramento-processos/README.md §"Gatilho e conteúdo são
 * independentes" e §"Regra da lacuna".
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->notificador = app(NotificadorMovimentacoes::class);
    $this->processo = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '00419136220068260224',
        'numero_formatado' => '0041913-62.2006.8.26.0224',
        'tribunal' => '8.26',
        'primeira_vez_em' => now()->subMonth(),
    ]);
});

function mov(Processo $p, string $data, string $texto, string $tier, ?string $prazo = null): ProcessoMovimentacao
{
    return ProcessoMovimentacao::create([
        'processo_id' => $p->id,
        'data' => $data,
        'texto' => $texto,
        'hash' => ProcessoMovimentacao::hashDe($data, $texto),
        'tier' => $tier,
        'prazo_inicio_em' => $prazo,
        'detectada_em' => now(),
    ]);
}

test('RUIDO nunca gera alerta, mas sai da fila', function () {
    mov($this->processo, '2026-07-30', 'Suspensão do Prazo — tabela de feriados', ProcessoMovimentacao::TIER_RUIDO);
    mov($this->processo, '2026-07-29', 'Redistribuído por Direcionamento', ProcessoMovimentacao::TIER_RUIDO);

    expect($this->notificador->notificarProcesso($this->processo))->toBe(0)
        ->and(Alerta::count())->toBe(0);

    // Sai da fila mesmo sem notificar — senão seria reavaliado em toda varredura e a fila
    // cresceria para sempre.
    expect(ProcessoMovimentacao::whereNull('notificada_em')->count())->toBe(0);
});

test('CRITICO com prazo poe a data futura no titulo', function () {
    mov(
        $this->processo, '2026-07-31',
        'Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026',
        ProcessoMovimentacao::TIER_CRITICO, '2026-08-03',
    );

    expect($this->notificador->notificarProcesso($this->processo))->toBe(1);

    $alerta = Alerta::firstOrFail();
    // O prazo chega ANTES de começar a correr — é a informação mais valiosa, vai no título.
    expect($alerta->titulo)->toContain('Prazo a partir de 03/08/2026')
        ->and($alerta->tipo)->toBe('processo_movimentado')
        ->and($alerta->severidade)->toBe('alta');
});

test('par DJE + Certidao da mesma Relacao vira UM alerta, nao dois', function () {
    mov(
        $this->processo, '2026-07-30',
        'Remetido ao DJE Relação: 0567/2026 Teor do ato: Vistos.',
        ProcessoMovimentacao::TIER_CRITICO,
    );
    mov(
        $this->processo, '2026-07-31',
        'Certidão de Publicação Expedida Relação: 0567/2026 Data da Publicação: 03/08/2026',
        ProcessoMovimentacao::TIER_CRITICO, '2026-08-03',
    );

    // Mesmo ato em dois registros — avisar duas vezes é ruído auto-infligido.
    expect($this->notificador->notificarProcesso($this->processo))->toBe(1);

    // Prevalece a Certidão de Publicação: é ela que carrega a data que inicia o prazo.
    expect(Alerta::firstOrFail()->titulo)->toContain('03/08/2026');
});

test('so RELEVANTE gera alerta de severidade baixa, sem acordar', function () {
    mov($this->processo, '2026-07-30', 'Conclusos para Decisão', ProcessoMovimentacao::TIER_RELEVANTE);

    expect($this->notificador->notificarProcesso($this->processo))->toBe(1);

    $alerta = Alerta::firstOrFail();
    expect($alerta->severidade)->toBe('baixa')
        ->and($alerta->tipo)->toBe('processo_movimentado_informativo');
});

test('lacuna declarada entra na descricao do alerta', function () {
    $this->processo->update([
        'possivel_lacuna' => true,
        'lacuna_de' => '2026-07-12',
        'lacuna_ate' => '2026-07-29',
    ]);
    mov($this->processo, '2026-07-31', 'Indeferido o pedido', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($this->processo);

    // Buraco conhecido é melhor que série contínua fingida — não há consulta profunda (medido),
    // então declarar é o que resta.
    expect(Alerta::firstOrFail()->descricao)
        ->toContain('Pode ter havido movimentação entre 12/07/2026 e 29/07/2026');
});

test('processos IRMAOS do mesmo participante geram alertas SEPARADOS', function () {
    // Achado do code review: o hash de dedup do AlertaCentralService é
    // (user, tipo, participante, cliente, consulta) — sem `dedup_extra`, dois processos da mesma
    // parte colapsavam num alerta só. O segundo sobrescrevia o primeiro, `notificado_em` já
    // preenchido engolia o e-mail, e as movimentações eram marcadas como notificadas: perda
    // SILENCIOSA de prazo. E é o cenário COMUM, porque a varredura agrupa por parte de propósito.
    $participante = \App\Models\Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '02558157000162',
        'razao_social' => 'Vivo',
        'tipo_pessoa' => 'PJ',
    ]);
    $this->processo->update(['participante_id' => $participante->id]);
    $participanteId = $participante->id;

    $irmao = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '15058994220208260344',
        'numero_formatado' => '1505899-42.2020.8.26.0344',
        'tribunal' => '8.26',
        'participante_id' => $participanteId,
        'primeira_vez_em' => now()->subMonth(),
    ]);

    mov($this->processo, '2026-07-31', 'Indeferido o pedido', ProcessoMovimentacao::TIER_CRITICO);
    mov($irmao, '2026-07-31', 'Proferido Despacho', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($this->processo);
    $this->notificador->notificarProcesso($irmao);

    expect(Alerta::count())->toBe(2);

    // E cada alerta aponta para o SEU processo — não o último a sobrescrever.
    $titulos = Alerta::pluck('titulo')->implode(' | ');
    expect($titulos)->toContain('0041913-62.2006.8.26.0224')
        ->and($titulos)->toContain('1505899-42.2020.8.26.0344');
});

test('processos AVULSOS (sem parte) tambem nao colidem entre si', function () {
    // Pior caso do bug: sem participante e sem cliente, TODOS os avulsos do usuário caíam no
    // mesmo balde `sha256(user:tipo:::)`.
    $this->processo->update(['participante_id' => null, 'cliente_id' => null]);

    $outro = Processo::create([
        'user_id' => $this->user->id,
        'numero_cnj' => '15058994220208260344',
        'numero_formatado' => '1505899-42.2020.8.26.0344',
        'tribunal' => '8.26',
        'primeira_vez_em' => now()->subMonth(),
    ]);

    mov($this->processo, '2026-07-31', 'Indeferido o pedido', ProcessoMovimentacao::TIER_CRITICO);
    mov($outro, '2026-07-31', 'Sentença publicada', ProcessoMovimentacao::TIER_CRITICO);

    $this->notificador->notificarProcesso($this->processo);
    $this->notificador->notificarProcesso($outro);

    expect(Alerta::count())->toBe(2);
});

test('nao renotifica o que ja foi avisado', function () {
    mov($this->processo, '2026-07-30', 'Indeferido o pedido', ProcessoMovimentacao::TIER_CRITICO);

    expect($this->notificador->notificarProcesso($this->processo))->toBe(1)
        ->and($this->notificador->notificarProcesso($this->processo))->toBe(0);
});

test('primeira captura NAO notifica — a carteira inteira nao cai na caixa do usuario', function () {
    // Cenário real: a primeira varredura da Vivo traria 1.000 processos × 5 movimentações, todas
    // inéditas por definição. É linha de base, não novidade.
    $raw = json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_p1.json')),
        true,
    );

    $resumo = app(PersistenciaProcessos::class)
        ->gravar(new TjspPrimeiroGrauFonte, $raw, $this->user->id);

    expect($resumo['processos'])->toBe(25)
        ->and($resumo['notificadas'])->toBe(0)
        ->and(Alerta::count())->toBe(0)
        // Tudo entra já marcado como notificado, senão a varredura seguinte despejaria o acervo.
        ->and(ProcessoMovimentacao::whereNull('notificada_em')->count())->toBe(0);
});

test('movimentacao NOVA em processo conhecido notifica de verdade', function () {
    $fonte = new TjspPrimeiroGrauFonte;
    $persistencia = app(PersistenciaProcessos::class);
    $raw = json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json')),
        true,
    );

    // 1ª captura: linha de base, silenciosa.
    $persistencia->gravar($fonte, $raw, $this->user->id);
    expect(Alerta::count())->toBe(0);

    // Apaga as 2 mais recentes e revarre: elas voltam como novidade real.
    $processo = Processo::where('numero_cnj', '00419136220068260224')->firstOrFail();
    $processo->movimentacoes()->orderByDesc('data')->limit(2)->get()->each->delete();

    // Assinatura é PRÉ-REQUISITO do aviso, não detalhe do cenário: o gate de cobertura só notifica
    // processo monitorado, e sem esta linha o teste passaria a medir o silêncio da carona.
    $processo->update(['monitorado' => true, 'monitorado_desde' => now()]);

    $resumo = $persistencia->gravar($fonte, $raw, $this->user->id);

    expect($resumo['movimentacoes_novas'])->toBe(2)
        ->and($resumo['notificadas'])->toBeGreaterThan(0)
        ->and(Alerta::count())->toBe(1);
});

test('processo SEM assinatura nao gera aviso, mesmo com movimentacao nova de verdade', function () {
    // O bug de produção: a varredura por documento devolve até 25 processos da parte, e só os
    // assinados foram comprados. O processo 1044270-58.2025.8.26.0506 (`monitorado = false`, sem
    // `cobrado_ate`) mandou "Dados do processo mudaram" porque um IRMÃO do mesmo cliente estava
    // monitorado e caiu na mesma chamada.
    $fonte = new TjspPrimeiroGrauFonte;
    $persistencia = app(PersistenciaProcessos::class);
    $raw = json_decode(
        file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json')),
        true,
    );

    $persistencia->gravar($fonte, $raw, $this->user->id);

    $processo = Processo::where('numero_cnj', '00419136220068260224')->firstOrFail();
    $processo->movimentacoes()->orderByDesc('data')->limit(2)->get()->each->delete();

    expect($processo->monitorado)->toBeFalse();

    $resumo = $persistencia->gravar($fonte, $raw, $this->user->id);

    // O DADO entra (já foi pago nesta resposta e é o acervo do usuário); o AVISO não sai.
    expect($resumo['movimentacoes_novas'])->toBe(2)
        ->and($resumo['notificadas'])->toBe(0)
        ->and(Alerta::count())->toBe(0)
        // Drenado, e não deixado pendente: sem isto a fila cresceria para sempre e o dia em que o
        // usuário assinasse despejaria o histórico inteiro como alerta.
        ->and(ProcessoMovimentacao::where('processo_id', $processo->id)
            ->whereNull('notificada_em')->count())->toBe(0);
});
