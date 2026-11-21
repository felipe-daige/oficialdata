<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Services\Consultas\FecharLoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function novoLote(User $user): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $user->id,
        'plano_id' => MonitoramentoPlano::porCodigo('due_diligence')->id,
        'status' => ConsultaLote::STATUS_PROCESSANDO,
        'total_participantes' => 1,
        'creditos_cobrados' => 35,
        'tab_id' => (string) Str::uuid(),
    ]);
}

it('persiste o score do participante ao fechar o lote', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000181', 'razao_social' => 'ACME LTDA',
    ]);
    $lote = novoLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'Negativa'],
            'cnd_estadual' => ['status' => 'Negativa'], // 2ª certidão → cobertura suficiente
        ],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score)->not->toBeNull();
    expect($score->score_cadastral)->toBe(0);
    expect($score->score_cnd_federal)->toBe(0);
    expect($score->score_total)->toBe(0);
    expect($score->classificacao)->toBe('inconclusivo'); // só o eixo fiscal coberto: selo verde exige 2 eixos
});

it('classifica risco alto quando CND federal e estadual positivas', function () {
    // Certidão irregular maxa em 70 → 'alto'.
    // cadastral omitido de propósito p/ não diluir o total (renorm só sobre federal+estadual).
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000182', 'razao_social' => 'BAD LTDA',
    ]);
    $lote = novoLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => ['status' => 'Positiva'],
            'cnd_estadual' => ['status' => 'Positiva'],
        ],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score->classificacao)->toBe('alto');
});

it('cria score para resultado de cliente (empresa gerida/propria)', function () {
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'documento' => '99888777000166', 'razao_social' => 'MINHA EMPRESA',
    ]);
    $lote = novoLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'Negativa'], 'cnd_estadual' => ['status' => 'Negativa']],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    $score = ParticipanteScore::where('cliente_id', $cliente->id)->first();
    expect($score)->not->toBeNull();
    expect($score->participante_id)->toBeNull();
    expect($score->classificacao)->toBe('inconclusivo'); // só o eixo fiscal coberto: selo verde exige 2 eixos
    expect($cliente->fresh()->score)->not->toBeNull();
});

it('persiste score_credito_reforma a partir do regime (MEI => 100)', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000184', 'razao_social' => 'MEI LTDA',
    ]);
    $lote = novoLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA', 'mei' => true],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score->score_credito_reforma)->toBe(100);
});

it('score_credito_reforma usa o crt do proprio participante (Regime Normal => 0)', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000185', 'razao_social' => 'NORMAL SA', 'crt' => 3,
    ]);
    $lote = novoLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA'],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score->score_credito_reforma)->toBe(0);
});

it('consulta parcial posterior nao apaga subscores de certidoes ja avaliadas', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000186', 'razao_social' => 'MERGE LTDA',
    ]);

    // Lote 1: due diligence completo → score conclusivo
    $lote1 = novoLote($user);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote1->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'Negativa'],
            'cnd_estadual' => ['status' => 'Negativa'],
        ],
    ]);
    app(FecharLoteService::class)->fechar($lote1->id);

    // Lote 2: consulta só-cadastral — não pode rebaixar o score para 'inconclusivo'
    $lote2 = novoLote($user);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote2->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA'],
    ]);
    app(FecharLoteService::class)->fechar($lote2->id);

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score->score_cnd_federal)->toBe(0);
    expect($score->score_cnd_estadual)->toBe(0);
    expect($score->classificacao)->toBe('inconclusivo'); // só o eixo fiscal coberto: selo verde exige 2 eixos
    // dados_consultados acumula: cadastro novo + certidões anteriores
    expect($score->dados_consultados)->toHaveKeys(['situacao_cadastral', 'cnd_federal', 'cnd_estadual']);
});

it('dossie do cliente usa historico consolidado quando a ultima consulta e parcial', function () {
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'documento' => '99888777000167', 'razao_social' => 'CONSOLIDA LTDA',
    ]);

    // Lote 1: certidões completas
    $lote1 = novoLote($user);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote1->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'Negativa'],
            'cnd_estadual' => ['status' => 'Negativa'],
        ],
    ]);
    app(FecharLoteService::class)->fechar($lote1->id);

    // Lote 2: a federal falhou na integração (fonte sem retorno)
    $lote2 = novoLote($user);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote2->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_estadual' => ['status' => 'Negativa'],
            '_fontes_erro' => ['cnd_federal' => 'timeout'],
        ],
    ]);
    app(FecharLoteService::class)->fechar($lote2->id);

    $dossie = app(\App\Services\Clientes\DossieClienteBuilder::class)->montar($cliente->fresh());

    expect($dossie['score']['classificacao'])->toBe('inconclusivo');
    // O card da CND Federal vem do histórico (Regular), não "falha na integração".
    $federal = collect($dossie['consulta']['blocos'])->firstWhere('chave', 'cnd_federal');
    expect($federal['badge']['label'] ?? null)->not->toBeNull();
    expect(mb_strtolower($federal['badge']['label']))->not->toContain('falha');
});

it('marca nao_avaliado quando nada e avaliavel', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000183', 'razao_social' => 'SEM DADOS LTDA',
    ]);
    $lote = novoLote($user);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => ['status' => 'INDISPONIVEL'],
            'cndt' => ['status' => 'INDISPONIVEL'],
        ],
    ]);

    app(FecharLoteService::class)->fechar($lote->id);

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score)->not->toBeNull();
    expect($score->score_total)->toBeNull();
    expect($score->classificacao)->toBe('nao_avaliado');
});

// ---------- Score de Risco por eixos (13/11/2026) ----------

it('persiste o score por eixos do lote 997 para o cliente, preservando os subscores legados', function () {
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::findOrFail(donoTeste($user->id));

    $score = app(\App\Services\RiskScoreService::class)
        ->atualizarScoreCliente($cliente, require base_path('tests/Fixtures/Risco/lote997.php'))
        ->fresh();

    expect($score->classificacao)->toBe('critico')
        ->and($score->score_total)->toBe(100)
        ->and($score->eixos['credito']['classificacao'])->toBe('critico')
        ->and($score->metodologia_versao)->toBe(2)
        ->and($score->cobertura['eixos_cobertos'])->toContain('credito')
        ->and($score->score_cnd_federal)->toBe(0);
});

it('consulta parcial posterior não apaga eixos já avaliados', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000199', 'razao_social' => 'MERGE LTDA',
    ]);
    $svc = app(\App\Services\RiskScoreService::class);

    $svc->atualizarScore($part, ['cnd_federal' => ['status' => 'Negativa'], 'cndt' => ['status' => 'Negativa']]);
    $score = $svc->atualizarScore($part, ['protestos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => 2]])->fresh();

    expect($score->eixos['fiscal']['coberto'])->toBeTrue()
        ->and($score->eixos['credito']['classificacao'])->toBe('medio')
        ->and($score->classificacao)->toBe('medio');
});

it('CPF passa a ser avaliado', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '52998224725', 'razao_social' => 'FULANO',
    ]);

    $score = app(\App\Services\RiskScoreService::class)->atualizarScore($part, [
        '_alvo_contexto' => ['documento' => '52998224725'],
        'cadastro_pf' => ['status' => 'REGULAR', 'situacao_cadastral' => 'REGULAR'],
        'protestos' => ['status' => 'Positiva', 'nada_consta' => false, 'total_titulos' => 7],
    ])->fresh();

    expect($score->classificacao)->toBe('alto');
});

// ---------- Fase 2: ônus da matrícula lida por IA entram no eixo Imóvel ----------

function leituraMatriculaDoResultado(User $user, ConsultaResultado $resultado, array $onus, string $status = 'concluida'): \App\Models\MatriculaLeitura
{
    return \App\Models\MatriculaLeitura::create([
        'account_id' => app(\App\Services\Accounts\AccountService::class)->ensureForOwner($user)->account_id,
        'user_id' => $user->id, 'consulta_resultado_id' => $resultado->id,
        'arquivo_path' => 'comprovantes/x/matricula.pdf', 'arquivo_sha256' => str_repeat('c', 64), 'status' => $status,
        'leitura' => ['onus_vigentes' => $onus, 'onus_cancelados' => [], 'cadeia' => [], 'proprietarios_atuais' => []],
    ]);
}

it('calcularScore inclui os ônus da leitura da matrícula concluída daquele resultado', function () {
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::findOrFail(donoTeste($user->id));
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => novoLote($user)->id, 'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['registradores_matricula' => ['dados' => ['uf' => 'MS']]],
    ]);
    leituraMatriculaDoResultado($user, $resultado, [['tipo' => 'penhora', 'ato' => 'Av.3']]);

    $score = $resultado->fresh()->calcularScore();

    expect($score['eixos']['imovel']['classificacao'])->toBe('critico')
        ->and($score['classificacao'])->toBe('critico');
});

it('leitura que falhou não conta como matrícula limpa', function () {
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::findOrFail(donoTeste($user->id));
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => novoLote($user)->id, 'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => ['situacao_cadastral' => 'ATIVA'],
    ]);
    leituraMatriculaDoResultado($user, $resultado, [], 'falhou');

    expect($resultado->fresh()->calcularScore()['eixos']['imovel']['classificacao'])->toBe('nao_consultado');
});

it('aplicarLeituraMatricula atualiza o score persistido do alvo', function () {
    $user = User::factory()->create();
    $part = Participante::create([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '11222333000177', 'razao_social' => 'VENDEDOR LTDA',
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => novoLote($user)->id, 'participante_id' => $part->id,
        'status' => ConsultaResultado::STATUS_SUCESSO, 'resultado_dados' => ['situacao_cadastral' => 'ATIVA'],
    ]);
    $svc = app(\App\Services\RiskScoreService::class);
    $svc->atualizarScore($part, ['situacao_cadastral' => 'ATIVA']);

    $svc->aplicarLeituraMatricula(leituraMatriculaDoResultado($user, $resultado, [['tipo' => 'hipoteca', 'ato' => 'R.4']]));

    $score = ParticipanteScore::where('participante_id', $part->id)->first();
    expect($score->eixos['imovel']['classificacao'])->toBe('alto')
        ->and($score->classificacao)->toBe('alto');
});
