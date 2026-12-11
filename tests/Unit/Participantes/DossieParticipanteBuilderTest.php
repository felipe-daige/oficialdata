<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\Participantes\DossieParticipanteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->builder = app(DossieParticipanteBuilder::class);
    $this->user = User::factory()->create();
    $this->p = Participante::create(['cliente_id' => donoTeste($this->user->id), 'user_id' => $this->user->id, 'documento' => '07863768000138', 'razao_social' => 'ACME LTDA', 'uf' => 'SP', 'crt' => '3']);
});

it('monta payload com blocos esperados mesmo sem consulta nem movimentacao', function () {
    $d = $this->builder->montar($this->p);

    expect($d['participante']->id)->toBe($this->p->id)
        ->and($d['consulta']['tem'])->toBeFalse()
        ->and($d)->not->toHaveKeys(['movimentacao', 'top_produtos', 'top_cfops'])
        ->and($d['score'])->toHaveKeys(['score_total', 'classificacao', 'scores'])
        ->and($d)->toHaveKey('gerado_em');
});

it('CPF sem consulta fica não avaliado no Score de Risco e nunca recebe fallback médio', function () {
    $cpf = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '12345678901',
        'razao_social' => 'PESSOA FISICA',
    ]);

    $d = $this->builder->montar($cpf);

    expect($d['score'])
        ->toMatchArray(['score_total' => null, 'classificacao' => 'nao_avaliado'])
        ->and($d['score'])->not->toHaveKey('tipo')
        ->and($d['score']['detalhamento'])->toHaveCount(count(\App\Services\Risco\Eixo::TODOS))
        ->and($d['consulta']['tem'])->toBeFalse();
});

it('CPF com consulta mostra os blocos de fontes no dossiê', function () {
    $cpf = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '12345678909',
        'razao_social' => 'PESSOA FISICA',
    ]);
    $plano = MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true,
        'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-cpf-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $cpf->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);

    $d = $this->builder->montar($cpf);

    expect($d['consulta']['tem'])->toBeTrue()
        ->and($d['consulta']['blocos'])->not->toBeEmpty()
        ->and($d['consulta']['consultado_em'])->not->toBeNull();
});

it('inclui dados da ultima consulta sucesso quando existe', function () {
    $plano = MonitoramentoPlano::ativos()->first();
    if (! $plano) {
        $plano = MonitoramentoPlano::create([
            'nome' => 'Gratuito',
            'codigo' => 'gratuito',
            'ativo' => true,
            'creditos_por_consulta' => 0,
            'consultas_incluidas' => [],
            'etapas' => [],
        ]);
    }

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => $this->p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'ACME LTDA', 'situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);

    $d = $this->builder->montar($this->p);

    expect($d['consulta']['tem'])->toBeTrue()
        ->and($d['consulta']['blocos'])->not->toBeEmpty()
        ->and($d['score'])->toHaveKeys(['score_total', 'classificacao', 'scores'])
        ->and($d['consulta']['consultado_em'])->not->toBeNull();
});

it('score inclui detalhamento por eixo (label+avaliado)', function () {
    $plano = MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true,
        'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-det-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $this->p->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);

    $d = $this->builder->montar($this->p);

    expect($d['score'])->toHaveKey('detalhamento');
    expect(array_keys($d['score']['detalhamento']))->toEqualCanonicalizing(\App\Services\Risco\Eixo::TODOS);
    expect($d['score']['detalhamento']['cadastral']['avaliado'])->toBeTrue();
    expect($d['score']['detalhamento']['cadastral']['label'])->toBe('Cadastral');
});

